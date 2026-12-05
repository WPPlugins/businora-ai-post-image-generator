<?php
/**
 * Media handler for downloading and attaching generated images.
 *
 * @package Businora\ImageGenerator\Media
 */

namespace Businora\ImageGenerator\Media;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class MediaHandler
 *
 * Handles remote image downloads, naming, WP Media Library uploads,
 * alt tags generation, and attachment binding.
 */
class MediaHandler {

	/**
	 * Downloads an image from a URL and uploads it to the WordPress Media Library.
	 *
	 * @param string $image_url           Remote URL of the generated image.
	 * @param int    $post_id             ID of the post to attach the image to.
	 * @param string $type                Image type: 'featured' or 'inline'.
	 * @param string $heading_text        Optional target heading text for inline images.
	 * @param bool   $already_watermarked Optional flag to skip watermarking.
	 *
	 * @return int|\WP_Error Attachment ID on success, WP_Error on failure.
	 */
	public static function sideload_image( string $image_url, int $post_id, string $type, string $heading_text = '', bool $already_watermarked = false ): int|\WP_Error {
		$image_url = wp_http_validate_url( $image_url );
		if ( false === $image_url ) {
			return new \WP_Error(
				'INVALID_DOWNLOAD_URL',
				__( 'The generated image URL is invalid or cannot be downloaded safely.', 'businora-ai-post-image-generator' )
			);
		}

		// Ensure WordPress admin file, media, and image helpers are loaded.
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// Download the remote file to a temporary location.
		$temp_file = download_url( $image_url );

		if ( is_wp_error( $temp_file ) ) {
			return new \WP_Error(
				'IMAGE_DOWNLOAD_FAILED',
				sprintf(
					/* translators: %s: Error message details */
					__( 'Failed to download the generated image: %s', 'businora-ai-post-image-generator' ),
					$temp_file->get_error_message()
				)
			);
		}

		// Determine the desired output format based on Brand Kit setting.
		$target_format = (string) get_option( 'businora_output_format', 'webp' );
		$mime_type     = mime_content_type( $temp_file );
		$extension     = 'webp'; // Fallback default.

		$needs_conversion = false;
		if ( 'webp' === $target_format && 'image/webp' !== $mime_type && function_exists( 'imagewebp' ) ) {
			$needs_conversion = true;
		} elseif ( in_array( $target_format, [ 'jpg', 'jpeg' ], true ) && 'image/jpeg' !== $mime_type && function_exists( 'imagejpeg' ) ) {
			$needs_conversion = true;
		} elseif ( 'png' === $target_format && 'image/png' !== $mime_type && function_exists( 'imagepng' ) ) {
			$needs_conversion = true;
		}

		if ( $needs_conversion ) {
			$raw_data = @file_get_contents( $temp_file );
			$img      = $raw_data ? @imagecreatefromstring( $raw_data ) : false;

			if ( $img ) {
				$new_temp = wp_tempnam( 'converted_img' );
				$success  = false;

				if ( 'webp' === $target_format && function_exists( 'imagewebp' ) ) {
					$success   = imagewebp( $img, $new_temp, 90 );
					$extension = 'webp';
				} elseif ( in_array( $target_format, [ 'jpg', 'jpeg' ], true ) && function_exists( 'imagejpeg' ) ) {
					$success   = imagejpeg( $img, $new_temp, 90 );
					$extension = 'jpg';
				} elseif ( 'png' === $target_format && function_exists( 'imagepng' ) ) {
					$success   = imagepng( $img, $new_temp );
					$extension = 'png';
				}

				// The GD image is freed automatically (PHP 8+); imagedestroy() is deprecated as of PHP 8.5.
				unset( $img );

				if ( $success ) {
					wp_delete_file( $temp_file );
					$temp_file = $new_temp;
				} else {
					wp_delete_file( $new_temp );
				}
			}
		} else {
			$mime_map = [
				'image/webp' => 'webp',
				'image/jpeg' => 'jpg',
				'image/png'  => 'png',
			];

			if ( isset( $mime_map[ $mime_type ] ) ) {
				$extension = $mime_map[ $mime_type ];
			}
		}

		// Determine clean alt text/caption (use clean heading text or post title without prefixes).
		$post_title = get_the_title( $post_id );
		$raw_desc   = ! empty( $heading_text ) ? $heading_text : $post_title;
		$desc       = self::clean_description( $raw_desc );

		// Generate SEO-friendly structured file name based on post slug/title.
		$post_obj  = get_post( $post_id );
		$post_slug = $post_obj ? $post_obj->post_name : '';
		if ( empty( $post_slug ) ) {
			$post_slug = sanitize_title( $post_title );
		}
		if ( empty( $post_slug ) ) {
			$post_slug = 'ai-image';
		}

		$filename = sprintf(
			'%s-%s-%d.%s',
			$post_slug,
			sanitize_key( $type ),
			time(),
			$extension
		);


		// Prepare file array for media sideload.
		$file_array = [
			'name'     => $filename,
			'tmp_name' => $temp_file,
		];

		// Sideload the file into the WordPress Media Library.
		$attachment_id = media_handle_sideload( $file_array, $post_id, $desc );

		// If sideload fails, make sure we clean up the temporary file.
		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $temp_file );
			return new \WP_Error(
				'MEDIA_SIDELOAD_FAILED',
				sprintf(
					/* translators: %s: WordPress error details */
					__( 'Failed to import image into Media Library: %s', 'businora-ai-post-image-generator' ),
					$attachment_id->get_error_message()
				)
			);
		}

		// Set image Alt Text for SEO benefits.
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $desc ) );

		return (int) $attachment_id;
	}

	/**
	 * Strips generic prompt prefix phrases (e.g. "Illustration for: ", "Visual representation of: ")
	 * to generate clean Alt Text and titles.
	 *
	 * @param string $text Raw heading or concept text.
	 *
	 * @return string Cleaned text.
	 */
	public static function clean_description( string $text ): string {
		$cleaned = preg_replace( '/^(illustration|visual(\s+representation)?|banner|graphic|image|photo|picture)\s+(for|of)\s*:\s*/i', '', trim( $text ) );
		return trim( $cleaned );
	}

}
