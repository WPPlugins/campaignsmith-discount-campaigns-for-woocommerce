=== CampaignSmith – Discount Campaigns for WooCommerce ===
Contributors: softwarencoder
Tags: discount, buy x get y, bulk discount, payment discount, promotions
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Buy 3 pay 2, spend X save Y, cheapest item, payment method and fixed discount campaigns for WooCommerce, with badges, schedules and results.

== Description ==

CampaignSmith lets you build discount campaigns for your whole store, for categories, for brands or for hand-picked products, schedule them, show them on your products and see what each one brought in.

= Five campaign types =

**1. Buy N, pay M**
Buy 3 pay 2, buy 5 pay 2 or any quantities you like. The cheapest items in the group are free. In repeating mode the deal grows with the cart: buy 3 pay 2, buy 6 pay 4, buy 9 pay 6.

**2. Cheapest item discount**
A percentage off the cheapest item of every group. Example: buy 2 and get 50% off the cheaper one.

**3. Discount per amount spent**
A fixed discount for every step of the cart total. Example: 500 off for every 3,000 spent, so a 9,000 cart gets 1,500 off. Set any amounts (10 off every 1,000, 2,000 off every 10,000), apply it once or for every step, and add an optional maximum per order.

**4. Payment method discount**
A discount that depends on how the shopper pays. Example: 5% off with bank transfer, 10% off by card, or a fixed amount off for cash on delivery. Totals update as soon as the shopper switches the payment method.

**5. Fixed discount**
A percentage or a fixed amount off the price of each product. The new price shows with the old one crossed out in your shop.

= Targeting and scheduling =

* Apply a campaign to all products, to categories (subcategories included), to brands or to selected products.
* Bulk action in the product list: select products and choose "Create a campaign for the selected products".
* Start and end date and time. A campaign switches itself off when it ends.
* Switch campaigns on and off, copy them, and browse past campaigns.
* Decide per campaign whether it can be combined with other campaigns, and whether products already on sale are skipped.

= On your store =

* Campaign badges in product lists and campaign details on product pages, with your own colors and texts. Both can be switched off.
* The campaign name under each cart item and as a discount line in the cart and checkout.
* Works with the cart and checkout blocks and with the classic shortcodes.

= Results =

For every campaign: sales, paid orders, units sold, discount given, product views, its share of all product views and orders per view, per day and per product. Refunds and cancelled orders are taken into account.

= Reliable totals =

* Discounts are split over the cart lines, so tax stays correct when products have different tax rates.
* Totals are always recalculated on the server, including the payment method an order is really placed with.
* Campaigns also work when coupons are disabled in WooCommerce.
* Compatible with high-performance order storage (HPOS).

= Languages =

Every text of the plugin can be translated on translate.wordpress.org, and a POT file is included for local translations. Right-to-left languages are supported. On stores that run WPML or Polylang, custom badge texts can be translated and campaigns also cover the translations of the selected products, categories and brands.

= Privacy =

The plugin keeps anonymous counters of product views and the amounts of campaign sales in your own database. It sets no cookies, stores no personal data in its tables and contacts no external service. A flag in the browser's session storage prevents counting the same product twice in one visit.

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate this plugin.
3. Open **Campaigns** in the admin menu and create your first campaign.

== Frequently Asked Questions ==

= Which items are free in a buy 3 pay 2 campaign? =

The cheapest ones among the campaign products in the cart.

= What happens when several campaigns cover the same product? =

A product gets the best fixed discount, its units count towards one quantity campaign only, then the best amount-spent discount and finally the best payment method discount are applied. Campaigns combine only when both of them allow it.

= Can campaigns be combined with coupon codes? =

Yes, and you can turn that off in the settings. Campaigns also work when coupons are disabled in WooCommerce.

= Can a shopper get a payment method discount and then pay differently? =

No. The total is recalculated on the server with the method the order is placed with, and an unpaid order can only be paid later with methods that have the same discount.

= How do I translate the plugin? =

Contribute on translate.wordpress.org, use a plugin such as Loco Translate, or create a PO file from `languages/campaignsmith-discount-campaigns-for-woocommerce.pot`.

= I use a page cache. =

Purge product pages when a campaign starts or ends. Developers can use the `campaignsmith_campaigns_changed` action when campaigns are edited.

= What happens to my data when I delete the plugin? =

Campaigns and results are kept unless you choose otherwise in the settings.

== Screenshots ==

1. Campaign list with results.
2. Campaign form.
3. Results of a campaign.
4. Badges in the shop.

== Changelog ==

= 1.0.1 =
* Improved: the plugin page describes all five campaign types with examples.
* Improved: amount fields in the campaign form no longer show a currency symbol in their labels, so they read the same in every store currency.
* Improved: field errors in the campaign form disappear as soon as the value is corrected.
* Fixed: plugin author details in the readme.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.1 =
Clearer campaign form and plugin description. No database changes.
