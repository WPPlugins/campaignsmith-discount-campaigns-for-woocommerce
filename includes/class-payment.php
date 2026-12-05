<?php
/**
 * Payment method awareness.
 *
 * @package CampaignSmith
 */

namespace CampaignSmith;

defined( 'ABSPATH' ) || exit;

/**
 * Tracks the chosen payment method and keeps payment campaigns honest.
 */
final class Payment {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'register_store_api' ) );
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::register_store_api();
		}
		add_action( 'woocommerce_store_api_checkout_update_customer_from_request', array( __CLASS__, 'on_place_order' ), 10, 2 );
		add_filter( 'woocommerce_available_payment_gateways', array( __CLASS__, 'lock_order_pay' ), 999 );
	}

	/**
	 * Payment method chosen in this session.
	 *
	 * @return string
	 */
	public static function chosen() {
		return WC()->session ? (string) WC()->session->get( 'chosen_payment_method', '' ) : '';
	}

	/**
	 * All gateways of the store, enabled or not.
	 *
	 * @return array ID => title.
	 */
	public static function gateways() {
		$list = array();
		foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) {
			$title = trim( wp_strip_all_tags( (string) $gateway->get_title() ) );
			if ( '' === $title ) {
				$title = trim( wp_strip_all_tags( (string) $gateway->get_method_title() ) );
			}
			$list[ $gateway->id ] = array(
				'title'   => '' !== $title ? $title : $gateway->id,
				'enabled' => 'yes' === $gateway->enabled,
			);
		}
		return $list;
	}

	/**
	 * Title of a gateway.
	 *
	 * @param string $method Gateway ID.
	 * @return string
	 */
	public static function title( $method ) {
		static $gateways = null;
		if ( null === $gateways ) {
			$gateways = self::gateways();
		}
		return isset( $gateways[ $method ] ) ? $gateways[ $method ]['title'] : $method;
	}

	/**
	 * Methods of a campaign with the same discount as the given one.
	 *
	 * @param Campaign $campaign Campaign.
	 * @param string   $method   Gateway ID.
	 * @return string[]
	 */
	public static function equal_methods( $campaign, $method ) {
		$rule    = $campaign->payment_rule( $method );
		$methods = array();
		foreach ( $rule ? $campaign->rules['methods'] : array() as $row ) {
			if ( $row['kind'] === $rule['kind'] && (float) $row['value'] === (float) $rule['value'] ) {
				$methods[] = $row['method'];
			}
		}
		return $methods;
	}

	/**
	 * Script that refreshes totals when the shopper switches the payment method.
	 */
	public static function enqueue() {
		if ( ! is_checkout() && ! is_cart() ) {
			return;
		}

		$labels = array();
		foreach ( Repository::active_of( array( 'bxgy', 'cheapest', 'spend', 'payment' ) ) as $campaign ) {
			$labels[ Cart::code( $campaign->id ) ] = $campaign->label();
		}
		if ( ! $labels ) {
			return;
		}

		$blocks = has_block( 'woocommerce/checkout' ) || has_block( 'woocommerce/cart' );
		wp_enqueue_script(
			'campaignsmith-checkout',
			CAMPAIGNSMITH_URL . 'assets/js/checkout.js',
			$blocks ? array( 'wp-data', 'wc-blocks-checkout' ) : array( 'jquery' ),
			CAMPAIGNSMITH_VERSION,
			true
		);
		wp_localize_script(
			'campaignsmith-checkout',
			'campaignsmithCheckout',
			array(
				'labels'   => $labels,
				'payment'  => (bool) Repository::active_of( array( 'payment' ) ),
				'checkout' => is_checkout() && ! is_wc_endpoint_url(),
				'chosen'   => self::chosen(),
			)
		);
		Display::enqueue_style();
	}

	/**
	 * Let the checkout block report the chosen method.
	 */
	public static function register_store_api() {
		if ( function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			woocommerce_store_api_register_update_callback(
				array(
					'namespace' => 'campaignsmith-discount-campaigns-for-woocommerce',
					'callback'  => array( __CLASS__, 'on_method_update' ),
				)
			);
		}
	}

	/**
	 * Method reported by the checkout block.
	 *
	 * @param array $data Posted data.
	 */
	public static function on_method_update( $data ) {
		if ( WC()->session && isset( $data['payment_method'] ) && is_string( $data['payment_method'] ) ) {
			WC()->session->set( 'chosen_payment_method', sanitize_text_field( $data['payment_method'] ) );
		}
	}

	/**
	 * Price a block checkout order with the method it is really paid with, before totals are calculated.
	 *
	 * @param \WC_Customer     $customer Customer.
	 * @param \WP_REST_Request $request  Request.
	 */
	public static function on_place_order( $customer, $request ) {
		$method = $request->get_param( 'payment_method' );
		if ( 'POST' === $request->get_method() && WC()->session && is_string( $method ) && '' !== $method ) {
			WC()->session->set( 'chosen_payment_method', sanitize_text_field( $method ) );
		}
	}

	/**
	 * An order discounted for a payment method can only be paid with that method later on.
	 *
	 * @param array $gateways Available gateways.
	 * @return array
	 */
	public static function lock_order_pay( $gateways ) {
		if ( ! is_array( $gateways ) || is_admin() || ! did_action( 'wp' ) || ! is_wc_endpoint_url( 'order-pay' ) ) {
			return $gateways;
		}
		$order = wc_get_order( absint( get_query_var( 'order-pay' ) ) );
		if ( ! $order instanceof \WC_Order ) {
			return $gateways;
		}
		foreach ( $order->get_items() as $item ) {
			$meta = $item->get_meta( Cart::ITEM_META );
			foreach ( is_array( $meta ) ? $meta : array() as $entry ) {
				if ( 'payment' === $entry['kind'] && ! empty( $entry['methods'] ) ) {
					$allowed = array_intersect_key( $gateways, array_flip( $entry['methods'] ) );
					if ( $allowed ) {
						$gateways = $allowed;
					}
				}
			}
		}
		return $gateways;
	}
}
