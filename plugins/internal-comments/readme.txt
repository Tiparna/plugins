=== Internal Comments ===
Contributors: tiparna
Tags: internal comments, private comments
Tested up to: 7.2
Stable tag: 1.2.4
Requires at least: 7.2
Requires PHP: 8.5
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Lets the people who run a site leave comments on its posts, pages, products and orders that only they can read.

== Description ==

**Internal Comments lets you post admin-facing comments, visible only to users with admin-area access, on any registered post type.**

After selecting the post types that support internal comments in the plugin's settings, a new meta box appears on the edit screen of posts belonging to those post types. Users with the appropriate permissions can post internal comments there, and reply to, edit and trash them in place.

Here is a short overview of the features this plugin offers:

* Internal comments can be enabled on every registered post type for which WordPress generates the admin screens.
* Internal comments can be replied to and edited in place, and each change to a comment's text is kept in its revision history.
* Internal comments can be marked as private, so that only their author and the users allowed to read private comments see them.
* Administrators can view a list of all internal comments posted on the site through a submenu of the *Comments* admin menu.
* The number of internal comments a post has is shown in a column of the posts list, from which they can be quick-viewed without opening the post.
* Internal comments work on WooCommerce orders, whether WooCommerce stores them in its own order tables or as posts.

== Installation ==

There are no prerequisites other than the minimum WordPress and PHP versions. Internal comments on WooCommerce orders are tested with WooCommerce 11.4 or newer.

### INSTALL FROM WITHIN WORDPRESS

1. Visit the plugins page within your dashboard and select `Add New Plugin`.
1. Search for `Internal Comments` and click the `Install Now` button.
1. Activate the plugin from within your `Plugins` page.

### INSTALL MANUALLY

1. Download the plugin from https://wordpress.org/plugins/internal-comments/ and unzip the archive.
1. Copy the unzipped `internal-comments` folder into your site's `wp-content/plugins` folder, through SFTP or your host's file manager.
1. Activate the plugin through the `Plugins` menu in WordPress.

### AFTER ACTIVATION

If the minimum WordPress and PHP requirements are met, you will find a submenu called `Internal Comments` under the `Settings` admin menu, which the plugin's `Settings` link on the `Plugins` page also opens. There you will be able to:

1. Choose which post types support internal comments.
1. Choose whether internal comments can be marked as private.
1. Choose whether to remove the plugin's data, internal comments included, when it is uninstalled.

== Frequently Asked Questions ==

= Do internal comments show up on the front-end of the site? =

No. Internal comments are stored under a status of their own, which keeps them out of the front end, comment feeds and public REST API reads, even while the plugin is inactive. While the plugin is deactivated, though, users who can edit a post can still reach its internal comments through WordPress's own comment screens, since deactivation also unloads the safeguard that holds WordPress off them.

= Can I post sensitive information in internal comments? =

Internal comments are meant strictly for internal use, but they are not encrypted in the database, so avoid storing sensitive information in them. Think of them more as a digital version of sticky notes.

= Is this compatible with WooCommerce? =

Yes. You can use internal comments on WooCommerce orders, products and coupons. On orders, the meta box and the orders list column work whether WooCommerce stores orders in its order tables or as posts, with or without the compatibility sync between the two.

= Is this compatible with [insert plugin name]? =

Likely yes. Internal Comments works with all registered post types that use the WordPress admin screens. If you don't find your post type in the plugin's settings, please raise a support question.

= How can I get help if I'm stuck? =

You can open a community support ticket here at [wordpress.org](https://wordpress.org/support/plugin/internal-comments/).

== Screenshots ==

1. The settings page, with the post types that support internal comments.
2. Internal comments in the block editor, with a reply and a private comment.
3. Internal comments on a WooCommerce order.
4. The number of internal comments in the posts list.
5. The quick view of a post's internal comments, opened from the posts list.

== Upgrade Notice ==

= 2.0.0 =
Requires PHP 8.5 and WordPress 7.2. dws becomes tiparna in the comment type (tiparna_internal) and capabilities: update code that names them. 1.2.4 shows no moved comment. Old functions and most hooks work, deprecated; AJAX actions, accessors and CSS classes go.

== Changelog ==

<!-- Start changelog -->

### 2.0.0-rc.6 - 2026-12-30
#### Fixed
- The comment bubble in the posts and orders lists changes color under the pointer and on keyboard focus, as WordPress's own does.

### 2.0.0-rc.5 - 2026-12-27
#### Changed
- A click on the comment bubble in the posts and orders lists opens the quick view, where 1.x linked the bubble to the post's comments on the Comments screen, a link the quick view holds.

#### Fixed
- The Internal Comments column has a width of its own, without which WooCommerce's products list left it none.
- The quick view has a header with the post's title and the close button, which covered the first comment in 2.0.0's earlier prereleases.
- The quick view loads the comments of a post whose row Quick Edit has replaced.

### 2.0.0-rc.4 - 2026-12-27
#### Fixed
- The column of the posts and orders lists shows its count in WordPress's comment bubble, as in 1.x, where 2.0.0's earlier prereleases showed a bare number.

### 2.0.0-rc.3 - 2026-12-26
#### Fixed
- On a site with WooCommerce, the Internal Comments view of the Comments screen lists the internal comments on products, which its counts already included. The plugin now filters comments_list_table_query_args at priority 20, where it was 10.

### 2.0.0-rc.2 - 2026-12-26
#### Fixed
- Capabilities that another plugin gives the signed-in user at run time, as Advanced Access Manager does, count in every check of what that user may do.

### 2.0.0-rc.1 - 2026-12-25
#### Added
- A quick view of a post's internal comments from its row in the posts list, in a native popover, which a click inside never passes to WooCommerce's clickable order rows.
- Each change to an internal comment's text is recorded and listed on its edit screen, which also lets its author change whether it is private, and Tiparna_IC_Comment::get_revisions() lists the earlier texts.
- Export Personal Data and Erase Personal Data cover internal comments: the export lists each one a person wrote, the trash included, and the erasure anonymizes its author, as WordPress does for public comments, and the person in each revision they made, and keeps the text.
- Private comments, which only their author, the authors of the comments that made them private and holders of the see_private_tiparna_internal_comments capability can see, edit or trash.
- REST routes under internal-comments/v1 that list, post, read, edit and trash internal comments, each checking the user's access to the comment and its post.
- The actions created, updated, trashed, restored and deleted under internal_comments/internal_comment/, which fire once for each change to an internal comment made through WordPress, whichever screen or code makes it, and pass the comment as a Tiparna_IC_Comment.
- The meta box asks before deleting an internal comment permanently, on sites that keep no trash.
- tiparna_ic_create_internal_comment() returns a WP_Error that says why it stored no comment, where v1's function returns null, and the meta box shows that reason.
- TIPARNA_IC_DEBUG, a constant that turns the debug log on where a site defines it as true.
- Works with WooCommerce's order tables as well as with orders stored as posts, with or without the sync between them: the meta box on the order screen and the column and quick view in the orders list.

#### Changed
- A comment can be made private only before anyone replies to it; once replied to, a private comment can still be made public.
- A comment marked private where the site no longer allows private comments is refused with a message instead of posted for everyone who can see internal comments.
- A field an extension adds through a settings group's get_group_fields filter stores in the option tiparna_ic_{group}_{id}, where the update copies its value, and names its control with a type or a render callable, where v1 called its callback, and its title as text.
- Each setting moves from v1's dws-internal-comments_general and dws-internal-comments_plugin options to one of its own, tiparna_ic_post_types, tiparna_ic_private_comments_enabled or tiparna_ic_delete_data, while v1's options stay as they were at the update until uninstall.
- Internal comments are stored under a status of their own, tiparna_internal, which WordPress's queries, counts, feeds and REST API leave out, and a background migration moves the comments v1 stored, so a query that asks for internal comments under the approved status finds none.
- Internal comments move from the comment type dws_internal to tiparna_internal, and the old name stops working.
- Rebuilt on the v2 framework, which boots the plugin only where its floors are met and otherwise shows a notice.
- Requires PHP 8.5 and WordPress 7.2, which the v2 framework needs.
- Seeing, editing and trashing an internal comment also needs access to edit its post.
- The capabilities move from names with dws_internal_comment to the same names with tiparna_internal_comment, such as see_tiparna_internal_comments, for every role that holds or is denied one and every user who was given or denied one directly, and a role that had lost one stays without it.
- The deprecated dws_ic_initialization_failure action passes the Throwable that failed the boot, and the plugin boots on plugins_loaded at priority 15, where v1 booted at 10.
- The meta box's CSS classes start with tiparna- instead of dws-, such as tiparna-internal-comment__content, the list of replies drops dws-internal-comments-replies__list, the posts list's count drops dws-internal-comments, and the new comment field takes the id tiparna-internal-comments-new-comment, where v1's was new-internal-comment.
- The meta box, the posts and orders lists' column and the settings page take the id tiparna-internal-comments, where v1's was dws-internal-comments, so the box returns to its default place, which is now above the boxes of the advanced area rather than among them, a user who hid the box or the column sees it again, and a bookmark of the settings page no longer opens it.
- The meta box posts, edits and trashes internal comments in place through the internal-comments/v1 REST routes, by mouse or keyboard, with each outcome announced to screen readers, and replies to them, a premium feature in 1.x.
- The meta box shows a comment's date and time in the site's formats, where v1 always wrote them as 2022-07-17 and 14:05:09, and its link to an author and the posts list's link to a post's internal comments open in the same tab.
- The model class, Tiparna_IC_Comment, is final, and its constructor throws InvalidArgumentException, in place of the framework's NotSupportedException, for a comment that does not exist or is not internal.
- The Plugins screen names Tiparna as the author instead of Deep Web Solutions, and the author and plugin links lead to GitHub.
- Translations come from translate.wordpress.org, and the plugin ships no bundled translation files.
- Uninstall, where the site consents, removes the internal comments and the revisions v1's premium edition recorded on other comments, with the settings, v1's version and notice rows and the plugin's capabilities.
- Uninstalling keeps the data of a site that never ran 2.0.0 while the plugin was active, such as one updated while deactivated and then deleted, since its consent moves with its other settings when 2.0.0 first runs there.
- Updating an internal comment, through wp_update_comment() or a filter on the data the meta box updates, stores its text and its meta, and keeps its author, date, post and parent, which v1 let the update replace.
- v1's general_settings/get_validated_option_value filter no longer decides whether private comments are allowed; option_tiparna_ic_private_comments_enabled replaces it.
- v1's plugin_settings/get_validated_option_value filter no longer decides whether uninstalling removes the plugin's data; option_tiparna_ic_delete_data, which WordPress applies on each site, replaces it.
- WordPress's comment edit screen, Comments screen actions and XML-RPC need both the capability to edit an internal comment and the capability to trash it, since WordPress trashes, deletes and moderates on the same check.

#### Deprecated
- The DWS_IC_NAME, DWS_IC_VERSION, DWS_IC_PATH, DWS_IC_MIN_PHP and DWS_IC_MIN_WP constants; DWS_IC_NAME no longer carries the Deep Web Solutions prefix.
- v1's functions other than the removed ones, each of which still works, with a notice that names its replacement where it has one, and DWS_Internal_Comment, which stays as an alias of the model class, Tiparna_IC_Comment. dws_ic_get_internal_comments() returns a list, where v1's threads were keyed by comment id, and dws_ic_get_comment() returns null for an empty id, where v1 returned the comment of the current loop; its replacement, tiparna_ic_get_internal_comment(), returns internal comments only, as the model.
- v1's hooks other than the removed ones, each of which still fires, with a notice that names the replacement, and before it where that is one of the plugin's hooks.

#### Removed
- dws_ic_di_container(), dws_ic_instance(), dws_ic_component() and dws_ic_instance_initialize(), which exposed v1's framework internals.
- dws_ic_include_view() and the views it included; the meta box's markup comes from the internal_comments/meta_box/ hooks.
- dws_ic_plugin_activate() and dws_ic_plugin_uninstall(); WordPress's activation and uninstall run the plugin's own.
- Freemius: its SDK, its opt-in screens, dws_ic_fs(), dws_ic_fs_init(), dws_ic_fs_settings_url() and the dws_ic_fs_loaded action.
- The comments/before_get_query and comments/after_get_query actions and the query/is_other_query filter, which served v1's query filters; internal comments are hidden by their status instead.
- The dws-internal-comment and dws-can-trash body classes on an internal comment's edit screen, and the redirect that returned that screen to the Internal Comments view after a save it was not opened from; such a save returns to the Comments screen's All view, as for any comment.
- The dws_ic_insert_comment, dws_ic_get_comments, dws_ic_get_comment, dws_ic_update_comment, dws_ic_trash_comment and dws_ic_get_comments_list_output admin-ajax actions; use the internal-comments/v1 REST routes.
- The meta box's jQuery script, its JavaScript hooks and the dws_ic_metabox_vars and dws_ic_ajax_vars objects it read; the meta box prints its forms as HTML templates and talks to the internal-comments/v1 REST routes.
- The permissions/edit_comment_action filter, the ajax and metabox_output script_vars filters and the metabox_output and wp_table_output js_templates actions, which served v1's scripts and templates.
- The premium build's dws_ic_is_private_comment() and dws_ic_are_enabled_private_comments(); use tiparna_ic_is_private_comment() and tiparna_ic_are_enabled_private_comments().
- The settings, general_settings and plugin_settings validate_option_value filters; use pre_update_option_{$option} on save, or option_{$option} on read.
- The settings/get_option_value, settings/update_option_value and settings/delete_option_value filters; use WordPress's option_{$option}, pre_update_option_{$option} and delete_option_{$option} hooks for each setting's option, such as tiparna_ic_post_types.
- The settings/registered_options_page and settings/registered_options_groups actions; use internal_comments/options_page/tabs or internal_comments/options_page/fields.
- The v1 framework's notice-markup actions, under dws_wp_framework/bootstrapper/requirements_error_notice, dws_wp_framework/bootstrapper/requirements_error_list, dws_wp_framework/core/initialization_error and dws_wp_framework/core/initialization_error_list, and its dws_wp_framework/*/init_status filters.
- v1's DeepWebSolutions\Plugins\InternalComments classes and the capability constants they declared.
- v1's install and update notice and its AJAX action, since the plugin grants its capabilities and moves its data by itself.

#### Fixed
- An author can make an internal comment private only while the site allows private comments and they may post them, as the meta box already required.
- An internal comment's link, such as on the Comments screen, leads to the comment in the meta box on its post's or order's edit screen again, as in 1.x.
- Approving, holding or marking an internal comment as spam, through the Comments screen or the REST API, keeps it hidden and mails no one, and restoring one from the trash keeps it hidden.
- A private reply no longer shows in its thread to users who cannot see it, in the meta box or among the replies of the comments tiparna_ic_get_internal_comments() returns.
- A reply to an internal comment posted through WordPress's own REST route is stored as an internal comment, rather than as one anyone can read.
- A selected post type whose plugin is inactive stays in the settings with "(not available)" behind its name, so saving them keeps it selected.
- Backslashes in a new internal comment are kept.
- Clearing every post type on the settings page saves an empty selection, where v1 kept the previous one.
- Editing another user's internal comment also needs the capability to see internal comments, since the edit form starts from its text.
- On phones the posts list's column shows its count once.
- On the Comments screen the type dropdown offers Internal Comments, the menu marks the Internal Comments view as current, and an order's row names it by its number, without a View link to a front end orders lack.
- Posting or editing an internal comment longer than WordPress stores is refused with a message, instead of storing it cut short or recording a revision of an edit that then fails.
- The comment edit screen hides WordPress's parent control for an internal comment, whose every choice saving refuses.
- The Comments screen's general views, Trash included, neither list nor count internal comments, which their own view counts under All, Mine and Trash, without the Pending, Approved and Spam links they never reach.
- The Comments screen shows internal comments only to users who may list them, each only where its reader may see it, and no longer offers to reply to, quick edit, approve or mark spam one.
- The meta box, the posts list's column and its quick view show only to users who may see internal comments, as in 1.x.
- The meta box runs one request at a time, so a repeated Ctrl+Enter never posts twice and Escape keeps a form whose request is pending.
- The meta box speaks its outcomes through WordPress's announcer, shows a reply's or an edit's error inside its form, tied to its field, and names each comment's author and time in its actions.
- The replies of a private comment stay private when it is deleted permanently.
- tiparna_ic_create_internal_comment() deletes a comment marked private whose private flag WordPress failed to store and returns an error, instead of keeping it for everyone who can see internal comments.
- tiparna_ic_create_internal_comment() stores a reply only under an internal comment of the same post and returns an error otherwise, as the meta box already required, since a reply under any other comment showed in no thread.
- tiparna_ic_create_internal_comment() stores nothing and returns an error when a callback of internal_comments/internal_comment/creation_data or of the v1 filter before it returns nothing or drops the comment type, instead of storing an ordinary comment that everyone can read, and the meta box then keeps the text and shows the reason.
- Trashing an internal comment trashes its replies again, as in 1.x, and restoring it restores them.
- WooCommerce's comment counts stay right when an internal comment is trashed, restored, approved, held or marked spam, persistent object cache or not, and after the background move of v1's comments.
- WordPress's reply action refuses internal comments, posted as one or as a reply to one, since it drops a reply's parent stored under the internal status; the meta box posts them through the plugin's REST route.
- WordPress's REST API no longer lets a user read, change or delete an internal comment that the user may not see, edit or trash.

#### Security
- Until the plugin has booted, WordPress refuses every edit, moderation, trashing and deletion of an internal comment, and, booted or not, WooCommerce's order-note routes and note deletion refuse internal comments, and comment feeds, core's REST and XML-RPC comment lists and every comment query that names neither their type nor their status leave them out.

### 1.2.4 - 2022-07-17
#### Changed
- Tested up to WordPress 6.0.1.
- Updated Freemius SDK.

### 1.2.3 - 2022-03-08
#### Fixed
- Notice on inline-save AJAX calls.

#### Security
- Updated Freemius SDK.

#### Changed
- Updated DWS framework.

### 1.2.2 - 2022-02-08
#### Changed
- Tested up to WordPress 5.9.
- Updated DWS framework.

### 1.2.1 - 2022-01-14
#### Changed
- Tested up to PHP 8.1.
- Updated DWS framework.

### 1.2.0 - 2021-12-10
#### Fixed
- Readme.

#### Changed
- Moved most HTML to dedicated files.
- Updated DWS framework.
- Added more automated tests.

### 1.1.2 - 2021-09-27
#### Fixed
- Meta box output on every post type when no post types were selected on the settings page.
- Readme formatting for WordPress.org.

### 1.1.1 - 2021-09-26
#### Fixed
- Fatal error on cron-like requests.
- Language domain inside the dependencies folder.

#### Changed
- Tested with the latest version of WordPress.
- Scripts and styles are only enqueued on relevant admin pages.
- Rebuilt the entire settings page. Please re-save your settings after updating.
- Updated DWS framework.

### 1.1.0 - 2021-09-26
#### Changed
- Released together with 1.1.1, whose entries cover both.

### 1.0.0 - 2021-07-27
#### Added
- First official release.

<!-- End changelog -->

[See the full changelog on GitHub.](https://github.com/tiparna/internal-comments/blob/trunk/CHANGELOG.md)
