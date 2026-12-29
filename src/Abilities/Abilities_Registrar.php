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

	private const CATEGORY_SLUG = 'presswow-redirect';

	public function __construct(
		private Feature_Manager $feature_manager,
		private Redirect_Query $redirect_query,
		private Redirect_Pattern $redirect_pattern,
		private Conflict_Monitor $conflict_monitor,
	) {}

	public function register_hooks(): void {
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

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

	public function register_abilities(): void {
		$meta = array(
			'public'       => true,
			'show_in_rest' => true,
			'annotations'  => array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),
		);

		foreach ( $this->get_ability_definitions() as $name => $definition ) {
			if ( ! $definition['enabled'] ) {
				continue;
			}

			wp_register_ability(
				$name,
				array(
					'label'                 => $definition['label'],
					'description'           => $definition['description'],
					'category'              => self::CATEGORY_SLUG,
					'input_schema'          => $definition['input_schema'],
					'output_schema'         => $definition['output_schema'],
					'execute_callback'      => $definition['execute_callback'],
					'required_capabilities' => array( 'manage_options' ),
					'meta'                  => $meta,
				)
			);
		}
	}

	/**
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

		return array(
			'features'                        => $items,
			'total'                           => count( $items ),
			'random_content_redirect_enabled' => wp_is_random_content_redirect_enabled(),
		);
	}

	/**
	 * @param mixed $input Validated ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_list_redirects( mixed $input = null ): array|WP_Error {
		if ( ! $this->has_redirect_features() ) {
			return $this->inactive_feature_error( __( 'Neither Manual Redirects nor Auto Redirects is active.', 'presswow-redirect' ) );
		}

		$status = is_array( $input ) && in_array( $input['status'] ?? null, array( 'publish', Redirect_Query::STATUS_REVIEW ), true ) ? $input['status'] : 'publish';
		$limit  = is_array( $input ) && is_numeric( $input['limit'] ?? null ) ? max( 1, min( 200, (int) $input['limit'] ) ) : 50;
		$items  = array();

		if ( 'publish' === $status ) {
			foreach ( array_slice( $this->redirect_query->get_all_redirects(), 0, $limit ) as $redirect ) {
				$items[] = array(
					'id'     => $redirect['id'],
					'source' => $redirect['source'],
					'target' => $redirect['target'],
					'code'   => $redirect['code'],
					'status' => 'publish',
					'auto'   => $redirect['auto'],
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
	 * @param mixed $input Validated ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_test_url( mixed $input = null ): array|WP_Error {
		if ( ! $this->feature_manager->is_active( 'manual-redirects' ) ) {
			return $this->inactive_feature_error( __( 'The Manual Redirects feature is not active.', 'presswow-redirect' ) );
		}

		$path = Redirect_Query::normalize_path( is_array( $input ) && is_string( $input['path'] ?? null ) ? $input['path'] : '' );
		if ( '' === $path ) {
			return new WP_Error( 'pwredir_invalid_path', __( 'A non-empty URL path is required.', 'presswow-redirect' ), array( 'status' => 400 ) );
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
	 * @param mixed $input Validated ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_list_404_logs( mixed $input = null ): array|WP_Error {
		if ( ! $this->feature_manager->is_active( '404-log' ) ) {
			return $this->inactive_feature_error( __( 'The 404 Log feature is not active.', 'presswow-redirect' ) );
		}

		$page     = is_array( $input ) && is_numeric( $input['page'] ?? null ) ? max( 1, (int) $input['page'] ) : 1;
		$per_page = is_array( $input ) && is_numeric( $input['per_page'] ?? null ) ? max( 1, min( 100, (int) $input['per_page'] ) ) : 20;
		$result   = ( new Log_404_Table() )->get_entries( $page, $per_page );
		$items    = array();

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

	private function has_redirect_features(): bool {
		return $this->feature_manager->is_active( 'manual-redirects' ) || $this->feature_manager->is_active( 'auto-redirects' );
	}

	private function inactive_feature_error( string $message ): WP_Error {
		return new WP_Error( 'pwredir_feature_inactive', $message, array( 'status' => 400 ) );
	}

	/**
	 * @param array<string, array<string, mixed>> $item_properties Item schema properties.
	 * @return array<string, mixed>
	 */
	private function list_output_schema( array $item_properties ): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'items' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => $item_properties,
					),
				),
				'total' => array( 'type' => 'integer' ),
			),
			'required'   => array( 'items', 'total' ),
		);
	}

	/**
	 * @return array<string, array{enabled: bool, label: string, description: string, input_schema: array<string, mixed>, output_schema: array<string, mixed>, execute_callback: callable}>
	 */
	private function get_ability_definitions(): array {
		$string = array( 'type' => 'string' );
		$int    = array( 'type' => 'integer' );
		$bool   = array( 'type' => 'boolean' );

		return array(
			'presswow-redirect/list-features'  => array(
				'enabled'          => true,
				'label'            => __( 'List Redirect Features', 'presswow-redirect' ),
				'description'      => __( 'List configured PressWOW Redirect features, active states, and WordPress random redirect status.', 'presswow-redirect' ),
				'input_schema'     => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'    => array(
					'type'       => 'object',
					'properties' => array(
						'features'                        => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'slug'        => $string,
									'name'        => $string,
									'description' => $string,
									'active'      => $bool,
								),
							),
						),
						'total'                           => $int,
						'random_content_redirect_enabled' => $bool,
					),
					'required'   => array( 'features', 'total', 'random_content_redirect_enabled' ),
				),
				'execute_callback' => array( $this, 'execute_list_features' ),
			),
			'presswow-redirect/list-redirects' => array(
				'enabled'          => $this->has_redirect_features(),
				'label'            => __( 'List Redirects', 'presswow-redirect' ),
				'description'      => __( 'Return stored published or review-queued redirects in rule evaluation order.', 'presswow-redirect' ),
				'input_schema'     => array(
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
				'output_schema'    => $this->list_output_schema(
					array(
						'id'     => $int,
						'source' => $string,
						'target' => $string,
						'code'   => $int,
						'status' => $string,
						'auto'   => $bool,
					)
				),
				'execute_callback' => array( $this, 'execute_list_redirects' ),
			),
			'presswow-redirect/test-url'       => array(
				'enabled'          => $this->feature_manager->is_active( 'manual-redirects' ),
				'label'            => __( 'Test Redirect Path', 'presswow-redirect' ),
				'description'      => __( 'Evaluate which published manual redirect rule would match a given URL path.', 'presswow-redirect' ),
				'input_schema'     => array(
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
				'output_schema'    => array(
					'type'       => 'object',
					'properties' => array(
						'path'                    => $string,
						'matched'                 => $bool,
						'protected'               => $bool,
						'shadows_random_redirect' => $bool,
						'redirect'                => array( 'type' => array( 'object', 'null' ) ),
					),
					'required'   => array( 'path', 'matched', 'protected', 'shadows_random_redirect', 'redirect' ),
				),
				'execute_callback' => array( $this, 'execute_test_url' ),
			),
			'presswow-redirect/list-404-logs'  => array(
				'enabled'          => $this->feature_manager->is_active( '404-log' ),
				'label'            => __( 'List 404 Logs', 'presswow-redirect' ),
				'description'      => __( 'Return paginated entries recorded by the 404 Log feature.', 'presswow-redirect' ),
				'input_schema'     => array(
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
				'output_schema'    => $this->list_output_schema(
					array(
						'id'         => $int,
						'url'        => $string,
						'referrer'   => $string,
						'user_agent' => $string,
						'created_at' => $string,
					)
				),
				'execute_callback' => array( $this, 'execute_list_404_logs' ),
			),
		);
	}
}
