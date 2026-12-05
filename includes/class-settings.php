<?php
/**
 * Plugin settings.
 *
 * @package CampaignSmith
 */

namespace CampaignSmith;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the settings option.
 */
final class Settings {

	const OPTION = 'campaignsmith_settings';

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'show_loop'            => true,
			'show_single'          => true,
			'show_cart'            => true,
			'badge_position'       => 'left',
			'badge_color'          => '#c2410c',
			'badge_text_color'     => '#ffffff',
			'track_views'          => true,
			'combine_with_coupons' => true,
			'brand_taxonomy'       => '',
			'delete_data'          => false,
		);
	}

	/**
	 * All settings.
	 *
	 * @return array
	 */
	public static function all() {
		return array_merge( self::defaults(), array_intersect_key( (array) get_option( self::OPTION, array() ), self::defaults() ) );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Sanitize and save.
	 *
	 * @param array $input Raw values.
	 * @return array Saved settings.
	 */
	public static function update( $input ) {
		$clean = self::all();

		foreach ( self::defaults() as $key => $default ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$value = $input[ $key ];

			if ( is_bool( $default ) ) {
				$clean[ $key ] = rest_sanitize_boolean( $value );
			} elseif ( 'badge_position' === $key ) {
				$clean[ $key ] = in_array( $value, array( 'left', 'right', 'below' ), true ) ? $value : $default;
			} elseif ( 'brand_taxonomy' === $key ) {
				$clean[ $key ] = array_key_exists( $value, self::brand_taxonomies() ) ? $value : '';
			} else {
				$color         = sanitize_hex_color( $value );
				$clean[ $key ] = $color ? $color : $default;
			}
		}

		update_option( self::OPTION, $clean );
		return $clean;
	}

	/**
	 * Product taxonomies that can act as brands.
	 *
	 * @return array Taxonomy name => label.
	 */
	public static function brand_taxonomies() {
		$list = array();
		foreach ( get_object_taxonomies( 'product', 'objects' ) as $taxonomy ) {
			if ( ! in_array( $taxonomy->name, array( 'product_type', 'product_visibility', 'product_cat', 'product_shipping_class', 'pos_product_visibility' ), true ) ) {
				$list[ $taxonomy->name ] = $taxonomy->label;
			}
		}
		return $list;
	}

	/**
	 * Taxonomy used for the brand scope, or an empty string when the store has none.
	 *
	 * @return string
	 */
	public static function brand_taxonomy() {
		$chosen = self::get( 'brand_taxonomy' );
		if ( $chosen && taxonomy_exists( $chosen ) ) {
			return $chosen;
		}
		foreach ( array( 'product_brand', 'pwb-brand', 'yith_product_brand', 'berocket_brand', 'pa_marka', 'pa_brand' ) as $candidate ) {
			if ( taxonomy_exists( $candidate ) ) {
				return $candidate;
			}
		}
		return '';
	}
}
