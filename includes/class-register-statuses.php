<?php
/**
 * SMCstylus Woo Product Page Status – registers the custom product statuses.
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
 * Class for registering custom post statuses
 */
class SMCSTYLUS_Register_Statuses {

	/**
	 * Instance
	 *
	 * @var self
	 */
	private static $instance = null;

	/**
	 * Product meta holding the catalog visibility a product had before it left "publish".
	 */
	const PREVIOUS_VISIBILITY_META = '_smcstylus_pps_previous_visibility';

	/**
	 * Custom statuses configuration
	 *
	 * @var array
	 */
	private $custom_statuses = array();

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
		$this->custom_statuses = array(
			// Deactivate: completely hidden, not public, not queryable (like draft)
			'deactivate'         => array(
				'label'               => _x( 'Deactivated', 'Product status', 'smcstylus-woo-pps' ),
				/* translators: %s: number of products in this status */
				'label_count'         => _n_noop( 'Deactivated <span class="count">(%s)</span>', 'Deactivated <span class="count">(%s)</span>', 'smcstylus-woo-pps' ),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'internal'            => false,
				'private'             => false,
			),
			// Deactivate Hidden: not in shop/search, but page accessible via direct URL
			'deactivate-hidden'  => array(
				'label'               => _x( 'Deactivated (Hidden)', 'Product status', 'smcstylus-woo-pps' ),
				/* translators: %s: number of products in this status */
				'label_count'         => _n_noop( 'Deactivated (Hidden) <span class="count">(%s)</span>', 'Deactivated (Hidden) <span class="count">(%s)</span>', 'smcstylus-woo-pps' ),
				'public'              => false,
				'publicly_queryable'  => true,
				'exclude_from_search' => true,
				'internal'            => false,
				'private'             => false,
			),
			// Deactivate Private: visible only to logged-in users.
			//
			// NOTE: 'private' is deliberately false. WP's built-in private
			// handling requires the `read_private_products` capability, which
			// ordinary customers (subscriber role) do not have — that would
			// restrict the status to admins/shop managers instead of "any
			// logged-in user". Access is granted in allow_single_custom_status().
			'deactivate-private' => array(
				'label'               => _x( 'Deactivated (Private)', 'Product status', 'smcstylus-woo-pps' ),
				/* translators: %s: number of products in this status */
				'label_count'         => _n_noop( 'Deactivated (Private) <span class="count">(%s)</span>', 'Deactivated (Private) <span class="count">(%s)</span>', 'smcstylus-woo-pps' ),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'internal'            => false,
				'private'             => false,
			),
		);

		add_action( 'init', array( $this, 'register_statuses' ), 11 );

		// Allow WP to query our custom statuses in admin
		add_action( 'pre_get_posts', array( $this, 'include_custom_statuses_in_admin' ) );

		// Let the custom statuses through on single product requests.
		//
		// WP_Query drops any single post whose status is not `public` (see
		// WP_Query::get_posts(), "Check post status to determine if post should
		// be displayed"). Our statuses are intentionally non-public so they stay
		// out of shop/search listings, so we have to re-allow the single view
		// ourselves.
		//
		// This runs on `posts_results` (before WP applies the status gate) rather
		// than on `the_posts` (after), and asks for the status explicitly via
		// `post_status` so WP's own `in_array( $status, $q_status )` early-out
		// lets it pass untouched.
		add_action( 'pre_get_posts', array( $this, 'allow_single_custom_status' ), 9999 );

		// A deactivated page that stays reachable must not be indexed, and a login-only page must not be cached.
		add_filter( 'wp_robots', array( $this, 'robots_for_deactivated_page' ), 20 );
		add_filter( 'wpseo_robots', array( $this, 'wpseo_robots_for_deactivated_page' ), 20 );
		add_action( 'template_redirect', array( $this, 'no_cache_private_page' ), 20 );
	}

	/**
	 * Register custom post statuses
	 */
	public function register_statuses() {
		foreach ( $this->custom_statuses as $status => $args ) {
			register_post_status(
				$status,
				array(
					'label'                     => $args['label'],
					'public'                    => $args['public'],
					'publicly_queryable'        => $args['publicly_queryable'],
					'exclude_from_search'       => $args['exclude_from_search'],
					'internal'                  => $args['internal'],
					'private'                   => $args['private'],
					'show_in_admin_all_list'    => true,
					// The plugin adds its own views (with WPML-aware counters); core's would repeat them.
					'show_in_admin_status_list' => false,
					'label_count'               => $args['label_count'],
				)
			);
		}
	}

	/**
	 * Include custom statuses in admin product list "All" view
	 *
	 * @param WP_Query $query Query object.
	 */
	public function include_custom_statuses_in_admin( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( 'product' !== $query->get( 'post_type' ) ) {
			return;
		}

		// If viewing "All" (no specific post_status filter), include our custom statuses
		$post_status = $query->get( 'post_status' );
		if ( empty( $post_status ) || 'all' === $post_status ) {
			// Every status WordPress lists under "All" (publish, future, draft, pending, private) plus ours:
			// a fixed list would drop the scheduled products from the view.
			$query->set( 'post_status', array_values( get_post_stati( array( 'show_in_admin_all_list' => true ) ) ) );
		}
	}

	/**
	 * Allow deactivate-hidden and deactivate-private products to be viewed
	 * on frontend via direct URL.
	 *
	 * - deactivate-hidden: anyone with the URL can see it
	 * - deactivate-private: only logged-in users can see it
	 * - deactivate: nobody can see it (true 404)
	 *
	 * Runs late on `pre_get_posts` so third-party plugins (WPML rewrites the
	 * slug query vars at priority -1000) have already finished touching the
	 * query. Setting `post_status` explicitly makes WP_Query treat the status
	 * as "specifically requested" and skip the gate that would otherwise blank
	 * out the post and trigger a 404.
	 *
	 * @param WP_Query $query Query object.
	 */
	public function allow_single_custom_status( $query ) {
		// Frontend single product requests only.
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}

		// Single requests only (not the shop archive: its last path segment is not a product slug).
		if ( ! $query->is_single() ) {
			return;
		}

		// Products only: the lookup below is by product slug, and a blog post must not trigger it.
		$post_type = $query->get( 'post_type' );
		if ( ! $query->get( 'product' ) && 'product' !== $post_type && ! $query->get( 'p' ) ) {
			return;
		}

		// Don't interfere with previews or explicit status requests.
		if ( $query->get( 'post_status' ) || $query->get( 'preview' ) ) {
			return;
		}

		// A product opened by its ID (?p=123) has no slug in the query.
		$product_id = (int) $query->get( 'p' );
		if ( $product_id > 0 ) {
			$status = (string) get_post_status( $product_id );
			$status = 'product' === get_post_type( $product_id ) && in_array( $status, self::get_custom_status_slugs(), true ) ? $status : '';
		} else {
			$slug   = $this->get_requested_product_slug( $query );
			$status = '' === $slug ? '' : $this->get_custom_status_for_slug( $slug );
		}
		if ( '' === $status ) {
			return;
		}

		// deactivate: never viewable. deactivate-private: logged-in users only.
		// Both fall through untouched so WP produces its normal 404.
		if ( 'deactivate-hidden' !== $status ) {
			if ( 'deactivate-private' !== $status || ! is_user_logged_in() ) {
				return;
			}
		}

		// Ask for this status explicitly: WP_Query then lets the post through.
		$query->set( 'post_status', array( 'publish', $status ) );
	}

	/**
	 * Resolve the product slug for the current single request.
	 *
	 * WPML (and other multilingual/slug plugins) may empty `name`/`product`
	 * before the query runs, so fall back to the parsed request path.
	 *
	 * @param WP_Query $query Query object.
	 * @return string Slug, or empty string when none could be determined.
	 */
	private function get_requested_product_slug( $query ) {
		foreach ( array( 'product', 'name' ) as $var ) {
			$value = $query->get( $var );
			if ( ! empty( $value ) && is_string( $value ) ) {
				return sanitize_title( $value );
			}
		}

		// Fall back to the last segment of the requested path.
		global $wp;
		if ( isset( $wp->request ) && '' !== $wp->request ) {
			$segments = array_filter( explode( '/', $wp->request ) );
			if ( ! empty( $segments ) ) {
				return sanitize_title( end( $segments ) );
			}
		}

		return '';
	}

	/**
	 * Look up the custom status of a product by slug.
	 *
	 * @param string $slug Product slug.
	 * @return string Custom status, or empty string if not one of ours.
	 */
	private function get_custom_status_for_slug( $slug ) {
		global $wpdb;

		$status = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_status FROM {$wpdb->posts}
				 WHERE post_name = %s
				   AND post_type = 'product'
				   AND post_status IN ('deactivate', 'deactivate-hidden', 'deactivate-private')
				 LIMIT 1",
				$slug
			)
		);

		return $status ? $status : '';
	}

	/**
	 * Robots for a deactivated page that can still be opened (hidden: by URL; private: when logged in).
	 *
	 * @param array $robots Directives.
	 * @return array
	 */
	public function robots_for_deactivated_page( $robots ) {
		if ( $this->is_reachable_deactivated_page() ) {
			unset( $robots['index'] );
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}

	/**
	 * Yoast's robots string for the same pages.
	 *
	 * @param string $robots Robots string.
	 * @return string
	 */
	public function wpseo_robots_for_deactivated_page( $robots ) {
		return $this->is_reachable_deactivated_page() ? 'noindex, follow' : $robots;
	}

	/**
	 * A page shown to logged-in users only must not be stored by a shared cache.
	 */
	public function no_cache_private_page() {
		if ( $this->is_reachable_deactivated_page( 'deactivate-private' ) ) {
			nocache_headers();
		}
	}

	/**
	 * Is the current request a single product in one of the reachable deactivated statuses?
	 *
	 * @param string $only Limit to one status ('' = hidden or private).
	 * @return bool
	 */
	private function is_reachable_deactivated_page( $only = '' ) {
		if ( ! is_singular( 'product' ) ) {
			return false;
		}
		$status = get_post_status( get_queried_object_id() );
		if ( '' !== $only ) {
			return $only === $status;
		}
		return 'deactivate-hidden' === $status || 'deactivate-private' === $status;
	}

	/**
	 * May the current user put this product in this status?
	 *
	 * Editing it is not enough for the statuses that make the page reachable (publish, hidden, private): those
	 * need the publish capability, as WordPress asks for when publishing.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $status     Target status.
	 * @return bool
	 */
	public static function can_set_status( $product_id, $status ) {
		if ( ! current_user_can( 'edit_product', $product_id ) ) {
			return false;
		}
		if ( in_array( $status, array( 'publish', 'deactivate-hidden', 'deactivate-private' ), true ) ) {
			$type = get_post_type_object( 'product' );
			return $type && current_user_can( $type->cap->publish_posts );
		}
		return true;
	}

	/**
	 * Put a product in a status together with the catalog visibility that goes with it, in one save.
	 *
	 * Leaving "publish" remembers the visibility the product had (shop only, search only, ...); going back to
	 * "publish" restores it instead of forcing "visible".
	 *
	 * @param WC_Product  $product Product (the object is saved).
	 * @param string      $status  Target status.
	 * @param string|null $from    Status the product had BEFORE this request, when core may already have changed it
	 *                             (the edit screen posts it as original_post_status); null = its current status.
	 */
	public static function apply_status( $product, $status, $from = null ) {
		$id      = $product->get_id();
		$current = $product->get_status();
		$from    = null === $from ? $current : $from;

		// Already there and nothing was changed behind our back: leave status and visibility alone.
		if ( $current === $status && $from === $status ) {
			return;
		}

		$visibility = $product->get_catalog_visibility();
		if ( 'publish' === $status ) {
			$stored = get_post_meta( $id, self::PREVIOUS_VISIBILITY_META, true );
			if ( in_array( $stored, array( 'visible', 'catalog', 'search', 'hidden' ), true ) ) {
				$visibility = $stored;
			} elseif ( in_array( $from, self::get_custom_status_slugs(), true ) ) {
				$visibility = 'visible'; // Coming from a deactivated status, which forced "hidden".
			}
			delete_post_meta( $id, self::PREVIOUS_VISIBILITY_META );
		} else {
			if ( 'publish' === $from ) {
				update_post_meta( $id, self::PREVIOUS_VISIBILITY_META, $visibility );
			}
			$visibility = 'hidden';
		}

		// Status and visibility in one CRUD save: writing post_status with $wpdb and then calling save() would
		// let the object's stale status overwrite it again.
		$product->set_status( $status );
		$product->set_catalog_visibility( $visibility );
		$product->save();
		clean_post_cache( $id );
	}

	/**
	 * Get all custom status slugs
	 *
	 * @return array
	 */
	public static function get_custom_status_slugs() {
		return array( 'deactivate', 'deactivate-hidden', 'deactivate-private' );
	}
}
