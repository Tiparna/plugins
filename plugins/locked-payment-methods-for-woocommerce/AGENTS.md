# locked-payment-methods-for-woocommerce

Locked Payment Methods for WooCommerce, the v2 port of the wordpress.org plugin of that name, built on the four framework packages (`tiparna/framework-{bootstrap,core,settings,woocommerce}`) from the plugin template. It ships its own copy of the framework, PHP-DI and their dependencies, prefixed under `Tiparna\LockedPaymentMethods\Scoped` by php-scoper through configs into `vendor-prefixed/` on every development install. Its architecture follows the framework's conventions 1–10 in [the framework's AGENTS.md](https://github.com/tiparna/framework/blob/trunk/AGENTS.md); this file covers what is particular to the plugin. `docs/ARCHITECTURE.md` describes the boot and the data, `tests/README.md` the suites, and the template's [recipes](https://github.com/tiparna/plugin-template/blob/trunk/docs/recipes.md) the common changes, under the template's `tiparna_tpl` prefix.

v1 sites upgrade in place: migration steps move v1's user grants and capabilities to the plugin's names and copy its settings, v1's helper API keeps answering to v1's names, and each v1 hook whose name changed still fires, deprecated. v1's premium build's strategies are part of the plugin, but what only that build stored or declared is not carried over.

## Layout

```
locked-payment-methods-for-woocommerce.php   the entry: the @api TIPARNA_LPMWC_FILE, the safeguards, then the build gate, whose notice shows where bootstrap load.php is missing, then load.php, the floor check, the autoloader and functions.php, then the boot on plugins_loaded 15, the order-tables declaration once FeaturesUtil exists and deactivation, as static closures
Safeguards.php               the lock and v1's list filter, as static closures, with the locked ids and the lock decision, which fires v1's two lock filters; the entry requires it before the floor check
functions.php                the @api tiparna_lpmwc_plugin(), then the includes/ loader; it hooks nothing
models/                      the @api global interfaces, loaded through Composer's classmap
├── Tiparna_LPMWC_Unlock_Strategy.php   a way of unlocking: an id, a label and unlocks()
└── Tiparna_LPMWC_Grant_Strategy.php    a strategy whose subjects hold grants: get_granted_ids(), grant() and revoke()
uninstall.php                the framework's uninstall engine over Plugin::FOOTPRINT, with Options::DELETE_DATA's consent
src/                         the plugin's classes, each named for its concept
├── Plugin.php               SLUG, PREFIX (tiparna_lpmwc), COMPONENTS, FOOTPRINT, the identity, the logger, the scheduler, the migration runner and the kernel
├── Options.php              the settings by the type each reads as, with their defaults in stored form, and the typed readers
├── Capabilities.php         the four capabilities, the roles CapabilityGrants gives them and v1's names for them
├── Migrations.php           get_steps() over the protected steps, append-only: v1's capabilities and settings, the defaults, then v1's user grants; and the option each of v1's settings lives in
├── Settings.php             the tiparna-locked-payment-methods section on WooCommerce's Advanced tab, its three groups of fields, and the plugin row's links
├── UnlockStrategies.php     the registered strategies and the one should_lock callback that asks them
├── Grants.php               the four grant storages, read and written in one place, and grants/updated after each change
├── UnlockStrategies/        one component per way of unlocking, each gated on its switch, registering itself and owning its screen
│   ├── UserRoleStrategy.php           every locked method for the full-access roles
│   ├── UserProfileStrategy.php        per-site user grants on the profile, the Users column and filter
│   ├── OrderStrategy.php              order grants in a box on the order screen, on either storage
│   ├── GroupsStrategy.php             group grants on Groups' own forms, gated on Groups too
│   ├── WooCommerceMembershipsStrategy.php  plan grants in a tab of the plan data, gated on Memberships too
│   ├── GrantChoices.php               the grants fields' choices
│   └── UnlockStrategySettings.php     the strategies' settings fields
└── EditScreen/
    ├── Hosts/MembershipPlanTab.php   an ObjectForm host for Memberships' plan data box
    └── Stores/GrantsStore.php        an ObjectForm store that saves a grants form's grants through Grants and any other field through the host's store
includes/                    more @api functions and constants, grouped by topic, loaded in name order, _-prefixed files skipped
├── payment-methods.php      tiparna_lpmwc_get_locked_payment_method_ids() and tiparna_lpmwc_is_payment_method_locked()
├── unlock-strategies.php    tiparna_lpmwc_register_unlock_strategy(), tiparna_lpmwc_get_unlock_strategy() and tiparna_lpmwc_get_unlock_strategies()
├── deprecated.php           the names v1 gave its functions and constants
└── metadata.php             the slug, name and version getters, the plugin's surface for a peer plugin
changelog/                   the pending entries changelog:write turns into CHANGELOG.md and readme.txt's changelog
```

## Commands

```sh
composer packages-install    # dependencies, then php-scoper into vendor-prefixed/
composer test:unit
composer test:integration    # starts .wp-env.tests.json, then runs test:integration:run
composer test:integration:multisite  # the same on .wp-env.multisite.json, for the multisite group the default run skips
composer test:integration:redis  # the same on .wp-env.redis.json, behind its persistent object cache; :sqlite likewise
composer test:unit:mutation  # changes the code step by step and reports what no Unit test notices, as tests/README.md describes; :integration likewise
composer quality-check       # manifest and changelog validation, PHPCS (both profiles), PHPStan (both profiles), Unit and Integration
composer changelog:add       # stages an entry in changelog/, which the release step in the monorepo's CONTRIBUTING.md writes
npm run setup                # both installs, then the development site
npm run lint                 # lint:scripts (ESLint) and lint:types (tsc) over tests/EndToEnd, and lint:styles, which finds no styles in the plugin
npm run test:e2e             # Playwright on .wp-env.tests.json, starting it if needed
npm run quality-check:all    # composer quality-check, then npm run lint and npm run test:e2e
```

The Integration scripts set `CI=1`, which keeps wp-env's progress spinner out of their output. Run wp-scripts only through the npm scripts or `node_modules/.bin/wp-scripts`: `npx wp-scripts` can install an unrelated package of that name.

## Environments

- `.wp-env.json`: development, as `local`, on port 8826, behind `npm run setup` and `wp-env:*`. The framework rethrows boot and migration failures there.
- `.wp-env.tests.json`: Integration and end to end, as `production`, on port 8827, behind `wp-env:tests:*`, `composer test:integration` and `npm run test:e2e`. The end-to-end suite deactivates and reactivates WooCommerce there.
- `.wp-env.multisite.json`: a network with WooCommerce and the plugin network-activated, as `production`, on port 8830, behind `wp-env:multisite:*` and `composer test:integration:multisite`, for the Integration suite's `multisite` group.
- `.wp-env.redis.json`: the tests site behind the Redis Object Cache plugin's drop-in, on a Redis server its `afterStart` script starts on port 8839, as `production`, on port 8837, behind `wp-env:redis:*` and `composer test:integration:redis`.
- `.wp-env.sqlite.json`: the tests site behind the SQLite Object Cache plugin's drop-in, as `production`, on port 8838, behind `wp-env:sqlite:*` and `composer test:integration:sqlite`.

Each runs the PHP its file's `phpVersion` names, with WooCommerce from `vendor/` and its order tables on, and every site but the network with Groups from `vendor/` too. The monorepo's shared environment runs the Integration suite beside Linked Orders and Internal Comments, without the `groups` and `multisite` groups, and its multisite environment runs the `multisite` group.

## Conventions

1. **Placement and surface.** The global namespace holds only the plugin's contract, each global `@api`, which `GlobalsTest` checks, and tested: the entry's `TIPARNA_LPMWC_FILE`, the functions and constants `functions.php` and `includes/` declare, among them v1's helper API and the accessor, whose composition root is internal, and the interfaces `Tiparna_LPMWC_Unlock_Strategy` and `Tiparna_LPMWC_Grant_Strategy` in `models/`. `functions.php` and `includes/` hold functions and constants only. The globals load before the boot, so they stay defined whether or not it succeeds, and until it has, the `src/` code an `@api` function calls reaches nothing the boot checks, such as WooCommerce, and does something neutral in its place: no strategy is registered, and the lock's functions read options through `Safeguards.php` and answer as the lock holds on any runtime. Integrators touch only those globals, the plugin's hooks and WordPress's and WooCommerce's APIs on the contract's literal names, never `src/` or `Safeguards.php`. A symbol enters without a named caller when its signature holds only scalars, WordPress and WooCommerce types and the plugin's models, and when it:

   - exposes a noun or verb the plugin's screens give an admin, a decision the plugin makes, an event when it changes its data, or the inverse of an operation it exposes;
   - guards what the literal's direct use would skip, such as a lock, a per-site key, a list's read-modify-write or paired keys;
   - runs the implementation the plugin's own code runs, an exception taking the owner's ruling.

   The surface keeps one model per noun, a new capability of a concept being a method on its model; puts an open set of interchangeable behaviors behind one `models/` interface with register, get-one and get-all functions, never a function per variant; gives a setting no reader, exposing the decision it feeds instead; fires an action for each change to the plugin's data; and admits nothing lock-bound or php-scoper-typed.

   Every other symbol is a member of a final class in `src/` named for its concept, `protected` wherever only its class uses it: the composition root, which holds the footprint, a component, `Options`, `Migrations` or another class that registers no hooks, such as `GrantChoices`. No namespace or folder is named "Internal". Container definitions are composition and stay in `Plugin::get_definitions()`; a component takes the plugin's identity, or a service such as `AdminNotices`, by constructor.
2. **Strategies.** Each way of unlocking implements `Tiparna_LPMWC_Unlock_Strategy` under an id of its own and answers its `unlocks()` for the user and the order its arguments name. The plugin's own are components in `src/UnlockStrategies/`, gated on their switch, and an integration on its plugin too, through a static `is_available()` that the settings read and that detects the plugin by what its main file declares as WordPress includes it, since WooCommerce Memberships defines its functions only after the boot. Each registers itself through `UnlockStrategies::register()` in `register_hooks()`, so a switched-off strategy never registers, and another plugin registers its own through `tiparna_lpmwc_register_unlock_strategy()` on `{root}/boot/succeeded`. `UnlockStrategies`, one ungated component, answers `locked_payment_methods_for_woocommerce/payment_method/should_lock` at priority 10 with `false` when a registered strategy unlocks the method, logging and passing over one that throws, and v1's per-strategy checks ask the registered strategy. A grants form offers the locked payment methods and the subject's other grants, through `GrantChoices::get_fields()`, since a `checkboxes` save keeps only the choices it offers. The profile, order and plan forms are the framework's `ObjectForm`s, storing through `GrantsStore`; the Groups field rides Groups' own forms, whose nonce and capability Groups checks before its save actions, checks the plugin's capability in each callback and saves through `Grants::update()`.
3. **Request context.** `is_admin()` is false on REST requests and true in admin-ajax ones, so an admin-only feature decides the request context in its callbacks, never in `should_load()`.
4. **Add-ons.** An add-on extends a base plugin only through the base plugin's contract. It reads a template-built base plugin's slug, name and version through that plugin's `{prefix}_get_plugin_*()` getters, asks its decision functions, such as this plugin's `tiparna_lpmwc_is_payment_method_locked()`, and otherwise reads its options through `get_option()` on their contract names. It calls the base plugin's functions no earlier than `plugins_loaded`, or than the hook a function's docblock names, since the add-on may load first, and behind `function_exists()`, since a base plugin below its floors or with a partial build may stay active without defining them, and registers its extensions on the base plugin's `{root}/boot/succeeded`, which fires only once that plugin has booted, adding that callback before `plugins_loaded` reaches priority 15, where the base plugin boots, such as from its main file.
5. **Request reads.** An integer or boolean is read as `filter_var( wp_unslash( $_POST['key'] ?? '' ), FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE ) ?? $default` (`FILTER_VALIDATE_BOOL` for a boolean, where an absent key reads false, as an unchecked checkbox posts nothing), and a string through an `is_string()` guard and the field's sanitizer; never `filter_input()`, the `default` filter option or a cast on request input.
6. **Options and data.** Each setting is one autoloaded option, listed in `Options::SETTINGS` under the type it reads as, with its default in stored form, which the seeding step stores after the copy of v1's settings, a release that adds settings seeds again, and its field takes from `Options::prepare_field()`. Outside the safeguards and the migration steps, settings are read only through `Options`' typed readers, and each subject's grants only through `Grants`, which holds their four storages and whose `update()`, the one writer, fires `grants/updated` after each change. `Migrations::V1_SETTINGS` maps v1's group and field ids to the options, for the copy of v1's settings, v1's functions in `includes/deprecated.php` and v1's filter on fields, which `Settings` fires; v1's filter on values is in `Safeguards`, which reads the locked ids through it before the plugin boots. A setting v1 did not have never appears there. Option, transient and meta keys live under `tiparna_lpmwc_`, or `_tiparna_lpmwc_` for hidden meta, while v1's settings rows stay until uninstall; a user's grants are a user option under the site's table prefix, read from that key alone. The footprint covers those prefixes and every name v1's free build stored, and leaves out the names the framework stores and schedules under, which it adds itself. The plugin's settings fire no settings hooks of their own, since WordPress's own option filters reach every read; v1's value filters fire where v1 read through them.
7. **Order storage.** Order code goes through WC CRUD and WooCommerce's screen ids, never the posts table, and every Integration row whose outcome the order storage can change runs on all four storages through `OrderStorageTrait`.
8. **v1 hooks.** A v1 hook the plugin still fires keeps its v1 literal, fired through `apply_filters_deprecated()` or `do_action_deprecated()` with `'2.0.0'` and its replacement, before the v2 name, except v1's locked-list filter, which fires after it, at checkout only; a filter on the locked list only adds ids.
9. **Safeguards.** They live in `Safeguards.php`, a final class whose `register()` hooks each safeguard as a static closure, which no code can remove by name, so a safeguard relaxes only through its own filter, through the protected `is_relaxed()` (the template's recipes); only what other classes read, the locked ids, the lock decision and v1's setting filter, is public. The entry requires the class by path before the build check, so it parses on PHP 7.4 and calls only what its hook hands it, WordPress APIs present at the oldest WordPress the bootstrap package runs on and WooCommerce APIs present since 3.6, guarding anything newer with `function_exists()` or `method_exists()`. A safeguard that calls WooCommerce is hooked from one closure that `register()` runs on `woocommerce_loaded`, or at once where that has fired already, as on the request that activates the plugin. `phpstan.safeguards.neon` reads the class and the entry, with WooCommerce's stubs loaded, and checks the WordPress floor; review checks the WooCommerce floor, which no tool reads.
10. **Migrations.** The steps are append-only: a step converges from any partial state, verifies its writes and throws when one fails, apart from the seeding step, whose defaults every reader falls back to. A step names each stored name it touches, such as an option, user option or meta key, and each default as a literal and reads stored rows directly, never through `Options`, a reader or a constant another class declares, so a later rename leaves what it does as it shipped; only the seeding step reads `Options::get_defaults()`, and the capability step `Capabilities::V1_NAMES`, which no release changes.

## Contract

The plugin's contract is the elements tagged `@api`, the hooks it fires and the names it stores, checks or documents: its option, order and plan meta, user-option and capability names, the built-in unlock strategies' ids, the error codes `Tiparna_LPMWC_Grant_Strategy`'s methods return, and the `TIPARNA_LPMWC_DEBUG` constant a site defines. Each stored or checked name is written whole on the `src/` class that owns it, a setting's option in `Options::SETTINGS` and any other name as a constant, never as a global constant or an enum, and its literal is the contract. Breaking the contract ships as the next major. Every other function, constant and class, `src/` included, is internal and changes in any release. A release that renames, moves or removes a public method registered on a hook, or changes that hook or its priority, says so in its changelog, since a site may have unhooked it.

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
- A hook the plugin fires is named `locked_payment_methods_for_woocommerce/area/name`, its root the slug with underscores for its dashes, as the framework roots its own, with `/` between levels and `_` between words, and its last level says what kind of hook it is: a past participle for an event, `before_` or `after_` for a position, an imperative for a scheduled hook, a predicate (`is_`, `has_`, `can_`, `should_`) for a boolean filter (`locked_payment_methods_for_woocommerce/payment_method/should_lock`), and the noun of the value for any other filter, plural for a list (`locked_payment_methods_for_woocommerce/payment_method/locked_ids`).
- An element v1 had keeps v1's `@since`, and its `@version` names the release that last changed it.
- Inline comments state a non-obvious why in one capitalized sentence, and every file describes the present, never the change; a `phpcs:ignore` names its sniff and gives a reason.
- `src/` is one concept folder, so a class goes in the first place that fits: a concrete member of a framework kind that the framework keeps in a plural folder takes the framework's path (`EditScreen/Hosts/`, `EditScreen/Stores/`); a feature the plugin turns on as a whole gets a singular folder holding its gate, the gate's children and its fields class; a member of a set the plugin grows by a class per case, such as a batched migration step, an unlock strategy per rule or an integration per companion plugin, goes in the set's plural folder from its first member, beside the class that lists the members (`Migrations/`, beside `Migrations.php`); and anything else, the template's anatomy and every plugin-wide component, sits at the root. Folder names are PascalCase nouns, never a bare verb, so a folder says what it holds.
- Markdown keeps one line per paragraph, sentence-case headings and an impersonal, present-tense voice.
- Commit subjects are capitalized imperatives of 72 characters or fewer, with no `type(scope):` prefix and no trailing period. The body says what was wrong and why before what changed, and an agent-assisted commit ends with `Assisted-by: <agent>:<model-id>`, never `Co-Authored-By`.

## Limitations

- Integration and end to end share the tests site, so a row that changes shared data in a separate process restores it there, or flushes the parent's object cache in `#[AfterClass]`, and an end-to-end spec sets its own preconditions, since either suite may run first.
- The Memberships rows run against a double of its loader, its one function and its three hooks, since Memberships is a paid plugin absent from WP Packages.
- The lock binds whatever asks WooCommerce which payment methods are available. Two kinds of PayPal button create and pay an order without asking, so they take a locked payment method for as long as they are switched on: those of WooCommerce's own PayPal Standard, which a store connected to PayPal through Jetpack shows on product, cart and checkout pages, and the mini-cart button of WooCommerce PayPal Payments while its Pay Now is on.
- WooCommerce Subscriptions stores the payment method a customer changes a subscription to without checking it against the available ones, so a locked one can end up there. It also copies an order's meta to the subscription and to its renewals, so an order's grants can reach every renewal.
- Two writes to one subject's grants at the same moment can lose one, since each rewrites the whole list.
- The `multisite` group seeds no v1 user grants, so their copy into every site's list is exercised only on a single site.
