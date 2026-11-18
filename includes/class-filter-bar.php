<?php
/**
 * SMCstylus Woo Product Page Status – status filters on the product list.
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
 * Class for product status filter bar
 */
class SMCSTYLUS_Filter_Bar {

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
		// Add custom views to the filter bar (do NOT touch native ones)
		add_filter( 'views_edit-product', array( $this, 'add_filter_views' ) );

		// Display custom status labels next to product titles in the list
		add_filter( 'display_post_states', array( $this, 'display_custom_post_states' ), 10, 2 );
	}

	/**
	 * Add custom filter views to product list
	 * Only adds our custom statuses - never touches native WordPress views.
	 *
	 * @param array $views Existing views from WordPress.
	 * @return array
	 */
	public function add_filter_views( $views ) {
		$current_status = isset( $_GET['post_status'] ) ? sanitize_text_field( wp_unslash( $_GET['post_status'] ) ) : '';

		$custom_statuses = array(
			'deactivated'         => array(
				'status' => 'deactivate',
				'label'  => __( 'Deactivated', 'smcstylus-woo-pps' ),
			),
			'deactivated_hidden'  => array(
				'status' => 'deactivate-hidden',
				'label'  => __( 'Deactivated (Hidden)', 'smcstylus-woo-pps' ),
			),
			'deactivated_private' => array(
				'status' => 'deactivate-private',
				'label'  => __( 'Deactivated (Private)', 'smcstylus-woo-pps' ),
			),
		);

		foreach ( $custom_statuses as $key => $data ) {
			$count   = $this->count_by_status( $data['status'] );
			$url     = add_query_arg(
				array(
					'post_type'   => 'product',
					'post_status' => $data['status'],
				),
				admin_url( 'edit.php' )
			);
			$class   = ( $current_status === $data['status'] ) ? ' class="current" aria-current="page"' : '';

			$views[ $key ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( $url ),
				$class,
				esc_html( $data['label'] ),
				$count
			);
		}

		return $views;
	}

	/**
	 * Display custom status label next to product title in the list table.
	 * e.g. "Product Name — Deactivated"
	 *
	 * @param array   $states Post states.
	 * @param WP_Post $post   Post object.
	 * @return array
	 */
	public function display_custom_post_states( $states, $post ) {
		if ( 'product' !== $post->post_type ) {
			return $states;
		}

		$custom_labels = array(
			'deactivate'        => __( 'Deactivated', 'smcstylus-woo-pps' ),
			'deactivate-hidden' => __( 'Deactivated (Hidden)', 'smcstylus-woo-pps' ),
			'deactivate-private' => __( 'Deactivated (Private)', 'smcstylus-woo-pps' ),
		);

		if ( isset( $custom_labels[ $post->post_status ] ) ) {
			$states[ $post->post_status ] = $custom_labels[ $post->post_status ];
		}

		return $states;
	}

	/**
	 * Count products by status.
	 *
	 * When WPML is active the product list only shows the current language, so
	 * the count is restricted the same way — otherwise the badge shows the sum
	 * across every language while the table lists a single one.
	 *
	 * @param string $status Post status.
	 * @return int
	 */
	private function count_by_status( $status ) {
		global $wpdb;

		$lang = $this->get_current_language();

		if ( '' !== $lang ) {
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->posts} p
					 INNER JOIN {$wpdb->prefix}icl_translations t
					         ON t.element_id = p.ID
					        AND t.element_type = 'post_product'
					 WHERE p.post_type = 'product'
					   AND p.post_status = %s
					   AND t.language_code = %s",
					$status,
					$lang
				)
			);
		}

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = %s",
				$status
			)
		);
	}

	/**
	 * Current WPML language, or empty string when WPML is inactive or the
	 * admin is showing all languages at once.
	 *
	 * @return string
	 */
	private function get_current_language() {
		if ( ! defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return '';
		}

		$lang = apply_filters( 'wpml_current_language', null );

		// 'all' means WPML is not filtering the list by language.
		if ( ! is_string( $lang ) || '' === $lang || 'all' === $lang ) {
			return '';
		}

		return $lang;
	}
}
