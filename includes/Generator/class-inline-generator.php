<?php
/**
 * Inline image generator class.
 *
 * @package Businora\ImageGenerator\Generator
 */

namespace Businora\ImageGenerator\Generator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Businora\ImageGenerator\API\ServerClient;
use Businora\ImageGenerator\Security\KeyEncryptor;
use Businora\ImageGenerator\Media\MediaHandler;

/**
 * Class InlineGenerator
 *
 * Responsible for generating contextual images for a specific heading,
 * downloading them, inserting them into post content, and database tracking.
 */
class InlineGenerator {

	/**
	 * Generates an inline image for a given heading index in a post.
	 *
	 * @param int    $post_id        The WordPress post ID.
	 * @param string $target_heading Text of the heading.
	 * @param string $heading_level  'h2' or 'h3'.
	 * @param int    $heading_index  0-based index of the heading occurrence.
	 *
	 * @return array{success: true, attachment_id: int, image_url: string, generation_id: string}|\WP_Error
	 */
	public static function generate( int $post_id, string $target_heading, string $heading_level, int $heading_index ): array|\WP_Error {
		// 1. Verify license status first.
		$license_status = (string) get_option( 'businora_license_status', 'inactive' );
		if ( 'active' !== $license_status ) {
			return new \WP_Error(
				'LICENSE_INACTIVE',
				__( 'Your plugin license is inactive or expired. Please activate your license to generate images.', 'businora-ai-post-image-generator' )
			);
		}

		// 2. Fetch post object.
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return new \WP_Error(
				'POST_NOT_FOUND',
				__( 'The requested post could not be found.', 'businora-ai-post-image-generator' )
			);
		}

		// 3. Resolve active provider and encrypt key for transmission.
		$provider = sanitize_key( (string) get_option( 'businora_provider', 'openai' ) );
		$api_key  = KeyEncryptor::get_for_transmission( $provider );

		// 4. Gather branding options.
		$brand_style  = (string) get_option( 'businora_brand_style', 'photorealistic' );
		$brand_colors = (array) get_option( 'businora_brand_colors', [] );
		$brand_notes  = (string) get_option( 'businora_brand_notes', '' );
		$brand_mood        = (string) get_option( 'businora_brand_mood', 'default' );
		$brand_composition = (string) get_option( 'businora_brand_composition', 'default' );
		$brand_audience    = (string) get_option( 'businora_brand_audience', '' );



		// 5. Gather formatting options.
		$aspect_ratio  = (string) get_option( 'businora_inline_aspect_ratio', '16:9' );
		$output_format = (string) get_option( 'businora_output_format', 'webp' );

		// 6. Package request payload.
		$payload = [
			'post_id'           => $post_id,
			'post_title'        => sanitize_text_field( $post->post_title ),
			'target_heading'    => sanitize_text_field( $target_heading ),
			'heading_level'     => sanitize_text_field( $heading_level ),
			'heading_index'     => $heading_index,
			'brand_style'       => sanitize_text_field( $brand_style ),
			'brand_colors'      => array_map( 'sanitize_hex_color', $brand_colors ),
			'brand_notes'       => sanitize_text_field( $brand_notes ),
			'brand_mood'        => sanitize_text_field( $brand_mood ),
			'brand_composition' => sanitize_text_field( $brand_composition ),
			'brand_audience'    => sanitize_text_field( $brand_audience ),
			'provider'          => $provider,
			'model'             => (string) get_option( 'businora_provider_model_' . $provider, '' ),
			'aspect_ratio'      => sanitize_text_field( $aspect_ratio ),
			'output_format'     => sanitize_text_field( $output_format ),
		];
		// Encrypt/Mask the API key.
		$payload['api_key_encrypted'] = $api_key;

		// 7. Make the API request.
		$client   = new ServerClient();
		$response = $client->post( '/images/inline', $payload );

		if ( is_wp_error( $response ) ) {
			self::log_history( $post_id, 'failed', $provider, $heading_level, $heading_index, $target_heading, $response->get_error_code(), $response->get_error_message() );
			return $response;
		}

		$data = $response['data'] ?? [];

		if ( empty( $data['image_url'] ) ) {
			$error = new \WP_Error(
				'EMPTY_IMAGE_URL',
				__( 'The server did not return a valid image URL.', 'businora-ai-post-image-generator' )
			);
			self::log_history( $post_id, 'failed', $provider, $heading_level, $heading_index, $target_heading, $error->get_error_code(), $error->get_error_message() );
			return $error;
		}

		// 8. Download and sideload the image.
		$attachment_id = MediaHandler::sideload_image( $data['image_url'], $post_id, 'inline', $target_heading, false );

		if ( is_wp_error( $attachment_id ) ) {
			self::log_history( $post_id, 'failed', $provider, $heading_level, $heading_index, $target_heading, $attachment_id->get_error_code(), $attachment_id->get_error_message() );
			return $attachment_id;
		}

		$image_url = (string) wp_get_attachment_url( $attachment_id );

		// 9. Parse and insert/replace the <figure> block in post body.
		$updated_content = self::insert_image_into_content(
			$post->post_content,
			$heading_level,
			$heading_index,
			$attachment_id,
			$image_url,
			$target_heading
		);

		// Temporarily unhook content-updating filters during update to avoid loops.
		// wp_update_post() unslashes its input; slash first so existing block
		// attributes containing backslashes survive intact.
		wp_update_post(
			wp_slash(
				[
					'ID'           => $post_id,
					'post_content' => $updated_content,
				]
			)
		);

		// 10. Update the post's inline images mapping.
		$inline_map = (array) get_post_meta( $post_id, '_businora_inline_map', true );
		$inline_map[ $heading_index ] = $attachment_id;
		update_post_meta( $post_id, '_businora_inline_map', $inline_map );

		// 11. Log success to history.
		self::log_history( $post_id, 'success', $provider, $heading_level, $heading_index, $target_heading, '', '', $attachment_id, $data );

		return [
			'success'       => true,
			'attachment_id' => $attachment_id,
			'image_url'     => $image_url,
			'generation_id' => (string) ( $data['generation_id'] ?? '' ),
		];
	}

	/**
	 * Parses post HTML content and inserts or replaces the figure block below the target heading.
	 *
	 * Uses regex boundaries rather than DOMDocument to preserve custom gutenberg blocks
	 * and formatting constraints perfectly.
	 *
	 * @param string $content         Current raw HTML post body.
	 * @param string $heading_level   'h2' or 'h3'.
	 * @param int    $heading_index   0-based occurrence of that heading type.
	 * @param int    $attachment_id   Media library attachment ID.
	 * @param string $image_url       URL of the sideloaded image.
	 * @param string $heading_text    Text of the target heading.
	 *
	 * @return string The updated HTML body.
	 */
	public static function insert_image_into_content(
		string $content,
		string $heading_level,
		int    $heading_index,
		int    $attachment_id,
		string $image_url,
		string $heading_text
	): string {
		$level_num = substr( $heading_level, 1 );
		$pattern   = '/(<h' . preg_quote( $level_num, '/' ) . '\b[^>]*>.*?<\/h' . preg_quote( $level_num, '/' ) . '>)/is';

		// Split by heading tags, capturing the delimiters (the headings themselves).
		$parts = preg_split( $pattern, $content, -1, PREG_SPLIT_DELIM_CAPTURE );

		if ( ! $parts || count( $parts ) < 2 ) {
			return $content;
		}

		$is_gutenberg    = false !== strpos( $content, '<!-- wp:' );
		$figure_html     = self::build_figure_html( $attachment_id, $image_url, $heading_text, $heading_level, $heading_index, $is_gutenberg );

		$occurrence      = 0;
		$updated_content = '';

		for ( $i = 0; $i < count( $parts ); $i++ ) {
			if ( $i % 2 === 1 ) {
				// This is a heading delimiter.
				$updated_content .= $parts[ $i ];

				// Check if heading has actual text content (matching ContentAnalyzer)
				$heading_text_clean = sanitize_text_field( wp_strip_all_tags( $parts[ $i ] ) );
				if ( '' === $heading_text_clean ) {
					continue;
				}

				if ( $occurrence === $heading_index ) {
					// We need to look at the next part (which follows the heading).
					$next_part = $parts[ $i + 1 ] ?? '';

					// Check if next part starts with a closing heading block comment in Gutenberg.
					$heading_close_pattern = '/^\s*<!--\s*\/wp:heading\s*-->/i';
					$has_heading_close     = false;
					$heading_close_comment = '';

					if ( preg_match( $heading_close_pattern, $next_part, $matches ) ) {
						$has_heading_close     = true;
						$heading_close_comment = $matches[0];
						$next_part_for_check   = preg_replace( $heading_close_pattern, '', $next_part );
					} else {
						$next_part_for_check   = $next_part;
					}

					// Check if next part already begins with an inline-image figure tag (optionally wrapped in Gutenberg comments).
					$figure_pattern = '/^\s*(<!-- wp:image\b[^>]*-->\s*)?<figure\s+[^>]*class="[^"]*businora-inline-image[^"]*"[^>]*>.*?<\/figure>(\s*<!-- \/wp:image -->)?/is';

					if ( preg_match( $figure_pattern, $next_part_for_check ) ) {
						// Replace the existing figure block cleanly.
						$replaced_next = preg_replace( $figure_pattern, $figure_html, $next_part_for_check, 1 );
						if ( $has_heading_close ) {
							$parts[ $i + 1 ] = $heading_close_comment . "\n" . $replaced_next;
						} else {
							$parts[ $i + 1 ] = $replaced_next;
						}
					} else {
						// Insert the new figure block cleanly.
						if ( $has_heading_close ) {
							$parts[ $i + 1 ] = $heading_close_comment . "\n" . $figure_html . "\n" . $next_part_for_check;
						} else {
							$parts[ $i + 1 ] = "\n" . $figure_html . "\n" . $next_part;
						}
					}
				}

				$occurrence++;
			} else {
				// This is text between headings.
				$updated_content .= $parts[ $i ];
			}
		}

		return $updated_content;
	}

	/**
	 * Builds the custom BEM figure markup block for the inline image.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $image_url     Image URL.
	 * @param string $heading_text  Heading text description.
	 * @param string $heading_level 'h2' or 'h3'.
	 * @param int    $heading_index Index.
	 *
	 * @return string HTML figure markup.
	 */
	private static function build_figure_html( int $attachment_id, string $image_url, string $heading_text, string $heading_level, int $heading_index, bool $is_gutenberg = false ): string {
		/*
		 * The markup must be byte-for-byte what core/image's save() produces for the
		 * attributes declared in the block comment; any extra attribute (data-*),
		 * undeclared class or inner whitespace makes the block editor report
		 * "Block contains unexpected or invalid content". The custom class is
		 * therefore declared as the block's className attribute, and the same
		 * markup is used for classic-editor posts.
		 */
		$class_name  = 'businora-inline-image';
		$figure_html = sprintf(
			'<figure class="wp-block-image size-full %1$s"><img src="%2$s" alt="%3$s" class="wp-image-%4$d"/></figure>',
			esc_attr( $class_name ),
			esc_url( $image_url ),
			esc_attr( $heading_text ),
			(int) $attachment_id
		);

		if ( $is_gutenberg ) {
			$block_attrs = [
				'id'              => (int) $attachment_id,
				'sizeSlug'        => 'full',
				'linkDestination' => 'none',
				'className'       => $class_name,
			];

			return sprintf(
				"<!-- wp:image %s -->\n%s\n<!-- /wp:image -->",
				wp_json_encode( $block_attrs ),
				$figure_html
			);
		}

		return $figure_html;
	}

	/**
	 * Logs a generation attempt to the custom history table.
	 */
	private static function log_history(
		int    $post_id,
		string $status,
		string $provider,
		string $heading_level,
		int    $heading_index,
		string $heading_text = '',
		string $error_code = '',
		string $error_message = '',
		int    $attachment_id = 0,
		array  $meta = []
	): void {
		global $wpdb;

		$table_name = $wpdb->prefix . 'businora_history';

		$data = [
			'post_id'       => $post_id,
			'image_type'    => 'inline',
			'heading'       => sanitize_text_field( $heading_text ),
			'heading_level' => sanitize_text_field( $heading_level ),
			'heading_index' => (int) $heading_index,
			'status'        => $status,
			'provider'      => $provider,
			'created_at'    => current_time( 'mysql' ),
		];

		if ( 'success' === $status ) {
			$data['attachment_id'] = $attachment_id;
			$data['image_url']     = (string) wp_get_attachment_url( $attachment_id );
			$data['model']         = sanitize_text_field( $meta['model'] ?? '' );
			$data['generation_id'] = sanitize_text_field( $meta['generation_id'] ?? '' );
			$data['width']         = isset( $meta['width'] ) ? (int) $meta['width'] : null;
			$data['height']        = isset( $meta['height'] ) ? (int) $meta['height'] : null;
			$data['format']        = sanitize_text_field( $meta['format'] ?? '' );
		} else {
			$data['error_code']    = sanitize_text_field( $error_code );
			$data['error_message'] = sanitize_text_field( $error_message );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert( $table_name, $data );
	}
}
