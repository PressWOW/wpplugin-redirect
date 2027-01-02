---
# docs-prior-knowledge: Knows how to open Settings > General and Tools > Available Tools in WordPress Admin.
# docs-task: Look up exact Redirect Domain redirect rules, status codes, covered endpoints, HTTPS policy behavior, and limits.
# docs-goal: Predict how Redirect Domain enforces the Site Address host, port, and protocol across frontend, admin, login, and API traffic.
# docs-scope: Activation, confirmation that the feature has no feature-level settings (uses WordPress Site Address), 301 (GET/HEAD) vs. 308 (other methods), covered endpoints (frontend, admin, login, REST API, direct WordPress endpoints), skipped contexts (WP-CLI, WP-Cron, already-sent responses), admin and login HTTPS policy precedence, outgoing WordPress redirect normalization, reverse-proxy HTTPS detection requirement, and limits (including static files).
# docs-out-of-scope: Web server or reverse-proxy setup guides, multi-feature setup tutorial (link to Enforce your canonical domain and clean URLs), or PHP filter and header details (link to Developer reference).
title: Redirect Domain
order: 60
seo:
  description: Reference for Redirect Domain in PressWOW Redirect, covering Site Address enforcement, 301 and 308 status codes, covered endpoints, and HTTPS rules.
---

Redirect Domain redirects incoming WordPress requests to the domain, port, and protocol (`http` or `https`) configured in **Settings** > **General** > **Site Address (URL)**. It preserves the requested path and query string, including repeated parameters and percent-encoded characters.

Redirect Domain compares hostnames case-insensitively and treats default ports (`80` for `http` and `443` for `https`) as equivalent to omitting the port. If **Site Address (URL)** uses a custom port such as `:8443`, Redirect Domain enforces that port as well. Requests that already match the configured origin pass through without a redirect.

## Activate or deactivate Redirect Domain

Before activating Redirect Domain, confirm that **Settings** > **General** > **Site Address (URL)** contains the exact protocol, domain, and port you want visitors to reach.

To activate or deactivate Redirect Domain:

1. In WordPress Admin, select **Tools** > **Available Tools**.
2. In the **Redirect Features** table, find **Redirect Domain**.
3. To enable domain and protocol enforcement, select **Activate**; to disable it, select **Deactivate**.

WordPress refreshes the screen and updates the **Redirect Domain** row to show its active or inactive state.

## Settings

Redirect Domain has no feature-level settings and does not display a **Settings** link in the **Redirect Features** table. Its target origin comes directly from WordPress **Settings** > **General** > **Site Address (URL)**.

## HTTP status codes

The redirect status code depends on the incoming HTTP request method so non-read requests keep their method and body:

| Request method | HTTP status code | Behavior |
| --- | --- | --- |
| `GET`, `HEAD` | `301` | Redirects permanently to the canonical **Site Address** origin with the original path and query string. |
| All other methods (such as `POST`, `PUT`, `PATCH`, `DELETE`, `OPTIONS`) | `308` | Redirects permanently to the canonical **Site Address** origin and instructs clients to keep the original HTTP method and request body. |

## Covered endpoints and execution order

Redirect Domain enforces the canonical **Site Address** origin across these WordPress entry points, including URLs that would otherwise return a `404` response:

- **Public frontend pages:** Runs after manual redirects, automatic redirects, trailing-segment redirects, attachment redirects, and WordPress canonical redirects. If an incoming request on an alternate domain matches a manual or automatic redirect rule, the visitor receives one redirect straight to the final destination on the canonical **Site Address** origin.
- **WordPress Admin:** All admin screens.
- **Login screen:** `wp-login.php`.
- **WordPress REST API:** External HTTP REST API requests only; Redirect Domain skips internal REST requests made inside WordPress.
- **Direct WordPress endpoints:** Runs before processing on `xmlrpc.php`, `wp-comments-post.php`, `wp-trackback.php`, `wp-signup.php`, `wp-activate.php`, `wp-mail.php`, `wp-links-opml.php`, `admin-ajax.php`, and `admin-post.php`.

Redirect Domain skips requests in these contexts:

- WP-CLI commands
- WP-Cron requests
- Requests where the server has already sent HTTP response headers

## Outgoing WordPress redirect normalization

When Redirect Domain is active, it rewrites local destinations returned by WordPress redirects and WordPress canonical redirects to use the canonical **Site Address** origin. Paths, query strings, and `#fragment` anchors stay intact.

Redirect Domain treats these destinations as local:

- Root-relative paths that start with a single `/` (not protocol-relative `//` URLs)
- Full `http://` or `https://` URLs whose host matches **Site Address (URL)** or **WordPress Address (URL)**, including `www.` and non-`www.` variants of either host
- URLs that match the incoming request host during WordPress canonical redirects, so canonical redirects point directly to the **Site Address** origin in a single redirect

URLs on other domains remain unchanged.

## Admin and login HTTPS policy

When your site or a user account requires HTTPS for WordPress Admin or the login screen (`wp-login.php`), Redirect Domain keeps those screens on `https://` even if **Site Address (URL)** uses `http://`.

Redirect Domain redirects plain `http://` requests for those screens to `https://` on the **Site Address** host, and authenticated `https://` requests stay on `https://` without redirecting back to `http://`. For the exact WordPress constants and filters that control this policy, see [Developer reference](../developer.md).

## Limits and reverse-proxy considerations

Redirect Domain applies only to valid WordPress requests where WordPress can detect the incoming connection:

- **Reverse proxies and load balancers:** Redirect Domain relies on WordPress detecting HTTPS connections and does not trust forwarded proxy headers directly. If a reverse proxy, content delivery network, or load balancer terminates HTTPS in front of WordPress and WordPress does not detect the connection as HTTPS, an `https://` **Site Address (URL)** causes a redirect loop. For recovery steps, see [Troubleshooting](../../help/troubleshooting.md). For technical details, see [Developer reference](../developer.md).
- **Malformed hosts and invalid paths:** Redirect Domain does not redirect a request when the incoming host is empty or malformed (for example, when it contains credentials, a path, a query string, or a fragment). It also skips a request when its path and query string do not start with `/` or contain spaces, control characters, backslashes (`\`), or `#`.
- **Invalid Site Address:** If **Settings** > **General** > **Site Address (URL)** lacks a valid `http` or `https` protocol and hostname, or includes embedded user credentials, Redirect Domain does not redirect requests.
- **Static files:** Redirect Domain applies to WordPress requests, not static files (such as images or PDFs) served directly by your web server.

## Related pages

Use these pages for multi-feature configuration, troubleshooting, and developer details:

- Learn how to combine Redirect Domain with trailing-segment and attachment redirects in [Enforce your canonical domain and clean URLs](../../guides/enforce-canonical-domain-and-clean-urls.md).
- Resolve redirect loops behind reverse proxies in [Troubleshooting](../../help/troubleshooting.md).
- Inspect plugin options, hooks, response headers, and WordPress Abilities in [Developer reference](../developer.md).
