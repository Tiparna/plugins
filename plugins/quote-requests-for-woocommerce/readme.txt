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

Quotes work whether WooCommerce stores orders in its own order tables or as posts.

== Installation ==

This plugin requires WooCommerce 11.4 or newer to run. If you're running a lower version, please update first.

1. Visit the plugins page within your dashboard and select `Add New Plugin`.
1. Search for `Quote Requests for WooCommerce` and click the `Install Now` button.
1. Activate the plugin from within your `Plugins` page.

The `Quotes` tab of the WooCommerce `Settings` page holds the plugin's settings.

== Frequently Asked Questions ==

= What happens to my quotes when I uninstall the plugin? =

They stay, as your orders do when you uninstall WooCommerce. To delete them too, add `define( 'TIPARNA_QRWC_REMOVE_ALL_DATA', true );` to `wp-config.php` before you delete the plugin. The orders made from accepted quotes stay in every case.

= How can I get help if I'm stuck? =

You can open a community support ticket here at [wordpress.org](https://wordpress.org/support/plugin/quote-requests-for-woocommerce/).

== Upgrade Notice ==

= 2.0.0 =
Requires PHP 8.5, WordPress 7.2 and WooCommerce 11.4. The order type dws_shop_quote becomes tiparna_shop_quote and stored names move to tiparna_qrwc_: update code that names them. Your quotes and settings move along.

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
