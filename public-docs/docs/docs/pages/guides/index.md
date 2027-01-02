---
# docs-prior-knowledge: Knows what PressWOW Redirect does from Home.
# docs-task: Pick the task guide that matches the redirect job to complete.
# docs-goal: Open the right guide directly.
# docs-scope: Short routing intro and cards linking to all six guides with one- or two-sentence summaries.
# docs-out-of-scope: Inline procedures, option tables, or developer contracts.
title: Guides
order: 20
seo:
  description: Task guides for setting up manual and automatic redirects, verifying .htaccess sync, monitoring 404 errors, resolving conflicts, and enforcing your canonical domain.
---

Choose a guide for the redirect task you want to complete in WordPress Admin.

::::cards
:::card {"title": "Set up manual redirects", "href": "./set-up-manual-redirects.md"}
Activate **Manual Redirects**, create exact and wildcard rules under **Tools** > **Redirects**, and organize them with categories. Create redirects directly from frontend 404 pages through the WordPress admin bar.
:::
:::card {"title": "Verify .htaccess sync and matching order", "href": "./verify-htaccess-and-matching-order.md"}
Confirm that PressWOW Redirect writes rules to `.htaccess` above the WordPress block and predict which rule wins when patterns overlap. Learn when WordPress serves redirects through PHP instead of Apache.
:::
:::card {"title": "Track slug changes automatically", "href": "./track-slug-changes-automatically.md"}
Activate **Auto Redirects** and choose a category for automatically created rules. Verify that changing a published post slug or page parent creates a `301` redirect and updates existing redirect chains.
:::
:::card {"title": "Monitor and fix 404 errors", "href": "./monitor-and-fix-404-errors.md"}
Activate **404 Log**, set a retention period, and review logged 404 URLs and referrers under **Tools** > **404 Log**. Turn broken URLs into redirects directly from the log and clear resolved entries.
:::
:::card {"title": "Resolve redirect conflicts", "href": "./resolve-redirect-conflicts.md"}
Inspect redirects paused in the **Review** status when published content shares a URL with an existing rule. Clear WordPress `/random/` endpoint warnings by activating **Disable Random Redirect**.
:::
:::card {"title": "Enforce your canonical domain and clean URLs", "href": "./enforce-canonical-domain-and-clean-urls.md"}
Activate **Redirect Domain**, **Trailing Segment Redirect**, and **Attachment Redirect** under **Tools** > **Available Tools**. Enforce your WordPress **Site Address** host and protocol, and repair extra trailing path segments and attachment pages automatically.
:::
::::

