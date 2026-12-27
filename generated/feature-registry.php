<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 * Source: feature.json manifests
 * Regenerate with: scripts/generate-metadata-registries
 */

declare( strict_types=1 );

return array(
	'404-log'                   => array(
		'name'          => '404 Log',
		'slug'          => '404-log',
		'version'       => '1.0.0',
		'description'   => 'Logs 404 errors with URL, referrer, and user agent. Includes auto-cleanup and a quick action to create redirects from logged URLs.',
		'author'        => 'PressWOW',
		'feature_class' => 'PressWOW\\Redirect\\Features\\Log404\\Feature',
		'path'          => 'features/404-log/',
	),
	'attachment-redirect'       => array(
		'name'          => 'Attachment Redirect',
		'slug'          => 'attachment-redirect',
		'version'       => '1.0.0',
		'description'   => 'Redirects attachment pages to the parent post or homepage with a 301 permanent redirect.',
		'author'        => 'PressWOW',
		'feature_class' => 'PressWOW\\Redirect\\Features\\AttachmentRedirect\\Feature',
		'path'          => 'features/attachment-redirect/',
	),
	'auto-redirects'            => array(
		'name'          => 'Auto Redirects',
		'slug'          => 'auto-redirects',
		'version'       => '1.0.0',
		'description'   => 'Automatically creates a 301 redirect when a post or page URL slug changes. Monitors all public post types.',
		'author'        => 'PressWOW',
		'feature_class' => 'PressWOW\\Redirect\\Features\\AutoRedirects\\Feature',
		'path'          => 'features/auto-redirects/',
	),
	'disable-random-redirect'   => array(
		'name'          => 'Disable Random Redirect',
		'slug'          => 'disable-random-redirect',
		'version'       => '1.0.0',
		'description'   => 'Disables WordPress 7.2\'s built-in /random/ content redirect endpoint and rewrite rules.',
		'author'        => 'PressWOW',
		'feature_class' => 'PressWOW\\Redirect\\Features\\DisableRandomRedirect\\Feature',
		'path'          => 'features/disable-random-redirect/',
	),
	'manual-redirects'          => array(
		'name'          => 'Manual Redirects',
		'slug'          => 'manual-redirects',
		'version'       => '1.0.0',
		'description'   => 'Create and manage HTTP redirects. Rules are written to .htaccess for maximum performance.',
		'author'        => 'PressWOW',
		'feature_class' => 'PressWOW\\Redirect\\Features\\ManualRedirects\\Feature',
		'path'          => 'features/manual-redirects/',
	),
	'redirect-domain'           => array(
		'name'          => 'Redirect Domain',
		'slug'          => 'redirect-domain',
		'version'       => '1.0.0',
		'description'   => 'Redirects requests to the domain and protocol configured in Site Address, preserving the path and query string.',
		'author'        => 'PressWOW',
		'feature_class' => 'PressWOW\\Redirect\\Features\\RedirectDomain\\Feature',
		'path'          => 'features/redirect-domain/',
	),
	'trailing-segment-redirect' => array(
		'name'          => 'Trailing Segment Redirect',
		'slug'          => 'trailing-segment-redirect',
		'version'       => '1.0.0',
		'description'   => 'Redirects 404s caused by an extra trailing path segment to the valid parent post URL. For example, /my-article/junk redirects to /my-article/ if it is a published post.',
		'author'        => 'PressWOW',
		'feature_class' => 'PressWOW\\Redirect\\Features\\TrailingSegmentRedirect\\Feature',
		'path'          => 'features/trailing-segment-redirect/',
	),
);
