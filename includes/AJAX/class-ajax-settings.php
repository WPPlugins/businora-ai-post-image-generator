<?php
/**
 * AJAX handlers for settings management.
 *
 * @package Businora\ImageGenerator\AJAX
 */

namespace Businora\ImageGenerator\AJAX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Businora\ImageGenerator\API\AuthManager;
use Businora\ImageGenerator\API\ServerClient;
use Businora\ImageGenerator\Security\NonceManager;
use Businora\ImageGenerator\Security\KeyEncryptor;

/**
 * Class AjaxSettings
 *
 * Registers and handles settings-saving actions:
 *   - wp_ajax_businora_api_key_save
 *   - wp_ajax_businora_api_key_delete
 *   - wp_ajax_businora_api_key_validate
 *   - wp_ajax_businora_api_key_fetch_models
 *
 * This plugin never contacts an AI provider directly. Key validation and the
 * model list are both served by the Businora server.
 */
class AjaxSettings {

	/**
	 * Supported AI provider slugs.
	 */
	private const VALID_PROVIDERS = [ 'openai', 'gemini' ];

	/**
	 * Built-in model list: last resort only, used before the site has ever reached
	 * the Businora server. See get_models() for the resolution order.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const FALLBACK_MODELS = [
		'openai' => [
			'gpt-image-2' => 'GPT Image 2',
			'dall-e-3'    => 'DALL·E 3',
		],
		'gemini' => [
			'imagen-3.0-generate-002' => 'Imagen 3',
		],
	];

	/**
	 * Built-in analysis model list, used only when the Businora server cannot be reached.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const FALLBACK_ANALYSIS_MODELS = [
		'openai' => [
			'gpt-4o-mini' => 'GPT-4o Mini',
			'gpt-4o'      => 'GPT-4o',
		],
		'gemini' => [
			'gemini-2.0-flash' => 'Gemini 2.0 Flash',
			'gemini-1.5-flash' => 'Gemini 1.5 Flash',
		],
	];

	/**
	 * Registers all settings AJAX actions.
	 */
	public function register(): void {
		add_action( 'wp_ajax_businora_api_key_save',         [ $this, 'handle_api_key_save' ] );
		add_action( 'wp_ajax_businora_api_key_delete',       [ $this, 'handle_api_key_delete' ] );
		add_action( 'wp_ajax_businora_api_key_validate',     [ $this, 'handle_api_key_validate' ] );
		add_action( 'wp_ajax_businora_api_key_fetch_models', [ $this, 'handle_api_key_fetch_models' ] );
	}

	/**
	 * Saves provider selection, model, and encrypts the key for storage.
	 *
	 * Required POST params: nonce, provider, model, api_key
	 */
	public function handle_api_key_save(): void {
		// 1. Verify Nonce.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		NonceManager::verify(
			'api_key_save',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

		// 2. Check capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				[
					'code'    => 'INSUFFICIENT_PERMISSIONS',
					'message' => __( 'You do not have permission to perform this action.', 'businora-ai-post-image-generator' ),
				],
				403
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$provider       = isset( $_POST['provider'] )       ? sanitize_key( wp_unslash( $_POST['provider'] ) )             : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$model          = isset( $_POST['model'] )          ? sanitize_text_field( wp_unslash( $_POST['model'] ) )          : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$analysis_model = isset( $_POST['analysis_model'] ) ? sanitize_text_field( wp_unslash( $_POST['analysis_model'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$api_key        = isset( $_POST['api_key'] )        ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) )        : '';

		if ( '' === $provider || ! in_array( $provider, self::VALID_PROVIDERS, true ) ) {
			wp_send_json_error(
				[
					'code'    => 'INVALID_PROVIDER',
					'message' => __( 'A valid provider selection is required.', 'businora-ai-post-image-generator' ),
				],
				400
			);
		}

		// 3. Save a newly supplied provider key. An empty field preserves the
		// existing encrypted key so it never needs to be sent back to the browser.
		if ( '' !== $api_key ) {
			$saved = KeyEncryptor::save_key( $provider, $api_key );

			if ( ! $saved ) {
				wp_send_json_error(
					[
						'code'    => 'ENCRYPTION_FAILED',
						'message' => __( 'Failed to encrypt and store the API key.', 'businora-ai-post-image-generator' ),
					],
					500
				);
			}
		}

		// 4. Update the active provider and its selected models.
		update_option( 'businora_provider', $provider, false );

		if ( '' !== $model ) {
			update_option( 'businora_provider_model_' . $provider, $model, false );
		}
		if ( '' !== $analysis_model ) {
			update_option( 'businora_' . $provider . '_analysis_model', $analysis_model, false );
		}

		wp_send_json_success(
			[
				'message' => __( 'API Key and provider settings saved successfully.', 'businora-ai-post-image-generator' ),
				'has_key' => '' !== (string) get_option( 'businora_api_key_' . $provider, '' ),
			]
		);
	}

	/**
	 * Deletes the encrypted API key for a provider.
	 *
	 * Required POST params: nonce, provider
	 */
	public function handle_api_key_delete(): void {
		// 1. Verify Nonce.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		NonceManager::verify(
			'api_key_save',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

		// 2. Check capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				[
					'code'    => 'INSUFFICIENT_PERMISSIONS',
					'message' => __( 'You do not have permission to manage API keys.', 'businora-ai-post-image-generator' ),
				],
				403
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';

		if ( '' === $provider || ! in_array( $provider, self::VALID_PROVIDERS, true ) ) {
			wp_send_json_error(
				[
					'code'    => 'INVALID_PROVIDER',
					'message' => __( 'A valid provider selection is required.', 'businora-ai-post-image-generator' ),
				],
				400
			);
		}

		delete_option( 'businora_api_key_' . $provider );

		wp_send_json_success(
			[
				'message' => __( 'Saved API key removed.', 'businora-ai-post-image-generator' ),
				'has_key' => false,
			]
		);
	}

	/**
	 * Validates an API key without storing it.
	 *
	 * The key is encrypted with this site's signing secret and checked by the
	 * Businora server; this plugin does not contact the AI provider itself.
	 *
	 * Required POST params: nonce, provider. Optional: api_key (falls back to the saved key).
	 */
	public function handle_api_key_validate(): void {
		// 1. Verify Nonce.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		NonceManager::verify(
			'api_key_validate',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

		// 2. Check capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				[
					'code'    => 'INSUFFICIENT_PERMISSIONS',
					'message' => __( 'You do not have permission to perform this action.', 'businora-ai-post-image-generator' ),
				],
				403
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$api_key  = isset( $_POST['api_key'] )  ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';

		if ( '' === $provider || ! in_array( $provider, self::VALID_PROVIDERS, true ) ) {
			wp_send_json_error(
				[
					'code'    => 'INVALID_PROVIDER',
					'message' => __( 'Please select a valid provider.', 'businora-ai-post-image-generator' ),
				],
				400
			);
		}

		if ( '' === $api_key || KeyEncryptor::is_encrypted( $api_key ) ) {
			$api_key = KeyEncryptor::get_plaintext_key( $provider );
		}

		if ( '' === $api_key ) {
			wp_send_json_error(
				[
					'code'    => 'MISSING_KEY',
					'message' => __( 'Please enter an API key to verify.', 'businora-ai-post-image-generator' ),
				],
				400
			);
		}

		// 3. Make sure this site is connected and holds its signing secret before encrypting.
		$token = ( new AuthManager() )->get_token();
		if ( is_wp_error( $token ) ) {
			wp_send_json_error(
				[
					'code'    => 'NOT_CONNECTED',
					'message' => __( 'Please connect your Businora account before verifying an API key.', 'businora-ai-post-image-generator' ),
				],
				400
			);
		}

		$encrypted = KeyEncryptor::encrypt_for_transmission( $api_key );
		if ( '' === $encrypted ) {
			wp_send_json_error(
				[
					'code'    => 'ENCRYPTION_FAILED',
					'message' => __( 'The API key could not be prepared for verification. Please reconnect your account and try again.', 'businora-ai-post-image-generator' ),
				],
				500
			);
		}

		// 4. Ask the Businora server to verify the key.
		$response = ( new ServerClient() )->post(
			'/provider/validate-key',
			[
				'provider'          => $provider,
				'api_key_encrypted' => $encrypted,
			]
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error(
				[
					'valid'   => false,
					'code'    => $response->get_error_code(),
					'message' => $response->get_error_message(),
				]
			);
		}

		if ( ! empty( $response['data']['valid'] ) ) {
			wp_send_json_success(
				[
					'valid'   => true,
					'message' => __( 'API key is valid.', 'businora-ai-post-image-generator' ),
				]
			);
		}

		wp_send_json_error(
			[
				'valid'   => false,
				'message' => __( 'Invalid API key. Please check your credentials and try again.', 'businora-ai-post-image-generator' ),
			]
		);
	}

	/**
	 * Returns the available image or analysis models for a provider.
	 *
	 * Models come from the Businora server's verified registry. If the server
	 * cannot be reached, a built-in list is returned so the settings form still works.
	 */
	public function handle_api_key_fetch_models(): void {
		// 1. Verify Nonce.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		NonceManager::verify(
			'api_key_fetch_models',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

		// 2. Check capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				[
					'code'    => 'INSUFFICIENT_PERMISSIONS',
					'message' => __( 'You do not have permission to perform this action.', 'businora-ai-post-image-generator' ),
				],
				403
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$type     = isset( $_POST['type'] )     ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'image';

		if ( '' === $provider || ! in_array( $provider, self::VALID_PROVIDERS, true ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid provider.', 'businora-ai-post-image-generator' ) ], 400 );
		}

		$is_analysis  = ( 'analysis' === $type );
		$response_key = $is_analysis ? 'analysis_models' : 'models';
		$server_key   = $is_analysis ? 'analysis_models' : 'image_models';

		wp_send_json_success( [ $response_key => self::get_models( $provider, $server_key ) ] );
	}

	/**
	 * Resolves the model list for a provider, most authoritative source first:
	 *   1. Live list from the Businora server registry (then cached locally).
	 *   2. The last list the server returned (keeps new models after an outage).
	 *   3. The built-in list, only before the site has ever reached the server.
	 *
	 * @param string $provider   Provider slug.
	 * @param string $server_key 'image_models' or 'analysis_models'.
	 *
	 * @return array<string, string> Model ID => label.
	 */
	private static function get_models( string $provider, string $server_key ): array {
		$cache_option = 'businora_models_cache';
		$cache        = (array) get_option( $cache_option, [] );

		$server_res = ( new ServerClient() )->get_verified_models();
		if ( ! is_wp_error( $server_res ) && ! empty( $server_res['data'][ $provider ][ $server_key ] ) && is_array( $server_res['data'][ $provider ][ $server_key ] ) ) {
			$models = self::sanitize_model_list( $server_res['data'][ $provider ][ $server_key ] );
			if ( ! empty( $models ) ) {
				$cache[ $provider ][ $server_key ] = $models;
				update_option( $cache_option, $cache, false );
				return $models;
			}
		}

		if ( ! empty( $cache[ $provider ][ $server_key ] ) && is_array( $cache[ $provider ][ $server_key ] ) ) {
			return $cache[ $provider ][ $server_key ];
		}

		$fallback = 'analysis_models' === $server_key ? self::FALLBACK_ANALYSIS_MODELS : self::FALLBACK_MODELS;
		return $fallback[ $provider ] ?? [];
	}

	/**
	 * Sanitizes a model-ID => label map received from the server.
	 *
	 * @param array $models Raw map.
	 *
	 * @return array<string, string>
	 */
	private static function sanitize_model_list( array $models ): array {
		$clean = [];

		foreach ( $models as $id => $label ) {
			$id = sanitize_text_field( (string) $id );
			if ( '' === $id || ! is_scalar( $label ) ) {
				continue;
			}
			$clean[ $id ] = sanitize_text_field( (string) $label );
		}

		return $clean;
	}
}
