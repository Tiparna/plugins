# Internal Comments

Lets the people who run a site leave comments that only they can read on its posts, orders and other content.

After the post types that support internal comments are selected in the plugin's settings, a meta box on their edit screens lists a post's internal comments and lets users with the right capabilities post, reply to, edit and trash them in place. A comment can be marked private, a column in the posts list counts a post's comments and opens a quick view of them, the Comments screen lists internal comments under a view of their own, and each comment's edit screen keeps its earlier texts. Internal comments are stored under a status of their own, which keeps them out of the comment lists, counts, feeds and REST responses WordPress shows visitors, even while the plugin is inactive, and while the plugin is active but cannot boot, WordPress refuses every edit and moderation of them.

## Requirements

The entry file's headers state the floors: `Requires PHP` and `Requires at least` for WordPress. On a site below them, WordPress shows its own notice and none of the plugin's features load. WooCommerce is optional; internal comments on its orders need the version `WC requires at least` names, in either of its order storages.

## Installation

Install the plugin from the WordPress plugin directory under Plugins → Add New Plugin, where its later releases arrive too, then open its settings page from the Settings link on its row of the Plugins screen. Each release also attaches `internal-comments.zip` to the repository's GitHub release.

## Extending

Other plugins integrate through the plugin's functions, its `Tiparna_IC_Comment` model, its hooks and WordPress's APIs on the names below, never through its classes in `src/`. They call its functions no earlier than `plugins_loaded`, and behind `function_exists()`, since the plugin may load later or stay active below its floors without defining them, and register their extensions on `internal_comments/boot/succeeded`, hooked before `plugins_loaded` reaches priority 15, where the plugin boots; until then a comment query that names their type or status returns none of them.

- The functions in `includes/comments.php` create and read internal comments, such as `tiparna_ic_create_internal_comment()`, which returns the new comment's id or a `WP_Error` that says why none is stored, so its caller checks the result with `is_wp_error()`, `tiparna_ic_get_internal_comments()`, which returns a post's comments the current user can see as `Tiparna_IC_Comment` objects, their replies too, `tiparna_ic_get_internal_comment()`, which returns one internal comment as that object without checking who may see it, and null for any other comment, `tiparna_ic_is_internal_comment()`, and `tiparna_ic_is_private_comment()`, which answers true or false for an internal comment and null for any other. `Tiparna_IC_Comment::get_revisions()` lists a comment's earlier texts, newest first.
- `tiparna_ic_get_selected_post_types()` lists the post types that take internal comments, and `tiparna_ic_are_enabled_private_comments()` answers whether the site allows private comments.
- `tiparna_ic_get_plugin_slug()`, `tiparna_ic_get_plugin_name()` and `tiparna_ic_get_plugin_version()` read the plugin's header.
- Every hook is named `internal_comments/area/name`, under v1's root. A name v1 fired still fires, unless `CHANGELOG.md` lists it as removed, with a notice that names its replacement, and before it where that is one of the plugin's hooks. `internal_comments/boot/succeeded` or `internal_comments/boot/failed` fires once the plugin's boot has an outcome, and `internal_comments/core_comment_actions/should_restrict` decides whether WordPress refuses its own edits, moderation, trashing and deletion of an internal comment, which it does until the plugin has booted.
- `internal_comments/internal_comment/created`, `updated`, `trashed`, `restored` and `deleted` fire after each change to an internal comment made through WordPress's comment functions, whichever screen or code makes it, and pass the comment as a `Tiparna_IC_Comment`. Trashing a comment trashes its replies too, each with its own action, and a site that keeps no trash fires `deleted` instead. Trashing or restoring a whole post, erasing a person's data and the update from v1 change comments by direct queries, which fire none.
- The meta box and the quick view use the `internal-comments/v1` REST routes, whose `html` field holds markup that can change in any release, and internal comments are comments of the `tiparna_internal` type and status.
- The settings are the options `tiparna_ic_post_types`, `tiparna_ic_private_comments_enabled` and `tiparna_ic_delete_data`, which `get_option()` reads, a checkbox as `yes` or `no`. What a user may do with a comment is checked through the `see_tiparna_internal_comment`, `edit_tiparna_internal_comment` and `trash_tiparna_internal_comment` capabilities.

## Development

Development needs PHP and Composer at the `Requires PHP` floor or later, Node.js and npm at `package.json`'s `engines`, and Docker for `@wordpress/env`.

Install the dependencies, prefix the framework into `vendor-prefixed/`, build the scripts and start the development site on <http://localhost:8824>:

```sh
npm run setup
```

wp-env publishes the development site on every network interface, with fixed development credentials, so other devices on the local network can reach it.

Rebuild the scripts and styles on every change:

```sh
npm run start
```

Run the manifest and changelog checks, PHPCS, PHPStan, and the Unit and Integration suites, starting the tests site on <http://localhost:8825> as needed:

```sh
composer quality-check
```

Install the browser the end-to-end suite runs in, initially and after a Playwright update that needs a new browser revision:

```sh
npx playwright install chromium
```

Run the end-to-end suite against the tests site:

```sh
npm run test:e2e
```

Lint the scripts, styles and types:

```sh
npm run lint
```

`docs/ARCHITECTURE.md` describes how the plugin loads, boots and stores its data, `tests/README.md` describes the test suites, and `AGENTS.md` holds the conventions for people and agents working on the code. The plugin template's [recipes](https://github.com/tiparna/plugin-template/blob/trunk/docs/recipes.md) hold the step-by-step changes a plugin built from it makes, under the template's `tiparna_tpl` prefix.

The plugin is developed in the [plugins](https://github.com/tiparna/plugins) monorepo under `plugins/internal-comments/`, and its mirror is read-only, so issues and pull requests go to the monorepo, and vulnerability reports follow `SECURITY.md`.
