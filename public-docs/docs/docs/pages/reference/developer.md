---
# docs-prior-knowledge: WordPress developer, server administrator, or agent familiar with PHP, Apache/Nginx, REST API, and WordPress Abilities API.
# docs-task: Integrate with PressWOW Redirect programmatically and inspect server-level execution mechanics (Apache .htaccess rules, PHP fallback, hooks, Abilities API, REST API, constants, and database identifiers).
# docs-goal: Call abilities and REST endpoints accurately, understand Apache .htaccess sync and PHP fallback boundaries, hook into feature deactivation or core filters safely, and configure optional PressWOW Console updates.
# docs-scope: Server execution, Apache .htaccess generation (# BEGIN PressWOW Redirects / # END PressWOW Redirects above # BEGIN WordPress, <IfModule mod_rewrite.c>, core bypass rules, RewriteRule format and escaping, automatic sync/clear triggers), PHP fallback boundaries (#fragment targets + lower-priority rules, non-Apache/read-only .htaccess, X-Redirect-By: PressWOW Redirect header, Apache AllowEncodedSlashes %2F behavior), WordPress Abilities API (presswow-redirect category and all 4 abilities with schemas, capabilities, prerequisites, and error codes), REST API (GET /wp-json/pwredir/v1/post-search), PHP hooks (pwredir_feature_deactivated, pwredir_404_cleanup, core filter interactions including wp_enable_random_content_redirect priority 999, wp_random_base, FORCE_SSL_ADMIN / is_ssl(), _wp_old_slug cleanup, no public write API note), WP-CLI behavior note, wp-config.php constants (PWREDIR_*, optional PW_CONSOLE_USER and PW_CONSOLE_LICENSE), public identifiers (post type, taxonomy, review status, meta keys, options, 404 table columns), and uninstall cleanup summary.
# docs-out-of-scope: Internal PHP class methods under src/, UI tutorials (link to Guides), or internal build and test tooling.
title: Developer reference
order: 20
seo:
  description: Developer reference for PressWOW Redirect covering Apache .htaccess sync, PHP fallback, Abilities API, REST API, PHP hooks, constants, and storage.
---

PressWOW Redirect writes Apache `.htaccess` rules with a PHP fallback and exposes read-only WordPress Abilities, a REST post-search endpoint, PHP hooks, `wp-config.php` constants, and WordPress storage identifiers. Internal PHP classes in the plugin are not part of the public API and may change between releases. When you integrate with PressWOW Redirect, treat every feature as optional. For WordPress Admin configuration and UI workflows, see the [Guides](../guides/index.md) and [Features](./features/index.md) documentation.

## Server execution, Apache `.htaccess`, and PHP fallback

When Manual Redirects or Auto Redirects is active, PressWOW Redirect exports published redirect rules to Apache `.htaccess` and runs a matching PHP fallback inside WordPress.

### Apache `.htaccess` block format

PressWOW Redirect writes its rewrite rules between `# BEGIN PressWOW Redirects` and `# END PressWOW Redirects` markers in the WordPress root `.htaccess` file. The plugin places this block directly before `# BEGIN WordPress` so redirects execute before WordPress routing. If `# BEGIN WordPress` is absent, PressWOW Redirect appends the block to the end of `.htaccess`.

Inside the markers, PressWOW Redirect outputs the following elements in order:

1. `<IfModule mod_rewrite.c>` and `RewriteEngine On`
2. Three core path bypass rules (`^wp-login\.php`, `^wp-admin`, and `^wp-includes` with `- [L,NC]`) so WordPress login, admin, and core asset paths never match user redirects
3. One `RewriteRule <pattern> <target> [R=<code>,L,NC,QSA,NE]` directive for each exported redirect in rule evaluation order (exact rules first, then wildcards by descending literal character count, then ascending post ID)
4. A closing `</IfModule>` tag

PressWOW Redirect compiles exact source paths with an optional trailing slash (`^old-pricing/?$`), and compiles wildcard source paths by keeping slashes and converting `*` to `.*`. A wildcard-only source such as `/*` uses `^(?=.+).*$` so it never matches the site root `/`.

The following example shows a generated `.htaccess` block with one exact redirect and one wildcard redirect. Replace `example.com` and the sample paths when comparing against your own `.htaccess` file.

```apache
# BEGIN PressWOW Redirects
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule ^wp-login\.php - [L,NC]
RewriteRule ^wp-admin - [L,NC]
RewriteRule ^wp-includes - [L,NC]
RewriteRule ^old-pricing/?$ https://example.com/pricing/ [R=301,L,NC,QSA,NE]
RewriteRule ^docs/.*$ https://example.com/guides/ [R=302,L,NC,QSA,NE]
</IfModule>
# END PressWOW Redirects

# BEGIN WordPress
```

### Target normalization and escaping

Before writing `.htaccess` rules or sending a PHP redirect, PressWOW Redirect normalizes local redirect targets to the Site Address (`home`) origin (`scheme://host[:port]`). Normalization applies to relative paths starting with `/` (excluding `//`) and absolute URLs whose host matches the configured `home` or `siteurl` option, including `www.` variants. Stored `_pwredir_target_url` post meta remains unchanged.

When exporting a normalized target into `.htaccess`, PressWOW Redirect percent-encodes ASCII control characters (`0x00` through `0x1F` and `0x7F`), spaces, double quotes (`"`), and backslashes (`\`). It also escapes `$` as `\$` so Apache does not interpret `$1` or similar sequences as backreferences.

### Automatic sync and clearing triggers

PressWOW Redirect updates `.htaccess` using a single-pass, exclusively locked (`LOCK_EX`) file rewrite. If `.htaccess` does not exist yet and exportable rules exist, WordPress creates the file through `insert_with_markers()`.

PressWOW Redirect synchronizes `.htaccess` automatically on these events:

- Saving a `pwredir_redirect` post (excluding autosaves and revisions)
- Trashing, restoring, or permanently deleting a `pwredir_redirect` post
- Publishing a scheduled (`future`) `pwredir_redirect` post
- Updating the `home` or `siteurl` WordPress option
- Activating the first redirect feature (`manual-redirects` or `auto-redirects`)
- Reactivating the plugin while at least one redirect feature is active

PressWOW Redirect clears the rules inside `# BEGIN PressWOW Redirects` and `# END PressWOW Redirects` (leaving the empty markers in place if they already exist) on these events:

- Deactivating both `manual-redirects` and `auto-redirects`
- Deactivating or uninstalling the plugin
- Updating or removing redirects so no exportable published redirects remain

If `.htaccess` contains `# BEGIN PressWOW Redirects` without a matching `# END PressWOW Redirects`, PressWOW Redirect aborts the write without modifying the file.

### PHP fallback boundaries

PressWOW Redirect also registers a PHP fallback handler on `template_redirect` at priority `1` (before Trailing Segment Redirect at priority `5` and 404 Log at priority `10`). Requests execute through PHP instead of Apache in two cases:

- **Targets containing `#fragment`:** The Apache `QSA` flag appends incoming query strings after `#fragment`, which breaks fragment URLs. To preserve rule evaluation order, `.htaccess` export stops at the first published rule (in priority order) whose target contains `#`. WordPress PHP serves that rule and every lower-priority rule in the same order, inserting any incoming query string before `#fragment`.
- **Non-Apache servers or non-writable `.htaccess`:** On Nginx, Caddy, or Apache installations where `.htaccess` is not writable or `AllowOverride` disables `.htaccess` processing, WordPress PHP serves all published rules at `template_redirect` priority `1`.

For every redirect served through WordPress PHP (PHP fallback rules, Trailing Segment Redirect, Attachment Redirect, and Redirect Domain), PressWOW Redirect passes `'PressWOW Redirect'` to WordPress redirect helpers and emits the `X-Redirect-By: PressWOW Redirect` HTTP response header. Redirects served directly by Apache `.htaccess` omit `X-Redirect-By`.

### Apache `AllowEncodedSlashes` and `%2F`

By default, Apache rejects URLs containing percent-encoded slashes (`%2F`) with `404 Not Found` before `mod_rewrite` runs unless you enable `AllowEncodedSlashes` in the Apache virtual host configuration. In the PHP fallback, PressWOW Redirect decodes request paths once with `rawurldecode()`. Matching parity for `%2F` between Apache and PHP depends on your Apache `AllowEncodedSlashes` configuration.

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
| `items` | `array` of objects | Stored redirect entries. Each item contains `id` (`integer`), `source` (`string`), `target` (`string`), `code` (`integer`, defaults to `301`), `status` (`string`, `publish` or `pwredir_review`), and `auto` (`boolean`, `true` for auto-created redirects and `false` for manual redirects). |
| `total` | `integer` | Count of returned items in `items` after applying `limit`. This value does not count additional matching rows omitted by `limit`. |

Published rules appear in rule evaluation order (exact rules first, then wildcards by descending literal character count, then ascending post ID). `pwredir_review` rules appear in ascending post ID order.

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
| `total` | `integer` | Total number of rows stored across all pages in the 404 log table. Unlike `presswow-redirect/list-redirects`, this value counts all rows in the table rather than only the current page. |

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

The following command queries the endpoint using a WordPress Application Password. Replace `example.com` with your site host, set `WP_USER` and `WP_APP_PASSWORD` in your shell environment, and replace `pricing` with your search term.

```bash
curl -sS -u "$WP_USER:$WP_APP_PASSWORD" \
  "https://example.com/wp-json/pwredir/v1/post-search?q=pricing&per_page=5"
```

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

## PHP hooks and WordPress core integration

PressWOW Redirect provides one custom action hook and one scheduled WP-Cron hook, and interacts with WordPress core filters, options, and post meta.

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

When 404 Log is active, PressWOW Redirect schedules the `pwredir_404_cleanup` WP-Cron event on a `daily` recurrence. Each run reads `pwredir_404_log_retention_days` from `pwredir_feature_404_log_settings` (default `30`) and deletes rows older than that number of days from the 404 log table. When you set retention to `0`, the hook deletes no rows.

Deactivating `404-log` or deactivating or uninstalling the plugin clears `pwredir_404_cleanup` automatically.

### WordPress core filters and random redirect base

When active, individual features hook into or read these WordPress core filters:

| Core filter | Feature | Behavior |
| --- | --- | --- |
| `wp_enable_random_content_redirect` | Disable Random Redirect | Hooks `__return_false` at priority `999` to disable the WordPress 7.2 `/random/` endpoint. Toggling the feature or activating or deactivating the plugin flushes rewrite rules automatically. |
| `redirect_canonical` | Attachment Redirect, Redirect Domain | Attachment Redirect hooks at priority `10` and returns `false` on attachment pages (`is_attachment()`) to suppress core canonical attachment redirects. Redirect Domain hooks at `PHP_INT_MAX` to normalize canonical redirect URLs to the configured Site Address origin. |
| `wp_redirect` | Redirect Domain | Hooks at `PHP_INT_MAX` to normalize outgoing local redirect URLs to the configured Site Address origin. |
| `admin_url` | 404 Log | Calls `admin_url()` so filters on the admin URL apply when excluding 404 entries whose `HTTP_REFERER` matches the same site’s WordPress Admin path, including subdirectory installs. |
| `secure_auth_redirect`, `auth_redirect_scheme` | Redirect Domain | Evaluates both filters alongside `force_ssl_admin()` and user `use_ssl` preferences so admin and login HTTPS policy takes precedence over an `http://` Site Address. |

Conflict checks and `presswow-redirect/test-url` call `wp_is_random_content_redirect_enabled()` to detect whether WordPress core random redirects are active. To determine the active endpoint path, PressWOW Redirect reads the `wp_random_base` option first, then falls back to `$wp_rewrite->get_random_base()`, and finally defaults to `/random/`.

### Auto Redirects `_wp_old_slug` cleanup

When an auto-created redirect (`_pwredir_auto_created` is `'1'`) is trashed (`wp_trash_post`), permanently deleted (`before_delete_post`), or moved to `pwredir_review` (`transition_post_status`), Auto Redirects prunes matching `_wp_old_slug` post meta so WordPress core does not continue redirecting the old slug.

PressWOW Redirect extracts the final path segment from `_pwredir_source_path` and removes matching `_wp_old_slug` values from two places:

- The original post recorded in `_pwredir_source_post_id` (when stored)
- Any other post with that `_wp_old_slug` value whose current permalink path matches `_pwredir_target_url` (or any post with that `_wp_old_slug` value when `_pwredir_target_url` has no path)

### Redirect Domain HTTPS policy and reverse proxies

Redirect Domain checks incoming requests at priority `PHP_INT_MAX` on `template_redirect`, `admin_init`, `login_init`, `rest_api_init` (when `REST_REQUEST` is `true`), and `wp_loaded`. On `wp_loaded`, it handles direct WordPress endpoints (such as `xmlrpc.php`, `admin-ajax.php`, `admin-post.php`, and `wp-comments-post.php`) and non-SSL requests when WordPress requires admin SSL.

Protocol detection relies solely on the WordPress `is_ssl()` function. Redirect Domain does not read raw `X-Forwarded-Proto` or `X-Forwarded-Host` headers directly. Behind a reverse proxy or CDN that terminates TLS, configure `wp-config.php` or the web server so `is_ssl()` returns `true` for HTTPS requests; otherwise, an `https://` Site Address causes a redirect loop.

When the Site Address (`home`) uses `http://`, WordPress admin and login HTTPS policy still takes precedence over downgrading to HTTP:

- On `wp-login.php`, `force_ssl_admin()` (controlled by the `FORCE_SSL_ADMIN` constant) forces `https://`.
- Inside WordPress Admin (`is_admin()`), the `secure_auth_redirect` filter (evaluating `is_ssl() || force_ssl_admin()`), the `auth_redirect_scheme` filter, and the authenticated user’s `use_ssl` user option force `https://`.

## WP-CLI

PressWOW Redirect does not register custom WP-CLI commands.

Two features interact with core WP-CLI commands:

- Auto Redirects tracks permalink changes on published, publicly viewable posts saved through WP-CLI (such as `wp post update`), creating a `301` redirect and updating existing redirect chains.
- Redirect Domain skips WP-CLI requests (`WP_CLI` defined and truthy) so command-line operations do not trigger HTTP redirects.

## `wp-config.php` constants

PressWOW Redirect defines five plugin constants during bootstrap and reads two optional constants from `wp-config.php` for PressWOW Console updates.

Before reading any `PWREDIR_*` constant from third-party code, check `defined( 'PWREDIR_VERSION' )`. PressWOW Redirect defines these plugin constants:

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
| `_pwredir_auto_created` | `string` | `'1'` for redirects created by Auto Redirects; `'0'` or unset for manual redirects. |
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

When 404 Log is active, PressWOW Redirect creates and maintains `{$wpdb->prefix}pwredir_404_log`. The table does not store visitor IP addresses and contains these columns:

| Column | SQL type | Description |
| --- | --- | --- |
| `id` | `bigint(20) unsigned` | Auto-incrementing primary key. |
| `url` | `varchar(2048)` | Requested 404 URL path and query string, indexed on the first 191 characters. |
| `referrer` | `varchar(2048)` | HTTP `Referer` header value, or an empty string when absent. |
| `user_agent` | `varchar(512)` | HTTP `User-Agent` header value. |
| `created_at` | `datetime` | Timestamp in site local time (`current_time( 'mysql' )`), indexed for cleanup and sorting. |

### Uninstall behavior

Deleting PressWOW Redirect through WordPress Admin removes all `pwredir_redirect` posts, `pwredir_category` terms, plugin options and transients, the `{$wpdb->prefix}pwredir_404_log` table, and the scheduled `pwredir_404_cleanup` cron event, then flushes rewrite rules. It also clears the rules inside the `# BEGIN PressWOW Redirects` block in `.htaccess`, leaving the empty markers in place. On WordPress Multisite, uninstall cleanup runs across every site in the network. To diagnose runtime issues before uninstalling, see [Troubleshooting](../help/troubleshooting.md).
