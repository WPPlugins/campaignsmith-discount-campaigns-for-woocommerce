<?php
/**
 * View and sale tracking.
 *
 * @package CampaignSmith
 */

namespace CampaignSmith;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom statistics tables.

/**
 * Counts product views and records campaign sales. No personal data is stored.
 */
final class Tracker {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wc_ajax_campaignsmith_view', array( __CLASS__, 'record_view' ) );

		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'record_order' ), 20 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'record_order' ), 20 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'record_order' ), 20 );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'record_order' ), 20 );
		add_action( 'woocommerce_refund_deleted', array( __CLASS__, 'on_refund_deleted' ), 20, 2 );
		add_action( 'woocommerce_trash_order', array( __CLASS__, 'forget_order' ) );
		add_action( 'woocommerce_before_delete_order', array( __CLASS__, 'forget_order' ) );
		add_action( 'woocommerce_untrash_order', array( __CLASS__, 'on_untrash' ) );
		add_action( 'wp_trash_post', array( __CLASS__, 'on_post_removed' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'on_post_removed' ) );
	}

	/**
	 * Beacon script on product pages. Counting in the browser keeps working behind page caches.
	 */
	public static function enqueue() {
		if ( ! is_product() || ! Settings::get( 'track_views' ) || ! Repository::active() || current_user_can( 'edit_products' ) ) {
			return;
		}
		wp_enqueue_script( 'campaignsmith-view', CAMPAIGNSMITH_URL . 'assets/js/view.js', array(), CAMPAIGNSMITH_VERSION, true );
		wp_localize_script(
			'campaignsmith-view',
			'campaignsmithView',
			array(
				'url'     => \WC_AJAX::get_endpoint( 'campaignsmith_view' ),
				'product' => get_queried_object_id(),
			)
		);
	}

	/**
	 * Count a product view.
	 */
	public static function record_view() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Anonymous counter; a nonce would break on cached pages.
		$product_id = isset( $_POST['product'] ) ? absint( wp_unslash( $_POST['product'] ) ) : 0;

		if ( $product_id && Settings::get( 'track_views' ) && ! current_user_can( 'edit_products' ) && 'product' === get_post_type( $product_id ) && 'publish' === get_post_status( $product_id ) ) {
			global $wpdb;
			// Campaign 0 counts every view, so that a campaign's share of all views can be worked out.
			$ids = array_merge( array( 0 ), array_keys( Repository::for_product( $product_id ) ) );
			$day = wp_date( 'Y-m-d' );
			foreach ( $ids as $campaign_id ) {
				$wpdb->query(
					$wpdb->prepare(
						'INSERT INTO %i ( campaign_id, product_id, day, views ) VALUES ( %d, %d, %s, 1 ) ON DUPLICATE KEY UPDATE views = views + 1',
						Install::table( 'views' ),
						$campaign_id,
						$product_id,
						$day
					)
				);
			}
		}

		nocache_headers();
		status_header( 204 );
		exit;
	}

	/**
	 * (Re)write the sales rows of an order. Safe to call any number of times.
	 *
	 * @param int|\WC_Order $order Order or ID.
	 */
	public static function record_order( $order ) {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order );
		if ( ! $order instanceof \WC_Order || ! $order->get_id() ) {
			return;
		}

		$rows = array();
		foreach ( $order->get_items() as $item ) {
			$meta = $item->get_meta( Cart::ITEM_META );
			if ( ! is_array( $meta ) || ! $meta ) {
				continue;
			}

			$quantity = (float) $item->get_quantity();
			$refunded = abs( (float) $order->get_qty_refunded_for_item( $item->get_id() ) );
			$total    = (float) $item->get_total() + (float) $item->get_total_tax();
			$net      = max( 0, $total - self::refunded_total( $order, $item ) );

			foreach ( $meta as $campaign_id => $entry ) {
				$line_qty = (float) $entry['line_qty'];
				$share    = $line_qty > 0 ? min( 1, $entry['qty'] / $line_qty ) : 1;
				$kept     = $total > 0 ? $net / $total : ( $quantity > 0 ? max( 0, $quantity - $refunded ) / $quantity : 0 );

				$rows[] = array(
					'campaign_id' => (int) $campaign_id,
					'order_id'    => $order->get_id(),
					'product_id'  => (int) $item->get_product_id(),
					'status'      => $order->get_status(),
					'quantity'    => max( 0, $quantity - $refunded ) * $share,
					'revenue'     => round( $net * $share, 4 ),
					'discount'    => round( $entry['discount'] * $kept, 4 ),
					'created_at'  => gmdate( 'Y-m-d H:i:s', $order->get_date_created() ? $order->get_date_created()->getTimestamp() : time() ),
				);
			}
		}

		self::forget_order( $order->get_id() );

		global $wpdb;
		foreach ( $rows as $row ) {
			$wpdb->insert( Install::table( 'sales' ), $row );
		}
	}

	/**
	 * Amount refunded on a line, taxes included.
	 *
	 * @param \WC_Order              $order Order.
	 * @param \WC_Order_Item_Product $item  Item.
	 * @return float
	 */
	private static function refunded_total( $order, $item ) {
		$refunded = 0.0;
		foreach ( $order->get_refunds() as $refund ) {
			foreach ( $refund->get_items() as $refund_item ) {
				if ( absint( $refund_item->get_meta( '_refunded_item_id' ) ) === $item->get_id() ) {
					$refunded += abs( (float) $refund_item->get_total() ) + abs( (float) $refund_item->get_total_tax() );
				}
			}
		}
		return $refunded;
	}

	/**
	 * Remove the rows of an order.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function forget_order( $order_id ) {
		global $wpdb;
		$wpdb->delete( Install::table( 'sales' ), array( 'order_id' => absint( $order_id ) ) );
	}

	/**
	 * Refund removed.
	 *
	 * @param int $refund_id Refund ID.
	 * @param int $order_id  Order ID.
	 */
	public static function on_refund_deleted( $refund_id, $order_id ) {
		self::record_order( $order_id );
	}

	/**
	 * Order restored from the trash.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function on_untrash( $order_id ) {
		self::record_order( $order_id );
	}

	/**
	 * Order removed from the legacy post storage.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function on_post_removed( $post_id ) {
		if ( 'shop_order' === get_post_type( $post_id ) ) {
			self::forget_order( $post_id );
		}
	}
}
