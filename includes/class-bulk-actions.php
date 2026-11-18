<?php
/**
 * SMCstylus Woo Product Page Status – bulk actions that set the product status.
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
 * Class for handling bulk actions
 */
class SMCSTYLUS_Bulk_Actions {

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
		add_filter( 'bulk_actions-edit-product', array( $this, 'add_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-product', array( $this, 'handle_bulk_action' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'bulk_action_notice' ) );
	}

	/**
	 * Add custom bulk actions
	 *
	 * @param array $bulk_actions Existing bulk actions.
	 * @return array
	 */
	public function add_bulk_actions( $bulk_actions ) {
		$bulk_actions['smcstylus_activate']           = __( 'Activate (Published)', 'smcstylus-woo-pps' );
		$bulk_actions['smcstylus_deactivate']         = __( 'Deactivate', 'smcstylus-woo-pps' );
		$bulk_actions['smcstylus_deactivate_hidden']  = __( 'Deactivate (Hidden)', 'smcstylus-woo-pps' );
		$bulk_actions['smcstylus_deactivate_private'] = __( 'Deactivate (Private)', 'smcstylus-woo-pps' );

		return $bulk_actions;
	}

	/**
	 * Handle bulk action
	 *
	 * @param string $redirect_url Redirect URL.
	 * @param string $doaction     Action name.
	 * @param array  $post_ids     Post IDs.
	 * @return string
	 */
	public function handle_bulk_action( $redirect_url, $doaction, $post_ids ) {
		// Map action names to the status they set.
		$action_map = array(
			'smcstylus_activate'           => array( 'status' => 'publish' ),
			'smcstylus_deactivate'         => array( 'status' => 'deactivate' ),
			'smcstylus_deactivate_hidden'  => array( 'status' => 'deactivate-hidden' ),
			'smcstylus_deactivate_private' => array( 'status' => 'deactivate-private' ),
		);

		if ( ! isset( $action_map[ $doaction ] ) ) {
			return $redirect_url;
		}

		$action_config = $action_map[ $doaction ];
		$updated_count = 0;

		foreach ( $post_ids as $post_id ) {
			if ( ! SMCSTYLUS_Register_Statuses::can_set_status( $post_id, $action_config['status'] ) ) {
				continue;
			}

			$product = wc_get_product( $post_id );
			if ( ! $product ) {
				continue;
			}

			// Status and catalog visibility in one save (see apply_status()).
			SMCSTYLUS_Register_Statuses::apply_status( $product, $action_config['status'] );

			++$updated_count;
		}

		// Own parameter name: core shows its own "N posts updated" notice for ?updated=N.
		$redirect_url = add_query_arg(
			array(
				'smcstylus_action'  => $doaction,
				'smcstylus_updated' => $updated_count,
			),
			$redirect_url
		);

		return $redirect_url;
	}

	/**
	 * Display bulk action notice
	 */
	public function bulk_action_notice() {
		if ( ! isset( $_GET['smcstylus_action'] ) || ! isset( $_GET['smcstylus_updated'] ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_products' ) ) {
			return;
		}

		// Only on the product list table, where our bulk actions run.
		$screen = get_current_screen();
		if ( ! $screen || 'edit-product' !== $screen->id ) {
			return;
		}

		$action = sanitize_text_field( wp_unslash( $_GET['smcstylus_action'] ) );
		$count  = absint( $_GET['smcstylus_updated'] );

		$messages = array(
			'smcstylus_activate'           => __( 'Products activated.', 'smcstylus-woo-pps' ),
			'smcstylus_deactivate'         => __( 'Products deactivated.', 'smcstylus-woo-pps' ),
			'smcstylus_deactivate_hidden'  => __( 'Products deactivated (hidden).', 'smcstylus-woo-pps' ),
			'smcstylus_deactivate_private' => __( 'Products deactivated (private).', 'smcstylus-woo-pps' ),
		);

		if ( ! isset( $messages[ $action ] ) ) {
			return;
		}

		?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php
				echo esc_html( $messages[ $action ] ) . ' ';
				echo wp_kses(
					sprintf(
						/* translators: %s: number of products, in bold */
						_n( '%s product changed.', '%s products changed.', $count, 'smcstylus-woo-pps' ),
						'<strong>' . esc_html( (string) $count ) . '</strong>'
					),
					array( 'strong' => array() )
				);
				?>
			</p>
		</div>
		<?php
	}
}
