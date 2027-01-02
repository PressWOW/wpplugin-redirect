---
# docs-prior-knowledge: Knows how to open Tools > Available Tools in WordPress Admin.
# docs-task: Activate 404 Log, set a retention period, inspect logged 404 URLs, turn real broken links into redirects, and clean up resolved entries.
# docs-goal: Capture real visitor 404s without scanner noise, create redirects directly from the log, and keep the log table clean.
# docs-scope: Activating 404 Log, setting Log Retention (days), reviewing URLs and referrers under Tools > 404 Log, using Create Redirect to prefill a new redirect, deleting individual, bulk-selected, or all entries, and verifying a fixed URL redirects in a browser. Zero .htaccess or internal cron/table identifiers.
# docs-out-of-scope: Complete scanner filter list (link to 404 Log reference) or database table schema and cron hook (link to Developer reference).
# docs-screenshot: ./404-log-settings.png | WordPress 7.2 wp-env (en_US, 1280px, default light admin theme) | Tools > Available Tools (tools.php?pwredir_settings=404-log#pwredir-feature-404-log) with 404 Log active and inline Settings panel expanded showing Log Retention (days) set to 30 and the Save Settings button.
# docs-screenshot: ./404-log-screen.png | WordPress 7.2 wp-env (en_US, 1280px, default light admin theme) | Tools > 404 Log (tools.php?page=pwredir-404-log) showing Delete All, Bulk actions, Apply, and three sample rows with URL, Referrer, and Date columns plus Create Redirect and Delete row actions on the first row.
title: Monitor and fix 404 errors
order: 30
seo:
  description: Activate 404 Log in PressWOW Redirect, configure automatic retention cleanup, review logged 404 requests, and turn broken URLs into redirects.
---

Use 404 Log in PressWOW Redirect to record visitor requests that return a WordPress `404` page, find broken incoming links, and convert them into redirects from WordPress Admin.

## Prerequisites

Before you start, confirm that your site meets these requirements:

- PressWOW Redirect is active on WordPress 7.2 or later.
- You have administrator access in WordPress Admin.

If you want the **Create Redirect** row action under **Tools** > **404 Log**, **Manual Redirects** or **Auto Redirects** must also be active.

## Activate 404 Log and set retention

Activate **404 Log** and choose how many days PressWOW Redirect keeps recorded entries before daily cleanup removes them.

1. In WordPress Admin, select **Tools** > **Available Tools**.
2. In the **Redirect Features** table, find **404 Log** and select **Activate**. WordPress refreshes the screen and adds **Tools** > **404 Log** to the sidebar menu.
3. Under **404 Log**, select **Settings** to open the inline settings panel.
4. In **Log Retention (days)**, keep the default `30`, enter a number from `1` to `365`, or to keep entries indefinitely, enter `0`.
5. Select **Save Settings**. WordPress reloads the screen and displays a **Settings saved.** notice.

![404 Log row under Redirect Features with the Settings panel expanded, showing Log Retention (days) set to 30, help text about automatic cleanup, and the Save Settings button](./404-log-settings.png)

Read about retention limits and automatic daily cleanup in [404 Log](../reference/features/404-log.md).

## Review logged 404 requests

Select **Tools** > **404 Log** to inspect broken URLs and see where visitors came from.

The table shows up to 50 entries per page, sorted with the most recent requests first, across three columns:

- **URL**: The requested path and query string that returned a `404` response.
- **Referrer**: The linking page URL, or `(direct)` when the request included no referrer.
- **Date**: The local timestamp when the `404` occurred, formatted in your site’s WordPress timezone.

Select the **URL** or **Date** column header to sort ascending or descending. Sorting by **URL** groups repeated hits to the same missing path so you can prioritize broken links that affect real visitors.

PressWOW Redirect filters out common bot scanners, hidden files whose names start with a dot (such as `.env`), WordPress core paths, and same-site WordPress Admin referrers automatically, and it does not store visitor IP addresses. For the complete exclusion list and privacy details, read about [404 Log](../reference/features/404-log.md).

![Tools > 404 Log screen showing the Delete All button, Bulk actions menu, Apply button, and three sample rows with URL, Referrer, and Date columns plus Create Redirect and Delete row actions on the first row](./404-log-screen.png)

## Turn a broken URL into a redirect

When **Manual Redirects** or **Auto Redirects** is active, you can create a redirect directly from a logged entry (except for root `/` and protected WordPress core paths). Follow these steps to create a redirect from a logged entry:

1. On the **404 Log** screen (**Tools** > **404 Log**), hold the pointer over the broken URL row and select **Create Redirect**. WordPress opens **Add New Redirect** and prefills **Source Path** with the URL path from the logged entry, without the query string.
2. Under **Redirect Details**, in **Target URL**, enter a path starting with `/` (such as `/new-page/`) or a full external URL. Alternatively, enter at least two characters of a published post or page title, then select a match from the autocomplete list.
3. In **HTTP Status Code**, for permanently moved pages, keep **301 Moved Permanently**. For temporary redirects, select another status code.
4. In the **Publish** panel, select **Publish**. WordPress displays a **Redirect published.** notice and activates the redirect.

## Clear resolved or unwanted entries

Creating a redirect does not delete past log rows. After you resolve entries or decide to ignore them, select **Tools** > **404 Log**, then follow the steps for the entries you want to remove.

### Delete one entry

1. Hold the pointer over the row you want to remove and select **Delete**.
2. Confirm the browser prompt.

### Delete selected entries

1. Select the checkboxes next to the rows you want to remove.
2. In **Bulk actions**, select **Delete**.
3. Select **Apply**.

### Delete every entry

1. Next to the **404 Log** heading, select **Delete All**.
2. Confirm the browser prompt.

## Confirm the fix

Open a private browser window and go to the previously broken URL (such as `https://example.com/archived-announcement/`). Confirm that the address bar changes to the target URL and the browser loads the destination page.

Optionally, run the following command in a terminal to inspect the HTTP response headers without following the redirect. Replace `example.com/archived-announcement/` with your domain and previously broken path.

```bash
curl -I https://example.com/archived-announcement/
```

Confirm that the status line shows your configured HTTP status code (such as `HTTP/2 301` or `HTTP/1.1 301`) and that the `Location` header points to your target URL.

After you test the URL, reload the **404 Log** screen and confirm that PressWOW Redirect did not log your test request.

## Related pages

Continue with these related guides and reference pages:

- Look up settings, automatic noise filters, and privacy behavior in [404 Log](../reference/features/404-log.md).
- Create exact or wildcard redirect rules manually in [Set up manual redirects](./set-up-manual-redirects.md).
- Repair extra trailing URL segments and enforce your canonical domain in [Enforce your canonical domain and clean URLs](./enforce-canonical-domain-and-clean-urls.md).
- Diagnose missing log entries or unexpected redirect behavior in [Troubleshooting](../help/troubleshooting.md).
