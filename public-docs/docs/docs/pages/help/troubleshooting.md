---
# docs-prior-knowledge: Has PressWOW Redirect installed and active on WordPress 7.2+.
# docs-task: Diagnose and resolve a specific PressWOW Redirect problem starting from what you see in WordPress Admin or the browser.
# docs-goal: Identify the cause, follow concrete numbered steps to fix it, and confirm the fix worked in WordPress Admin or a private browser window.
# docs-scope: Symptom-headed entries (Cause, Fix, Confirm) ordered by real user impact: (1) A saved redirect does not work, (2) A redirect moves to Review automatically, (3) Warning that a redirect conflicts with the random content endpoint, (4) Source Path is rejected when saving a redirect, (5) Expected 404 URLs do not appear in the 404 Log, (6) Redirect Domain causes a redirect loop behind a reverse proxy or CDN, and (7) Old redirects keep running after you edit or delete them (leading with browser/page/CDN caching, followed by one practical Apache .htaccess check for administrators when stale server rules remain, noting that PressWOW Redirect works automatically even without .htaccess and linking to Developer reference for Apache details).
# docs-out-of-scope: General setup walkthroughs (link to Guides), low-level Apache AllowEncodedSlashes %2F diagnostics (Developer reference), or server administration tutorials.
title: Troubleshooting
order: 10
seo:
  description: Diagnose and fix PressWOW Redirect issues in WordPress Admin and your browser, including inactive rules, Review conflicts, 404 Log filters, Redirect Domain loops, and cached redirects.
---

Use this page to diagnose and fix common PressWOW Redirect issues from WordPress Admin or your browser.

## A saved redirect does not work

**Cause**

A saved redirect does not send visitors to its destination when one of these conditions applies:

- The redirect is in **Draft** or **Review** status instead of **Published**.
- Neither **Manual Redirects** nor **Auto Redirects** is active under **Tools** > **Available Tools**.
- **Source Path** is the site root `/` (which PressWOW Redirect skips) or starts with a protected WordPress core prefix (`/wp-login.php`, `/wp-admin`, or `/wp-includes`), or **Target URL** is empty.
- A wildcard **Source Path** does not match the slashes in the requested URL. Exact redirects ignore trailing slashes, whereas wildcard redirects require matching slashes: `/blog/*` matches `/blog/` and `/blog/post`, but does not match `/blog`.
- Your browser, a WordPress page cache, a reverse proxy, or a content delivery network (CDN) serves a cached response before the redirect runs.

**Fix**

1. Open **Tools** > **Available Tools**. Under **Redirect Features**, confirm that **Manual Redirects** or **Auto Redirects** is active; if neither is active, next to the feature you need, select **Activate**.
2. Open **Tools** > **Redirects** and open the redirect.
3. If the redirect status is **Draft** or **Review**, resolve any conflict and select **Publish**.
4. In **Redirect Details**, check that **Source Path** is not `/` or a protected WordPress core prefix (`/wp-login.php`, `/wp-admin`, or `/wp-includes`), and check that **Target URL** is filled in.
5. If **Source Path** uses `*`, check that the slashes match the URL you are testing. For example, if `/blog/*` must also redirect `/blog`, add a separate exact redirect for `/blog`.
6. If you changed any field in steps 4 or 5, select **Update**.
7. Clear your WordPress page cache and any CDN or reverse-proxy cache.

**Confirm**

Open the old URL in a private browser window and confirm that your browser opens **Target URL**. Optionally, run `curl -I https://example.com/old-path` (replace `example.com/old-path` with your domain and source path) to confirm the configured `301`, `302`, `307`, or `308` status code and `Location` header.

## A redirect moves to Review automatically

**Cause**

PressWOW Redirect prevents redirects from hiding published content. When you publish a post, page, or public custom post type whose URL matches a published exact or wildcard redirect, PressWOW Redirect moves that redirect to **Review**. When you publish a wildcard redirect that matches an existing published post, page, or public custom post type, the plugin also moves that redirect to **Review**.

**Fix**

1. Open **Tools** > **Redirects** and select the **Review** status filter (or, in the warning notice, select **View**).
2. Open the redirect and compare its **Source Path** against the live post, page, or custom post type URL.
3. If the live content should stay at that URL, move the redirect to **Trash** or narrow **Source Path** so it no longer matches the live URL.
4. If the redirect should replace that URL, change the conflicting content’s slug or unpublish that content first.
5. If you kept the redirect, select **Publish** to reactivate it.

**Confirm**

Return to **Tools** > **Redirects** and confirm that the warning notice is gone and the **Review** status count no longer includes the resolved redirect. For a complete walkthrough, see [Resolve redirect conflicts](../guides/resolve-redirect-conflicts.md).

## Warning that a redirect conflicts with the random content endpoint

**Cause**

WordPress 7.2 includes a built-in random content endpoint at `/random/` (or a custom random slug if your site uses one). When that endpoint is enabled and a published redirect matches it, WordPress displays a warning notice on **Tools** > **Redirects** because `?s=` search queries on that URL still trigger the built-in random redirect before your redirect runs.

**Fix**

1. Decide whether your site uses the built-in WordPress random content endpoint.
2. If your site does not use the endpoint, in the warning notice select **Manage Disable Random Redirect** (or open **Tools** > **Available Tools** and go to **Redirect Features**). Next to **Disable Random Redirect**, select **Activate**.
3. If your site uses the endpoint, open **Tools** > **Redirects** and open the published redirect that matches `/random/` (or your custom random slug). Change **Source Path** so it no longer matches that endpoint, then select **Update**.

**Confirm**

Reload **Tools** > **Redirects** and confirm that the warning notice for the random content endpoint no longer appears. For details about this feature, see [Disable Random Redirect](../reference/features/disable-random-redirect.md).

## Source Path is rejected when saving a redirect

**Cause**

PressWOW Redirect rejects **Source Path** and shows an error notice in two cases:

- You entered a full URL starting with `http://` or `https://` instead of a relative path starting with `/`.
- You entered a protected WordPress core prefix (`/wp-login.php`, `/wp-admin`, or `/wp-includes`, matched case-insensitively), which the plugin blocks to prevent login and admin lockouts.

When **Source Path** is rejected, the plugin does not save your changes to **Redirect Details**.

**Fix**

1. If **Source Path** starts with `http://` or `https://`, in **Redirect Details** remove the protocol and domain so only the relative path remains (for example, change `https://example.com/old-page` to `/old-page`).
2. If the error mentions WordPress core paths, in **Redirect Details** enter a **Source Path** that does not start with `/wp-login.php`, `/wp-admin`, or `/wp-includes`.
3. If **Target URL** or **HTTP Status Code** was cleared, re-enter those values.
4. Select **Publish** or **Update**.

**Confirm**

Confirm that the error notice disappears after saving and that the redirect appears with the expected **Source Path** under **Tools** > **Redirects**.

## Expected 404 URLs do not appear in the 404 Log

**Cause**

**404 Log** records real visitor `404` responses and skips automated scanner traffic, admin requests, and URLs redirected earlier in the request. A missing URL does not appear in **404 Log** for one of these reasons:

- **404 Log** is inactive under **Tools** > **Available Tools**.
- **Manual Redirects**, **Auto Redirects**, **Trailing Segment Redirect**, or **Attachment Redirect** handled the URL before **404 Log** ran.
- The request has an empty `User-Agent` header.
- The URL contains a filtered scanner substring: `.php`, `config.`, `swagger`, `api`, `cgi-bin`, `.vscode`, `vite`, or `graphql`.
- The path contains a hidden-file segment (`/.`) or starts with a WordPress core path (`/wp-content/plugins`, `/wp-content/themes`, `/wp-admin`, or `/wp-includes`), including after decoding URL-encoded characters once.
- The path ends with an ignored file extension (`.json`, `.txt`, `.md`, or `.xml`).
- The request came from a same-site WordPress Admin referrer.

**Fix**

1. Open **Tools** > **Available Tools**. Under **Redirect Features**, confirm that **404 Log** is active; if it is inactive, next to **404 Log**, select **Activate**.
2. Open the missing URL in a private browser window outside WordPress Admin so the request includes a normal browser `User-Agent` header and no admin referrer.
3. Check whether the browser redirects instead of showing a `404` page. If it redirects, another redirect or feature handled the URL before **404 Log**.
4. Compare the URL against the automatic filters listed in **Cause**. Filtered URLs are excluded by design.
5. If you need a redirect for a URL that **404 Log** filters out, open **Tools** > **Redirects** and create the redirect there.

**Confirm**

Open a non-filtered missing URL such as `/test-missing-page-check/` in a private browser window, then open **Tools** > **404 Log** and confirm that the URL appears at the top of the list. For the complete exclusion rules, see [404 Log](../reference/features/404-log.md).

## Redirect Domain causes a redirect loop behind a reverse proxy or CDN

**Cause**

**Redirect Domain** compares the incoming request’s protocol (`http` or `https`), hostname, and port against **Settings** > **General** > **Site Address (URL)**. Behind a reverse proxy, CDN, or load balancer that handles HTTPS and forwards plain HTTP to your server, WordPress may fail to recognize that the visitor’s request used HTTPS. When **Site Address (URL)** uses `https://` and WordPress treats the forwarded request as HTTP, **Redirect Domain** redirects every request back to `https://` in a loop. A loop also occurs when an upstream proxy, CDN, or web server rule redirects to a different hostname, port, or protocol than **Site Address (URL)**.

**Fix**

1. If the loop blocks WordPress Admin access, temporarily deactivate **Redirect Domain** (or pause the conflicting upstream proxy or CDN redirect) so you can sign in.
2. Open **Settings** > **General** and confirm that **Site Address (URL)** uses the exact protocol (`https://` or `http://`) and hostname you want visitors to use. If it does not match, update it and select **Save Changes**.
3. Configure your server or `wp-config.php` (or ask your hosting provider) so WordPress recognizes HTTPS requests forwarded by your trusted reverse proxy, CDN, or load balancer.
4. Review your CDN, reverse proxy, and web server rules and remove any redirect that points to a different hostname, port, or protocol than **Site Address (URL)**.
5. Open **Tools** > **Available Tools**. Under **Redirect Features**, next to **Redirect Domain**, select **Activate**.

**Confirm**

Open your **Site Address (URL)** in a private browser window and confirm that the page loads without redirecting. Then open an alternate hostname or `http://` URL and confirm that it redirects once to your **Site Address (URL)**. Optionally, run `curl -I https://example.com/` after replacing `https://example.com/` with your **Site Address (URL)** to verify a `200` response. Then run `curl -I` with an alternate hostname or `http://` URL to verify a single `301` response (or `308` for non-`GET`/`HEAD` requests). For full feature behavior, see [Redirect Domain](../reference/features/redirect-domain.md). For technical details about proxy HTTPS detection, see [Developer reference](../reference/developer.md).

## Old redirects keep running after you edit or delete them

**Cause**

After you edit, pause, or delete a redirect, the previous redirect may still run for one of these reasons:

- Your browser cached the previous redirect, which happens often with permanent `301` and `308` redirects.
- A WordPress page cache, reverse proxy, or CDN is serving a cached redirect response.
- On Apache servers only, `.htaccess` still has outdated rules because the file is read-only or contains an incomplete `# BEGIN PressWOW Redirects` block without a matching `# END PressWOW Redirects` closing line. PressWOW Redirect works automatically through WordPress even without `.htaccess`, so Nginx and other non-Apache servers do not use `.htaccess`.

**Fix**

1. Open the old URL in a private browser window to bypass your browser’s redirect cache.
2. Clear your WordPress page cache and any CDN or reverse-proxy cache, then test again in a private browser window.
3. If your site runs on Apache and the old redirect still runs after you clear caches, check that `.htaccess` in your WordPress root directory is writable (for example, permissions `644`); if it is read-only, change its permissions so the web server can write to it.
4. On Apache, open `.htaccess` and check that any `# BEGIN PressWOW Redirects` line has a matching `# END PressWOW Redirects` line. If the closing line is missing, restore it or remove the incomplete block.
5. On Apache, if at least one published redirect exists, open **Tools** > **Redirects**, open any published redirect, and select **Update** to refresh the `.htaccess` rules.
6. On Apache, if no published redirects remain, open **Tools** > **Available Tools**. Under **Redirect Features**, next to **Manual Redirects** and **Auto Redirects** (whichever are active), select **Deactivate** so PressWOW Redirect clears the `.htaccess` rules. Then, next to each feature you still need, select **Activate**.

**Confirm**

Open the edited or deleted URL in a fresh private browser window and confirm that it reaches the updated destination or no longer redirects. For Apache `.htaccess` details, see [Developer reference](../reference/developer.md).
