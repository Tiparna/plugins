# Tests

This document describes the plugin's three test suites and how CI runs them; `AGENTS.md` lists the commands, the sites the suites run on and the rules a test follows.

## Suites

| Suite | Where | Runs on |
| --- | --- | --- |
| Unit | `tests/Unit/` | PHP alone, without WordPress |
| Integration | `tests/Integration/` | the tests site, with WordPress, WooCommerce, Groups and order tables loaded, the multisite site, without Groups, for its `multisite` group, and the Redis and SQLite sites, behind a persistent object cache; the Groups rows run in the `groups` group against Groups itself, and the Memberships rows in the `wc-memberships` group against a double of Memberships |
| End to end | `tests/EndToEnd/` | the tests site, in a browser through Playwright |

PHPUnit runs both PHP suites in random order, so each row sets up what it needs and restores what it changes; its cache lives in `tests/.cache/phpunit/`, and Playwright's output in `tests/.cache/artifacts/`.

## Mutation testing

Mutation testing changes the plugin's code one small step at a time and reports the changes that no test notices. It runs on a developer's computer only: no workflow calls it, and it has no score floor. Whoever runs it on a branch goes through the mutants that escaped: a real gap gets a test, and a harmless mutant stays escaped and unlisted.

Both runs need a coverage driver, which the tests site's `cli` container has once the site starts with Xdebug's coverage mode. The Integration run starts the site that way itself:

```sh
composer test:integration:mutation
```

It runs mutants side by side, each process on its own copy of the site's database, because the rows share site-wide data. `infection.integration.json` hands the first run's mail to `true`, since Infection stops that run once anything writes to its error output, as the container's mailer does. The Unit run needs only PHP with a driver, such as pcov:

```sh
composer test:unit:mutation
```

On a computer without a driver, the Unit run works in the same container:

```sh
npm run wp-env:tests:start -- --xdebug=coverage
node_modules/.bin/wp-env --config .wp-env.tests.json run cli --env-cwd=wp-content/plugins/locked-payment-methods-for-woocommerce composer test:unit:mutation
```

Four limits apply when reading a report:

- A mutant can escape one suite and be caught by the other, so a gap is a mutant that neither suite catches.
- Infection changes only the lines that PHPUnit's own process runs, so the report is silent on the entry file and on code that the rows reach through a request of their own alone.
- The plugin boots before the first row, and Infection tries a mutant only on the rows that run its line, so a mutant in the boot can escape although a row catches it.
- The Integration run leaves out the groups `multisite` and `changes-files`. The second holds each row that changes the plugin's files, which the processes share, so a new such row joins it.

Before writing a test for a gap, make the change by hand and run both suites.

## Continuous integration

These are the mirror's workflows, which run after the split, and the monorepo runs its own lanes on every pull request.

- **Tests** runs Unit once, and Integration, its `multisite` group and the end-to-end suite once per WordPress branch, from the entry file's `Requires at least` up to the newest release, which WordPress's version API lists, so a new release joins without an edit. It runs Integration again behind Redis and behind SQLite on the newest WordPress, and Unit and Integration again on the newest PHP.
- **Tests (nightly)** runs Integration, its `multisite` group and the end-to-end suite on WordPress trunk every day, outside pull requests.
- **Release** builds the zip on a tag, runs Plugin Check and the archive checks, then activates the zip on a site and runs the end-to-end suite against it; the monorepo's Release Rehearsal does the same on every pull request without publishing.
- **Quality** runs PHPCS, PHPStan, the PHP 7.4 parse of the entry file, `uninstall.php` and `Safeguards.php`, the script, style and type lints, the `block.json` schema, the `readme.txt` lint and the changelog fragments; the style and schema lanes find no files until the plugin ships styles or blocks.
