# Quote Requests for WooCommerce

A WooCommerce extension for quotes that staff prepare or customers request, and that turn into orders once accepted.

A quote is an order of a type of its own, with statuses of its own, so it has an order's items, addresses, notes and totals, stays out of WooCommerce's orders, reports and webhooks, and works whether WooCommerce stores orders in its order tables or as posts.

Staff write a quote from nothing or for an order's customer, from a button in the order, choose until when it is valid and under which conditions, and send it by setting its status to "Waiting on customer". With [Linked Orders for WooCommerce](https://wordpress.org/plugins/linked-orders-for-woocommerce/) active, two settings let quotes have child quotes and make a quote created from an order its child.

## Requirements

The entry file's headers state the floors: `Requires PHP`, `Requires at least` for WordPress, and `Requires Plugins` with `WC requires at least` for WooCommerce. WordPress shows its own notice below the PHP or WordPress floor or without WooCommerce, and the plugin shows its own below WooCommerce's version floor; either way, none of the plugin's features load.

## Installation

Install the plugin from the WordPress plugin directory under Plugins → Add New Plugin, where its later releases arrive too, then open the Quotes tab under WooCommerce → Settings, which the plugin's Settings link on the Plugins screen opens too. Each release also attaches `quote-requests-for-woocommerce.zip` to the repository's GitHub release.

## Extending

Other plugins integrate through the plugin's functions, its `Tiparna_QRWC_Quote` model, its hooks and WordPress's and WooCommerce's APIs on the names below, never through its classes in `src/`. They call its functions no earlier than `plugins_loaded`, and behind `function_exists()`, since the plugin may load later or stay active below its floors without defining them, and register their extensions on `quote_requests_for_woocommerce/boot/succeeded`, hooked before `plugins_loaded` reaches priority 15, where the plugin boots.

- `tiparna_qrwc_get_quote()` returns a quote by its id, its post or its order object as a `Tiparna_QRWC_Quote`, and null for anything else and until the plugin has booted. The model is a `WC_Order`, so WooCommerce's functions take it. `wc_get_orders()` finds quotes by the type `tiparna_shop_quote` and either the status `all` or statuses with their `wc-` prefix, such as `wc-quote-waiting`, since it looks for WooCommerce's own statuses by default.
- The statuses are `quote-request`, `quote-waiting`, `quote-accepted`, `quote-rejected`, `quote-expired` and `quote-cancelled`, and the `quote_requests_for_woocommerce/quote/statuses` filter renames them and adds others. Once a quote has one, it can be accepted, until its end date, be rejected or expire only while it waits on the customer, and an accepted one keeps its status. `can_change_status_to()` answers for one quote, the `quote_requests_for_woocommerce/quote/can_change_status` filter changes its answer, but a new quote can always be a request, and `update_status()` returns false where the quote refuses. An accepted quote names its order in the `_accepted_order_id` meta, which is stored first.
- `quote_requests_for_woocommerce/quote/status_changed` fires with the quote, its status and the one before once a change is stored, whichever screen, job or plugin made it, with an empty text for the one before where the quote is new or had none of a quote's statuses. It does not fire when a quote goes to the trash or comes back.
- `tiparna_qrwc_create_quote()` creates a quote in any status but accepted, by default a new request in the shop's currency, and `tiparna_qrwc_create_quote_from_order()` one for an order's customer, without the order's items. Both return the new quote, or a `WP_Error` where none could be created. The `quote_requests_for_woocommerce/quote_from_order/creation_args` filter changes what the quote takes from the order, and `quote_requests_for_woocommerce/quote_from_order/created` fires with both once the quote is stored.
- The button in an order's editor submits `tiparna_qrwc_create_quote` as WooCommerce's `wc_order_action`, so WooCommerce saves the order before the plugin creates the quote.
- `get_date()` returns when a quote was accepted, rejected or cancelled, when it expired or when it ends, and `has_ended()` whether its end date has passed, whatever its status. `set_date_expiring()` sets the end date, or with null that the quote never ends; a quote with neither takes the end date the shop's settings give once it goes to the customer. `get_conditions()` and `set_conditions()` read and write its conditions as plain text.
- `tiparna_qrwc_get_plugin_slug()`, `tiparna_qrwc_get_plugin_name()` and `tiparna_qrwc_get_plugin_version()` read the plugin's header.
- Every hook is named `quote_requests_for_woocommerce/area/name`. `quote_requests_for_woocommerce/boot/succeeded`, `quote_requests_for_woocommerce/boot/blocked` and `quote_requests_for_woocommerce/boot/failed` fire once the plugin's boot has an outcome.
- The settings are the options `tiparna_qrwc_validity_days`, `tiparna_qrwc_linked_orders_link_quotes`, `tiparna_qrwc_linked_orders_quotes_as_children` and `tiparna_qrwc_delete_data`, which `get_option()` reads, a checkbox as `yes` or `no`.
- Uninstalling deletes the plugin's settings where the option `tiparna_qrwc_delete_data` is `yes`, and keeps the quotes. Where `wp-config.php` defines `TIPARNA_QRWC_REMOVE_ALL_DATA` as `true`, it deletes the settings and the quotes, and leaves the orders made from them.

## Development

Development needs PHP and Composer at the `Requires PHP` floor or later, Node.js and npm at `package.json`'s `engines`, and Docker for `@wordpress/env`.

Install the dependencies, prefix the framework into `vendor-prefixed/`, build the style and start the development site on <http://localhost:8840>:

```sh
npm run setup
```

wp-env publishes the development site on every network interface, with fixed development credentials, so other devices on the local network can reach it.

Rebuild the style on every change:

```sh
npm run start
```

Run the manifest and changelog checks, PHPCS, PHPStan, and the Unit and Integration suites, starting the tests site on <http://localhost:8841> as needed:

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

Lint the style and the tests' scripts and types:

```sh
npm run lint
```

`docs/ARCHITECTURE.md` describes how the plugin loads, boots and stores its data, `tests/README.md` describes the test suites, and `AGENTS.md` holds the conventions for people and agents working on the code. The plugin template's [recipes](https://github.com/tiparna/plugin-template/blob/trunk/docs/recipes.md) hold the step-by-step changes a plugin built from it makes, under the template's `tiparna_tpl` prefix.

The plugin is developed in the [plugins](https://github.com/tiparna/plugins) monorepo under `plugins/quote-requests-for-woocommerce/`, and its mirror is read-only, so issues and pull requests go to the monorepo, and vulnerability reports follow `SECURITY.md`.
