---
# docs-prior-knowledge: Knows how to open Tools > Available Tools in WordPress Admin.
# docs-task: Look up what Disable Random Redirect does to WordPress 7.2's /random/ endpoint and how rewrite rules stay in sync.
# docs-goal: Understand when to enable Disable Random Redirect and how it clears /random/ redirect conflicts.
# docs-scope: Activation, confirmation that the feature has no settings, disabling WordPress 7.2's /random/ endpoint and rewrite rules, automatic rewrite rule flush on feature toggle and plugin lifecycle, interaction with custom redirects matching /random/ or a custom random slug, and limits (linking to Developer reference for hook details).
# docs-out-of-scope: Conflict resolution walkthrough (link to Resolve redirect conflicts) or filter hook code and custom random slug option details (link to Developer reference).
title: Disable Random Redirect
order: 70
seo:
  description: Reference for Disable Random Redirect in PressWOW Redirect, covering how it disables the built-in /random/ endpoint in WordPress 7.2, syncs rewrite rules, and clears redirect conflicts.
---

Disable Random Redirect disables the built-in `/random/` content redirect endpoint in WordPress 7.2 and removes its rewrite rules. When the feature is active, requests to `/random/` (or a custom random slug if you changed the default) no longer redirect visitors to random posts.

## Activate or deactivate Disable Random Redirect

You can turn Disable Random Redirect on or off independently of other PressWOW Redirect features:

1. In WordPress Admin, select **Tools** > **Available Tools**.
2. In the **Redirect Features** table, find the **Disable Random Redirect** row.
3. To turn the feature on, select **Activate**; to turn it off, select **Deactivate**. WordPress reloads the screen and updates the row state.

Disable Random Redirect has no settings. After you activate it, no **Settings** link appears in the **Disable Random Redirect** row.

## Rewrite rules and plugin lifecycle

PressWOW Redirect updates WordPress rewrite rules whenever the feature or plugin state changes:

| Event | Effect on `/random/` endpoint and rewrite rules |
| --- | --- |
| Activate **Disable Random Redirect** | Disables the built-in random content redirect endpoint and flushes WordPress rewrite rules automatically. |
| Deactivate **Disable Random Redirect** | Re-enables the built-in random content redirect endpoint and flushes WordPress rewrite rules automatically. |
| Deactivate PressWOW Redirect | Restores default WordPress random content redirect behavior and flushes rewrite rules. |
| Reactivate PressWOW Redirect | Flushes rewrite rules automatically; if the feature was active before deactivation, PressWOW Redirect also reapplies Disable Random Redirect. |
| Delete PressWOW Redirect | Removes plugin options, restores default WordPress random content redirect behavior, and flushes rewrite rules. |

You do not need to open **Settings** > **Permalinks** to flush rewrite rules manually after toggling the feature.

## Custom redirects and `/random/` conflict warnings

WordPress 7.2 serves its built-in random endpoint at `/random/` by default, or at a custom random slug if you changed the default. When that built-in endpoint stays active and you publish an exact or wildcard redirect under **Tools** > **Redirects** that matches the same path, PressWOW Redirect shows a warning notice on **Tools** > **Redirects** and after you save the rule.

The warning explains that query-based `?s=` searches on that URL still redirect before your custom redirects run unless Disable Random Redirect is active. It includes a **Manage Disable Random Redirect** link that takes you directly to the feature row under **Tools** > **Available Tools**.

Activating Disable Random Redirect disables the built-in endpoint and clears the warning so your custom redirect handles `/random/` (or your custom random slug) without interference.

## Limits

Disable Random Redirect has the following constraints:

- **Higher-priority overrides:** Another plugin or theme can re-enable the built-in random endpoint if it overrides Disable Random Redirect at a higher priority. For hook details, see [Developer reference](../developer.md).
- **No automatic replacement redirect:** Disabling the built-in endpoint stops random-post redirects without redirecting `/random/` to another URL. Requests to `/random/` return HTTP `404` unless a published page or custom redirect matches that path.

## Related pages

The following pages cover related tasks and reference details:

- For information about clearing `/random/` warnings and resolving redirect conflicts, see [Resolve redirect conflicts](../../guides/resolve-redirect-conflicts.md).
- For information about creating custom redirect rules for `/random/` or other paths, see [Manual Redirects](./manual-redirects.md).
- For information about diagnosing warning notices and redirect issues, see [Troubleshooting](../../help/troubleshooting.md).
- For information about hook details and other programmatic interfaces, see [Developer reference](../developer.md).
