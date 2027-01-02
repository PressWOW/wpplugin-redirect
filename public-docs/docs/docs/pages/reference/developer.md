---
# docs-prior-knowledge: WordPress developer or agent familiar with PHP, REST API, and WordPress Abilities API.
# docs-task: Integrate with PressWOW Redirect programmatically using Abilities API, REST API, PHP hooks, constants, and public identifiers.
# docs-goal: Call abilities and REST endpoints accurately, hook into feature deactivation or core filters safely, and configure optional PressWOW Console updates.
# docs-scope: WordPress Abilities API (presswow-redirect category and all 4 abilities with schemas, capabilities, prerequisites, and error codes), REST API (GET /wp-json/pwredir/v1/post-search), PHP hooks (pwredir_feature_deactivated, pwredir_404_cleanup, core filter interactions, no public write API note), WP-CLI behavior note, wp-config.php constants (PWREDIR_*, optional PW_CONSOLE_USER and PW_CONSOLE_LICENSE), public identifiers (post type, taxonomy, review status, meta keys, options, 404 table columns), and uninstall cleanup summary.
# docs-out-of-scope: Internal PHP class methods under src/, UI tutorials (link to Guides), or internal build and test tooling.
title: Developer reference
order: 20
seo:
  description: Developer reference for PressWOW Redirect covering WordPress Abilities API, REST API, PHP hooks, wp-config.php constants, and public database identifiers.
---

PressWOW Redirect exposes read-only WordPress Abilities, a REST post-search endpoint, PHP hooks, `wp-config.php` constants, and WordPress storage identifiers. Internal PHP classes in the plugin are not part of the public API and can change between releases. When you integrate with PressWOW Redirect, treat every feature as optional. For WordPress Admin configuration and UI workflows, see the [Guides](../guides/index.md) and [Features](./features/index.md) documentation.

## WordPress Abilities API

PressWOW Redirect registers four read-only abilities under the `presswow-redirect` ability category.

The category uses the following registration metadata:

- **Category slug:** `presswow-redirect`
- **Label:** `PressWOW Redirect`
- **Description:** `Read-only redirect rules, URL match diagnostics, and 404 log queries.`

All four abilities share the following contract:

- **Annotations:** Each ability sets `readonly: true`, `destructive: false`, and `idempotent: true`.
- **Visibility and REST exposure:** Each ability sets `public: true` and `show_in_rest: true`.
- **Required capability:** Callers must have the `manage_options` capability.
- **Input validation:** Each input schema sets `additionalProperties: false`.
- **Feature gating:** Each ability registers during `wp_abilities_api_init` only when its prerequisite feature is active. If a prerequisite becomes inactive after registration, executing the ability returns a `WP_Error` with code `pwredir_feature_inactive` and HTTP status `400`.

This table summarizes all four registered abilities and their activation prerequisites.

| Ability slug | Label | Active prerequisite |
| --- | --- | --- |
| `presswow-redirect/list-features` | List Redirect Features | Always registered while the plugin is active |
| `presswow-redirect/list-redirects` | List Redirects | `manual-redirects` or `auto-redirects` |
| `presswow-redirect/test-url` | Test Redirect Path | `manual-redirects` or `auto-redirects` |
| `presswow-redirect/list-404-logs` | List 404 Logs | `404-log` |

### `presswow-redirect/list-features`

Lists all configured PressWOW Redirect features, their active states, and whether WordPress core random content redirects are enabled. This ability always registers while PressWOW Redirect is active.

This ability uses this input schema and error behavior:

- **Input schema:** Empty object `{}` (default `{}`).
- **Errors:** Standard WordPress capability errors when the caller lacks `manage_options`.

Each response returns these required output properties:

| Property | Type | Description |
| --- | --- | --- |
| `features` | `array` of objects | Configured PressWOW Redirect features. Each item contains `slug` (`string`), `name` (`string`), `description` (`string`), and `active` (`boolean`). |
| `total` | `integer` | Total number of features returned in `features`. |
| `random_content_redirect_enabled` | `boolean` | `true` when WordPress core random content redirects are enabled (as reported by `wp_is_random_content_redirect_enabled()`); otherwise `false`. |

### `presswow-redirect/list-redirects`

Returns stored published or review-queued redirects. This ability registers when either `manual-redirects` or `auto-redirects` is active.

Input properties are optional, and the input object defaults to `{}`:

| Property | Type | Required | Constraints and default | Description |
| --- | --- | --- | --- | --- |
| `status` | `string` | No | Enum `publish` or `pwredir_review`; default `publish` | Redirect post status to list. |
| `limit` | `integer` | No | Minimum `1`, maximum `200`; default `50` | Maximum number of redirects to return. |

Every response contains these required output properties:

| Property | Type | Description |
| --- | --- | --- |
| `items` | `array` of objects | Stored redirect entries. Each item contains `id` (`integer`), `source` (`string`), `target` (`string`), `code` (`integer`, defaults to `301`), `status` (`string`, `publish` or `pwredir_review`), and `auto` (`boolean`, `true` for auto-created redirects and `false` for manual redirects). Published rules appear in rule evaluation order (exact rules first, then wildcards by descending literal character count, then ascending post ID). `pwredir_review` rules appear in ascending post ID order. |
| `total` | `integer` | Count of returned items in `items` after applying `limit`. This value does not count additional matching rows omitted by `limit`. |

If neither `manual-redirects` nor `auto-redirects` is active at execution time, this ability returns a `WP_Error` with code `pwredir_feature_inactive` (HTTP `400`).

### `presswow-redirect/test-url`

Evaluates which published redirect rule matches a given relative URL path, whether the path is protected, and whether it shadows an active WordPress `/random/` endpoint. This ability registers when either `manual-redirects` or `auto-redirects` is active.

This ability accepts one required input property:

| Property | Type | Required | Constraints | Description |
| --- | --- | --- | --- | --- |
| `path` | `string` | Yes | `minLength: 1` | Relative URL path to test, such as `/old-page`. PressWOW Redirect prepends a leading `/` to paths that omit one. |

Each evaluation returns these required output properties:

| Property | Type | Description |
| --- | --- | --- |
| `path` | `string` | Normalized path that the ability evaluates. |
| `matched` | `boolean` | `true` when a published redirect rule matches and the path is not protected; otherwise `false`. |
| `protected` | `boolean` | `true` when the path matches a protected WordPress core prefix (`/wp-login.php`, `/wp-admin`, or `/wp-includes`); otherwise `false`. |
| `shadows_random_redirect` | `boolean` | `true` when the path shadows an active WordPress `/random/` content redirect endpoint; otherwise `false`. |
| `redirect` | `object` or `null` | Matched redirect object containing `id` (`integer`), `source` (`string`), `target` (`string`), `code` (`integer`), and `auto` (`boolean`, `true` for auto-created redirects and `false` for manual redirects), or `null` when unmatched or protected. |

This ability returns these `WP_Error` codes:

- `pwredir_feature_inactive` (HTTP `400`): Neither `manual-redirects` nor `auto-redirects` is active.
- `pwredir_invalid_path` (HTTP `400`): The trimmed `path` value is empty.

### `presswow-redirect/list-404-logs`

Returns paginated 404 entries ordered newest first by `created_at`. This ability registers only when `404-log` is active.

Input properties are optional, and the input object defaults to `{}`:

| Property | Type | Required | Constraints and default | Description |
| --- | --- | --- | --- | --- |
| `page` | `integer` | No | Minimum `1`; default `1` | 1-based results page number. |
| `per_page` | `integer` | No | Minimum `1`, maximum `100`; default `20` | Maximum number of rows per page. |

Each response includes these required output properties:

| Property | Type | Description |
| --- | --- | --- |
| `items` | `array` of objects | Logged 404 entries for the requested page. Each item contains `id` (`integer`), `url` (`string`), `referrer` (`string`), `user_agent` (`string`), and `created_at` (`string`). |
| `total` | `integer` | Total number of rows stored across all pages in the 404 log table. Unlike `presswow-redirect/list-redirects`, this count reflects the full table rather than the current page slice. |

If `404-log` is not active at execution time, this ability returns a `WP_Error` with code `pwredir_feature_inactive` (HTTP `400`).

### Execute an ability in PHP

This PHP snippet looks up `presswow-redirect/test-url`, executes it against `/old-pricing`, and inspects the matched rule. Replace `/old-pricing` with the relative path you want to test.

```php
$ability = wp_get_ability( 'presswow-redirect/test-url' );

if ( $ability ) {
	$result = $ability->execute(
		array(
			'path' => '/old-pricing',
		)
	);

	if ( ! is_wp_error( $result ) && $result['matched'] ) {
		$target = $result['redirect']['target'];
		$code   = $result['redirect']['code'];
	}
}
```

## REST API

PressWOW Redirect registers one REST endpoint for searching published content by title and relevance. The route is available whenever PressWOW Redirect is active and uses this configuration:

- **Method and route:** `GET /wp-json/pwredir/v1/post-search`
- **Required capability:** `manage_options`
- **Authentication:** Logged-in WordPress session cookie with an `X-WP-Nonce` header (created by `wp_create_nonce( 'wp_rest' )`), or a WordPress Application Password over HTTPS

The endpoint accepts these query parameters:

| Parameter | Type | Required | Constraints and default | Description |
| --- | --- | --- | --- | --- |
| `q` | `string` | Yes | Minimum 2 characters after trimming | Search term sanitized with `sanitize_text_field()`. Matches published posts across all public post types ordered by relevance descending. |
| `per_page` | `integer` | No | `1` to `20`; default `10` | Maximum number of results to return. |

A `200 OK` response returns a JSON array of matching posts:

```json
[
  {
    "id": 42,
    "title": "Quarterly product update",
    "url": "/quarterly-product-update/",
    "post_type_label": "Post"
  }
]
```

Each object in the response array contains these fields:

- `id` (`integer`): WordPress post ID.
- `title` (`string`): Post title, or `(no title)` when the post title is empty.
- `url` (`string`): Relative permalink generated by `wp_make_link_relative()`.
- `post_type_label` (`string`): Singular label of the post type, falling back to the post type slug if unavailable.

The endpoint returns the following HTTP error status codes:

- `400 Bad Request`: `q` is missing or shorter than 2 trimmed characters, or `per_page` is outside `1` to `20`.
- `401 Unauthorized` or `403 Forbidden`: The request is unauthenticated or the authenticated user lacks `manage_options`.

## PHP hooks and extensibility

PressWOW Redirect provides one custom action hook, one scheduled WP-Cron hook, and documented interactions with WordPress core filters.

**Caution:** PressWOW Redirect does not provide a public PHP write API for creating or updating redirects. Direct database writes to `pwredir_redirect` posts or their meta keys bypass source validation, protected-path checks, conflict review, and `.htaccess` synchronization.

### `pwredir_feature_deactivated` action

Fires once for each feature slug removed when the `pwredir_active_features` option updates. The hook runs both when an administrator deactivates a feature under **Tools** > **Available Tools** and when code updates `pwredir_active_features` with `update_option()`.

The action uses this signature and parameter:

- **Signature:** `do_action( 'pwredir_feature_deactivated', string $slug )`
- **Parameter:** `$slug` (`string`), the deactivated feature slug, such as `404-log` or `manual-redirects`

This example hooks into `pwredir_feature_deactivated` to run custom cleanup when `404-log` deactivates. Replace the comment in the callback body with your cleanup logic.

```php
add_action(
	'pwredir_feature_deactivated',
	static function ( string $slug ): void {
		if ( '404-log' === $slug ) {
			// Run custom cleanup when 404 Log is deactivated.
		}
	}
);
```

### `pwredir_404_cleanup` scheduled hook

When **404 Log** is active, PressWOW Redirect schedules the `pwredir_404_cleanup` WP-Cron event on a `daily` recurrence. Each run reads `pwredir_404_log_retention_days` from `pwredir_feature_404_log_settings` (default `30`) and deletes rows older than that number of days from the 404 log table. When you set retention to `0`, the hook deletes no rows.

Deactivating `404-log` or deactivating or uninstalling the plugin clears `pwredir_404_cleanup` automatically.

### WordPress core filters

When active, individual features hook into or read these WordPress core filters:

| Core filter | Feature | Behavior |
| --- | --- | --- |
| `wp_enable_random_content_redirect` | **Disable Random Redirect** | Hooks `__return_false` at priority `999` to disable the WordPress 7.2 `/random/` endpoint. |
| `redirect_canonical` | **Attachment Redirect**, **Redirect Domain** | **Attachment Redirect** hooks at priority `10` and returns `false` on attachment pages (`is_attachment()`) to suppress core canonical attachment redirects. **Redirect Domain** hooks at `PHP_INT_MAX` to normalize canonical redirect URLs to the configured Site Address origin. |
| `wp_redirect` | **Redirect Domain** | Hooks at `PHP_INT_MAX` to normalize outgoing local redirect URLs to the configured Site Address origin. |
| `admin_url` | **404 Log** | Calls `admin_url()` so filters on the admin URL apply when excluding 404s whose `HTTP_REFERER` matches the same site’s WordPress Admin path, including subdirectory installs. |
| `secure_auth_redirect`, `auth_redirect_scheme` | **Redirect Domain** | Evaluates both filters alongside `force_ssl_admin()` and user `use_ssl` preferences so admin and login HTTPS policy takes precedence over an `http://` Site Address. |

## WP-CLI

PressWOW Redirect does not register custom WP-CLI commands.

Two features interact with core WP-CLI commands:

- **Auto Redirects** tracks permalink changes on published, publicly viewable posts saved through WP-CLI (such as `wp post update`), creating a `301` redirect and updating existing redirect chains.
- **Redirect Domain** skips WP-CLI requests (`WP_CLI` defined and truthy) so command-line operations do not trigger HTTP redirects.

## `wp-config.php` constants

PressWOW Redirect defines five plugin constants during bootstrap and reads two optional constants from `wp-config.php` for PressWOW Console updates.

Check `defined( 'PWREDIR_VERSION' )` before reading any `PWREDIR_*` constant from third-party code. PressWOW Redirect defines these plugin constants:

| Constant | Type | Purpose |
| --- | --- | --- |
| `PWREDIR_VERSION` | `string` | Installed plugin version (for example, `4.2.0`). |
| `PWREDIR_FILE` | `string` | Absolute file system path to `presswow-redirect.php`. |
| `PWREDIR_PATH` | `string` | Trailing-slashed absolute directory path to the plugin root. |
| `PWREDIR_URL` | `string` | Trailing-slashed URL to the plugin root. |
| `PWREDIR_BASENAME` | `string` | Plugin basename (`presswow-redirect/presswow-redirect.php`). |

### Optional PressWOW Console update constants

`PW_CONSOLE_USER` and `PW_CONSOLE_LICENSE` are optional constants in `wp-config.php`. You need them only if you want automated authenticated updates from `https://console.presswow.com` through the plugin’s `Update URI` header (`https://console.presswow.com/plugins/presswow-redirect`). This table describes both constants:

| Constant | Type | Purpose |
| --- | --- | --- |
| `PW_CONSOLE_USER` | `string` | PressWOW Console account identifier used for HTTP Basic authentication. |
| `PW_CONSOLE_LICENSE` | `string` | PressWOW Console license key paired with `PW_CONSOLE_USER`. |

Add both optional constants to `wp-config.php` as shown in this snippet, replacing `your-console-user` and `your-console-license` with your PressWOW Console credentials:

```php
define( 'PW_CONSOLE_USER', 'your-console-user' );
define( 'PW_CONSOLE_LICENSE', 'your-console-license' );
```

The updater reads both constants at request time without storing them in the database. Requests to `https://console.presswow.com` do not follow HTTP redirects, and the updater verifies each downloaded package against its expected SHA-256 digest before WordPress installs it.

## Public identifiers and storage

PressWOW Redirect stores redirect rules as a custom post type, feature settings in WordPress options, and 404 entries in a dedicated database table.

### Post type, taxonomy, and post status

PressWOW Redirect registers these WordPress content identifiers:

| Kind | Identifier | Registration condition and visibility |
| --- | --- | --- |
| Post type | `pwredir_redirect` | Registered when `manual-redirects` or `auto-redirects` is active. Non-public (`show_in_rest: false`), managed under **Tools** > **Redirects** with `manage_options`. |
| Taxonomy | `pwredir_category` | Registered when `manual-redirects` or `auto-redirects` is active. Hierarchical, non-public (`show_in_rest: false`), attached to `pwredir_redirect`. |
| Post status | `pwredir_review` | Registered on `init` with label **Review**. Non-public status used for redirects flagged by conflict detection. |

### Post meta keys

Each `pwredir_redirect` post stores its rule data in the following post meta keys.

| Meta key | Type / format | Description |
| --- | --- | --- |
| `_pwredir_source_path` | `string` | Relative source path starting with `/`. May contain `*` wildcards. |
| `_pwredir_target_url` | `string` | Relative path or absolute HTTP(S) target URL. |
| `_pwredir_http_code` | `integer` | HTTP status code (`301`, `302`, `307`, or `308`). Empty or unset values default to `301`. |
| `_pwredir_auto_created` | `string` | `'1'` when created by **Auto Redirects**; `'0'` for manual redirects. |
| `_pwredir_source_post_id` | `integer` | Post ID of the published post whose permalink change triggered an auto-created redirect. Stored only when greater than `0`. |

### WordPress options

PressWOW Redirect stores these public options in `{$wpdb->prefix}options`:

| Option name | Autoload | Structure and values |
| --- | --- | --- |
| `pwredir_active_features` | Yes | Indexed array of active feature slugs. Valid slugs: `manual-redirects`, `auto-redirects`, `404-log`, `trailing-segment-redirect`, `attachment-redirect`, `redirect-domain`, and `disable-random-redirect`. |
| `pwredir_feature_{slug}_settings` | No | Associative array of settings for each feature, where PressWOW Redirect replaces hyphens in `{slug}` with underscores. Saving preserves unknown keys and keeps autoload disabled. |

Two features define settings keys under `pwredir_feature_{slug}_settings`:

- `pwredir_feature_auto_redirects_settings` stores `pwredir_auto_redirect_category` (`integer`, a `pwredir_category` term ID or `0` when no category is assigned).
- `pwredir_feature_404_log_settings` stores `pwredir_404_log_retention_days` (`integer`, clamped to `0` through `365`, default `30`).

### 404 log database table

When **404 Log** is active, PressWOW Redirect creates and maintains `{$wpdb->prefix}pwredir_404_log`. The table does not store visitor IP addresses and contains these columns:

| Column | SQL type | Description |
| --- | --- | --- |
| `id` | `bigint(20) unsigned` | Auto-incrementing primary key. |
| `url` | `varchar(2048)` | Requested 404 URL path and query string, indexed on the first 191 characters. |
| `referrer` | `varchar(2048)` | HTTP `Referer` header value, or an empty string when absent. |
| `user_agent` | `varchar(512)` | HTTP `User-Agent` header value. |
| `created_at` | `datetime` | Timestamp in site local time (`current_time( 'mysql' )`), indexed for cleanup and sorting. |

### Uninstall behavior

Deleting PressWOW Redirect through WordPress Admin removes all `pwredir_redirect` posts, `pwredir_category` terms, plugin options and transients, the `{$wpdb->prefix}pwredir_404_log` table, and the scheduled `pwredir_404_cleanup` cron event, then flushes rewrite rules. It also clears the rules inside the `# BEGIN PressWOW Redirects` block in `.htaccess`, leaving the empty markers in place. On WordPress Multisite, uninstall cleanup runs across every site in the network. For guidance about diagnosing runtime issues before uninstalling, see [Troubleshooting](../help/troubleshooting.md).
