<?php
/**
 * WordPress nonce generation and verification for plugin AJAX actions.
 *
 * @package Businora\ImageGenerator\Security
 */

namespace Businora\ImageGenerator\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Nonce manager.
 *
 * Centralises nonce creation and verification for all plugin AJAX actions.
 * Each AJAX action has its own named nonce — no single global nonce is used.
 *
 * Usage in PHP (enqueue):
 *   NonceManager::create( 'generate_featured' )
 *
 * Usage in AJAX handler (verify):
 *   NonceManager::verify( 'generate_featured', $_POST['nonce'] ?? '' )
 *
 * All action names are prefixed with 'businora_' automatically.
 */
class NonceManager {

	/**
	 * Plugin-specific nonce prefix.
	 */
	const PREFIX = 'businora_';

	/**
	 * All valid AJAX action names (without prefix).
	 *
	 * @var string[]
	 */
	private static array $valid_actions = [
		'license_activate',
		'license_deactivate',
		'license_validate',
		'dashboard_generator',
		'settings_save',
		'brand_kit_save',
		'api_key_save',
		'api_key_validate',
		'history_delete',
		'history_fetch',
		'account_register',
		'account_login',
		'account_forgot_password',
		'account_logout',
		'account_sync',
		'billing_portal',
		'billing_checkout',
		'api_key_fetch_models',
		'billing_downgrade',
	];

	// ── Public API ────────────────────────────────────────────────────────────

	/**
	 * Creates a WordPress nonce for the given action.
	 *
	 * @param string $action Short action name (without prefix), e.g., 'generate_featured'.
	 *
	 * @return string The nonce string.
	 *
	 * @throws \InvalidArgumentException If the action name is not registered.
	 */
	public static function create( string $action ): string {
		self::assert_valid_action( $action );
		return wp_create_nonce( self::PREFIX . $action );
	}

	/**
	 * Verifies a nonce for the given action.
	 *
	 * On failure, sends a JSON error response and terminates execution — exactly
	 * as required for all AJAX handlers.
	 *
	 * @param string $action Short action name (without prefix).
	 * @param string $nonce  The nonce value received from the client.
	 *
	 * @return void Terminates with wp_send_json_error() if verification fails.
	 */
	public static function verify( string $action, string $nonce ): void {
		self::assert_valid_action( $action );

		if ( ! wp_verify_nonce( $nonce, self::PREFIX . $action ) ) {
			wp_send_json_error(
				[
					'code'    => 'INVALID_NONCE',
					'message' => __( 'Security check failed. Please refresh the page and try again.', 'businora-ai-post-image-generator' ),
				],
				403
			);
		}
	}

	/**
	 * Returns an array of nonces for all registered actions.
	 *
	 * Used by wp_localize_script() to pass all nonces to JavaScript at once.
	 *
	 * @return array<string, string> Map of action => nonce.
	 */
	public static function all(): array {
		$nonces = [];

		foreach ( self::$valid_actions as $action ) {
			$nonces[ $action ] = self::create( $action );
		}

		return $nonces;
	}

	/**
	 * Checks whether an action name is registered (without throwing).
	 *
	 * @param string $action Short action name (without prefix).
	 *
	 * @return bool
	 */
	public static function is_valid_action( string $action ): bool {
		return in_array( $action, self::$valid_actions, true );
	}

	// ── Private Helpers ───────────────────────────────────────────────────────

	/**
	 * Asserts that the action name is valid, throwing if not.
	 *
	 * @param string $action Short action name.
	 *
	 * @throws \InvalidArgumentException If not registered.
	 */
	private static function assert_valid_action( string $action ): void {
		if ( ! self::is_valid_action( $action ) ) {
			throw new \InvalidArgumentException(
				sprintf(
					'"%s" is not a registered nonce action. Add it to NonceManager::$valid_actions.',
					esc_html( $action )
				)
			);
		}
	}
}
