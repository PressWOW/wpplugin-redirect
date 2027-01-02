# Integration

PressWOW Redirect exposes plugin constants, custom post types and meta, a 404 log table, a REST post-search route, and WordPress Abilities. Feature classes and internal services under `src/` are implementation details; treat every feature as optional when integrating.

## Constants, options, and updates

Check `defined( 'PWREDIR_VERSION' )` before using `PWREDIR_VERSION`, `PWREDIR_FILE`, `PWREDIR_PATH`, `PWREDIR_URL` or `PWREDIR_BASENAME`.

WordPress identifies updates via `Update URI: https://console.presswow.com/plugins/presswow-redirect`. The generated Console client reads `PW_CONSOLE_USER` and `PW_CONSOLE_LICENSE` at request time, disables redirects, and checks SHA-256 package digests.

| Option | Purpose |
| --- | --- |
| `pwredir_active_features` | Active feature slugs (`manual-redirects`, `auto-redirects`, `404-log`, `trailing-segment-redirect`, `attachment-redirect`, `redirect-domain`, `disable-random-redirect`). |
| `pwredir_feature_{slug}_settings` | Native per-feature settings. Replace hyphens in the slug with underscores, e.g. `pwredir_feature_404_log_settings`. Saves preserve unknown keys and disable autoload. |
| `pwredir_404_log_db_version` | Internal 404 table schema version (non-autoloaded). |
| `pwredir_redirect_index` (transient) | Internal cached pre-sorted redirect index invalidated automatically on redirect, meta, and `home`/`siteurl` updates. |

## Redirect data and matching contract

Updating `pwredir_active_features` fires `pwredir_feature_deactivated` once per removed slug, passing the slug as the only argument. Activating the first redirect feature syncs `.htaccess`, deactivating the last active redirect feature clears `.htaccess`, and deactivating `404-log` unschedules `pwredir_404_cleanup`.

The plugin registers the inactive review status `pwredir_review` on `init`. Enabling `manual-redirects` or `auto-redirects` registers the `pwredir_redirect` post type, hierarchical `pwredir_category` taxonomy, Tools > Redirects admin screen, PHP fallback matching and `.htaccess` lifecycle synchronization. Redirects use the following meta keys.

`_pwredir_source_path`, `_pwredir_target_url`, `_pwredir_http_code`, `_pwredir_auto_created`, `_pwredir_source_post_id`

There is no public write API. Direct database writes bypass validation, conflict review and `.htaccess` synchronization.

Matching is case-insensitive and skips the root path `/`.

- Supported status codes: `301`, `302`, `307`, `308` (empty/missing defaults to `301`).
- Sources start with `/`. The editor rejects absolute HTTP(S) sources. Stored absolute sources never match.
- Wildcards (`*`) match zero or more characters including `/`. Matching decodes paths once, so `%2A` becomes a wildcard. There is no escape for a literal `*`. Exact rules ignore trailing slashes. Wildcard rules preserve each slash, so `/xyz/*` matches `/xyz/` and `/xyz/a` but excludes `/xyz`.
- Targets are fixed. Incoming query strings go before any target fragment. Apache uses `QSA`, which would append the query after a fragment. PHP handles the first rule with a fragment and all lower-priority rules.
- Order of evaluation: exact rules first, then wildcards by descending literal character count, then ascending post ID.
- Protected prefixes `/wp-login.php`, `/wp-admin`, and `/wp-includes` (case-insensitive prefix check) cannot be added as sources and bypass all matching rules. Apache `AllowEncodedSlashes` can reject `%2F` before rewrite rules run, so parity for `%2F` between Apache and PHP depends on server configuration.

## Auto redirects, conflict review, and canonical domain

- `auto-redirects` tracks permalink changes to published, viewable posts across admin, REST, WP-CLI and XML-RPC saves. It updates existing chain targets and creates a 301 if the old path has no rule. It records `_pwredir_auto_created` and `_pwredir_source_post_id` and creates the default Auto Redirect category on first admin load (before a category setting is saved) or on demand during non-admin slug changes. Trash, deletion or review removes matching `_wp_old_slug` metadata.
- With either redirect feature active, conflicts with published content move exact or wildcard rules to `pwredir_review`. The plugin warns when rules shadow the active WordPress random endpoint. `disable-random-redirect` disables it via `wp_enable_random_content_redirect` at priority 999.
- Canonical Domain (`redirect-domain`): redirects domain/protocol mismatches to `home` (Site Address) using `301` (GET/HEAD) or `308` (other methods) after public redirects and before admin, login, REST, and `wp_loaded` direct endpoints (skipping CLI and cron), yielding to WordPress authentication HTTPS policy (`force_ssl_admin()`, `secure_auth_redirect`, user `use_ssl`) and relying on `is_ssl()`.
- Even with `redirect-domain` off, root-relative destinations and URLs on configured `home` or `siteurl` hosts (including `www.` variants) use the Site Address origin. This leaves stored metadata unchanged. Incoming `Host` headers cannot establish locality.

## REST route

`GET /wp-json/pwredir/v1/post-search?q={term}&per_page={n}`

- Requires `manage_options`.
- Supply at least two characters in `q` after trimming. Optional `per_page` accepts 1–20 and defaults to 10.
- Searches published posts of public post types by relevance. Each result contains `{ id, title, url, post_type_label }` with a relative permalink.

## 404 log

When `404-log` is active, it maintains `{$wpdb->prefix}pwredir_404_log` (`id`, `url`, `referrer`, `user_agent`, `created_at`) without storing IP addresses.

- Logging skips empty user agents, request URIs matching scanner substrings (`.php`, `config.`, `swagger`, `api`, `cgi-bin`, `.vscode`, `vite`, `graphql`), decoded paths containing `/.` (single `rawurldecode()` pass; double-encoded dots such as `%252E` are not decoded twice), root-anchored complete segments `/wp-content/plugins`, `/wp-content/themes`, `/wp-admin`, and `/wp-includes`, and paths not ending in `/` with `.json`, `.txt`, `.md`, or `.xml` extensions.
- Logging also skips 404s whose `HTTP_REFERER` is an HTTP(S) URL matching `admin_url()` by host, normalized port, and normalized path prefix (including subdirectory installs).
- The daily `pwredir_404_cleanup` hook reads `pwredir_404_log_retention_days` from `pwredir_feature_404_log_settings`. The default is 30 days. Zero retains entries indefinitely.

## WordPress Abilities API

The `presswow-redirect` category exposes read-only abilities through REST. Each requires `manage_options` and registers only when its prerequisite is active. If that prerequisite disappears after registration, execution returns `pwredir_feature_inactive` (400).

| Ability | Active prerequisite | Input | Output / error |
| --- | --- | --- | --- |
| `presswow-redirect/list-features` | Always | `{}` (`additionalProperties: false`) | `{ features: [{ slug, name, description, active }], total, random_content_redirect_enabled }` |
| `presswow-redirect/list-redirects` | `manual-redirects` or `auto-redirects` | Optional `status` (`publish` \| `pwredir_review`, default `publish`), `limit` (`1..200`, default `50`) | `{ items: [{ id, source, target, code, status, auto }], total }` |
| `presswow-redirect/test-url` | `manual-redirects` or `auto-redirects` | Required `path` (`minLength: 1`) | `{ path, matched, protected, shadows_random_redirect, redirect }` or `pwredir_invalid_path` (400) |
| `presswow-redirect/list-404-logs` | `404-log` | Optional `page` (min `1`), `per_page` (`1..100`, default `20`) | `{ items: [{ id, url, referrer, user_agent, created_at }], total }` |

For `list-redirects`, `total` counts the returned items after applying `limit`. For `list-404-logs`, `total` counts all log entries across pages.
