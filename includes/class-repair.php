<?php
/**
 * SMCstylus Woo Product Page Status – repair tool for fixing products set by the old plugin version.
 *
 * Problems fixed:
 * 1. Old version used update_post_meta('_visibility') which is deprecated.
 *    WooCommerce 3+ stores catalog visibility as a term in the
 *    'product_visibility' taxonomy, not as post meta.
 * 2. Old version may have set wrong visibility values (e.g. 'private' instead of 'hidden').
 *
 * This class:
 * - Runs automatically once after plugin update (version check).
 * - Adds an admin page under WooCommerce for manual repair if needed.
 * - Shows a notice with repair results.
 *
 * @package   SMCSTYLUS_Woo_PPS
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
 * Class for repairing products from old plugin version
 */
class SMCSTYLUS_Repair {

	/**
	 * Instance
	 *
	 * @var self
	 */
	private static $instance = null;

	/**
	 * Option key for tracking repair version
	 *
	 * @var string
	 */
	const REPAIR_VERSION_KEY = 'smcstylus_woo_pps_repair_version';

	/**
	 * Option key for storing repair results
	 *
	 * @var string
	 */
	const REPAIR_RESULTS_KEY = 'smcstylus_woo_pps_repair_results';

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
		// Auto-repair on version change
		add_action( 'admin_init', array( $this, 'maybe_auto_repair' ) );

		// Admin page for manual repair
		add_action( 'admin_menu', array( $this, 'add_repair_page' ), 99 );

		// Handle manual repair action
		add_action( 'admin_post_smcstylus_repair_products', array( $this, 'handle_manual_repair' ) );

		// Show repair results notice
		add_action( 'admin_notices', array( $this, 'show_repair_notice' ) );
	}

	/**
	 * Run auto-repair if plugin version changed (first time or update)
	 */
	public function maybe_auto_repair() {
		// Only for somebody who may use the repair tool: it saves products, and a visitor of wp-admin/admin-ajax.php
		// (or a subscriber's profile page) must not be the one to pay for the first run.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$repaired_version = get_option( self::REPAIR_VERSION_KEY, '' );

		if ( $repaired_version === SMCSTYLUS_WOO_PPS_VERSION ) {
			return;
		}

		// One run at a time: heartbeat and AJAX requests of an administrator would otherwise start several.
		if ( get_transient( 'smcstylus_woo_pps_repair_lock' ) ) {
			return;
		}
		set_transient( 'smcstylus_woo_pps_repair_lock', 1, 5 * MINUTE_IN_SECONDS );

		$results = $this->repair_all_products();

		// Save version so it doesn't run again
		update_option( self::REPAIR_VERSION_KEY, SMCSTYLUS_WOO_PPS_VERSION );
		delete_transient( 'smcstylus_woo_pps_repair_lock' );

		// Save results for the notice
		if ( $results['total'] > 0 ) {
			set_transient( self::REPAIR_RESULTS_KEY, $results, 60 );
		}
	}

	/**
	 * Repair all products with custom statuses.
	 * Fixes catalog visibility using WooCommerce API.
	 *
	 * @return array Results with counts.
	 */
	public function repair_all_products() {
		global $wpdb;

		$custom_statuses = array( 'deactivate', 'deactivate-hidden', 'deactivate-private' );

		$results = array(
			'total'   => 0,
			'fixed'   => 0,
			'skipped' => 0,
			'errors'  => 0,
			'details' => array(),
		);

		// Find all products with our custom statuses
		// The three status slugs are constants of this plugin, so the list can be written out.
		$product_rows = $wpdb->get_results(
			"SELECT ID, post_title, post_status FROM {$wpdb->posts}
			 WHERE post_type = 'product' AND post_status IN ('deactivate', 'deactivate-hidden', 'deactivate-private')"
		);

		if ( empty( $product_rows ) ) {
			return $results;
		}

		$results['total'] = count( $product_rows );

		// Status to correct visibility mapping
		$visibility_map = array(
			'deactivate'         => 'hidden',
			'deactivate-hidden'  => 'hidden',
			'deactivate-private' => 'hidden',
		);

		foreach ( $product_rows as $row ) {
			$product = wc_get_product( $row->ID );
			if ( ! $product ) {
				++$results['errors'];
				$results['details'][] = sprintf(
					/* translators: 1: product ID, 2: product title */
					__( '#%1$d "%2$s" — ERROR: Could not load WC product', 'smcstylus-woo-pps' ),
					$row->ID,
					$row->post_title
				);
				continue;
			}

			$current_visibility = $product->get_catalog_visibility();
			$correct_visibility = $visibility_map[ $row->post_status ];

			// Also clean up the old deprecated _visibility meta
			$old_meta = get_post_meta( $row->ID, '_visibility', true );
			if ( $old_meta ) {
				delete_post_meta( $row->ID, '_visibility' );
			}

			if ( $current_visibility === $correct_visibility && ! $old_meta ) {
				++$results['skipped'];
				$results['details'][] = sprintf(
					/* translators: 1: product ID, 2: product title, 3: catalog visibility */
					__( '#%1$d "%2$s" — OK (already %3$s)', 'smcstylus-woo-pps' ),
					$row->ID,
					$row->post_title,
					$correct_visibility
				);
				continue;
			}

			// Fix the visibility using WooCommerce API
			$product->set_catalog_visibility( $correct_visibility );
			$product->save();

			++$results['fixed'];
			$results['details'][] = sprintf(
				/* translators: 1: product ID, 2: title, 3: old visibility, 4: new visibility, 5: status, 6: note about the cleaned meta */
				__( '#%1$d "%2$s" — FIXED: %3$s → %4$s (status: %5$s)%6$s', 'smcstylus-woo-pps' ),
				$row->ID,
				$row->post_title,
				$current_visibility,
				$correct_visibility,
				$row->post_status,
				$old_meta ? __( ' [cleaned old _visibility meta]', 'smcstylus-woo-pps' ) : ''
			);
		}

		return $results;
	}

	/**
	 * Add repair page under WooCommerce menu
	 */
	public function add_repair_page() {
		add_submenu_page(
			'woocommerce',
			__( 'SMCstylus PPS Repair', 'smcstylus-woo-pps' ),
			__( 'PPS Repair Tool', 'smcstylus-woo-pps' ),
			'manage_woocommerce',
			'smcstylus-pps-repair',
			array( $this, 'render_repair_page' )
		);
	}

	/**
	 * Render repair page
	 */
	public function render_repair_page() {
		global $wpdb;

		// Count products by custom status
		$custom_statuses = array( 'deactivate', 'deactivate-hidden', 'deactivate-private' );
		$counts          = array();

		foreach ( $custom_statuses as $status ) {
			$counts[ $status ] = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = %s",
					$status
				)
			);
		}

		// Count products with old deprecated _visibility meta
		$old_meta_count = (int) $wpdb->get_var(
			"SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
			 WHERE p.post_type = 'product' AND pm.meta_key = '_visibility'"
		);

		$total_custom = array_sum( $counts );
		$repair_url   = wp_nonce_url(
			admin_url( 'admin-post.php?action=smcstylus_repair_products' ),
			'smcstylus_repair_nonce'
		);

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'SMCstylus PPS — Repair Tool', 'smcstylus-woo-pps' ); ?></h1>

			<div class="card" style="max-width: 800px; padding: 20px; margin-top: 20px;">
				<h2 style="margin-top: 0;"><?php esc_html_e( 'Current Status', 'smcstylus-woo-pps' ); ?></h2>

				<table class="widefat striped" style="max-width: 500px;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Status', 'smcstylus-woo-pps' ); ?></th>
							<th><?php esc_html_e( 'Products', 'smcstylus-woo-pps' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $counts as $status => $count ) : ?>
							<tr>
								<td><code><?php echo esc_html( $status ); ?></code></td>
								<td><strong><?php echo esc_html( $count ); ?></strong></td>
							</tr>
						<?php endforeach; ?>
						<tr>
							<td><strong><?php esc_html_e( 'Total custom statuses', 'smcstylus-woo-pps' ); ?></strong></td>
							<td><strong><?php echo esc_html( $total_custom ); ?></strong></td>
						</tr>
					</tbody>
				</table>

				<?php if ( $old_meta_count > 0 ) : ?>
					<div class="notice notice-warning inline" style="margin-top: 15px;">
						<p>
							<strong><?php esc_html_e( 'Warning:', 'smcstylus-woo-pps' ); ?></strong>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: number of products */
									__( '%d products still have the old deprecated _visibility meta key. The repair tool will clean this up.', 'smcstylus-woo-pps' ),
									$old_meta_count
								)
							);
							?>
						</p>
					</div>
				<?php endif; ?>
			</div>

			<div class="card" style="max-width: 800px; padding: 20px; margin-top: 20px;">
				<h2 style="margin-top: 0;"><?php esc_html_e( 'Repair Tool', 'smcstylus-woo-pps' ); ?></h2>

				<p><?php esc_html_e( 'This tool will:', 'smcstylus-woo-pps' ); ?></p>
				<ul style="list-style: disc; padding-left: 20px;">
					<li><?php esc_html_e( 'Find all products with custom deactivate statuses', 'smcstylus-woo-pps' ); ?></li>
					<li><?php esc_html_e( 'Fix catalog visibility using WooCommerce API (not deprecated meta)', 'smcstylus-woo-pps' ); ?></li>
					<li><?php esc_html_e( 'Clean up old _visibility post meta entries', 'smcstylus-woo-pps' ); ?></li>
					<li><?php esc_html_e( 'Show a detailed report of what was changed', 'smcstylus-woo-pps' ); ?></li>
				</ul>

				<p>
					<strong><?php esc_html_e( 'Note:', 'smcstylus-woo-pps' ); ?></strong>
					<?php esc_html_e( 'This tool runs automatically once when you update the plugin. Use this page only if you need to re-run it manually.', 'smcstylus-woo-pps' ); ?>
				</p>

				<?php if ( $total_custom > 0 ) : ?>
					<p style="margin-top: 20px;">
						<a href="<?php echo esc_url( $repair_url ); ?>" class="button button-primary" onclick="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Run repair on all products with custom statuses?', 'smcstylus-woo-pps' ) ) ); ?>);">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: number of products */
									__( 'Repair %d Products', 'smcstylus-woo-pps' ),
									$total_custom
								)
							);
							?>
						</a>
					</p>
				<?php else : ?>
					<div class="notice notice-success inline" style="margin-top: 15px;">
						<p><?php esc_html_e( 'No products with custom statuses found. Nothing to repair.', 'smcstylus-woo-pps' ); ?></p>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle manual repair action
	 */
	public function handle_manual_repair() {
		// Verify permissions and nonce
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to run this action.', 'smcstylus-woo-pps' ) );
		}

		check_admin_referer( 'smcstylus_repair_nonce' );

		$results = $this->repair_all_products();

		// Store results for the notice
		set_transient( self::REPAIR_RESULTS_KEY, $results, 300 );

		// Redirect back to repair page
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'     => 'smcstylus-pps-repair',
					'repaired' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Show repair results notice
	 */
	public function show_repair_notice() {
		$results = get_transient( self::REPAIR_RESULTS_KEY );
		if ( ! $results ) {
			return;
		}

		// Only show on relevant pages
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$show_on = array( 'edit-product', 'product', 'woocommerce_page_smcstylus-pps-repair' );
		if ( ! in_array( $screen->id, $show_on, true ) ) {
			return;
		}

		// Delete transient after showing
		delete_transient( self::REPAIR_RESULTS_KEY );

		$type = ( $results['errors'] > 0 ) ? 'warning' : 'success';
		?>
		<div class="notice notice-<?php echo esc_attr( $type ); ?> is-dismissible">
			<p>
				<strong><?php esc_html_e( 'SMCstylus PPS Repair:', 'smcstylus-woo-pps' ); ?></strong>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: products found, 2: fixed, 3: already correct, 4: errors */
						__( '%1$d products found — %2$d fixed, %3$d already OK, %4$d errors.', 'smcstylus-woo-pps' ),
						$results['total'],
						$results['fixed'],
						$results['skipped'],
						$results['errors']
					)
				);
				?>
			</p>
			<?php if ( ! empty( $results['details'] ) && isset( $_GET['repaired'] ) ) : ?>
				<details style="margin-bottom: 10px;">
					<summary style="cursor: pointer; color: #2271b1;">
						<?php esc_html_e( 'Show details', 'smcstylus-woo-pps' ); ?>
					</summary>
					<pre style="background: #f5f5f5; padding: 10px; margin-top: 5px; font-size: 12px; max-height: 300px; overflow-y: auto;">
					<?php
					foreach ( $results['details'] as $line ) {
						echo esc_html( $line ) . "\n";
					}
					?>
					</pre>
				</details>
			<?php endif; ?>
		</div>
		<?php
	}
}
