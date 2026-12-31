=== Linked Orders for WooCommerce ===
Contributors: tiparna
Tags: linked orders, woocommerce
Tested up to: 7.2
Stable tag: 2.0.1
Requires at least: 7.2
Requires PHP: 8.5
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

A WooCommerce extension for creating orders that are logically connected to existing ones.

== Description ==

**Linked Orders is a WooCommerce extension for marking newer orders as being logically connected to older ones.**

What that means depends on your use-case. For example, an order containing a warranty extension should probably be linked to the order containing the product that the extension is for. Or an express processing fee paid separately. Or anything else that you'd like to keep track of without having to open up all the customer's orders to figure it out.

Empty linked orders can be created using the admin interfaces (e.g., for email or phone orders), or you can link orders programmatically to fit your existing workflow.

Linked orders work whether WooCommerce stores orders in its own order tables or as posts.

== Installation ==

This plugin requires WooCommerce 11.4 or newer to run. If you're running a lower version, please update first. After you made sure that you're running a supported version of WooCommerce, you may install `Linked Orders for WooCommerce` either manually or through your site's plugins page.

### INSTALL FROM WITHIN WORDPRESS

1. Visit the plugins page within your dashboard and select `Add New Plugin`.
1. Search for `Linked Orders for WooCommerce` and click the `Install Now` button.
1. Activate the plugin from within your `Plugins` page.

### INSTALL MANUALLY

1. Download the plugin from https://wordpress.org/plugins/linked-orders-for-woocommerce/ and unzip the archive.
1. Copy the unzipped `linked-orders-for-woocommerce` folder into your site's `wp-content/plugins` folder, through SFTP or your host's file manager.
1. Activate the plugin through the `Plugins` menu in WordPress.

### AFTER ACTIVATION

If the minimum required version of WooCommerce is present, you will find a section present in the `Advanced` tab of the WooCommerce `Settings` page. This section is called `Linked Orders`, and the plugin's `Settings` link on the `Plugins` page opens it. There you will be able to:

1. Choose the maximum depth level you want to allow.
1. Choose whether to autocomplete descendant orders upon completion of a parent order, except drafts and orders that are trashed, cancelled, refunded or not paid, which a note on the parent order names.
1. Choose whether to autocomplete the descendant orders that have not been paid too.
1. Choose whether to remove the plugin's data, the links between orders included, when it is uninstalled.

== Frequently Asked Questions ==

= What are linked orders? =

Linked orders are ones that have a logical connection to one another. That can mean whatever you need it to. An order can have several children, and each child can have its own children, down to the maximum depth set in the plugin's settings.

= Does it work with WooCommerce's order tables? =

Yes. The links, the meta box on the order screen and the additions to the orders list work whether WooCommerce stores orders in its order tables or as posts, with or without the compatibility sync between the two.

= How can I get help if I'm stuck? =

You can open a community support ticket here at [wordpress.org](https://wordpress.org/support/plugin/linked-orders-for-woocommerce/).

== Screenshots ==

1. The plugin's settings, under WooCommerce → Settings → Advanced.
2. The depth of each order in the orders list.
3. An order's parent and children on its edit screen.
4. Creating a linked child order from the orders list.

== Upgrade Notice ==

= 2.1.0 =
Autocompletion no longer completes linked orders that are drafts or have not been paid. To keep completing the unpaid ones, turn on Autocomplete unpaid orders under WooCommerce → Settings → Advanced → Linked Orders.

= 2.0.0 =
Requires PHP 8.5, WordPress 7.2 and WooCommerce 11.4. dws becomes tiparna in the order meta (_tiparna_lowc_), the created_via source and the capabilities: update code that names them. Old functions and most hooks work, deprecated; settings hooks, accessors and CSS classes go.

== Changelog ==

<!-- Start changelog -->

### 2.0.1 - 2026-12-31
#### Fixed
- An update from 1.x that runs together with an update of WooCommerce keeps the settings, where it had put back the defaults.

### 2.0.0 - 2026-12-30
#### Added
- An order type can word its add-child button and row action through the linked_orders_for_woocommerce_add_new_child label, such as "Add new child subscription", and the orders list and notices name an order's type only where it starts a sentence.
- The linked_orders_for_woocommerce/link/created and linked_orders_for_woocommerce/link/removed actions fire with the parent's and the child's ids once a link is stored or removed, a link removed because its parent is deleted for good included.
- The orders list shows which tree or billing email it is filtered by, with a link that removes the filter, and the Linked Orders box links to the order's tree in the orders list.
- Tiparna_LOWC_Order_Node::get_create_child_url() returns the URL that creates a linked child of the order.
- tiparna_lowc_unlink_order() makes an order the root of its own tree, its descendants staying below it.
- Works with WooCommerce's order tables as well as with orders stored as posts, with or without the sync between them: the meta box, the orders list's depth column, filters and actions, and uninstall.

#### Changed
- A field an extension adds through a settings group's get_group_fields filter stores in the option tiparna_lowc_{group}_{id}, where the update copies its value.
- Creating a linked child of an order needs permission to edit that order, as WooCommerce asks before it opens one, rather than permission to edit orders at all, and for an order the user may not edit it answers as for one that does not exist.
- Notices say why no child can be created, naming the maximum depth setting where it applies, and name orders by number; the maximum depth help shows under its field, the data-removal setting says that the links between orders are deleted too, and labels read in sentence case.
- Order links move from the _dws_lo_ order meta to _tiparna_lowc_, such as _tiparna_lowc_parent, and the source of the orders the plugin creates from dws-linking to tiparna-linking, existing orders included, and no old name keeps working.
- Rebuilt on the v2 framework, which boots the plugin only where its floors and WooCommerce are met and otherwise shows a notice.
- Requires PHP 8.5, WordPress 7.2 and WooCommerce 11.4, which the v2 framework needs, and names WooCommerce as a required plugin, so WordPress refuses to activate the plugin without WooCommerce, and to deactivate WooCommerce from the Plugins screen while the plugin is active.
- The autocompletion and data-removal settings are checkboxes rather than yes-or-no selects, storing the same values.
- The capabilities create_dws_linked_children, see_dws_order_links, see_dws_linked_orders_metabox and see_dws_linked_orders_column move to the same names with tiparna in place of dws for every role and every single user that holds or is denied one, and a role that had lost one stays without it.
- The CSS classes of the linked orders box start with tiparna- instead of dws-, such as tiparna-linked-orders__parent.
- The deprecated dws_lowc_initialization_failure action passes the Throwable that failed the boot, and the plugin boots on plugins_loaded at priority 15, where v1 booted at 10.
- The linked orders box and the settings section take the id tiparna-linked-orders, where v1's was dws-linked-orders, and the orders list's column tiparna_lowc_depth, where v1's was dws_lo_depth, so the box returns to its default place, a user who hid the box or the column sees it again, and a bookmark of the settings section no longer opens it.
- The linked orders box is titled Linked orders for every order type, the note on an order that autocompletion completed reads "Status set by Linked Orders' autocompletion.", and the orders list offers View all linked on an order whose only child was deleted for good.
- The link that creates a child takes the admin-post action tiparna_lowc_create_linked_child and a nonce of its own for each order, where v1's took dws_lowc_create_linked_child and one nonce for every order, so code that builds it calls Tiparna_LOWC_Order_Node::get_create_child_url().
- The maximum depth setting rejects a value below 1, above 99, with a fraction or that is not a number, keeps the stored value and names the bound it missed, where v1 saved it and corrected it on read; a number above 99 that v1 stored reads as 99; an emptied field reads as the default of 1, which it shows.
- The node class, Tiparna_LOWC_Order_Node, is final, and its constructor throws InvalidArgumentException for an order that is not of a supported type.
- The orders list's filters read _tiparna_lowc_depth and _tiparna_linked_order_id from the URL, where v1's read _dws_lo_depth and _dws_linked_order_id.
- The Plugins screen names Tiparna as the author instead of Deep Web Solutions, and the author and plugin links lead to GitHub.
- The Sequential Order Numbers Pro integration loads beside any version of that plugin that defines wc_seq_order_number_pro(), rather than checking for 1.18 or later.
- The Sequential Order Numbers Pro integration numbers a linked child on linked_orders_for_woocommerce/linked_order/created, so a listener of the deprecated linked_orders_for_woocommerce/created_linked_order action sees the child unnumbered; a listener of linked_orders_for_woocommerce/linked_order/created at a priority after 10 sees the number and can replace it.
- The settings move from v1's dws-lowc_general_max-depth, dws-lowc_general_autocomplete-descendants and dws-lowc_plugin_remove-data-uninstall options to tiparna_lowc_max_depth, tiparna_lowc_autocomplete_descendants and tiparna_lowc_delete_data, while v1's options stay as they were at the update until uninstall.
- tiparna_lowc_create_linked_child() deletes the order it created and returns an error when the link to its parent is refused, where v1 returned the id of an order it had not linked.
- tiparna_lowc_create_linked_child() returns an error, leaving the order as it is, when its creator returns the parent or an order that already has a parent or children.
- TIPARNA_LOWC_DEBUG turns the debug log on, and v1's DWS_LOWC_DEBUG still does on a site that does not define it.
- tiparna_lowc_link_orders() and dws_lowc_link_orders() refuse a child that has children of its own, whose descendants would otherwise keep their old depths past the maximum; link a tree's root only before it has children.
- tiparna_lowc_link_orders() returns true or a WP_Error, and tiparna_lowc_create_linked_child() an id or a WP_Error, whose code and text name the reason, such as a missing order, a child that has a parent, another link being saved or a failed save. An error is truthy, so check the answer with is_wp_error(). dws_lowc_link_orders() still answers true, false or null, and dws_lowc_create_linked_child() null where v1's did.
- Translations come from translate.wordpress.org, and the plugin ships no bundled translation files.
- Uninstall, where the site consents, removes the order links from WooCommerce's order tables as well as from orders stored as posts, with the settings, v1's version and notice rows and the plugin's capabilities.
- Uninstalling keeps the data of a site that never ran 2.0.0 while the plugin was active, such as one updated while deactivated and then deleted, since its consent moves with its other settings when 2.0.0 first runs there.
- Until the plugin has booted on plugins_loaded, and so while WooCommerce is inactive, Tiparna_LOWC_Order_Node's constructor throws, tiparna_lowc_get_order_node() and the other node and tree functions and tiparna_lowc_is_supported_order() answer null, tiparna_lowc_link_orders() and tiparna_lowc_create_linked_child() return an error, and post_type/valid_statuses_for_new_child starts from no statuses.
- v1's plugin_settings/get_validated_option_value filter no longer decides whether uninstalling removes the plugin's data; option_tiparna_lowc_delete_data, which WordPress applies on each site, replaces it.

#### Deprecated
- The DWS_LOWC_NAME, DWS_LOWC_VERSION, DWS_LOWC_PATH, DWS_LOWC_MIN_PHP and DWS_LOWC_MIN_WP constants; DWS_LOWC_NAME no longer carries the Deep Web Solutions prefix.
- Tiparna_LOWC_Order_Node's set_depth(), set_parent(), set_children(), add_child() and save(), which store links outside the lock that keeps two links to one parent from losing one; use tiparna_lowc_link_orders() and tiparna_lowc_unlink_order(). set_parent() and add_child() take only the plugin's own node class.
- v1's functions other than the removed ones, each of which still works, with a notice that names its replacement where it has one, and DWS_Order_Node, which stays as an alias of the node class, Tiparna_LOWC_Order_Node.
- v1's hooks other than the removed ones and those that keep their name, each of which still fires, with a notice that names the replacement, and before it where that is one of the plugin's hooks.

#### Removed
- dws_lowc_di_container(), dws_lowc_instance(), dws_lowc_component() and dws_lowc_instance_initialize(), which exposed v1's framework internals.
- dws_lowc_plugin_activate() and dws_lowc_plugin_uninstall(); WordPress's activation and uninstall run the plugin's own.
- Freemius: its SDK, its opt-in screens, dws_lowc_fs(), dws_lowc_fs_init(), dws_lowc_fs_settings_url() and the dws_lowc_fs_loaded action.
- The actions WooCommerce fires around a settings group under v1's names, such as woocommerce_settings_dws-lowc_general_start; use those of the new groups, such as woocommerce_settings_tiparna_lowc_general.
- The settings, general_settings and plugin_settings validate_option_value filters; use woocommerce_admin_settings_sanitize_option_{$option} on save, or option_{$option} on read.
- The settings/get_option_value, settings/update_option_value and settings/delete_option_value filters; use WordPress's option_{$option}, pre_update_option_{$option} and delete_option_{$option} hooks for each setting's option, such as tiparna_lowc_max_depth.
- The settings/registered_options_page and settings/registered_options_groups actions; use woocommerce_get_sections_advanced and woocommerce_get_settings_advanced.
- The v1 framework's notice-markup actions, under dws_wp_framework/bootstrapper/requirements_error_notice, dws_wp_framework/bootstrapper/requirements_error_list, dws_wp_framework/core/initialization_error and dws_wp_framework/core/initialization_error_list, and its dws_wp_framework/*/init_status filters.
- v1's DeepWebSolutions\WC_Plugins\LinkedOrders classes and the capability constants they declared.
- v1's install and update notice and its AJAX action, since the plugin grants its capabilities and moves its data by itself.

#### Fixed
- A link whose child order cannot be saved leaves the parent as it was, rather than listing a child that names no parent.
- An order's node and a linked child's creation check an order's type without loading the order again.
- An order for which linked_orders_for_woocommerce/autocompletion/completed_status returns a status the store does not know keeps its own, rather than going back to pending payment.
- Autocompletion leaves trashed, cancelled and refunded orders as they are, rather than completing them and emailing their customers, unless linked_orders_for_woocommerce/autocompletion/should_autocomplete returns true for them.
- Deleting an order for good makes its children the roots of their own trees, rather than leaving them the children of an order that no longer exists.
- False names no order, so tiparna_lowc_get_order_node( false ) and the functions that take an order return null on the classic order screen, rather than answering for the order being edited.
- Linking an order as the child of itself or of one of its descendants is refused, rather than creating a loop that broke every screen showing the tree, and those screens stop at a loop v1 stored.
- Linking two orders to one parent at the same time, as two clicks on the add-child button can, no longer drops one from the parent's children: a link waits up to five seconds for another in progress, and is refused only after that, which the add-child button reports.
- Screen readers hear that the order links and the list actions that open a new tab do so, and the orders list names its depth filter.
- The update to 2.0.0 makes each child whose parent order v1 deleted the root of its own tree, lists each child that its parent's children lost among them again, and stores each child one level below its parent.

### 1.2.2 - 2022-07-12
#### Changed
- Tested up to WordPress 6.0.1.
- Tested up to WooCommerce 6.7.0.
- Updated Freemius SDK.

### 1.2.1 - 2022-03-20
#### Changed
- Tested up to WordPress 5.9.
- Tested up to WooCommerce 6.3.

#### Security
- Updated Freemius SDK.

### 1.2.0 - 2022-01-15
#### Added
- Integration with SkyVerge's WC Sequential Order Numbers Pro.

#### Changed
- Better support for 3rd-party order types.
- Tweak: updated 'tested up to' headers.
- Dev: added more automated testing.
- Dev: updated DWS framework.

#### Removed
- Freemius contact form functionality.

### 1.1.1 - 2021-11-23
#### Changed
- Dev: hook generator helpers can now be called before initialization.
- Dev: updated DWS framework.

#### Fixed
- Assets version.

### 1.1.0 - 2021-11-11
#### Changed
- Changed order actions icons for less overlap with other plugins.
- Tweaked error messages for better end-user clarity.
- Dev: renamed some variables to better express 'shop_order' agnosticism.
- Dev: updated DWS framework.

### 1.0.0 - 2021-10-25
#### Added
- First official release.

<!-- End changelog -->

[See the full changelog on GitHub.](https://github.com/tiparna/linked-orders-for-woocommerce/blob/trunk/CHANGELOG.md)
