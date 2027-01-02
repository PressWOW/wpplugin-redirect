---
# docs-prior-knowledge: Familiar with WordPress Admin; new to PressWOW Redirect.
# docs-task: Understand what PressWOW Redirect does, how its modular workflow fits together, and choose where to go next.
# docs-goal: Know the plugin's core capabilities and navigate directly to Guides, Reference, or Help.
# docs-scope: Plain opening summary, short workflow overview of features, rules, and 404 monitoring, and cards routing to Guides, Reference, and Help.
# docs-out-of-scope: Detailed setup steps (Guides), full settings tables or developer schemas (Reference), or links to the draft Getting started page.
title: PressWOW Redirect
seo:
  description: Documentation for PressWOW Redirect, a modular WordPress plugin for manual and automatic redirects, Apache .htaccess rules, conflict review, and 404 logging.
---

PressWOW Redirect manages manual and automatic WordPress redirects with Apache `.htaccess` rules, conflict checks, and 404 logging. The plugin groups its capabilities into seven independent features so you activate only what your site needs.

## How PressWOW Redirect works

You activate features individually in WordPress Admin, manage rules and 404 logs under **Tools**, and let the plugin keep `.htaccess` and conflict checks up to date.

### Feature activation in Available Tools

Select **Tools** > **Available Tools** and find the **Redirect Features** section. Activate any combination of the seven features, including **Manual Redirects**, **Auto Redirects**, **404 Log**, and canonical URL features such as **Redirect Domain**. Features with options show an inline **Settings** link in the same table once active.

### Redirect rules and 404 logging

With **Manual Redirects** or **Auto Redirects** active, select **Tools** > **Redirects** to create exact or wildcard rules, assign categories, and review redirects created automatically when a published post or page URL changes. With **404 Log** active, select **Tools** > **404 Log** to inspect logged visitor 404 requests and turn broken URLs into redirects with **Create Redirect**.

### Automatic `.htaccess` sync and conflict checks

PressWOW Redirect writes published redirect rules to the Apache `.htaccess` file above `# BEGIN WordPress` so Apache handles matching requests before WordPress loads. When `.htaccess` is not writable or a target URL contains a URL fragment (such as `#section`), WordPress serves the redirect through PHP in the same priority order. If you publish content whose URL matches an active redirect, PressWOW Redirect moves that redirect to the **Review** status so visitors can still reach the published content.

## Documentation

::::cards
:::card {"title": "Guides", "href": "./guides/index.md"}
Follow task guides for manual and automatic redirects, `.htaccess` verification, 404 triage, conflict resolution, and canonical URL cleanup.
:::
:::card {"title": "Reference", "href": "./reference/index.md"}
Look up every feature, setting, default value, and limit, plus the WordPress Abilities API, REST API, PHP hooks, and `wp-config.php` constants.
:::
:::card {"title": "Help", "href": "./help/index.md"}
Troubleshoot common redirect, `.htaccess`, and 404 log problems, or read the MIT License.
:::
::::
