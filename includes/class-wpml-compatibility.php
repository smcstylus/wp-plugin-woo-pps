<?php
/**
 * SMCstylus Woo Product Page Status – WPML compatibility: syncs the status across translations.
 *
 * @package SMCSTYLUS_Woo_PPS
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   GPL-2.0-or-later, see the LICENSE file
 * @link      https://github.com/smcstylus/wp-plugin-woo-pps
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class for WPML compatibility
 */
class SMCSTYLUS_WPML_Compatibility {

	/**
	 * Instance
	 *
	 * @var self
	 */
	private static $instance = null;

	/**
	 * Flag to prevent recursive sync
	 *
	 * @var bool
	 */
	private static $syncing = false;

	/**
	 * Get instance
	 *
	 * @return self
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	public function __construct() {
		if ( ! $this->is_wpml_active() ) {
			return;
		}

		// Sync status after our metabox saves (runs on save_post_product)
		add_action( 'save_post', array( $this, 'sync_on_save' ), 25 );

		// Sync after bulk actions
		add_filter( 'handle_bulk_actions-edit-product', array( $this, 'sync_bulk_to_translations' ), 20, 3 );

		// Show language info in our metabox
		add_action( 'smcstylus_metabox_after', array( $this, 'render_wpml_notice' ) );
	}

	/**
	 * Check if WPML is active
	 *
	 * @return bool
	 */
	public function is_wpml_active() {
		return defined( 'ICL_SITEPRESS_VERSION' ) && function_exists( 'icl_object_id' );
	}

	/**
	 * Get all translation IDs for a product (excluding the original)
	 *
	 * @param int $post_id Post ID.
	 * @return array Post IDs of translations.
	 */
	public function get_translation_ids( $post_id ) {
		$trid = apply_filters( 'wpml_element_trid', null, $post_id, 'post_product' );
		if ( ! $trid ) {
			return array();
		}

		$translations = apply_filters( 'wpml_get_element_translations', null, $trid, 'post_product' );
		if ( ! is_array( $translations ) ) {
			return array();
		}

		$ids = array();
		foreach ( $translations as $translation ) {
			$tid = isset( $translation->element_id ) ? (int) $translation->element_id : 0;
			if ( $tid && $tid !== (int) $post_id ) {
				$ids[] = $tid;
			}
		}

		return $ids;
	}

	/**
	 * Sync status to translations when saving via metabox
	 *
	 * @param int $post_id Post ID.
	 */
	public function sync_on_save( $post_id ) {
		if ( self::$syncing ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Only for the product this form is about.
		if ( empty( $_POST['post_ID'] ) || (int) $_POST['post_ID'] !== (int) $post_id ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified below.
			return;
		}

		// Only sync if our metabox triggered the save
		if ( ! isset( $_POST['smcstylus_product_status_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smcstylus_product_status_nonce'] ) ), 'smcstylus_product_status_nonce' ) ) {
			return;
		}

		$post = get_post( $post_id );
		if ( ! $post || 'product' !== $post->post_type ) {
			return;
		}

		// Only a status change travels to the translations: saving the price of one language must not publish,
		// deactivate or restore the others.
		if ( SMCSTYLUS_Product_Metabox::previous_status( $post_id ) === $post->post_status ) {
			return;
		}

		$translation_ids = $this->get_translation_ids( $post_id );
		if ( empty( $translation_ids ) ) {
			return;
		}

		self::$syncing = true;
		$this->update_translations( $translation_ids, $post->post_status );
		self::$syncing = false;
	}

	/**
	 * Sync bulk action to translations
	 *
	 * @param string $redirect_url Redirect URL.
	 * @param string $doaction     Action name.
	 * @param array  $post_ids     Post IDs.
	 * @return string
	 */
	public function sync_bulk_to_translations( $redirect_url, $doaction, $post_ids ) {
		$action_status_map = array(
			'smcstylus_activate'           => 'publish',
			'smcstylus_deactivate'         => 'deactivate',
			'smcstylus_deactivate_hidden'  => 'deactivate-hidden',
			'smcstylus_deactivate_private' => 'deactivate-private',
		);

		if ( ! isset( $action_status_map[ $doaction ] ) ) {
			return $redirect_url;
		}

		$target_status = $action_status_map[ $doaction ];

		foreach ( $post_ids as $post_id ) {
			// Only translations of products the user may put in this status (the bulk action itself skips the others).
			if ( ! SMCSTYLUS_Register_Statuses::can_set_status( $post_id, $target_status ) ) {
				continue;
			}
			$translation_ids = $this->get_translation_ids( $post_id );
			if ( ! empty( $translation_ids ) ) {
				$this->update_translations( $translation_ids, $target_status );
			}
		}

		return $redirect_url;
	}

	/**
	 * Update translation posts to a given status
	 *
	 * @param array  $translation_ids Array of post IDs.
	 * @param string $status          Target post status.
	 */
	private function update_translations( $translation_ids, $status ) {
		foreach ( $translation_ids as $tid ) {
			// A translation can belong to somebody else: the same permission rule as for the product itself.
			if ( ! SMCSTYLUS_Register_Statuses::can_set_status( $tid, $status ) ) {
				continue;
			}

			// Never bring back a trashed translation, and do not publish one still waiting for its translator.
			$tid_status = get_post_status( $tid );
			if ( in_array( $tid_status, array( 'trash', 'auto-draft' ), true ) ) {
				continue;
			}
			if ( 'publish' === $status && in_array( $tid_status, array( 'draft', 'pending' ), true ) ) {
				continue;
			}

			$product = wc_get_product( $tid );
			// A translation that is already in the status keeps its own catalog visibility.
			if ( $product && $product->get_status() !== $status ) {
				SMCSTYLUS_Register_Statuses::apply_status( $product, $status );
			}
		}
	}

	/**
	 * Render WPML notice inside metabox
	 *
	 * @param WP_Post $post Post object.
	 */
	public function render_wpml_notice( $post ) {
		$translation_ids = $this->get_translation_ids( $post->ID );
		if ( empty( $translation_ids ) ) {
			return;
		}

		$total_langs = count( $translation_ids ) + 1; // +1 for current

		?>
		<div class="wpml-sync-notice" style="margin-top: 15px; padding: 10px; background: #fff9e6; border-left: 4px solid #ffb81c; border-radius: 3px; font-size: 12px;">
			<p style="margin: 0;">
				<strong><?php esc_html_e( 'WPML:', 'smcstylus-woo-pps' ); ?></strong>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of language versions of the product */
						__( 'This product has %d language versions. Status changes will sync to all translations.', 'smcstylus-woo-pps' ),
						$total_langs
					)
				);
				?>
			</p>
		</div>
		<?php
	}
}
