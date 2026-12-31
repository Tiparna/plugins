=== Locked Payment Methods for WooCommerce ===
Contributors: tiparna
Tags: payment methods, woocommerce, checkout, manual permission
Tested up to: 7.2
Stable tag: 2.0.2
Requires at least: 7.2
Requires PHP: 8.5
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Keeps risky payment methods away from customers a store has not chosen to trust.

== Description ==

**Locked Payment Methods for WooCommerce hides the payment methods you lock from every customer you have not unlocked them for.**

A typical use-case involves locking high-risk payment methods like *Cash on delivery* or *Pay by invoice*, but you can lock any payment method registered with WooCommerce, for any reason.

Locked payment methods are removed from the checkout and the order payment page for every customer they are not unlocked for. You can then unlock them case by case, or by criteria for logged-in users you trust, while everyone else sees only the payment methods you leave unlocked.

### Unlocking a payment method for your customers

* Unlock payment methods for a customer from their user profile.
* Unlock every payment method for all customers with given user roles.
* Unlock payment methods for one unpaid order from its edit screen.
* Unlock payment methods for every active member of a [WooCommerce Memberships](https://woocommerce.com/products/woocommerce-memberships/) plan.
* Unlock payment methods for every member of a [Groups](https://wordpress.org/plugins/groups/) group and of its subgroups. This needs Groups 3.0 or later.

Developers can lock and unlock payment methods by their own rules through the plugin's filters.

== Installation ==

This plugin requires WooCommerce 11.4 or newer. If you're running a lower version, please update it first.

### INSTALL FROM WITHIN WORDPRESS

1. Visit the plugins page within your dashboard and select `Add New Plugin`.
1. Search for `Locked Payment Methods for WooCommerce` and click the `Install Now` button.
1. Activate the plugin from within your `Plugins` page.

### INSTALL MANUALLY

1. Download the plugin from https://wordpress.org/plugins/locked-payment-methods-for-woocommerce/ and unzip the archive.
1. Copy the unzipped `locked-payment-methods-for-woocommerce` folder into your site's `wp-content/plugins` folder, through SFTP or your host's file manager.
1. Activate the plugin through the `Plugins` menu in WordPress.

### AFTER ACTIVATION

If WooCommerce 11.4 or newer is active, you will find a section called `Locked Payment Methods` under `WooCommerce` → `Settings` → `Advanced`, which the plugin's `Settings` link on the `Plugins` page also opens. There you will be able to:

1. Choose which payment methods are locked by default.
1. Choose which ways of unlocking them you use, and which user roles have access to every payment method.
1. Choose whether to remove the plugin's data, the unlocked payment methods included, when it is uninstalled.

== Frequently Asked Questions ==

= What is a locked payment method? =

That's what we call payment methods that you choose to hide from your customers by default. Granting a customer access is called *unlocking* the payment method.

= Which payment methods can I lock? =

Any payment method registered with WooCommerce, disabled ones included. A locked payment method that you disable stays locked, so it is still locked once you enable it again.

= Does the lock cover PayPal buttons and subscriptions? =

Not everywhere. The lock covers every place that asks WooCommerce which payment methods a customer may use, such as the checkout and the order payment page. Some PayPal buttons take a payment without asking: the ones of WooCommerce's built-in PayPal, and the mini-cart button of the WooCommerce PayPal Payments plugin when customers can pay with it right away. If you lock PayPal, switch these buttons off in PayPal's own settings.

With WooCommerce Subscriptions, the lock does not fully cover a customer changing a subscription's payment method, and a payment method unlocked for a subscription's first order can stay unlocked for its renewals.

= Are unlocked payment methods shared across a multisite network? =

No. A customer's unlocked payment methods are kept per site, so unlocking a payment method for a customer on one store of a network leaves it locked on the others. Payment methods unlocked before version 2.0.0 keep applying on every site the network had when it updated to 2.0.0.

= How can I get help if I'm stuck? =

You can open a community support ticket here at [wordpress.org](https://wordpress.org/support/plugin/locked-payment-methods-for-woocommerce/).

== Screenshots ==

1. The plugin's settings, under WooCommerce → Settings → Advanced.
2. Unlocking payment methods for one customer, on their user profile.
3. Unlocking payment methods for one unpaid order, on its edit screen.
4. The payment methods unlocked for each user, and by what, in the users list.

== Upgrade Notice ==

= 2.0.0 =
Requires PHP 8.5 and WordPress 7.2. Update WooCommerce first: below 11.4, locked methods stay hidden from all. Capability names swap dws for tiparna: update code naming them. Settings move to WooCommerce → Settings → Advanced. Code that re-locked a method moves to should_lock after priority 10.

== Changelog ==

<!-- Start changelog -->

### 2.0.2 - 2026-12-31
#### Fixed
- An update from 1.x that runs together with an update of WooCommerce keeps the settings, where it had put back the defaults and so unlocked every payment method.

### 2.0.1 - 2026-12-30
#### Changed
- The Unlocked for column of the Users screen names the plugin that unlocks a payment method, as "Via Groups" or "Via WooCommerce Memberships".

### 2.0.0 - 2026-12-30
#### Added
- Any payment method registered with WooCommerce can be locked, and one that is disabled or whose plugin is inactive stays on the list, marked so, and stays locked when the settings are saved.
- locked_payment_methods_for_woocommerce/payment_method/locked_ids, which locks more payment methods, locked_payment_methods_for_woocommerce/payment_method/should_lock, which judges a payment method for the paying user and the order being paid, and tiparna_lpmwc_is_payment_method_locked().
- tiparna_lpmwc_get_locked_payment_method_ids(), the locked payment methods the lock check reads: the plugin's list, or v1's while it has stored none, with the ids the list's filters add.
- Tiparna_LPMWC_Grant_Strategy, which the user_profile and order strategies implement, grants and revokes payment methods for a user on the current site or an unpaid order, and locked_payment_methods_for_woocommerce/grants/updated fires after every change the plugin makes to a user's, an order's, a Groups group's or a plan's unlocked payment methods.
- Tiparna_LPMWC_Unlock_Strategy, a way of unlocking payment methods that another plugin registers through tiparna_lpmwc_register_unlock_strategy() on locked_payment_methods_for_woocommerce/boot/succeeded, and tiparna_lpmwc_get_unlock_strategy() and tiparna_lpmwc_get_unlock_strategies(), which read the registered ones; the plugin's own register under user_role, user_profile, order, groups and wc_memberships while their checkbox is on and, for the last two, a supported version of Groups or WooCommerce Memberships is active, and the Users screen names the one that unlocks each method.
- Works with WooCommerce's order tables as well as with orders stored as posts, with or without the sync between them: the box on the order screen, the lock on an order's payment page, and uninstall.

#### Changed
- A customer's unlocked payment methods are one list per site, under the user option tiparna_lpmwc_unlocked_payment_methods, edited on the profile behind unlock_tiparna_lpm_via_user_profiles, which on a user's own profile no longer also takes edit_users; the first update moves v1's dws_wc_lpm_grant_access_{gateway} user meta into every site's list, so those keep applying network-wide, and deletes it.
- A downgrade to 1.3.5 finds no customer's unlocked payment methods and locks every payment method on v1's list for everyone without full access.
- A field an extension adds through a settings group's get_group_fields filter stores in the option tiparna_lpmwc_{group}_{id}, where the update copies its value.
- A filter on the locked payment methods' ids only adds ids, so a callback that removes one from locked_payment_methods_for_woocommerce/lock_manager/locked_payment_methods or locked_payment_methods_for_woocommerce/general_settings/get_validated_option_value no longer unlocks it.
- A Groups group's unlocked payment methods are one list in the autoloaded option tiparna_lpmwc_group_{id}_unlocked_payment_methods, which deleting the group deletes while the Groups checkbox is on, and v1's dws-wc-lpm_groups-settings_{id} options are not carried over.
- An order's unlocked payment methods are one list under the order meta _tiparna_lpmwc_unlocked_payment_methods, edited in a box on the order screen on either order storage; the box is read-only on a paid order, so saving it keeps them, and v1's _dws_wc_lpm_grant_access_{gateway} order meta is not carried over.
- A WooCommerce Memberships plan's unlocked payment methods are one list under the plan meta _tiparna_lpmwc_unlocked_payment_methods, which its tab saves under a nonce of its own, and v1's _dws_wc_lpm_unlocked_payment_methods plan meta is not carried over.
- Each way of unlocking a payment method is a checkbox, and turning one off keeps what it unlocked for when it is turned on again; the Groups and WooCommerce Memberships checkboxes show only while their plugin is active, and the roles with full access show whether or not they are in use.
- Rebuilt on the v2 framework, which boots the plugin only where its floors and WooCommerce are met and otherwise shows a notice.
- Requires PHP 8.5, WordPress 7.2 and WooCommerce 11.4, which the v2 framework needs, and names WooCommerce as a required plugin, so WordPress refuses to activate the plugin without WooCommerce, and to deactivate WooCommerce from the Plugins screen while the plugin is active.
- The capabilities unlock_dws_lpm_via_user_profiles and unlock_dws_lpm_via_orders move to the same names with tiparna in place of dws for every role and every single user that holds or is denied one, and a role that had lost one stays without it.
- The deprecated dws_lpmwc_initialization_failure action passes the Throwable that failed the boot, and the plugin boots on plugins_loaded at priority 15, where v1 booted at 10.
- The lock holds whenever the plugin is active, on a runtime below its floors, with WooCommerce below 11.4 and when the plugin fails to boot, until the plugin has booted; only an explicit false from locked_payment_methods_for_woocommerce/payment_method/should_lock unlocks a payment method, so a callback that returns null, 0 or an empty string no longer does.
- The Plugins screen names Tiparna as the author instead of Deep Web Solutions, and the author and plugin links lead to GitHub.
- The profile, order, Groups and plan forms post under tiparna_lpmwc_user_profile, tiparna_lpmwc_order, tiparna_lpmwc_group and tiparna_lpmwc_membership_plan, each with its list as tiparna_lpmwc_unlocked_payment_methods, and the plan tab is tiparna_lpmwc_membership_plan with the panel tiparna-lpmwc-membership-plan-data, where v1's were dws_locked_payment_methods and dws-locked-payment-methods-membership-plan-data.
- The settings move from an unlisted section of WooCommerce's Payments tab to Locked Payment Methods on its Advanced tab, so v1's settings URL no longer opens them.
- The settings move from v1's dws-wc-lpm_{group}_{field} options to tiparna_lpmwc_locked_payment_methods, tiparna_lpmwc_unlock_via_user_roles, tiparna_lpmwc_full_access_user_roles, tiparna_lpmwc_unlock_via_user_profiles and tiparna_lpmwc_delete_data, while v1's options stay as they were at the update until uninstall.
- The Unlocked for column of the Users screen lists only the payment methods the user may pay with, grouped by what unlocks them, such as "By user role" or "Set on the user profile", and shows a dash for none, where v1's listed every locked payment method.
- The Users screen's column is tiparna_lpmwc_unlocked_for, where v1's was dws_lpm_unlocked_for, so a user who hid it sees it again.
- The Users screen's filter by unlocked payment method narrows only the users list, where v1's narrowed every user query on that screen, and its dropdowns post tiparna_lpmwc_unlocked_for_top and tiparna_lpmwc_unlocked_for_bottom, where v1's posted dws_wc_lpm_filter_top and dws_wc_lpm_filter_bottom.
- TIPARNA_LPMWC_DEBUG turns the debug log on, and v1's DWS_LPMWC_DEBUG still does on a site that does not define it.
- Translations come from translate.wordpress.org, and the plugin ships no bundled translation files.
- Uninstall, where the site consents, removes the unlocked payment methods of customers, orders and plans, which 1.3.5 kept, with the settings, v1's version and notice rows and the plugin's capabilities.
- Uninstalling keeps the data of a site that never ran 2.0.0 while the plugin was active, such as one updated while deactivated and then deleted, since its consent moves with its other settings when 2.0.0 first runs there.
- Unlocking through orders, Groups and WooCommerce Memberships, a premium feature in 1.x, starts switched off, since v1's switches for them are not carried over.
- v1's lock and per-user filters run before the unlock strategies and receive true, so a callback that re-locked a payment method after a strategy unlocked it moves to locked_payment_methods_for_woocommerce/payment_method/should_lock at a priority after 10 and returns true.
- v1's plugin_settings/get_validated_option_value filter no longer decides whether uninstalling removes the plugin's data; option_tiparna_lpmwc_delete_data, which WordPress applies on each site, replaces it.
- v1's two per-method lock filters fire wherever the plugin judges a lock, such as on the Users screen, rather than at checkout alone.

#### Deprecated
- The DWS_LPMWC_NAME, DWS_LPMWC_VERSION, DWS_LPMWC_PATH, DWS_LPMWC_MIN_PHP and DWS_LPMWC_MIN_WP constants; DWS_LPMWC_NAME no longer carries the Deep Web Solutions prefix.
- v1's functions other than the removed ones, each of which still works, with a notice that names its replacement where it has one. dws_lpmwc_get_component_hook_tag() also builds a name for a component v1 did not have, where v1 returned null.
- v1's hooks other than the removed ones, each of which still fires, with a notice that names the replacement, and before it where that is one of the plugin's hooks, except that locked_payment_methods_for_woocommerce/lock_manager/locked_payment_methods fires after it at checkout, and locked_payment_methods_for_woocommerce/check_payment_method_access_for_user fires only in the deprecated function it is named after, no longer for the Users screen and the profile.

#### Removed
- dws_lpmwc_di_container(), dws_lpmwc_instance(), dws_lpmwc_component() and dws_lpmwc_instance_initialize(), which exposed v1's framework internals.
- dws_lpmwc_plugin_activate() and dws_lpmwc_plugin_uninstall(); WordPress's activation and uninstall run the plugin's own.
- Freemius and the premium build's licensing, with dws_lpmwc_fs(), dws_lpmwc_fs_init(), dws_lpmwc_fs_settings_url(), dws_lpmwc_fs_loaded and the Upgrade and Freemius links; every way of unlocking a payment method is part of the plugin.
- The actions WooCommerce fires around a settings group under v1's names, such as woocommerce_settings_dws-wc-lpm_general_start; use those of the new groups, such as woocommerce_settings_tiparna_lpmwc_general.
- The premium build's dws_lpmwc_check_payment_method_access_via_groups(), dws_lpmwc_check_payment_method_access_via_wc_memberships(), dws_lpmwc_check_payment_method_access_via_wc_order_meta() and dws_lpmwc_check_payment_method_access_for_wc_order(), with the last one's locked_payment_methods_for_woocommerce/check_payment_method_access_for_wc_order filter; use tiparna_lpmwc_is_payment_method_locked().
- The settings, general_settings, integrations_settings and plugin_settings validate_option_value filters; use woocommerce_admin_settings_sanitize_option_{$option} on save, or option_{$option} on read.
- The settings/get_option_value, settings/update_option_value and settings/delete_option_value filters; use WordPress's option_{$option}, pre_update_option_{$option} and delete_option_{$option} hooks for each setting's option, such as tiparna_lpmwc_locked_payment_methods.
- The settings/registered_options_page and settings/registered_options_groups actions; use woocommerce_get_sections_advanced and woocommerce_get_settings_advanced.
- The v1 framework's notice-markup actions, under dws_wp_framework/bootstrapper/requirements_error_notice, dws_wp_framework/bootstrapper/requirements_error_list, dws_wp_framework/core/initialization_error and dws_wp_framework/core/initialization_error_list, and its dws_wp_framework/*/init_status filters.
- v1's DeepWebSolutions\WC_Plugins\LockedPaymentMethods classes and the capability constants they declared.
- v1's install and update notice and its AJAX action, since the plugin grants its capabilities and moves its data by itself.

#### Fixed
- A role that another plugin gives the signed-in user at run time counts among the roles with full access to the locked payment methods.
- An empty list of full-access roles unlocks nothing; v1 then unlocked every locked payment method for everyone, guests included.
- Saving a profile, an order, a group or a plan keeps the payment methods it unlocks that are no longer locked, which it lists marked as not locked.
- Saving a profile, an order, a plan or a group whose unlocked payment methods could not be stored shows an error.
- The Users screen says in text what unlocks each payment method, and its filter applies from either dropdown; v1's showed icons without text and read only the top dropdown.

#### Security
- An order unlocks its payment methods only on its own payment page with its order key, never in an AJAX or REST request, so a checkout of a new order that names an existing order's id, or its key too, no longer takes that order's unlocked payment methods.

### 1.3.5 - 2022-07-13
#### Changed
- Tested up to WordPress 6.0.1.
- Tested up to WooCommerce 6.7.0.
- Updated Freemius SDK.

### 1.3.4 - 2022-03-20
#### Changed
- Tested up to WooCommerce 6.3.

#### Security
- Updated Freemius SDK.

### 1.3.3 - 2022-02-08
#### Changed
- Tested up to WordPress 5.9.
- Updated DWS framework.

### 1.3.2 - 2022-01-14
#### Changed
- Tested up to WooCommerce 6.1.
- Tested up to PHP 8.1.
- Updated DWS framework.

#### Fixed
- Handling of a framework initialization failure.

### 1.3.1 - 2021-12-02
#### Changed
- Tested up to the latest version of WordPress.
- Optimized the PSR-4 autoloader.
- Hook tags can be generated before the plugin is initialized.
- Updated DWS framework.

### 1.3.0 - 2021-11-15
#### Changed
- Tested up to the latest versions of WordPress and WooCommerce.
- Additional licensing terms for redistribution.
- Updated the dependencies' namespace.
- Updated DWS framework.

#### Fixed
- Readme formatting.

### 1.2.1 - 2021-09-26
#### Fixed
- Text domain inside the dependencies folder.
- PHP 8 error on the settings page.

### 1.2.0 - 2021-09-24
#### Changed
- Tested up to the latest versions of WordPress and WooCommerce.
- Updated DWS framework.
- Added more automated tests.

### 1.1.0 - 2021-07-26
#### Changed
- Tested up to the latest versions of WordPress and WooCommerce.
- Renamed the capabilities after WordPress core's.
- Moved the bootstrap functions to the global namespace.
- Updated DWS framework.

### 1.0.0 - 2021-05-29
#### Added
- First official release.

<!-- End changelog -->

[See the full changelog on GitHub.](https://github.com/tiparna/locked-payment-methods-for-woocommerce/blob/trunk/CHANGELOG.md)
