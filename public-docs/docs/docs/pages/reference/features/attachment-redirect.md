---
# docs-prior-knowledge: Knows how to open Tools > Available Tools in WordPress Admin.
# docs-task: Look up how Attachment Redirect handles attached and unattached media pages and interacts with WordPress core.
# docs-goal: Understand where attachment pages redirect and why core file redirects are suppressed.
# docs-scope: Activation, confirmation that the feature has no settings, 301 redirect destination rules (published viewable parent post vs. homepage fallback), suppression of core canonical attachment redirects, Site Address origin normalization, execution order, and limits.
# docs-out-of-scope: Multi-feature setup tutorial (link to Enforce your canonical domain and clean URLs) or media library management.
title: Attachment Redirect
order: 50
seo:
  description: Reference for Attachment Redirect in PressWOW Redirect, covering 301 redirects from WordPress attachment pages to published parent posts or the homepage.
---

Attachment Redirect sends a `301` permanent redirect for WordPress attachment pages so visitors and search engines do not land on thin media wrapper pages. Each attachment page redirects to its published parent post or to the site homepage.

## Activate Attachment Redirect

You can activate or deactivate Attachment Redirect independently of other PressWOW Redirect features.

1. In WordPress Admin, select **Tools** > **Available Tools**.
2. In the **Redirect Features** table, find the **Attachment Redirect** row.
3. To turn the feature on, select **Activate**; to turn it off, select **Deactivate**. WordPress reloads the screen and updates the row state.

Attachment Redirect has no configurable settings. After you activate it, no **Settings** link appears in the **Attachment Redirect** row.

## Redirect destination rules

When a visitor or crawler requests a WordPress attachment page, Attachment Redirect chooses the `301` destination from the parent post state:

| Attachment state | Redirect destination | HTTP status |
| --- | --- | --- |
| Attached to a published, publicly viewable parent post | Parent post URL | `301` |
| Unattached (uploaded directly to the Media Library) | Site homepage (`/`) | `301` |
| Parent post is a draft, pending review, scheduled, private, or in the trash | Site homepage (`/`) | `301` |
| Parent post belongs to a non-viewable post type | Site homepage (`/`) | `301` |

Before sending the redirect, Attachment Redirect normalizes local destinations to the WordPress Site Address origin configured under **Settings** > **General** > **Site Address (URL)**, using its scheme, host, and optional port. The path, query string, and URL fragment stay unchanged.

## Interaction with WordPress core and other features

Attachment Redirect applies during frontend requests alongside WordPress core and other PressWOW Redirect features:

- **WordPress core canonical redirects:** Attachment Redirect suppresses WordPress core's canonical redirect for attachment pages so PressWOW Redirect controls the destination consistently instead of letting WordPress redirect to another URL or media file. Canonical redirects for regular posts, pages, and archives are unaffected.
- **Manual and automatic redirect rules:** Manual and automatic redirect rules run before Attachment Redirect. If you publish a matching rule under **Tools** > **Redirects** for a specific attachment URL, that rule takes precedence.
- **404 Log:** Attachment Redirect runs before 404 Log, so redirected attachment pages do not appear in the 404 log.
- **Direct media files:** Requests for direct file URLs (such as `/wp-content/uploads/example.jpg`) bypass WordPress attachment pages and continue serving the file directly.

## Limits

Attachment Redirect handles attachment pages in PHP with fixed redirect behavior:

- **Fixed status code:** Every attachment redirect returns HTTP `301`. To use a different status code or custom destination for a specific attachment URL, create an explicit rule in [Manual Redirects](./manual-redirects.md).
- **PHP execution only:** Attachment Redirect does not write Apache `.htaccess` rules. WordPress evaluates and sends the redirect in PHP.
- **No media file changes:** Deactivating Attachment Redirect stops attachment page redirects without modifying uploaded files or Media Library records.

## Related pages

Use these pages to configure related PressWOW Redirect features:

- See [Enforce your canonical domain and clean URLs](../../guides/enforce-canonical-domain-and-clean-urls.md) for activating Attachment Redirect alongside Redirect Domain and Trailing Segment Redirect.
- See [Trailing Segment Redirect](./trailing-segment-redirect.md) for repairing 404 URLs that have an extra trailing path segment.
- See [Manual Redirects](./manual-redirects.md) for overriding an individual attachment page with a custom destination or status code.
