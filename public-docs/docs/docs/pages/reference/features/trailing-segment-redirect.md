---
# docs-prior-knowledge: Knows how to open Tools > Available Tools in WordPress Admin.
# docs-task: Look up how Trailing Segment Redirect works, when it triggers, and its exact constraints.
# docs-goal: Predict which 404 URLs Trailing Segment Redirect repairs and which ones fall through to 404 logging.
# docs-scope: Activation, confirmation that the feature has no settings, exact matching requirements (404 only, minimum two slashes, strips one trailing segment, resolves to published viewable post), 301 status code, query string preservation, Site Address origin normalization, execution order (after Manual Redirects, before 404 Log), and limits.
# docs-out-of-scope: Multi-feature setup tutorial (link to Enforce your canonical domain and clean URLs) or PHP class internals.
title: Trailing Segment Redirect
order: 40
seo:
  description: Reference for Trailing Segment Redirect in PressWOW Redirect, explaining how extra trailing path segments redirect to published parent posts with a 301 status.
---

Trailing Segment Redirect repairs `404` URLs that have one extra path segment at the end by redirecting visitors to the published parent post. For example, if `/quarterly-update/` is a published post and a visitor requests `/quarterly-update/extra`, PressWOW Redirect sends a `301` redirect to `/quarterly-update/`.

## Activate or deactivate Trailing Segment Redirect

You can turn Trailing Segment Redirect on or off from WordPress Admin:

1. In WordPress Admin, select **Tools** > **Available Tools**.
2. In the **Redirect Features** table, locate **Trailing Segment Redirect**.
3. To turn the feature on, select **Activate**; to turn it off, select **Deactivate**.

WordPress reloads the screen and updates the feature row status.

## Settings

Trailing Segment Redirect has no configurable settings. When the feature is active, no **Settings** link appears under **Trailing Segment Redirect** in the **Redirect Features** table.

## How matching and redirects work

When a request produces a `404` response, Trailing Segment Redirect evaluates the URL in the following order:

1. Confirms the request is a `404` response. The feature never intercepts live posts, pages, or other valid URLs.
2. Checks that the request path contains at least two `/` characters and a parent path beyond the site root.
3. Trims any trailing slash, strips the final path segment, and checks whether the parent path resolves to a published, publicly viewable post (such as a post, page, or public custom post type).
4. Sends a `301` permanent redirect to the parent post’s canonical permalink.

During the redirect, PressWOW Redirect preserves any incoming query string from the broken request and appends it to the destination URL. It also normalizes the destination scheme, host, and port to match your WordPress **Site Address** configured under **Settings** > **General** > **Site Address (URL)**.

The following table shows how Trailing Segment Redirect handles sample `404` requests when `/quarterly-update/` is a published post, `/draft-post/` is a draft, and `/category/news/` is a category archive.

| Requested `404` URL | Result | Reason |
| --- | --- | --- |
| `/quarterly-update/extra` | `301` redirect to `/quarterly-update/` | Parent path resolves to a published, publicly viewable post. |
| `/quarterly-update/extra/?utm_source=newsletter` | `301` redirect to `/quarterly-update/?utm_source=newsletter` | The feature ignores the trailing slash and preserves the query string. |
| `/quarterly-update/part-1/extra` | Remains `404` | The feature strips only one trailing segment, and `/quarterly-update/part-1/` does not resolve to a published post. |
| `/draft-post/extra` | Remains `404` | The parent post has draft status instead of published status. |
| `/category/news/extra` | Remains `404` | Parent path is a taxonomy archive, not a singular post. |
| `/missing-page` | Remains `404` | Path has fewer than two `/` characters and no parent post. |

## Execution order

Trailing Segment Redirect runs after manual and automatic redirect rules and before **404 Log**:

1. **Manual and automatic redirect rules:** If a published redirect rule matches the requested path, that rule runs first. Trailing Segment Redirect does not override it.
2. **Trailing Segment Redirect:** If no redirect rule matches and WordPress returns a `404`, Trailing Segment Redirect checks whether stripping one trailing segment resolves to a published post.
3. **404 Log:** If Trailing Segment Redirect repairs the URL, the request redirects before **404 Log** runs, so repaired URLs do not appear in your 404 log. Unmatched `404` URLs continue to **404 Log**.

## Limits

Trailing Segment Redirect applies the following constraints:

- Strips only one trailing path segment. URLs with two or more extra segments stay `404` responses.
- Redirects only to published, publicly viewable posts, pages, or public custom post types. The feature ignores draft, private, scheduled, pending, and non-public posts.
- Does not redirect paths whose parent is a category, tag, custom taxonomy, date archive, author archive, or the homepage.
- Never overrides live pages or matching manual and automatic redirect rules.

## Related pages

Use the following pages for multi-feature configuration, manual rules, and `404` logging:

- For a walkthrough of setting up canonical domain and URL cleanup features together, see [Enforce your canonical domain and clean URLs](../../guides/enforce-canonical-domain-and-clean-urls.md).
- For creating exact and wildcard redirect rules that take priority over trailing-segment cleanup, see [Manual Redirects](./manual-redirects.md).
- For reviewing `404` URLs that fall through to logging, see [404 Log](./404-log.md).
