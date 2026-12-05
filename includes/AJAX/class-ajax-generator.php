<?php
/**
 * AJAX handlers for the dynamic dashboard generator flow.
 *
 * @package Businora\ImageGenerator\AJAX
 */

namespace Businora\ImageGenerator\AJAX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Businora\ImageGenerator\Security\NonceManager;
use Businora\ImageGenerator\Generator\ContentAnalyzer;
use Businora\ImageGenerator\API\ServerClient;
use Businora\ImageGenerator\Security\KeyEncryptor;
use Businora\ImageGenerator\Media\MediaHandler;
use Businora\ImageGenerator\Generator\InlineGenerator;

/**
 * Class AjaxGenerator
 */
class AjaxGenerator {

	/**
	 * Registers all AJAX action hooks.
	 */
	public function register(): void {
		add_action( 'wp_ajax_businora_generator_get_posts', [ $this, 'handle_get_posts' ] );
		add_action( 'wp_ajax_businora_generator_analyze',   [ $this, 'handle_analyze' ] );
		add_action( 'wp_ajax_businora_generator_generate',  [ $this, 'handle_generate' ] );
		add_action( 'wp_ajax_businora_generator_start_job', [ $this, 'handle_start_job' ] );
		add_action( 'wp_ajax_businora_generator_check_job', [ $this, 'handle_check_job' ] );
		add_action( 'wp_ajax_businora_generator_complete',  [ $this, 'handle_complete' ] );
		add_action( 'wp_ajax_businora_generator_get_stats', [ $this, 'handle_get_stats' ] );
	}

	/**
	 * Retrieves latest posts for selection dropdown.
	 */
	public function handle_get_posts(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		NonceManager::verify(
			'dashboard_generator',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'businora-ai-post-image-generator' ) ], 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$search = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';

		$args = [
			'post_type'      => 'post',
			'post_status'    => [ 'publish', 'draft', 'pending', 'future' ],
			'posts_per_page' => 20,
			'orderby'        => 'date',
			'order'          => 'DESC',
		];
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			$args['author'] = get_current_user_id();
		}

		if ( '' !== $search ) {
			$args['s'] = $search;
		}

		$posts = get_posts( $args );
		$posts = array_values(
			array_filter(
				$posts,
				static function ( $post ): bool {
					return current_user_can( 'edit_post', $post->ID );
				}
			)
		);

		$response = [];
		foreach ( $posts as $p ) {
			$response[] = [
				'id'    => $p->ID,
				'title' => esc_html( $p->post_title ),
			];
		}

		wp_send_json_success( $response );
	}

	/**
	 * Parses post or document file and extracts Featured + Inline image concepts.
	 */
	public function handle_analyze(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		NonceManager::verify(
			'dashboard_generator',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'businora-ai-post-image-generator' ) ], 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;

		if ( $post_id <= 0 ) {
			wp_send_json_error( [ 'message' => __( 'Invalid WordPress post ID.', 'businora-ai-post-image-generator' ) ], 400 );
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			wp_send_json_error( [ 'message' => __( 'Post not found.', 'businora-ai-post-image-generator' ) ], 400 );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to use this post.', 'businora-ai-post-image-generator' ) ], 403 );
		}

		$title   = $post->post_title;
		$content = $post->post_content;

		if ( empty( $content ) ) {
			wp_send_json_error( [ 'message' => __( 'No content could be analyzed. Ensure the post or file has text.', 'businora-ai-post-image-generator' ) ], 400 );
		}

		$inline_count = (int) get_option( 'businora_inline_count', 2 );
		$provider     = sanitize_key( (string) get_option( 'businora_provider', 'openai' ) );
		$api_key      = KeyEncryptor::get_for_transmission( $provider );

		$headings = ContentAnalyzer::parse_headings( $content );

		$analysis_model = (string) get_option( 'businora_' . $provider . '_analysis_model', ( 'openai' === $provider ? 'gpt-4o-mini' : 'gemini-2.0-flash' ) );

		$client   = new ServerClient();
		$response = $client->post( '/images/analyze-content', [
			'title'             => $title,
			'content'           => $content,
			'headings'          => $headings,
			'inline_count'      => $inline_count,
			'provider'          => $provider,
			'analysis_model'    => $analysis_model,
			'api_key_encrypted' => $api_key,
		] );

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( [ 'message' => $response->get_error_message() ], 400 );
		}

		$data = $response['data'] ?? [];
		if ( empty( $data['featured'] ) ) {
			wp_send_json_error( [ 'message' => __( 'Failed to analyze content via AI.', 'businora-ai-post-image-generator' ) ], 400 );
		}

		wp_send_json_success( [
			'title'    => $title,
			'content'  => $content,
			'concepts' => $data,
			'post_id'  => $post_id,
		] );
	}

	/**
	 * Requests Server Plugin B to generate a temporary visual representation of the concept.
	 * Supports manual custom prompts.
	 */
	public function handle_generate(): void {
		@set_time_limit( 180 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		try {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			NonceManager::verify(
				'dashboard_generator',
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
			);

			if ( ! current_user_can( 'edit_posts' ) ) {
				wp_send_json_error( [ 'message' => __( 'Permission denied.', 'businora-ai-post-image-generator' ) ], 403 );
			}

			$provider      = sanitize_key( (string) get_option( 'businora_provider', 'openai' ) );
			$api_key       = KeyEncryptor::get_for_transmission( $provider );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$custom_prompt = isset( $_POST['manual_prompt'] ) ? sanitize_text_field( wp_unslash( $_POST['manual_prompt'] ) ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$style_prompt  = isset( $_POST['style_prompt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['style_prompt'] ) ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$image_type    = isset( $_POST['image_type'] ) ? sanitize_key( wp_unslash( $_POST['image_type'] ) ) : 'inline';
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$concept_title = isset( $_POST['concept_title'] ) ? sanitize_text_field( wp_unslash( $_POST['concept_title'] ) ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$post_title    = isset( $_POST['post_title'] ) ? sanitize_text_field( wp_unslash( $_POST['post_title'] ) ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$content       = isset( $_POST['content'] ) ? wp_strip_all_tags( wp_unslash( $_POST['content'] ) ) : '';

			// Gather branding options.
			$brand_style       = (string) get_option( 'businora_brand_style', 'photorealistic' );
			$brand_colors      = (array) get_option( 'businora_brand_colors', [] );
			$brand_notes       = (string) get_option( 'businora_brand_notes', '' );
			$brand_mood        = (string) get_option( 'businora_brand_mood', 'default' );
			$brand_composition = (string) get_option( 'businora_brand_composition', 'default' );
			$brand_audience    = (string) get_option( 'businora_brand_audience', '' );



			// Gather format settings.
			$aspect_ratio  = (string) get_option( 'businora_' . $image_type . '_aspect_ratio', '16:9' );
			$output_format = (string) get_option( 'businora_output_format', 'webp' );

			$resolved_post_title = ! empty( $post_title ) ? $post_title : $concept_title;
			$post_style_key      = ! empty( $resolved_post_title ) ? 'businora_post_style_' . md5( $resolved_post_title ) : '';
			$post_style          = ! empty( $post_style_key ) ? (string) get_transient( $post_style_key ) : '';

			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$existing_image_url = isset( $_POST['existing_image_url'] ) ? esc_url_raw( wp_unslash( $_POST['existing_image_url'] ) ) : '';

			$payload = [
				'post_id'            => 0,
				'image_type'         => $image_type,
				'concept_title'      => $concept_title,
				'post_title'         => $resolved_post_title,
				'post_style_medium'  => $post_style,
				'target_heading'     => $concept_title,
				'brand_style'        => $brand_style,
				'brand_colors'       => $brand_colors,
				'brand_notes'        => $brand_notes,
				'brand_mood'         => $brand_mood,
				'brand_composition'  => $brand_composition,
				'brand_audience'     => $brand_audience,
				'provider'           => $provider,
				'model'              => (string) get_option( 'businora_provider_model_' . $provider, '' ),
				'aspect_ratio'       => $aspect_ratio,
				'output_format'      => $output_format,
				'api_key_encrypted'  => $api_key,
				'manual_prompt'      => $custom_prompt,
				'existing_image_url' => $existing_image_url,
				'style_prompt'       => $style_prompt,
				'content'            => $content,
				'image_text_mode'    => (string) get_option( 'businora_image_text_mode', 'both_image' ),
			];

			$client   = new ServerClient();
			$response = $client->post( '/images/generate-direct', $payload );

			if ( is_wp_error( $response ) ) {
				wp_send_json_error( [ 'message' => $response->get_error_message() ], 400 );
			}

			$data = $response['data'] ?? [];

			if ( empty( $data['image_url'] ) ) {
				wp_send_json_error( [ 'message' => __( 'Failed to generate image via server.', 'businora-ai-post-image-generator' ) ], 400 );
			}



			if ( ! empty( $post_style_key ) && ! empty( $data['representation_family'] ) ) {
				set_transient( $post_style_key, sanitize_key( $data['representation_family'] ), DAY_IN_SECONDS );
			}

			if ( ! empty( $data['usage'] ) && is_array( $data['usage'] ) ) {
				update_option( 'businora_usage_count', (int) $data['usage']['count'], false );
				if ( isset( $data['usage']['limit'] ) ) {
					update_option( 'businora_usage_limit', (int) $data['usage']['limit'], false );
				}
				if ( isset( $data['usage']['trial_used'] ) ) {
					update_option( 'businora_trial_used', (int) $data['usage']['trial_used'], false );
				}
			}

			wp_send_json_success( $data );
		} catch ( \Throwable $e ) {
			wp_send_json_error( [ 'message' => __( 'An unexpected error occurred during generation. Please try again or contact support.', 'businora-ai-post-image-generator' ) ], 400 );
		}
	}

	/**
	 * Starts an asynchronous image generation job on Server Plugin B.
	 */
	public function handle_start_job(): void {
		try {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			NonceManager::verify(
				'dashboard_generator',
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
			);

			if ( ! current_user_can( 'edit_posts' ) ) {
				wp_send_json_error( [ 'message' => __( 'Permission denied.', 'businora-ai-post-image-generator' ) ], 403 );
			}

			$provider      = sanitize_key( (string) get_option( 'businora_provider', 'openai' ) );
			$api_key       = KeyEncryptor::get_for_transmission( $provider );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$custom_prompt = isset( $_POST['manual_prompt'] ) ? sanitize_text_field( wp_unslash( $_POST['manual_prompt'] ) ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$style_prompt  = isset( $_POST['style_prompt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['style_prompt'] ) ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$image_type    = isset( $_POST['image_type'] ) ? sanitize_key( wp_unslash( $_POST['image_type'] ) ) : 'inline';
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$concept_title = isset( $_POST['concept_title'] ) ? sanitize_text_field( wp_unslash( $_POST['concept_title'] ) ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$post_title    = isset( $_POST['post_title'] ) ? sanitize_text_field( wp_unslash( $_POST['post_title'] ) ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$content       = isset( $_POST['content'] ) ? wp_strip_all_tags( wp_unslash( $_POST['content'] ) ) : '';

			// Gather branding options.
			$brand_style       = (string) get_option( 'businora_brand_style', 'photorealistic' );
			$brand_colors      = (array) get_option( 'businora_brand_colors', [] );
			$brand_notes       = (string) get_option( 'businora_brand_notes', '' );
			$brand_mood        = (string) get_option( 'businora_brand_mood', 'default' );
			$brand_composition = (string) get_option( 'businora_brand_composition', 'default' );
			$brand_audience    = (string) get_option( 'businora_brand_audience', '' );

			// Gather format settings.
			$aspect_ratio  = (string) get_option( 'businora_' . $image_type . '_aspect_ratio', '16:9' );
			$output_format = (string) get_option( 'businora_output_format', 'webp' );

			$resolved_post_title = ! empty( $post_title ) ? $post_title : $concept_title;
			$post_style_key      = ! empty( $resolved_post_title ) ? 'businora_post_style_' . md5( $resolved_post_title ) : '';
			$post_style          = ! empty( $post_style_key ) ? (string) get_transient( $post_style_key ) : '';

			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$existing_image_url = isset( $_POST['existing_image_url'] ) ? esc_url_raw( wp_unslash( $_POST['existing_image_url'] ) ) : '';

			$payload = [
				'post_id'            => 0,
				'site_url'           => get_site_url(),
				'image_type'         => $image_type,
				'concept_title'      => $concept_title,
				'post_title'         => $resolved_post_title,
				'post_style_medium'  => $post_style,
				'target_heading'     => $concept_title,
				'brand_style'        => $brand_style,
				'brand_colors'       => $brand_colors,
				'brand_notes'        => $brand_notes,
				'brand_mood'         => $brand_mood,
				'brand_composition'  => $brand_composition,
				'brand_audience'     => $brand_audience,
				'provider'           => $provider,
				'model'              => (string) get_option( 'businora_provider_model_' . $provider, '' ),
				'aspect_ratio'       => $aspect_ratio,
				'output_format'      => $output_format,
				'api_key_encrypted'  => $api_key,
				'manual_prompt'      => $custom_prompt,
				'existing_image_url' => $existing_image_url,
				'style_prompt'       => $style_prompt,
				'content'            => $content,
				'image_text_mode'    => (string) get_option( 'businora_image_text_mode', 'both_image' ),
			];

			$client   = new ServerClient();
			$response = $client->queue_image_job( $payload );

			if ( is_wp_error( $response ) ) {
				wp_send_json_error( [ 'message' => $response->get_error_message() ], 400 );
			}

			$data = $response['data'] ?? [];
			wp_send_json_success( $data );
		} catch ( \Throwable $e ) {
			wp_send_json_error( [ 'message' => __( 'Could not start generation job.', 'businora-ai-post-image-generator' ) ], 400 );
		}
	}

	/**
	 * Checks status of an ongoing asynchronous image generation job.
	 */
	public function handle_check_job(): void {
		try {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			NonceManager::verify(
				'dashboard_generator',
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
			);

			if ( ! current_user_can( 'edit_posts' ) ) {
				wp_send_json_error( [ 'message' => __( 'Permission denied.', 'businora-ai-post-image-generator' ) ], 403 );
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$job_id = isset( $_POST['job_id'] ) ? (int) $_POST['job_id'] : 0;
			if ( $job_id <= 0 ) {
				wp_send_json_error( [ 'message' => __( 'Invalid Job ID.', 'businora-ai-post-image-generator' ) ], 400 );
			}

			$client   = new ServerClient();
			$response = $client->check_job_status( $job_id );

			if ( is_wp_error( $response ) ) {
				wp_send_json_error( [ 'message' => $response->get_error_message() ], 400 );
			}

			$data = $response['data'] ?? [];
			if ( ! empty( $data['usage'] ) && is_array( $data['usage'] ) ) {
				update_option( 'businora_usage_count', (int) $data['usage']['count'], false );
				if ( isset( $data['usage']['limit'] ) ) {
					update_option( 'businora_usage_limit', (int) $data['usage']['limit'], false );
				}
				if ( isset( $data['usage']['trial_used'] ) ) {
					update_option( 'businora_trial_used', (int) $data['usage']['trial_used'], false );
				}
			}

			wp_send_json_success( $data );
		} catch ( \Throwable $e ) {
			wp_send_json_error( [ 'message' => __( 'Failed to check job status.', 'businora-ai-post-image-generator' ) ], 400 );
		}
	}

	/**
	 * Downloads the approved visual previews to WP Media Gallery, inserts them into
	 * post body content, and configures post attributes.
	 */
	public function handle_complete(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		NonceManager::verify(
			'dashboard_generator',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'businora-ai-post-image-generator' ) ], 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$post_id    = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$title      = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$content    = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '';
		// The JSON string is decoded and every field is sanitized individually in sanitize_images_payload().
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$images_raw = isset( $_POST['images'] ) ? wp_unslash( $_POST['images'] ) : '';
		$images     = self::sanitize_images_payload( is_string( $images_raw ) ? $images_raw : '' );

		if ( empty( $images ) ) {
			wp_send_json_error( [ 'message' => __( 'No images were provided for importing.', 'businora-ai-post-image-generator' ) ], 400 );
		}

		if ( $post_id <= 0 ) {
			wp_send_json_error( [ 'message' => __( 'Invalid WordPress post ID.', 'businora-ai-post-image-generator' ) ], 400 );
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			wp_send_json_error( [ 'message' => __( 'Target post could not be resolved.', 'businora-ai-post-image-generator' ) ], 400 );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to update this post.', 'businora-ai-post-image-generator' ) ], 403 );
		}

		global $wpdb;
		$featured_attachment_id = 0;
		$inline_map             = [];
		$post_content           = $post->post_content;

		// Detect target heading tag dynamically (H2 vs H3 first priority)
		$h2_pos = strpos( strtolower( $post_content ), '<h2' );
		$h3_pos = strpos( strtolower( $post_content ), '<h3' );
		$target_heading = 'h2';

		if ( false !== $h2_pos || false !== $h3_pos ) {
			if ( false !== $h2_pos && false !== $h3_pos ) {
				$target_heading = ( $h2_pos < $h3_pos ) ? 'h2' : 'h3';
			} elseif ( false !== $h2_pos ) {
				$target_heading = 'h2';
			} else {
				$target_heading = 'h3';
			}
		}

		foreach ( $images as $idx => $img ) {
			$type          = $img['type'];
			$img_url       = $img['url'];
			$concept       = $img['concept'];
			$generation_id = $img['generation_id'];
			$heading_idx   = null !== $img['heading_index'] ? $img['heading_index'] : (int) $idx;

			if ( ! in_array( $type, [ 'featured', 'inline' ], true ) ) {
				continue;
			}

			if ( 'inline' === $type && ! empty( $concept ) ) {
				$headings_list = \Businora\ImageGenerator\Generator\ContentAnalyzer::parse_headings( $post_content );
				$concept_clean = preg_replace( '/[^a-zA-Z0-9]/', '', strtolower( preg_replace( '/^\d+\s*[\.\-]?\s*/', '', $concept ) ) );
				if ( '' !== $concept_clean ) {
					foreach ( $headings_list as $h_idx => $h ) {
						$h_clean = preg_replace( '/[^a-zA-Z0-9]/', '', strtolower( preg_replace( '/^\d+\s*[\.\-]?\s*/', '', $h ) ) );
						if ( $concept_clean === $h_clean ) {
							$heading_idx = $h_idx;
							break;
						}
					}
				}
			}

			if ( empty( $img_url ) ) {
				continue;
			}

			// Download and sideload to Media Library.
			$attachment_id = MediaHandler::sideload_image( $img_url, $post_id, $type, $concept, true );

			if ( is_wp_error( $attachment_id ) ) {
				continue;
			}

			$local_url = (string) wp_get_attachment_url( $attachment_id );

			if ( 'featured' === $type ) {
				$featured_attachment_id = $attachment_id;
				set_post_thumbnail( $post_id, $attachment_id );
				update_post_meta( $post_id, '_businora_featured_generation_id', $generation_id );
				update_post_meta( $post_id, '_businora_featured_generated_at', time() );
			} else {
				$inline_map[ $heading_idx ] = $attachment_id;
				// Insert image figure below the target heading.
				$post_content = InlineGenerator::insert_image_into_content(
					$post_content,
					$target_heading,
					$heading_idx,
					$attachment_id,
					$local_url,
					$concept
				);
			}

			// Record successful generation entry in local history database table.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
				$wpdb->prefix . 'businora_history',
				[
					'post_id'       => $post_id,
					'image_type'    => $type,
					'heading'       => $concept,
					'image_url'     => $local_url,
					'attachment_id' => $attachment_id,
					'provider'      => sanitize_key( (string) get_option( 'businora_provider', 'openai' ) ),
					'status'        => 'success',
					'created_at'    => current_time( 'mysql' ),
				],
				[ '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s' ]
			);
		}

		// Update post content with inserted images. wp_update_post() unslashes its
		// input, so slash it first or backslashes in existing block attributes
		// (e.g. - escapes) are stripped and those blocks become invalid.
		wp_update_post( wp_slash( [
			'ID'           => $post_id,
			'post_content' => $post_content,
		] ) );

		if ( ! empty( $inline_map ) ) {
			update_post_meta( $post_id, '_businora_inline_map', $inline_map );
		}

		wp_send_json_success( [
			'message' => __( 'Image generation completed successfully! Images have been saved and assigned.', 'businora-ai-post-image-generator' ),
			'post_id' => $post_id,
			'edit_url' => get_edit_post_link( $post_id, 'raw' ),
		] );
	}

	/**
	 * Decodes and sanitizes the approved-images JSON payload sent by the generator UI.
	 *
	 * Every field is sanitized with the most restrictive function for its type;
	 * entries that are not arrays, have an unknown type, or lack a valid URL are dropped.
	 *
	 * @param string $json Raw JSON string (already unslashed).
	 *
	 * @return array<int, array{type: string, url: string, concept: string, heading_index: int|null, generation_id: string}>
	 */
	private static function sanitize_images_payload( string $json ): array {
		$decoded = json_decode( $json, true );

		if ( ! is_array( $decoded ) ) {
			return [];
		}

		$clean = [];

		foreach ( $decoded as $idx => $img ) {
			if ( ! is_array( $img ) ) {
				continue;
			}

			$type = isset( $img['type'] ) && is_string( $img['type'] ) ? sanitize_key( $img['type'] ) : 'inline';
			if ( ! in_array( $type, [ 'featured', 'inline' ], true ) ) {
				continue;
			}

			$url = isset( $img['url'] ) && is_string( $img['url'] ) ? esc_url_raw( $img['url'], [ 'http', 'https' ] ) : '';
			if ( '' === $url ) {
				continue;
			}

			$generation_id = '';
			if ( isset( $img['meta'] ) && is_array( $img['meta'] ) && isset( $img['meta']['generation_id'] ) && is_scalar( $img['meta']['generation_id'] ) ) {
				$generation_id = sanitize_text_field( (string) $img['meta']['generation_id'] );
			}

			$clean[ absint( $idx ) ] = [
				'type'          => $type,
				'url'           => $url,
				'concept'       => isset( $img['concept'] ) && is_scalar( $img['concept'] ) ? sanitize_text_field( (string) $img['concept'] ) : '',
				'heading_index' => isset( $img['heading_index'] ) && is_numeric( $img['heading_index'] ) ? absint( $img['heading_index'] ) : null,
				'generation_id' => $generation_id,
			];
		}

		return $clean;
	}

	/**
	 * Retrieves success stats from history database table to populate dashboard.
	 */
	public function handle_get_stats(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		NonceManager::verify(
			'dashboard_generator',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'businora-ai-post-image-generator' ) ], 403 );
		}

		global $wpdb;
		$history_table = $wpdb->prefix . 'businora_history';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$history_table} WHERE status = %s", 'success' ) );
		$featured = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$history_table} WHERE status = %s AND image_type = %s", 'success', 'featured' ) );
		$inline   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$history_table} WHERE status = %s AND image_type = %s", 'success', 'inline' ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$usage_count = (int) get_option( 'businora_usage_count', $total );
		$usage_limit = (int) get_option( 'businora_usage_limit', 0 );

		// Fetch user-wise server analytics from Server Plugin B.
		$client   = new ServerClient();
		$response = $client->get( '/account/stats' );

		if ( ! is_wp_error( $response ) && ! empty( $response['data'] ) ) {
			$s_data      = $response['data'];
			$total       = isset( $s_data['total'] ) ? (int) $s_data['total'] : $total;
			$featured    = isset( $s_data['featured'] ) ? (int) $s_data['featured'] : $featured;
			$inline      = isset( $s_data['inline'] ) ? (int) $s_data['inline'] : $inline;
			$usage_count = isset( $s_data['usage_count'] ) ? (int) $s_data['usage_count'] : $usage_count;
			$usage_limit = isset( $s_data['usage_limit'] ) ? (int) $s_data['usage_limit'] : $usage_limit;

			update_option( 'businora_usage_count', $usage_count );
			update_option( 'businora_usage_limit', $usage_limit );
		}

		wp_send_json_success( [
			'total'       => $total,
			'featured'    => $featured,
			'inline'      => $inline,
			'usage_count' => $usage_count,
			'usage_limit' => $usage_limit,
		] );
	}
}
