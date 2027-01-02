---
# docs-prior-knowledge: Knows how to open Tools > Available Tools in WordPress Admin.
# docs-task: Look up what Disable Random Redirect does to WordPress 7.2's /random/ endpoint and how rewrite rules stay in sync.
# docs-goal: Understand when to enable Disable Random Redirect and how it clears /random/ redirect conflicts.
# docs-scope: Activation, confirmation that the feature has no settings, disabling WordPress 7.2's /random/ endpoint and rewrite rules, automatic rewrite rule flush on feature toggle and plugin lifecycle, interaction with custom redirects matching /random/ or custom wp_random_base, and limits.
# docs-out-of-scope: Conflict resolution walkthrough (link to Resolve redirect conflicts) or filter hook code (link to Developer reference).
title: Disable Random Redirect
order: 70
seo:
  description: Reference for Disable Random Redirect in PressWOW Redirect, explaining how it disables the built-in /random/ content redirect endpoint and rewrite rules in WordPress 7.2.
---

Disable Random Redirect disables the built-in `/random/` content redirect endpoint in WordPress 7.2 and removes its rewrite rules. When the feature is active, requests to `/random/` (or your site’s configured random base slug) no longer redirect visitors to random posts.

## Activate or deactivate Disable Random Redirect

You can turn Disable Random Redirect on or off independently of other PressWOW Redirect features:

1. In WordPress Admin, select **Tools** > **Available Tools**.
2. In the **Redirect Features** table, find the **Disable Random Redirect** row.
3. To turn the feature on, select **Activate**; to turn it off, select **Deactivate**.

WordPress reloads the screen and updates the row state.

## Settings

Disable Random Redirect has no settings. When the feature is active, no **Settings** link appears in the **Disable Random Redirect** row under **Tools** > **Available Tools**.

## Rewrite rules and plugin lifecycle

PressWOW Redirect keeps WordPress rewrite rules synchronized whenever the feature or plugin state changes:

| Event | Effect on `/random/` endpoint and rewrite rules |
| --- | --- |
| Activate **Disable Random Redirect** | Disables the built-in random content redirect endpoint and flushes WordPress rewrite rules automatically. |
| Deactivate **Disable Random Redirect** | Re-enables the built-in random content redirect endpoint and flushes WordPress rewrite rules automatically. |
| Deactivate PressWOW Redirect | Restores default WordPress random content redirect behavior and flushes rewrite rules. |
| Reactivate PressWOW Redirect | If the feature was active before deactivation, reapplies **Disable Random Redirect** and flushes rewrite rules automatically. |
| Delete PressWOW Redirect | Removes plugin options, restores default WordPress random content redirect behavior, and flushes rewrite rules. |

You do not need to open **Settings** > **Permalinks** to flush rewrite rules manually after toggling the feature.

## Custom redirects and `/random/` shadowing warnings

WordPress 7.2 serves its built-in random endpoint at `/random/` by default, or at a custom base slug when a site sets the `wp_random_base` option. When the built-in WordPress random endpoint remains active and you publish an exact or wildcard redirect under **Tools** > **Redirects** that matches the same path, PressWOW Redirect displays a warning notice on **Tools** > **Redirects** and after saving the rule.

The warning explains that query-based `?s=` searches on that URL still redirect before template redirects run unless Disable Random Redirect is active, and provides a **Manage Disable Random Redirect** link to the feature row under **Tools** > **Available Tools**.

Activating Disable Random Redirect disables the built-in endpoint and clears the warning so your custom redirect handles `/random/` (or the configured random base path) without interference.

## Limits

Disable Random Redirect has the following constraints:

- **Higher-priority filters:** PressWOW Redirect disables the endpoint by filtering `wp_enable_random_content_redirect` at priority `999`. If another plugin or theme filters `wp_enable_random_content_redirect` at a priority higher than `999` and returns `true`, that filter runs after PressWOW Redirect and keeps the built-in random endpoint active. For hook details, see [Developer reference](../developer.md).
- **No automatic replacement redirect:** Disabling the built-in endpoint stops random-post redirects without redirecting `/random/` to another URL. Requests to `/random/` return a `404` response unless a published page or custom redirect matches that path.
- **No `.htaccess` rules:** Disable Random Redirect controls WordPress rewrite rules inside WordPress and does not write rules to Apache `.htaccess`.

## Related pages

See these related pages:

- For a walkthrough of clearing `/random/` warnings and resolving redirect conflicts, see [Resolve redirect conflicts](../../guides/resolve-redirect-conflicts.md).
- For creating custom redirect rules for `/random/` or other paths, see [Manual Redirects](./manual-redirects.md).
- For diagnosing warning notices and redirect issues, see [Troubleshooting](../../help/troubleshooting.md).
- For `wp_enable_random_content_redirect` filter details and other programmatic interfaces, see [Developer reference](../developer.md).
