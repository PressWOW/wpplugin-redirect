---
# docs-prior-knowledge: Uses Manual Redirects or Auto Redirects under Tools > Redirects.
# docs-task: Resolve redirects moved to the Review status after publishing conflicting content, and clear /random/ shadowing warnings.
# docs-goal: Keep published pages reachable while deciding whether to edit, delete, or republish conflicting redirects, and eliminate /random/ conflicts.
# docs-scope: Recognizing the Review warning notice on Tools > Redirects, inspecting redirects in the Review view, deciding how to resolve exact and wildcard conflicts with published posts or pages, and resolving WordPress 7.2 /random/ endpoint shadowing warnings with Disable Random Redirect.
# docs-out-of-scope: Creating normal redirects (link to Set up manual redirects) or Abilities API conflict diagnostics (link to Developer reference).
# docs-screenshot: ./redirect-conflict-review.png | WordPress 7.2 wp-env (en_US, 1280px, default light admin theme) | Tools > Redirects (edit.php?post_type=pwredir_redirect&post_status=pwredir_review) showing the Review warning notice, Review (1) status filter selected, and the conflicting /spring-promo redirect row; cropped to the screen header, warning banner, view tabs, and list table.
# docs-screenshot: ./random-shadow-warning.png | WordPress 7.2 wp-env (en_US, 1280px, default light admin theme) | Tools > Redirects (edit.php?post_type=pwredir_redirect) with a published /random/ redirect while Disable Random Redirect is inactive, showing the shadowing warning notice with the Manage Disable Random Redirect link and the published list table; cropped to the screen header, warning banner, view tabs, and list table.
title: Resolve redirect conflicts
order: 50
seo:
  description: Review and resolve redirects paused by PressWOW Redirect conflict checks when published content shares a URL or a rule shadows WordPress /random/.
---

PressWOW Redirect monitors your site for two kinds of redirect conflicts: rules moved to the **Review** queue because they collide with published posts or pages, and rules that overlap the built-in `/random/` endpoint in WordPress 7.2.

## Prerequisites

Before you start, confirm that your site meets these requirements:

- **Manual Redirects** or **Auto Redirects** is active under **Tools** > **Available Tools**.
- You have administrator access (`manage_options` capability) in WordPress Admin.

## How PressWOW Redirect handles content conflicts

When you publish a post, page, or public custom post type whose URL matches a published exact or wildcard redirect, PressWOW Redirect moves that redirect to the inactive **Review** status. The same check runs when you publish a wildcard redirect whose pattern matches an existing published post, page, or public custom post type.

Moving a conflicting redirect to **Review** removes the rule from Apache `.htaccess` and from PHP redirect matching. Your live page stays reachable while you decide whether to keep the page or the redirect.

## Inspect and resolve redirects in the Review queue

Whenever a conflict notice appears on **Tools** > **Redirects**, check the **Review** queue.

1. In WordPress Admin, select **Tools** > **Redirects**.
2. Look for the warning banner at the top of the list (for example, `1 redirect needs review — a post was published at the same URL as the redirect source. View`).
3. In the warning banner, select **View**, or in the view bar, select **Review**. WordPress filters the list to show only redirects held for review.

![Redirects list screen in WordPress Admin showing the warning banner that 1 redirect needs review with a View link, the Review (1) filter selected in the view bar, and one row for /spring-promo pointing to /quarterly-product-update/ with status 302 Found (Temporary) and category Campaigns](./redirect-conflict-review.png)

4. Select a redirect’s **Source Path** to open it in the redirect editor.
5. Choose one of three ways to resolve the conflict.
   - If you want to keep the live content and remove the redirect, in the **Publish** panel, select **Move to Trash**. If **Auto Redirects** created the rule, PressWOW Redirect already removed the matching `_wp_old_slug` metadata from the original post when it moved the redirect to **Review**, so WordPress does not redirect visitors away from the new page.
   - If you want to keep the live content and narrow a wildcard redirect, in **Redirect Details**, edit **Source Path** so the wildcard pattern no longer matches the published post or page, then in the **Publish** panel, select **Publish**.
   - If you want to keep the redirect instead of the live content, open the conflicting post or page, change its URL slug or unpublish it, then return to the redirect and, in the **Publish** panel, select **Publish**.

Repeat steps 4 and 5 for each remaining redirect in the **Review** view.

## Clear WordPress `/random/` endpoint shadowing warnings

WordPress 7.2 includes a built-in random content endpoint at `/random/` (or at a custom slug configured in the `wp_random_base` option). When that built-in endpoint is enabled and you have a published exact or wildcard redirect matching the same path, PressWOW Redirect shows a warning banner on **Tools** > **Redirects** and right after you save the rule.

The warning appears because `?s=` search queries sent to `/random/` still trigger the built-in WordPress random redirect before template redirects run.

![Redirects list screen in WordPress Admin showing the warning banner that a published redirect matches the built-in random content endpoint (/random/) with a Manage Disable Random Redirect link, and four published rows starting with /random/ pointing to /quarterly-product-update/](./random-shadow-warning.png)

Resolve the warning in one of two ways:

### Option 1: Disable the built-in WordPress random redirect

If your site does not use the built-in WordPress `/random/` feature and you want your custom redirect to handle that path, use this option.

1. In the warning banner on **Tools** > **Redirects**, select **Manage Disable Random Redirect**. WordPress opens **Tools** > **Available Tools** and scrolls to the **Disable Random Redirect** row.
2. In the **Disable Random Redirect** row, select **Activate**. WordPress reloads the screen, disables the built-in `/random/` endpoint, and flushes rewrite rules automatically.

### Option 2: Change the redirect’s Source Path

If you want to keep the built-in WordPress `/random/` endpoint active, use this option.

1. In WordPress Admin, select **Tools** > **Redirects**.
2. Select the published redirect whose **Source Path** matches `/random/` (or your site’s custom `wp_random_base` slug).
3. In **Redirect Details**, change **Source Path** to a path that does not match `/random/`.
4. In the **Publish** panel, select **Update**.

## Confirm resolved conflicts

After you finish your edits, verify the admin screen and each affected URL.

1. In WordPress Admin, select **Tools** > **Redirects**.
2. Confirm that neither the **Review** warning banner nor the `/random/` shadowing warning appears, and that no **Review** filter link with a nonzero count remains in the view bar.
3. Open each affected URL in a private browser window and confirm the expected outcome.
   - If you kept the live content, the page loads directly with an HTTP `200` response.
   - If you kept or updated the redirect, the browser opens the target URL with your configured HTTP status code (`301`, `302`, `307`, or `308`).

## Related pages

See these related pages for more detail:

- Learn about disabling the built-in WordPress `/random/` endpoint and automatic rewrite flushes in [Disable Random Redirect](../reference/features/disable-random-redirect.md).
- Read about redirect fields, wildcard matching, and conflict rules in [Manual Redirects](../reference/features/manual-redirects.md).
- Check how Apache `.htaccess` rules update and which rule wins when paths overlap in [Verify .htaccess sync and matching order](./verify-htaccess-and-matching-order.md).
- Diagnose persistent redirect notices or unexpected status codes in [Troubleshooting](../help/troubleshooting.md).
