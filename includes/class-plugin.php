<?php
/**
 * Plugin bootstrap.
 *
 * @package CampaignSmith
 */

namespace CampaignSmith;

defined( 'ABSPATH' ) || exit;

/**
 * Wires every component together.
 */
final class Plugin {

	/**
	 * Start the plugin once WooCommerce is available.
	 */
	public static function boot() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'missing_woocommerce_notice' ) );
			return;
		}

		Install::maybe_upgrade();

		Pricing::init();
		Cart::init();
		Payment::init();
		Display::init();
		Tracker::init();
		Rest::init();

		if ( is_admin() ) {
			Admin::init();
		}
	}

	/**
	 * Tell administrators that WooCommerce is required.
	 */
	public static function missing_woocommerce_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'CampaignSmith – Discount Campaigns for WooCommerce needs WooCommerce to be installed and active.', 'campaignsmith-discount-campaigns-for-woocommerce' )
		);
	}

	/**
	 * Whether the current request is a shopper-facing one, where campaign prices apply.
	 *
	 * Admin screens, the management REST API, cron and WP-CLI always see catalogue prices, so
	 * that a campaign price can never be saved back on a product or leak into an integration.
	 *
	 * @return bool
	 */
	public static function is_storefront() {
		static $is_storefront = null;

		if ( null === $is_storefront ) {
			$is_storefront = self::detect_storefront();
		}

		/**
		 * Filters whether campaigns apply to the current request.
		 *
		 * @since 1.0.0
		 * @param bool $is_storefront Whether this is a shopper-facing request.
		 */
		return (bool) apply_filters( 'campaignsmith_is_storefront', $is_storefront );
	}

	/**
	 * Detect the request context.
	 *
	 * @return bool
	 */
	private static function detect_storefront() {
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() ) {
			return false;
		}

		if ( wp_doing_ajax() ) {
			$referer = wp_get_raw_referer();
			return ! $referer || 0 !== strpos( $referer, admin_url() );
		}

		if ( is_admin() ) {
			return false;
		}

		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only used to identify the route.
		$route = isset( $_GET['rest_route'] ) ? sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ) : '';

		$is_rest = '' !== $route || false !== strpos( $uri, '/' . trailingslashit( rest_get_url_prefix() ) );
		if ( $is_rest ) {
			return false !== strpos( '' !== $route ? $route : $uri, '/wc/store' );
		}

		return true;
	}
}
