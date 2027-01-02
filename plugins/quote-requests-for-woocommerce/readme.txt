=== Quote Requests for WooCommerce ===
Contributors: tiparna
Tags: quotes, quote requests, estimates, woocommerce
Tested up to: 7.2
Stable tag: 2.0.0
Requires at least: 7.2
Requires PHP: 8.5
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

A WooCommerce extension for quotes that staff prepare or customers request, and that turn into orders once accepted.

== Description ==

**Quote Requests is a WooCommerce extension for quotes that staff prepare or customers request, and that turn into orders once accepted.**

Not every product has a fixed price. Prices can change too often to keep up with, or depend on what the customer needs. A quote looks and works like an order in the admin area, waits on the customer's answer, and becomes an order once the customer accepts it.

Customers see their quotes in their account, or without an account through a link, and accept or decline them there. The order takes over the quote's amounts as they stand, so a price or tax rate that changed since does not change them, and the customer pays it like any other order. Staff can accept a quote for a customer who calls.

Customers can request a quote on your website, once you switch that on. A button beside WooCommerce's own puts a product on their request with the options they chose, and leaves their cart as it is. On a page of its own they change quantities, write a message and send the request, with or without an account. You choose who can request a quote and for which products, for the whole shop or for a single product.

You can also sell products only by quote. Customers then request them and cannot buy them, and you can hide their prices, so that nobody reads them on your website, not in its page source or its product data for search engines either. Products that are not in stock can be requested too, if you allow it.

Staff write a quote from nothing, or for the customer of an existing order from a button in the order. Each quote ends on a day of its own, after the number of days set for the shop, or never, and can name its conditions.

Customers get an email when their quote is ready, with the quote as a PDF, a reminder before it ends, and another when it has expired. Your notes for them go out by email too, while they can see the quote. The shop gets one when a customer accepts or declines a quote. Each email has its own settings among WooCommerce's emails.

With [Linked Orders for WooCommerce](https://wordpress.org/plugins/linked-orders-for-woocommerce/) active, a quote can have child quotes, a quote created from an order can become its child, and the order of an accepted quote joins them. Staff can put the bundles of Product Bundles and the composites of Composite Products on a quote, and customers can look up a quote by the number that Sequential Order Numbers Pro gave it.

Quotes work whether WooCommerce stores orders in its own order tables or as posts.

== Installation ==

This plugin requires WooCommerce 11.4 or newer to run. If you're running a lower version, please update first. After you made sure that you're running a supported version of WooCommerce, you may install `Quote Requests for WooCommerce` either manually or through your site's plugins page.

### INSTALL FROM WITHIN WORDPRESS

1. Visit the plugins page within your dashboard and select `Add New Plugin`.
1. Search for `Quote Requests for WooCommerce` and click the `Install Now` button.
1. Activate the plugin from within your `Plugins` page.

### INSTALL MANUALLY

1. Download the plugin from https://wordpress.org/plugins/quote-requests-for-woocommerce/ and unzip the archive.
1. Copy the unzipped `quote-requests-for-woocommerce` folder into your site's `wp-content/plugins` folder, through SFTP or your host's file manager.
1. Activate the plugin through the `Plugins` menu in WordPress.

### AFTER ACTIVATION

If the minimum required version of WooCommerce is present, you will find a `Quotes` tab in the WooCommerce `Settings` page, which the plugin's `Settings` link on the `Plugins` page opens. There you will be able to:

1. Let customers request quotes on the website, under `Requests`, and choose who can request one for which products. The plugin then creates the page on which they send their request.
1. Set for how many days a quote is valid, and what customers read about it.
1. Choose the page on which customers without an account see their quotes. The plugin creates one with the `Quote` block.
1. Choose whether customers must give a reason when they decline a quote.
1. Choose the logo, the footer and the paper size of a quote's PDF.
1. Choose how quotes are linked to each other and to orders, if Linked Orders for WooCommerce is active.
1. Choose whether to remove the plugin's settings when it is uninstalled.

== Frequently Asked Questions ==

= Does it work with WooCommerce's order tables? =

Yes. The quotes' list and editor and the button on an order work whether WooCommerce stores orders in its order tables or as posts, with or without the compatibility sync between the two.

= Which products can customers request a quote for? =

Simple products and those with variations, and the bundles of Product Bundles and the composites of Composite Products, on backorder too, and also those without a price. Products that are not in stock can be requested where you allow it. In the settings you limit that to certain categories, tags or brands, and in a product's own `Quote requests` tab you make an exception for it.

= What happens when I hide the price of a product? =

Customers read `Price on request`, or a text of your own, in its place, and can request a quote for it but not buy it. On their request, the other products keep their prices, but there is no total. Once the request is sent, they read no amounts until you send them the quote. Staff see the prices in the admin area. A product without a visible price stays out of results filtered by price, comes last where customers sort by price, and is likely to be left out of product feeds and of search engines' product listings, which ask for a price. A grouped product stays out of the filtered results while you hide any price, since its price is the lowest of its parts. A bundle or composite cannot be bought with a product that is sold only by quote. With one fixed price, customers can request a bundle with it, and a composite once you sell that only by quote too. Where the price adds up those of the parts, the difference would give a hidden price away, so sell the whole only by quote and hide its price as well. Where such a product is optional, or one of several choices, customers can buy the whole without it.

If your shop uses a page cache or a CDN, empty it after you change these settings, since pages from before still hold the prices. When you stop taking requests or deactivate the plugin, the products can be bought again and their prices show.

= Can customers request a quote and buy other products at the same time? =

Yes. What they want a quote for is kept apart from their cart, and neither changes the other.

= Who can see and answer a quote? =

The customer whose account the quote belongs to, once logged in. A customer without an account answers through the quote's link, which carries a key, so send it only to them. Where a quote with such a link belongs to an account, the link shows the offer to anybody, but no names or addresses, and only the customer can answer it, once logged in. Somebody who knows just the quote's number and email address sees the offer of a customer without an account, but no names or addresses, and cannot answer it.

= Can I change how the pages look? =

Yes. Open your page for quotes in the editor. If it still holds version 1's shortcode, replace that with the `Quote` block, which holds a block for each part of a quote, such as its items, its conditions and the buttons to answer it. Move them, remove what you do not need, put them into columns or change their colors and text sizes. A quote in the customer's account follows the same layout.

The items, conditions and buttons are locked against removal, because customers agree to what they read there. To remove one or to put it into a column, unlock it first in the block's menu.

Copies of version 1's templates in your theme are no longer used.

= Can I change the emails and the PDF? =

Yes. Under `WooCommerce > Settings > Emails` you can switch each email on or off, change its subject, its heading and the text at its end, choose how many days before the end date the reminder goes out, and choose whether the email with the quote carries the PDF. A quote with several hundred items can go out without one, depending on the memory your server gives PHP. Your logo, a footer and the paper size of the PDF are in the `Quotes` tab. A theme can replace the plugin's templates for both, in its folder `woocommerce/quote-requests-for-woocommerce/`.

= Which languages can the PDF show? =

All that are written in Latin, Greek or Cyrillic letters. The PDF has no letters for Chinese, Japanese, Korean or Thai, and sets Arabic and Hebrew in the wrong direction. For those, have a developer connect another PDF library through the plugin's filter, or switch the PDF off in the settings of the email `Quote ready` and remove its link from your page for quotes.

= What happens to my quotes when I uninstall the plugin? =

They stay, as your orders do when you uninstall WooCommerce. To delete them too, add `define( 'TIPARNA_QRWC_REMOVE_ALL_DATA', true );` to `wp-config.php` before you delete the plugin. The orders made from accepted quotes stay in every case.

= How can I get help if I'm stuck? =

You can open a community support ticket here at [wordpress.org](https://wordpress.org/support/plugin/quote-requests-for-woocommerce/).

== Upgrade Notice ==

= 2.0.0 =
Requires PHP 8.5, WordPress 7.2 and WooCommerce 11.4. The order type dws_shop_quote becomes tiparna_shop_quote and stored names move to tiparna_qrwc_: update code that names them. Your quotes and settings move along; a theme's copies of v1's templates are no longer used.

== Changelog ==

<!-- Start changelog -->

### 2.0.0 - unreleased
#### Changed
- Rebuilt on the v2 framework, which boots the plugin only where its floors and WooCommerce are met and otherwise shows a notice.

### 1.0.4 - 2022-06-08
#### Changed
- Tested up to WordPress 6.0 and WooCommerce 6.5.

#### Fixed
- Object cache invalidation issues.

### 1.0.3 - 2022-03-30
#### Changed
- Tested up to WooCommerce 6.3.

#### Security
- Updated the Freemius SDK.

### 1.0.2 - 2022-02-11
#### Changed
- Tested up to WooCommerce 6.2.

### 1.0.1 - 2022-02-08
#### Changed
- Tested up to WordPress 5.9.
- Updated the DWS framework.

### 1.0.0 - 2022-01-23
#### Added
- First official release.

<!-- End changelog -->
