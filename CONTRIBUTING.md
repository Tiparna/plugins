# Contributing

Changes land here, in pull requests against `trunk`. The plugin mirrors are read-only copies that the split rewrites, so they take neither issues nor pull requests.

## Before opening a pull request

From the directory of each plugin the change touches, install the dependencies on the PHP, Node and npm versions its README lists, then run the local equivalents of the CI checks:

```sh
npm run setup
npx playwright install chromium
npm run quality-check:all
composer test:integration:multisite
composer test:integration:redis
composer test:integration:sqlite
npm run audit
```

When the change crosses plugins or touches the root, run the root's checks too, which include every plugin's `quality-check:all`:

```sh
npm run setup
npx playwright install chromium
npm run quality-check:all
composer test:integration:multisite
npm run audit
```

When it touches a workflow, lint the root's and the plugins' together, from the root:

```sh
actionlint .github/workflows/*.yml plugins/*/.github/workflows/*.yml
zizmor .github/ plugins/*/.github/
```

## Changelog entries

Each user-visible change to a plugin adds one fragment, from that plugin's directory; the monorepo's own changes are recorded in its history and pull requests:

```sh
composer changelog:add
```

CI validates the fragments with `composer changelog:validate` in every plugin.

## Releases

A plugin's release commit, made from its directory, writes the fragments into a new version block of its `CHANGELOG.md`, whose version the fragments' significance sets, and copies the changelog into `readme.txt`:

```sh
composer changelog:write
```

A plugin's first release from this repository dates the `2.0.0 - unreleased` block it starts with, adding the fragments to it, since a plain write would put a new version above it. Composer hands the arguments after `--` to both commands of `changelog:write`, so that release runs them apart:

```sh
vendor/bin/changelogger write --amend
vendor/bin/pronamic-changelog-md-to-wordpress-plugin-readme-txt
```

A prerelease names its version, so it runs them apart too, with `--use-version=<version>` for the first.

The release commit also sets the main file's `Version:` header and `readme.txt`'s `Stable tag:` to that version, because the release refuses a tag that either differs from. A prerelease leaves the `Stable tag:` at the last stable release. In a plugin with blocks, the release commit sets each `blocks/src/*/block.json`'s `version` too, which the Unit suite holds to the header.

Land the release commit on trunk. The split pushes it to the plugin's mirror, and the release publishes only a mirror commit whose Quality and Tests runs passed, so wait for those; Release Rehearsal has already built and tested the release on the pull request. Then sign a tag on the commit here and push it:

```sh
git tag -s <slug>/v<version> -m <slug>/v<version>
git push origin <slug>/v<version>
```

## npm overrides

Dependabot does not maintain the npm `overrides` in the `package.json` of the root and of each plugin, which hold the same list. Each lifts a package past a parent whose range keeps out a security fix, and the plugins' `NpmOverridesTest` fails naming one that is no longer needed.

## Filing changes

- Keep one concern per pull request.
- Follow the code, documentation and commit conventions in [AGENTS.md](AGENTS.md) and in the changed plugin's own.
