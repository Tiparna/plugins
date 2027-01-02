# Quote Requests for WooCommerce

A WooCommerce extension for quotes that staff prepare or customers request, and that turn into orders once accepted.

A quote is an order of a type of its own, with statuses of its own, so it has an order's items, addresses, notes and totals, stays out of WooCommerce's orders, reports and webhooks, and works whether WooCommerce stores orders in its order tables or as posts.

Staff write a quote from nothing or for an order's customer, from a button in the order, choose until when it is valid and under which conditions, and send it by setting its status to "Waiting on customer". The customer sees it in their account, or without one on the shop's page for quotes through the quote's link, and accepts or declines it there; staff can accept it for them. Emails tell the customer and the shop of each step, the one with the quote carries it as a PDF, and a reminder goes out before the end date. An accepted quote becomes one order with the quote's amounts, which the customer pays like any other. With [Linked Orders for WooCommerce](https://wordpress.org/plugins/linked-orders-for-woocommerce/) active, two settings let quotes have child quotes and make a quote created from an order its child, beside which its own order is linked once it is accepted.

## Requirements

The entry file's headers state the floors: `Requires PHP`, `Requires at least` for WordPress, and `Requires Plugins` with `WC requires at least` for WooCommerce. WordPress shows its own notice below the PHP or WordPress floor or without WooCommerce, and the plugin shows its own below WooCommerce's version floor; either way, none of the plugin's features load, but what the shop sells only by quote still cannot be bought and its hidden prices stay hidden.

## Installation

Install the plugin from the WordPress plugin directory under Plugins → Add New Plugin, where its later releases arrive too, then open the Quotes tab under WooCommerce → Settings, which the plugin's Settings link on the Plugins screen opens too. Each release also attaches `quote-requests-for-woocommerce.zip` to the repository's GitHub release.

## Extending

Other plugins integrate through the plugin's functions, its `Tiparna_QRWC_Quote` model, its hooks and WordPress's and WooCommerce's APIs on the names below, never through its classes in `src/`. They call its functions no earlier than `plugins_loaded`, and behind `function_exists()`, since the plugin may load later or stay active below its floors without defining them, and register their extensions on `quote_requests_for_woocommerce/boot/succeeded`, hooked before `plugins_loaded` reaches priority 15, where the plugin boots.

- `tiparna_qrwc_get_quote()` returns a quote by its id, its post or its order object as a `Tiparna_QRWC_Quote`, and null for anything else and until the plugin has booted. The model is a `WC_Order`, so WooCommerce's functions take it. `wc_get_orders()` finds quotes by the type `tiparna_shop_quote` and either the status `all` or statuses with their `wc-` prefix, such as `wc-quote-waiting`, since it looks for WooCommerce's own statuses by default.
- The statuses are `quote-request`, `quote-waiting`, `quote-accepted`, `quote-rejected`, `quote-expired` and `quote-cancelled`, and the `quote_requests_for_woocommerce/quote/statuses` filter renames them and adds others. Once a quote has one, it can be accepted, until its end date, be rejected or expire only while it waits on the customer, and an accepted one keeps its status. `can_change_status_to()` answers for one quote, the `quote_requests_for_woocommerce/quote/can_change_status` filter changes its answer, but a new quote can always be a request, and `update_status()` returns false where the quote refuses. An accepted quote names its order in the `_accepted_order_id` meta, which is stored first.
- `quote_requests_for_woocommerce/quote/status_changed` fires with the quote, its status and the one before once a change is stored, whichever screen, job or plugin made it, with an empty text for the one before where the quote is new or had none of a quote's statuses. It does not fire when a quote goes to the trash or comes back. For a request that a customer sends on the website, `quote_requests_for_woocommerce/quote/requested` fires once it is stored, with the quote's final total.
- `tiparna_qrwc_create_quote()` creates a quote in any status but accepted, by default a new request in the shop's currency, and `tiparna_qrwc_create_quote_from_order()` one for an order's customer, without the order's items. Both return the new quote, or a `WP_Error` where none could be created. The `quote_requests_for_woocommerce/quote_from_order/creation_args` filter changes what the quote takes from the order, and `quote_requests_for_woocommerce/quote_from_order/created` fires with both once the quote is stored.
- `tiparna_qrwc_accept_quote()` accepts a quote and returns its order, the same one each time, and `tiparna_qrwc_reject_quote()` and `tiparna_qrwc_cancel_quote()` answer it the other two ways. Each returns a `WP_Error` whose code says why the quote does not take the answer, and leaves it to the caller who may give one. With `get_offer_hash()` of the quote a customer saw as `offer_hash`, an answer holds for that offer alone.
- `quote_requests_for_woocommerce/order_from_quote/before_save` hands on the order of an accepted quote before it is stored, to change it, and `quote_requests_for_woocommerce/order_from_quote/created` fires with the order and the quote once both are stored. Code that sends something or calls another service uses the second: until then the database can still take the acceptance back, also after `status_changed`. `quote_requests_for_woocommerce/quote/rejected` fires with the quote and the reason once a customer or another plugin has rejected it, and `quote_requests_for_woocommerce/quote/cancelled` with the quote once one has cancelled it, and neither where staff set the status, which `status_changed` tells.
- The emails are WooCommerce's, with the ids `tiparna_qrwc_new_request`, `tiparna_qrwc_cancelled_request`, `tiparna_qrwc_declined_quote` and `tiparna_qrwc_accepted_quote` to the shop, and `tiparna_qrwc_customer_request_received`, `tiparna_qrwc_customer_quote_ready`, `tiparna_qrwc_customer_quote_reminder`, `tiparna_qrwc_customer_quote_expired` and `tiparna_qrwc_customer_quote_note` to the customer, so WooCommerce's filters on an email's id change or stop each of them. Code that stores a customer's request fires `quote_requests_for_woocommerce/quote/requested` with the quote, which sends the two emails about it, the one to the customer once in ten minutes for an address.
- A theme changes all emails with copies of `email.php` and `email-plain.php`, and the PDF with one of `pdf.php`, from `templates/quote-requests-for-woocommerce/` in its folder `woocommerce/quote-requests-for-woocommerce/`. Each file lists its variables. The `quote_requests_for_woocommerce/quote_pdf/contents` filter hands on the document as HTML and the quote, and takes a PDF made by another library, such as for letters dompdf's font has not.
- `get_view_order_url()` returns where a quote's customer sees it, `get_accepted_order()` the order made from it, and `get_customer_status()` the status the customer reads, which is expired once the end date of a quote that waits for an answer has passed. `is_visible_to_customer()` and `has_offer()` say whether the customer may know of the quote and see its amounts.
- `quote_requests_for_woocommerce/account/columns`, `quote_requests_for_woocommerce/account/render_column` and `quote_requests_for_woocommerce/account/actions` change the list of quotes in the customer's account, and `quote_requests_for_woocommerce/quote_lookup/quote_id` finds a quote by a number that is not its id.
- The `Quote` block, `tiparna-quote-requests/quote`, shows a quote on any page, in the blocks `tiparna-quote-requests/quote-status`, `quote-items`, `quote-conditions`, `quote-answer`, `quote-pdf`, `quote-messages`, `quote-addresses` and `quote-lookup` inside it, which a shop moves, removes and styles in the editor. WordPress's `render_block_{name}` filters change what one of them prints. v1's shortcode `[dws_qrwc_quote_tracking]` shows them all in their default order. The page whose id the option `tiparna_qrwc_tracking_page` holds is the one to which the links of quotes without an account lead, and the account shows a quote as that page arranges it.
- The `Quote Request` block, `tiparna-quote-requests/request`, shows what a customer wants a quote for, in `tiparna-quote-requests/request-items`, and the form that sends it, in `tiparna-quote-requests/request-form`. It prints nothing but on the page whose id the option `tiparna_qrwc_request_page` holds, and on its translations by WPML or Polylang.
- `tiparna_qrwc_can_request_product()` returns whether a customer can request a quote for a product, whatever its stock, and the `quote_requests_for_woocommerce/request/can_request_product` filter has the last word on it while the shop takes requests. While the plugin works on a request, it stands in the place of `WC()->cart`, so WooCommerce's hooks for a cart fire for it too, and `tiparna_qrwc_is_request_cart()` tells the two apart. The `quote_requests_for_woocommerce/request/is_part` filter names the products that are only a part of another one, such as those in a bundle.
- A product the shop sells only by quote answers `is_purchasable()` with no, and one whose price it hides returns none from `get_price()` and its siblings, but to staff in the admin area and over WooCommerce's REST API. Once the plugin has booted, the `quote_requests_for_woocommerce/price/should_hide` filter shows it by returning false, such as to a certain user role; WooCommerce's price filters and sorting leave the product out either way, and a page cache has to tell those customers apart.
- `quote_requests_for_woocommerce/request_form/fields` changes the fields of that form, which have the names of WooCommerce's billing fields, and `order_comments` for the message; fields registered with `woocommerce_register_additional_checkout_field()` are not among them, because the form takes its fields from WooCommerce's classic checkout, which does not show those. `quote_requests_for_woocommerce/request_form/before_submit` prints above its button, such as a captcha, and `quote_requests_for_woocommerce/request_form/errors` takes each reason not to send a request, which the customer reads. `quote_requests_for_woocommerce/quote/before_request` hands on the quote with what the customer entered before it is stored, to change it, and `quote_requests_for_woocommerce/quote/requested` fires once it is stored, for code that sends something or calls another service.
- The button in an order's editor submits `tiparna_qrwc_create_quote` as WooCommerce's `wc_order_action`, so WooCommerce saves the order before the plugin creates the quote. Those in a quote's editor are links to the `admin-post.php` actions `tiparna_qrwc_accept_quote` and `tiparna_qrwc_send_quote`, which save nothing of the editor.
- `get_date()` returns when a quote was accepted, rejected or cancelled, when it expired or when it ends, and `has_ended()` whether its end date has passed, whatever its status. `set_date_expiring()` sets the end date, or with null that the quote never ends; a quote with neither takes the end date the shop's settings give once it goes to the customer. `get_conditions()` and `set_conditions()` read and write its conditions as plain text.
- `tiparna_qrwc_get_plugin_slug()`, `tiparna_qrwc_get_plugin_name()` and `tiparna_qrwc_get_plugin_version()` read the plugin's header.
- Every hook is named `quote_requests_for_woocommerce/area/name`. `quote_requests_for_woocommerce/boot/succeeded`, `quote_requests_for_woocommerce/boot/blocked` and `quote_requests_for_woocommerce/boot/failed` fire once the plugin's boot has an outcome.
- The settings are the options `tiparna_qrwc_requests_enabled`, `tiparna_qrwc_requests_customers`, `tiparna_qrwc_requests_roles`, `tiparna_qrwc_requests_products`, `tiparna_qrwc_requests_terms_{taxonomy}`, `tiparna_qrwc_allow_out_of_stock`, `tiparna_qrwc_disable_purchase`, `tiparna_qrwc_hide_price`, `tiparna_qrwc_hidden_price_text`, `tiparna_qrwc_requests_ask_address`, `tiparna_qrwc_request_page`, `tiparna_qrwc_request_button_text`, `tiparna_qrwc_price_disclaimer`, `tiparna_qrwc_removed_from_list_message`, `tiparna_qrwc_validity_days`, `tiparna_qrwc_end_date_message`, `tiparna_qrwc_tracking_page`, `tiparna_qrwc_require_decline_reason`, `tiparna_qrwc_pdf_logo`, `tiparna_qrwc_pdf_footer`, `tiparna_qrwc_pdf_paper`, `tiparna_qrwc_linked_orders_link_quotes`, `tiparna_qrwc_linked_orders_quotes_as_children` and `tiparna_qrwc_delete_data`, which `get_option()` reads, a checkbox as `yes` or `no`.
- Uninstalling deletes the plugin's settings where the option `tiparna_qrwc_delete_data` is `yes`, and keeps the quotes. Where `wp-config.php` defines `TIPARNA_QRWC_REMOVE_ALL_DATA` as `true`, it deletes the settings and the quotes, and leaves the orders made from them.

## Development

Development needs PHP and Composer at the `Requires PHP` floor or later, Node.js and npm at `package.json`'s `engines`, and Docker for `@wordpress/env`.

Install the dependencies, prefix the framework into `vendor-prefixed/`, build the blocks, scripts and styles, and start the development site on <http://localhost:8840>:

```sh
npm run setup
```

wp-env publishes the development site on every network interface, with fixed development credentials, so other devices on the local network can reach it.

Rebuild the blocks, scripts and styles on every change, in a POSIX shell:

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

Lint the styles, and the scripts and types of the blocks, the assets and the tests:

```sh
npm run lint
```

`docs/ARCHITECTURE.md` describes how the plugin loads, boots and stores its data, `tests/README.md` describes the test suites, and `AGENTS.md` holds the conventions for people and agents working on the code. The plugin template's [recipes](https://github.com/tiparna/plugin-template/blob/trunk/docs/recipes.md) hold the step-by-step changes a plugin built from it makes, under the template's `tiparna_tpl` prefix.

The plugin is developed in the [plugins](https://github.com/tiparna/plugins) monorepo under `plugins/quote-requests-for-woocommerce/`, and its mirror is read-only, so issues and pull requests go to the monorepo, and vulnerability reports follow `SECURITY.md`.
