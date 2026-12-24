# Tiparna WordPress plugins

Plugins built on the framework packages are developed side by side here, so a change that crosses plugins lands and is tested in one place, while each plugin still ships from a mirror of its own.

| Plugin | Mirror | Distribution |
| --- | --- | --- |
| [Linked Orders for WooCommerce](./plugins/linked-orders-for-woocommerce) | [`linked-orders-for-woocommerce`](https://github.com/tiparna/linked-orders-for-woocommerce) | wordpress.org |
| [Internal Comments](./plugins/internal-comments) | [`internal-comments`](https://github.com/tiparna/internal-comments) | wordpress.org |
| [Locked Payment Methods for WooCommerce](./plugins/locked-payment-methods-for-woocommerce) | [`locked-payment-methods-for-woocommerce`](https://github.com/tiparna/locked-payment-methods-for-woocommerce) | wordpress.org |

Each plugin under `plugins/<slug>/` is a complete plugin repository, started from [plugin-template](https://github.com/tiparna/plugin-template): its own Composer and npm manifests, prefixed framework, test environments, CI and release workflows. A change that reaches `trunk` is split to its mirror, which runs the plugin's own CI and releases it.

## Working on one plugin

Work from the plugin's directory, as its `README.md` describes:

```sh
cd plugins/linked-orders-for-woocommerce
npm run setup
composer quality-check
```

## Working across the plugins

The root installs and builds every plugin, runs each one's checks, and starts a shared WordPress on <http://localhost:8820> in which every plugin is active beside the others:

```sh
npm run setup
composer plugins:quality-check
composer test:integration
npm run test:e2e
```

`composer test:integration` runs each plugin's Integration suite in the shared environment, `composer test:integration:multisite` each plugin's `multisite` group on a network on <http://localhost:8821>, and `npm run test:e2e` the shared environment's checks of the plugins side by side.

## Releases

A plugin releases from its mirror: the tag `<slug>/v<version>` on its release commit here reaches the mirror as `v<version>`, where the plugin's own release workflow publishes it. `CONTRIBUTING.md` holds the release step.

`AGENTS.md` holds the monorepo's conventions, and `CONTRIBUTING.md` how changes land.
