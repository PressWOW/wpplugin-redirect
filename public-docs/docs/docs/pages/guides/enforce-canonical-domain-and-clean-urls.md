---
# docs-prior-knowledge: Knows how to open Settings > General and Tools > Available Tools in WordPress Admin.
# docs-task: Activate and verify Redirect Domain, Trailing Segment Redirect, and Attachment Redirect so requests land on canonical URLs without manual redirect rules.
# docs-goal: Enforce your WordPress Site Address host and protocol and automatically repair extra trailing path segments and attachment pages.
# docs-scope: Verifying WordPress Site Address before activating Redirect Domain, activating Redirect Domain, Trailing Segment Redirect, and Attachment Redirect under Tools > Available Tools, how they run in order alongside manual redirects and 404 logging, and verifying each redirect in a private browser window (with optional curl -I checks). Zero .htaccess or internal capability jargon.
# docs-out-of-scope: Full edge-case specifications (link to the three feature reference pages) or proxy server configuration guides.
# docs-screenshot: ../reference/features/redirect-features-tools.png | WordPress 7.2 wp-env (en_US, 1280px, default light admin theme) | Tools > Available Tools (tools.php#pwredir-features) showing the Redirect Features table with 404 Log, Auto Redirects, Manual Redirects, and Redirect Domain active alongside Attachment Redirect, Disable Random Redirect, and Trailing Segment Redirect; cropped to the Redirect Features heading and table.
title: Enforce your canonical domain and clean URLs
order: 50
seo:
  description: Enforce your WordPress Site Address domain and protocol and automatically repair extra trailing path segments and attachment pages with PressWOW Redirect.
---

Use Redirect Domain, Trailing Segment Redirect, and Attachment Redirect in PressWOW Redirect to keep visitors on your canonical domain, repair broken trailing-segment URLs, and redirect media attachment pages without creating manual redirect rules.

## Prerequisites

Before you start, confirm that your site meets these requirements:

- PressWOW Redirect is active on WordPress 7.2 or later.
- You have administrator access in WordPress Admin.
- If your site runs behind a reverse proxy, content delivery network, or load balancer that terminates HTTPS, WordPress recognizes forwarded HTTPS requests.

## Check your WordPress Site Address first

Redirect Domain uses your WordPress **Site Address (URL)** directly and has no separate settings screen. Confirm that this address is accurate before you activate the feature:

1. In WordPress Admin, select **Settings** > **General**.
2. Review **Site Address (URL)** and verify that it has the exact protocol (`https://` or `http://`), host (with or without `www.`), and optional port you want visitors to use.
3. If you change **Site Address (URL)**, select **Save Changes**. Confirm that your site loads on the updated address before continuing.

## Activate the canonical domain and URL cleanup features

All three features work independently and require no configuration after activation.

**Caution:** If your site terminates HTTPS at a reverse proxy, content delivery network, or load balancer and WordPress does not recognize forwarded HTTPS requests, activating Redirect Domain with an `https://` **Site Address (URL)** can cause a redirect loop. For recovery steps, see [Troubleshooting](../help/troubleshooting.md).

To activate one or more of these features:

1. In WordPress Admin, select **Tools** > **Available Tools**.
2. In the **Redirect Features** table, select **Activate** for each feature your site needs.
   - **Redirect Domain**: Enforces the host, port, and protocol from **Site Address (URL)** across your WordPress site, including frontend pages, WordPress Admin, the login screen, and the REST API. It returns `301` for `GET` and `HEAD` requests and `308` for other HTTP methods.
   - **Trailing Segment Redirect**: Redirects `404` URLs that have one extra trailing path segment (such as `/quarterly-product-update/extra`) with `301` to the matching published parent post and preserves incoming query strings.
   - **Attachment Redirect**: Redirects a WordPress media attachment page with `301` to its published parent post, or to the site homepage when the media item is unattached or its parent post is unpublished.

   After each activation, WordPress refreshes the screen and displays **Deactivate** under the feature.

![Redirect Features table under Tools > Available Tools showing 404 Log, Auto Redirects, Manual Redirects, and Redirect Domain active with Deactivate links, and Attachment Redirect, Disable Random Redirect, and Trailing Segment Redirect available with Activate links](../reference/features/redirect-features-tools.png)

## Evaluation order with manual redirects and 404 Log

On frontend requests, PressWOW Redirect evaluates its features in the following order so rules do not conflict:

1. **Manual and automatic redirects**: Published rules under **Tools** > **Redirects** run first.
2. **URL cleanup**: If no rule matches, Trailing Segment Redirect repairs `404` URLs that have one extra trailing segment, and Attachment Redirect redirects media attachment pages.
3. **404 Log**: Only remaining unmatched `404` requests reach 404 Log, so repaired trailing-segment URLs and redirected attachment pages do not appear in your log.
4. **Redirect Domain**: Any remaining request that uses a non-canonical host, port, or protocol redirects to your **Site Address (URL)**. Earlier redirects already use your **Site Address (URL)** for local destinations, so visitors reach the canonical URL in a single redirect.

## Confirm each redirect on the frontend

In a private browser window, test each feature you activated so cached redirects do not affect the result. To inspect the exact HTTP status code and `Location` header without following redirects, you can also run the optional `curl -I` command in a terminal (`-I` fetches only the response headers).

### Confirm Redirect Domain

To confirm that Redirect Domain enforces your canonical URL, test a non-canonical address in a browser:

1. Open a private browser window.
2. Go to a non-canonical URL for your site, such as an `http://` address or alternate `www.` host with a path and query string (for example, `http://www.example.com/quarterly-product-update/?ref=docs`).

   The browser redirects to your canonical **Site Address (URL)** with `/quarterly-product-update/?ref=docs` intact.

To check the headers directly, replace `http://www.example.com/quarterly-product-update/?ref=docs` with a non-canonical URL for your site and run:

```bash
curl -I "http://www.example.com/quarterly-product-update/?ref=docs"
```

Confirm that the response returns a single `301` status and a `Location` header pointing to your canonical **Site Address (URL)** with `/quarterly-product-update/?ref=docs` preserved.

### Confirm Trailing Segment Redirect

To confirm that Trailing Segment Redirect repairs an extra trailing path segment, test a published post URL in a browser:

1. Open a private browser window.
2. Go to a published post URL on your site with one extra trailing segment and a query string appended (for example, `https://example.com/quarterly-product-update/extra?ref=docs`).

   The browser redirects to the published post URL with `?ref=docs` preserved (for example, `https://example.com/quarterly-product-update/?ref=docs`) instead of showing a `404` page.

To inspect the response headers, replace `https://example.com/quarterly-product-update/` with a published post URL on your site and run:

```bash
curl -I "https://example.com/quarterly-product-update/extra?ref=docs"
```

Confirm that the response returns `301` and a `Location` header pointing to your published post URL with `?ref=docs` preserved.

### Confirm Attachment Redirect

To confirm that Attachment Redirect redirects media attachment pages, test an attachment page URL in a browser:

1. Open a private browser window.
2. Go to the URL of a media attachment page on your site (for example, `https://example.com/?attachment_id=123`, replacing `example.com` with your domain and `123` with an existing media item ID).

   The browser redirects to the media item’s published parent post, or to your site homepage when the media item is unattached or its parent post is unpublished.

To inspect the response headers, replace `example.com` with your domain and `123` with an existing media item ID on your site and run:

```bash
curl -I "https://example.com/?attachment_id=123"
```

Confirm that the response returns `301` and a `Location` header pointing to that same parent post or homepage.

## Related pages

Read the reference and troubleshooting pages for full limits and recovery steps:

- Look up status codes, covered endpoints, and HTTPS policy behavior in [Redirect Domain](../reference/features/redirect-domain.md).
- Review matching rules and constraints in [Trailing Segment Redirect](../reference/features/trailing-segment-redirect.md).
- Check parent-post rules and canonical redirect behavior in WordPress core in [Attachment Redirect](../reference/features/attachment-redirect.md).
- Resolve reverse-proxy redirect loops and other redirect issues in [Troubleshooting](../help/troubleshooting.md).
