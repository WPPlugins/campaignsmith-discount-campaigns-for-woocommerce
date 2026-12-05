<?php
/**
 * Admin panel.
 *
 * @package CampaignSmith
 */

namespace CampaignSmith;

defined( 'ABSPATH' ) || exit;

/**
 * Menu, assets and the bulk action on the product list.
 */
final class Admin {

	const PAGE        = 'campaignsmith';
	const BULK_ACTION = 'campaignsmith_create';

	/**
	 * Hook suffix of the panel.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'bulk_actions-edit-product', array( __CLASS__, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-product', array( __CLASS__, 'handle_bulk_action' ), 10, 3 );
		add_filter( 'plugin_action_links_' . plugin_basename( CAMPAIGNSMITH_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Menu entry.
	 */
	public static function menu() {
		self::$hook = (string) add_menu_page(
			__( 'Campaigns', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			__( 'Campaigns', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'render' ),
			'dashicons-megaphone',
			'55.7'
		);
	}

	/**
	 * Panel root.
	 */
	public static function render() {
		echo '<div class="wrap csmith-wrap"><h1 class="screen-reader-text">' . esc_html__( 'Campaigns', 'campaignsmith-discount-campaigns-for-woocommerce' ) . '</h1><div id="campaignsmith-app" class="csmith"></div><noscript>' . esc_html__( 'This page needs JavaScript.', 'campaignsmith-discount-campaigns-for-woocommerce' ) . '</noscript></div>';
	}

	/**
	 * Settings link in the plugin list.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Campaigns', 'campaignsmith-discount-campaigns-for-woocommerce' ) . '</a>' );
		return $links;
	}

	/**
	 * Bulk action on the product list.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			$actions[ self::BULK_ACTION ] = __( 'Create a campaign for the selected products', 'campaignsmith-discount-campaigns-for-woocommerce' );
		}
		return $actions;
	}

	/**
	 * Send the selected products to a new campaign form.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action.
	 * @param int[]  $ids      Product IDs.
	 * @return string
	 */
	public static function handle_bulk_action( $redirect, $action, $ids ) {
		if ( self::BULK_ACTION !== $action || ! current_user_can( 'manage_woocommerce' ) ) {
			return $redirect;
		}
		// Kept on the server: hundreds of IDs would not fit in a URL.
		set_transient( self::selection_key(), array_map( 'absint', $ids ), HOUR_IN_SECONDS );
		return admin_url( 'admin.php?page=' . self::PAGE . '&selection=1' );
	}

	/**
	 * Transient that holds the selection of the current user.
	 *
	 * @return string
	 */
	private static function selection_key() {
		return 'campaignsmith_selection_' . get_current_user_id();
	}

	/**
	 * Products handed over by the bulk action, once.
	 *
	 * @return array
	 */
	private static function take_selection() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only opens a prefilled form.
		if ( ! isset( $_GET['selection'] ) ) {
			return array();
		}
		$ids = get_transient( self::selection_key() );
		delete_transient( self::selection_key() );
		return is_array( $ids ) ? Rest::names( 'products', $ids ) : array();
	}

	/**
	 * Assets.
	 *
	 * @param string $hook Current screen.
	 */
	public static function enqueue( $hook ) {
		if ( '' === self::$hook || $hook !== self::$hook ) {
			return;
		}

		wp_enqueue_style( 'campaignsmith-admin', CAMPAIGNSMITH_URL . 'assets/css/admin.css', array(), CAMPAIGNSMITH_VERSION );
		wp_enqueue_script( 'campaignsmith-admin', CAMPAIGNSMITH_URL . 'assets/js/admin.js', array( 'wp-api-fetch' ), CAMPAIGNSMITH_VERSION, true );

		$brands = array();
		foreach ( Settings::brand_taxonomies() as $name => $label ) {
			$brands[] = array(
				'value' => $name,
				'label' => $label . ' (' . $name . ')',
			);
		}
		$gateways = array();
		foreach ( Payment::gateways() as $id => $gateway ) {
			$gateways[] = array(
				'id'      => (string) $id,
				'title'   => $gateway['title'],
				'enabled' => $gateway['enabled'],
			);
		}

		wp_add_inline_script(
			'campaignsmith-admin',
			'window.campaignsmithAdmin = ' . wp_json_encode(
				array(
					'settings'  => Settings::all(),
					'gateways'  => $gateways,
					'brands'    => $brands,
					'hasBrands' => '' !== Settings::brand_taxonomy(),
					'currency'  => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
					/* translators: %s: number. Percentage format, e.g. "%s%%" gives 30% and "%%%s" gives %30. */
					'percent'   => _x( '%s%%', 'percentage format', 'campaignsmith-discount-campaigns-for-woocommerce' ),
					'timezone'  => wp_timezone_string(),
					'locale'    => str_replace( '_', '-', get_user_locale() ),
					'selection' => self::take_selection(),
					'i18n'      => self::strings(),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}

	/**
	 * Texts of the panel.
	 *
	 * @return array
	 */
	private static function strings() {
		return array(
			'title'           => __( 'Campaigns', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'subtitle'        => __( 'Create, schedule and measure the campaigns of your store.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'newCampaign'     => __( 'New campaign', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'editCampaign'    => __( 'Edit campaign', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'settings'        => __( 'Settings', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'close'           => __( 'Close', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'cancel'          => __( 'Cancel', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'save'            => __( 'Save campaign', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'saveSettings'    => __( 'Save settings', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'saved'           => __( 'Campaign saved.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'settingsSaved'   => __( 'Settings saved.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'deleted'         => __( 'Campaign deleted.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'duplicated'      => __( 'Campaign copied. The copy is passive until you switch it on.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'updated'         => __( 'Campaigns updated.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'error'           => __( 'Something went wrong. Please try again.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'retry'           => __( 'Try again', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'loading'         => __( 'Loading…', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'all'             => __( 'All', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'active'          => __( 'Active', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'scheduled'       => __( 'Scheduled', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'passive'         => __( 'Passive', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'ended'           => __( 'Ended', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'past'            => __( 'Past', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'search'          => __( 'Search campaigns', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'allTypes'        => __( 'All types', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'colCampaign'     => __( 'Campaign', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'colDates'        => __( 'Dates', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'colState'        => __( 'Status', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'colViews'        => __( 'Views', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'colOrders'       => __( 'Orders', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'colRevenue'      => __( 'Sales', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'colProduct'      => __( 'Product', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'colQuantity'     => __( 'Units', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'colConversion'   => __( 'Conversion', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'noEnd'           => __( 'No end date', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fromNow'         => __( 'Immediately', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'select'          => __( 'Select', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'selectAll'       => __( 'Select all', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'toggle'          => __( 'Campaign on or off', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'edit'            => __( 'Edit', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'stats'           => __( 'Results', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'duplicate'       => __( 'Copy', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'delete'          => __( 'Delete', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'activate'        => __( 'Switch on', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'deactivate'      => __( 'Switch off', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			/* translators: %s: number of campaigns. */
			'selected'        => __( '%s selected', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			/* translators: %s: campaign name. */
			'confirmDelete'   => __( 'Delete "%s" and all of its results? This cannot be undone.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			/* translators: %s: number of campaigns. */
			'confirmBulk'     => __( 'Delete %s campaigns and all of their results? This cannot be undone.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'discard'         => __( 'You have unsaved changes. Close anyway?', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'empty'           => __( 'No campaigns yet', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'emptyText'       => __( 'Create your first campaign here, or select products in the product list and choose "Create a campaign for the selected products" under bulk actions.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'nothing'         => __( 'No campaigns match these filters.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'previous'        => __( 'Previous', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'next'            => __( 'Next', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			/* translators: 1: current page, 2: number of pages. */
			'page'            => __( 'Page %1$s of %2$s', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'sumActive'       => __( 'Running campaigns', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'sumRevenue'      => __( 'Campaign sales', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'sumOrders'       => __( 'Campaign orders', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'sumDiscount'     => __( 'Discount given', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'sumViews'        => __( 'Product views', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'last30'          => __( 'Last 30 days', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'now'             => __( 'Right now', 'campaignsmith-discount-campaigns-for-woocommerce' ),

			'fName'           => __( 'Campaign name', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fNamePh'         => __( 'E.g. Buy 3 Pay 2 – T-shirts', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fType'           => __( 'Campaign type', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'type_bxgy'       => __( 'Buy N, pay M', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'type_cheapest'   => __( 'Cheapest item discount', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'type_spend'      => __( 'Discount per amount spent', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'hint_spend'      => __( 'E.g. 500 off for every 3,000 spent.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fThreshold'      => __( 'Amount spent', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fSpendAmount'    => __( 'Discount', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fMax'            => __( 'Maximum discount per order (optional)', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fMaxNote'        => __( 'Leave empty for no limit.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'repeatSpend'     => __( 'Repeating (for every step)', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'onceSpend'       => __( 'Once, when the amount is reached', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'spendNote'       => __( 'Counts the campaign products in the cart, after any other campaign discounts.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			/* translators: 1: cart total, 2: discount. */
			'exSpend'         => __( '%1$s → %2$s off', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			/* translators: 1: discount, 2: amount to spend. */
			'autoSpend'       => __( '%1$s off every %2$s', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			/* translators: 1: discount, 2: amount to spend. */
			'autoSpendOnce'   => __( '%1$s off orders of %2$s', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'type_payment'    => __( 'Payment method discount', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'type_fixed'      => __( 'Fixed discount', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'hint_bxgy'       => __( 'E.g. buy 3 pay 2. The cheapest ones are free.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'hint_cheapest'   => __( 'E.g. buy 2, get 50% off the cheaper one.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'hint_payment'    => __( 'E.g. 5% off with bank transfer, 10% off by card.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'hint_fixed'      => __( 'E.g. 30% or 100 off the price of each product.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fBuy'            => __( 'Buy (quantity)', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fPay'            => __( 'Pay (quantity)', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fPercent'        => __( 'Discount on the cheapest (%)', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fRepeat'         => __( 'Repeat mode', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'repeat'          => __( 'Repeating (every N items)', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'once'            => __( 'Once per cart', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			/* translators: 1: quantity in the cart, 2: paid quantity. */
			'exBxgy'          => __( 'Buy %1$s pay %2$s', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			/* translators: 1: quantity in the cart, 2: discounted quantity. */
			'exCheapest'      => __( '%1$s in the cart: cheapest %2$s discounted', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'inCart'          => __( 'In the cart:', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fMethods'        => __( 'Payment methods and discounts', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fMethod'         => __( 'Payment method', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'addMethod'       => __( 'Add payment method', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'remove'          => __( 'Remove', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'chooseMethod'    => __( 'Choose…', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'disabledMethod'  => __( 'disabled', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fKind'           => __( 'Discount type', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'kindPercent'     => __( 'Percentage (%)', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'kindAmount'      => __( 'Fixed amount', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fValue'          => __( 'Discount', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'amountNote'      => __( 'Products cheaper than this amount keep their price.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'payAmountNote'   => __( 'A fixed amount is taken once from the total of the campaign products.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fScope'          => __( 'Applies to', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'scope_all'       => __( 'All products', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'scope_categories' => __( 'Categories', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'scope_brands'    => __( 'Brands', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'scope_products'  => __( 'Selected products', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'pick_categories' => __( 'Search categories', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'pick_brands'     => __( 'Search brands', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'pick_products'   => __( 'Search products by name or SKU', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'noResults'       => __( 'Nothing found.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'noBrands'        => __( 'This store has no brand taxonomy.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'clearAll'        => __( 'Clear all', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			/* translators: %s: number of items. */
			'nSelected'       => __( '%s selected', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			/* translators: %s: number of further items. */
			'showMore'        => __( 'and %s more', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fStart'          => __( 'Start date', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fEnd'            => __( 'End date', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			/* translators: %s: timezone. */
			'dateNote'        => __( 'Leave empty to start immediately or to run without an end. Timezone: %s. The campaign switches itself off at the end date.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fBadge'          => __( 'Badge text', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fBadgeNote'      => __( 'Shown to shoppers. Leave empty to use the automatic text.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fBadgeColor'     => __( 'Badge color', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fDefaultColor'   => __( 'Use the default color', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fShowBadge'      => __( 'Show this campaign on products', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fExcludeSale'    => __( 'Skip products that are already on sale', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fStackable'      => __( 'Can be combined with other campaigns', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fStackableNote'  => __( 'Two campaigns meet on a product only if both allow it. Otherwise the fixed discount, then the quantity campaign, takes precedence.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'fActive'         => __( 'Campaign is active', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'secRules'        => __( 'Rules', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'secScope'        => __( 'Products', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'secDates'        => __( 'Schedule', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'secLook'         => __( 'Appearance and options', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'preview'         => __( 'Shoppers will see', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			/* translators: 1: quantity to buy, 2: discount. */
			'autoCheapest'    => __( 'Buy %1$s, %2$s off the cheapest', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			/* translators: %s: discount. */
			'autoFixed'       => __( '%s off', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			/* translators: 1: discount, 2: payment method. */
			'autoPayment'     => __( '%1$s off with %2$s', 'campaignsmith-discount-campaigns-for-woocommerce' ),

			'statViews'       => __( 'Product views', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'statShare'       => __( 'Share of all views', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'statOrders'      => __( 'Paid orders', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'statConversion'  => __( 'Orders per view', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'statRevenue'     => __( 'Sales', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'statDiscount'    => __( 'Discount given', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'statUnits'       => __( 'Units sold', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'statAverage'     => __( 'Sales per order', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'statPending'     => __( 'Awaiting payment', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'chartViews'      => __( 'Views per day', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'chartRevenue'    => __( 'Sales per day', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'statProducts'    => __( 'Products', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'statNote'        => __( 'Sales include tax and count paid orders net of refunds. When campaigns are combined, the same sale appears under each of them.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'noData'          => __( 'No views or sales recorded yet.', 'campaignsmith-discount-campaigns-for-woocommerce' ),

			'setDisplay'      => __( 'Display on the store', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'setLoop'         => __( 'Show campaign badges in product lists', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'setSingle'       => __( 'Show campaign details on product pages', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'setCart'         => __( 'Show the campaign name under cart items', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'setPosition'     => __( 'Badge position', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'posLeft'         => __( 'On the image, left', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'posRight'        => __( 'On the image, right', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'posBelow'        => __( 'Below the image', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'setBg'           => __( 'Badge color', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'setFg'           => __( 'Badge text color', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'setBehaviour'    => __( 'Behavior', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'setCoupons'      => __( 'Campaigns also apply when the shopper uses a coupon code', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'setCouponsNote'  => __( 'Fixed discounts are part of the price and always apply.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'setTrack'        => __( 'Count product views', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'setTrackNote'    => __( 'Anonymous counters only. Views of store staff are not counted.', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'setBrand'        => __( 'Brand taxonomy', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'setBrandAuto'    => __( 'Detect automatically', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'setData'         => __( 'Data', 'campaignsmith-discount-campaigns-for-woocommerce' ),
			'setDelete'       => __( 'Delete all campaigns and results when the plugin is deleted', 'campaignsmith-discount-campaigns-for-woocommerce' ),
		);
	}
}
