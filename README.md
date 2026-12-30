# Tiparna WordPress plugins

Plugins built on the framework packages are developed side by side here, so a change that crosses plugins lands and is tested in one place, while each plugin still ships from a mirror of its own.

| Plugin | Mirror | Distribution |
| --- | --- | --- |
| [Linked Orders for WooCommerce](./plugins/linked-orders-for-woocommerce) | [`linked-orders-for-woocommerce`](https://github.com/tiparna/linked-orders-for-woocommerce) | wordpress.org |
| [Internal Comments](./plugins/internal-comments) | [`internal-comments`](https://github.com/tiparna/internal-comments) | wordpress.org |
| [Locked Payment Methods for WooCommerce](./plugins/locked-payment-methods-for-woocommerce) | [`locked-payment-methods-for-woocommerce`](https://github.com/tiparna/locked-payment-methods-for-woocommerce) | wordpress.org |
| [Quote Requests for WooCommerce](./plugins/quote-requests-for-woocommerce) | [`quote-requests-for-woocommerce`](https://github.com/tiparna/quote-requests-for-woocommerce) | wordpress.org |

Each plugin under `plugins/<slug>/` is a complete plugin repository, started from [plugin-template](https://github.com/tiparna/plugin-template): its own Composer and npm manifests, prefixed framework, test environments, CI and release workflows. A change that reaches `trunk` is split to its mirror, which runs the plugin's own CI and releases it.

## Working on one plugin

Work from the plugin's directory, such as `plugins/linked-orders-for-woocommerce`, as its `README.md` describes.

## Working across the plugins

Install and build every plugin from the root:

```sh
npm run setup
```

Run each plugin's own checks:

```sh
composer plugins:quality-check
```

Run each plugin's Integration suite in a shared WordPress on <http://localhost:8820>, in which every plugin is active beside the others:

```sh
composer test:integration
```

Run each plugin's `multisite` group on a network on <http://localhost:8821>:

```sh
composer test:integration:multisite
```

Install the browser the end-to-end suite runs in, initially and after a Playwright update that needs a new browser revision:

```sh
npx playwright install chromium
```

Run the shared environment's checks of the plugins side by side:

```sh
npm run test:e2e
```

## Releases

A plugin releases from its mirror: the tag `<slug>/v<version>` on its release commit here reaches the mirror as `v<version>`, where the plugin's own release workflow publishes it. `CONTRIBUTING.md` holds the release step.

`AGENTS.md` holds the monorepo's conventions, and `CONTRIBUTING.md` how changes land.
