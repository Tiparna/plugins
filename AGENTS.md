# plugins

The monorepo of the Tiparna v2 WordPress plugins, each built on the framework packages from the plugin template. Every directory under `plugins/` is a complete plugin repository, split to its own read-only mirror once a change to it reaches `trunk`, where the plugin's own CI runs and its releases are made. Composer `tiparna/plugins`, GPL-3.0-or-later. Each plugin's `AGENTS.md` covers its code; this file covers the monorepo.

## Layout

```
plugins/
├── plugins/
│   ├── linked-orders-for-woocommerce/    Linked Orders for WooCommerce
│   ├── internal-comments/                Internal Comments
│   ├── locked-payment-methods-for-woocommerce/    Locked Payment Methods for WooCommerce
│   └── quote-requests-for-woocommerce/    Quote Requests for WooCommerce
├── tests/
│   └── EndToEnd/                         the shared environment's checks: every plugin is active and boots, and the plugins work side by side
├── .github/workflows/
│   ├── plugins.yml                       lists the plugins, their mirrors, readmes and pre-floor files for the other workflows, checks a release tag names one, and lists each one's WordPress versions for Tests
│   ├── quality.yml, tests.yml, tests-nightly.yml, audit.yml    the plugins' own lanes, once per plugin; Quality's script lint and the audit also over the root, and Tests and the nightly also over the shared and multisite environments
│   ├── codeql.yml, workflow-checks.yml   the template's, workflow-checks.yml also linting each plugin's workflows
│   ├── release-rehearsal.yml             rehearses each plugin's release, from build to the built-artifact test, on pull requests and trunk, publishing nothing
│   └── split-plugins.yml                 splits each plugin to the mirror its composer.json name gives, and forwards each release tag to it
├── .wp-env.multisite.json                the multisite environment: a network with every plugin and WooCommerce network-activated, as production
├── .wp-env.tests.json                    the shared environment: every plugin and WooCommerce from vendor/, as production
├── composer.json                         WooCommerce for the shared environments, their Integration runs and the plugins:* fan-outs
└── package.json                          wp-env, Playwright and the shared spec's lint, and the plugins:* fan-outs
```

## Commands

```sh
npm run setup                     # every install, then every plugin's build
composer plugins:quality-check    # each plugin's quality-check, in its own environments
composer test:integration         # starts the shared environment and runs each plugin's Integration suite in it
composer test:integration:multisite  # starts the multisite environment and runs each plugin's multisite group in it
npm run test:e2e                  # the shared environment's checks
npm run plugins:test:e2e          # each plugin's end-to-end suite, in its own environment
npm run lint:all                  # the shared spec's checks, then every plugin's PHP, script, style and type checks
npm run quality-check:all         # every check above but test:integration:multisite, the shared ones first
actionlint .github/workflows/*.yml plugins/*/.github/workflows/*.yml && zizmor .github/ plugins/*/.github/
```

The Integration scripts set `CI=1`, which keeps wp-env's progress spinner out of their output.

## Conventions

1. **Plugins.** A plugin starts from the plugin template's trunk through the template's fill-in script, run in a clone of the template, and its directory keeps the template's tooling, docs and workflows but for `CONTRIBUTING.md`, `docs/recipes.md`, the pull-request and issue templates, `.github/dependabot.yml`, `.github/release.yml` and the fill-in's workflow and script: its mirror is a public repository users land on, while contributions, issues and dependency updates belong here. Its `composer.json` name is its mirror, `tiparna/<slug>`.
2. **Root lanes.** The root's workflows find the plugins through `plugins.yml`, so a plugin joins every lane without a workflow edit. The `plugins:*` fan-outs, the shared and multisite environments' mappings and activation, `test:integration:run`, `test:integration:multisite:run`, the shared spec's boot row, the README table, the layout tree above and both issue forms name each plugin.
3. **Ports.** No two wp-env environments share a port: the shared environment takes 8820 and the root's multisite environment 8821, the first three plugins take their development and tests pairs from 8822 to 8827, their multisite ports from 8828 to 8830 and their Redis, SQLite and Redis server ports from 8831 to 8839, Quote Requests takes 8840 to 8845, and a new plugin takes the next free six, from 8846, in the template's order: development, tests, multisite, Redis, SQLite and the Redis server.
4. **v1 successors.** A plugin released before v2 keeps its wordpress.org slug, text domain and main file name, and starts at 2.0.0. Its options, meta keys and capabilities take the `tiparna_` names through migration steps that preserve the data and each role's permissions. v1's functions, constants and model classes stay, deprecated, in `includes/deprecated.php` until the next major, except those that exposed v1's framework or Freemius, or that only a paid build had. Each v1 hook with a v2 counterpart fires, deprecated, before it, unless the plugin's `AGENTS.md` names an exception. The changelog lists every removal, and the Upgrade Notice names the ones a site owner acts on.
5. **Releases.** A release tag reaches the mirror never force-pushed, and the mirror holds the `wp-org-release` environment where the plugin is on wordpress.org. `CONTRIBUTING.md` holds the release step.

## Tests

Each plugin's `AGENTS.md` states its test rules, the template's, which the shared spec follows too. The spec covers only what needs the plugins side by side, and it leaves the shared site's options and content as it found them.

## Style

Each plugin's `AGENTS.md` states its code style, the template's. Markdown keeps one line per paragraph, sentence-case headings and an impersonal, present-tense voice. Commit subjects are capitalized imperatives of 72 characters or fewer, with no `type(scope):` prefix and no trailing period; the body says what was wrong and why before what changed, and an agent-assisted commit ends with `Assisted-by: <agent>:<model-id>`, never `Co-Authored-By`.

## Limitations

- CI runs twice per change: the root's lanes on the pull request, and the mirror's own after the split.
- Each plugin's Integration suite runs twice: in the plugin's own environments and in the shared one, which leaves out the rows of a plugin the shared environment does not install, such as Locked Payment Methods' Groups group.
