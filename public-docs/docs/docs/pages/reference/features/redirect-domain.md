---
# docs-prior-knowledge: Knows how to open Settings > General and Tools > Available Tools in WordPress Admin.
# docs-task: Look up exact Redirect Domain redirect rules, status codes, covered endpoints, HTTPS policy behavior, and limits.
# docs-goal: Predict how Redirect Domain enforces the Site Address host, port, and protocol across frontend, admin, login, and API traffic.
# docs-scope: Activation, confirmation that the feature has no feature-level settings (uses WordPress Site Address), 301 (GET/HEAD) vs. 308 (other methods), covered endpoints (frontend, admin, login, REST API, direct WordPress PHP endpoints), skipped contexts (WP-CLI, WP-Cron), authentication HTTPS policy precedence, outgoing WordPress redirect normalization, is_ssl() dependency behind proxies, and limits.
# docs-out-of-scope: Web server or reverse-proxy setup guides, or multi-feature setup tutorial (link to Enforce your canonical domain and clean URLs).
title: Redirect Domain
order: 60
seo:
  description: Reference for Redirect Domain in PressWOW Redirect, covering Site Address host and protocol enforcement, 301 and 308 status codes, covered endpoints, and HTTPS rules.
---

Redirect Domain redirects incoming WordPress requests to the domain, port, and protocol (`http` or `https`) configured in **Settings** > **General** > **Site Address (URL)**. It preserves the requested path and query string, including repeated parameters and percent-encoded characters.

Redirect Domain compares hostnames case-insensitively and treats default ports (`80` for `http` and `443` for `https`) as equivalent to omitting the port. If **Site Address (URL)** uses a custom port such as `:8443`, Redirect Domain enforces that port as well. Requests that already match the configured origin pass through without a redirect.

## Activate or deactivate Redirect Domain

Before activating Redirect Domain, confirm that **Settings** > **General** > **Site Address (URL)** contains the exact protocol, domain, and port you want visitors to reach.

1. In WordPress Admin, select **Tools** > **Available Tools**.
2. In the **Redirect Features** table, find **Redirect Domain**.
3. Select **Activate** to turn on domain and protocol enforcement, or select **Deactivate** to turn it off.

WordPress refreshes the screen and updates the **Redirect Domain** row to show its active or inactive state.

## Settings

Redirect Domain has no feature-level settings and does not display a **Settings** link in the **Redirect Features** table. Its target origin comes directly from WordPress **Settings** > **General** > **Site Address (URL)**.

## HTTP status codes

Redirect Domain selects the redirect status code based on the incoming HTTP request method so non-read requests keep their method and body. Every redirect emitted directly by Redirect Domain includes the `X-Redirect-By: PressWOW Redirect` response header.

The following table lists the status code returned for each request method:

| Request method | HTTP status code | Behavior |
| --- | --- | --- |
| `GET`, `HEAD` | `301` | Redirects permanently to the canonical **Site Address** origin with the original path and query string. |
| All other methods (such as `POST`, `PUT`, `PATCH`, `DELETE`, `OPTIONS`) | `308` | Redirects permanently to the canonical **Site Address** origin and instructs clients to keep the original HTTP method and request body. |

## Covered endpoints and execution order

Redirect Domain checks the request origin across WordPress entry points, including URLs that would otherwise return a `404` response.

- **Public frontend pages:** Runs after manual redirects, automatic redirects, trailing-segment redirects, attachment redirects, and WordPress canonical redirects. If an incoming request on an alternate domain matches a manual or automatic redirect rule, the visitor receives one redirect straight to the final destination on the canonical **Site Address** origin.
- **WordPress Admin:** Enforces the canonical origin on admin screens.
- **Login screen:** Enforces the canonical origin on `wp-login.php`.
- **WordPress REST API:** Enforces the canonical origin on external HTTP REST API requests. Redirect Domain skips internal PHP REST requests.
- **Direct WordPress PHP endpoints:** Enforces the canonical origin before processing runs on `xmlrpc.php`, `wp-comments-post.php`, `wp-trackback.php`, `wp-signup.php`, `wp-activate.php`, `wp-mail.php`, `wp-links-opml.php`, `admin-ajax.php`, and `admin-post.php`.

Redirect Domain skips requests in the following contexts:

- WP-CLI commands
- WP-Cron requests
- Requests where PHP has already sent HTTP response headers

## Outgoing WordPress redirect normalization

When Redirect Domain is active, it rewrites local destinations emitted by WordPress redirects and WordPress canonical redirects to use the canonical **Site Address** origin. Paths, query strings, and `#fragment` anchors stay intact.

Redirect Domain treats the following destinations as local:

- Root-relative paths that start with a single `/` (not protocol-relative `//` URLs)
- Full `http://` or `https://` URLs whose host matches **Site Address (URL)** or **WordPress Address (URL)**, including `www.` and non-`www.` variants of either host
- URLs that match the incoming request host during WordPress canonical redirects, so canonical corrections land directly on the **Site Address** origin in a single hop

External URLs on other domains remain unchanged.

## Admin and login HTTPS policy

Redirect Domain respects WordPress HTTPS requirements for WordPress Admin and the login screen (`wp-login.php`) so an `http://` **Site Address (URL)** does not downgrade authenticated HTTPS sessions.

WordPress requires HTTPS for admin or login traffic when any of the following conditions applies:

- `FORCE_SSL_ADMIN` is active (applies to WordPress Admin and `wp-login.php`).
- The `secure_auth_redirect` filter evaluates to `true` on a WordPress Admin request.
- An authenticated user has the per-user HTTPS setting enabled in WordPress Admin.

When one of these policies requires HTTPS, Redirect Domain enforces `https://` on the **Site Address** host for those admin and login requests even if **Site Address (URL)** uses `http://`. Plain `http://` requests to those screens upgrade to `https://`, and authenticated `https://` requests stay on `https://` without redirecting back to `http://`.

## Limits and reverse-proxy considerations

Keep the following constraints in mind when running Redirect Domain on your site:

- **Reverse proxies and load balancers:** Redirect Domain relies on WordPress SSL detection (`is_ssl()`) and does not trust raw `X-Forwarded-Proto` or `X-Forwarded-Host` headers directly. If a reverse proxy, CDN, or load balancer terminates TLS in front of WordPress, configure your server or `wp-config.php` so `is_ssl()` returns `true` for HTTPS requests. Otherwise, an `https://` **Site Address (URL)** causes a redirect loop. For recovery steps, see [Troubleshooting](../../help/troubleshooting.md).
- **Malformed hosts and invalid paths:** Redirect Domain takes no action when the incoming `Host` header is empty or malformed (for example, when it contains credentials, a path, a query string, or a fragment), or when the request URI does not start with `/` or contains spaces, control characters, backslashes (`\`), or `#`.
- **Invalid Site Address:** If **Settings** > **General** > **Site Address (URL)** lacks a valid `http` or `https` scheme and hostname, or includes embedded user credentials, Redirect Domain does not redirect requests.
- **Static files:** Redirect Domain runs in PHP inside WordPress and does not write Apache `.htaccess` rules. Static assets served directly by the web server bypass this feature.

## Related pages

- Learn how to combine Redirect Domain with trailing-segment and attachment redirects in [Enforce your canonical domain and clean URLs](../../guides/enforce-canonical-domain-and-clean-urls.md).
- Resolve redirect loops behind reverse proxies in [Troubleshooting](../../help/troubleshooting.md).
- Inspect plugin options, hooks, and WordPress Abilities in [Developer reference](../developer.md).
