---
# docs-prior-knowledge: Knows how to open Tools > Available Tools and edit posts or pages in WordPress.
# docs-task: Activate Auto Redirects, select a category for auto-created rules, and verify automatic 301 redirects and chain updates when a post or page URL changes.
# docs-goal: Have Auto Redirects active so permalink changes create 301 redirects and update existing redirect chains without manual work, verified in WordPress Admin and the browser.
# docs-scope: Activating Auto Redirects, configuring Redirect Category in its inline settings, changing a published post slug or page parent, verifying the created redirect under Tools > Redirects, confirming chain updates on subsequent slug changes, understanding automatic old-slug history cleanup when trashing or pausing a rule, and confirming the redirect in a browser. Zero .htaccess or _wp_old_slug mentions.
# docs-out-of-scope: Full Auto Redirects reference details (link to Auto Redirects reference), internal meta keys (link to Developer reference), or manual wildcard redirects (link to Set up manual redirects).
# docs-screenshot: ./auto-redirects-settings.png | WordPress 7.2 wp-env (en_US, 1280px, default light admin theme) | Tools > Available Tools (tools.php?pwredir_settings=auto-redirects#pwredir-feature-auto-redirects) with Auto Redirects active and inline Settings panel expanded showing Redirect Category set to Auto Redirect and the Save Settings button.
title: Track slug changes automatically
order: 20
seo:
  description: Activate Auto Redirects in PressWOW Redirect to create 301 redirects and update redirect chains automatically when published post or page URLs change.
---

Use Auto Redirects in PressWOW Redirect to create `301` redirects automatically when the URL slug or parent page of a published post, page, or public custom post type changes. When a URL changes more than once, Auto Redirects updates earlier redirects so they point straight to the final destination.

## Prerequisites

Before you start, confirm that your site meets these requirements:

- PressWOW Redirect is active on WordPress 7.2 or later.
- You have administrator access in WordPress Admin.

Auto Redirects works on its own. Activating it enables **Tools** > **Redirects** and runs your redirects automatically even if Manual Redirects is inactive.

## Activate Auto Redirects and choose a redirect category

Activate Auto Redirects and choose which category PressWOW Redirect assigns to rules created by slug or parent-page changes.

1. In WordPress Admin, select **Tools** > **Available Tools**.
2. In the **Redirect Features** table, find **Auto Redirects** and select **Activate**. WordPress refreshes the screen and adds **Tools** > **Redirects** to the sidebar menu.
3. Under **Auto Redirects**, select **Settings** to expand the inline settings panel.
4. In **Redirect Category**, keep the default **Auto Redirect** category (created automatically on your first WordPress Admin load) or select another category. To leave auto-created redirects uncategorized, select **None**.
5. Select **Save Settings**. WordPress reloads the screen and shows a **Settings saved.** notice.

![Auto Redirects row under Tools > Available Tools with the inline Settings panel expanded, showing the Redirect Category menu set to Auto Redirect, help text explaining automatic category creation, and the Save Settings button](./auto-redirects-settings.png)

For details about the **Redirect Category** setting and supported post types, see [Auto Redirects](../reference/features/auto-redirects.md).

## Test an automatic slug-change redirect

Rename a published post or page to confirm that Auto Redirects records the old URL automatically.

1. Open any published post or page in Gutenberg, Classic Editor, or Quick Edit. Drafts, private posts, and scheduled posts do not trigger automatic redirects.
2. Change its URL slug (for example, from `q1-product-update` to `quarterly-product-update`), or change the parent page of a published page so its URL path changes.
3. Select **Save** or **Update**.
4. Select **Tools** > **Redirects**. Confirm that the table lists a published `301` redirect from `/q1-product-update/` to `/quarterly-product-update/` with the circular refresh icon (**Auto-created**) in the **HTTP Code** column and your chosen category.

## Verify automatic redirect chain updates

Rename the same post or page again to verify that Auto Redirects updates existing rules so visitors and search engines do not follow a multi-hop chain.

1. Open the same published post or page again.
2. Change its URL slug from `quarterly-product-update` to `product-updates`.
3. Select **Save** or **Update**.
4. Select **Tools** > **Redirects** and inspect the rules for that post or page.
   - The **Target URL** of the existing `/q1-product-update/` rule changes to `/product-updates/`.
   - A second rule points from `/quarterly-product-update/` to `/product-updates/`.

Both old URLs redirect to `/product-updates/` in a single `301` hop instead of chaining through the intermediate slug.

## Automatic old-slug history cleanup

WordPress keeps a history of past post slugs so it can redirect moved posts automatically. If you later move an auto-created redirect to Trash, delete it permanently, or leave it paused in **Review** after publishing content at that path, PressWOW Redirect also clears the matching WordPress old-slug history. Clearing that history prevents WordPress from keeping a hidden redirect active after you remove or pause the rule.

For details about old-slug cleanup and duplicate handling, see [Auto Redirects](../reference/features/auto-redirects.md).

## Confirm the redirect

Test the original URL in a private browser window to verify that it redirects straight to the final destination.

1. Open a private browser window so cached redirects do not affect the test.
2. Go to the original URL (such as `https://example.com/q1-product-update/`).
3. Confirm that the address bar changes to `https://example.com/product-updates/` and that the updated page loads.

Optional: If you want to verify the `301` status code from a terminal without following the redirect, run the following command. The `-I` option requests response headers only. Replace `example.com/q1-product-update/` with your domain and original path.

```bash
curl -I https://example.com/q1-product-update/
```

Confirm that the response status line shows `HTTP/2 301` (or `HTTP/1.1 301`) and that the `Location` header points directly to `https://example.com/product-updates/`.

## Related pages

Continue with these related guides and reference pages:

- Read about every setting, supported editor, and limit in [Auto Redirects](../reference/features/auto-redirects.md).
- Create exact or wildcard rules manually in [Set up manual redirects](./set-up-manual-redirects.md).
- Resolve rules paused in **Review** or other redirect conflict warnings in [Resolve redirect conflicts](./resolve-redirect-conflicts.md).
