---
# docs-prior-knowledge: Knows how to open Tools > Available Tools in WordPress Admin.
# docs-task: Look up Auto Redirects settings, monitored post types and triggers, chain update rules, old-slug history cleanup, and interaction with Tools > Redirects.
# docs-goal: Understand exactly when Auto Redirects creates, updates, or clears redirects and how its setting works.
# docs-scope: Activation under Tools > Available Tools; complete 4-column settings table (Redirect Category, default Auto Redirect category created automatically, None option); monitored triggers (published, publicly viewable post types on slug change or parent/hierarchy change across Gutenberg, Classic Editor, Quick Edit, WP-CLI, XML-RPC; drafts/non-viewable/unchanged permalinks skipped); created rule properties (301, relative source and target paths, auto-created marker, category assignment); chain target updates and duplicate prevention; WordPress old-slug history cleanup on trash, permanent delete, and transition to Review; Tools > Redirects management; and limits.
# docs-out-of-scope: Step-by-step walkthrough (link to Track slug changes automatically) or database option/meta keys and Apache .htaccess details (link to Developer reference).
# docs-screenshot: ../../guides/auto-redirects-settings.png | WordPress Admin tools.php?pwredir_settings=auto-redirects#pwredir-feature-auto-redirects with Auto Redirects active and inline Settings expanded showing Redirect Category (Auto Redirect) and Save Settings, 1280px desktop width, en_US light theme.
title: Auto Redirects
order: 20
seo:
  description: Reference for Auto Redirects in PressWOW Redirect, covering its Redirect Category setting, monitored post types, redirect chain updates, and old-slug history cleanup.
---

Auto Redirects creates `301` redirects automatically when the URL slug or parent page of a published post, page, or public custom post type changes. It also updates existing redirect chains to point to the current URL and clears WordPress old-slug history when you remove or pause an auto-created rule.

## Activation and Tools > Redirects

To activate or deactivate Auto Redirects:

1. Select **Tools** > **Available Tools**.
2. In the **Redirect Features** table, find **Auto Redirects**.
3. To turn the feature on, select **Activate**; to turn it off, select **Deactivate**.

Even when Manual Redirects is inactive, activating Auto Redirects enables the shared redirect system, which:

- Registers **Tools** > **Redirects** and **Redirect Categories** in WordPress Admin so you can manage rules.
- Runs redirect matching for published rules so visitors and search engines land on the updated URL automatically.
- Runs conflict checks that move published redirects matching newly published content to the **Review** status and warn when a published redirect conflicts with the WordPress `/random/` endpoint.

Auto Redirects alone does not add the **Create Redirect** link to the admin bar on frontend 404 pages; that link requires Manual Redirects to be active.

## Settings

To configure Auto Redirects:

1. Select **Tools** > **Available Tools**.
2. In the **Redirect Features** table, under **Auto Redirects**, select **Settings**.
3. From the **Redirect Category** menu, select a category or **None**.
4. Select **Save Settings**. WordPress reloads the screen and displays a **Settings saved.** notice.

![Auto Redirects row under Tools > Available Tools with the inline Settings panel expanded, showing the Redirect Category menu set to Auto Redirect, help text explaining automatic category creation, and the Save Settings button.](../../guides/auto-redirects-settings.png)

Auto Redirects has one setting, which controls the category assigned to newly auto-created rules.

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **Redirect Category** | **Auto Redirect** | Any existing **Redirect Category** term, or **None**. Defaults to **Auto Redirect** unless you save **None**. | Assigns the chosen category to every newly auto-created redirect. Changing this setting affects subsequent auto-created rules only and does not recategorize existing redirects. |

If you have not saved a category setting yet, PressWOW Redirect creates and selects the Auto Redirect category on the first WordPress Admin request after activation, or on demand during a non-admin slug change. If you save **None**, PressWOW Redirect keeps that choice and does not reselect **Auto Redirect**.

## Automatic redirect triggers

Auto Redirects monitors all published, publicly viewable post types: posts, pages, and public custom post types. It triggers when either of these permalink changes happens:

- You change the URL slug.
- You change the parent of a page or hierarchical custom post type so the permalink path changes.

Auto Redirects tracks permalink changes made through:

- Gutenberg (Block Editor and REST API saves)
- Classic Editor
- Quick Edit
- WP-CLI (`wp post update`)
- XML-RPC

Auto Redirects skips saves in these cases:

- The saved item is a redirect entry.
- The post is not published (draft, pending, private, scheduled, or unpublished during the save).
- The post type is not publicly viewable.
- The permalink does not change, such as when you edit a title or body content without changing the slug or parent.

Each auto-created redirect has these values:

- **HTTP Status Code:** `301 Moved Permanently`
- **Source Path:** Root-relative old permalink path (for example, `/old-slug/` or `/first-parent/child-page/`)
- **Target URL:** Root-relative new permalink path (for example, `/new-slug/` or `/second-parent/child-page/`)
- **Redirect Category:** The category configured in Auto Redirects settings
- **Status:** **Published**
- **Auto-created indicator:** A circular refresh icon with the **Auto-created** tooltip next to the status code in the **HTTP Code** column on **Tools** > **Redirects**, and the note “This redirect was auto-created when a post slug was changed.” inside the **Redirect Details** meta box

## Redirect chain updates and duplicate prevention

When a post or page URL changes more than once, Auto Redirects updates existing rules to prevent multi-hop chains and duplicate entries:

- **Chain collapse:** Suppose an existing published redirect points from `/v1/` to `/v2/`. When the permalink of the post at `/v2/` changes to `/v3/`, Auto Redirects updates the existing `/v1/` rule so its **Target URL** is `/v3/` and creates a `/v2/` to `/v3/` redirect. Visitors and search engines reach `/v3/` in one hop instead of two.
- **Duplicate prevention:** If a published redirect already exists for the old **Source Path**, Auto Redirects does not create a second rule for that path. It still updates any existing published redirects whose **Target URL** matches the old URL so they point to the updated path.

## WordPress old-slug history cleanup

WordPress keeps a record of previous post slugs so old URLs continue to redirect automatically. If you remove or pause an auto-created redirect without clearing that history, WordPress can still redirect the old URL in the background.

When you move an auto-created redirect to Trash or permanently delete it, or when it moves to **Review**, Auto Redirects clears the matching old-slug history from these posts:

- The original post whose slug change created the redirect
- Any other post whose current permalink matches that redirect’s **Target URL**

Manually created redirects do not trigger this cleanup.

## Limits

Auto Redirects has these limits:

- **Post types only:** Auto Redirects monitors permalink changes on published, publicly viewable posts, pages, and custom post types. It does not monitor taxonomy term slug changes (categories, tags, or custom taxonomies) or global permalink structure changes under **Settings** > **Permalinks**.
- **Deactivation behavior:** Deactivating Auto Redirects stops monitoring permalink changes. Existing published redirects stay active if Manual Redirects is still active. When both Auto Redirects and Manual Redirects are inactive, PressWOW Redirect stops serving redirects.
- **Initial status code:** Auto-created rules always start as `301 Moved Permanently`. To switch a rule to `302`, `307`, or `308`, edit it under **Tools** > **Redirects**.
- **Protected WordPress paths:** PressWOW Redirect blocks paths starting with `/wp-login.php`, `/wp-admin`, or `/wp-includes` as redirect sources.

## Related pages

- Read [Track slug changes automatically](../../guides/track-slug-changes-automatically.md) for a walkthrough of activating Auto Redirects, choosing a category, and verifying chain updates.
- Read [Manual Redirects](./manual-redirects.md) for exact and wildcard matching rules and **Tools** > **Redirects** controls.
- Read [Resolve redirect conflicts](../../guides/resolve-redirect-conflicts.md) for handling redirects moved to the **Review** status and `/random/` conflict warnings.
- Read [Developer reference](../developer.md) for stored options, meta keys, server internals, WordPress Abilities API endpoints, and PHP hooks.
