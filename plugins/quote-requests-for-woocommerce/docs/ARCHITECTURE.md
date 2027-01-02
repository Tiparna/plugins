# Architecture

This document describes how the plugin loads, boots, stores its data and leaves a site, and where each kind of code lives.

## Loading

`quote-requests-for-woocommerce.php` is the only file WordPress includes to load the plugin, and it parses on PHP 7.4 so that a site below the floors gets a notice instead of a fatal error; `phpstan.safeguards.neon` analyzes it and `Safeguards.php` at PHP 7.4 and the oldest WordPress the bootstrap package runs on:

1. It defines `TIPARNA_QRWC_FILE`; translations come from wordpress.org's language packs, which WordPress loads just in time.
2. It requires `Safeguards.php` and registers its safeguards, which keep WooCommerce from selling what the shop sells only by quote, and its hidden prices from every visitor, as the section on selling only by quote describes. They hold on any runtime that parses the plugin: below the floors, on a partial deploy and when the boot fails.
3. It checks that `vendor-prefixed/tiparna/framework-bootstrap/load.php`, the blocks' build manifest and the built style of the quotes' screens are present; where one is missing, it shows users who can activate plugins a notice that the plugin is missing files and loads nothing more.
4. It requires `load.php`, then checks the `Requires PHP` and `Requires at least` headers. On a site below a floor, WordPress's own notice shows and nothing past the safeguards loads.
5. It requires the autoloader and `functions.php`. A torn `vendor/` or an include that throws reaches WordPress's own fatal-error handler.
6. From static closures, it boots the plugin on `plugins_loaded` at priority 15, after WooCommerce and Action Scheduler have loaded, declares the plugin compatible with WooCommerce's order tables and registers the deactivation callback.

`functions.php` defines the `@api` `tiparna_qrwc_plugin()` accessor and requires every `includes/*.php` in name order except those whose names start with `_`. It hooks nothing.

## Booting

`src/Plugin.php` is the composition root. Its constructor builds the plugin's identity from its entry file, slug and prefix, then the logger, the scheduler and the framework's `PluginBoot`, which each take the identity, and `PluginBoot` runs the composition and reports its outcome:

- The scheduler registers its hooks first, so the plugin's recurring jobs keep their schedules while the plugin is blocked.
- `WooCommerceRequirement` checks WooCommerce against the `WC requires at least` header; without it, the boot is `blocked`, `quote_requests_for_woocommerce/boot/blocked` fires, and users who can activate plugins see why the plugin stays off.
- The migration runner registers, and runs pending steps on `wp_loaded`.
- The kernel builds each class in `Plugin::COMPONENTS` through a PHP-DI container and calls its `register_hooks()`; a composite adds its children, and a conditional component loads only when its static `should_load()` returns true.
- Once every component has registered, the boot is `succeeded` and `quote_requests_for_woocommerce/boot/succeeded` fires. A throw anywhere in the composition makes it `failed`: `quote_requests_for_woocommerce/boot/failed` fires, the failure is logged, and administrators see a notice, while local and development environments rethrow it.

The request that activates the plugin does not boot it, because WordPress includes the plugin's file after `plugins_loaded`; its screens and migrations first run on the next request.

## Where code lives

- `src/` holds the plugin's classes, each final and named for its concept: the composition root; the components, which implement the framework's `ComponentInterface` and add their hooks in `register_hooks()`; and classes that register no hooks, such as `Options`, `Migrations` and `QuoteDeletion`. A component takes the plugin's identity and ungated services in its constructor, such as the logger, the scheduler, `AdminNotices` or `Assets`; the container hands out the objects `Plugin::get_definitions()` lists and builds the rest from their constructors.
- `models/Tiparna_QRWC_Quote.php` holds the global quote class on Composer's classmap, which WooCommerce builds for every order of the plugin's type.
- `includes/` extends `functions.php` with the `@api` functions, grouped by topic: those that return and create quotes (`quotes.php`), those that answer one (`answers.php`), those that tell what can be requested and a request from a cart (`requests.php`) and the slug, name and version getters a peer plugin reads (`metadata.php`).
- `blocks/src/` holds the blocks of a customer's quote and request, which `npm run build` builds into `blocks/build/`, each `render.php` beside its `block.json`; `Customer\Blocks` registers them from `blocks/build/blocks-manifest.php`. `templates/quotes.php` holds the account's list of quotes.
- `assets/src/` holds the SCSS of the quotes' screens and of the fields about requests, and the script and style of the button that requests a quote, which `npm run build` compiles into `assets/build/`; the framework's `Assets` reads the `*.asset.php` file wp-scripts writes beside each build.

## Screens

Staff work with quotes on WooCommerce's own list and editor of orders, which WooCommerce gives every order type in its order tables; in the posts storage it gives them to its own type alone, so `PostsListTable` extends its list for the quotes.

- `AdminScreens` changes those screens as a whole. From `current_screen` on, it adds the quotes' statuses to WooCommerce's where it lists the quotes, replaces the texts that speak of an order, gives the page the class WooCommerce's styles and scripts look for, and loads the plugin's style. The box of a quote's items is worded by its order, since WooCommerce prints it again in AJAX requests, which have no screen.
- `ListTable` and `EditScreen` add and take out single parts. The status field keeps the quote's present status and offers the changes `can_change_status_to()` allows, except accepting it and, for a new quote, ending it.
- `MetaBox` holds the end date, which has three states: a date, an empty value for a quote that never ends, and no value, which becomes the date the shop's settings give once the quote goes to the customer. A refused date keeps the quote from going to the customer, and the rest of the form is saved.
- `QuoteCreation` prints the button in an order's editor as one of WooCommerce's order actions, so WooCommerce saves the order before `tiparna_qrwc_create_quote_from_order()` creates the quote.
- `Integrations\LinkedOrders` loads only beside Linked Orders. As its two settings allow, it lets quotes have child quotes and makes a quote created from an order that order's child. A quote created from an order stays where it cannot be linked, the reason is logged, and staff see it in a notice. Linked Orders itself creates a quote's child, and deletes it again where the link fails. The order of an accepted quote joins the order at the top of the quote's tree.
- `QuoteAcceptance` prints the button that accepts a waiting quote for the customer, and leads on to the order, `QuoteSending` the one that sends it again, and `PdfDownload` the one that opens its PDF. Each is a request of its own, because WooCommerce's editor saves its whole form before an order action, which works out the totals again and puts back the status from when the editor was opened.
- `Integrations\ProductBundles` and `Integrations\CompositeProducts` load those plugins' order scripts in a quote's editor, which they load on WooCommerce's own order screens alone.

## Customers' pages

A customer sees a quote from the moment it goes out. A request or a cancelled quote shows only where the customer asked for it, and without amounts, since staff can still be working on them.

- `AccountPages` adds two endpoints to WooCommerce's account, `quotes` and `view-quote`, whose addresses stand among WooCommerce's own settings.
- The `tiparna-quote-requests/quote` block shows the quote whose link was opened, or a form that looks one up, in the blocks inside it: `quote-status`, `quote-items`, `quote-conditions`, `quote-answer`, `quote-pdf`, `quote-messages`, `quote-addresses` and `quote-lookup`. A shop moves, removes and styles them in the editor. A `Quote` without blocks, such as the one a migration step gives a shop without such a page, and v1's `[dws_qrwc_quote_tracking]` shortcode show all of them, in the order `blocks/src/quote/block.json` lists in its example. The page, and any other whose address carries a quote's key, is kept out of caches and search engines.
- `AccountPages` shows one quote with the `Quote` block as the shop arranged it on its page for quotes, or with all the blocks where that page is not published, has a password or holds no such block. A `Quote` that only a synced pattern on the page holds does not count. The look-up form shows only outside of the account.
- `QuotePage::add_view()` finds the quote once per `Quote` block, asks `Permissions::get_access()` and hands the blocks inside a `QuoteView` as block context. It holds the quote only for a visitor who may see its offer, and says whether they are its customer, which each block asks before it prints personal data, an answer or a way to pay. A block outside of a `Quote` prints nothing, wherever a shop puts it.
- WordPress runs the shortcodes of a page after its blocks have printed, so `Blocks` escapes the shortcodes in what the blocks of a quote and of a request print, which holds text from customers and visitors. A shortcode the shop puts among them runs, on the page and in the account.
- The editor asks WordPress's block renderer for each block on its own, and `QuotePreview` hands it a sample for as long as that request lasts. The sample is never stored, and its messages come with it, because WooCommerce returns every order's messages for an order without an id.
- `quote-items`, `quote-conditions` and `quote-answer` start locked against removal, and WordPress offers no way to hide them, so that a shop does not take a part of the offer away by accident. A locked block also stays out of columns and groups until the shop unlocks it in the block's menu.
- `Permissions::get_access()` decides how far a visitor may go, as `QuoteAccess` names it:

| The visitor | A quote of an account | A quote without an account |
| --- | --- | --- |
| is logged in as its customer | sees and answers it | |
| has its link with the key | sees the offer, and logs in to answer | sees and answers it |
| knows its number and email address | is asked to log in | sees the offer, and opens the link to answer |
| has none of these | reads that there is no such quote, whether there is one or not | the same |

  The names, addresses and notes on a quote show only to who may answer it.
- A quote's key follows its email address: where a stored address changes, `Tiparna_QRWC_Quote::save()` gives the quote a new key, so the link sent to the old address stops working. A first address, other capital letters, another account and another postal address leave the key. Staff read in a note that the customer's link no longer works, except where the same save sends the quote.
- `LinkSending` gives who knows a quote's number and email address a button that sends its link, to the address on the quote and never to one typed in, once in ten minutes for an address. Whether an email went out or not, the page says the same. Where the shop switched the email off, there is no button.
- `CustomerAnswers` takes the forms' answers. Each carries the quote's key, a nonce and a hash of the offer the page showed, so nobody accepts an amount, a condition or an end date that changed after they opened the page.
- `Permissions` also closes the ways by which WooCommerce opens an order to who knows its number, key or email address: the capabilities of an order's customer, the page after a purchase, order tracking and the Store API.

## Requests

Where the shop switches them on, customers request a quote on the website: a button puts a product on their request, and the page for requests shows what is on it and sends it. Each step is a web form that works without a script, but for the one in WooCommerce's block Add to Cart with Options, which needs scripts itself, and where the customer stays on the page, scripts send the same form in the background. WooCommerce and the plugins that extend its product form, such as with bundles, so handle a requested product as they do one for the cart.

- `RequestCart` holds the products and is a WooCommerce cart without WooCommerce's hooks. `RequestList` keeps them in the session under a key of their own. `open()` puts them in the place of `WC()->cart`, because WooCommerce and other plugins read that one, and `close()` puts the customer's own cart back, which keeps its products, coupons, chosen shipping method and started checkout.
- `RequestButton` prints the button beside WooCommerce's own, in the classic product form, in the block Add to Cart with Options and in lists of products, and runs WooCommerce's handler for adding to the cart on the open request. It asks for no nonce, as WooCommerce's cart does not: a nonce on a cached page no longer holds, and nothing reaches the shop yet.
- `RequestPage` makes the page when the shop saves the section `Requests` with requests switched on and has none, also where it was deleted for good. It hands the blocks inside `tiparna-quote-requests/request` a `RequestView` as block context, and prints the rows through the filters of WooCommerce's cart. The page is kept out of caches and search engines, and the block prints nothing on any other, but for the page's translation by WPML or Polylang.
- `RequestForm` takes what the customer does there and checks a request before it is sent. The quantity fields have the names of WooCommerce's cart, `cart[key][qty]`, since plugins for bundles print those of their parts themselves. The parts of a product stay as long as it does, and change as far as its plugin allows.
- `RequestCheckout` is WooCommerce's checkout cut down to three steps: it chooses the form's fields, reads what was entered and checks it. So the shop's settings for the checkout, the rules for each country, WooCommerce's messages and what other plugins change in the billing fields hold for a request too. The steps that would store what was entered in the account or the session, or go on to the payment, never run. Where the shop asks for an address, the form has all billing fields, and that address is also the one to deliver to, until staff enter another one that the customer names in the message. Otherwise it has those for the name, the company, the phone and the email address. The message is the plugin's own field.
- `RequestSending` stores the quote and announces it. It uses WooCommerce's own methods for the checkout, which also store what other plugins add to an item, and names `checkout` as the quote's origin. A form without an address leaves the quote with those of the account. WooCommerce works out the taxes from the quote's addresses and the shop's tax settings, as where staff work them out again. The quote's addresses stay out of the session, since the customer's own cart goes by those there. Where WooCommerce delivers to the billing address alone, the quote names it for both, and where the shop has shipping switched off, the quote has no shipping address. `Quotes\Transaction` stores the quote with its items or nothing, as it does for the order of an accepted quote.
- `RequestLock` lets the presses of one customer happen one after the other, from before WooCommerce reads the session until after it stores it. A visitor whose first product starts the session takes no turn. Two products added at the same moment both stay, and a second press on `Send request` leads to the quote the first one made. A press that has waited ten seconds for the one before asks the customer to try again.

Where the server checks what a request may do:

| | The button shows | A product is added | The page is read | The request is sent |
| --- | --- | --- | --- | --- |
| The shop has a published page for requests | yes | yes | yes | yes |
| The shop takes requests, and `RequestRules` allow the product for this customer, where it is not a part of another one | yes | yes, a variation by its product | yes, or it leaves the request, with a message | yes |
| WooCommerce lets the product be bought, or would if the shop did not sell it only by quote | yes | yes | yes, or it leaves the request | yes |
| WooCommerce has enough in stock, where the product cannot be requested without | only that it is in stock | yes | as a quantity goes up | yes |
| The nonce of the visitor's session | | | as a change arrives | yes |
| The products, quantities, total and currency are those the customer saw | | | | yes |
| The fields, and what `quote_requests_for_woocommerce/request_form/errors` adds | | | | yes |
| No other request came from the same account, or from a guest's connection, in ten seconds | | | | yes |

A visitor can enter anybody's email address. The confirmation therefore goes to an address once in ten minutes.

## Selling only by quote

The shop, or a product for itself, can turn off buying, hide the price of what cannot be bought, and let customers request what is not in stock. The first two apply only to products that can be requested at all. They are safeguards in `Safeguards.php`, which reads the settings and the product fields itself, so they hold while the rest of the plugin does not load. Switching requests off or deactivating the plugin ends them, and the prices show again. In a shop in several languages a chosen category stands for its translations too, and `wpml-config.xml` has WPML and Polylang copy the product fields to a product's translations.

- A product that cannot be bought answers so to WooCommerce, and the cart, the checkout, the Store API and every other way to buy follow. `RequestButton` stands in for WooCommerce's button, and where the customer may not request the product, `ProductForm` prints a line that says so, with a way to log in where that is what is missing. PayPal Payments does not ask whether a product can be bought, so `SellingRules` tells it where its button has no place.
- A hidden price comes out of the product empty, as do the regular and the sale price, for everybody but staff in the admin area, in WooCommerce's own background calls there and over its REST API. WooCommerce itself then leaves the offer out of its structured data and prints no price in lists, feeds, emails and APIs. On the website staff see what customers see, so that they can check what the shop hides.
- WooCommerce filters and sorts by prices in a table of its own, which still holds the hidden ones. The safeguards leave those products out of a query that filters by price, put them last in one that sorts by it, and leave them out of the lowest and highest price a filter offers. A grouped product counts as one of them while the shop hides any price, since its prices are those of its parts.
- A lift is the time in which WooCommerce treats such a product as one it sells. It starts while a product form prints, while a form looks up a variation or a part in the background, while staff configure a bundle or composite in a quote or an order, and while the request stands in the cart's place, and `Safeguards::restore()` or the end of the request ends it. Under it, `SellingRules` lets a product pass without a price and, where it can be requested out of stock, without stock, while the page goes on telling the true stock. Prices stay hidden under it, also from other plugins that follow what goes into a cart. Only `RequestForm` opens a request with hidden prices once more with them, after all checks have passed, for as long as the quote is made.
- A bundle or composite whose price shows and adds up its parts is not available with a part whose price is hidden, since the difference would tell it. Where the part is optional, customers can go without it. One fixed price for the whole tells nothing about a part, so customers can request the whole, though not buy it. `Integrations\ProductBundles` and `Integrations\CompositeProducts` have those plugins ask again under a lift, since both keep their first answers about the parts. Both also store the sum of the parts a customer can have where WooCommerce's price filters read it, so `SellingRules` keeps them from storing one under a lift.
- The quote of a request holds the prices from the start, for staff. Its customer reads amounts only where `has_offer()` is true, as with every quote. On the page of a request, a product with a hidden price shows the shop's text, and the others keep their prices. A total would read like that of all products, so there is none once a price is missing in it. The price of a part misses only where a bundle or composite adds up its parts.

## Answers

`Answering::answer()` gives a quote the status its answer leads to, for the customers' forms, the staff's button and the functions alike. It takes WooCommerce's own lock on the quote, which the request keeps until it ends, reads the quote again, since the request can have loaded it before another one answered it, and returns it unchanged where it was answered this way before, so a repeated acceptance finds the same order.

Accepting makes the order and stores it with the quote's new status in one database transaction. The order takes the quote's items, totals, currency, addresses and checkout fields as they stand, with the address fields that other plugins add, so no price, tax rate or setting of the day changes an amount. Where another plugin throws while either is saved, neither is stored and the error is logged. The order names its quote in `_origin_quote_id`.

WooCommerce's own hooks and `quote_requests_for_woocommerce/quote/status_changed` fire inside the transaction. `quote_requests_for_woocommerce/order_from_quote/created` fires after it, once. The order starts as pending payment, or paid where its total is zero, and WooCommerce takes its stock when it is paid; the quote never moves stock, also where staff change or delete its items. While it is paid, `OrderPayment` keeps WooCommerce's Store API from working out its amounts again, and until then `Integrations\PayPalStandard` tells WooCommerce's own PayPal gateway that the order needs no shipping, since the customer could otherwise choose another address at PayPal and get a rate of the shop in place of the agreed shipping.

## Emails

`QuoteEmails` adds nine emails to WooCommerce's, each a small class over `AbstractQuoteEmail`, with WooCommerce's own fields for its subject, heading and additional text, in which `{quote_number}` and `{quote_date}` stand for the quote's.

| The email `tiparna_qrwc_…` | goes to | when |
| --- | --- | --- |
| `new_request` | the shop | `quote_requests_for_woocommerce/quote/requested` fires |
| `cancelled_request` | the shop | a customer cancels a request |
| `declined_quote` | the shop | a customer declines a quote |
| `accepted_quote` | the shop | a quote became an order, also where staff accepted it |
| `customer_request_received` | the customer | `quote_requests_for_woocommerce/quote/requested` fires, once in ten minutes for an address, or the customer asks for the link of a request |
| `customer_quote_ready` | the customer | a quote starts to wait for the customer, each time, staff send it again, or the customer asks for its link |
| `customer_quote_reminder` | the customer | the end date is as near as the email's setting says, once for each end date |
| `customer_quote_expired` | the customer | a quote with an end date expires |
| `customer_quote_note` | the customer | staff add a note for the customer |

- `ready`, `reminder` and `expired` show the offer as it was saved, so they go out at once. The others tell of something that is over, and take the way of WooCommerce's own emails, `woocommerce_email_actions`, which a shop can defer until after the customer's click. The order of an accepted quote exists before its email goes out.
- `QuoteEmails::send()` catches and logs whatever is thrown while an email is made. WooCommerce notes each email on the quote.
- A customer gets none where `is_visible_to_customer()` is false, such as after their personal data was erased, and reads amounts only where `has_offer()` is true.
- `customer_quote_note` shows the note and the way to the quote, without items. It stands in for WooCommerce's email, which is off for quotes, because it calls the quote an order and prints the amounts of a request.
- All of them print `templates/quote-requests-for-woocommerce/email.php`, or `email-plain.php` as plain text, which a theme replaces with a copy in `woocommerce/quote-requests-for-woocommerce/`.

## End dates

`EndDates` runs hourly through the framework's scheduler. It asks once for the waiting quotes that have ended or end soon and visits each by itself, so one that fails keeps none of the others. An ended quote expires under the lock of the answers, which the job does not wait for: where a customer answers at that moment, the next run looks again. A reminder is marked on the quote, in `_tiparna_qrwc_reminder_sent`, before it goes out, so a run that dies in between repeats none, and a quote sent with less time left than the reminder's gets the mark at once. The job runs only where WordPress's environment type is `production`, so a copy of a shop that is marked as staging, development or local reminds no customer and lets no quote expire; WordPress takes a site without a mark for production. What staff do there still sends its emails. Whether a customer may accept never depends on the job, since the end date is checked at that moment.

## PDF

`QuotePdf` prints `templates/quote-requests-for-woocommerce/pdf.php` and lets dompdf make the PDF, or takes the one a listener of `quote_requests_for_woocommerce/quote_pdf/contents` returns. dompdf loads nothing the document names, neither a file of the server nor an address, and runs no script; the logo is an image of the media library that `QuotePdf` writes into the document itself. Where it fails, the reason is logged and the email goes out without the file. PHP cannot catch that it ran out of memory, so a document that needs more than PHP has left is refused before dompdf sees it, which with WordPress's usual 256 MB happens at a few hundred items. The email with a quote attaches the PDF unless the email's setting says otherwise, from a private temporary file that is deleted once the email went out.

`PdfDownload` serves the same PDF at WooCommerce's front-end address `wc-api/tiparna_qrwc_pdf`, to staff who may edit the quote and to a customer who may answer it and has an offer, and keeps it out of caches and search engines. The block `quote-pdf` links to it.

## Data

- **Quotes** are orders of the type `tiparna_shop_quote`, which `OrderType` registers with WooCommerce, kept out of its orders screen, counts, reports and webhooks. `Tiparna_QRWC_Quote` extends `WC_Order` and has no data store of its own, so WooCommerce's stores read and write a quote on either order storage and copy it when the shop changes storage or keeps both in sync. A quote's own data is meta: `_date_accepted`, `_date_rejected`, `_date_expired` and `_date_cancelled`, of which `set_status()` keeps the one of the present status, `_date_expiring`, its end date, each in UTC, `_conditions`, the conditions it is offered under, `_accepted_order_id`, the order made from it, which names the quote in `_origin_quote_id`, and the hidden `_tiparna_qrwc_reminder_sent`, the end date its customer was reminded of.
- **Statuses** change only as `Tiparna_QRWC_Quote::can_change_status_to()` allows: an accepted quote keeps its status, and once a quote has one, it can be accepted, until its end date, be rejected or expire only while it waits on the customer. `set_status()` keeps the present status where it refuses, and `quote_requests_for_woocommerce/quote/status_changed` fires once a new quote or another status of a quote is stored, but not when the quote goes to the trash or comes back. `set_props()`, by which WooCommerce copies a quote from its order tables to the posts, takes the status as it is, so a copy arrives with the status and date the quote has. Any quote can go to the trash and only takes back the status and date it had, or WooCommerce's `pending` where it had none of a quote's: `restore_status()` keeps WordPress from making a draft of one stored as a post, and `untrash()` lends WooCommerce's order tables the quotes' statuses for the call.
- **Options** are the settings `Options::SETTINGS` lists by the type each reads as, one autoloaded option each, with its default in the form the option stores and a number's limits, and the settings tab takes the defaults and limits of its fields from the same list. Code reads them through `Options`' typed readers, which fall back to the default where the stored value is malformed and keep a number within its limits.
- **Migrations** are the append-only steps `Migrations::get_steps()` returns, each a protected static of the class. The framework's runner runs each pending step once per site on `wp_loaded`, behind a lock, and records the revision reached in `tiparna_qrwc_revision`. The first step copies v1's settings and email settings to the plugin's names, with v1's default for each setting v1 never stored, so that a new default changes no existing shop, and leaves v1's rows until uninstall. The second stores the defaults still absent. The third moves v1's `dws_shop_quote` orders to the plugin's type on both order storages, in the rows themselves, and takes the number of its old order from each quote that v1 let staff reopen, so that it can be accepted again, the fourth renames the type in the list of Internal Comments, the fifth renames v1's product fields and drops those that follow the setting, the sixth gives a shop without a page for quotes one with the block, in the site's language, and the last does the same with the page for requests where v1 took any. A step converges from any partial state and throws when a write fails, so a failed step runs again on a later request. The two that make a page do not verify it, since a shop can also make the page itself.
- **The footprint**, `Plugin::FOOTPRINT`, names every kind of data the plugin stores but the quotes, that of v1's free edition included. The framework adds the names it stores and schedules under itself. Freemius's `fs_` rows from v1 stay, since they belong to Freemius.
- **Deactivation** unschedules the framework's jobs for the plugin on the current site, in WP-Cron and in Action Scheduler, through `Scheduler::unschedule_footprint()`, which logs each one it cannot unschedule, and lets the next activation schedule them at once.
- **Uninstall** runs `uninstall.php`, which calls the framework's uninstall engine over the footprint with two consents, as WooCommerce has them. Where the site's `tiparna_qrwc_delete_data` setting is `yes`, the engine deletes the footprint and the quotes stay. Where `wp-config.php` defines `TIPARNA_QRWC_REMOVE_ALL_DATA` as `true`, `QuoteDeletion` first deletes the quotes from both order storages with their items, addresses, notes and meta, by SQL, and leaves the orders made from them; then the engine deletes the footprint and, on a network, the network options and network-wide user meta too. The engine unschedules the plugin's jobs on every site in each case, those in Action Scheduler only while an active plugin bundles it. Below the floors or without a file that `uninstall.php` reads before it calls the engine, a web request deletes the files, keeps the data and logs why, while WP-CLI fails and keeps both for a rerun. Without the engine's own file, both fail and keep the files and the data. When the engine cannot delete all of that data, a web request ends with its reason before WordPress deletes the files, and the consent stays for the next uninstall.

## Prefixing and distribution

Every development install runs php-scoper through configs, which copies the framework, PHP-DI, dompdf and their dependencies into `vendor-prefixed/` under `Tiparna\QuoteRequests\Scoped\`, so each plugin carries its own copy and never meets another plugin's. `scoper.inc.php` leaves out the framework's GitHub updater, because wordpress.org delivers the plugin's updates and its rules forbid a plugin an updater of its own, and all of dompdf's fonts but DejaVu Sans in normal and bold, which has the Latin, Greek and Cyrillic letters and no Chinese, Japanese, Korean or Thai ones; dompdf sets Arabic and Hebrew in the wrong direction. The release workflow builds `quote-requests-for-woocommerce.zip` from a production install, checks it with Plugin Check, the archive and header checks, activates it on a site and runs the end-to-end suite against it. A tag publishes a GitHub release and, unless it names a prerelease, deploys the zip to the wordpress.org directory, which offers it to sites.
