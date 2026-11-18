<?php
/**
 * Plugin Name:       SMCstylus Woo Product Page Status
 * Plugin URI:        https://github.com/smcstylus/wp-plugin-woo-pps
 * Description:       Product page status management for WooCommerce, with advanced deactivation options (hidden, private), status filters and bulk actions. WPML aware.
 * Version:           1.3.2
 * Requires at least: 6.0
 * Tested up to:      7.1
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Mihai Calin Simion
 * Author URI:        https://smcstylus.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       smcstylus-woo-pps
 * Domain Path:       /languages
 *
 * SMCstylus Woo Product Page Status – plugin entry point.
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

// Define plugin constants
define( 'SMCSTYLUS_WOO_PPS_VERSION', '1.3.2' );
define( 'SMCSTYLUS_WOO_PPS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SMCSTYLUS_WOO_PPS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SMCSTYLUS_WOO_PPS_PLUGIN_FILE', __FILE__ );

/**
 * Main plugin class
 */
class SMCSTYLUS_Woo_PPS {

	/**
	 * Plugin instance
	 *
	 * @var self
	 */
	private static $instance = null;

	/**
	 * Get plugin instance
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
	 * Start the plugin (hooked to plugins_loaded).
	 */
	public static function boot() {
		self::get_instance();
	}

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->init();
	}

	/**
	 * Initialize plugin
	 */
	private function init() {
		// Check dependencies
		if ( ! $this->check_dependencies() ) {
			add_action( 'admin_notices', array( $this, 'show_dependency_notice' ) );
			return;
		}

		// Load text domain
		add_action( 'init', array( $this, 'load_textdomain' ) );

		// Load plugin classes
		add_action( 'init', array( $this, 'load_plugin_classes' ) );

		// Enqueue admin styles
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Check plugin dependencies
	 *
	 * @return bool
	 */
	private function check_dependencies() {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Show dependency notice
	 */
	public function show_dependency_notice() {
		?>
		<div class="notice notice-error is-dismissible">
			<p><?php esc_html_e( 'SMCstylus Woo Product Page Status requires WooCommerce to be installed and activated.', 'smcstylus-woo-pps' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Load text domain for translations
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			'smcstylus-woo-pps',
			false,
			dirname( plugin_basename( SMCSTYLUS_WOO_PPS_PLUGIN_FILE ) ) . '/languages'
		);
	}

	/**
	 * Load plugin classes
	 */
	public function load_plugin_classes() {
		require_once SMCSTYLUS_WOO_PPS_PLUGIN_DIR . 'includes/class-register-statuses.php';
		require_once SMCSTYLUS_WOO_PPS_PLUGIN_DIR . 'includes/class-bulk-actions.php';
		require_once SMCSTYLUS_WOO_PPS_PLUGIN_DIR . 'includes/class-product-metabox.php';
		require_once SMCSTYLUS_WOO_PPS_PLUGIN_DIR . 'includes/class-filter-bar.php';
		require_once SMCSTYLUS_WOO_PPS_PLUGIN_DIR . 'includes/class-wpml-compatibility.php';
		require_once SMCSTYLUS_WOO_PPS_PLUGIN_DIR . 'includes/class-repair.php';

		// Initialize classes
		SMCSTYLUS_Register_Statuses::get_instance();
		SMCSTYLUS_Bulk_Actions::get_instance();
		SMCSTYLUS_Product_Metabox::get_instance();
		SMCSTYLUS_Filter_Bar::get_instance();
		SMCSTYLUS_WPML_Compatibility::get_instance();
		SMCSTYLUS_Repair::get_instance();
	}

	/**
	 * Enqueue admin CSS
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( 'edit.php' === $hook || 'post.php' === $hook || 'post-new.php' === $hook ) {
			$screen = get_current_screen();
			if ( $screen && 'product' === $screen->post_type ) {
				wp_enqueue_style(
					'smcstylus-woo-pps-admin',
					SMCSTYLUS_WOO_PPS_PLUGIN_URL . 'assets/admin.css',
					array(),
					SMCSTYLUS_WOO_PPS_VERSION
				);
			}
		}
	}

	/**
	 * Plugin activation
	 */
	public static function activate() {
		// Flush rewrite rules
		flush_rewrite_rules();
	}

	/**
	 * Plugin deactivation
	 */
	public static function deactivate() {
		// Flush rewrite rules
		flush_rewrite_rules();
	}
}

// Activation/deactivation hooks must be registered at file scope: by the time
// `plugins_loaded` fires the activation request is already over.
register_activation_hook( __FILE__, array( 'SMCSTYLUS_Woo_PPS', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SMCSTYLUS_Woo_PPS', 'deactivate' ) );

// Initialize plugin
add_action( 'plugins_loaded', array( 'SMCSTYLUS_Woo_PPS', 'boot' ) );
