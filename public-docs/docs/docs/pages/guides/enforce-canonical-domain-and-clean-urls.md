---
# docs-prior-knowledge: Knows how to open Settings > General and Tools > Available Tools in WordPress Admin.
# docs-task: Activate and verify Redirect Domain, Trailing Segment Redirect, and Attachment Redirect so requests land on canonical URLs without manual redirect rules.
# docs-goal: Enforce your WordPress Site Address host and protocol and automatically repair extra trailing path segments and attachment pages.
# docs-scope: Verifying WordPress Site Address before activating Redirect Domain, activating Redirect Domain, Trailing Segment Redirect, and Attachment Redirect under Tools > Available Tools, how they run in order alongside manual redirects and 404 logging, and verifying each redirect on the frontend.
# docs-out-of-scope: Full edge-case specifications (link to the three feature reference pages) or proxy server configuration guides.
# docs-screenshot: ../reference/features/redirect-features-tools.png | WordPress 7.2 wp-env (en_US, 1280px, default light admin theme) | Tools > Available Tools (tools.php#pwredir-features) showing the Redirect Features table with 404 Log, Auto Redirects, Manual Redirects, and Redirect Domain active alongside Attachment Redirect, Disable Random Redirect, and Trailing Segment Redirect; cropped to the Redirect Features heading and table.
title: Enforce your canonical domain and clean URLs
order: 60
seo:
  description: Enforce your WordPress Site Address domain and protocol and automatically repair trailing-segment 404s and attachment pages with PressWOW Redirect.
---

Use Redirect Domain, Trailing Segment Redirect, and Attachment Redirect in PressWOW Redirect to keep visitors on your canonical domain, repair broken trailing-segment URLs, and redirect attachment pages without creating manual redirect rules.

## Prerequisites

Before you start, confirm that your site meets these requirements:

- PressWOW Redirect is active on WordPress 7.2 or later.
- You have administrator access (`manage_options` capability) in WordPress Admin.
- You have verified your WordPress **Site Address (URL)**. If your site runs behind a reverse proxy, CDN, or load balancer that terminates HTTPS, confirm that WordPress recognizes forwarded HTTPS requests before you activate Redirect Domain. Otherwise, an `https://` **Site Address (URL)** can cause a redirect loop. To fix proxy redirect loops, see [Troubleshooting](../help/troubleshooting.md).

## Check your WordPress Site Address first

Redirect Domain uses your WordPress **Site Address (URL)** directly and has no separate settings screen. Confirm that this address is accurate before you activate the feature.

1. In WordPress Admin, select **Settings** > **General**.
2. Review **Site Address (URL)** and verify that it has the exact protocol (`https://` or `http://`), domain (`www.` or apex domain), and optional port you want visitors to use.
3. If you change **Site Address (URL)**, select **Save Changes** and confirm that your site loads on the updated address before continuing.

## Activate the canonical domain and URL cleanup features

All three features work independently and require no configuration after activation.

1. In WordPress Admin, select **Tools** > **Available Tools**.
2. In the **Redirect Features** table, select **Activate** for each feature your site needs.
   - **Redirect Domain**: Enforces the host, port, and protocol from **Site Address (URL)** across frontend pages, WordPress Admin, the login screen, the REST API, and direct WordPress endpoints. It returns `301` for `GET` and `HEAD` requests and `308` for other HTTP methods.
   - **Trailing Segment Redirect**: Redirects `404` URLs that have one extra trailing path segment (such as `/quarterly-product-update/extra`) with `301` to the matching published parent post while preserving incoming query strings.
   - **Attachment Redirect**: Redirects WordPress media attachment pages with `301` to their published parent post, or to the site homepage when the media item is unattached or its parent post is unpublished.
3. Confirm that WordPress refreshes the screen and displays **Deactivate** under each feature you activated.

![Redirect Features table under Tools > Available Tools showing 404 Log, Auto Redirects, Manual Redirects, and Redirect Domain active with Deactivate links, and Attachment Redirect, Disable Random Redirect, and Trailing Segment Redirect available with Activate links](../reference/features/redirect-features-tools.png)

## How these features run with manual redirects and 404 Log

On frontend requests, PressWOW Redirect evaluates its features in the following order so rules do not conflict:

1. **Manual and automatic redirects**: Published rules under **Tools** > **Redirects** run first.
2. **URL cleanup**: If no rule matches, Trailing Segment Redirect repairs `404` URLs that have one extra trailing segment, and Attachment Redirect redirects media attachment pages.
3. **404 Log**: Only remaining unmatched `404` requests reach 404 Log, so repaired trailing-segment URLs and redirected attachment pages do not appear in your log.
4. **Redirect Domain**: Any remaining request that uses a non-canonical host, port, or protocol redirects to your **Site Address (URL)**. Earlier redirects already use your **Site Address (URL)** for local destinations, so visitors reach the canonical URL in one hop.

## Confirm each redirect on the frontend

Test each feature you activated from a private browser window or a terminal to verify its status code and destination.

### Confirm Redirect Domain

Run the following command to request an alternate host or protocol without following redirects. Replace `http://www.example.com/quarterly-product-update/?ref=docs` with a non-canonical URL for your site.

```bash
curl -I "http://www.example.com/quarterly-product-update/?ref=docs"
```

Confirm that the response returns a single `301` status and a `Location` header pointing to your canonical **Site Address (URL)** with `/quarterly-product-update/?ref=docs` preserved.

### Confirm Trailing Segment Redirect

Run the following command to request a published post URL with one extra trailing segment. Replace `https://example.com/quarterly-product-update/` with a published post URL on your site.

```bash
curl -I "https://example.com/quarterly-product-update/extra?ref=docs"
```

Confirm that the response returns `301` and a `Location` header pointing to `https://example.com/quarterly-product-update/?ref=docs`.

### Confirm Attachment Redirect

Open a media attachment page URL in a private browser window, or run the following command. Replace `example.com` with your domain and `123` with an existing attachment ID on your site.

```bash
curl -I "https://example.com/?attachment_id=123"
```

Confirm that the response returns `301` and a `Location` header pointing to the published parent post, or to your site homepage when the media item is unattached or its parent is unpublished.

## Related pages

Read the reference and troubleshooting pages for full limits and recovery steps:

- Look up status codes, covered endpoints, and HTTPS policy behavior in [Redirect Domain](../reference/features/redirect-domain.md).
- Review matching rules and constraints in [Trailing Segment Redirect](../reference/features/trailing-segment-redirect.md).
- Check parent-post rules and WordPress core canonical behavior in [Attachment Redirect](../reference/features/attachment-redirect.md).
- Resolve reverse-proxy redirect loops and other redirect issues in [Troubleshooting](../help/troubleshooting.md).
