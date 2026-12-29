<?php
/**
 * REST controller for searching posts by title.
 *
 * @package PressWOW\Redirect\REST
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\REST;

use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Post search REST controller for target URL autocomplete.
 */
class Post_Search_Controller extends WP_REST_Controller {

	protected $namespace = 'pwredir/v1';
	protected $rest_base = 'post-search';

	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'search_posts' ),
					'permission_callback' => array( $this, 'search_permissions_check' ),
					'args'                => array(
						'q'        => array(
							'description'       => __( 'Search term.', 'presswow-redirect' ),
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
							'validate_callback' => static fn( mixed $value ): bool => is_string( $value ) && mb_strlen( trim( $value ) ) >= 2,
						),
						'per_page' => array(
							'description' => __( 'Results per page.', 'presswow-redirect' ),
							'type'        => 'integer',
							'default'     => 10,
							'minimum'     => 1,
							'maximum'     => 20,
						),
					),
				),
			)
		);
	}

	/**
	 * @param WP_REST_Request<array<string, mixed>> $request Full request object.
	 */
	public function search_permissions_check( WP_REST_Request $request ): bool {
		unset( $request );
		return current_user_can( 'manage_options' );
	}

	/**
	 * @param WP_REST_Request<array<string, mixed>> $request Full request object.
	 */
	public function search_posts( WP_REST_Request $request ): WP_REST_Response {
		$raw_query    = $request->get_param( 'q' );
		$raw_per_page = $request->get_param( 'per_page' );
		$search_term  = is_string( $raw_query ) ? trim( $raw_query ) : '';
		$per_page     = is_numeric( $raw_per_page ) ? (int) $raw_per_page : 10;

		$query = new \WP_Query(
			array(
				'post_type'              => array_values( get_post_types( array( 'public' => true ), 'names' ) ),
				'post_status'            => 'publish',
				's'                      => $search_term,
				'posts_per_page'         => $per_page,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'orderby'                => 'relevance',
				'order'                  => 'DESC',
			)
		);

		$results = array();
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			$permalink = get_permalink( $post );
			if ( ! is_string( $permalink ) || '' === $permalink ) {
				continue;
			}

			$type_obj  = get_post_type_object( $post->post_type );
			$results[] = array(
				'id'              => $post->ID,
				'title'           => '' !== $post->post_title ? $post->post_title : __( '(no title)', 'presswow-redirect' ),
				'url'             => wp_make_link_relative( $permalink ),
				'post_type_label' => $type_obj ? $type_obj->labels->singular_name : $post->post_type,
			);
		}

		return new WP_REST_Response( $results, 200 );
	}
}
