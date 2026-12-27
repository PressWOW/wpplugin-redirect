# Integration

PressWOW Redirect exposes plugin constants, custom post types and meta, a 404 log table, a REST post-search route, and WordPress Abilities. Feature classes and internal services under `src/` are implementation details; treat every feature as optional when integrating.

## Constants, options, and updates

Availability check: `defined( 'PWREDIR_VERSION' )`. Constants: `PWREDIR_VERSION`, `PWREDIR_FILE`, `PWREDIR_PATH`, `PWREDIR_URL`, `PWREDIR_BASENAME`.

WordPress identifies updates via `Update URI: https://console.presswow.com/plugins/presswow-redirect`. The generated Console client reads `PW_CONSOLE_USER` and `PW_CONSOLE_LICENSE` at request time, disables redirects, and checks SHA-256 package digests.

| Option | Purpose |
| --- | --- |
| `pwredir_active_features` | Active feature slugs (`manual-redirects`, `auto-redirects`, `404-log`, `trailing-segment-redirect`, `attachment-redirect`, `redirect-domain`, `disable-random-redirect`). |
| `pwredir_feature_{slug}_settings` | Internal feature settings option (one-time migration tracked via autoloaded `pwredir_feature_settings_migrated_version`; unknown keys survive saves; do not rely on autoload state). |
| `pwredir_target_rules_version` | Internal migration state recording `.htaccess` target normalization sync (non-autoloaded). |
| `pwredir_404_log_db_version` | Internal 404 table schema version (non-autoloaded). |
| `pwredir_redirect_index` (transient) | Internal cached pre-sorted redirect index invalidated automatically on redirect, meta, and `home`/`siteurl` updates. |

## Redirect data and matching contract

When `manual-redirects` or `auto-redirects` is active, the plugin registers:

- CPT: `pwredir_redirect`
- Taxonomy: `pwredir_category` (hierarchical)
- Review status: `pwredir_review` (inactive conflict status)
- Meta keys: `_pwredir_source_path`, `_pwredir_target_url`, `_pwredir_http_code`, `_pwredir_auto_created`, `_pwredir_source_post_id`

Do not write redirect rows directly to the database; direct writes bypass validation, conflict review, and `.htaccess` sync. The plugin has no public programmatic write API.

Matching and validation rules:

- Supported status codes: `301`, `302`, `307`, `308` (empty/missing defaults to `301`).
- Source values normalize to start with `/`; new absolute HTTP(S) URL sources are rejected, and legacy absolute-URL sources remain stored without matching.
- Wildcards (`*`) match zero or more decoded path characters including `/`. Sources and request paths percent-decode once (`%2A` becomes a wildcard; literal `*` cannot be escaped). Exact rules ignore trailing slashes; wildcard rules keep every written slash (`/xyz/*` matches `/xyz/` and `/xyz/a`, not `/xyz`).
- Targets are fixed (wildcards never interpolate) and preserve incoming query strings before any target `#fragment` (`QSA` in Apache). Apache cannot serve a target with a `#fragment` (mod_rewrite would append the query string after the fragment), so the generated Apache rules end before the first such rule and the PHP handler redirects it and every lower-priority rule.
- Order of evaluation: exact rules first, then wildcards by descending literal character count, then ascending post ID.
- Protected prefixes `/wp-login.php`, `/wp-admin`, and `/wp-includes` (case-insensitive prefix check) cannot be added as sources and bypass all matching rules. Apache `AllowEncodedSlashes` can reject `%2F` before rewrite rules run, so parity for `%2F` between Apache and PHP depends on server configuration.

## Auto redirects, conflict review, and canonical domain

- Auto Redirects (`auto-redirects`): creates `301` redirects (`_pwredir_auto_created`, `_pwredir_source_post_id`) on published viewable post permalink changes (`post_name` and `post_parent`) across admin, Gutenberg REST, WP-CLI, and XML-RPC saves, creating the default `Auto Redirect` category lazily when needed and resyncing `.htaccess` whenever chain target updates modify existing redirects. Trashing, deleting, or moving an auto-redirect to `pwredir_review` prunes matching `_wp_old_slug` metadata on the source post.
- Conflict Monitor: registers hooks only when `manual-redirects` or `auto-redirects` is active, moves conflicting exact or wildcard redirects to `pwredir_review` when published viewable posts match, and flags active redirects shadowing WordPress 7.2's `/{wp_random_base}/` endpoint (`wp_enable_random_content_redirect` disabled at priority `999` when `disable-random-redirect` is active).
- Canonical Domain (`redirect-domain`): redirects domain/protocol mismatches to `home` (Site Address) using `301` (GET/HEAD) or `308` (other methods) after public redirects and before admin, login, REST, and `wp_loaded` direct endpoints (skipping CLI and cron), yielding to WordPress authentication HTTPS policy (`force_ssl_admin()`, `secure_auth_redirect`, user `use_ssl`) and relying on `is_ssl()`.
- Local Target Normalization: `Redirect_Target` normalizes root-relative targets and configured `home`/`siteurl` hosts (including `www.` variants) to Site Address origin across existing redirect features independently of `redirect-domain` activation, keeping stored metadata unchanged and ignoring incoming `Host` headers.

## REST route

`GET /wp-json/pwredir/v1/post-search?q={term}&per_page={n}`

- Requires `manage_options`.
- `q`: minimum 2 characters; `per_page`: default `10`, max `20`.
- Returns rows `{ id, title, url, post_type_label }`.

## 404 log

When `404-log` is active, it maintains `{$wpdb->prefix}pwredir_404_log` (`id`, `url`, `referrer`, `user_agent`, `created_at`) without storing IP addresses.

- Logging skips empty user agents, request URIs matching scanner substrings (`.php`, `config.`, `swagger`, `api`, `cgi-bin`, `.vscode`, `vite`, `graphql`), decoded paths containing `/.` (single `rawurldecode()` pass; double-encoded dots such as `%252E` are not decoded twice), root-anchored complete segments `/wp-content/plugins`, `/wp-content/themes`, `/wp-admin`, and `/wp-includes`, and paths not ending in `/` with `.json`, `.txt`, `.md`, or `.xml` extensions.
- Logging also skips 404s whose `HTTP_REFERER` is an HTTP(S) URL matching `admin_url()` by host, normalized port, and normalized path prefix (including subdirectory installs).
- Daily cron hook: `pwredir_404_cleanup`, removing rows older than `pwredir_404_log_retention_days` (default `30`; `0` keeps indefinitely).

## WordPress Abilities API

Category `presswow-redirect` registers read-only, REST-exposed abilities (`public: true`, `show_in_rest: true`) requiring `manage_options`:

| Ability | Active prerequisite | Input | Output / error |
| --- | --- | --- | --- |
| `presswow-redirect/list-features` | Always | `{}` (`additionalProperties: false`) | `{ features: [{ slug, name, description, active }], total, random_content_redirect_enabled }` |
| `presswow-redirect/list-redirects` | `manual-redirects` or `auto-redirects` | Optional `status` (`publish` \| `pwredir_review`, default `publish`), `limit` (`1..200`, default `50`) | `{ items: [{ id, source, target, code, status, auto }], total }`; `pwredir_feature_inactive` (`400`) when inactive |
| `presswow-redirect/test-url` | `manual-redirects` | Required `path` (`minLength: 1`) | `{ path, matched, protected, shadows_random_redirect, redirect }`; `pwredir_feature_inactive` / `pwredir_invalid_path` (`400`) |
| `presswow-redirect/list-404-logs` | `404-log` | Optional `page` (min `1`), `per_page` (`1..100`, default `20`) | `{ items: [{ id, url, referrer, user_agent, created_at }], total }`; `pwredir_feature_inactive` (`400`) when inactive |
