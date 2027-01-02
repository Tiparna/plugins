# quote-requests-for-woocommerce

Quote Requests for WooCommerce, the v2 port of the wordpress.org plugin of that name, built on the four framework packages (`tiparna/framework-{bootstrap,core,settings,woocommerce}`) from the plugin template. It ships its own copy of the framework, PHP-DI and their dependencies, prefixed under `Tiparna\QuoteRequests\Scoped` by php-scoper through configs into `vendor-prefixed/` on every development install, and leaves out the framework's GitHub updater, because wordpress.org delivers its updates. Its architecture follows the framework's conventions 1–10 in [the framework's AGENTS.md](https://github.com/tiparna/framework/blob/trunk/AGENTS.md); this file covers what is particular to the plugin. `docs/ARCHITECTURE.md` describes the boot and the data, `tests/README.md` the suites, and the template's [recipes](https://github.com/tiparna/plugin-template/blob/trunk/docs/recipes.md) the common changes, under the template's `tiparna_tpl` prefix.

v1 sites upgrade in place: migration steps move v1's quotes to the plugin's order type, copy its settings and rename its product fields. What only v1's premium build stored is not carried over.

## Layout

```
quote-requests-for-woocommerce.php   the entry: the @api TIPARNA_QRWC_FILE, the safeguards, then the build gate, whose notice shows where bootstrap load.php, the blocks' build manifest or the built style is missing, then load.php, the floor check, the autoloader and functions.php, then the boot on plugins_loaded 15, the order-tables declaration and deactivation, as static closures
Safeguards.php               the safeguards that hold before and without the boot (Convention 9)
functions.php                the @api tiparna_qrwc_plugin(), then the includes/ loader; it hooks nothing
uninstall.php                the framework's uninstall engine over Plugin::FOOTPRINT, with two consents: Options::DELETE_DATA for the settings and QuoteDeletion::CONSENT for the quotes too
src/                         the plugin's classes, each named for its concept, in a folder per area
├── Plugin.php               SLUG, PREFIX (tiparna_qrwc), COMPONENTS, FOOTPRINT, the identity, the logger, the scheduler, the migration runner and the kernel
├── Options.php              the settings by the type each reads as, with their defaults in stored form and their limits, and the typed readers
├── Migrations.php           get_steps() over the protected steps, append-only: v1's settings, the defaults, v1's order type, its name in Internal Comments' settings, v1's product fields, the page for quotes, then the one for requests where v1 took any
├── Settings.php             the tiparna-quote-requests tab of WooCommerce's settings, the groups of fields of its first section, and the plugin row's links
├── Quotes/                  what a quote is, who may see and answer it, and what an answer does
│   ├── OrderType.php        the tiparna_shop_quote order type, the quotes' statuses with their labels, the read of a quote once the plugin has booted, WooCommerce's clean-up of trashed quotes and drafts, and the stock a quote's items never move
│   ├── Permissions.php      who may see and answer a quote, and what keeps WooCommerce's customer pages and Store API from opening one
│   ├── QuoteAccess.php      the cases of how far a visitor may go with a quote, each with what the visitor reads
│   ├── Answering.php        accepts, rejects, cancels and expires a quote under a lock, and makes the one order of an accepted quote in one transaction with it
│   ├── Transaction.php      stores a new order with everything that belongs to it, or nothing at all
│   ├── EndDates.php         the hourly job that ends the quotes whose end date has passed and reminds customers of one that is near
│   ├── PersonalData.php     quotes in WordPress's tools for exporting and erasing personal data
│   └── QuoteDeletion.php    deletes the quotes on uninstall, by SQL, only where the constant asks for it
├── Requests/                the requests customers make on the website, and the products the shop sells only by quote
│   ├── ProductForm.php      keeps WooCommerce's product form for a product sold only by quote, or says who can request it, and lets staff configure one in an order
│   ├── RequestButton.php    the button that puts a product on a request, beside WooCommerce's own in product forms and lists, and what its press does
│   ├── RequestCart.php      the requested products as a WooCommerce cart beside the customer's own, which stays as it is
│   ├── RequestCheckout.php  the fields a customer fills in, chosen, read and checked by WooCommerce's checkout
│   ├── RequestForm.php      what each press on the page does: change a quantity, take a product out, or send the request
│   ├── RequestList.php      keeps the products in the session and puts them in the place of the customer's cart while something works on them
│   ├── RequestLock.php      lets the presses of one customer happen one after the other
│   ├── RequestPage.php      makes the page for requests, keeps it out of caches, and hands its blocks what the customer has on their request
│   ├── RequestRules.php     who can request a quote for which product, by the shop's settings, the product's own and a filter with the last word
│   ├── RequestSending.php   makes a quote of a request in one transaction, and tells of it
│   ├── RequestView.php      what the page shows of a request, for the blocks that print it
│   └── SellingRules.php     what WooCommerce hears about a product sold only by quote while the plugin lifts the safeguards, its true stock, the text in place of a hidden price, and what other plugins must not show or store for it
├── Admin/                   the staff's screens
│   ├── AdminScreens.php     makes WooCommerce's list and editor of orders speak of quotes, on the quotes' screens alone, lets the list know their statuses, and loads the screens' style
│   ├── ListTable.php        the quotes list's end date column and preview, without the actions that set an order's status, on either storage
│   ├── PostsListTable.php   WooCommerce's list of orders for the quotes stored as posts
│   ├── EditScreen.php       the statuses a quote's editor offers, without the boxes and actions only an order can have
│   ├── MetaBox.php          the Terms box of a quote's editor: its end date and conditions, on either storage
│   ├── QuoteCreation.php    the button in an order's editor that creates a quote for its customer
│   ├── QuoteAcceptance.php  the button in a quote's editor that accepts it for the customer
│   ├── QuoteSending.php     the button in a quote's editor that sends it to the customer again
│   └── RequestSettings.php  the fields that say who can request a quote for what, what is sold only by quote, and what customers read: the settings' Requests section and the tab in a product's editor
├── Customer/                the customers' pages and answers
│   ├── AccountPages.php     the account's list of quotes and the page of one
│   ├── Blocks.php           registers the blocks of both pages, gives an empty one its parts, and escapes the shortcodes in what they print
│   ├── QuotePage.php        registers v1's shortcode, and hands the blocks the quote a request asks for, on the shop's page for quotes and in the account
│   ├── QuoteView.php        which quote a visitor opened and how far they may go with it, for the blocks that print it
│   ├── QuotePreview.php     the sample quote and request the blocks show in the editor
│   ├── CustomerAnswers.php  takes the answers the customers' forms send
│   └── LinkSending.php      the button that sends a quote's link to the address on the quote, for a visitor who knows its number and email address
├── Emails/                  the emails about quotes, among WooCommerce's
│   ├── QuoteEmails.php      the emails' ids, which event sends which, and what WooCommerce's own emails and preview do with a quote
│   ├── AbstractQuoteEmail.php   what the nine have in common: the two templates, the placeholders, and who an email goes to
│   └── {NewRequest,CancelledRequest,DeclinedQuote,AcceptedQuote,CustomerRequestReceived,CustomerQuoteReady,CustomerQuoteReminder,CustomerQuoteExpired,CustomerQuoteNote}.php   an email each, with its texts and its settings
├── Pdf/                     the PDF of a quote
│   ├── QuotePdf.php         makes the PDF from its template, through dompdf or the library another plugin hands in
│   └── PdfDownload.php      the address that opens the PDF, for the quote's customer and for staff
├── Orders/                  the order an accepted quote becomes
│   ├── OrderPayment.php     lets the order of a quote be paid although a product is out of stock, and with the amounts of the quote, also through the Store API
│   └── AgreedOrder.php      the order of a quote while the Store API pays it: WooCommerce cannot work out its amounts again
└── Integrations/            LinkedOrders, SequentialOrderNumbersPro, ProductBundles and CompositeProducts, each gated on a symbol of its plugin, and PayPalStandard, which keeps the agreed shipping with WooCommerce's own gateway
models/Tiparna_QRWC_Quote.php   the global quote class on the classmap: an order of the plugin's own type, with its dates, its conditions and the rules on what may follow which status, firing quote/status_changed
includes/                    more @api functions and constants, grouped by topic, loaded in name order, _-prefixed files skipped
├── answers.php              accepts, rejects and cancels a quote
├── quotes.php               the quotes API: reads a quote, and creates one from nothing or from an order
├── requests.php             whether a customer can request a quote for a product, and whether a cart is a request
└── metadata.php             the slug, name and version getters, the plugin's surface for a peer plugin
blocks/src/                  the Quote and Quote Request blocks and the blocks inside them, each with its block.json and render.php, built into blocks/build/ (untracked); only those two have scripts, as WordPress registers the others in the editor itself
templates/quotes.php         the account's list of quotes
templates/quote-requests-for-woocommerce/   what a theme can replace: email.php and email-plain.php, which all emails share, and pdf.php
assets/src/                  the SCSS of the quotes' screens and of the fields about requests, and the script and style of the button that requests a quote, built into assets/build/ (untracked); the release ships blocks/src/ and assets/src/, as wordpress.org asks of compiled code
changelog/                   the pending entries changelog:write turns into CHANGELOG.md and readme.txt's changelog
```

## Commands

```sh
composer packages-install    # dependencies, then php-scoper into vendor-prefixed/
composer test:unit
composer test:integration    # starts .wp-env.tests.json, then runs test:integration:run, which builds the blocks, scripts and styles first
composer test:integration:multisite  # the same on .wp-env.multisite.json, for the multisite group the default run skips
composer test:integration:redis  # the same on .wp-env.redis.json, behind its persistent object cache; :sqlite likewise
composer test:integration:mutation  # changes the code step by step and reports the changes no test notices; test:unit:mutation likewise
composer quality-check       # manifest and changelog validation, PHPCS (both profiles), PHPStan (both profiles), Unit and Integration
composer changelog:add       # stages an entry in changelog/, which the release step in the monorepo's CONTRIBUTING.md writes
npm run setup                # both installs, the build, then the development site
npm run build                # the blocks, and the scripts and styles in assets/src/, through the local wp-scripts; npm run start watches them in a POSIX shell
npm run lint                 # lint:scripts (ESLint), lint:styles (Stylelint) and lint:types (tsc)
npm run test:e2e             # Playwright on .wp-env.tests.json, starting it if needed; the blocks, scripts and styles must be built
npm run quality-check:all    # composer quality-check, then npm run lint and npm run test:e2e
```

The Integration scripts set `CI=1`, which keeps wp-env's progress spinner out of their output. Run wp-scripts only through the npm scripts or `node_modules/.bin/wp-scripts`: `npx wp-scripts` can install an unrelated package of that name.

## Environments

- `.wp-env.json`: development, as `local`, on port 8840, behind `npm run setup` and `wp-env:*`. The framework rethrows boot and migration failures there.
- `.wp-env.tests.json`: Integration and end to end, as `production`, on port 8841, behind `wp-env:tests:*`, `composer test:integration` and `npm run test:e2e`. The end-to-end suite deactivates and reactivates WooCommerce there.
- `.wp-env.multisite.json`: a network with WooCommerce and the plugin network-activated, as `production`, on port 8842, behind `wp-env:multisite:*` and `composer test:integration:multisite`, for the Integration suite's `multisite` group.
- `.wp-env.redis.json`: the tests site behind the Redis Object Cache plugin's drop-in, on a Redis server its `afterStart` script starts on port 8845, as `production`, on port 8843, behind `wp-env:redis:*` and `composer test:integration:redis`.
- `.wp-env.sqlite.json`: the tests site behind the SQLite Object Cache plugin's drop-in, as `production`, on port 8844, behind `wp-env:sqlite:*` and `composer test:integration:sqlite`.

Each runs the PHP its file's `phpVersion` names, with WooCommerce from `vendor/` and its order tables on, and every site but the network with Linked Orders from `vendor/` too.

## Conventions

1. **Placement and surface.** The global namespace holds only the plugin's contract, each global `@api`, which `GlobalsTest` checks, and tested: the entry's `TIPARNA_QRWC_FILE`, the functions and constants `functions.php` and `includes/` declare, among them the accessor, whose composition root is internal, and `Tiparna_QRWC_Quote` in `models/`. `functions.php` and `includes/` hold functions and constants only. The globals load before the boot, so they stay defined whether or not it succeeds, and until it has, the `src/` code an `@api` function calls reaches nothing the boot checks, such as WooCommerce, and does something neutral in its place. Integrators touch only those globals, the plugin's hooks and WordPress's and WooCommerce's APIs on the contract's literal names, never `src/` or `Safeguards.php`. A symbol enters without a named caller when its signature holds only scalars, WordPress and WooCommerce types and the plugin's models, and when it:

   - exposes a noun or verb the plugin's screens give an admin, a decision the plugin makes, an event when it changes its data, or the inverse of an operation it exposes;
   - guards what the literal's direct use would skip, such as a lock, a per-site key, a list's read-modify-write or paired keys;
   - runs the implementation the plugin's own code runs, an exception taking the owner's ruling.

   The surface keeps one model per noun, a new capability of a concept being a method on its model; puts an open set of interchangeable behaviors behind one `models/` interface with register, get-one and get-all functions, never a function per variant; gives a setting no reader, exposing the decision it feeds instead; fires an action for each change to the plugin's data; and admits nothing lock-bound or php-scoper-typed.

   Every other symbol is a member of a final class in `src/` named for its concept, `protected` wherever only its class uses it: the composition root, which holds the footprint, a component, `Options`, `Migrations` or another class that registers no hooks. No namespace or folder is named "Internal". Container definitions are composition and stay in `Plugin::get_definitions()`; a component takes the plugin's identity, or a service such as `Assets`, by constructor.
2. **Request context.** `is_admin()` is false on REST requests and true in admin-ajax ones, so an admin-only feature decides the request context in its callbacks, never in `should_load()`.
3. **Add-ons.** An add-on extends a base plugin only through the base plugin's contract. It reads a template-built base plugin's slug, name and version through that plugin's `{prefix}_get_plugin_*()` getters, reaches its data through its functions, such as this plugin's `tiparna_qrwc_get_quote()`, and otherwise reads its options through `get_option()` on their contract names. It calls the base plugin's functions no earlier than `plugins_loaded`, or than the hook a function's docblock names, since the add-on may load first, and behind `function_exists()`, since a base plugin below its floors or with a partial build may stay active without defining them, and registers its extensions on the base plugin's `{root}/boot/succeeded`, which fires only once that plugin has booted, adding that callback before `plugins_loaded` reaches priority 15, where the base plugin boots, such as from its main file.
4. **Request reads.** An integer or boolean is read as `filter_var( wp_unslash( $_POST['key'] ?? '' ), FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE ) ?? $default` (`FILTER_VALIDATE_BOOL` for a boolean, where an absent key reads false, as an unchecked checkbox posts nothing), and a string through an `is_string()` guard and the field's sanitizer; never `filter_input()`, the `default` filter option or a cast on request input.
5. **Options and data.** Each setting is one autoloaded option, listed in `Options::SETTINGS` under the type it reads as, with its default in stored form, which the seeding step stores after the copy of v1's settings, a release that adds settings seeds again, and its field takes from `Options::prepare_field()`. The pages for quotes and requests, the texts customers read, such as the button's, and the lists of product groups have readers of their own instead, since a page has no default, a text's follows the site's language and there is a list for each taxonomy of products, and `AccountPages` reads the addresses of its pages, which WooCommerce names. Outside the safeguards and the migration steps, the other settings are read only through `Options`. Everything stored lives under `tiparna_qrwc_`, or `_tiparna_qrwc_` for hidden meta, but for the settings of the plugin's emails and account pages, whose names WooCommerce forms, and the quote's own data, which keeps v1's names: its five dates, `_conditions` and `_accepted_order_id` on the quote, and `_origin_quote_id` on the order made from it. A migration step can copy a setting before the release that reads it. The footprint names the product fields one by one and leaves out the names the framework stores and schedules under, which it adds itself.
6. **Order storage.** Order code goes through WC CRUD, `get_edit_order_url()` and WooCommerce's screen ids and list hooks, never the posts table, but for the check in `Transaction::end()`, which has to read past every cache, and every Integration row whose outcome the order storage can change runs on all four storages through `OrderStorageTrait`: posts and the order tables, each with the sync on and off. Rows that check only the order of hooks, or a stand-in plugin, use one.
7. **Quotes.** A quote's status changes only through `Tiparna_QRWC_Quote`, whose `set_status()` holds the rules and `update_status()` answers whether the quote took the status, and each stored change but the trash's fires `quote_requests_for_woocommerce/quote/status_changed`. `set_props()` writes the status without the rules, so no code but WooCommerce's passes it one. The quotes' statuses join WooCommerce's own where it lists the quotes, in the editor's status field and while a quote leaves the trash, alone; everything else, such as an AJAX request, names them through `OrderType::get_statuses()`.
8. **Answers and access.** A quote is accepted only through `Answering`, which the functions in `includes/answers.php` run: it takes WooCommerce's lock on the quote, reads the quote again under it, and stores the order and the quote together or not at all. A listener that needs both stored, such as an email, runs on `quote_requests_for_woocommerce/order_from_quote/created`, never on a status hook, which fires inside the transaction. Who may see or answer a quote is `Permissions::get_access()`'s to say, for each page and form alike, and code that shows an amount to a customer asks the quote's `has_offer()` first. An answer from a page needs its nonce, the hash of the offer as the page was made and, unless the quote's own account sends it, the quote's key. A way by which WooCommerce opens an order to its customer opens a quote too until `Permissions` closes it, so a new WooCommerce floor is checked for new ones. An email that shows the offer goes out at once through `QuoteEmails::send()`, as the quote was saved, and one that tells of an answer through `woocommerce_email_actions`, which a shop can defer. Neither a sending nor a PDF that fails may stop what the quote does.
9. **Safeguards.** `Safeguards.php` holds the safeguards `docs/ARCHITECTURE.md` describes: what the shop sells only by quote cannot be bought, and a price it hides reaches no visitor. They ask for a product's own choice first, then for the shop's, and read both from the database themselves. Only `quote_requests_for_woocommerce/price/should_hide` relaxes one, after the boot. Code of the plugin that needs WooCommerce to sell such a product, or to work with its price, calls `RequestRules::lift_for()` or `Safeguards::lift()` and `Safeguards::restore()` in a `finally`, for as few lines as it can, with prices only where it makes a quote or serves staff; a bundle or composite is read again under a lift through `RequestRules::read_again()`, since it keeps its first answers. A new safeguard follows the template's safeguard recipe: `register()` hooks it as a static closure, which no code can remove by name. The entry requires the class by path before the build check, so it parses on PHP 7.4 and calls only WordPress APIs present at the oldest WordPress the bootstrap package runs on, or guards them, which `phpstan.safeguards.neon` checks.
10. **Migrations.** The steps are append-only: a step converges from any partial state, verifies its writes and throws when one fails, apart from the seeding step, whose defaults every reader falls back to, and the two that make a page, which a shop can also make itself. A step names each stored name it touches, such as an option or meta key or a scheduled hook, and each default as a literal and reads stored rows directly, never through `Options` or a constant another class declares, so a later rename leaves what it does as it shipped; the seeding step alone reads `Options::get_defaults()`.
11. **WordPress floor.** The plugin calls only APIs its `Requires at least` has, PHP's and JavaScript's alike: PHPStan's wp-compat reads the floor from that header, and CI runs the end-to-end suite on the floor's WordPress, which supplies the `@wordpress/*` scripts at runtime.
12. **Requests.** What a customer wants a quote for lies in their session, beside their own cart, and `RequestList::open()` loads it into a `RequestCart`. Code works on it between `RequestList::open()` and `close()`, the second in a `finally`, because the request stands in the place of `WC()->cart` in between, and only the page for requests shows it, since any other can come from a cache. Whether a product can be requested is `RequestRules::can_request_product()`'s to say, for the button, each time the request is read and the sending alike. A POST that changes or sends a request names one of the two buttons `RequestLock` looks for, so that presses at the same moment wait for each other. Whatever a stranger can have stored or sent has a limit in `WC_Rate_Limiter`: a request from one connection, and an email for its address, by `QuoteEmails::send_to_visitor()`.

## Contract

The plugin's contract is the elements tagged `@api`, the hooks it fires and the names it stores, checks or documents: its order type and statuses, its option and meta names, the order action that creates a quote, the admin actions that accept one and send it again, the names of its blocks, the ids of its emails, its template files with their variables, v1's shortcode, and the constants a site defines, `TIPARNA_QRWC_DEBUG` and `TIPARNA_QRWC_REMOVE_ALL_DATA`. Each stored or checked name is written whole on the `src/` class that owns it, a setting's option in `Options::SETTINGS` and any other name as a constant, never as a global constant or an enum, and its literal is the contract. Breaking the contract ships as the next major. Every other function, constant and class, `src/` included, is internal and changes in any release. A release that renames, moves or removes a public method registered on a hook, or changes that hook or its priority, says so in its changelog, since a site may have unhooked it.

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

- Every PHP file opens with `<?php declare( strict_types=1 );`, uses `array()`, `final` classes but for `AbstractQuoteEmail`, `protected` over `private` and `#[\Override]` on overrides, and groups class members in `// region NAME` blocks outside `tests/`.
- Docblocks open with one third-person sentence naming the role, such as "Returns …", plus a second paragraph only for a non-obvious why; property and constant docblocks open with "The …", constructors read "Constructor.", overrides read `{@inheritDoc}`. Every other function docblock ends with `@return`, `@return  void` included; tag values align at column 10, each `@param` stays on one line, and `@throws` reads "Thrown when …". Every public `do_action()` and `apply_filters()` carries a hook docblock.
- A hook the plugin fires is named `quote_requests_for_woocommerce/area/name`, its root the slug with underscores for its dashes, as the framework roots its own, with `/` between levels and `_` between words, and its last level says what kind of hook it is: a past participle for an event (`quote_requests_for_woocommerce/quote/status_changed`), `before_` or `after_` for a position, an imperative for a scheduled hook, a predicate (`is_`, `has_`, `can_`, `should_`) for a boolean filter (`quote_requests_for_woocommerce/quote/can_change_status`), and the noun of the value for any other filter, plural for a list (`quote_requests_for_woocommerce/quote/statuses`).
- An element v1 had keeps v1's `@since`, and its `@version` names the release that last changed it.
- Inline comments state a non-obvious why in one capitalized sentence, and every file describes the present, never the change; a `phpcs:ignore` names its sniff and gives a reason.
- `src/` has a folder per area of the plugin: `Quotes/` for what a quote is and who may do what with it, `Requests/` for the requests customers make on the website, `Admin/` for the staff's screens, `Customer/` for what customers see and send, `Orders/` for the order an accepted quote becomes, `Emails/` and `Pdf/` for what goes out, and `Integrations/` with a class per companion plugin or payment gateway. The template's anatomy, `Plugin`, `Options`, `Migrations` and `Settings`, sits at the root. A class goes where its reader would look for it, a feature that belongs to none of the areas gets a folder of its own, and the tests of `tests/Integration/` lie in the same folders. Folder names are PascalCase nouns, never a bare verb, so a folder says what it holds.
- Markdown keeps one line per paragraph, sentence-case headings and an impersonal, present-tense voice.
- Commit subjects are capitalized imperatives of 72 characters or fewer, with no `type(scope):` prefix and no trailing period. The body says what was wrong and why before what changed, and an agent-assisted commit ends with `Assisted-by: <agent>:<model-id>`, never `Co-Authored-By`.

## Limitations

- Integration and end to end share the tests site, so a row that changes shared data in a separate process restores it there, or flushes the parent's object cache in `#[AfterClass]`, and an end-to-end spec sets its own preconditions, since either suite may run first.
- The end-to-end suite runs on the order tables only, as the tests site stores orders; the Integration rows cover the posts storage.
