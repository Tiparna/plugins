# internal-comments

Internal Comments, the v2 port of the wordpress.org plugin of that name, built on three framework packages (`tiparna/framework-{bootstrap,core,settings}`) from the plugin template, with WooCommerce as an optional host for orders. It ships its own copy of the framework, PHP-DI and their dependencies, prefixed under `Tiparna\InternalComments\Scoped` by php-scoper through configs into `vendor-prefixed/` on every development install, and leaves out the framework's GitHub updater, because wordpress.org delivers its updates. Its architecture follows the framework's conventions 1–10 in [the framework's AGENTS.md](https://github.com/tiparna/framework/blob/trunk/AGENTS.md); this file covers what is particular to the plugin. `docs/ARCHITECTURE.md` describes the boot and the data, `tests/README.md` the suites, and the template's [recipes](https://github.com/tiparna/plugin-template/blob/trunk/docs/recipes.md) the common changes, under the template's `tiparna_tpl` prefix.

v1 sites upgrade in place: migration steps move v1's comments and capabilities to the plugin's names and copy each setting to a row of its own, v1's helper API and model class keep answering to v1's names, and each v1 hook whose name changed fires, deprecated, before its v2 name.

## Layout

```
internal-comments.php        the entry: the @api TIPARNA_IC_FILE, the safeguards, then the build gate, whose notice shows where bootstrap load.php or the built script is missing, then load.php, the floor check, the autoloader and functions.php, then the boot on plugins_loaded 15, the order-tables declaration and deactivation, as static closures
Safeguards.php               the safeguards that hold before and without the boot (Convention 9)
functions.php                the @api tiparna_ic_plugin(), then the includes/ loader; it hooks nothing
uninstall.php                the framework's uninstall engine over Plugin::FOOTPRINT, with Options::DELETE_DATA's consent
src/                         the plugin's classes, each named for its concept
├── Plugin.php               SLUG, PREFIX (tiparna_ic), COMPONENTS, FOOTPRINT, the identity, the logger, the scheduler, the migration runner and the kernel
├── Options.php              the settings by the type each reads as, with their defaults in stored form, and the typed readers
├── Capabilities.php         the twelve capabilities, the roles CapabilityGrants gives them and v1's names for them
├── Migrations.php           get_steps() over the steps, append-only: v1's capabilities and settings, the defaults, then v1's comments; and the option each of v1's settings lives in
├── Migrations/              CommentMove, the batched step that moves v1's comments to the plugin's type and status
├── Settings.php             the settings page under Settings, its General and Plugin tabs, and the plugin row's links
├── Permissions.php          the three meta capabilities, and core's edit_comment on an internal comment
├── Comments.php             the comment type, status and private meta, the guards that keep internal comments under their status, the plugin's action for each change to one, and the revision record
├── CommentsList.php         the loader of the list template the meta box prints and the REST routes answer with
├── MetaBox.php              the meta box on the edit screens of posts and orders of the selected types, with its forms
├── RestRoutes.php           the internal-comments/v1 routes the meta box and the quick view use
├── ListColumn.php           the posts and orders list column with its quick view
├── CommentsScreen.php       the Comments screen's view of internal comments, and their place in its other views, counts and actions
├── CommentEditScreen.php    the comment edit screen's revisions and privacy, and the fields it hides
└── PersonalData.php         the personal data exporter and eraser for internal comments
models/                      Tiparna_IC_Comment.php, the global model class on the classmap, wrapping an internal comment with the user's permissions on it
templates/admin/             the comment list, each comment with its replies, and the meta box's forms, with the hooks they fire, loaded through load_template() and reading only $args
includes/                    more @api functions and constants, grouped by topic, loaded in name order, _-prefixed files skipped
├── settings.php             the readers of the selected post types and of private comments
├── comments.php             the comment API: create, read, thread, trash meta, privacy
├── deprecated.php           the names v1 gave its functions, constants and model
└── metadata.php             the slug, name and version getters, the plugin's surface for a peer plugin
assets/src/                  the meta box's and quick view's TypeScript and SCSS, sharing the comment list's look through _comments.scss, built into assets/build/ (untracked); the release ships its sources, as wordpress.org asks of compiled code
changelog/                   the pending entries changelog:write turns into CHANGELOG.md and readme.txt's changelog
```

## Commands

```sh
composer packages-install    # dependencies, then php-scoper into vendor-prefixed/
composer test:unit
composer test:integration    # starts .wp-env.tests.json, then runs test:integration:run, which builds the scripts first
composer test:integration:multisite  # the same on .wp-env.multisite.json, for the multisite group the default run skips
composer test:integration:redis  # the same on .wp-env.redis.json, behind its persistent object cache; :sqlite likewise
composer test:integration:mutation  # changes the code step by step and reports the changes no test notices; test:unit:mutation likewise
composer quality-check       # manifest and changelog validation, PHPCS (both profiles), PHPStan (both profiles), Unit and Integration
composer changelog:add       # stages an entry in changelog/, which the release step in the monorepo's CONTRIBUTING.md writes
npm run setup                # both installs, the scripts' build, then the development site
npm run build                # the meta box's and quick view's assets through the local wp-scripts; npm run start watches them
npm run lint                 # lint:scripts (ESLint), lint:styles (Stylelint) and lint:types (tsc)
npm run test:e2e             # Playwright on .wp-env.tests.json, starting it if needed; the scripts must be built
npm run quality-check:all    # composer quality-check, then npm run lint and npm run test:e2e
```

The Integration scripts set `CI=1`, which keeps wp-env's progress spinner out of their output. Run wp-scripts only through the npm scripts or `node_modules/.bin/wp-scripts`: `npx wp-scripts` can install an unrelated package of that name.

## Environments

- `.wp-env.json`: development, as `local`, on port 8824, behind `npm run setup` and `wp-env:*`. The framework rethrows boot and migration failures there.
- `.wp-env.tests.json`: Integration and end to end, as `production`, on port 8825, behind `wp-env:tests:*`, `composer test:integration` and `npm run test:e2e`. The end-to-end suite deactivates and reactivates WooCommerce there.
- `.wp-env.multisite.json`: a network with WooCommerce and the plugin network-activated, as `production`, on port 8829, behind `wp-env:multisite:*` and `composer test:integration:multisite`, for the Integration suite's `multisite` group.
- `.wp-env.redis.json`: the tests site behind the Redis Object Cache plugin's drop-in, on a Redis server its `afterStart` script starts on port 8836, as `production`, on port 8834, behind `wp-env:redis:*` and `composer test:integration:redis`.
- `.wp-env.sqlite.json`: the tests site behind the SQLite Object Cache plugin's drop-in, as `production`, on port 8835, behind `wp-env:sqlite:*` and `composer test:integration:sqlite`.

Each runs the PHP its file's `phpVersion` names, with WooCommerce from `vendor/` and its order tables on.

## Conventions

1. **Placement and surface.** The global namespace holds only the plugin's contract, each global `@api`, which `GlobalsTest` checks, and tested: the entry's `TIPARNA_IC_FILE`, the functions and constants `functions.php` and `includes/` declare, among them v1's helper API and the accessor, whose composition root is internal, and `Tiparna_IC_Comment` in `models/`. `functions.php` and `includes/` hold functions and constants only: the entry hooks the boot, the WooCommerce feature declaration and the deactivation, as static closures. The globals load before the boot, so they stay defined whether or not it succeeds, and until it has, the `src/` code an `@api` function or the model calls reaches nothing the boot checks, such as WooCommerce, and does something neutral in its place. Integrators touch only those globals, the plugin's hooks and WordPress's and WooCommerce's APIs on the contract's literal names, never `src/` or `Safeguards.php`. A symbol enters without a named caller when its signature holds only scalars, WordPress and WooCommerce types and the plugin's models, and when it:

   - exposes a noun or verb the plugin's screens give an admin, a decision the plugin makes, an event when it changes its data, or the inverse of an operation it exposes;
   - guards what the literal's direct use would skip, such as a lock, a per-site key, a list's read-modify-write or paired keys;
   - runs the implementation the plugin's own code runs, an exception taking the owner's ruling.

   The surface keeps one model per noun, a new capability of a concept being a method on its model; puts an open set of interchangeable behaviors behind one `models/` interface with register, get-one and get-all functions, never a function per variant; gives a setting no reader, exposing the decision it feeds instead; fires an action for each change to the plugin's data; and admits nothing lock-bound or php-scoper-typed.

   Every other symbol is a member of a final class in `src/` named for its concept, `protected` wherever only its class uses it: the composition root, which holds the footprint, a component, `Options`, `Migrations` or another class that registers no hooks, such as `CommentsList`. No namespace or folder is named "Internal". Container definitions are composition and stay in `Plugin::get_definitions()`; a component takes the plugin's identity, or a service such as `Assets`, by constructor.
2. **Request context.** `is_admin()` is false on REST requests and true in admin-ajax ones, so an admin-only feature decides the request context in its callbacks, never in `should_load()`.
3. **Add-ons.** An add-on extends a base plugin only through the base plugin's contract. It reads a template-built base plugin's slug, name and version through that plugin's `{prefix}_get_plugin_*()` getters, asks its decision functions, such as this plugin's `tiparna_ic_is_private_comment()`, and otherwise reads its options through `get_option()` on their contract names. It calls the base plugin's functions no earlier than `plugins_loaded`, or than the hook a function's docblock names, since the add-on may load first, and behind `function_exists()`, since a base plugin below its floors or with a partial build may stay active without defining them, and registers its extensions on the base plugin's `{root}/boot/succeeded`, which fires only once that plugin has booted, adding that callback before `plugins_loaded` reaches priority 15, where the base plugin boots, such as from its main file.
4. **Request reads.** An integer or boolean is read as `filter_var( wp_unslash( $_POST['key'] ?? '' ), FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE ) ?? $default` (`FILTER_VALIDATE_BOOL` for a boolean, where an absent key reads false, as an unchecked checkbox posts nothing), and a string through an `is_string()` guard and the field's sanitizer; never `filter_input()`, the `default` filter option or a cast on request input. A REST route declares each parameter's type and sanitizer in its `args`.
5. **Options and data.** Each setting is one autoloaded option, listed in `Options::SETTINGS` under the type it reads as, with its default in stored form, which the seeding step stores after the copy of v1's settings, a release that adds settings seeds again, and its field takes from `Options::prepare_field()`. Outside the safeguards and the migration steps, settings are read only through `Options`' typed readers. `Migrations::V1_SETTINGS` maps v1's group and field ids to the options, for the copy of v1's settings, v1's functions in `includes/deprecated.php`, which fire v1's filters on values, and v1's filter on fields, which `Settings` fires. A setting v1 did not have never appears there. Option, transient and meta keys live under `tiparna_ic_`, or `_tiparna_ic_` for hidden meta, while v1's `dws-internal-comments_` rows stay until uninstall. The footprint covers those prefixes and every name v1 stored.
6. **Internal status.** An internal comment is stored under the `tiparna_internal` status, which keeps it out of WordPress's queries, counts, feeds and REST API without the plugin's help, so no code stores one under another status but WordPress's two for the trash, and a query that lists them names the status. Every check of what a user may do with one goes through the `see_`, `edit_` and `trash_tiparna_internal_comment` meta capabilities.
7. **Order storage.** Order code takes ids WooCommerce resolves in either storage, through `Comments::get_post_type()` and `edit_post`, which WooCommerce maps for orders, and WooCommerce's screen ids and list hooks, never the posts table, and every Integration row whose outcome the order storage can change runs on all four storages through `OrderStorageTrait`: posts and the order tables, each with the sync on and off.
8. **v1 hooks.** A v1 hook the plugin still fires keeps its v1 literal, fired first through `apply_filters_deprecated()` or `do_action_deprecated()` with `'2.0.0'` and the v2 name, then the v2 name. v1's settings value filters have no v2 name: they name the option's own `option_{$option}` filter.
9. **Safeguards.** `Safeguards.php` holds the safeguards `docs/ARCHITECTURE.md` describes. `Permissions` relaxes the two that refuse WordPress's own changes to an internal comment, through `map_meta_cap` and core's REST comments controller, by `internal_comments/core_comment_actions/should_restrict` after the boot; the comment-query one spares a query naming the type or status after the boot, the cache-domain one acts only before it, and the others never relax. A new safeguard follows the template's safeguard recipe: `register()` hooks it as a static closure, which no code can remove by name, and it relaxes only through its own filter, through the protected `is_relaxed()`. The entry requires the class by path before the build check, so it parses on PHP 7.4 and calls only WordPress APIs present at the oldest WordPress the bootstrap package runs on, or guards them, which `phpstan.safeguards.neon` checks.
10. **Migrations.** The steps are append-only: a step converges from any partial state, verifies its writes and throws when one fails. Bulk work is a batched step, a final class of its own in `src/Migrations/`, which runs only from the runner's scheduled hook in a request where the plugin has booted. A step names each stored name it touches, such as an option or meta key or the comment type, and each default as a literal and reads stored rows directly, never through `Options`, a reader or a constant another class declares, so a later rename leaves what it does as it shipped; only the seeding step reads `Options::get_defaults()`, and the capability step `Capabilities::V1_NAMES`, which no release changes.

## Contract

The plugin's contract is the elements tagged `@api`, the hooks it fires, its REST routes with their arguments and error codes, but not the markup in their `html` field, and the names it stores, checks or documents: its option, comment meta and capability names, its comment type and status, and the `TIPARNA_IC_DEBUG` constant a site defines. Each stored or checked name is written whole on the `src/` class that owns it, a setting's option in `Options::SETTINGS` and any other name as a constant, never as a global constant or an enum, and its literal is the contract. Breaking the contract ships as the next major. Every other function, constant and class, `src/` included, is internal and changes in any release. A release that renames, moves or removes a public method registered on a hook, or changes that hook or its priority, says so in its changelog, since a site may have unhooked it.

## Tests

- Write the fewest tests that catch a realistic regression; none is a valid result for wiring, configuration or copy that a behavioral test already covers. Keep a test, and each case of its data provider, only when a realistic code change that no other test or case catches would fail it, and prove that by breaking the line it protects and watching it fail.
- Cover the happy path and the one to three flows that matter: a failure that loses data or access, the bug being fixed, or an error a caller branches on. A bug fix starts with a test that fails without it.
- Drive the code through its public entry point. Assert exact values with strict equality, against literals rather than the code's own helpers, and pair a broad exception type with its message. A test never restates a constant or swallows a failure.
- A test never reaches a non-public member of the plugin or the framework, through reflection or `Closure::bind()`. Reflection only sets or clears WordPress's or WooCommerce's static state that they offer no public way to change, or reads a closure's name, declaring class or file, or a class's name, public constants or docblock.
- No test exists only to assert that a symbol exists. An existence check may guard that a test runs in the environment it assumes, or observe loading where that is the behavior under test.
- A test reads source text only to enforce a structural rule no linter checks, such as `GlobalsTest`'s, or to keep identical a copy with a reason of its own, and never to check how a behavior is implemented.
- An Integration test holds with and without a persistent object cache, since CI runs the suite behind Redis and SQLite too.
- Tests use real instances, and the Integration suite real WordPress and WooCommerce. Beyond a recording spy at a process or I/O boundary, such as an external command, an HTTP request or a logger's sink, a double needs the maintainer's approval.
- Near-identical tests become one test over a `#[DataProvider]` with one kebab-case case per rule or branch it covers, and a new case extends an existing test or file before it adds one.
- Tests mirror the namespace of what they cover and are `final` classes named `<Class>[<Aspect>]Test`, or after the family they cover, with `test_snake_case` methods and no docblocks or regions.

## Style

- Every PHP file opens with `<?php declare( strict_types=1 );`, uses `array()`, `final` classes, `protected` over `private` and `#[\Override]` on overrides, and groups class members in `// region NAME` blocks outside `tests/`.
- Docblocks open with one third-person sentence naming the role, such as "Returns …", plus a second paragraph only for a non-obvious why; property and constant docblocks open with "The …", constructors read "Constructor.", overrides read `{@inheritDoc}`. Every other function docblock ends with `@return`, `@return  void` included; tag values align at column 10, each `@param` stays on one line, and `@throws` reads "Thrown when …". Every public `do_action()` and `apply_filters()` carries a hook docblock.
- A hook the plugin fires is named `internal_comments/area/name`, its root the slug with underscores for its dashes, as the framework roots its own, with `/` between levels and `_` between words, and its last level says what kind of hook it is: a past participle for an event (`internal_comments/internal_comment/created`), `before_` or `after_` for a position (`internal_comments/meta_box/before_comment_actions`), an imperative for a scheduled hook, a predicate (`is_`, `has_`, `can_`, `should_`) for a boolean filter, and the noun of the value for any other filter, plural for a list (`internal_comments/meta_box/comment_classes`).
- An element v1 had keeps v1's `@since`, and its `@version` names the release that last changed it.
- Inline comments state a non-obvious why in one capitalized sentence, and every file describes the present, never the change; a `phpcs:ignore` names its sniff and gives a reason.
- `src/` is one concept folder, so a class goes in the first place that fits: a concrete member of a framework kind that the framework keeps in a plural folder takes the framework's path (`EditScreen/Hosts/`, `EditScreen/Stores/`); a feature the plugin turns on as a whole gets a singular folder holding its gate, the gate's children and its fields class; a member of a set the plugin grows by a class per case, such as a batched migration step, an unlock strategy per rule or an integration per companion plugin, goes in the set's plural folder from its first member, beside the class that lists the members (`Migrations/`, beside `Migrations.php`); and anything else, the template's anatomy and every plugin-wide component, sits at the root. Folder names are PascalCase nouns, never a bare verb, so a folder says what it holds.
- Markdown keeps one line per paragraph, sentence-case headings and an impersonal, present-tense voice.
- Commit subjects are capitalized imperatives of 72 characters or fewer, with no `type(scope):` prefix and no trailing period. The body says what was wrong and why before what changed, and an agent-assisted commit ends with `Assisted-by: <agent>:<model-id>`, never `Co-Authored-By`.

## Limitations

- Integration and end to end share the tests site, so a row that changes shared data in a separate process restores it there, or flushes the parent's object cache in `#[AfterClass]`, and an end-to-end spec sets its own preconditions, since either suite may run first.
- The end-to-end suite runs on the order tables only, as the tests site stores orders; the Integration rows cover the posts storage.
- Comments stored under v1's `dws_internal` type once the migration has run, by a return to 1.2.4 or the import of a v1 site's export, stay hidden, and nothing moves them.
- Core's comment edit screen hides an internal comment's author, status, date and parent through a style on core's element ids and classes, so a core release that renames them shows those fields again, and saving still keeps them as stored; the Comments screen hides an order's View link the same way. Core's screen stores any comment meta its form posts, so whoever may edit an internal comment can write its revision records. It opens only to a user who can both edit and trash the comment, because core checks `edit_comment` for both, and a role that can only edit edits in the meta box.
- A role given the Comments screen's list capability without `see_private_tiparna_internal_comments`, or without access to edit every post, can see a page of internal comments run short of its size, and view counts above the rows listed, because the comments it may not see are dropped after the query, which cannot follow a private comment's chain of owners.
- WordPress and WooCommerce export content and orders with their own SQL, and WooCommerce offers no filter that leaves a comment out, so a user with the `export` capability, which shop managers hold by default, gets every internal comment of what they export, private ones included.
- A comment turns private only before anyone replies to it, so every reply under a private comment comes from a user who could see it; code that adds the flag with `add_comment_meta()` passes neither this rule nor the author rule, which keeps imports of private comments working. In a thread 1.2.4 made private after others had replied, deleting the first comment permanently shows each reply's author the replies beneath it. A private comment reads as ordinary between WordPress's insert of its row and of its meta, and a reply loses the privacy it took from a comment deleted for good when the write that carries it over fails while the deletion succeeds.
- WordPress counts an internal comment stored approved, as 1.2.4 stored them and as a failed move back leaves one, in its post's comment count, which it reads with its own SQL. WooCommerce updates its cached comment counts as comments change status, so until it recounts, the Comments screen can count trashed internal comments under Trash while the plugin cannot boot, and 1.2.4's under All and Approved until the last of them has moved.
- Restoring an internal comment restores every trashed reply under it, even one trashed on its own before.
