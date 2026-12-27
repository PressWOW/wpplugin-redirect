<?php
/**
 * WordPress Abilities API registration for PressWOW Redirect.
 *
 * @package PressWOW\Redirect\Abilities
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Abilities;

use PressWOW\Redirect\Admin\Feature_Manager;
use PressWOW\Redirect\Services\Conflict_Monitor;
use PressWOW\Redirect\Services\Log_404_Table;
use PressWOW\Redirect\Services\Redirect_Pattern;
use PressWOW\Redirect\Services\Redirect_Query;
use WP_Error;

/**
 * Registers read-only, feature-gated WordPress abilities for PressWOW Redirect.
 */
final class Abilities_Registrar {

	/**
	 * Ability category slug for this plugin.
	 */
	private const CATEGORY_SLUG = 'presswow-redirect';

	/**
	 * Constructor.
	 *
	 * @param Feature_Manager  $feature_manager  Feature manager service.
	 * @param Redirect_Query   $redirect_query   Redirect query service.
	 * @param Redirect_Pattern $redirect_pattern Redirect pattern service.
	 * @param Conflict_Monitor $conflict_monitor Conflict monitor service.
	 */
	public function __construct(
		private Feature_Manager $feature_manager,
		private Redirect_Query $redirect_query,
		private Redirect_Pattern $redirect_pattern,
		private Conflict_Monitor $conflict_monitor,
	) {}

	/**
	 * Register WordPress Abilities API hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/**
	 * Register the plugin ability category when absent.
	 *
	 * @return void
	 */
	public function register_category(): void {
		if ( wp_has_ability_category( self::CATEGORY_SLUG ) ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY_SLUG,
			array(
				'label'       => __( 'PressWOW Redirect', 'presswow-redirect' ),
				'description' => __( 'Read-only redirect rules, URL match diagnostics, and 404 log queries.', 'presswow-redirect' ),
			)
		);
	}

	/**
	 * Register active feature-gated read-only abilities.
	 *
	 * @return void
	 */
	public function register_abilities(): void {
		$this->register_list_features();

		if ( $this->feature_manager->is_active( 'manual-redirects' ) || $this->feature_manager->is_active( 'auto-redirects' ) ) {
			$this->register_list_redirects();
		}

		if ( $this->feature_manager->is_active( 'manual-redirects' ) ) {
			$this->register_test_url();
		}

		if ( $this->feature_manager->is_active( '404-log' ) ) {
			$this->register_list_404_logs();
		}
	}

	/**
	 * Register `presswow-redirect/list-features`.
	 *
	 * @return void
	 */
	private function register_list_features(): void {
		wp_register_ability(
			'presswow-redirect/list-features',
			array(
				'label'                 => __( 'List Redirect Features', 'presswow-redirect' ),
				'description'           => __( 'List configured PressWOW Redirect features, active states, and WordPress random redirect status.', 'presswow-redirect' ),
				'category'              => self::CATEGORY_SLUG,
				'input_schema'          => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'         => array(
					'type'       => 'object',
					'properties' => array(
						'features'                        => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'slug'        => array( 'type' => 'string' ),
									'name'        => array( 'type' => 'string' ),
									'description' => array( 'type' => 'string' ),
									'active'      => array( 'type' => 'boolean' ),
								),
							),
						),
						'total'                           => array( 'type' => 'integer' ),
						'random_content_redirect_enabled' => array( 'type' => 'boolean' ),
					),
					'required'   => array( 'features', 'total', 'random_content_redirect_enabled' ),
				),
				'execute_callback'      => array( $this, 'execute_list_features' ),
				'required_capabilities' => array( 'manage_options' ),
				'permission_callback'   => static fn(): bool => current_user_can( 'manage_options' ),
				'meta'                  => $this->readonly_meta(),
			)
		);
	}

	/**
	 * Register `presswow-redirect/list-redirects`.
	 *
	 * @return void
	 */
	private function register_list_redirects(): void {
		wp_register_ability(
			'presswow-redirect/list-redirects',
			array(
				'label'                 => __( 'List Redirects', 'presswow-redirect' ),
				'description'           => __( 'Return stored published or review-queued redirects in rule evaluation order.', 'presswow-redirect' ),
				'category'              => self::CATEGORY_SLUG,
				'input_schema'          => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'default'              => array(),
					'properties'           => array(
						'status' => array(
							'type'        => 'string',
							'enum'        => array( 'publish', Redirect_Query::STATUS_REVIEW ),
							'default'     => 'publish',
							'description' => __( 'Redirect post status to list.', 'presswow-redirect' ),
						),
						'limit'  => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 200,
							'default'     => 50,
							'description' => __( 'Maximum number of redirects to return.', 'presswow-redirect' ),
						),
					),
				),
				'output_schema'         => array(
					'type'       => 'object',
					'properties' => array(
						'items' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'     => array( 'type' => 'integer' ),
									'source' => array( 'type' => 'string' ),
									'target' => array( 'type' => 'string' ),
									'code'   => array( 'type' => 'integer' ),
									'status' => array( 'type' => 'string' ),
									'auto'   => array( 'type' => 'boolean' ),
								),
							),
						),
						'total' => array( 'type' => 'integer' ),
					),
					'required'   => array( 'items', 'total' ),
				),
				'execute_callback'      => array( $this, 'execute_list_redirects' ),
				'required_capabilities' => array( 'manage_options' ),
				'permission_callback'   => static fn(): bool => current_user_can( 'manage_options' ),
				'meta'                  => $this->readonly_meta(),
			)
		);
	}

	/**
	 * Register `presswow-redirect/test-url`.
	 *
	 * @return void
	 */
	private function register_test_url(): void {
		wp_register_ability(
			'presswow-redirect/test-url',
			array(
				'label'                 => __( 'Test Redirect Path', 'presswow-redirect' ),
				'description'           => __( 'Evaluate which published manual redirect rule would match a given URL path.', 'presswow-redirect' ),
				'category'              => self::CATEGORY_SLUG,
				'input_schema'          => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'path' ),
					'properties'           => array(
						'path' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'description' => __( 'Relative URL path to test (for example /old-page).', 'presswow-redirect' ),
						),
					),
				),
				'output_schema'         => array(
					'type'       => 'object',
					'properties' => array(
						'path'                    => array( 'type' => 'string' ),
						'matched'                 => array( 'type' => 'boolean' ),
						'protected'               => array( 'type' => 'boolean' ),
						'shadows_random_redirect' => array( 'type' => 'boolean' ),
						'redirect'                => array( 'type' => array( 'object', 'null' ) ),
					),
					'required'   => array( 'path', 'matched', 'protected', 'shadows_random_redirect', 'redirect' ),
				),
				'execute_callback'      => array( $this, 'execute_test_url' ),
				'required_capabilities' => array( 'manage_options' ),
				'permission_callback'   => static fn(): bool => current_user_can( 'manage_options' ),
				'meta'                  => $this->readonly_meta(),
			)
		);
	}

	/**
	 * Register `presswow-redirect/list-404-logs`.
	 *
	 * @return void
	 */
	private function register_list_404_logs(): void {
		wp_register_ability(
			'presswow-redirect/list-404-logs',
			array(
				'label'                 => __( 'List 404 Logs', 'presswow-redirect' ),
				'description'           => __( 'Return paginated entries recorded by the 404 Log feature.', 'presswow-redirect' ),
				'category'              => self::CATEGORY_SLUG,
				'input_schema'          => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'default'              => array(),
					'properties'           => array(
						'page'     => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'default'     => 1,
							'description' => __( '1-based results page number.', 'presswow-redirect' ),
						),
						'per_page' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 20,
							'description' => __( 'Maximum number of rows per page.', 'presswow-redirect' ),
						),
					),
				),
				'output_schema'         => array(
					'type'       => 'object',
					'properties' => array(
						'items' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'         => array( 'type' => 'integer' ),
									'url'        => array( 'type' => 'string' ),
									'referrer'   => array( 'type' => 'string' ),
									'user_agent' => array( 'type' => 'string' ),
									'created_at' => array( 'type' => 'string' ),
								),
							),
						),
						'total' => array( 'type' => 'integer' ),
					),
					'required'   => array( 'items', 'total' ),
				),
				'execute_callback'      => array( $this, 'execute_list_404_logs' ),
				'required_capabilities' => array( 'manage_options' ),
				'permission_callback'   => static fn(): bool => current_user_can( 'manage_options' ),
				'meta'                  => $this->readonly_meta(),
			)
		);
	}

	/**
	 * Execute `presswow-redirect/list-features`.
	 *
	 * @param mixed $input Validated ability input.
	 * @return array<string, mixed>
	 */
	public function execute_list_features( mixed $input = null ): array {
		unset( $input );

		$items = array();
		foreach ( $this->feature_manager->get_all_features() as $slug => $feature ) {
			$items[] = array(
				'slug'        => (string) $slug,
				'name'        => (string) ( $feature['name'] ?? $slug ),
				'description' => (string) ( $feature['description'] ?? '' ),
				'active'      => $this->feature_manager->is_active( (string) $slug ),
			);
		}

		$random_enabled = ! function_exists( 'wp_is_random_content_redirect_enabled' ) || wp_is_random_content_redirect_enabled();

		return array(
			'features'                        => $items,
			'total'                           => count( $items ),
			'random_content_redirect_enabled' => $random_enabled,
		);
	}

	/**
	 * Execute `presswow-redirect/list-redirects`.
	 *
	 * @param mixed $input Validated ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_list_redirects( mixed $input = null ): array|WP_Error {
		if ( ! $this->feature_manager->is_active( 'manual-redirects' ) && ! $this->feature_manager->is_active( 'auto-redirects' ) ) {
			return new WP_Error(
				'pwredir_feature_inactive',
				__( 'Neither Manual Redirects nor Auto Redirects is active.', 'presswow-redirect' ),
				array( 'status' => 400 )
			);
		}

		$status = 'publish';
		$limit  = 50;
		if ( is_array( $input ) ) {
			if ( isset( $input['status'] ) && in_array( $input['status'], array( 'publish', Redirect_Query::STATUS_REVIEW ), true ) ) {
				$status = $input['status'];
			}
			if ( isset( $input['limit'] ) && is_numeric( $input['limit'] ) ) {
				$limit = max( 1, min( 200, (int) $input['limit'] ) );
			}
		}

		$items = array();
		if ( 'publish' === $status ) {
			foreach ( array_slice( $this->redirect_query->get_all_redirects(), 0, $limit ) as $redirect ) {
				$items[] = array(
					'id'     => $redirect['id'],
					'source' => $redirect['source'],
					'target' => $redirect['target'],
					'code'   => $redirect['code'],
					'status' => 'publish',
					'auto'   => '1' === (string) get_post_meta( $redirect['id'], Redirect_Query::META_AUTO, true ),
				);
			}
		} else {
			$posts = get_posts(
				array(
					'post_type'      => Redirect_Query::POST_TYPE,
					'post_status'    => Redirect_Query::STATUS_REVIEW,
					'posts_per_page' => $limit,
					'no_found_rows'  => true,
					'orderby'        => 'ID',
					'order'          => 'ASC',
				)
			);

			foreach ( $posts as $post ) {
				$code    = (int) get_post_meta( $post->ID, Redirect_Query::META_CODE, true );
				$items[] = array(
					'id'     => $post->ID,
					'source' => (string) get_post_meta( $post->ID, Redirect_Query::META_SOURCE, true ),
					'target' => (string) get_post_meta( $post->ID, Redirect_Query::META_TARGET, true ),
					'code'   => 0 !== $code ? $code : 301,
					'status' => Redirect_Query::STATUS_REVIEW,
					'auto'   => '1' === (string) get_post_meta( $post->ID, Redirect_Query::META_AUTO, true ),
				);
			}
		}

		return array(
			'items' => $items,
			'total' => count( $items ),
		);
	}

	/**
	 * Execute `presswow-redirect/test-url`.
	 *
	 * @param mixed $input Validated ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_test_url( mixed $input = null ): array|WP_Error {
		if ( ! $this->feature_manager->is_active( 'manual-redirects' ) ) {
			return new WP_Error(
				'pwredir_feature_inactive',
				__( 'The Manual Redirects feature is not active.', 'presswow-redirect' ),
				array( 'status' => 400 )
			);
		}

		$raw_path = is_array( $input ) && is_string( $input['path'] ?? null ) ? $input['path'] : '';
		$path     = Redirect_Query::normalize_path( $raw_path );

		if ( '' === $path ) {
			return new WP_Error(
				'pwredir_invalid_path',
				__( 'A non-empty URL path is required.', 'presswow-redirect' ),
				array( 'status' => 400 )
			);
		}

		$protected = $this->redirect_pattern->is_protected_path( $path );
		$redirect  = $protected ? null : $this->redirect_query->match_path( $path );

		return array(
			'path'                    => $path,
			'matched'                 => null !== $redirect,
			'protected'               => $protected,
			'shadows_random_redirect' => $this->conflict_monitor->shadows_random_redirect( $path ),
			'redirect'                => $redirect,
		);
	}

	/**
	 * Execute `presswow-redirect/list-404-logs`.
	 *
	 * @param mixed $input Validated ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_list_404_logs( mixed $input = null ): array|WP_Error {
		if ( ! $this->feature_manager->is_active( '404-log' ) ) {
			return new WP_Error(
				'pwredir_feature_inactive',
				__( 'The 404 Log feature is not active.', 'presswow-redirect' ),
				array( 'status' => 400 )
			);
		}

		$page     = 1;
		$per_page = 20;
		if ( is_array( $input ) ) {
			if ( isset( $input['page'] ) && is_numeric( $input['page'] ) ) {
				$page = max( 1, (int) $input['page'] );
			}
			if ( isset( $input['per_page'] ) && is_numeric( $input['per_page'] ) ) {
				$per_page = max( 1, min( 100, (int) $input['per_page'] ) );
			}
		}

		$result = ( new Log_404_Table() )->get_entries( $page, $per_page );
		$items  = array();

		foreach ( $result['items'] as $row ) {
			$items[] = array(
				'id'         => (int) ( $row->id ?? 0 ),
				'url'        => (string) ( $row->url ?? '' ),
				'referrer'   => (string) ( $row->referrer ?? '' ),
				'user_agent' => (string) ( $row->user_agent ?? '' ),
				'created_at' => (string) ( $row->created_at ?? '' ),
			);
		}

		return array(
			'items' => $items,
			'total' => $result['total'],
		);
	}

	/**
	 * Return shared REST-exposed read-only ability metadata.
	 *
	 * @return array{public: bool, show_in_rest: bool, annotations: array{readonly: bool, destructive: bool, idempotent: bool}}
	 */
	private function readonly_meta(): array {
		return array(
			'public'       => true,
			'show_in_rest' => true,
			'annotations'  => array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),
		);
	}
}
