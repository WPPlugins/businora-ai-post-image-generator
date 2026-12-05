<?php
/**
 * Post content analyzer to extract headings and excerpt.
 *
 * @package Businora\ImageGenerator\Generator
 */

namespace Businora\ImageGenerator\Generator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ContentAnalyzer
 *
 * Responsible for parsing WordPress post content and extracting:
 *   - Clean list of H2/H3 headings (sanitized, no HTML tags).
 *   - Clean excerpt (falling back to sanitized content summary if empty).
 */
class ContentAnalyzer {

	/**
	 * Parses post content and returns all H2 and H3 headings.
	 *
	 * @param string $content Raw HTML content of a post.
	 *
	 * @return array<int, array{level: string, text: string, index: int}> List of headings.
	 */
	public static function extract_headings( string $content ): array {
		if ( empty( $content ) ) {
			return [];
		}

		$headings = [];

		// Match H2 and H3 tags and their contents.
		// Handles attributes inside tags, e.g. <h2 class="aligncenter">Heading</h2>
		$pattern = '/<h([23])\b[^>]*>(.*?)<\/h\1>/is';

		if ( preg_match_all( $pattern, $content, $matches, PREG_SET_ORDER ) ) {
			$h2_count = 0;
			$h3_count = 0;

			foreach ( $matches as $match ) {
				$level = 'h' . $match[1];
				// Strip any inner HTML tags (like strong, span, em, links) and trim.
				$text  = sanitize_text_field( wp_strip_all_tags( $match[2] ) );

				if ( '' === $text ) {
					continue;
				}

				$index = ( 'h2' === $level ) ? $h2_count++ : $h3_count++;

				$headings[] = [
					'level' => $level,
					'text'  => $text,
					'index' => $index,
				];
			}
		}

		return $headings;
	}

	/**
	 * Extracts H2 headings only.
	 *
	 * @param string $content Post content.
	 *
	 * @return string[] Array of clean H2 text strings.
	 */
	public static function extract_h2_texts( string $content ): array {
		$headings = self::extract_headings( $content );
		$h2_texts = [];

		foreach ( $headings as $heading ) {
			if ( 'h2' === $heading['level'] ) {
				$h2_texts[] = $heading['text'];
			}
		}

		return $h2_texts;
	}

	/**
	 * Extracts H3 headings only.
	 *
	 * @param string $content Post content.
	 *
	 * @return string[] Array of clean H3 text strings.
	 */
	public static function extract_h3_texts( string $content ): array {
		$headings = self::extract_headings( $content );
		$h3_texts = [];

		foreach ( $headings as $heading ) {
			if ( 'h3' === $heading['level'] ) {
				$h3_texts[] = $heading['text'];
			}
		}

		return $h3_texts;
	}

	/**
	 * Returns a clean, sanitized excerpt for a post.
	 *
	 * If a custom excerpt is provided, sanitizes it. Otherwise, derives
	 * a fallback excerpt from the post content (stripping shortcodes and HTML).
	 *
	 * @param \WP_Post|int|string $post    Post object, ID, or raw excerpt string.
	 * @param string              $content Optional content to generate fallback from if first param is string.
	 *
	 * @return string Sanitized excerpt.
	 */
	public static function get_excerpt( \WP_Post|int|string $post, string $content = '' ): string {
		$raw_excerpt = '';
		$raw_content = '';

		if ( $post instanceof \WP_Post ) {
			$raw_excerpt = $post->post_excerpt;
			$raw_content = $post->post_content;
		} elseif ( is_numeric( $post ) ) {
			$post_obj = get_post( (int) $post );
			if ( $post_obj ) {
				$raw_excerpt = $post_obj->post_excerpt;
				$raw_content = $post_obj->post_content;
			}
		} elseif ( is_string( $post ) ) {
			$raw_excerpt = $post;
			$raw_content = $content;
		}

		// If we have a custom excerpt, sanitize and use it.
		if ( '' !== trim( $raw_excerpt ) ) {
			return sanitize_text_field( wp_strip_all_tags( $raw_excerpt ) );
		}

		// Fallback: Generate clean excerpt from content.
		if ( '' === trim( $raw_content ) ) {
			return '';
		}

		// Strip shortcodes first so raw markup doesn't bleed through.
		$clean_content = strip_shortcodes( $raw_content );

		// Strip all tags and normalize spaces.
		$clean_content = wp_strip_all_tags( $clean_content );
		$clean_content = preg_replace( '/\s+/', ' ', $clean_content );

		// Trim to ~55 words (standard WordPress default excerpt length).
		$excerpt = wp_trim_words( $clean_content, 55, '...' );

		return sanitize_text_field( $excerpt );
	}

	/**
	 * Extracts section headings from content to propose image concepts.
	 *
	 * Strictly targets H2 (<h2> / ##) and H3 (<h3> / ###) tags.
	 * Always prioritizes H2 headings across the document; falls back to H3
	 * headings ONLY if zero H2 headings exist.
	 *
	 * @param string $content HTML or plain text content.
	 *
	 * @return string[] Unique, clean heading text strings.
	 */
	public static function parse_headings( string $content ): array {
		if ( empty( trim( $content ) ) ) {
			return [];
		}

		// 1. Extract HTML <h2> tags.
		$h2_texts = self::extract_h2_texts( $content );

		// 2. Extract Markdown ## headings.
		$lines = explode( "\n", $content );
		$h2_md = [];
		$h3_md = [];

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( str_starts_with( $line, '## ' ) && ! str_starts_with( $line, '### ' ) ) {
				$h2_md[] = sanitize_text_field( trim( substr( $line, 3 ) ) );
			} elseif ( str_starts_with( $line, '### ' ) ) {
				$h3_md[] = sanitize_text_field( trim( substr( $line, 4 ) ) );
			}
		}

		// Prioritize H2 headings across the entire document.
		$all_h2 = array_values( array_unique( array_filter( array_merge( $h2_texts, $h2_md ) ) ) );
		if ( ! empty( $all_h2 ) ) {
			return $all_h2;
		}

		// 3. Fallback to H3 headings ONLY if zero H2 headings exist.
		$h3_texts = self::extract_h3_texts( $content );
		$all_h3   = array_values( array_unique( array_filter( array_merge( $h3_texts, $h3_md ) ) ) );

		return $all_h3;
	}

	/**
	 * Proposes 1 Featured image concept + N Inline image concepts from content.
	 *
	 * @param string $content      The post or document content.
	 * @param string $title        The post or document title.
	 * @param int    $inline_count Number of inline concepts to propose.
	 *
	 * @return array{featured: string, inline: string[]} Array of proposed concepts.
	 */
	public static function extract_image_concepts( string $content, string $title = '', int $inline_count = 2 ): array {
		$headings = self::parse_headings( $content );

		// Boilerplate headings blacklist.
		$blacklist = [
			'conclusion',
			'summary',
			'faq',
			'frequently asked questions',
			'table of contents',
			'references',
			'about the author',
			'disclaimer',
			'related posts',
			'final thoughts',
			'wrapping up',
			'introduction',
		];

		$filtered_headings = [];
		foreach ( $headings as $h ) {
			$lower = strtolower( trim( $h ) );
			$is_blacklisted = false;
			foreach ( $blacklist as $b ) {
				if ( false !== strpos( $lower, $b ) ) {
					$is_blacklisted = true;
					break;
				}
			}
			if ( ! $is_blacklisted && '' !== trim( $h ) ) {
				$filtered_headings[] = trim( $h );
			}
		}

		// Select Featured concept (uses Title or first paragraph/heading).
		$featured_concept = '';
		if ( ! empty( $title ) ) {
			$featured_concept = $title;
		} elseif ( ! empty( $filtered_headings ) ) {
			$featured_concept = $filtered_headings[0];
			array_shift( $filtered_headings ); // Remove so it isn't reused as inline
		} else {
			$featured_concept = __( 'Main Topic Overview', 'businora-ai-post-image-generator' );
		}

		// Select N Inline concepts.
		$inline_concepts = [];
		for ( $i = 0; $i < $inline_count; $i++ ) {
			if ( isset( $filtered_headings[ $i ] ) ) {
				$inline_concepts[] = $filtered_headings[ $i ];
			} else {
				// Fallback generic placeholder concepts if not enough headings.
				$inline_concepts[] = sprintf(
					/* translators: %d: Section number */
					__( 'Key Concept Section %d', 'businora-ai-post-image-generator' ),
					$i + 1
				);
			}
		}

		return [
			'featured' => $featured_concept,
			'inline'   => $inline_concepts,
		];
	}
}
