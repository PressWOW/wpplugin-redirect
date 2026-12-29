# Testing

Use Node 26, pnpm 12.30.1 and PHP 8.5. Install dependencies with `composer install` and `pnpm install --frozen-lockfile`. Run `./bin/check --full --no-cache` for all three tiers and `./bin/sync-public --check` to verify the public export.

## Focused checks

| Scope | Commands |
| --- | --- |
| PHP validation, registry, syntax, PHPStan and PHPCS | `composer qa` |
| PHP unit tests in `qa/phpunittests` | `composer test:unit` |
| ESLint, Stylelint and Jest | `pnpm run lint`, `pnpm run test:js` |
| Node dependency audits | `pnpm run audit:prod`, `pnpm run audit:dev` |
| WordPress integration in `tests/phpunit` | `composer test:integration` |
| Playwright in `tests/e2e` | `pnpm run test:e2e` |
| PHP coverage | `composer coverage:php` |

`composer test` runs both PHP suites. `pnpm run test` runs Jest. The release gates are `composer release:gate` and `pnpm run release:gate`. Redirect ships static assets, so `pnpm run build` has no compilation step.

## WordPress and browser fixtures

Development uses port 8928 and tests use 8929. Serialize standalone Docker runs with the workspace lock, for example `~/projects/presswow/plugins/scripts/with-wp-env-lock pnpm run test:e2e`. Stop a leftover test environment with `pnpm run wp-env:test:stop`.

Only `.wp-env.test.json` maps `tests/e2e/mu-plugins/` into WordPress. Its `pwredir-e2e-reset.php` exposes `POST /pwredir-test/v1/reset` to users with `manage_options`. The endpoint deletes redirect and fixture data, resets settings and can seed redirects or 404 logs. Use it only in the disposable test environment.

Import `test`, `expect` and `resetRedirectState` from `tests/e2e/helpers/test-fixture.js`. The shared fixture checks for `pageerror`, failed asset and API requests, asset HTTP errors and server errors. Test HTTPS policy in PHP integration because the browser fixture serves HTTP.

## Coverage ownership

- `Plugin_Boot_Smoke_Test` checks entry constants, hook registration and the uninstall guard. The workspace's `scripts/tests/plugin-kernel-test.php` covers generated kernel and `Console_Update_Client` behavior.
- `Generated_Registry_Test` checks the seven manifests, generated registry and loadable classes. `composer registry:check` runs it alone.
- `PluginCompositionIntegrationTest` covers initialization and capability checks before nonce verification. `TrailingSegmentRedirectIntegrationTest` covers 404 path repair. The redirect query, wildcard and Apache suites cover matching order, cache invalidation and rule generation.
