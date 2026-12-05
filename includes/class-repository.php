<?php
/**
 * Campaign storage.
 *
 * @package CampaignSmith
 */

namespace CampaignSmith;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables; the hot path is cached below.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is built from prepared fragments only.

/**
 * Reads and writes campaigns.
 */
final class Repository {

	const CACHE_GROUP = 'campaignsmith';

	/**
	 * Campaigns running right now, for this request.
	 *
	 * @var Campaign[]|null
	 */
	private static $active = null;

	/**
	 * Running campaigns per product, for this request.
	 *
	 * @var array
	 */
	private static $by_product = array();

	/**
	 * Campaigns running right now, keyed by ID.
	 *
	 * @return Campaign[]
	 */
	public static function active() {
		if ( null === self::$active ) {
			$rows = wp_cache_get( 'enabled', self::CACHE_GROUP );
			if ( ! is_array( $rows ) ) {
				global $wpdb;
				$rows = (array) $wpdb->get_results(
					$wpdb->prepare(
						"SELECT * FROM %i WHERE status = 'active' AND ( end_at IS NULL OR end_at > %s ) ORDER BY id ASC",
						Install::table( 'campaigns' ),
						gmdate( 'Y-m-d H:i:s' )
					),
					ARRAY_A
				);
				wp_cache_set( 'enabled', $rows, self::CACHE_GROUP, 5 * MINUTE_IN_SECONDS );
			}

			self::$active = array();
			foreach ( $rows as $row ) {
				$campaign = Campaign::from_row( $row );
				if ( 'active' === $campaign->state() ) {
					self::$active[ $campaign->id ] = $campaign;
				}
			}
		}
		return self::$active;
	}

	/**
	 * Running campaigns of the given types.
	 *
	 * @param string[] $types Types.
	 * @return Campaign[]
	 */
	public static function active_of( $types ) {
		return array_filter(
			self::active(),
			static function ( $campaign ) use ( $types ) {
				return in_array( $campaign->type, $types, true );
			}
		);
	}

	/**
	 * Running campaigns that cover a product.
	 *
	 * @param int $product_id Parent product ID.
	 * @return Campaign[]
	 */
	public static function for_product( $product_id ) {
		$product_id = (int) $product_id;
		if ( ! isset( self::$by_product[ $product_id ] ) ) {
			self::$by_product[ $product_id ] = array_filter(
				self::active(),
				static function ( $campaign ) use ( $product_id ) {
					return $campaign->covers( $product_id );
				}
			);
		}
		return self::$by_product[ $product_id ];
	}

	/**
	 * One campaign.
	 *
	 * @param int $id Campaign ID.
	 * @return Campaign|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Install::table( 'campaigns' ), $id ), ARRAY_A );
		return $row ? Campaign::from_row( $row ) : null;
	}

	/**
	 * SQL condition of a state.
	 *
	 * @param string $state State.
	 * @return string Prepared SQL.
	 */
	private static function state_sql( $state ) {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		switch ( $state ) {
			case 'active':
				return $wpdb->prepare( "( status = 'active' AND ( end_at IS NULL OR end_at > %s ) AND ( start_at IS NULL OR start_at <= %s ) )", $now, $now );
			case 'scheduled':
				return $wpdb->prepare( "( status = 'active' AND ( end_at IS NULL OR end_at > %s ) AND start_at > %s )", $now, $now );
			case 'passive':
				return $wpdb->prepare( "( status <> 'active' AND ( end_at IS NULL OR end_at > %s ) )", $now );
			case 'ended':
				return $wpdb->prepare( '( end_at IS NOT NULL AND end_at <= %s )', $now );
		}
		return '1 = 1';
	}

	/**
	 * Search campaigns.
	 *
	 * @param array $args state, type, search, page, per_page.
	 * @return array items and total.
	 */
	public static function search( $args ) {
		global $wpdb;

		$where = array( self::state_sql( $args['state'] ) );
		if ( $args['type'] ) {
			$where[] = $wpdb->prepare( 'type = %s', $args['type'] );
		}
		if ( '' !== $args['search'] ) {
			$where[] = $wpdb->prepare( 'name LIKE %s', '%' . $wpdb->esc_like( $args['search'] ) . '%' );
		}
		$where = implode( ' AND ', $where );
		$table = Install::table( 'campaigns' );

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", $table ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d",
				$table,
				$args['per_page'],
				( $args['page'] - 1 ) * $args['per_page']
			),
			ARRAY_A
		);

		return array(
			'items' => array_map( array( Campaign::class, 'from_row' ), (array) $rows ),
			'total' => $total,
		);
	}

	/**
	 * Number of campaigns per state.
	 *
	 * @return array
	 */
	public static function counts() {
		global $wpdb;
		$counts = array();
		foreach ( array( 'all', 'active', 'scheduled', 'passive', 'ended' ) as $state ) {
			$where = self::state_sql( $state );
			$counts[ $state ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", Install::table( 'campaigns' ) ) );
		}
		return $counts;
	}

	/**
	 * Insert or update.
	 *
	 * @param Campaign $campaign Campaign.
	 * @return int|false Campaign ID, or false on failure.
	 */
	public static function save( Campaign $campaign ) {
		global $wpdb;

		$now  = gmdate( 'Y-m-d H:i:s' );
		$data = array(
			'name'       => $campaign->name,
			'type'       => $campaign->type,
			'status'     => $campaign->status,
			'scope'      => $campaign->scope,
			'scope_ids'  => wp_json_encode( $campaign->scope_ids ),
			'rules'      => wp_json_encode( $campaign->rules ),
			'options'    => wp_json_encode( $campaign->options ),
			'start_at'   => $campaign->start_at,
			'end_at'     => $campaign->end_at,
			'updated_at' => $now,
		);

		if ( $campaign->id ) {
			$done = $wpdb->update( Install::table( 'campaigns' ), $data, array( 'id' => $campaign->id ) );
		} else {
			$data['created_at']   = $now;
			$campaign->created_at = $now;
			$done                 = $wpdb->insert( Install::table( 'campaigns' ), $data );
			$campaign->id         = $done ? (int) $wpdb->insert_id : 0;
		}

		if ( $campaign->id && '' !== $campaign->options['badge_text'] ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Translation API of WPML, also provided by Polylang.
			do_action( 'wpml_register_single_string', 'campaignsmith-discount-campaigns-for-woocommerce', Campaign::string_name( $campaign->id ), $campaign->options['badge_text'] );
		}

		self::flush();
		return false === $done ? false : $campaign->id;
	}

	/**
	 * Switch campaigns on or off.
	 *
	 * @param int    $id     Campaign ID.
	 * @param string $status active or passive.
	 */
	public static function set_status( $id, $status ) {
		global $wpdb;
		$wpdb->update(
			Install::table( 'campaigns' ),
			array(
				'status'     => 'active' === $status ? 'active' : 'passive',
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $id )
		);
		self::flush();
	}

	/**
	 * Delete a campaign together with its statistics.
	 *
	 * @param int $id Campaign ID.
	 */
	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( Install::table( 'campaigns' ), array( 'id' => $id ) );
		$wpdb->delete( Install::table( 'views' ), array( 'campaign_id' => $id ) );
		$wpdb->delete( Install::table( 'sales' ), array( 'campaign_id' => $id ) );
		self::flush();
	}

	/**
	 * Forget cached campaigns.
	 */
	public static function flush() {
		self::$active     = null;
		self::$by_product = array();
		wp_cache_delete( 'enabled', self::CACHE_GROUP );
		Pricing::flush();

		/**
		 * Fires when campaigns change, so page caches can be purged.
		 *
		 * @since 1.0.0
		 */
		do_action( 'campaignsmith_campaigns_changed' );
	}
}
