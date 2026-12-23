# Tests

This document describes the plugin's three test suites and how CI runs them; `AGENTS.md` lists the commands, the sites the suites run on and the rules a test follows.

## Suites

| Suite | Where | Runs on |
| --- | --- | --- |
| Unit | `tests/Unit/` | PHP alone, without WordPress |
| Integration | `tests/Integration/` | the tests site, with WordPress, WooCommerce, Groups and order tables loaded, the multisite site, without Groups, for its `multisite` group, and the Redis and SQLite sites, behind a persistent object cache; the Groups rows run in the `groups` group against Groups itself, and the Memberships rows in the `wc-memberships` group against a double of Memberships |
| End to end | `tests/EndToEnd/` | the tests site, in a browser through Playwright |

PHPUnit runs both PHP suites in random order, so each row sets up what it needs and restores what it changes; its cache lives in `tests/.cache/phpunit/`, and Playwright's output in `tests/.cache/artifacts/`.

## Continuous integration

These are the mirror's workflows, which run after the split, and the monorepo runs its own lanes on every pull request.

- **Tests** runs Unit once, and Integration, its `multisite` group and the end-to-end suite once per WordPress branch, from the entry file's `Requires at least` up to the newest release, which WordPress's version API lists, so a new release joins without an edit. It runs Integration again behind Redis and behind SQLite on the newest WordPress, and Unit and Integration again on the newest PHP.
- **Tests (nightly)** runs Integration, its `multisite` group and the end-to-end suite on WordPress trunk every day, outside pull requests.
- **Release** builds the zip on a tag, runs Plugin Check and the archive checks, then activates the zip on a site and runs the end-to-end suite against it; the monorepo's Release Rehearsal does the same on every pull request without publishing.
- **Quality** runs PHPCS, PHPStan, the PHP 7.4 parse of the entry file, `uninstall.php` and `Safeguards.php`, the script, style and type lints, the `block.json` schema, the `readme.txt` lint and the changelog fragments; the style and schema lanes find no files until the plugin ships styles or blocks.
