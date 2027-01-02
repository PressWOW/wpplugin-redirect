# Architecture

PressWOW Redirect runs on WordPress 7.2+ and PHP 8.5+. Its seven features can be enabled independently. See [Integration](integration.md) for matching rules, storage and API contracts.

## Bootstrap and lifecycle

`presswow-redirect.php` defines the `PWREDIR_*` constants and calls `Plugin_Kernel::register_hooks()` directly. The generated kernel checks requirements, loads Composer and starts the plugin on `plugins_loaded`. The Console update client loads independently on `init` so updates remain available if Composer is missing.

`Plugin_Kernel::register_lifecycle_hooks( 'pwredir_activate', 'pwredir_deactivate', false, false, true, true )` loads Composer before either callback. Activation applies the random redirect filter if enabled and syncs managed Apache rules if a redirect feature is active. Deactivation clears `pwredir_404_cleanup`, the managed Apache rules and the filter. Both callbacks flush rewrite rules.

`uninstall.php` processes Multisite in pages of sites. It deletes redirects in all statuses, category terms, feature settings, activation state, the 404 table and its schema version, transients, scheduled cleanup and managed Apache rules.

## Generated feature shell

The workspace's `clean` kernel profile generates the feature shell. Change shared templates in the workspace and regenerate with `scripts/sync-plugin-kernel`.

- `Feature_Manager` validates `generated/feature-registry.php` without scanning feature directories at runtime. It reads active slugs directly and fires `pwredir_feature_deactivated` for each slug removed on an option update.
- `Feature_Settings` validates native settings against the feature schema, preserves unknown keys and memoizes reads until option changes. The profile has no ACF fallback or settings, slug or autoload migrations.
- `Feature_List_Page` renders the Tools screen, checks `manage_options` before nonces and uses `wp_admin_notice()` for feedback.

`Plugin::init()` runs once, wires shared services and registers the review status, shared redirect runtime, conflict monitor, active features and abilities. It creates the post-search controller on `rest_api_init`. Feature option changes toggle `/random/` rewrites, sync `.htaccess` when redirect serving turns on, clear `.htaccess` when the last redirect feature turns off and unschedule `pwredir_404_cleanup` when `404-log` is deactivated. `Abilities_Registrar` registers enabled definitions with WordPress 7.2's `required_capabilities` set to `manage_options`.

## Matching and persistence

`Redirect_Query` builds the published index with one `$wpdb` join on posts and postmeta. It caches the exact lookup map, ordered wildcard rules, precompiled regex patterns and each rule's `auto` flag in memory and in a one-day transient. Redirect lifecycle events, relevant meta changes and site address changes invalidate the index.

`Redirect_Pattern` defines PHP and Apache matching. `Redirect_Target` normalizes local destinations to the Site Address origin. `Htaccess_Manager` updates the PressWOW block above WordPress's markers in one locked read/write pass, skips unchanged content, clears managed rules on demand and groups related updates with `batch()`.

`Redirect_Runtime` runs when `manual-redirects` or `auto-redirects` is active. It registers the redirect post type and taxonomy, wires `Redirect_Admin_Screen` in admin, matches requests at `template_redirect` priority 1 and syncs Apache rules on redirect saves, deletion, trash, restore, scheduled publication and updates to `home` or `siteurl`.

`Conflict_Monitor` runs when manual or automatic redirects are enabled. It moves rules that conflict with published content to `pwredir_review`, checks the random endpoint with `wp_is_random_content_redirect_enabled()` and reports conflicts through `wp_admin_notice()`.

## Features

- `manual-redirects` enables the shared redirect runtime and adds a Create Redirect toolbar link on frontend 404s.
- `auto-redirects` enables the shared redirect runtime, ensures the default Auto Redirect category on `admin_init` before a category setting is saved (leaving frontend requests untouched), captures old permalinks on `pre_post_update` and batches chain updates and redirect creation on `post_updated`. When pruning `_wp_old_slug`, it finds additional candidates with one targeted `$wpdb` postmeta lookup and primes their post caches.
- `404-log` records eligible requests at priority 10. `register_admin_hooks()` attaches table setup and daily cleanup scheduling to `admin_init`. The log screen uses core bulk actions (`action` and `action2`) with the `bulk-log_entries` nonce. `Log_404_WP_List_Table` caches the site timezone and date/time format.
- `trailing-segment-redirect` tries removing one segment from a 404 path. It preserves the query and sends a 301 only when the shorter URL resolves to a published, viewable post.
- `attachment-redirect` sends attachment pages to the published, viewable parent or the homepage and suppresses core's file redirect. Both repair features run at priority 5, before logging.
- `redirect-domain` enforces the Site Address origin on incoming requests and normalizes outgoing WordPress redirects.
- `disable-random-redirect` filters `wp_enable_random_content_redirect` at priority 999. Toggling the feature refreshes rewrite rules.

## Admin assets

`Redirect_Admin_Screen` prefills an empty `source_path` in PHP for auto-drafts, uses `wp_admin_notice()` and updates `post_title` directly to avoid a second save and Apache sync. The redirect editor loads autocomplete CSS and `assets/js/target-url-autocomplete.js` for target search, HTTP status descriptions and simplified publishing controls. It emits no inline script. Feature-list CSS loads on Tools only.
