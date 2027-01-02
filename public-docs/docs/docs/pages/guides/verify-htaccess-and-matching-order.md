---
# docs-prior-knowledge: Has created at least one redirect under Tools > Redirects.
# docs-task: Confirm Apache .htaccess synchronization, predict which rule wins when multiple rules overlap, and know when PHP serves a redirect instead of Apache.
# docs-goal: Verify # BEGIN PressWOW Redirects rules in .htaccess, order rules accurately with exact and wildcard patterns, and understand PHP fallback for fragment targets or non-Apache hosts.
# docs-scope: Checking .htaccess marker placement above # BEGIN WordPress, events that trigger automatic sync or clearing, rule evaluation priority (exact, wildcard specificity, post ID), query string and #fragment behavior, and non-Apache or read-only .htaccess fallback.
# docs-out-of-scope: Creating redirects step by step (link to Set up manual redirects) or low-level PHP internals and test APIs (link to Developer reference).
title: Verify .htaccess sync and matching order
order: 20
seo:
  description: Verify Apache .htaccess rule sync in PressWOW Redirect, predict exact and wildcard rule priority, and understand when WordPress PHP handles matching instead.
---

PressWOW Redirect writes published redirect rules to Apache `.htaccess` so matching requests redirect before WordPress loads. When rules overlap, or when a rule cannot run safely in Apache, PressWOW Redirect evaluates rules in a fixed priority order across Apache and WordPress PHP.

## Prerequisites

Before you start, confirm the following requirements:

- **Manual Redirects** or **Auto Redirects** is active under **Tools** > **Available Tools**.
- You have at least one published redirect under **Tools** > **Redirects**. If you need to create one first, follow [Set up manual redirects](./set-up-manual-redirects.md).
- If your site runs on Apache, you have file access (such as SFTP, SSH, or your hosting control panel) to read `.htaccess` in your WordPress root directory.

## Confirm the PressWOW Redirects block in `.htaccess`

When you host on Apache with a writable `.htaccess` file, PressWOW Redirect writes its rules between `# BEGIN PressWOW Redirects` and `# END PressWOW Redirects`. To verify the generated block:

1. Open `.htaccess` in your WordPress root directory.
2. Locate the `# BEGIN PressWOW Redirects` and `# END PressWOW Redirects` markers.
3. Confirm that the PressWOW Redirects block appears before `# BEGIN WordPress` so Apache evaluates your redirects before WordPress front-controller rules run. If `.htaccess` has no `# BEGIN WordPress` marker, PressWOW Redirect appends its block to the end of the file.
4. Review the generated rules inside the block.

For three published redirects on `https://example.com`, PressWOW Redirect generates a block like this (your file lists your own published rules and site origin):

```apache title=".htaccess"
# BEGIN PressWOW Redirects
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule ^wp-login\.php - [L,NC]
RewriteRule ^wp-admin - [L,NC]
RewriteRule ^wp-includes - [L,NC]
RewriteRule ^docs/special/guide/?$ https://example.com/guides/special/ [R=301,L,NC,QSA,NE]
RewriteRule ^docs/special/.*$ https://example.com/guides/ [R=301,L,NC,QSA,NE]
RewriteRule ^docs/.*$ https://example.com/documentation/ [R=302,L,NC,QSA,NE]
</IfModule>
# END PressWOW Redirects
```

The block has three parts:

- **`<IfModule mod_rewrite.c>` and `RewriteEngine On`**: Enable rewrite processing only when Apache loads `mod_rewrite`.
- **Core path bypass rules**: The three `- [L,NC]` rules for `^wp-login\.php`, `^wp-admin`, and `^wp-includes` stop rule processing so WordPress login, admin, and core files never redirect.
- **Redirect rules**: PressWOW Redirect outputs one `RewriteRule` for each eligible published redirect, ordered by matching priority. Drafts and redirects in **Review** status do not appear in `.htaccess`. Each rule uses the `[R=<code>,L,NC,QSA,NE]` flags to send the configured HTTP status code (`301`, `302`, `307`, or `308`), stop on the first match, ignore letter case, append incoming query strings, and preserve existing URL encoding in the target.

:::note
PressWOW Redirect normalizes relative targets (such as `/guides/special/`) to your WordPress **Site Address (URL)** when writing `.htaccess` rules, without changing the relative path stored in WordPress Admin.
:::

## Automatic `.htaccess` updates

You do not need to trigger `.htaccess` exports manually. PressWOW Redirect updates the block automatically when any of the following events happen:

- You save or edit a redirect under **Tools** > **Redirects** (including status changes such as publishing, saving as draft, or moving to **Review** on a conflict).
- You trash, restore, or permanently delete a redirect.
- A scheduled redirect reaches its publish time.
- You update **Site Address (URL)** or **WordPress Address (URL)** under **Settings** > **General**.
- You activate **Manual Redirects** or **Auto Redirects** under **Tools** > **Available Tools** when neither feature was active.
- You activate PressWOW Redirect while **Manual Redirects** or **Auto Redirects** is already active.

PressWOW Redirect clears the rules inside the `# BEGIN PressWOW Redirects` block when you perform any of the following actions:

- You deactivate both **Manual Redirects** and **Auto Redirects** under **Tools** > **Available Tools**.
- You deactivate or delete PressWOW Redirect under **Plugins**.
- You unpublish or remove every published redirect.

## Predict which rule wins when patterns overlap

Both Apache `.htaccess` and WordPress PHP evaluate published redirects in the same three-step order:

1. **Exact rules**: Rules without a wildcard (`*`) always take priority over wildcard rules.
2. **Wildcard specificity**: PressWOW Redirect sorts wildcard rules by the count of literal (non-`*`) characters in the normalized source path, highest count first. Every slash (`/`) counts as a literal character, including the leading `/`.
3. **Post ID tiebreaker**: When two exact rules share the same path, or two wildcard rules have the same literal character count, the redirect with the lower WordPress post ID wins.

Matching is always case-insensitive and ignores the site root path (`/`). Exact rules and wildcard rules treat trailing slashes differently:

- **Exact rules ignore trailing slashes**: `/docs/special/guide` matches both `/docs/special/guide` and `/docs/special/guide/`.
- **Wildcard rules preserve every slash**: `/docs/*` matches `/docs/` and `/docs/a`, but does not match `/docs`.

This example shows how three overlapping rules evaluate in order:

| Priority | Source Path | Rule type | Literal characters | Target URL |
| --- | --- | --- | --- | --- |
| 1 | `/docs/special/guide` | Exact | Not applicable | `/guides/special/` |
| 2 | `/docs/special/*` | Wildcard | 14 | `/guides/` |
| 3 | `/docs/*` | Wildcard | 6 | `/documentation/` |

Using those three rules, incoming requests resolve as follows:

| Incoming request | Winning rule | Reason |
| --- | --- | --- |
| `/docs/special/guide` or `/docs/special/guide/` | `/docs/special/guide` | Exact rules win over wildcard rules and ignore trailing slashes. |
| `/docs/special/overview` or `/docs/special/` | `/docs/special/*` | 14 literal characters beat 6 literal characters. |
| `/docs/pricing` or `/docs/` | `/docs/*` | Matches the remaining paths under `/docs/`. |
| `/docs` | None | Wildcard `/docs/*` requires the slash after `docs`. |

## WordPress PHP fallback instead of Apache

PressWOW Redirect serves a redirect through WordPress PHP instead of Apache `.htaccess` in two situations. You do not need to enable any extra setting; PHP fallback runs automatically whenever Apache does not redirect the request first.

### Targets containing a `#fragment`

Apache `QSA` appends incoming query strings to the end of the target URL. If a target contains a fragment such as `/guide/#pricing`, Apache would produce `/guide/#pricing?utm_source=newsletter`, placing the query string inside the fragment where browsers and analytics tools cannot read it as a query parameter.

To prevent broken URLs while keeping rule priority intact, PressWOW Redirect stops exporting rules to `.htaccess` at the first rule (in priority order) whose target contains `#`:

- Higher-priority rules before that `#fragment` rule remain in `.htaccess`.
- PressWOW Redirect omits the `#fragment` rule and every lower-priority rule after it from `.htaccess`, and WordPress PHP evaluates them in the same order.
- When WordPress PHP serves a redirect with an incoming query string, it inserts the query string before `#fragment` (for example, `https://example.com/guide/?utm_source=newsletter#pricing`).

### Non-Apache servers or non-writable `.htaccess` files

If your site runs on Nginx, Caddy, or another server that does not read Apache `.htaccess` files, or if your Apache `.htaccess` file is not writable, PressWOW Redirect evaluates all published rules through WordPress PHP in the same priority order.

## Verify live redirect behavior

Test a live URL with `curl` or your browser’s developer tools to confirm the HTTP status code, `Location` header, and whether Apache or WordPress PHP served the redirect.

1. Run `curl -I "https://example.com/docs/special/guide?utm_source=newsletter"`, replacing `example.com` and the path with your domain and a published source path that has higher priority than any `#fragment` rule.
2. Confirm that the response shows your configured status code, preserves the query string in the `Location` header, and omits the `X-Redirect-By` header. Because Apache returns the redirect before WordPress loads, no `X-Redirect-By` header appears.
3. Optional: To test a PHP-served redirect (such as a rule whose **Target URL** is `/guide/#pricing`, or any rule on Nginx or a non-writable `.htaccess` file), run `curl -I "https://example.com/old-pricing?utm_source=newsletter"`, replacing `example.com` and `/old-pricing` with your domain and source path. Confirm that the response includes `X-Redirect-By: PressWOW Redirect` and places the query string before `#fragment` in the `Location` header.

For an Apache `.htaccess` redirect, the relevant response headers look like this:

```http
HTTP/2 301
location: https://example.com/guides/special/?utm_source=newsletter
```

For a WordPress PHP redirect with a `#fragment` target, the headers include `X-Redirect-By` and place the query string before `#fragment`:

```http
HTTP/2 301
x-redirect-by: PressWOW Redirect
location: https://example.com/guide/?utm_source=newsletter#pricing
```

## Related documentation

- For the full matching specification, supported HTTP status codes, and `.htaccess` behavior, see [Manual Redirects](../reference/features/manual-redirects.md).
- If `.htaccess` does not update or a saved redirect does not run, see [Troubleshooting](../help/troubleshooting.md).
- To test how a path matches programmatically using the `presswow-redirect/test-url` ability, see [Developer reference](../reference/developer.md).
