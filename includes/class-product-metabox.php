<?php
/**
 * SMCstylus Woo Product Page Status – product edit screen metabox for the custom status.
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
 * Class for product status metabox
 */
class SMCSTYLUS_Product_Metabox {

	/**
	 * Instance
	 *
	 * @var self
	 */
	private static $instance = null;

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
		add_action( 'add_meta_boxes', array( $this, 'add_metabox' ) );
		// On save_post (not save_post_product): WooCommerce then writes the post row directly instead of calling
		// wp_update_post(), which would run the whole save again with a stale product object.
		add_action( 'save_post', array( $this, 'save_metabox' ), 20, 2 );

		// The status the product has before this request changes it, read on the server (the edit form also posts
		// one, but a client-controlled value must never relax a permission check).
		add_action( 'pre_post_update', array( __CLASS__, 'remember_previous_status' ) );
	}

	/**
	 * Status of each product before the current request changed it.
	 *
	 * @var array<int,string>
	 */
	private static $previous_status = array();

	/**
	 * Remember a product's status just before core updates it (first value in the request wins).
	 *
	 * @param int $post_id Post ID.
	 */
	public static function remember_previous_status( $post_id ) {
		$post_id = (int) $post_id;
		if ( ! isset( self::$previous_status[ $post_id ] ) ) {
			self::$previous_status[ $post_id ] = (string) get_post_status( $post_id );
		}
	}

	/**
	 * The status a product had before this request; its current status when nothing was recorded.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function previous_status( $post_id ) {
		$post_id = (int) $post_id;
		return isset( self::$previous_status[ $post_id ] ) ? self::$previous_status[ $post_id ] : (string) get_post_status( $post_id );
	}

	/**
	 * Forget the recorded statuses (tests, and long-running processes).
	 */
	public static function forget_previous_statuses() {
		self::$previous_status = array();
	}

	/**
	 * Statuses this metabox manages, mapped to their labels.
	 *
	 * Single source of truth for both the dropdown and the save validation.
	 *
	 * @return array
	 */
	public static function get_status_options() {
		return array(
			'publish'            => __( 'Activate (Published)', 'smcstylus-woo-pps' ),
			'deactivate'         => __( 'Deactivate', 'smcstylus-woo-pps' ),
			'deactivate-hidden'  => __( 'Deactivate (Hidden)', 'smcstylus-woo-pps' ),
			'deactivate-private' => __( 'Deactivate (Private)', 'smcstylus-woo-pps' ),
			'draft'              => __( 'Draft', 'smcstylus-woo-pps' ),
			'pending'            => __( 'Pending Review', 'smcstylus-woo-pps' ),
		);
	}

	/**
	 * Add metabox to product edit page
	 */
	public function add_metabox() {
		add_meta_box(
			'smcstylus_product_status',
			__( 'SMCstylus Product Status', 'smcstylus-woo-pps' ),
			array( $this, 'render_metabox' ),
			'product',
			'side',
			'high'
		);
	}

	/**
	 * Render metabox content
	 *
	 * @param WP_Post $post Post object.
	 */
	public function render_metabox( $post ) {
		wp_nonce_field( 'smcstylus_product_status_nonce', 'smcstylus_product_status_nonce' );

		$current_status = $post->post_status;
		$product        = wc_get_product( $post->ID );
		$visibility     = $product ? $product->get_catalog_visibility() : 'visible';

		// Status options
		$status_options = self::get_status_options();

		// Never silently rewrite a status we don't manage (e.g. native
		// 'private', 'future', 'trash'): expose it as the selected option so
		// saving the product keeps it unchanged.
		if ( ! isset( $status_options[ $current_status ] ) ) {
			$status_obj = get_post_status_object( $current_status );
			$status_options = array(
				$current_status => $status_obj
					/* translators: %s: current post status label */
					? sprintf( __( 'Keep current: %s', 'smcstylus-woo-pps' ), $status_obj->label )
					/* translators: %s: current post status slug */
					: sprintf( __( 'Keep current: %s', 'smcstylus-woo-pps' ), $current_status ),
			) + $status_options;
		}

		// Visibility descriptions
		$visibility_descriptions = array(
			'visible'  => __( 'Shop and search results', 'smcstylus-woo-pps' ),
			'catalog'  => __( 'Shop only', 'smcstylus-woo-pps' ),
			'search'   => __( 'Search results only', 'smcstylus-woo-pps' ),
			'hidden'   => __( 'Hidden (Not in shop, searchable via URL)', 'smcstylus-woo-pps' ),
			'private'  => __( 'Private (Logged-in users only)', 'smcstylus-woo-pps' ),
		);

		?>
		<div class="smcstylus-product-status-box">
			<div class="status-section">
				<label for="smcstylus_product_status_select">
					<strong><?php esc_html_e( 'Product Status:', 'smcstylus-woo-pps' ); ?></strong>
				</label>
				<select id="smcstylus_product_status_select" name="smcstylus_product_status" class="widefat">
					<?php
					foreach ( $status_options as $status_value => $status_label ) {
						$selected = selected( $current_status, $status_value, false );
						printf(
							'<option value="%s"%s>%s</option>',
							esc_attr( $status_value ),
							$selected, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- selected() returns a fixed attribute.
							esc_html( $status_label )
						);
					}
					?>
				</select>
			</div>

			<div class="visibility-info" style="margin-top: 15px; padding: 10px; background: #f5f5f5; border-radius: 3px;">
				<p><strong><?php esc_html_e( 'Current Catalog Visibility:', 'smcstylus-woo-pps' ); ?></strong></p>
				<p style="margin: 5px 0; color: #666; font-size: 13px;">
					<?php echo isset( $visibility_descriptions[ $visibility ] ) ? esc_html( $visibility_descriptions[ $visibility ] ) : esc_html( $visibility ); ?>
				</p>
			</div>

			<div class="status-guide" style="margin-top: 15px; padding: 10px; background: #e7f3ff; border-left: 4px solid #2271b1; border-radius: 3px; font-size: 12px;">
				<p><strong><?php esc_html_e( 'Status Guide:', 'smcstylus-woo-pps' ); ?></strong></p>
				<ul style="margin: 5px 0; padding-left: 20px;">
					<li><strong><?php esc_html_e( 'Activate:', 'smcstylus-woo-pps' ); ?></strong> <?php esc_html_e( 'Visible in shop and search', 'smcstylus-woo-pps' ); ?></li>
					<li><strong><?php esc_html_e( 'Deactivate:', 'smcstylus-woo-pps' ); ?></strong> <?php esc_html_e( 'Not visible, like draft', 'smcstylus-woo-pps' ); ?></li>
					<li><strong><?php esc_html_e( 'Hidden:', 'smcstylus-woo-pps' ); ?></strong> <?php esc_html_e( 'URL accessible, not in listings', 'smcstylus-woo-pps' ); ?></li>
					<li><strong><?php esc_html_e( 'Private:', 'smcstylus-woo-pps' ); ?></strong> <?php esc_html_e( 'Only logged-in users can access', 'smcstylus-woo-pps' ); ?></li>
				</ul>
			</div>

			<?php do_action( 'smcstylus_metabox_after', $post ); ?>
		</div>
		<?php
	}

	/**
	 * Save metabox data
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object (optional, for direct calls).
	 */
	public function save_metabox( $post_id, $post = null ) {
		// Prevent infinite loop
		static $saving = false;
		if ( $saving ) {
			return;
		}

		if ( 'product' !== get_post_type( $post_id ) ) {
			return;
		}

		// Only the product this form is about (another product saved during the same request is not ours).
		if ( empty( $_POST['post_ID'] ) || (int) $_POST['post_ID'] !== (int) $post_id ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified below.
			return;
		}

		// Skip autosave
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Verify nonce
		if ( ! isset( $_POST['smcstylus_product_status_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smcstylus_product_status_nonce'] ) ), 'smcstylus_product_status_nonce' ) ) {
			return;
		}

		// Get new status
		if ( ! isset( $_POST['smcstylus_product_status'] ) ) {
			return;
		}

		$new_status = sanitize_text_field( wp_unslash( $_POST['smcstylus_product_status'] ) );

		// Validate status against the statuses this metabox manages.
		if ( ! isset( self::get_status_options()[ $new_status ] ) ) {
			return;
		}

		// The status the product had before this request: core may already have changed it (its Publish button
		// publishes a product that sits in one of our statuses). Recorded server-side, never taken from the form.
		$from = self::previous_status( $post_id );

		// Check permissions. Publishing statuses need the publish capability, but putting back the status the
		// product already had (core downgraded it for a user who cannot publish) needs no new right.
		$allowed = $from === $new_status
			? current_user_can( 'edit_product', $post_id )
			: SMCSTYLUS_Register_Statuses::can_set_status( $post_id, $new_status );
		if ( ! $allowed ) {
			return;
		}

		// Nothing to do if the status did not change — avoids clobbering the
		// catalog visibility that the user may have set on the WooCommerce panel.
		if ( get_post_status( $post_id ) === $new_status && $from === $new_status ) {
			return;
		}

		// Prevent recursive save
		$saving = true;

		$product = wc_get_product( $post_id );

		if ( $product ) {
			// Status and visibility in one CRUD save. WooCommerce writes the post row with $wpdb while inside
			// save_post, so this does not re-trigger save_post.
			SMCSTYLUS_Register_Statuses::apply_status( $product, $new_status, $from );
		} else {
			global $wpdb;
			$wpdb->update(
				$wpdb->posts,
				array( 'post_status' => $new_status ),
				array( 'ID' => $post_id ),
				array( '%s' ),
				array( '%d' )
			);
		}

		clean_post_cache( $post_id );

		$saving = false;
	}
}
