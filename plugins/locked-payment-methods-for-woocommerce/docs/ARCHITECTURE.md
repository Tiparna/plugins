# Architecture

This document describes how the plugin loads, boots, stores its data and leaves a site, and where each kind of code lives.

## Loading

`locked-payment-methods-for-woocommerce.php` is the only file WordPress includes to load the plugin, and it parses on PHP 7.4 so that a site below the floors gets a notice instead of a fatal error; `phpstan.safeguards.neon` analyzes it and `Safeguards.php` at PHP 7.4 and the oldest WordPress the bootstrap package runs on:

1. It defines `TIPARNA_LPMWC_FILE`; translations come from wordpress.org's language packs, which WordPress loads just in time.
2. It requires `Safeguards.php` and registers its safeguards, whose lock holds on any runtime that parses the plugin: below the floors, on a partial deploy and when the boot fails.
3. It checks that `vendor-prefixed/tiparna/framework-bootstrap/load.php` is present; where it is missing, it shows users who can activate plugins a notice that the plugin is missing files and loads nothing more.
4. It requires `load.php`, registers the GitHub updater, which stays inert because the entry file has no `Update URI` header, then checks the `Requires PHP` and `Requires at least` headers. On a site below a floor, WordPress's own notice shows and nothing past the safeguards loads.
5. It requires the autoloader and `functions.php`. A torn `vendor/` or an include that throws reaches WordPress's own fatal-error handler.

`functions.php` defines the `@api` `tiparna_lpmwc_plugin()` accessor, requires every `includes/*.php` in name order except those whose names start with `_`, then, from static closures, boots the plugin on `plugins_loaded` at priority 15, after WooCommerce and Action Scheduler have loaded, declares the plugin compatible with WooCommerce's order tables once WooCommerce has `FeaturesUtil`, relays the framework's boot hooks to v1's `dws_lpmwc_initialized` and `dws_lpmwc_initialization_failure`, adds below a blocked or failed boot's notice that every locked payment method stays hidden from every customer, and registers the deactivation callback.

## Booting

`src/Plugin.php` is the composition root. Its constructor builds the plugin's identity from its entry file, slug and prefix, then the logger, the scheduler and the framework's `PluginBoot`, which each take the identity, and `PluginBoot` runs the composition and reports its outcome:

- The scheduler registers its hooks first, so the plugin's recurring jobs keep their schedules while the plugin is blocked.
- `WooCommerceRequirement` checks WooCommerce against the `WC requires at least` header; without it, the boot is `blocked`, `locked_payment_methods_for_woocommerce/boot/blocked` fires, and users who can activate plugins see why the plugin stays off.
- The migration runner registers, and runs pending steps on `wp_loaded`.
- The kernel builds each class in `Plugin::COMPONENTS` through a PHP-DI container and calls its `register_hooks()`; a conditional component, such as each unlock strategy, loads only when its static `should_load()` returns true, and each strategy that loads registers itself with `UnlockStrategies`.
- `CapabilityGrants` gives administrators v1's four capabilities, and shop managers the user-profile and order ones, on `wp_loaded`, once per change of the declaration or the roles. Where v1 ran, it registers only once the first two migration steps have renamed v1's capabilities, recorded the grants v1 made and copied v1's settings, so a role that was denied one, or has lost one since, is not given it. The role and user-profile strategies, which are on by default, wait with it, so neither unlocks a payment method where v1 had it off or listed other roles.
- Once every component has registered, the boot is `succeeded` and `locked_payment_methods_for_woocommerce/boot/succeeded` fires. A throw anywhere in the composition makes it `failed`: `locked_payment_methods_for_woocommerce/boot/failed` fires, the failure is logged, and administrators see a notice, while local and development environments rethrow it.

The request that activates the plugin does not boot it, because WordPress includes the plugin's file after `plugins_loaded`; its strategies and migrations first run on the next request, and where v1 ran, its strategies on the one after the migration has copied v1's settings.

## The lock

`Safeguards.php` filters `woocommerce_available_payment_gateways` at 999, from a static closure, which WooCommerce applies on the classic checkout, the order payment page and the Store API's checkout:

1. It reads `tiparna_lpmwc_locked_payment_methods`, or v1's `dws-wc-lpm_general_locked-payment-methods` while the plugin has stored none, since the migration that copies v1's list runs only once the plugin boots. v1's value filter and `locked_payment_methods_for_woocommerce/payment_method/locked_ids` then add ids, as on every read of the list, and v1's list filter adds more, at checkout alone.
2. For each offered payment method on the list, `Safeguards::should_lock()` fires v1's two lock filters, then `locked_payment_methods_for_woocommerce/payment_method/should_lock` with the current user and, on an order's own payment page with that order's key, the order.
3. It removes the payment method unless `should_lock` returns an explicit `false` after `locked_payment_methods_for_woocommerce/boot/succeeded`, so the lock binds everyone while the plugin cannot boot.

No order is passed at the classic checkout, which pays a new order from the cart, nor on the Store API's route that pays for an existing order, which WooCommerce's own screens do not use, so an order's grants unlock nothing there, as in v1.

`UnlockStrategies` answers `should_lock` with `false` when one of the registered strategies unlocks the payment method. Each strategy in `src/UnlockStrategies/` registers while its switch is on and, for the two integrations, a supported version of their plugin is active, judging the user's roles, the user's grants on the site, the order's grants, the user's Groups groups or the plans the user is an active member of, and another plugin registers its own on `locked_payment_methods_for_woocommerce/boot/succeeded`. `tiparna_lpmwc_is_payment_method_locked()` runs the same decision for a user and an order outside checkout, v1's lock filters included, over the same list without v1's list filter, which v1 fired only at checkout; the grants forms offer that list, and the Users screen names the strategy that unlocks each method.

## Where code lives

- `src/` holds the plugin's classes, each final and named for its concept: the composition root; the components, which implement the framework's `ComponentInterface` and add their hooks in `register_hooks()`; and classes that register no hooks, such as `Options`, `Capabilities`, `Migrations`, `Grants` and `GrantChoices`. A component takes the plugin's identity and ungated services in its constructor, such as the logger, the scheduler or `AdminNotices`; the container hands out the objects `Plugin::get_definitions()` lists and builds the rest from their constructors. A component that builds a form passes the identity to it.
- `includes/` extends `functions.php` with the `@api` functions and constants, grouped by topic: which payment methods are locked, and whether one is locked for a user and an order (`payment-methods.php`), the registry of unlock strategies (`unlock-strategies.php`), the names v1 gave its functions and constants (`deprecated.php`) and the slug, name and version getters a peer plugin reads (`metadata.php`). `models/` holds the interfaces `Tiparna_LPMWC_Unlock_Strategy` and `Tiparna_LPMWC_Grant_Strategy`, loaded through Composer's classmap.

## Data

- **Options** are flat options under `tiparna_lpmwc_`, as `Options`' constants, whose defaults `DEFAULTS` holds in the form each option stores. The second migration step copies each of v1's settings from its `dws-wc-lpm_{group}_{field}` row, named as a literal, where the site stores none of its own and v1's row holds a value of the setting's kind, and leaves v1's rows until uninstall; the third stores the default of each setting still absent.
- **Grants** are one list of payment method ids per subject: the user option `tiparna_lpmwc_unlocked_payment_methods` under each site's table prefix, the order meta and the Memberships plan meta `_tiparna_lpmwc_unlocked_payment_methods`, and the Groups group's option `tiparna_lpmwc_group_{id}_unlocked_payment_methods`, which deleting the group deletes while the Groups checkbox is on. `Grants::update()` writes them all, behind the forms and `grant()` and `revoke()` alike, and fires `locked_payment_methods_for_woocommerce/grants/updated` after each change. The fourth to seventh migration steps move v1's grants into these shapes and delete v1's rows: user meta into every site's list, so v1's grants keep their network reach, order meta through WC CRUD on either storage, the per-group options and the plan meta.
- **Migrations** are the append-only steps `Migrations::get_steps()` returns, each a protected static of the class that names the rows it touches as literals. The framework's runner runs each pending step once per site on `wp_loaded`, behind a lock, and records the revision reached in `tiparna_lpmwc_revision`. The first gives every role v1's capabilities under the plugin's names, a role's denial included. A step converges from any partial state and throws when a write fails, so a failed step runs again on a later request.
- **The footprint**, `Plugin::FOOTPRINT`, names every kind of data the plugin stores, v1's included. Freemius's `fs_` rows from v1 stay, since they belong to Freemius.
- **Deactivation** unschedules every hook in the footprint's `cron_hooks` on the current site, through `Scheduler::unschedule_footprint()`, which logs each one it cannot unschedule.
- **Uninstall** runs `uninstall.php`, which calls the framework's uninstall engine over the footprint, with WooCommerce's order meta types. The engine unschedules the plugin's jobs on every site, those in Action Scheduler only while an active plugin bundles it, and deletes the footprint on each whose `tiparna_lpmwc_delete_data` setting consents, which a migration step copies from v1's; a site that never consented, or never ran the update while the plugin was active, keeps its data. On a network, network options and network-wide user meta stay, because the engine deletes them only on a consent constant, and `uninstall.php` names none. Below the floors or without a file that the uninstall loads, a web request deletes the files, keeps the data and logs why, while WP-CLI fails and keeps both for a rerun. When the engine cannot delete all of that data, a web request ends with its reason before WordPress deletes the files, and the consent stays for the next uninstall.

## Prefixing and distribution

Every development install runs php-scoper through configs, which copies the framework, PHP-DI and their dependencies into `vendor-prefixed/` under `Tiparna\LockedPaymentMethods\Scoped\`, so each plugin carries its own copy and never meets another plugin's. The release workflow builds `locked-payment-methods-for-woocommerce.zip` from a production install, checks it with Plugin Check, the archive and header checks, activates it on a site and runs the end-to-end suite against it. A tag publishes a GitHub release and, unless it names a prerelease, deploys the zip to the wordpress.org directory, which offers it to sites. The listing's banners, icons and screenshots stay in the directory's SVN, since the plugin ships no `.wordpress-org/`.
