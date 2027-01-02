---
# docs-prior-knowledge: Knows what PressWOW Redirect does from Home.
# docs-task: Pick the task guide that matches the redirect job to complete.
# docs-goal: Open the right guide directly.
# docs-scope: Short routing intro and cards linking to all five user-focused guides with one- or two-sentence summaries. Zero .htaccess mentions.
# docs-out-of-scope: Inline procedures, option tables, or developer contracts.
title: Guides
order: 20
seo:
  description: Task guides for setting up manual and automatic redirects, monitoring 404 errors, resolving conflicts, and enforcing your canonical domain.
---

Configure redirects, monitor `404` errors, resolve conflicts, and enforce your canonical domain in WordPress Admin.

::::cards
:::card {"title": "Set up manual redirects", "href": "./set-up-manual-redirects.md"}
Create exact and wildcard rules under **Tools** > **Redirects** and organize them with categories. See which rule applies when patterns overlap, or create a redirect from a frontend `404` page through the WordPress admin bar.
:::
:::card {"title": "Track slug changes automatically", "href": "./track-slug-changes-automatically.md"}
Use Auto Redirects with a default category so changes to post slugs and page parents create `301` redirects and update existing redirect chains automatically.
:::
:::card {"title": "Monitor and fix 404 errors", "href": "./monitor-and-fix-404-errors.md"}
Record broken URLs and referrers with 404 Log, set how long entries stay in the log, and turn logged `404` paths into redirects from **Tools** > **404 Log**.
:::
:::card {"title": "Resolve redirect conflicts", "href": "./resolve-redirect-conflicts.md"}
When published content shares a URL with an existing rule, resolve redirects paused in the **Review** status. Clear warnings about the WordPress `/random/` endpoint with Disable Random Redirect.
:::
:::card {"title": "Enforce your canonical domain and clean URLs", "href": "./enforce-canonical-domain-and-clean-urls.md"}
Enforce the host and protocol from your WordPress **Site Address** with Redirect Domain. Redirect extra trailing path segments with Trailing Segment Redirect, and redirect attachment pages with Attachment Redirect.
:::
::::

