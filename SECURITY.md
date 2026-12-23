# Security policy

## Reporting a vulnerability

Report it privately through [GitHub's security advisory form](https://github.com/tiparna/plugins/security/advisories/new), never in a public issue. The first response comes within 7 days, and the advisory credits the reporter once a fix is released, unless they ask to stay anonymous.

## Supported versions

For each plugin, only the latest 2.x release receives security fixes. 1.x receives none.

## Scope

In scope: every plugin under `plugins/`, its prefixing configuration and its workflows, and the monorepo's own workflows.

Out of scope, reported upstream instead:
- the framework packages, to `tiparna/framework`;
- WordPress, WooCommerce and the other Composer and npm dependencies, to their projects.
