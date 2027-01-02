---
# docs-prior-knowledge: Familiar with WordPress Admin; new to PressWOW Redirect.
# docs-task: Understand what PressWOW Redirect does for a WordPress site, how its workflow fits together, and choose where to go next.
# docs-goal: Know the plugin's user-facing capabilities and navigate directly to Guides, Reference, or Help.
# docs-scope: Plain user-first opening summary covering manual and automatic redirects, 404 monitoring and one-click redirect creation, conflict protection when published content uses an old URL, and canonical and clean URL tools; short 3-part workflow overview; and cards routing to Guides, Reference, and Help. Zero .htaccess or server-file details.
# docs-out-of-scope: Detailed setup steps (Guides), full settings tables, Apache .htaccess mechanics, or developer schemas (Reference), or links to the draft Getting started page.
title: PressWOW Redirect
seo:
  description: Documentation for PressWOW Redirect, a WordPress plugin for manual and automatic redirects, 404 error logging, conflict protection, and canonical URL tools.
---

PressWOW Redirect manages manual and automatic redirects, monitors `404` errors so you can create redirects in one click, protects published content from conflicting rules, and keeps your site on canonical URLs. The plugin has seven independent features, so you activate only what your site needs.

## How PressWOW Redirect works

You manage PressWOW Redirect under **Tools** in WordPress Admin.

### Feature activation in Available Tools

Select **Tools** > **Available Tools** and locate the **Redirect Features** section. Activate any combination of the seven features, including **Manual Redirects**, **Auto Redirects**, **404 Log**, and canonical URL tools such as **Redirect Domain**. Active features with options have an inline **Settings** link in the **Redirect Features** table.

### Redirect rules and `404` monitoring

With **Manual Redirects** or **Auto Redirects** active, select **Tools** > **Redirects** to create exact and wildcard rules, assign categories, and review `301` redirects created automatically when a published post or page slug changes. To inspect visitor `404` requests and turn broken URLs into redirects with **Create Redirect**, activate **404 Log** and select **Tools** > **404 Log**.

### Conflict protection and canonical URLs

If you publish content at a URL that matches an active redirect, PressWOW Redirect moves that redirect to the **Review** status so visitors can still reach your published page. The canonical domain and URL cleanup features keep traffic on your WordPress **Site Address**, repair broken trailing segments, and redirect attachment pages. Redirects work on any WordPress server without manual server configuration.

## Documentation

::::cards
:::card {"title": "Guides", "href": "./guides/index.md"}
Follow task guides for manual and automatic redirects, `404` error triage, conflict resolution, and canonical URL cleanup.
:::
:::card {"title": "Reference", "href": "./reference/index.md"}
Look up every feature, setting, default value, and limit, plus the WordPress Abilities API, REST API, PHP hooks, and `wp-config.php` constants.
:::
:::card {"title": "Help", "href": "./help/index.md"}
Troubleshoot common redirect and 404 Log problems, or read the MIT License.
:::
::::
