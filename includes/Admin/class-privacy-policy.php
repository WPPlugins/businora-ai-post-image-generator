<?php
/**
 * Registers the plugin privacy-policy suggestion in WordPress admin.
 *
 * @package Businora\ImageGenerator\Admin
 */

namespace Businora\ImageGenerator\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class PrivacyPolicy
 */
class PrivacyPolicy {

	/**
	 * Registers the suggested policy text.
	 */
	public function register(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = '<p>' . esc_html__( 'Businora stores plugin settings, the selected provider and model, encrypted provider API keys, and generation-history records on this WordPress site. Generation history can include post IDs, image settings, generated Media Library attachment IDs, generation status, and error details.', 'businora-ai-post-image-generator' ) . '</p>';
		$content .= '<p>' . esc_html__( 'When an administrator requests analysis or image generation, Businora sends the information needed to fulfil that request—such as post title and content, prompts, selected image settings, provider choice, and, where applicable, encrypted provider-key data—to the Businora AI Image Engine. Depending on the selected provider, that service may send the request to OpenAI or Google Gemini. The site administrator is responsible for ensuring that content sent for generation is appropriate for those services.', 'businora-ai-post-image-generator' ) . '</p>';
		$content .= '<p>' . esc_html__( 'If a Businora account is connected, the plugin also stores account and entitlement details needed to show plan status and managed-generation usage. Refer to the Businora, OpenAI, and Google privacy policies for their processing and retention practices.', 'businora-ai-post-image-generator' ) . '</p>';

		wp_add_privacy_policy_content(
			__( 'Businora - AI Post Image Generator', 'businora-ai-post-image-generator' ),
			wp_kses_post( $content )
		);
	}
}
