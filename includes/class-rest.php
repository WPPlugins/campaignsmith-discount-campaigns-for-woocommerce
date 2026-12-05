<?php
/**
 * REST API of the admin panel.
 *
 * @package CampaignSmith
 */

namespace CampaignSmith;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under campaignsmith/v1.
 */
final class Rest {

	const ROUTE_NAMESPACE = 'campaignsmith/v1';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register routes.
	 */
	public static function register() {
		$routes = array(
			array( '/campaigns', 'GET', 'list_campaigns' ),
			array( '/campaigns', 'POST', 'create' ),
			array( '/campaigns/bulk', 'POST', 'bulk' ),
			array( '/campaigns/(?P<id>\d+)', 'GET', 'get' ),
			array( '/campaigns/(?P<id>\d+)', 'PUT', 'update' ),
			array( '/campaigns/(?P<id>\d+)', 'DELETE', 'delete' ),
			array( '/campaigns/(?P<id>\d+)/status', 'POST', 'status' ),
			array( '/campaigns/(?P<id>\d+)/duplicate', 'POST', 'duplicate' ),
			array( '/campaigns/(?P<id>\d+)/stats', 'GET', 'stats' ),
			array( '/search/(?P<kind>products|categories|brands)', 'POST', 'search' ),
			array( '/settings', 'POST', 'settings' ),
		);
		foreach ( $routes as $route ) {
			register_rest_route(
				self::ROUTE_NAMESPACE,
				$route[0],
				array(
					'methods'             => $route[1],
					'callback'            => array( __CLASS__, $route[2] ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				)
			);
		}
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Campaign of a request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return Campaign|\WP_Error
	 */
	private static function campaign( $request ) {
		$campaign = Repository::find( absint( $request['id'] ) );
		return $campaign ? $campaign : new \WP_Error( 'campaignsmith_not_found', __( 'Campaign not found.', 'campaignsmith-discount-campaigns-for-woocommerce' ), array( 'status' => 404 ) );
	}

	/**
	 * List with totals, counts and summary.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public static function list_campaigns( $request ) {
		$per_page = 20;
		$type     = (string) $request['type'];
		$found    = Repository::search(
			array(
				'state'    => sanitize_key( (string) $request['state'] ),
				'type'     => in_array( $type, Campaign::TYPES, true ) ? $type : '',
				'search'   => Format::clean( $request['search'], 190 ),
				'page'     => max( 1, absint( $request['page'] ) ),
				'per_page' => $per_page,
			)
		);
		$totals   = Stats::totals( wp_list_pluck( $found['items'], 'id' ) );

		return array(
			'items'   => array_map(
				static function ( $campaign ) use ( $totals ) {
					return $campaign->to_array() + array( 'totals' => $totals[ $campaign->id ] );
				},
				$found['items']
			),
			'pages'   => (int) ceil( $found['total'] / $per_page ),
			'counts'  => Repository::counts(),
			'summary' => Stats::summary(),
		);
	}

	/**
	 * One campaign with the names of its scope.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function get( $request ) {
		$campaign = self::campaign( $request );
		if ( is_wp_error( $campaign ) ) {
			return $campaign;
		}
		return $campaign->to_array() + array( 'scope_items' => self::names( $campaign->scope, $campaign->scope_ids ) );
	}

	/**
	 * Create.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function create( $request ) {
		return self::store( Campaign::from_input( (array) $request->get_json_params() ) );
	}

	/**
	 * Update.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function update( $request ) {
		$old = self::campaign( $request );
		if ( is_wp_error( $old ) ) {
			return $old;
		}
		$campaign = Campaign::from_input( (array) $request->get_json_params() );
		if ( ! is_wp_error( $campaign ) ) {
			$campaign->id         = $old->id;
			$campaign->created_at = $old->created_at;
		}
		return self::store( $campaign );
	}

	/**
	 * Save a campaign.
	 *
	 * @param Campaign|\WP_Error $campaign Campaign.
	 * @return array|\WP_Error
	 */
	private static function store( $campaign ) {
		if ( is_wp_error( $campaign ) ) {
			return $campaign;
		}
		if ( ! Repository::save( $campaign ) ) {
			return new \WP_Error( 'campaignsmith_not_saved', __( 'The campaign could not be saved.', 'campaignsmith-discount-campaigns-for-woocommerce' ), array( 'status' => 500 ) );
		}
		return $campaign->to_array();
	}

	/**
	 * Delete.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function delete( $request ) {
		$campaign = self::campaign( $request );
		if ( is_wp_error( $campaign ) ) {
			return $campaign;
		}
		Repository::delete( $campaign->id );
		return array( 'deleted' => true );
	}

	/**
	 * Switch on or off.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function status( $request ) {
		$campaign = self::campaign( $request );
		if ( is_wp_error( $campaign ) ) {
			return $campaign;
		}
		Repository::set_status( $campaign->id, (string) $request['status'] );
		return Repository::find( $campaign->id )->to_array();
	}

	/**
	 * Copy as a passive campaign without dates.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function duplicate( $request ) {
		$campaign = self::campaign( $request );
		if ( is_wp_error( $campaign ) ) {
			return $campaign;
		}
		$campaign->id = 0;
		/* translators: %s: campaign name. */
		$campaign->name     = mb_substr( sprintf( __( '%s (copy)', 'campaignsmith-discount-campaigns-for-woocommerce' ), $campaign->name ), 0, 190 );
		$campaign->status   = 'passive';
		$campaign->start_at = null;
		$campaign->end_at   = null;
		return self::store( $campaign );
	}

	/**
	 * Bulk actions.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function bulk( $request ) {
		$ids    = array_filter( array_map( 'absint', (array) $request['ids'] ) );
		$action = (string) $request['action'];
		if ( ! in_array( $action, array( 'active', 'passive', 'delete' ), true ) ) {
			return new \WP_Error( 'campaignsmith_bad_action', __( 'Unknown action.', 'campaignsmith-discount-campaigns-for-woocommerce' ), array( 'status' => 400 ) );
		}
		foreach ( $ids as $id ) {
			if ( 'delete' === $action ) {
				Repository::delete( $id );
			} else {
				Repository::set_status( $id, $action );
			}
		}
		return array( 'done' => count( $ids ) );
	}

	/**
	 * Statistics.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function stats( $request ) {
		$campaign = self::campaign( $request );
		return is_wp_error( $campaign ) ? $campaign : Stats::detail( $campaign );
	}

	/**
	 * Save settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public static function settings( $request ) {
		$saved = Settings::update( (array) $request->get_json_params() );
		Repository::flush();
		return $saved;
	}

	/**
	 * Search products, categories or brands.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public static function search( $request ) {
		$kind = (string) $request['kind'];
		$term = Format::clean( $request['q'], 190 );

		if ( 'products' !== $kind ) {
			$taxonomy = 'categories' === $kind ? 'product_cat' : Settings::brand_taxonomy();
			if ( ! $taxonomy ) {
				return array();
			}
			$ids = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'search'     => $term,
					'number'     => 30,
					'fields'     => 'ids',
					'orderby'    => 'name',
				)
			);
			return self::names( $kind, is_array( $ids ) ? $ids : array() );
		}

		if ( '' === $term ) {
			$ids = wc_get_products(
				array(
					'limit'   => 20,
					'status'  => 'publish',
					'orderby' => 'date',
					'order'   => 'DESC',
					'return'  => 'ids',
				)
			);
		} else {
			$ids = \WC_Data_Store::load( 'product' )->search_products( $term, '', false, false, 30 );
		}
		return self::names( 'products', array_filter( array_map( 'absint', $ids ) ) );
	}

	/**
	 * Names of scope items.
	 *
	 * @param string $kind categories, brands or products.
	 * @param int[]  $ids  IDs.
	 * @return array
	 */
	public static function names( $kind, $ids ) {
		$list = array();

		if ( 'products' === $kind ) {
			if ( $ids ) {
				_prime_post_caches( $ids, false, true );
			}
			foreach ( $ids as $id ) {
				if ( 'product' !== get_post_type( $id ) ) {
					continue;
				}
				$sku    = get_post_meta( $id, '_sku', true );
				$list[] = array(
					'id'   => (int) $id,
					'name' => html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) . ( $sku ? ' (' . $sku . ')' : '' ),
				);
			}
			return $list;
		}

		$taxonomy = 'categories' === $kind ? 'product_cat' : Settings::brand_taxonomy();
		foreach ( $taxonomy ? $ids : array() as $id ) {
			$term = get_term( $id, $taxonomy );
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}
			$path = array( $term->name );
			foreach ( get_ancestors( $term->term_id, $taxonomy, 'taxonomy' ) as $ancestor_id ) {
				$ancestor = get_term( $ancestor_id, $taxonomy );
				if ( $ancestor instanceof \WP_Term ) {
					array_unshift( $path, $ancestor->name );
				}
			}
			$list[] = array(
				'id'   => (int) $term->term_id,
				'name' => html_entity_decode( implode( ' › ', $path ), ENT_QUOTES, 'UTF-8' ) . ' (' . $term->count . ')',
			);
		}
		return $list;
	}
}
