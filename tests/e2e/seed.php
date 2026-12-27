<?php
/**
 * E2E seed data for PressWOW Redirect.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

use PressWOW\Redirect\PostTypes\Redirect_Post_Type;
use PressWOW\Redirect\Services\Htaccess_Manager;
use PressWOW\Redirect\Services\Log_404_Table;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Taxonomies\Redirect_Category_Taxonomy;

update_option(
	'pwredir_active_features',
	array(
		'manual-redirects',
		'auto-redirects',
		'404-log',
		'trailing-segment-redirect',
		'attachment-redirect',
	),
	false
);

switch_theme( 'twentytwentyfive' );

( new Redirect_Category_Taxonomy() )->register();
( new Redirect_Post_Type() )->register();
( new Redirect_Query() )->register_review_status();
Log_404_Table::create_table();

global $wpdb;

$e2e_post_ids = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT ID FROM {$wpdb->posts} WHERE post_type IN ( 'post', 'page', %s ) AND post_name LIKE %s",
		Redirect_Query::POST_TYPE,
		$wpdb->esc_like( 'pwredir-e2e-' ) . '%'
	)
);

foreach ( $e2e_post_ids as $post_id ) {
	wp_delete_post( (int) $post_id, true );
}

$e2e_redirect_ids = get_posts(
	array(
		'post_type'      => Redirect_Query::POST_TYPE,
		'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private', 'trash', Redirect_Query::STATUS_REVIEW ),
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'meta_query'     => array(
			array(
				'key'     => Redirect_Query::META_SOURCE,
				'value'   => '/pwredir-e2e-',
				'compare' => 'LIKE',
			),
		),
	)
);

foreach ( $e2e_redirect_ids as $post_id ) {
	wp_delete_post( (int) $post_id, true );
}

Htaccess_Manager::clear_rules();

$target = get_page_by_path( 'pwredir-e2e-target', OBJECT, 'page' );
if ( ! $target instanceof WP_Post ) {
	wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'PressWOW Redirect E2E Target',
			'post_name'    => 'pwredir-e2e-target',
			'post_content' => 'PressWOW redirect target reached.',
		)
	);
}

$query = new Redirect_Query();
$query->create_redirect( '/pwredir-e2e-old', '/pwredir-e2e-target/', 302 );
$query->create_redirect( '/pwredir-e2e-target-has-query', '/pwredir-e2e-target/?seed=1', 301 );
$query->create_redirect( '/pwredir-e2e-case-source', '/pwredir-e2e-target/', 301 );

foreach ( array( 301, 302, 307, 308 ) as $status_code ) {
	$query->create_redirect( "/pwredir-e2e-code-{$status_code}", '/pwredir-e2e-target/', $status_code );
}

$log_table = new Log_404_Table();
$log_table->delete_all();
$log_table->log( '/pwredir-e2e-missing-from-log/', 'https://example.test/referrer', 'PressWOW E2E Browser' );
$log_table->log( '/pwredir-e2e-delete-one/', '', 'PressWOW E2E Browser' );
$log_table->log( '/pwredir-e2e-bulk-delete/', '', 'PressWOW E2E Browser' );
$log_table->log( '/pwredir-e2e-delete-all/', '', 'PressWOW E2E Browser' );
$log_table->log( '/aaa-pwredir-e2e-sort/', '', 'PressWOW E2E Browser' );

for ( $i = 1; $i <= 55; ++$i ) {
	$log_table->log( sprintf( '/pwredir-e2e-page-%02d/', $i ), '', 'PressWOW E2E Browser' );
}

$log_table->log( '/zzz-pwredir-e2e-sort/', '', 'PressWOW E2E Browser' );

flush_rewrite_rules();
