# Architecture

This document describes how the plugin loads, boots, stores its data and leaves a site, and where each kind of code lives.

## Loading

`quote-requests-for-woocommerce.php` is the only file WordPress includes to load the plugin, and it parses on PHP 7.4 so that a site below the floors gets a notice instead of a fatal error; `phpstan.safeguards.neon` analyzes it at PHP 7.4 and the oldest WordPress the bootstrap package runs on:

1. It defines `TIPARNA_QRWC_FILE`.
2. It checks that `vendor-prefixed/tiparna/framework-bootstrap/load.php` and the built blocks and assets are present; where one is missing, it shows users who can activate plugins a notice that the plugin is missing files and loads nothing more.
3. It requires `load.php`, registers the GitHub updater, then checks the `Requires PHP` and `Requires at least` headers. The updater comes first, so a release that lowers the floors still reaches a site below them. On a site below a floor, WordPress's own notice shows and nothing more loads.
4. It requires the autoloader and `functions.php`. A torn `vendor/` or an include that throws reaches WordPress's own fatal-error handler.
5. From static closures, it boots the plugin on `plugins_loaded` at priority 15, after WooCommerce and Action Scheduler have loaded, declares the plugin's WooCommerce feature compatibility and registers the deactivation callback.

`functions.php` defines the `tiparna_qrwc_plugin()` accessor and requires every `includes/*.php` in name order except those whose names start with `_`. It hooks nothing.

## Booting

`src/Plugin.php` is the composition root. Its constructor builds the plugin's identity from its entry file, slug and prefix, then the logger, the scheduler and the framework's `PluginBoot`, which each take the identity, and `PluginBoot` runs the composition and reports its outcome:

- The scheduler registers its hooks first, so the plugin's recurring jobs keep their schedules while the plugin is blocked.
- `WooCommerceRequirement` checks WooCommerce against the `WC requires at least` header; without it, the boot is `blocked`, `quote_requests_for_woocommerce/boot/blocked` fires, and users who can activate plugins see why the plugin stays off.
- The migration runner registers, and runs pending steps on `wp_loaded`.
- The kernel builds each class in `Plugin::COMPONENTS` through a PHP-DI container and calls its `register_hooks()`; a composite adds its children, and a conditional component loads only when its static `should_load()` returns true.
- Once every component has registered, the boot is `succeeded` and `quote_requests_for_woocommerce/boot/succeeded` fires. A throw anywhere in the composition makes it `failed`: `quote_requests_for_woocommerce/boot/failed` fires, the failure is logged, and administrators see a notice, while local and development environments rethrow it.

The request that activates the plugin does not boot it, because WordPress includes the plugin's file after `plugins_loaded`; its components and migrations first run on the next request.

## Where code lives

- `src/` holds the plugin's classes, each final and named for its concept: the composition root; the components, which implement the framework's `ComponentInterface` and add their hooks in `register_hooks()`; and classes that register no hooks, `Options`, `Migrations` and each feature's settings fields, such as `Greeting\GreetingSettings`, which `Settings` spreads into its tab. A component takes the plugin's identity and ungated services in its constructor, such as the logger, the scheduler, `AdminNotices` or `Assets`; the container hands out the objects `Plugin::get_definitions()` lists and builds the rest from their constructors. A component that builds a settings page, product data tab or form passes the identity to it.
- `includes/` extends `functions.php` with more of the plugin's `@api` functions and constants, grouped by topic: the slug, name and version getters a peer plugin reads (`metadata.php`), and whether a customer sees the greeting (`greeting.php`).
- `blocks/src/` and `assets/src/` hold the TypeScript and SCSS sources, which `npm run build` compiles into `blocks/build/` and `assets/build/`, and each block's `render.php`, which it copies beside the block's build and WordPress runs on each request, so the block's text follows the visitor's language; the framework's `Assets` reads the `*.asset.php` file wp-scripts writes beside each build, and `src/Blocks.php` registers the blocks from `blocks/build/blocks-manifest.php`.
- `models/` and `templates/` are empty extension points, for the plugin's `@api` model classes and interfaces on Composer's classmap and for template partials.

## Data

- **Options** are the settings `Options::SETTINGS` lists by the type each reads as, one autoloaded option each, with its default in the form the option stores and a number's limits. The components read them through `Options`' typed readers, which guard each stored value, fall back to the setting's default and translate nothing, and the settings tab takes the defaults and limits of its fields from the same list. A translated default belongs to the component that shows it, after `init`.
- **Migrations** are the append-only steps `Migrations::get_steps()` returns, each a protected static of the class. The framework's runner runs each pending step once per site on `wp_loaded`, behind a lock, and records the revision reached in `tiparna_qrwc_revision`. A step converges from any partial state and throws when a write fails, so a failed step runs again on a later request.
- **The footprint**, `Plugin::FOOTPRINT`, names every kind of data the plugin stores, here its option and user meta prefixes. The framework adds the names it stores and schedules under itself. AGENTS.md's convention 6 says what its prefixes already cover.
- **Deactivation** unschedules every hook in the footprint's `scheduled_hooks` and every action in its `as_groups` on the current site, with the framework's own, through `Scheduler::unschedule_footprint()`, which logs each one it cannot unschedule.
- **Uninstall** runs `uninstall.php`, which calls the framework's uninstall engine over the footprint, with WooCommerce's order meta types. The engine unschedules the plugin's jobs on every site, those in Action Scheduler only while an active plugin bundles it, and deletes the footprint on each whose `tiparna_qrwc_delete_data` setting consents; a site that never consented keeps its data. On a network, network options and network-wide user meta stay, because the engine deletes them only on a consent constant, and `uninstall.php` names none. Below the floors or without a file that the uninstall loads, a web request deletes the files, keeps the data and logs why, while WP-CLI fails and keeps both for a rerun. When the engine cannot delete all of that data, a web request ends with its reason before WordPress deletes the files, and the consent stays for the next uninstall.

## Prefixing and distribution

Every development install runs php-scoper through configs, which copies the framework, PHP-DI and their dependencies into `vendor-prefixed/` under `Tiparna\QuoteRequests\Scoped\`, so each plugin carries its own copy and never meets another plugin's. The release workflow builds `quote-requests-for-woocommerce.zip` from a production install, checks it with Plugin Check, the archive and header checks, activates it on a site and runs the end-to-end suite against it. A pull request rehearses the same build without publishing. A tag publishes a GitHub release, which the bundled updater offers through WordPress's own update check.
