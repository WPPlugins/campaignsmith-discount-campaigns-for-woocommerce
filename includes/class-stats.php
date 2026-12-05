<?php
/**
 * Campaign statistics.
 *
 * @package CampaignSmith
 */

namespace CampaignSmith;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Reports on custom tables.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Only lists of placeholders are interpolated.

/**
 * Read-only reports.
 */
final class Stats {

	/**
	 * Statuses that count as a sale.
	 *
	 * @return string[]
	 */
	private static function paid() {
		return array_values( wc_get_is_paid_statuses() );
	}

	/**
	 * Placeholders for a list.
	 *
	 * @param array  $list        List.
	 * @param string $placeholder Placeholder.
	 * @return string
	 */
	private static function in( $list, $placeholder = '%s' ) {
		return implode( ',', array_fill( 0, count( $list ), $placeholder ) );
	}

	/**
	 * Totals of several campaigns.
	 *
	 * @param int[] $ids Campaign IDs.
	 * @return array Campaign ID => totals.
	 */
	public static function totals( $ids ) {
		global $wpdb;

		$result = array();
		foreach ( $ids as $id ) {
			$result[ $id ] = array(
				'views'    => 0,
				'orders'   => 0,
				'quantity' => 0.0,
				'revenue'  => 0.0,
				'discount' => 0.0,
				'pending'  => 0,
			);
		}
		if ( ! $ids ) {
			return $result;
		}

		$in_ids = self::in( $ids, '%d' );
		$paid   = self::paid();
		$in     = self::in( $paid );

		$views = $wpdb->get_results(
			$wpdb->prepare( "SELECT campaign_id, SUM(views) AS views FROM %i WHERE campaign_id IN ( {$in_ids} ) GROUP BY campaign_id", array_merge( array( Install::table( 'views' ) ), $ids ) )
		);
		foreach ( (array) $views as $row ) {
			$result[ (int) $row->campaign_id ]['views'] = (int) $row->views;
		}

		$sales = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT campaign_id, COUNT(DISTINCT order_id) AS orders, SUM(quantity) AS quantity, SUM(revenue) AS revenue, SUM(discount) AS discount FROM %i WHERE campaign_id IN ( {$in_ids} ) AND status IN ( {$in} ) GROUP BY campaign_id",
				array_merge( array( Install::table( 'sales' ) ), $ids, $paid )
			)
		);
		foreach ( (array) $sales as $row ) {
			$id                        = (int) $row->campaign_id;
			$result[ $id ]['orders']   = (int) $row->orders;
			$result[ $id ]['quantity'] = (float) $row->quantity;
			$result[ $id ]['revenue']  = (float) $row->revenue;
			$result[ $id ]['discount'] = (float) $row->discount;
		}

		$pending = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT campaign_id, COUNT(DISTINCT order_id) AS orders FROM %i WHERE campaign_id IN ( {$in_ids} ) AND status IN ( 'pending', 'on-hold' ) GROUP BY campaign_id",
				array_merge( array( Install::table( 'sales' ) ), $ids )
			)
		);
		foreach ( (array) $pending as $row ) {
			$result[ (int) $row->campaign_id ]['pending'] = (int) $row->orders;
		}

		return array_map( array( __CLASS__, 'present' ), $result );
	}

	/**
	 * Add formatted values.
	 *
	 * @param array $totals Totals.
	 * @return array
	 */
	private static function present( $totals ) {
		$totals['revenue_text']  = Format::amount( round( $totals['revenue'], wc_get_price_decimals() ) );
		$totals['discount_text'] = Format::amount( round( $totals['discount'], wc_get_price_decimals() ) );
		$totals['quantity']      = round( $totals['quantity'], 2 );
		return $totals;
	}

	/**
	 * Everything about one campaign.
	 *
	 * @param Campaign $campaign Campaign.
	 * @return array
	 */
	public static function detail( Campaign $campaign ) {
		global $wpdb;

		$totals = self::totals( array( $campaign->id ) );
		$totals = $totals[ $campaign->id ];
		$paid   = self::paid();
		$in     = self::in( $paid );

		// Share of all product views since the campaign's first recorded view.
		$span = $wpdb->get_row( $wpdb->prepare( 'SELECT MIN(day) AS first_day, MAX(day) AS last_day FROM %i WHERE campaign_id = %d', Install::table( 'views' ), $campaign->id ) );
		$all  = 0;
		if ( $span && $span->first_day ) {
			$all = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(views) FROM %i WHERE campaign_id = 0 AND day BETWEEN %s AND %s', Install::table( 'views' ), $span->first_day, $span->last_day ) );
		}
		$totals['view_share'] = $all > 0 ? round( min( 100, 100 * $totals['views'] / $all ), 1 ) : null;
		$totals['conversion'] = $totals['views'] > 0 ? round( 100 * $totals['orders'] / $totals['views'], 1 ) : null;
		$totals['average']    = Format::amount( $totals['orders'] ? round( $totals['revenue'] / $totals['orders'], wc_get_price_decimals() ) : 0 );

		return array(
			'campaign' => $campaign->to_array(),
			'totals'   => $totals,
			'days'     => self::days( $campaign, $paid, $in ),
			'products' => self::products( $campaign, $paid, $in ),
		);
	}

	/**
	 * Daily views and revenue, for up to the last 30 days of the campaign.
	 *
	 * @param Campaign $campaign Campaign.
	 * @param string[] $paid     Paid statuses.
	 * @param string   $in       Placeholders.
	 * @return array
	 */
	private static function days( $campaign, $paid, $in ) {
		global $wpdb;

		$zone = wp_timezone();
		$now  = new \DateTimeImmutable( 'now', $zone );
		$last = $campaign->end_at ? min( $now, ( new \DateTimeImmutable( $campaign->end_at, new \DateTimeZone( 'UTC' ) ) )->setTimezone( $zone ) ) : $now;
		$last = $last->setTime( 0, 0 );

		$days = array();
		for ( $i = 29; $i >= 0; $i-- ) {
			$day          = $last->modify( "-{$i} days" );
			$key          = $day->format( 'Y-m-d' );
			$days[ $key ] = array(
				'day'          => wp_date( 'j M', $day->getTimestamp() ),
				'views'        => 0,
				'revenue'      => 0.0,
				'revenue_text' => Format::amount( 0 ),
			);
		}

		$first = $last->modify( '-29 days' );
		$views = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT day, SUM(views) AS views FROM %i WHERE campaign_id = %d AND day BETWEEN %s AND %s GROUP BY day',
				Install::table( 'views' ),
				$campaign->id,
				$first->format( 'Y-m-d' ),
				$last->format( 'Y-m-d' )
			)
		);
		foreach ( (array) $views as $row ) {
			if ( isset( $days[ $row->day ] ) ) {
				$days[ $row->day ]['views'] = (int) $row->views;
			}
		}

		$utc   = new \DateTimeZone( 'UTC' );
		$sales = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT created_at, revenue FROM %i WHERE campaign_id = %d AND created_at >= %s AND created_at < %s AND status IN ( {$in} )",
				array_merge(
					array(
						Install::table( 'sales' ),
						$campaign->id,
						$first->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
						$last->modify( '+1 day' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
					),
					$paid
				)
			)
		);
		foreach ( (array) $sales as $row ) {
			$key = ( new \DateTimeImmutable( $row->created_at, $utc ) )->setTimezone( $zone )->format( 'Y-m-d' );
			if ( isset( $days[ $key ] ) ) {
				$days[ $key ]['revenue'] += (float) $row->revenue;
			}
		}
		foreach ( $days as $key => $day ) {
			$days[ $key ]['revenue_text'] = Format::amount( round( $day['revenue'], wc_get_price_decimals() ) );
		}

		return array_values( $days );
	}

	/**
	 * Products of a campaign, best sellers first.
	 *
	 * @param Campaign $campaign Campaign.
	 * @param string[] $paid     Paid statuses.
	 * @param string   $in       Placeholders.
	 * @return array
	 */
	private static function products( $campaign, $paid, $in ) {
		global $wpdb;

		$rows = array();

		$views = $wpdb->get_results(
			$wpdb->prepare( 'SELECT product_id, SUM(views) AS views FROM %i WHERE campaign_id = %d GROUP BY product_id ORDER BY views DESC LIMIT 500', Install::table( 'views' ), $campaign->id )
		);
		foreach ( (array) $views as $row ) {
			$rows[ (int) $row->product_id ] = array(
				'views'    => (int) $row->views,
				'orders'   => 0,
				'quantity' => 0.0,
				'revenue'  => 0.0,
			);
		}

		$sales = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT product_id, COUNT(DISTINCT order_id) AS orders, SUM(quantity) AS quantity, SUM(revenue) AS revenue FROM %i WHERE campaign_id = %d AND status IN ( {$in} ) GROUP BY product_id ORDER BY revenue DESC LIMIT 500",
				array_merge( array( Install::table( 'sales' ), $campaign->id ), $paid )
			)
		);
		foreach ( (array) $sales as $row ) {
			$id          = (int) $row->product_id;
			$rows[ $id ] = array(
				'views'    => isset( $rows[ $id ] ) ? $rows[ $id ]['views'] : 0,
				'orders'   => (int) $row->orders,
				'quantity' => round( (float) $row->quantity, 2 ),
				'revenue'  => (float) $row->revenue,
			);
		}

		uasort(
			$rows,
			static function ( $a, $b ) {
				return array( $b['revenue'], $b['views'] ) <=> array( $a['revenue'], $a['views'] );
			}
		);

		$list = array();
		foreach ( array_slice( $rows, 0, 20, true ) as $id => $row ) {
			$title                = get_the_title( $id );
			$row['name']          = '' !== $title ? html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) : '#' . $id;
			$row['revenue_text']  = Format::amount( round( $row['revenue'], wc_get_price_decimals() ) );
			$row['conversion']    = $row['views'] > 0 ? round( 100 * $row['orders'] / $row['views'], 1 ) : null;
			$list[]               = $row;
		}
		return $list;
	}

	/**
	 * Store-wide summary of the last 30 days. An order in two campaigns counts once as an order.
	 *
	 * @return array
	 */
	public static function summary() {
		global $wpdb;

		$paid  = self::paid();
		$in    = self::in( $paid );
		$since = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );

		$sales = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT order_id) AS orders, SUM(discount) AS discount FROM %i WHERE created_at >= %s AND status IN ( {$in} )",
				array_merge( array( Install::table( 'sales' ), $since ), $paid )
			)
		);
		// A line that belongs to several campaigns must not be added up twice.
		$revenue = (float) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT SUM(revenue) FROM ( SELECT MAX(revenue) AS revenue FROM ( SELECT order_id, product_id, campaign_id, SUM(revenue) AS revenue FROM %i WHERE created_at >= %s AND status IN ( {$in} ) GROUP BY order_id, product_id, campaign_id ) AS per_campaign GROUP BY order_id, product_id ) AS per_line",
				array_merge( array( Install::table( 'sales' ), $since ), $paid )
			)
		);
		$views = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT SUM(views) FROM ( SELECT MAX(views) AS views FROM %i WHERE campaign_id > 0 AND day >= %s GROUP BY product_id, day ) AS per_product', Install::table( 'views' ), wp_date( 'Y-m-d', time() - 30 * DAY_IN_SECONDS ) )
		);

		return array(
			'active'        => count( Repository::active() ),
			'orders'        => $sales ? (int) $sales->orders : 0,
			'revenue_text'  => Format::amount( round( $revenue, wc_get_price_decimals() ) ),
			'discount_text' => Format::amount( round( $sales ? (float) $sales->discount : 0, wc_get_price_decimals() ) ),
			'views'         => $views,
		);
	}
}
