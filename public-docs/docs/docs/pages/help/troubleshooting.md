---
# docs-prior-knowledge: Has PressWOW Redirect installed and active on WordPress 7.2+.
# docs-task: Diagnose and resolve a specific PressWOW Redirect problem.
# docs-goal: Identify the cause, follow concrete numbered steps to fix it, and confirm the fix worked.
# docs-scope: Symptom-headed entries (Cause, Fix, Confirm) covering .htaccess not updating, saved redirect not firing, redirects moving to Review, /random/ shadowing warnings, rejected Source Path values, expected 404s missing from 404 Log, Redirect Domain loops behind proxies, and %2F encoded slash differences between Apache and PHP.
# docs-out-of-scope: General setup walkthroughs (link to Guides) or server administration tutorials.
title: Troubleshooting
order: 10
seo:
  description: Diagnose and fix common PressWOW Redirect issues including .htaccess sync, Review conflicts, /random/ warnings, filtered 404 logs, and Redirect Domain loops.
---

Use this page to diagnose and fix common PressWOW Redirect issues.

## Redirects are not written to .htaccess

**Cause**

PressWOW Redirect writes Apache `mod_rewrite` rules between `# BEGIN PressWOW Redirects` and `# END PressWOW Redirects` markers in `.htaccess`. Rules do not appear in `.htaccess` for five reasons:

- Neither **Manual Redirects** nor **Auto Redirects** is active under **Tools** > **Available Tools** (deactivating the last active redirect feature clears the block).
- The `.htaccess` file is not writable by the web server or PHP process.
- The `.htaccess` file contains `# BEGIN PressWOW Redirects` without a matching `# END PressWOW Redirects` closing marker, so the plugin aborts the update to avoid overwriting other rules.
- A higher-priority published redirect includes a `#fragment` in **Target URL**. Because Apache `mod_rewrite` appends incoming query strings after `#fragment`, PressWOW Redirect stops exporting Apache rules at the first rule containing `#fragment` and serves that rule and all lower-priority rules through PHP instead.
- Your site runs on Nginx or another non-Apache web server that ignores `.htaccess`; WordPress serves published redirects through PHP instead.

**Fix**

1. Open **Tools** > **Available Tools** and confirm that **Manual Redirects** or **Auto Redirects** is active under **Redirect Features**.
2. On Apache servers, check the file permissions on `.htaccess` in your WordPress root directory so the web server user can write to it (typically `644`).
3. Open `.htaccess` and check that `# BEGIN PressWOW Redirects` has a matching `# END PressWOW Redirects` line. If the closing marker is missing, restore it or remove the incomplete block.
4. Open **Tools** > **Redirects** and check whether a higher-priority published redirect contains a `#fragment` in **Target URL**. If you need Apache to serve lower-priority rules, remove the `#fragment`. If PHP fallback is acceptable, leave it in place.
5. Open **Tools** > **Redirects**, open any published redirect, and select **Update** to trigger a fresh `.htaccess` sync.
6. If your site runs on Nginx or another non-Apache server, skip `.htaccess` changes because PressWOW Redirect handles published rules in PHP automatically.

**Confirm**

On Apache, open `.htaccess` and verify that `# BEGIN PressWOW Redirects` appears before `# BEGIN WordPress`, contains your expected `RewriteRule` lines, and closes with `# END PressWOW Redirects`. For details about rule priority and PHP fallback, see [Verify .htaccess sync and matching order](../guides/verify-htaccess-and-matching-order.md).

## A saved redirect does not fire on the frontend

**Cause**

A saved rule does not redirect visitors when one of the following conditions applies:

- The redirect is in **Draft** or **Review** status instead of **Published**.
- Neither **Manual Redirects** nor **Auto Redirects** is active under **Tools** > **Available Tools**.
- **Source Path** is the site root `/` (which PressWOW Redirect skips) or starts with a protected WordPress core prefix (`/wp-login.php`, `/wp-admin`, or `/wp-includes`), or **Target URL** is empty.
- A wildcard **Source Path** does not match the slashes in the requested URL. Exact rules ignore trailing slashes, whereas wildcard rules preserve every slash: `/blog/*` matches `/blog/` and `/blog/post`, but does not match `/blog`.
- A WordPress page cache, reverse proxy, or CDN serves a cached response before the redirect runs.

**Fix**

1. Open **Tools** > **Available Tools** and confirm that **Manual Redirects** or **Auto Redirects** is active under **Redirect Features**.
2. Open **Tools** > **Redirects** and locate the rule. If its status is **Draft** or **Review**, open it, resolve any conflict if needed, and select **Publish**.
3. In the **Redirect Details** meta box, confirm that **Source Path** is not `/` or a protected core path (`/wp-login.php`, `/wp-admin`, `/wp-includes`), and confirm that **Target URL** is filled in.
4. If **Source Path** uses `*`, verify that the slash structure matches the URL you are testing. For example, if `/blog/*` must also redirect `/blog`, add a separate exact rule for `/blog`. After any change, select **Update**.
5. Purge your page cache and any CDN or reverse-proxy cache.

**Confirm**

Run `curl -I https://example.com/old-path` (replace `example.com/old-path` with your domain and source path) or open the URL in a private browser window. Confirm that the response returns the configured `301`, `302`, `307`, or `308` status code and the expected `Location` header.

## Redirect moves to Review automatically

**Cause**

PressWOW Redirect protects published content from being hidden by redirect rules. When you publish a post, page, or public custom post type whose URL matches a published exact or wildcard redirect, PressWOW Redirect moves that redirect to **Review** and removes it from `.htaccess`. When you publish a wildcard redirect that matches an existing published post or page, the plugin also moves that redirect to **Review**.

**Fix**

1. Open **Tools** > **Redirects** and select the **Review** status filter (or select **View** in the warning notice).
2. Open the redirect and compare its **Source Path** against the live post, page, or custom post type URL.
3. If the live content should stay at that URL, move the redirect to **Trash** or narrow **Source Path** so it no longer matches the live URL.
4. If the redirect should take over that URL, change the conflicting content’s slug or unpublish that content first.
5. If you kept the redirect, select **Publish** to reactivate it and sync `.htaccess`.

**Confirm**

Return to **Tools** > **Redirects** and verify that the warning notice is gone and the **Review** status count no longer includes the resolved rule. For a full walkthrough, see [Resolve redirect conflicts](../guides/resolve-redirect-conflicts.md).

## Warning that a redirect shadows the random content endpoint

**Cause**

WordPress 7.2 includes a built-in random content redirect endpoint at `/random/` (or a custom base configured through `wp_random_base`). When that endpoint is enabled and a published redirect matches it, WordPress displays a warning notice on **Tools** > **Redirects** because query-based `?s=` searches on that URL still trigger the core random redirect before template redirects run.

**Fix**

Choose one option to clear the warning:

- If your site does not use the WordPress `/random/` endpoint, in the warning notice select **Manage Disable Random Redirect** (or open **Tools** > **Available Tools** under **Redirect Features**) and select **Activate** next to **Disable Random Redirect**.
- If your site uses the `/random/` endpoint, open **Tools** > **Redirects**, edit the published rule that matches `/random/` (or your custom `wp_random_base`), change **Source Path** so it no longer matches that endpoint, and select **Update**.

**Confirm**

Reload **Tools** > **Redirects** and verify that the random content endpoint warning notice no longer appears. For details about this feature, see [Disable Random Redirect](../reference/features/disable-random-redirect.md).

## Source Path is rejected when saving a redirect

**Cause**

PressWOW Redirect rejects **Source Path** and displays an error notice in two cases:

- You entered a full URL starting with `http://` or `https://` instead of a root-relative path starting with `/`.
- You entered a protected WordPress core prefix (`/wp-login.php`, `/wp-admin`, or `/wp-includes`, matched case-insensitively), which the plugin blocks to prevent login and admin lockouts.

When **Source Path** is rejected, the plugin does not save your changes to **Redirect Details**.

**Fix**

1. In the **Redirect Details** meta box, remove the scheme and domain from **Source Path** so only the relative path remains (for example, change `https://example.com/old-page` to `/old-page`).
2. If the error mentions WordPress core paths, enter a **Source Path** that does not start with `/wp-login.php`, `/wp-admin`, or `/wp-includes`.
3. If needed, re-enter **Target URL** and **HTTP Status Code**, then select **Publish** or **Update**.

**Confirm**

Verify that the error notice disappears after saving and that the redirect appears with the expected **Source Path** under **Tools** > **Redirects**.

## Expected 404 URLs do not appear in the 404 Log

**Cause**

**404 Log** records real visitor `404` responses and skips automated scanner traffic, admin requests, and URLs redirected earlier in the request. **404 Log** skips a missing URL for one of the following reasons:

- **404 Log** is not active under **Tools** > **Available Tools**.
- **Manual Redirects**, **Auto Redirects**, **Trailing Segment Redirect**, or **Attachment Redirect** redirects the URL before **404 Log** runs.
- The request has an empty `User-Agent` header.
- The request URL contains a filtered scanner substring: `.php`, `config.`, `swagger`, `api`, `cgi-bin`, `.vscode`, `vite`, or `graphql`.
- After a single URL decode pass, the path contains `/.` (a dotfile path) or matches a root-anchored WordPress core path (`/wp-content/plugins`, `/wp-content/themes`, `/wp-admin`, or `/wp-includes`).
- The path ends with `.json`, `.txt`, `.md`, or `.xml`.
- The request has a same-site WordPress Admin `Referer` header (matching host, port, and normalized admin path prefix).

**Fix**

1. Open **Tools** > **Available Tools** and confirm that **404 Log** is active under **Redirect Features**.
2. Request the URL with a non-empty `User-Agent` header and no WordPress Admin referrer, for example `curl -A "Mozilla/5.0" -I https://example.com/missing-page` (replace `example.com/missing-page` with your test URL).
3. Check the HTTP status code in the response. If the response is `301`, `302`, `307`, or `308` instead of `404`, another redirect rule or feature handled the request before **404 Log**.
4. Compare the URL against the automatic filter criteria listed in **Cause**. Filtered URLs are excluded by design.
5. If you need a redirect for a URL that **404 Log** filters out, create the rule directly under **Tools** > **Redirects**.

**Confirm**

Request a non-filtered missing URL such as `/test-missing-page-check/` from a private browser window, then open **Tools** > **404 Log** and verify that the entry appears at the top of the list. For the complete exclusion rules, see [404 Log](../reference/features/404-log.md).

## Redirect Domain causes a redirect loop behind a reverse proxy or CDN

**Cause**

**Redirect Domain** compares the incoming request scheme (`http` or `https`), host, and port against **Settings** > **General** > **Site Address (URL)**. Behind a reverse proxy, load balancer, or CDN that terminates TLS and forwards HTTP to WordPress, WordPress `is_ssl()` returns `false` unless the web server or `wp-config.php` maps the forwarded protocol header. When **Site Address (URL)** uses `https://` and `is_ssl()` returns `false`, **Redirect Domain** redirects every request back to `https://` in a loop. A loop also occurs if an upstream proxy, CDN, or web server rule redirects to a different host, port, or scheme than **Site Address (URL)**.

**Fix**

1. If the loop blocks WordPress Admin access, temporarily deactivate **Redirect Domain** (or pause the conflicting upstream proxy redirect) so you can sign in.
2. Open **Settings** > **General** and confirm that **Site Address (URL)** uses the exact scheme (`https://` or `http://`) and hostname you want visitors to use.
3. Configure your web server or `wp-config.php` so WordPress detects HTTPS forwarded by your trusted proxy or CDN and `is_ssl()` returns `true` for HTTPS requests.
4. Review your CDN, reverse proxy, and web server rules and remove any redirect that points to a different host, port, or scheme than **Site Address (URL)**.
5. Open **Tools** > **Available Tools** and activate **Redirect Domain** under **Redirect Features**.

**Confirm**

Run `curl -I https://example.com/`, replacing `example.com` with your canonical **Site Address (URL)**, and confirm that it returns `200` without redirecting. Then test an alternate host or `http://` URL and verify that it returns a single `301` (or `308` for non-`GET`/`HEAD` requests) to your canonical **Site Address (URL)**. For full behavior details, see [Redirect Domain](../reference/features/redirect-domain.md).

## Encoded slashes (%2F) behave differently on Apache and PHP

**Cause**

By default, Apache rejects URLs containing percent-encoded slashes (`%2F`) with a `404` response before `mod_rewrite` rules run. When PHP handles redirects instead of Apache (for example, on Nginx, when `.htaccess` is not writable, or for rules evaluated after a `#fragment` target), PressWOW Redirect decodes the request path once, turning `%2F` into `/` before matching exact or wildcard rules.

**Fix**

Use one or more of these approaches to avoid `%2F` mismatches between Apache and PHP:

- Avoid writing redirect rules whose **Source Path** depends on `%2F` on Apache servers with default settings.
- If your site must match URLs containing `%2F` on Apache, configure `AllowEncodedSlashes` in the Apache virtual host configuration (or ask your hosting provider to enable it) so requests reach `mod_rewrite` or WordPress.
- When you can, update incoming links to use standard `/` path separators instead of `%2F`.

**Confirm**

Run `curl -I "https://example.com/your-test%2Fpath"` (replace the domain and path with your test URL) and verify whether Apache rejects the request with `404` or forwards it to your expected redirect.
