---
# docs-prior-knowledge: Knows how to activate plugins and open Tools in WordPress Admin.
# docs-task: Activate Manual Redirects, create exact and wildcard redirects, categorize them, and create redirects from frontend 404 pages.
# docs-goal: Publish working exact and wildcard redirects in WordPress Admin and confirm they redirect visitors with the expected HTTP status code.
# docs-scope: Activating Manual Redirects under Tools > Available Tools, creating redirects under Tools > Redirects with Source Path, Target URL autocomplete, HTTP Status Code, and Redirect Categories, wildcard rules (*), creating a redirect from the frontend 404 admin bar, and verifying redirect behavior.
# docs-out-of-scope: Complete matching specification and edge cases (link to Manual Redirects reference), .htaccess deep dive (link to Verify .htaccess sync and matching order), or conflict resolution (link to Resolve redirect conflicts).
# docs-screenshot: ./manual-redirect-editor.png | WordPress 7.2 wp-env (en_US, 1280px, default light admin theme) | Add New Redirect (post-new.php?post_type=pwredir_redirect) with /old-pricing-2025 in Source Path, Pricing typed in Target URL with autocomplete dropdown open for Pricing and plans (/pricing/), and 301 Moved Permanently selected; cropped to Redirect Details and sidebar Publish and Redirect Categories panels.
# docs-screenshot: ./manual-redirects-list.png | WordPress 7.2 wp-env (en_US, 1280px, default light admin theme) | Tools > Redirects (edit.php?post_type=pwredir_redirect) showing exact, wildcard, temporary, and auto-created redirect rows with Source Path, Target URL, HTTP Code, Redirect Categories, and Date columns plus the Categories view link; cropped to the list table and view tabs.
# docs-screenshot: ./frontend-404-toolbar.png | WordPress 7.2 wp-env (en_US, 1280px, default light admin theme) | Frontend 404 URL while signed in as an administrator with Manual Redirects active; cropped to the top WordPress admin bar showing Create Redirect and the top of the 404 page.
title: Set up manual redirects
order: 10
seo:
  description: Create exact and wildcard HTTP redirects in WordPress Admin with PressWOW Redirect, use Target URL search, organize categories, and create rules from 404 pages.
---

Use Manual Redirects in PressWOW Redirect to send visitors from outdated or moved paths to working URLs. You can create exact rules for single URLs, wildcard rules for entire sections, and new redirects directly from frontend 404 pages.

## Prerequisites

Before you start, confirm that your site meets these requirements:

- PressWOW Redirect is active on WordPress 7.2 or later.
- You have administrator access (`manage_options` capability) in WordPress Admin.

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
   - Enter at least two characters of a published post or page title (such as `Pricing`) and select a match from the autocomplete dropdown. You can move through suggestions with **Arrow Down** and **Arrow Up** and press **Enter** to select one.
   - Enter a root-relative path on your site, such as `/pricing/`.
   - Enter a full external URL, such as `https://example.com/pricing`.
5. In **HTTP Status Code**, keep **301 Moved Permanently** for permanent moves, or select another code for your use case.
   - For temporary campaigns, maintenance, or tests, select **302 Found (Temporary)**.
   - For temporary moves that must keep the original HTTP request method, select **307 Temporary Redirect**.
   - For permanent moves that must keep the original HTTP request method, select **308 Permanent Redirect**.
6. Optional: In the **Redirect Categories** sidebar panel, select an existing category (such as `Site Migration` or `Campaigns`) or select **+ Add New Redirect Category** to create one.
7. In the **Publish** panel, select **Publish**. WordPress displays `Redirect published.`, activates the rule, and syncs it to `.htaccess` when Apache `.htaccess` is writable.

For complete field behavior and HTTP status code details, read about [Manual Redirects](../reference/features/manual-redirects.md).

![Redirect Details meta box showing /old-pricing-2025 in Source Path, Pricing typed in Target URL with an open autocomplete suggestion for Pricing and plans at /pricing/, and 301 Moved Permanently selected in HTTP Status Code, beside the Publish and Redirect Categories sidebar panels](./manual-redirect-editor.png)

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

- **Slash handling**: Exact rules ignore trailing slashes, so `/old-pricing` matches both `/old-pricing` and `/old-pricing/`. Wildcard rules preserve every slash in the pattern, so `/legacy-docs/*` matches `/legacy-docs/` and `/legacy-docs/guide`, but does not match `/legacy-docs`.
- **Fixed destination**: Wildcard rules send every matching request to the exact **Target URL** you enter and do not append the matched path segment.

After you publish your rules, select **Tools** > **Redirects** to review exact, wildcard, and categorized redirects together. To add, rename, or delete categories outside the redirect editor, select **Tools** > **Redirects**, then in the view bar, select **Categories**.

![Redirects list table in WordPress Admin showing Add New Redirect, All, Published, and Categories view links, Search Redirects, Bulk actions, and rows for /old-pricing, /legacy-docs/*, /spring-promo, and /q1-product-update/ with their Target URL, HTTP Code, Redirect Categories, and Date columns](./manual-redirects-list.png)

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

Verify each published redirect from a browser or terminal to make sure it sends visitors to the right target with the expected HTTP status code.

- **In a browser**: Open a private browser window, go to the old source URL (such as `https://example.com/old-pricing`), and confirm that the address bar changes to the target URL and loads the destination page.
- **In a terminal**: Run the following command to inspect the response headers without following the redirect. Replace `example.com/old-pricing` with your site domain and source path.

```bash
curl -I https://example.com/old-pricing
```

Confirm that the response status line shows your configured HTTP status code (such as `HTTP/2 301` or `HTTP/1.1 301`) and that the `Location` header points to your target URL.

## Next steps

Continue with these related guides and reference pages:

- Learn how Apache `.htaccess` sync and rule priority work in [Verify .htaccess sync and matching order](./verify-htaccess-and-matching-order.md).
- Handle conflicts with published content or `/random/` warnings in [Resolve redirect conflicts](./resolve-redirect-conflicts.md).
- Look up every field, matching rule, `.htaccess` detail, and limit in [Manual Redirects](../reference/features/manual-redirects.md).
