<?php
/**
 * Fixed discount campaigns: catalogue prices.
 *
 * @package CampaignSmith
 */

namespace CampaignSmith;

defined( 'ABSPATH' ) || exit;

/**
 * Lowers the displayed and charged price of covered products.
 */
final class Pricing {

	/**
	 * Memoized results.
	 *
	 * @var array
	 */
	private static $memo = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_product_get_price', array( __CLASS__, 'filter_price' ), 99, 2 );
		add_filter( 'woocommerce_product_get_sale_price', array( __CLASS__, 'filter_sale_price' ), 99, 2 );
		add_filter( 'woocommerce_product_variation_get_price', array( __CLASS__, 'filter_price' ), 99, 2 );
		add_filter( 'woocommerce_product_variation_get_sale_price', array( __CLASS__, 'filter_sale_price' ), 99, 2 );
		add_filter( 'woocommerce_variation_prices_price', array( __CLASS__, 'filter_variation_price' ), 99, 2 );
		add_filter( 'woocommerce_variation_prices_sale_price', array( __CLASS__, 'filter_variation_sale_price' ), 99, 2 );
		add_filter( 'woocommerce_get_variation_prices_hash', array( __CLASS__, 'filter_variation_hash' ), 99, 2 );
		add_filter( 'woocommerce_product_is_on_sale', array( __CLASS__, 'filter_is_on_sale' ), 99, 2 );
	}

	/**
	 * Forget memoized prices.
	 */
	public static function flush() {
		self::$memo = array();
	}

	/**
	 * Whether prices are filtered at all on this request.
	 *
	 * @return bool
	 */
	private static function enabled() {
		return Plugin::is_storefront() && Repository::active_of( array( 'fixed' ) );
	}

	/**
	 * Parent product ID, which campaign scopes refer to.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return int
	 */
	public static function scope_id( $product ) {
		return $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
	}

	/**
	 * Whether the store owner put the product on sale, campaigns aside.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return bool
	 */
	public static function is_natively_on_sale( $product ) {
		return ! $product->is_type( array( 'variable', 'grouped' ) ) && $product->is_on_sale( 'edit' );
	}

	/**
	 * Best fixed discount for a product at a given price.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param mixed       $price   Price before the campaign.
	 * @return array|null campaign, price and discount per unit.
	 */
	public static function best( $product, $price ) {
		if ( ! is_numeric( $price ) || $price <= 0 || ! $product instanceof \WC_Product || $product->is_type( array( 'variable', 'grouped' ) ) ) {
			return null;
		}

		$price = (float) $price;
		$key   = $product->get_id() . '|' . $price;
		if ( $product->get_id() && array_key_exists( $key, self::$memo ) ) {
			return self::$memo[ $key ];
		}

		$best     = null;
		$decimals = wc_get_price_decimals();

		foreach ( Repository::for_product( self::scope_id( $product ) ) as $campaign ) {
			if ( 'fixed' !== $campaign->type || ( $campaign->options['exclude_sale'] && self::is_natively_on_sale( $product ) ) ) {
				continue;
			}
			if ( 'amount' === $campaign->rules['kind'] ) {
				$new = $price - $campaign->rules['value'];
				// An amount that swallows the whole price is almost certainly a mistake: never give the product away.
				if ( $new <= 0 ) {
					continue;
				}
			} else {
				$new = $price * ( 100 - $campaign->rules['value'] ) / 100;
			}
			$new = max( 0, round( $new, $decimals ) );
			if ( $new < $price && ( null === $best || $new < $best['price'] ) ) {
				$best = array(
					'campaign' => $campaign,
					'price'    => $new,
					'discount' => $price - $new,
				);
			}
		}

		if ( $product->get_id() ) {
			self::$memo[ $key ] = $best;
		}
		return $best;
	}

	/**
	 * Price for a product, as the string WooCommerce expects.
	 *
	 * @param mixed       $price   Price before the campaign.
	 * @param \WC_Product $product Product.
	 * @return mixed
	 */
	private static function apply( $price, $product ) {
		$best = self::best( $product, $price );
		return $best ? wc_format_decimal( $best['price'], wc_get_price_decimals() ) : $price;
	}

	/**
	 * Price filter.
	 *
	 * @param mixed       $price   Price.
	 * @param \WC_Product $product Product.
	 * @return mixed
	 */
	public static function filter_price( $price, $product ) {
		return self::enabled() ? self::apply( $price, $product ) : $price;
	}

	/**
	 * Sale price filter: a discounted product is on sale at its campaign price.
	 *
	 * @param mixed       $sale_price Sale price.
	 * @param \WC_Product $product    Product.
	 * @return mixed
	 */
	public static function filter_sale_price( $sale_price, $product ) {
		if ( ! self::enabled() ) {
			return $sale_price;
		}
		$best = self::best( $product, $product->get_price( 'edit' ) );
		return $best ? wc_format_decimal( $best['price'], wc_get_price_decimals() ) : $sale_price;
	}

	/**
	 * Variation price within a variable product's price range.
	 *
	 * @param mixed       $price     Price.
	 * @param \WC_Product $variation Variation.
	 * @return mixed
	 */
	public static function filter_variation_price( $price, $variation ) {
		return self::filter_price( $price, $variation );
	}

	/**
	 * Variation sale price within a variable product's price range.
	 *
	 * @param mixed       $sale_price Sale price.
	 * @param \WC_Product $variation  Variation.
	 * @return mixed
	 */
	public static function filter_variation_sale_price( $sale_price, $variation ) {
		return self::filter_sale_price( $sale_price, $variation );
	}

	/**
	 * Keep cached price ranges separate per set of running campaigns.
	 *
	 * @param array       $hash    Hash parts.
	 * @param \WC_Product $product Variable product.
	 * @return array
	 */
	public static function filter_variation_hash( $hash, $product ) {
		if ( self::enabled() ) {
			$parts = array();
			foreach ( Repository::for_product( $product->get_id() ) as $campaign ) {
				if ( 'fixed' === $campaign->type ) {
					$parts[] = array( $campaign->id, $campaign->rules, $campaign->options['exclude_sale'] );
				}
			}
			if ( $parts ) {
				$hash[] = array( 'campaignsmith', $parts );
			}
		}
		return $hash;
	}

	/**
	 * On-sale flag, regardless of the product's own sale schedule.
	 *
	 * @param bool        $on_sale Flag.
	 * @param \WC_Product $product Product.
	 * @return bool
	 */
	public static function filter_is_on_sale( $on_sale, $product ) {
		if ( $on_sale || ! self::enabled() ) {
			return $on_sale;
		}
		return null !== self::best( $product, $product->get_price( 'edit' ) );
	}
}
