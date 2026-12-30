# quote-requests-for-woocommerce

A WordPress plugin built on the four framework packages (`tiparna/framework-{bootstrap,core,settings,woocommerce}`), from the template that starts every such plugin. It ships its own copy of the framework, PHP-DI and their dependencies, prefixed under `Tiparna\QuoteRequests\Scoped` by php-scoper through configs into `vendor-prefixed/` on every development install. Its architecture follows the framework's conventions 1–10 in [the framework's AGENTS.md](https://github.com/tiparna/framework/blob/trunk/AGENTS.md); this file covers what is particular to the plugin. `docs/ARCHITECTURE.md` describes the boot, `docs/recipes.md` the common changes, `tests/README.md` the suites.

## Layout

```
quote-requests-for-woocommerce.php      the entry: the @api TIPARNA_QRWC_FILE, the build gate, whose notice shows where bootstrap load.php or the built scripts are missing, then load.php, the updater, the floor check, the autoloader and functions.php, then the boot on plugins_loaded 15, the HPOS declaration (false) and deactivation, as static closures
functions.php                the @api tiparna_qrwc_plugin(), then the includes/ loader; it hooks nothing
uninstall.php                the framework's uninstall engine over Plugin::FOOTPRINT, with Options::DELETE_DATA's consent
src/                         the plugin's classes, each named for its concept
├── Plugin.php               SLUG, PREFIX (tiparna_qrwc), COMPONENTS, FOOTPRINT, the identity, the logger, the scheduler, the migration runner and the kernel
├── Options.php              the settings by the type each reads as, with their defaults in stored form and their limits, and the typed readers
├── Migrations.php           get_steps() over the protected steps, append-only
├── Settings.php             the WooCommerce settings tab tiparna_qrwc: its registration, the uninstall consent and each feature's fields
├── Blocks.php               the blocks from blocks/build/blocks-manifest.php and the block-editor script
└── Greeting/                the greeting: GreetingFeature, gated on its setting, its AccountDashboardGreeting child, which owns the default message and the decision whether a customer sees the greeting, and GreetingSettings, its fields
includes/                    more @api functions and constants, grouped by topic, loaded in name order, _-prefixed files skipped
├── greeting.php             whether a customer sees the greeting, the decision another plugin asks about
└── metadata.php             the slug, name and version getters, the plugin's surface for a peer plugin
blocks/src/, assets/src/     TypeScript, SCSS and each block's render.php, built into blocks/build/ and assets/build/ (untracked)
models/, templates/          empty extension points, for the @api model classes and interfaces and for template partials
.github/scripts/fill-in-scaffold.sh  the fill-in's sweep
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
npm run setup                # both installs, the scripts' build, then the development site
npm run build                # blocks and assets through the local wp-scripts; npm run start watches them in a POSIX shell
npm run lint                 # lint:scripts (ESLint), lint:styles (Stylelint) and lint:types (tsc)
npm run test:e2e             # Playwright on .wp-env.tests.json, starting it if needed; the scripts must be built
npm run quality-check:all    # composer quality-check, then npm run lint and npm run test:e2e
```

The Integration scripts set `CI=1`, which keeps wp-env's progress spinner out of their output. Run wp-scripts only through the npm scripts or `node_modules/.bin/wp-scripts`: `npx wp-scripts` can install an unrelated package of that name.

## Environments

- `.wp-env.json`: development, as `local`, on port 8840, behind `npm run setup` and `wp-env:*`. The framework rethrows boot and migration failures there.
- `.wp-env.tests.json`: Integration and end to end, as `production`, on port 8841, behind `wp-env:tests:*`, `composer test:integration` and `npm run test:e2e`. The end-to-end suite deactivates and reactivates WooCommerce there.
- `.wp-env.multisite.json`: a network with WooCommerce and the plugin network-activated, as `production`, on port 8842, behind `wp-env:multisite:*` and `composer test:integration:multisite`, for the Integration suite's `multisite` group.
- `.wp-env.redis.json`: the tests site behind the Redis Object Cache plugin's drop-in, on a Redis server its `afterStart` script starts on port 8845, as `production`, on port 8843, behind `wp-env:redis:*` and `composer test:integration:redis`.
- `.wp-env.sqlite.json`: the tests site behind the SQLite Object Cache plugin's drop-in, as `production`, on port 8844, behind `wp-env:sqlite:*` and `composer test:integration:sqlite`.

Each runs the PHP its file's `phpVersion` names, with WooCommerce from `vendor/` and its order tables on.

## Conventions

1. **Placement and surface.** The global namespace holds only the plugin's contract, each global `@api`, which `GlobalsTest` checks, and tested: the entry's `TIPARNA_QRWC_FILE`, the functions and constants `functions.php` and `includes/` declare, among them the accessor, whose composition root is internal, and the classes and interfaces of `models/`. `functions.php` and `includes/` hold functions and constants only: the entry hooks the boot, the WooCommerce feature declaration and the deactivation, as static closures. The globals load before the boot, so they stay defined whether or not it succeeds, and until it has, the `src/` code an `@api` function calls reaches nothing the boot checks, such as WooCommerce, and does something neutral in its place. Integrators touch only those globals, the plugin's hooks and WordPress's and WooCommerce's APIs on the contract's literal names, never `src/` or `Safeguards.php`. A symbol enters without a named caller when its signature holds only scalars, WordPress and WooCommerce types and the plugin's models, and when it:

   - exposes a noun or verb the plugin's screens give an admin, a decision the plugin makes, an event when it changes its data, or the inverse of an operation it exposes;
   - guards what the literal's direct use would skip, such as a lock, a per-site key, a list's read-modify-write or paired keys;
   - runs the implementation the plugin's own code runs, an exception taking the owner's ruling.

   The surface keeps one model per noun, a new capability of a concept being a method on its model; puts an open set of interchangeable behaviors behind one `models/` interface with register, get-one and get-all functions, never a function per variant; gives a setting no reader, exposing the decision it feeds instead; fires an action for each change to the plugin's data; and admits nothing lock-bound or php-scoper-typed.

   Every other symbol is a member of a final class in `src/` named for its concept, `protected` wherever only its class uses it: the composition root, which holds the footprint, a component, `Options`, `Migrations` or another class that registers no hooks. No namespace or folder is named "Internal". Container definitions are composition and stay in `Plugin::get_definitions()`; a component takes the plugin's identity, or a service such as `Assets`, by constructor.
2. **Variants.** A component that exists only in one build variant is a child in a branch of its parent's `get_child_component_classes()`, never a second entry in `COMPONENTS`.
3. **Request context.** `is_admin()` is false on REST requests and true in admin-ajax ones, so an admin-only feature decides the request context in its callbacks, never in `should_load()`.
4. **Add-ons.** An add-on extends a base plugin only through the base plugin's contract. It reads a template-built base plugin's slug, name and version through that plugin's `{prefix}_get_plugin_*()` getters, asks its decision functions, such as `tiparna_qrwc_should_show_greeting()`, and otherwise reads its options through `get_option()` on their contract names. It calls the base plugin's functions no earlier than `plugins_loaded`, or than the hook a function's docblock names, since the add-on may load first, and behind `function_exists()`, since a base plugin below its floors or with a partial build may stay active without defining them, and registers its extensions on the base plugin's `{root}/boot/succeeded`, which fires only once that plugin has booted, adding that callback before `plugins_loaded` reaches priority 15, where the base plugin boots, such as from its main file.
5. **Request reads.** An integer or boolean is read as `filter_var( wp_unslash( $_POST['key'] ?? '' ), FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE ) ?? $default` (`FILTER_VALIDATE_BOOL` for a boolean, where an absent key reads false, as an unchecked checkbox posts nothing), and a string through an `is_string()` guard and the field's sanitizer; never `filter_input()`, the `default` filter option or a cast on request input.
6. **Options and data.** Each setting is one autoloaded option, listed in `Options::SETTINGS` under the type it reads as, with its default in stored form, which the first migration seeds, a release that adds settings seeds again, and its field takes from `Options::prepare_field()`, and with a number's limits; a feature's fields live in its folder's fields class. Outside the safeguards and the migration steps, options are read only through `Options`' typed readers, which hold a number to its limits and translate nothing; a translated default belongs to the component that shows it, as the greeting's message does. Everything stored lives under `tiparna_qrwc_`, or `_tiparna_qrwc_` for hidden meta, but for scheduled jobs, whose hooks take the hook root as every hook does and whose Action Scheduler group is the bare `tiparna_qrwc`. The footprint covers the prefix's options, transients and user meta; object meta needs a `meta_prefixes` entry per type, and anything else, such as a scheduled hook, its own entry, but for the names the framework stores and schedules under, which it adds itself.
7. **Safeguards.** Where a plugin has safeguards, they live in `Safeguards.php`, a final class whose `register()` hooks each safeguard as a static closure, which no code can remove by name, so a safeguard relaxes only through its own filter, through the protected `is_relaxed()` (`docs/recipes.md`); only what other classes read is public. The entry requires the class by path before the build check, so it parses on PHP 7.4 and its safeguards call only what their hook hands them, WordPress APIs present at the oldest WordPress the bootstrap package runs on and WooCommerce APIs present since 3.6, guarding anything newer with `function_exists()` or `method_exists()`. WordPress loads the plugin while WooCommerce is inactive, so a safeguard that calls WooCommerce is hooked from one closure, which `register()` runs on `woocommerce_loaded`, or at once where that has fired already, as on the request that activates the plugin; WooCommerce fires it, since 3.6, once every plugin has loaded. `phpstan.safeguards.neon` reads the class and the entry, with WooCommerce's stubs loaded, and checks the WordPress floor; review checks the WooCommerce floor, which no tool reads.
8. **Migrations.** The steps are append-only: a step converges from any partial state, verifies its writes and throws when one fails. A step names each stored name it touches, such as an option or meta key or a scheduled hook, and each default as a literal and reads stored rows directly, never through `Options` or a constant another class declares, so a later rename leaves what it does as it shipped; the seeding step alone reads `Options::get_defaults()`.
9. **WordPress floor.** The plugin calls only APIs its `Requires at least` has, PHP's and JavaScript's alike: PHPStan's wp-compat reads the floor from that header, and CI runs the end-to-end suite on the floor's WordPress, which supplies the `@wordpress/*` scripts at runtime.

## Contract

The plugin's contract is the elements tagged `@api`, the hooks it fires, its REST routes and the names it stores, checks or documents: option, meta, user-option and capability names, comment types and statuses, admin-post actions and nonces, and constants a site defines. Each stored or checked name is written whole on the `src/` class that owns it, a setting's option in `Options::SETTINGS` and any other name as a constant, never as a global constant or an enum, and its literal is the contract. Breaking the contract ships as the next major. Every other function, constant and class, `src/` included, is internal and changes in any release. A release that renames, moves or removes a public method registered on a hook, or changes that hook or its priority, says so in its changelog, since a site may have unhooked it.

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
- A hook the plugin fires is named `quote_requests_for_woocommerce/area/name`, its root the slug with underscores for its dashes, as the framework roots its own, with `/` between levels and `_` between words, and its last level says what kind of hook it is: a past participle for an event, `before_` or `after_` for a position, an imperative for a scheduled hook (`quote_requests_for_woocommerce/records/prune`), a predicate (`is_`, `has_`, `can_`, `should_`) for a boolean filter (`quote_requests_for_woocommerce/data_export/should_restrict`), and the noun of the value for any other filter, plural for a list.
- Inline comments state a non-obvious why in one capitalized sentence, and every file describes the present, never the change; a `phpcs:ignore` names its sniff and gives a reason.
- `src/` is one concept folder, so a class goes in the first place that fits: a concrete member of a framework kind that the framework keeps in a plural folder takes the framework's path (`EditScreen/Hosts/`, `EditScreen/Stores/`); a feature the plugin turns on as a whole gets a singular folder holding its gate, the gate's children and its fields class (`Greeting/`); a member of a set the plugin grows by a class per case, such as a batched migration step, an unlock strategy per rule or an integration per companion plugin, goes in the set's plural folder from its first member, beside the class that lists the members (`Migrations/`, beside `Migrations.php`); and anything else, the template's anatomy and every plugin-wide component, sits at the root. Folder names are PascalCase nouns, never a bare verb, so a folder says what it holds.
- Markdown keeps one line per paragraph, sentence-case headings and an impersonal, present-tense voice.
- Commit subjects are capitalized imperatives of 72 characters or fewer, with no `type(scope):` prefix and no trailing period. The body says what was wrong and why before what changed, and an agent-assisted commit ends with `Assisted-by: <agent>:<model-id>`, never `Co-Authored-By`.

## Limitations

- Integration and end to end share the tests site, so a row that changes shared data in a separate process restores it there, or flushes the parent's object cache in `#[AfterClass]`, and an end-to-end spec sets its own preconditions, since either suite may run first.
- The release zip carries the TypeScript and SCSS sources beside the built files, since a plugin's repository may be private and the zip is then the only place its users find them.
