# PressWOW Redirect

Manages manual and automatic WordPress redirects with Apache `.htaccess` rules, conflict checks, and 404 logging.

PressWOW Redirect has seven features that you can activate independently under **Tools** > **Available Tools**. On Apache servers, it writes redirect rules to `.htaccess` so matching requests redirect before WordPress loads. On other servers, or for targets that include a `#fragment`, it handles redirects through WordPress PHP.

- [Documentation](https://plugins.presswow.com/docs/redirect/)
- [Guides](https://plugins.presswow.com/docs/redirect/guides/)
- [Reference](https://plugins.presswow.com/docs/redirect/reference/)
- [Source](https://github.com/PressWOW/wpplugin-redirect)

## Requirements

PressWOW Redirect requires the following environment:

- WordPress 7.2 or later
- PHP 8.5 or later

Apache with `mod_rewrite` and a writable `.htaccess` file is optional. Redirects also work through WordPress PHP on Nginx and other web servers.

## Features

Under **Tools** > **Available Tools**, activate only the features your site needs:

- Manual Redirects: Create exact and `*` wildcard redirects with `301`, `302`, `307`, or `308` status codes, organize rules into categories, and flag conflicts with published content for review.
- Auto Redirects: Create `301` redirects automatically when you change the slug or parent of a published post or page, and update existing redirect chains to use the new URL.
- 404 Log: Record `404` errors with the requested URL, referrer, and user agent without storing IP addresses, filter common scanner requests, clean up old entries on a schedule, and create redirects directly from logged URLs.
- Trailing Segment Redirect: Redirect `404` requests that have an extra trailing path segment to the matching published parent post with a `301` status code.
- Attachment Redirect: Redirect attachment pages to their parent post or the homepage with a `301` status code.
- Redirect Domain: Redirect requests to the host and protocol configured in WordPress **Settings** > **General** > **Site Address (URL)** and preserve the path and query string.
- Disable Random Redirect: Disable the built-in `/random/` redirect endpoint and rewrite rules in WordPress 7.2.

PressWOW Redirect also registers abilities through the WordPress Abilities API and supports optional authenticated updates through PressWOW Console.

## Documentation

Read the full online documentation at [PressWOW Redirect Docs](https://plugins.presswow.com/docs/redirect/):

- [Guides](https://plugins.presswow.com/docs/redirect/guides/): Task walkthroughs for manual redirects, `.htaccess` sync and matching order, automatic slug tracking, 404 monitoring, conflict resolution, and canonical URL enforcement.
- [Features reference](https://plugins.presswow.com/docs/redirect/reference/features/): Settings, matching rules, defaults, and limits for all seven features.
- [Developer reference](https://plugins.presswow.com/docs/redirect/reference/developer/): WordPress Abilities API schemas, REST API endpoint, PHP hooks, `wp-config.php` constants, and public identifiers.
- [Troubleshooting](https://plugins.presswow.com/docs/redirect/help/troubleshooting/): Causes and fixes for `.htaccess` sync, rule matching, conflict notices, 404 logging, and proxy redirect loops.

## License

PressWOW Redirect uses the [MIT License](LICENSE.md). You can also read the license on the [PressWOW Redirect license page](https://plugins.presswow.com/docs/redirect/help/license/).
