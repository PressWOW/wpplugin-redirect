---
# docs-prior-knowledge: Knows how to open Tools > Available Tools in WordPress Admin.
# docs-task: See all seven PressWOW Redirect features at a glance, learn how feature activation works, and open a feature's reference page.
# docs-goal: Understand how to activate or deactivate individual features under Tools > Available Tools and reach any feature's complete reference.
# docs-scope: Short explanation of the Redirect Features table under Tools > Available Tools (with screenshot), a summary table of all 7 features (name, summary, settings availability, link), and note on activating features independently.
# docs-out-of-scope: Per-feature option tables or step-by-step workflow tutorials (link to individual feature pages and Guides).
# docs-screenshot: redirect-features-tools.png — WordPress 7.2 (en_US, default light Admin theme, 1280px desktop width) at /wp-admin/tools.php#pwredir-features with 404 Log, Auto Redirects, Manual Redirects, and Redirect Domain active and Attachment Redirect, Disable Random Redirect, and Trailing Segment Redirect inactive; cropped to the Redirect Features heading and table.
title: Features
order: 10
seo:
  description: Overview of all seven modular PressWOW Redirect features under Tools > Available Tools, with links to each feature's settings and behavior reference.
---

PressWOW Redirect lists all seven features in the **Redirect Features** table under **Tools** > **Available Tools** in WordPress Admin. You can also reach this section from **Plugins** > **Installed Plugins** by selecting **Settings** next to PressWOW Redirect.

## Feature activation

Every feature starts inactive, and you can activate each one independently. In a feature's row, select **Activate** to enable it, or select **Deactivate** to disable it.

When an active feature has options, a **Settings** link appears next to **Deactivate** and opens its settings panel inline on the same screen. Features that store redirect rules or `404` entries also add their own submenus under **Tools** when active.

![Redirect Features table under Tools > Available Tools in WordPress Admin showing all seven features in alphabetical order: 404 Log and Auto Redirects active with Deactivate and Settings links, Manual Redirects and Redirect Domain active with Deactivate links, and Attachment Redirect, Disable Random Redirect, and Trailing Segment Redirect inactive with Activate links.](./redirect-features-tools.png)

## Feature overview

Select a feature name to open its full reference page, including settings and behavior details.

| Feature | Purpose | Settings |
| --- | --- | --- |
| [Manual Redirects](./manual-redirects.md) | Creates and manages exact and wildcard HTTP redirects (`301`, `302`, `307`, `308`) with Apache `.htaccess` sync and PHP fallback. | None (adds **Tools** > **Redirects**) |
| [Auto Redirects](./auto-redirects.md) | Creates `301` redirects automatically when a published post or page URL changes and updates existing redirect chains. | Inline **Settings** (also enables **Tools** > **Redirects**) |
| [404 Log](./404-log.md) | Records visitor `404` requests with URL, referrer, and user agent, filters common scanner noise, and includes a **Create Redirect** action for logged URLs. | Inline **Settings** (adds **Tools** > **404 Log**) |
| [Trailing Segment Redirect](./trailing-segment-redirect.md) | Redirects `404` URLs that have one extra trailing path segment to the matching published parent post with a `301` redirect. | None |
| [Attachment Redirect](./attachment-redirect.md) | Redirects media attachment pages to the published parent post, or to the homepage for unattached media, with a `301` redirect. | None |
| [Redirect Domain](./redirect-domain.md) | Enforces the domain, port, and protocol configured in WordPress **Site Address** across frontend, admin, login, and REST API requests. | None (uses WordPress **Site Address**) |
| [Disable Random Redirect](./disable-random-redirect.md) | Disables the built-in WordPress 7.2 `/random/` redirect endpoint and rewrite rules so custom redirects can use that path. | None |

For task-oriented walkthroughs that combine these features, see [Guides](../../guides/index.md).
