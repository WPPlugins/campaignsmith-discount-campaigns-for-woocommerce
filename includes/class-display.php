<?php
/**
 * Campaign information on the storefront.
 *
 * @package CampaignSmith
 */

namespace CampaignSmith;

defined( 'ABSPATH' ) || exit;

/**
 * Badges in product lists and a campaign box on product pages.
 */
final class Display {

	/**
	 * Products whose campaign box was already printed.
	 *
	 * @var array
	 */
	private static $printed = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );

		// Classic templates and shortcodes.
		add_action( 'woocommerce_before_shop_loop_item_title', array( __CLASS__, 'loop_badges' ), 9 );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'single_box' ), 25 );
		add_action( 'woocommerce_before_add_to_cart_form', array( __CLASS__, 'single_box' ), 5 );

		// Blocks.
		add_filter( 'render_block_woocommerce/product-image', array( __CLASS__, 'block_image_badges' ), 10, 3 );
		add_filter( 'woocommerce_blocks_product_grid_item_html', array( __CLASS__, 'block_grid_badges' ), 10, 3 );
	}

	/**
	 * Register and enqueue the stylesheet.
	 */
	public static function enqueue_style() {
		wp_enqueue_style( 'campaignsmith-front', CAMPAIGNSMITH_URL . 'assets/css/front.css', array(), CAMPAIGNSMITH_VERSION );
	}

	/**
	 * Front-end assets.
	 */
	public static function enqueue() {
		if ( Repository::active() && ( Settings::get( 'show_loop' ) || Settings::get( 'show_single' ) ) ) {
			self::enqueue_style();
			$settings = Settings::all();
			wp_add_inline_style(
				'campaignsmith-front',
				sprintf(
					':root{--campaignsmith-bg:%1$s;--campaignsmith-fg:%2$s}',
					sanitize_hex_color( $settings['badge_color'] ),
					sanitize_hex_color( $settings['badge_text_color'] )
				)
			);
		}
	}

	/**
	 * Campaigns to show for a product.
	 *
	 * @param int $product_id Product ID.
	 * @return Campaign[]
	 */
	private static function visible( $product_id ) {
		if ( ! $product_id || ! Plugin::is_storefront() ) {
			return array();
		}
		$product = wc_get_product( $product_id );
		if ( ! $product || $product->is_type( array( 'grouped', 'external' ) ) ) {
			return array();
		}

		$best = self::best_fixed_id( $product );
		return array_filter(
			Repository::for_product( Pricing::scope_id( $product ) ),
			static function ( $campaign ) use ( $product, $best ) {
				if ( ! $campaign->options['show_badge'] ) {
					return false;
				}
				// Only the fixed discount that really applies is announced.
				if ( 'fixed' === $campaign->type ) {
					return in_array( $campaign->id, $best, true );
				}
				return ! ( $campaign->options['exclude_sale'] && Pricing::is_natively_on_sale( $product ) );
			}
		);
	}

	/**
	 * Fixed campaigns applied to the product or its variations.
	 *
	 * @param \WC_Product $product Product.
	 * @return int[]
	 */
	private static function best_fixed_id( $product ) {
		if ( ! Repository::active_of( array( 'fixed' ) ) ) {
			return array();
		}
		$products = array( $product );
		if ( $product->is_type( 'variable' ) ) {
			$products = array_filter( array_map( 'wc_get_product', $product->get_visible_children() ) );
		}
		$ids = array();
		foreach ( $products as $item ) {
			$best = Pricing::best( $item, $item->get_price( 'edit' ) );
			if ( $best ) {
				$ids[] = $best['campaign']->id;
			}
		}
		return array_unique( $ids );
	}

	/**
	 * Badges markup.
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	private static function badges( $product_id ) {
		if ( ! Settings::get( 'show_loop' ) ) {
			return '';
		}
		$html = '';
		foreach ( self::visible( $product_id ) as $campaign ) {
			$html .= sprintf(
				'<span class="campaignsmith-badge" style="%1$s">%2$s</span>',
				esc_attr( self::color_style( $campaign ) ),
				esc_html( $campaign->label() )
			);
		}
		return $html ? sprintf( '<span class="campaignsmith-badges is-%1$s">%2$s</span>', esc_attr( Settings::get( 'badge_position' ) ), $html ) : '';
	}

	/**
	 * Style attribute for a campaign with its own color.
	 *
	 * @param Campaign $campaign Campaign.
	 * @return string
	 */
	private static function color_style( $campaign ) {
		$color = $campaign->options['badge_color'] ? sanitize_hex_color( $campaign->options['badge_color'] ) : '';
		return $color ? '--campaignsmith-bg:' . $color : '';
	}

	/**
	 * Badges in classic loops.
	 */
	public static function loop_badges() {
		global $product;
		// Block themes replay this hook while rendering blocks; those get their badges on the image block.
		if ( $product instanceof \WC_Product && ! doing_filter( 'render_block' ) ) {
			echo wp_kses_post( self::badges( $product->get_id() ) );
		}
	}

	/**
	 * Badges on the product image block.
	 *
	 * @param string    $content Block HTML.
	 * @param array     $block   Block.
	 * @param \WP_Block $instance Instance.
	 * @return string
	 */
	public static function block_image_badges( $content, $block, $instance = null ) {
		$product_id = $instance instanceof \WP_Block && isset( $instance->context['postId'] ) ? (int) $instance->context['postId'] : 0;
		$badges     = '' !== trim( $content ) ? self::badges( $product_id ) : '';
		if ( '' === $badges ) {
			return $content;
		}
		$end = strrpos( $content, '</div>' );
		return false === $end ? $content . $badges : substr_replace( $content, $badges, $end, 0 );
	}

	/**
	 * Badges in the product grid blocks.
	 *
	 * @param string      $html    Item HTML.
	 * @param object      $data    Item data.
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	public static function block_grid_badges( $html, $data, $product ) {
		$badges = self::badges( $product->get_id() );
		return $badges ? preg_replace( '/(<li\b[^>]*>)/', '$1' . str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), $badges ), $html, 1 ) : $html;
	}

	/**
	 * Campaign box on the product page.
	 */
	public static function single_box() {
		global $product;
		if ( ! $product instanceof \WC_Product || ! Settings::get( 'show_single' ) || ! is_product() ) {
			return;
		}
		$product_id = $product->get_id();
		if ( isset( self::$printed[ $product_id ] ) || get_queried_object_id() !== $product_id ) {
			return;
		}
		$campaigns = self::visible( $product_id );
		if ( ! $campaigns ) {
			return;
		}
		self::$printed[ $product_id ] = true;

		echo '<div class="campaignsmith-box">';
		foreach ( $campaigns as $campaign ) {
			printf( '<div class="campaignsmith-box__item" style="%s">', esc_attr( self::color_style( $campaign ) ) );
			echo '<strong class="campaignsmith-box__label">' . esc_html( $campaign->label() ) . '</strong>';
			foreach ( $campaign->explain() as $line ) {
				echo '<span class="campaignsmith-box__text">' . esc_html( $line ) . '</span>';
			}
			if ( $campaign->end_at ) {
				/* translators: %s: date and time. */
				echo '<span class="campaignsmith-box__date">' . esc_html( sprintf( __( 'Valid until %s', 'campaignsmith-discount-campaigns-for-woocommerce' ), Format::date( $campaign->end_at ) ) ) . '</span>';
			}
			echo '</div>';
		}
		echo '</div>';
	}
}
