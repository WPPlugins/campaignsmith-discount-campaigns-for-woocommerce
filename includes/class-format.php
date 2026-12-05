<?php
/**
 * Text formatting helpers.
 *
 * @package CampaignSmith
 */

namespace CampaignSmith;

defined( 'ABSPATH' ) || exit;

/**
 * Formats percentages, amounts and dates as plain text.
 */
final class Format {

	/**
	 * Clean single-line text.
	 *
	 * Unlike sanitize_text_field(), texts such as "Summer %30" keep their percentage: that function
	 * takes "%30" for a URL-encoded octet and removes it.
	 *
	 * @param mixed $value Raw text.
	 * @param int   $max   Maximum length.
	 * @return string
	 */
	public static function clean( $value, $max ) {
		$value = is_scalar( $value ) ? wp_check_invalid_utf8( (string) $value ) : '';
		$value = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $value ) ) );
		return mb_substr( $value, 0, $max );
	}

	/**
	 * Percentage, e.g. 12.5%.
	 *
	 * @param float $value Value.
	 * @return string
	 */
	public static function percent( $value ) {
		$number = wc_format_localized_decimal( wc_format_decimal( $value, 2, true ) );
		/* translators: %s: number. Percentage format, e.g. "%s%%" gives 30% and "%%%s" gives %30. */
		return sprintf( _x( '%s%%', 'percentage format', 'campaignsmith-discount-campaigns-for-woocommerce' ), $number );
	}

	/**
	 * Amount with the store currency, without markup or needless decimals.
	 *
	 * @param float $value Value.
	 * @return string
	 */
	public static function amount( $value ) {
		$args = floor( $value ) === (float) $value ? array( 'decimals' => 0 ) : array();
		return trim( html_entity_decode( wp_strip_all_tags( wc_price( $value, $args ) ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * A discount of either kind.
	 *
	 * @param string $kind  percent or amount.
	 * @param float  $value Value.
	 * @return string
	 */
	public static function discount( $kind, $value ) {
		return 'amount' === $kind ? self::amount( $value ) : self::percent( $value );
	}

	/**
	 * UTC datetime in the site's format and timezone.
	 *
	 * @param string|null $utc MySQL datetime.
	 * @return string
	 */
	public static function date( $utc ) {
		if ( ! $utc ) {
			return '';
		}
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $utc . ' UTC' ) );
	}
}
