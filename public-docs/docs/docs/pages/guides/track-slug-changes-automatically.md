---
# docs-prior-knowledge: Knows how to open Tools > Available Tools and edit posts or pages in WordPress.
# docs-task: Activate Auto Redirects, select a category for auto-created rules, and verify automatic 301 redirects and chain updates when a post or page URL changes.
# docs-goal: Have Auto Redirects active so permalink changes create 301 redirects and update existing redirect chains without manual work.
# docs-scope: Activating Auto Redirects, configuring Redirect Category in its inline settings, changing a published post slug or page parent, verifying the created redirect under Tools > Redirects, confirming chain updates on subsequent slug changes, and understanding what happens when trashing an auto-created redirect.
# docs-out-of-scope: Full Auto Redirects reference details and _wp_old_slug mechanics (link to Auto Redirects reference) or manual wildcard redirects (link to Set up manual redirects).
# docs-screenshot: ./auto-redirects-settings.png | WordPress 7.2 wp-env (en_US, 1280px, default light admin theme) | Tools > Available Tools (tools.php?pwredir_settings=auto-redirects#pwredir-feature-auto-redirects) with Auto Redirects active and inline Settings panel expanded showing Redirect Category set to Auto Redirect and the Save Settings button.
title: Track slug changes automatically
order: 30
seo:
  description: Configure Auto Redirects in PressWOW Redirect to create 301 redirects and update redirect chains automatically when published post or page URLs change.
---

Use Auto Redirects in PressWOW Redirect to create `301` redirects automatically when the URL slug or parent page of a published post, page, or public custom post type changes. When a URL changes more than once, Auto Redirects updates earlier redirects to point straight to the final destination.

## Prerequisites

Before you start, confirm that your site meets these requirements:

- PressWOW Redirect is active on WordPress 7.2 or later.
- You have administrator access (`manage_options` capability) in WordPress Admin.

Auto Redirects works on its own. Activating it enables **Tools** > **Redirects**, Apache `.htaccess` sync, and WordPress PHP fallback even if Manual Redirects is inactive.

## Activate Auto Redirects and choose a redirect category

Activate Auto Redirects and choose which category PressWOW Redirect assigns to rules created by slug or parent-page changes.

1. In WordPress Admin, select **Tools** > **Available Tools**.
2. In the **Redirect Features** table, find **Auto Redirects** and select **Activate**. WordPress refreshes the screen and adds **Tools** > **Redirects** to the sidebar menu.
3. Under **Auto Redirects**, select **Settings** to expand the inline settings panel.
4. In **Redirect Category**, keep the default **Auto Redirect** category (created automatically on your first WordPress Admin load), or select another category or **None** to leave auto-created redirects uncategorized.
5. Select **Save Settings**. WordPress reloads the screen and shows a **Settings saved.** notice.

![Auto Redirects row under Tools > Available Tools with the inline Settings panel expanded, showing the Redirect Category menu set to Auto Redirect, help text explaining automatic category creation, and the Save Settings button](./auto-redirects-settings.png)

For the full **Redirect Category** specification and supported post types, read about [Auto Redirects](../reference/features/auto-redirects.md).

## Test an automatic slug-change redirect

Rename a published post or page to confirm that Auto Redirects records the old URL automatically.

1. Open any published post or page in Gutenberg, Classic Editor, or Quick Edit. Drafts, private posts, and scheduled posts do not trigger automatic redirects.
2. Change its URL slug (for example, from `q1-product-update` to `quarterly-product-update`), or change the parent page of a published page so its URL path changes.
3. Select **Save** or **Update**.
4. Select **Tools** > **Redirects** and confirm that a published `301` redirect appears from `/q1-product-update/` to `/quarterly-product-update/`, marked with the circular refresh icon (**Auto-created**) in the **HTTP Code** column and assigned to your chosen category.

## Verify automatic redirect chain updates

If you rename the same post or page again, Auto Redirects updates existing rules so visitors and search engines do not follow a multi-hop chain.

1. Open the same published post or page again.
2. Change its URL slug from `quarterly-product-update` to `product-updates`.
3. Select **Save** or **Update**.
4. Select **Tools** > **Redirects** and inspect the rules for that post.
   - The **Target URL** of the existing `/q1-product-update/` rule changes to `/product-updates/`.
   - A second rule points from `/quarterly-product-update/` to `/product-updates/`.

Both old URLs reach `/product-updates/` in a single `301` hop instead of chaining through the intermediate slug.

## Automatic old-slug cleanup

WordPress records past post slugs in its old-slug history so it can redirect moved posts automatically. If you later move an auto-created redirect to Trash, delete it permanently, or leave it paused in **Review** after publishing content at that path, PressWOW Redirect also clears the matching WordPress old-slug history. Clearing that history prevents WordPress from keeping a hidden redirect active after you remove or pause the rule.

For details about old-slug cleanup and duplicate handling, see [Auto Redirects](../reference/features/auto-redirects.md).

## Confirm the redirect on the frontend

Test the original URL from a browser or terminal to verify that it returns a `301` redirect straight to the final destination.

- **In a browser**: Open a private browser window, go to the original URL (such as `https://example.com/q1-product-update/`), and confirm that the address bar changes to `https://example.com/product-updates/` and the page loads.
- **In a terminal**: Run the following command to inspect the response headers without following the redirect. Replace `example.com/q1-product-update/` with your domain and original path.

  ```bash
  curl -I https://example.com/q1-product-update/
  ```

  Confirm that the response status line shows `HTTP/2 301` (or `HTTP/1.1 301`) and that the `Location` header points directly to `https://example.com/product-updates/`.

## Related pages

Continue with these related guides and reference pages:

- Look up every setting, monitored editing context, and limit in [Auto Redirects](../reference/features/auto-redirects.md).
- Create exact or wildcard rules by hand in [Set up manual redirects](./set-up-manual-redirects.md).
- Resolve rules paused in **Review** or `/random/` warnings in [Resolve redirect conflicts](./resolve-redirect-conflicts.md).
- Check `.htaccess` synchronization and rule priority in [Verify .htaccess sync and matching order](./verify-htaccess-and-matching-order.md).
