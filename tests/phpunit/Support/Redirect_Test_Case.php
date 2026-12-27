<?php
/**
 * Shared integration test base for PressWOW Redirect.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests\Support;

use PressWOW\Redirect\PostTypes\Redirect_Post_Type;
use PressWOW\Redirect\Services\Log_404_Table;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Taxonomies\Redirect_Category_Taxonomy;

/**
 * Registers redirect-owned WordPress objects for isolated integration tests.
 */
abstract class Redirect_Test_Case extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		( new Redirect_Category_Taxonomy() )->register();
		( new Redirect_Post_Type() )->register();
		( new Redirect_Query() )->register_review_status();

		update_option( 'pwredir_active_features', array(), false );
		$this->set_permalink_structure( '/%postname%/' );
		$_SERVER['REQUEST_URI'] = '/';
	}

	public function tear_down(): void {
		Log_404_Table::drop_table();
		Redirect_Query::invalidate_cache();

		delete_option( 'pwredir_active_features' );
		delete_option( 'pwredir_active_features_autoload_version' );
		delete_option( 'pwredir_feature_settings_migrated_version' );
		delete_option( 'pwredir_404_log_db_version' );
		delete_option( 'pwredir_target_rules_version' );
		delete_option( 'pwredir_feature_404_log_settings' );
		delete_option( 'pwredir_feature_auto_redirects_settings' );

		if ( post_type_exists( Redirect_Query::POST_TYPE ) ) {
			unregister_post_type( Redirect_Query::POST_TYPE );
		}

		if ( taxonomy_exists( Redirect_Query::TAXONOMY ) ) {
			unregister_taxonomy( Redirect_Query::TAXONOMY );
		}

		$_SERVER['REQUEST_URI'] = '/';
		unset( $_SERVER['HTTP_REFERER'], $_SERVER['HTTP_USER_AGENT'] );

		parent::tear_down();
	}
}
