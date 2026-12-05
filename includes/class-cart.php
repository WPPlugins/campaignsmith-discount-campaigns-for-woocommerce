<?php
/**
 * Cart integration.
 *
 * @package CampaignSmith
 */

namespace CampaignSmith;

defined( 'ABSPATH' ) || exit;

/**
 * Turns engine results into virtual coupons, so that taxes, refunds and reports stay correct per line.
 */
final class Cart {

	const COUPON_TYPE = 'campaignsmith';
	const CODE_PREFIX = 'campaignsmith-';
	const ITEM_META   = '_campaignsmith';

	/**
	 * Latest engine result.
	 *
	 * @var array|null
	 */
	private static $result = null;

	/**
	 * Fixed discounts by cart item key.
	 *
	 * @var array
	 */
	private static $fixed = array();

	/**
	 * Whether coupons are temporarily allowed although the store disabled them.
	 *
	 * @var bool
	 */
	private static $force = false;

	/**
	 * Whether the store itself allows coupons.
	 *
	 * @var bool
	 */
	private static $store_allows = true;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_cart_loaded_from_session', array( __CLASS__, 'on_cart_loaded' ), 20 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'sync' ), 99999 );
		add_action( 'woocommerce_after_calculate_totals', array( __CLASS__, 'stop_forcing' ) );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'start_forcing' ), 0 );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'stop_forcing' ), 2 );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'before_store_api' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'after_store_api' ) );

		add_filter( 'woocommerce_coupons_enabled', array( __CLASS__, 'filter_coupons_enabled' ), 9999 );
		add_filter( 'woocommerce_coupon_discount_types', array( __CLASS__, 'register_type' ) );
		add_filter( 'woocommerce_cart_coupon_types', array( __CLASS__, 'register_cart_type' ) );
		add_filter( 'woocommerce_get_shop_coupon_data', array( __CLASS__, 'virtual_coupon' ), 10, 2 );
		add_filter( 'woocommerce_coupon_is_valid', array( __CLASS__, 'validate_coupon' ), 9999, 3 );
		add_filter( 'woocommerce_coupon_custom_discounts_array', array( __CLASS__, 'distribute' ), 10, 2 );
		add_filter( 'woocommerce_order_recalculate_coupons_coupon_object', array( __CLASS__, 'restore_order_coupon' ), 10, 2 );

		add_filter( 'woocommerce_cart_totals_coupon_label', array( __CLASS__, 'coupon_label' ), 10, 2 );
		add_filter( 'woocommerce_cart_totals_coupon_html', array( __CLASS__, 'coupon_html' ), 10, 3 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'item_data' ), 10, 2 );

		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'store_on_order_item' ), 10, 2 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hide_item_meta' ) );
		add_action( 'woocommerce_after_order_itemmeta', array( __CLASS__, 'admin_item_note' ), 10, 2 );
	}

	/**
	 * Campaign ID behind a coupon code.
	 *
	 * @param mixed $code Coupon code.
	 * @return int 0 when the code is not ours.
	 */
	public static function campaign_id( $code ) {
		return is_string( $code ) && preg_match( '/^' . self::CODE_PREFIX . '([1-9]\d*)$/', $code, $match ) ? (int) $match[1] : 0;
	}

	/**
	 * Coupon code of a campaign.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return string
	 */
	public static function code( $campaign_id ) {
		return self::CODE_PREFIX . (int) $campaign_id;
	}

	/**
	 * Refresh applied campaigns when the cart is restored, e.g. after one ended between two visits.
	 *
	 * @param \WC_Cart $cart Cart.
	 */
	public static function on_cart_loaded( $cart ) {
		if ( ! Plugin::is_storefront() || $cart->is_empty() ) {
			return;
		}
		$before = $cart->get_applied_coupons();
		self::sync( $cart );
		self::stop_forcing();
		if ( $before !== $cart->get_applied_coupons() ) {
			$cart->calculate_totals();
		}
	}

	/**
	 * Recalculate and apply the campaigns of the cart.
	 *
	 * @param \WC_Cart $cart Cart.
	 */
	public static function sync( $cart ) {
		$applied = $cart->get_applied_coupons();
		$real    = array_values(
			array_filter(
				$applied,
				static function ( $code ) {
					return ! self::campaign_id( $code );
				}
			)
		);

		self::$result = array();
		self::$fixed  = array();

		if ( Plugin::is_storefront() ) {
			$lines = self::lines( $cart );
			if ( ! $real || Settings::get( 'combine_with_coupons' ) ) {
				self::$result = Engine::calculate( $lines, Payment::chosen(), wc_get_price_decimals() );
			}
		}

		$codes = array_map( array( __CLASS__, 'code' ), array_keys( self::$result ) );
		$new   = array_merge( $codes, $real );
		if ( $new !== $applied ) {
			$cart->set_applied_coupons( $new );
		}
		if ( $codes ) {
			self::start_forcing();
		}
	}

	/**
	 * Engine input for the cart.
	 *
	 * @param \WC_Cart $cart Cart.
	 * @return array
	 */
	private static function lines( $cart ) {
		$lines = array();
		foreach ( $cart->get_cart() as $key => $item ) {
			$product = isset( $item['data'] ) ? $item['data'] : null;
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			$best = Pricing::best( $product, $product->get_price( 'edit' ) );
			if ( $best ) {
				self::$fixed[ $key ] = array(
					'campaign' => $best['campaign'],
					'qty'      => (float) $item['quantity'],
					'discount' => $best['discount'] * (float) $item['quantity'],
				);
			}
			$lines[ $key ] = array(
				'unit'      => (float) $product->get_price(),
				'qty'       => (float) $item['quantity'],
				'on_sale'   => Pricing::is_natively_on_sale( $product ),
				'campaigns' => Repository::for_product( Pricing::scope_id( $product ) ),
				'fixed'     => $best ? $best['campaign'] : null,
			);
		}
		return $lines;
	}

	/**
	 * Latest result, calculated on demand.
	 *
	 * @return array
	 */
	private static function result() {
		if ( null === self::$result && WC()->cart ) {
			self::sync( WC()->cart );
			self::stop_forcing();
		}
		return (array) self::$result;
	}

	/**
	 * Campaigns that gave something on a cart line.
	 *
	 * @param string $key Cart item key.
	 * @return array List of campaign, qty, discount and kind.
	 */
	public static function line_campaigns( $key ) {
		$result = self::result();
		$list   = array();

		if ( isset( self::$fixed[ $key ] ) ) {
			$list[] = self::$fixed[ $key ] + array( 'kind' => 'price' );
		}

		$active = Repository::active();
		foreach ( $result as $campaign_id => $lines ) {
			if ( isset( $lines[ $key ], $active[ $campaign_id ] ) ) {
				$list[] = $lines[ $key ] + array(
					'campaign' => $active[ $campaign_id ],
					'kind'     => in_array( $active[ $campaign_id ]->type, array( 'payment', 'spend' ), true ) ? $active[ $campaign_id ]->type : 'group',
				);
			}
		}
		return $list;
	}

	/*
	 * Stores with coupons disabled.
	 */

	/**
	 * Allow our virtual coupons from here on.
	 */
	public static function start_forcing() {
		self::$force = Plugin::is_storefront();
	}

	/**
	 * Back to the store's own coupon setting.
	 */
	public static function stop_forcing() {
		if ( ! self::$in_store_api ) {
			self::$force = false;
		}
	}

	/**
	 * Whether a Store API callback is running.
	 *
	 * @var bool
	 */
	private static $in_store_api = false;

	/**
	 * Allow our coupons during Store API cart and checkout requests, except coupon entry itself.
	 *
	 * @param mixed            $response Response.
	 * @param array            $handler  Handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function before_store_api( $response, $handler, $request ) {
		$route = $request->get_route();
		if ( 0 === strpos( $route, '/wc/store/' ) && false === strpos( $route, 'coupon' ) && false === strpos( $route, '/batch' ) ) {
			self::$in_store_api = true;
			self::$force        = true;
		}
		return $response;
	}

	/**
	 * End of a Store API callback.
	 *
	 * @param mixed $response Response.
	 * @return mixed
	 */
	public static function after_store_api( $response ) {
		self::$in_store_api = false;
		self::$force        = false;
		return $response;
	}

	/**
	 * Coupons-enabled filter.
	 *
	 * @param bool $enabled Whether the store allows coupons.
	 * @return bool
	 */
	public static function filter_coupons_enabled( $enabled ) {
		self::$store_allows = (bool) $enabled;
		return self::$force ? true : $enabled;
	}

	/*
	 * Virtual coupon.
	 */

	/**
	 * Register the discount type, hidden from the coupon screens.
	 *
	 * @param array $types Types.
	 * @return array
	 */
	public static function register_type( $types ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'shop_coupon' !== $screen->post_type ) {
			$types[ self::COUPON_TYPE ] = __( 'Campaign', 'campaignsmith-discount-campaigns-for-woocommerce' );
		}
		return $types;
	}

	/**
	 * Treat the type as a cart-wide one.
	 *
	 * @param array $types Types.
	 * @return array
	 */
	public static function register_cart_type( $types ) {
		$types[] = self::COUPON_TYPE;
		return $types;
	}

	/**
	 * Provide the coupon on the fly.
	 *
	 * @param mixed $data Coupon data.
	 * @param mixed $code Code.
	 * @return mixed
	 */
	public static function virtual_coupon( $data, $code ) {
		if ( ! self::campaign_id( $code ) ) {
			return $data;
		}
		return array(
			'discount_type' => self::COUPON_TYPE,
			'amount'        => 0,
		);
	}

	/**
	 * Our coupons are valid only while the engine grants them, and never in the order editor.
	 *
	 * @param bool          $valid     Valid.
	 * @param \WC_Coupon    $coupon    Coupon.
	 * @param \WC_Discounts $discounts Discounts.
	 * @return bool
	 */
	public static function validate_coupon( $valid, $coupon, $discounts = null ) {
		$campaign_id = self::campaign_id( $coupon->get_code() );
		if ( $campaign_id ) {
			$in_cart = $discounts instanceof \WC_Discounts && $discounts->get_object() instanceof \WC_Cart;
			return $in_cart && isset( self::result()[ $campaign_id ] );
		}
		if ( $valid && self::$force && ! self::$store_allows && 'yes' !== get_option( 'woocommerce_enable_coupons' ) ) {
			return false;
		}
		return $valid;
	}

	/**
	 * Give every line exactly what the engine calculated.
	 *
	 * @param array      $discounts Discounts by item key, in cents.
	 * @param \WC_Coupon $coupon    Coupon.
	 * @return array
	 */
	public static function distribute( $discounts, $coupon ) {
		$campaign_id = self::campaign_id( $coupon->get_code() );
		if ( ! $campaign_id || ! is_array( $discounts ) ) {
			return $discounts;
		}

		foreach ( array_keys( $discounts ) as $key ) {
			$amount = 0;
			if ( isset( self::$result[ $campaign_id ][ $key ] ) ) {
				$amount = self::$result[ $campaign_id ][ $key ]['discount'];
			} elseif ( is_int( $key ) ) {
				$amount = self::order_item_discount( $key, $campaign_id );
			}
			$discounts[ $key ] = (int) round( wc_add_number_precision( $amount ) );
		}
		return $discounts;
	}

	/**
	 * Discount stored on an order item, scaled when its quantity was lowered afterwards.
	 *
	 * @param int $item_id     Order item ID.
	 * @param int $campaign_id Campaign ID.
	 * @return float
	 */
	private static function order_item_discount( $item_id, $campaign_id ) {
		$item = \WC_Order_Factory::get_order_item( $item_id );
		$meta = $item instanceof \WC_Order_Item_Product ? $item->get_meta( self::ITEM_META ) : null;
		if ( ! is_array( $meta ) || empty( $meta[ $campaign_id ] ) || 'price' === $meta[ $campaign_id ]['kind'] ) {
			return 0;
		}
		$saved = $meta[ $campaign_id ];
		$scale = $saved['line_qty'] > 0 ? min( 1, $item->get_quantity() / $saved['line_qty'] ) : 1;
		return $saved['discount'] * $scale;
	}

	/**
	 * Keep the per-line distribution when an order's coupons are recalculated.
	 *
	 * @param \WC_Coupon $coupon Temporary coupon.
	 * @param string     $code   Code.
	 * @return \WC_Coupon
	 */
	public static function restore_order_coupon( $coupon, $code ) {
		if ( $coupon && self::campaign_id( $code ) ) {
			$coupon->set_discount_type( self::COUPON_TYPE );
			$coupon->set_amount( 0 );
		}
		return $coupon;
	}

	/*
	 * Presentation.
	 */

	/**
	 * Label in the cart totals.
	 *
	 * @param string     $label  Label.
	 * @param \WC_Coupon $coupon Coupon.
	 * @return string
	 */
	public static function coupon_label( $label, $coupon ) {
		$campaign_id = self::campaign_id( is_object( $coupon ) ? $coupon->get_code() : $coupon );
		$active      = Repository::active();
		if ( ! $campaign_id || ! isset( $active[ $campaign_id ] ) ) {
			return $label;
		}
		/* translators: %s: campaign label. */
		return esc_html( sprintf( __( 'Campaign: %s', 'campaignsmith-discount-campaigns-for-woocommerce' ), $active[ $campaign_id ]->label() ) );
	}

	/**
	 * No "Remove" link: campaigns apply automatically.
	 *
	 * @param string     $html            Full HTML.
	 * @param \WC_Coupon $coupon          Coupon.
	 * @param string     $discount_amount Amount HTML.
	 * @return string
	 */
	public static function coupon_html( $html, $coupon, $discount_amount ) {
		return self::campaign_id( $coupon->get_code() ) ? $discount_amount : $html;
	}

	/**
	 * Campaign name under the cart line.
	 *
	 * @param array $data Item data.
	 * @param array $item Cart item.
	 * @return array
	 */
	public static function item_data( $data, $item ) {
		if ( empty( $item['key'] ) || ! Settings::get( 'show_cart' ) || ! Plugin::is_storefront() ) {
			return $data;
		}
		$labels = array();
		foreach ( self::line_campaigns( $item['key'] ) as $entry ) {
			$labels[] = $entry['campaign']->label();
		}
		if ( $labels ) {
			$data[] = array(
				'key'   => __( 'Campaign', 'campaignsmith-discount-campaigns-for-woocommerce' ),
				'value' => esc_html( implode( ', ', array_unique( $labels ) ) ),
			);
		}
		return $data;
	}

	/*
	 * Orders.
	 */

	/**
	 * Remember on the order line which campaigns gave what.
	 *
	 * @param \WC_Order_Item_Product $item Order item.
	 * @param string                 $key  Cart item key.
	 */
	public static function store_on_order_item( $item, $key ) {
		$meta = array();
		foreach ( self::line_campaigns( $key ) as $entry ) {
			$campaign = $entry['campaign'];

			$meta[ $campaign->id ] = array(
				'kind'     => $entry['kind'],
				'label'    => $campaign->label(),
				'qty'      => (float) $entry['qty'],
				'line_qty' => (float) $item->get_quantity(),
				'discount' => (float) $entry['discount'],
			);
			if ( 'payment' === $entry['kind'] ) {
				$meta[ $campaign->id ]['methods'] = Payment::equal_methods( $campaign, Payment::chosen() );
			}
		}
		if ( $meta ) {
			$item->update_meta_data( self::ITEM_META, $meta );
		}
	}

	/**
	 * Hide the raw meta in the order editor.
	 *
	 * @param array $hidden Hidden keys.
	 * @return array
	 */
	public static function hide_item_meta( $hidden ) {
		$hidden[] = self::ITEM_META;
		return $hidden;
	}

	/**
	 * Show the campaigns of a line in the order editor.
	 *
	 * @param int            $item_id Item ID.
	 * @param \WC_Order_Item $item    Item.
	 */
	public static function admin_item_note( $item_id, $item ) {
		$meta = $item instanceof \WC_Order_Item_Product ? $item->get_meta( self::ITEM_META ) : null;
		if ( ! is_array( $meta ) ) {
			return;
		}
		foreach ( $meta as $entry ) {
			printf(
				'<div class="campaignsmith-item-note"><strong>%1$s</strong> %2$s (%3$s)</div>',
				esc_html__( 'Campaign:', 'campaignsmith-discount-campaigns-for-woocommerce' ),
				esc_html( $entry['label'] ),
				wp_kses_post( wc_price( -1 * $entry['discount'] ) )
			);
		}
	}
}
