<?php
/**
 * Integration tests for manual redirect admin behavior.
 *
 * @package PressWOW\Redirect\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Tests;

use PressWOW\Redirect\Admin\Log_404_WP_List_Table;
use PressWOW\Redirect\Admin\Redirect_Admin_Screen;
use PressWOW\Redirect\Features\ManualRedirects\Feature as ManualRedirectFeature;
use PressWOW\Redirect\Services\Log_404_Table;
use PressWOW\Redirect\Services\Redirect_Query;
use PressWOW\Redirect\Tests\Support\Redirect_Test_Case;

final class ManualRedirectAdminIntegrationTest extends Redirect_Test_Case {
	private int $admin_id;

	public function set_up(): void {
		parent::set_up();

		$this->admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin_id );
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		unset( $_POST );

		parent::tear_down();
	}

	public function test_save_meta_boxes_normalizes_meta_and_uses_safe_default_code(): void {
		$post_id = $this->create_redirect_post();
		$post    = get_post( $post_id );

		self::assertInstanceOf( \WP_Post::class, $post );

		$_POST = array(
			'_pwredir_redirect_nonce' => wp_create_nonce( 'pwredir_redirect_meta' ),
			'pwredir_source_path'     => 'admin-created-source',
			'pwredir_target_url'      => 'https://example.test/target/?a=1',
			'pwredir_http_code'       => '999',
		);

		( new Redirect_Admin_Screen() )->save_meta_boxes( $post_id, $post );

		self::assertSame( '/admin-created-source', get_post_meta( $post_id, Redirect_Query::META_SOURCE, true ) );
		self::assertSame( 'https://example.test/target/?a=1', get_post_meta( $post_id, Redirect_Query::META_TARGET, true ) );
		self::assertSame( '301', get_post_meta( $post_id, Redirect_Query::META_CODE, true ) );
		self::assertSame( '/admin-created-source', get_post( $post_id )->post_title );
	}

	public function test_save_meta_boxes_rejects_wordpress_core_source_paths(): void {
		$post_id = $this->create_redirect_post();
		$post    = get_post( $post_id );

		self::assertInstanceOf( \WP_Post::class, $post );

		$_POST = array(
			'_pwredir_redirect_nonce' => wp_create_nonce( 'pwredir_redirect_meta' ),
			'pwredir_source_path'     => '/wp-admin/options.php',
			'pwredir_target_url'      => '/safe-target/',
			'pwredir_http_code'       => '302',
		);

		( new Redirect_Admin_Screen() )->save_meta_boxes( $post_id, $post );

		self::assertSame( '', get_post_meta( $post_id, Redirect_Query::META_SOURCE, true ) );
		self::assertSame( '', get_post_meta( $post_id, Redirect_Query::META_TARGET, true ) );
		self::assertSame( '', get_post_meta( $post_id, Redirect_Query::META_CODE, true ) );
		self::assertNotFalse( get_transient( 'pwredir_blocked_source_' . $this->admin_id ) );
	}

	public function test_save_meta_boxes_rejects_absolute_url_source_paths(): void {
		$post_id = $this->create_redirect_post();
		$post    = get_post( $post_id );

		self::assertInstanceOf( \WP_Post::class, $post );

		$_POST = array(
			'_pwredir_redirect_nonce' => wp_create_nonce( 'pwredir_redirect_meta' ),
			'pwredir_source_path'     => 'HTTPS://example.com/source',
			'pwredir_target_url'      => '/safe-target/',
			'pwredir_http_code'       => '301',
		);

		( new Redirect_Admin_Screen() )->save_meta_boxes( $post_id, $post );

		self::assertSame( '', get_post_meta( $post_id, Redirect_Query::META_SOURCE, true ) );
		self::assertSame( '', get_post_meta( $post_id, Redirect_Query::META_TARGET, true ) );
		self::assertNotFalse( get_transient( 'pwredir_blocked_source_' . $this->admin_id ) );
	}

	public function test_404_log_create_redirect_action_preserves_source_path_once(): void {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

		Log_404_Table::create_table();
		$table = new Log_404_Table();
		$table->log( '/missing-from-log/?q=one two', '', 'PressWOW Test Browser' );

		$entries = $table->get_entries( page: 1, per_page: 1 );
		self::assertCount( 1, $entries['items'] );

		$list_table = new Log_404_WP_List_Table( $table );
		$html       = $list_table->column_url( $entries['items'][0] );

		self::assertSame( 1, preg_match( '/href="([^"]+)"/', $html, $matches ) );

		$url = html_entity_decode( $matches[1], ENT_QUOTES );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

		self::assertSame( '/missing-from-log/?q=one two', $query['source_path'] ?? null );
		self::assertStringNotContainsString( '%2Fmissing-from-log', $query['source_path'] ?? '' );
	}

	public function test_simplify_post_statuses_attaches_inline_script_without_raw_script_output(): void {
		$previous_screen       = $GLOBALS['current_screen'] ?? null;
		$previous_typenow      = $GLOBALS['typenow'] ?? null;
		$GLOBALS['typenow']    = Redirect_Query::POST_TYPE;
		$previous_post_type    = $_GET['post_type'] ?? null;
		$_GET['post_type']     = Redirect_Query::POST_TYPE;
		set_current_screen( Redirect_Query::POST_TYPE );
		$screen                = new Redirect_Admin_Screen();

		ob_start();
		$screen->enqueue_admin_assets( 'post.php' );
		$screen->simplify_post_statuses( 'post.php' );
		$output = (string) ob_get_clean();

		$after_scripts = wp_scripts()->get_data( 'pwredir-target-url-autocomplete', 'after' );
		$inline_js     = is_array( $after_scripts ) ? implode( "\n", $after_scripts ) : '';

		$GLOBALS['current_screen'] = $previous_screen;
		$GLOBALS['typenow']        = $previous_typenow;
		if ( null === $previous_post_type ) {
			unset( $_GET['post_type'] );
		} else {
			$_GET['post_type'] = $previous_post_type;
		}

		self::assertSame( '', $output );
		self::assertStringContainsString( 'Review', $inline_js );
		self::assertStringContainsString( 'hidden_post_status', $inline_js );
		self::assertStringContainsString( 'reviewOption.selected = true', $inline_js );
		self::assertStringNotContainsString( '#title', $inline_js );
	}

	public function test_render_code_column_marks_auto_icon_hidden_and_adds_screen_reader_text(): void {
		$redirect_id = $this->create_redirect_post();
		update_post_meta( $redirect_id, Redirect_Query::META_CODE, '301' );
		update_post_meta( $redirect_id, Redirect_Query::META_AUTO, '1' );

		ob_start();
		( new Redirect_Admin_Screen() )->render_column( 'pwredir_code', $redirect_id );
		$output = (string) ob_get_clean();

		self::assertStringContainsString( '<span class="pwredir-code-cell">', $output );
		self::assertStringContainsString( 'aria-hidden="true"', $output );
		self::assertStringContainsString( '<span class="screen-reader-text">Auto-created</span>', $output );
	}

	public function test_404_log_list_table_declares_url_primary_column_and_accessible_checkbox_label(): void {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

		Log_404_Table::create_table();
		$table = new Log_404_Table();
		$table->log( '/missing-checkbox-label/', '', 'PressWOW Test Browser' );

		$entries    = $table->get_entries( page: 1, per_page: 1 );
		$list_table = new Log_404_WP_List_Table( $table );
		$cb_html    = $list_table->column_cb( $entries['items'][0] );

		self::assertSame( 'url', $list_table->get_primary_column() );
		self::assertStringContainsString( '<label class="screen-reader-text" for="cb-select-', $cb_html );
		self::assertStringContainsString( 'Select /missing-checkbox-label/', $cb_html );
	}

	public function test_feature_register_admin_hooks_wires_admin_screen_callbacks(): void {
		$feature = new ManualRedirectFeature();
		$feature->register_admin_hooks();

		$save_hook         = $GLOBALS['wp_filter'][ 'save_post_' . Redirect_Query::POST_TYPE ] ?? null;
		$registered_screen = null;

		self::assertInstanceOf( \WP_Hook::class, $save_hook );
		foreach ( $save_hook->callbacks[10] ?? array() as $entry ) {
			$function = $entry['function'] ?? null;
			if ( is_array( $function ) && $function[0] instanceof Redirect_Admin_Screen && 'save_meta_boxes' === ( $function[1] ?? null ) ) {
				$registered_screen = $function[0];
				break;
			}
		}

		self::assertInstanceOf( Redirect_Admin_Screen::class, $registered_screen );
		self::assertSame( 10, has_action( 'add_meta_boxes', array( $registered_screen, 'add_meta_boxes' ) ) );
		self::assertSame( 10, has_action( 'save_post_' . Redirect_Query::POST_TYPE, array( $registered_screen, 'save_meta_boxes' ) ) );
		self::assertSame( 10, has_action( 'admin_enqueue_scripts', array( $registered_screen, 'enqueue_admin_assets' ) ) );
		self::assertSame( 20, has_action( 'admin_enqueue_scripts', array( $registered_screen, 'simplify_post_statuses' ) ) );
	}

	private function create_redirect_post(): int {
		return (int) wp_insert_post(
			array(
				'post_type'   => Redirect_Query::POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => '',
			)
		);
	}
}
