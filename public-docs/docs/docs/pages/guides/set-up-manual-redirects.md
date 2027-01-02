---
# docs-prior-knowledge: Knows how to activate plugins and open Tools in WordPress Admin.
# docs-task: Activate Manual Redirects, create exact and wildcard redirects, understand how overlapping rules take priority, organize redirects with categories, and create redirects from frontend 404 pages.
# docs-goal: Publish working exact and wildcard redirects in WordPress Admin and confirm they send visitors to the right destination in a browser.
# docs-scope: Activating Manual Redirects under Tools > Available Tools, creating exact and * wildcard redirects under Tools > Redirects with Source Path, Target URL autocomplete, HTTP Status Code, and Redirect Categories, a concise practical explanation of which rule wins when rules overlap (exact before wildcard, more specific wildcard first, query strings preserved), creating a redirect from the frontend 404 admin bar, and confirming the redirect in a browser (with optional curl -I header check).
# docs-out-of-scope: Complete matching edge-case specification (link to Manual Redirects reference), conflict resolution (link to Resolve redirect conflicts), or Apache/PHP server internals (link to Developer reference).
# docs-screenshot: ./manual-redirect-editor.png | WordPress 7.2 wp-env (en_US, 1280px, default light admin theme) | Add New Redirect (post-new.php?post_type=pwredir_redirect) with /old-pricing-2025 in Source Path, Pricing typed in Target URL with autocomplete dropdown open for Pricing and plans (/pricing/), and 301 Moved Permanently selected; cropped to Redirect Details and sidebar Publish and Redirect Categories panels.
# docs-screenshot: ./manual-redirects-list.png | WordPress 7.2 wp-env (en_US, 1280px, default light admin theme) | Tools > Redirects (edit.php?post_type=pwredir_redirect) showing exact, wildcard, temporary, and auto-created redirect rows with Source Path, Target URL, HTTP Code, Redirect Categories, and Date columns plus the Categories view link; cropped to the list table and view tabs.
# docs-screenshot: ./frontend-404-toolbar.png | WordPress 7.2 wp-env (en_US, 1280px, default light admin theme) | Frontend 404 URL while signed in as an administrator with Manual Redirects active; cropped to the top WordPress admin bar showing Create Redirect and the top of the 404 page.
title: Set up manual redirects
order: 10
seo:
  description: Create exact and wildcard redirects in WordPress Admin with PressWOW Redirect, understand overlapping rule priority, organize categories, and create rules from 404 pages.
---

Use Manual Redirects in PressWOW Redirect to send visitors from outdated or moved paths to working URLs. You can create exact rules for single URLs, wildcard rules for entire sections, and new redirects directly from frontend 404 pages.

## Prerequisites

Before you start, confirm that your site meets these requirements:

- PressWOW Redirect is active on WordPress 7.2 or later.
- You have administrator access in WordPress Admin.

## Activate Manual Redirects

Activate **Manual Redirects** to enable the **Tools** > **Redirects** screen and the frontend 404 admin bar shortcut.

1. In WordPress Admin, select **Tools** > **Available Tools**.
2. In the **Redirect Features** table, find **Manual Redirects** and select **Activate**.
3. Confirm that **Tools** > **Redirects** appears in the WordPress Admin sidebar menu.

## Create an exact redirect

An exact redirect sends requests for one source path to a specific internal page or external URL.

1. In WordPress Admin, select **Tools** > **Redirects**.
2. Select **Add New Redirect**.
3. In **Redirect Details**, in **Source Path**, enter a root-relative path starting with `/` (for example, `/old-pricing`). PressWOW Redirect rejects full URLs and protected WordPress core paths (`/wp-login.php`, `/wp-admin`, and `/wp-includes`).
4. In **Target URL**, enter the destination using one of these methods.
   - Enter at least two characters of a published post or page title (such as `Pricing`) and select a match from the autocomplete dropdown. Press **Arrow Down** or **Arrow Up** to move through suggestions, and press **Enter** to select one.
   - Enter a root-relative path on your site, such as `/pricing/`.
   - Enter a full external URL, such as `https://example.com/pricing`.
5. In **HTTP Status Code**, for permanent moves, keep **301 Moved Permanently**, or select another code.
   - For temporary campaigns, maintenance, or tests, select **302 Found (Temporary)**.
   - For temporary moves that must keep the original HTTP request method, select **307 Temporary Redirect**.
   - For permanent moves that must keep the original HTTP request method, select **308 Permanent Redirect**.
6. Optional: In the **Redirect Categories** sidebar panel, select an existing category (such as `Site Migration` or `Campaigns`) or select **+ Add New Redirect Category** to create one.
7. In the **Publish** panel, select **Publish**. WordPress displays `Redirect published.` and the redirect starts working immediately.

For complete field behavior and HTTP status code details, read about [Manual Redirects](../reference/features/manual-redirects.md).

![Redirect Details panel showing /old-pricing-2025 in Source Path, Pricing typed in Target URL with an open autocomplete suggestion for Pricing and plans at /pricing/, and 301 Moved Permanently selected in HTTP Status Code, beside the Publish and Redirect Categories sidebar panels](./manual-redirect-editor.png)

## Create a wildcard redirect

Use `*` in **Source Path** to redirect a whole section of your site to one destination without creating a rule for every URL.

1. In WordPress Admin, select **Tools** > **Redirects**.
2. Select **Add New Redirect**.
3. In **Redirect Details**, in **Source Path**, enter a path that includes `*` (for example, `/legacy-docs/*`).
4. In **Target URL**, enter the destination (for example, `/documentation/`).
5. In **HTTP Status Code**, confirm or select the status code you need.
6. Optional: In the **Redirect Categories** sidebar panel, select or create a category.
7. In the **Publish** panel, select **Publish**.

Wildcard rules differ from exact rules in two ways:

- Slash handling: Exact rules ignore trailing slashes, so `/old-pricing` matches both `/old-pricing` and `/old-pricing/`. Wildcard rules preserve every slash in the pattern, so `/legacy-docs/*` matches `/legacy-docs/` and `/legacy-docs/guide`, but does not match `/legacy-docs`.
- Fixed destination: Wildcard rules send every matching request to the exact **Target URL** you enter and do not append the matched path segment.

After you publish your rules, select **Tools** > **Redirects** to review exact, wildcard, and categorized redirects together. To add, rename, or delete categories outside the redirect editor, select **Tools** > **Redirects**, then in the view bar, select **Categories**.

![Redirects list table in WordPress Admin showing Add New Redirect, All, Published, and Categories view links, Search Redirects, Bulk actions, and rows for /old-pricing, /legacy-docs/*, /spring-promo, and /q1-product-update/ with their Target URL, HTTP Code, Redirect Categories, and Date columns](./manual-redirects-list.png)

## Overlapping redirect priority

When more than one published redirect matches the same incoming URL, PressWOW Redirect picks the winning rule in this order:

1. Exact rules always win over wildcard rules.
2. Among wildcard rules, the more specific path (with more literal characters outside `*`) wins over a broader one.

Incoming query strings (such as `?utm_source=newsletter`) pass through automatically to the target URL, so you do not need separate rules for campaign parameters.

When you publish three overlapping rules together, each incoming URL matches as follows:

| Priority | Source Path | Example incoming URL | Winning rule |
| --- | --- | --- | --- |
| 1 | `/docs/special/guide` | `/docs/special/guide` | Exact rule wins over both wildcards |
| 2 | `/docs/special/*` | `/docs/special/faq` | More specific wildcard wins over `/docs/*` |
| 3 | `/docs/*` | `/docs/overview` | Broad wildcard matches remaining `/docs/` paths |

For full matching rules and tiebreakers, read about [Manual Redirects](../reference/features/manual-redirects.md).

## Create a redirect from a frontend 404 page

When you encounter a broken URL on your site, you can turn that 404 page into a redirect from the WordPress admin bar.

1. While signed in as an administrator with **Manual Redirects** active, go to a missing URL on your site.
2. In the WordPress admin bar at the top of the 404 page, select **Create Redirect**. WordPress opens **Add New Redirect** with **Source Path** prefilled from the 404 URL.
3. In **Redirect Details**, in **Target URL**, enter the destination.
4. In **HTTP Status Code**, select the status code you need.
5. Optional: In the **Redirect Categories** sidebar panel, select or create a category.
6. In the **Publish** panel, select **Publish**.

![Frontend WordPress 404 page showing the Create Redirect link in the top WordPress admin bar beside New and the Page not found heading](./frontend-404-toolbar.png)

## Confirm your redirects work

Test each published redirect in a private browser window so browser cache does not hide recent changes.

1. Open a private browser window.
2. Go to the old source URL (such as `https://example.com/old-pricing`).
3. Confirm that the address bar shows the target URL and the browser loads the destination page.

If you also want to check the exact HTTP status code from a terminal, run the following command. The `-I` option fetches only the HTTP response headers; replace `example.com/old-pricing` with your site domain and source path:

```bash
curl -I https://example.com/old-pricing
```

Confirm that the response status line shows your configured status code (such as `HTTP/2 301` or `HTTP/1.1 301`) and that the `Location` header points to your target URL.

## Next steps

Continue with these related guides and reference pages:

- Handle conflicts with published content or redirect warning notices in [Resolve redirect conflicts](./resolve-redirect-conflicts.md).
- Look up every field, matching rule, tiebreaker, and limit in [Manual Redirects](../reference/features/manual-redirects.md).
