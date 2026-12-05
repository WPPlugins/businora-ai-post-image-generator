<?php
/**
 * AJAX handlers for user accounts and subscription management.
 *
 * @package Businora\ImageGenerator\AJAX
 */

namespace Businora\ImageGenerator\AJAX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Businora\ImageGenerator\Security\NonceManager;
use Businora\ImageGenerator\Security\KeyEncryptor;
use Businora\ImageGenerator\API\ServerClient;

/**
 * Class AjaxAccount
 *
 * Handles AJAX requests relating to registration, login, logout, password resets,
 * synchronization, and billing redirects (checkout and customer portal).
 */
class AjaxAccount {

	/**
	 * Server client instance.
	 *
	 * @var ServerClient
	 */
	private ServerClient $server_client;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->server_client = new ServerClient();
	}

	/**
	 * Registers account-related AJAX actions.
	 */
	public function register(): void {
		add_action( 'wp_ajax_businora_account_send_otp',          [ $this, 'handle_account_send_otp' ] );
		add_action( 'wp_ajax_businora_account_register',          [ $this, 'handle_account_register' ] );
		add_action( 'wp_ajax_businora_account_login',             [ $this, 'handle_account_login' ] );
		add_action( 'wp_ajax_businora_account_forgot_password',   [ $this, 'handle_account_forgot_password' ] );
		add_action( 'wp_ajax_businora_account_reset_password',    [ $this, 'handle_account_reset_password' ] );
		add_action( 'wp_ajax_businora_account_logout',            [ $this, 'handle_account_logout' ] );
		add_action( 'wp_ajax_businora_account_sync',              [ $this, 'handle_account_sync' ] );
		add_action( 'wp_ajax_businora_billing_portal',            [ $this, 'handle_billing_portal' ] );
		add_action( 'wp_ajax_businora_billing_checkout',          [ $this, 'handle_billing_checkout' ] );
		add_action( 'wp_ajax_businora_billing_downgrade',         [ $this, 'handle_billing_downgrade' ] );
	}

	/**
	 * Requests an OTP from Plugin B for a registration email.
	 */
	public function handle_account_send_otp(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		NonceManager::verify(
			'account_register',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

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
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';

		if ( empty( $email ) ) {
			wp_send_json_error(
				[
					'code'    => 'MISSING_FIELDS',
					'message' => __( 'Email address is required.', 'businora-ai-post-image-generator' ),
				],
				400
			);
		}

		$response = $this->server_client->request(
			'POST',
			'/auth/register/send-otp',
			[
				'email'    => $email,
				'site_url' => (string) site_url(),
			],
			false // Unauthenticated endpoint
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error(
				[
					'code'    => $response->get_error_code(),
					'message' => $response->get_error_message(),
				]
			);
		}

		wp_send_json_success(
			[
				'message' => $response['message'] ?? __( 'Verification code sent successfully.', 'businora-ai-post-image-generator' ),
			]
		);
	}

	/**
	 * Registers a new user account with Plugin B.
	 */
	public function handle_account_register(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		NonceManager::verify(
			'account_register',
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				[
					'code'    => 'INSUFFICIENT_PERMISSIONS',
					'message' => __( 'You do not have permission to register accounts.', 'businora-ai-post-image-generator' ),
				]
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$name     = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$email    = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$password = isset( $_POST['password'] ) ? wp_unslash( $_POST['password'] ) : ''; // Don't sanitize password to allow special characters, just validate
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$otp      = isset( $_POST['otp'] ) ? sanitize_text_field( wp_unslash( $_POST['otp'] ) ) : '';

		if ( empty( $name ) || empty( $email ) || empty( $password ) || empty( $otp ) ) {
			wp_send_json_error(
				[
					'code'    => 'MISSING_FIELDS',
					'message' => __( 'All fields (including the verification code) are required.', 'businora-ai-post-image-generator' ),
				]
			);
		}

		$response = $this->server_client->request(
			'POST',
			'/auth/register',
			[
				'name'     => $name,
				'email'    => $email,
				'password' => $password,
				'otp'      => $otp,
				'site_url' => (string) site_url(),
			],
			false // Unauthenticated endpoint
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error(
				[
					'code'    => $response->get_error_code(),
					'message' => $response->get_error_message(),
				]
			);
		}

		$data = $response['data'] ?? [];
		$this->save_user_session( $data );

		wp_send_json_success(
			[
				'message' => __( 'Account registered and connected successfully.', 'businora-ai-post-image-generator' ),
			]
		);
	}

	/**
	 * Logs in a user and caches session tokens locally.
	 */
	public function handle_account_login(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		NonceManager::verify(
			'account_login',
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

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
		$email    = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$password = isset( $_POST['password'] ) ? wp_unslash( $_POST['password'] ) : '';

		if ( empty( $email ) || empty( $password ) ) {
			wp_send_json_error(
				[
					'code'    => 'MISSING_FIELDS',
					'message' => __( 'Email and password are required.', 'businora-ai-post-image-generator' ),
				],
				400
			);
		}

		$response = $this->server_client->request(
			'POST',
			'/auth/login',
			[
				'email'    => $email,
				'password' => $password,
				'site_url' => (string) site_url(),
			],
			false // Unauthenticated endpoint
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error(
				[
					'code'    => $response->get_error_code(),
					'message' => $response->get_error_message(),
				],
				400
			);
		}

		$data = $response['data'] ?? [];
		$this->save_user_session( $data );

		wp_send_json_success(
			[
				'message' => __( 'Logged in successfully.', 'businora-ai-post-image-generator' ),
			]
		);
	}

	/**
	 * Dispatches forgot password request to Plugin B, which sends an OTP to the email.
	 */
	public function handle_account_forgot_password(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		NonceManager::verify(
			'account_forgot_password',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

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
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';

		if ( empty( $email ) ) {
			wp_send_json_error(
				[
					'code'    => 'MISSING_EMAIL',
					'message' => __( 'A valid email address is required.', 'businora-ai-post-image-generator' ),
				],
				400
			);
		}

		$response = $this->server_client->request(
			'POST',
			'/auth/forgot-password',
			[ 'email' => $email ],
			false // Unauthenticated
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error(
				[
					'code'    => $response->get_error_code(),
					'message' => $response->get_error_message(),
				],
				400
			);
		}

		wp_send_json_success(
			[
				'message' => __( 'If this email is registered, a reset code has been sent. Please check your inbox.', 'businora-ai-post-image-generator' ),
			]
		);
	}

	/**
	 * Verifies the OTP and updates the password via Plugin B.
	 */
	public function handle_account_reset_password(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		NonceManager::verify(
			'account_forgot_password',
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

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
		$email        = isset( $_POST['email'] )        ? sanitize_email( wp_unslash( $_POST['email'] ) )           : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$otp          = isset( $_POST['otp'] )          ? sanitize_text_field( wp_unslash( $_POST['otp'] ) )        : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$new_password = isset( $_POST['new_password'] ) ? wp_unslash( $_POST['new_password'] )                      : '';

		if ( empty( $email ) || empty( $otp ) || empty( $new_password ) ) {
			wp_send_json_error(
				[
					'code'    => 'MISSING_FIELDS',
					'message' => __( 'Email, verification code, and new password are all required.', 'businora-ai-post-image-generator' ),
				],
				400
			);
		}

		$response = $this->server_client->request(
			'POST',
			'/auth/reset-password',
			[
				'email'        => $email,
				'otp'          => $otp,
				'new_password' => $new_password,
			],
			false // Unauthenticated
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error(
				[
					'code'    => $response->get_error_code(),
					'message' => $response->get_error_message(),
				],
				400
			);
		}

		wp_send_json_success(
			[
				'message' => __( 'Password reset successfully. You can now log in with your new password.', 'businora-ai-post-image-generator' ),
			]
		);
	}

	/**
	 * Clears local session details, logging out the client.
	 */
	public function handle_account_logout(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		NonceManager::verify(
			'account_logout',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				[
					'code'    => 'INSUFFICIENT_PERMISSIONS',
					'message' => __( 'You do not have permission to log out.', 'businora-ai-post-image-generator' ),
				],
				403
			);
		}

		delete_option( 'businora_user_name' );
		delete_option( 'businora_user_email' );
		delete_option( 'businora_jwt_token' );
		delete_option( 'businora_jwt_expires_at' );
		delete_option( 'businora_license_key' );
		delete_option( 'businora_license_expires_at' );
		delete_option( 'businora_trial_used' );
		delete_option( 'businora_managed_trial_eligible' );
		delete_option( 'businora_entitlements' );
		delete_option( 'businora_hmac_secret' );
		delete_option( 'businora_license_cache' );
		delete_option( 'businora_license_plan' );
		delete_option( 'businora_last_sync_time' );
		delete_transient( 'businora_license_cache_ttl' );

		update_option( 'businora_subscription_plan', 'free', false );
		update_option( 'businora_usage_limit', 0, false );
		update_option( 'businora_usage_count', 0, false );
		update_option( 'businora_license_status', 'inactive', false );

		wp_send_json_success(
			[
				'message' => __( 'Signed out successfully.', 'businora-ai-post-image-generator' ),
			]
		);
	}

	/**
	 * Syncs account variables and limits from the Server.
	 */
	public function handle_account_sync(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		NonceManager::verify(
			'account_sync',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				[
					'code'    => 'INSUFFICIENT_PERMISSIONS',
					'message' => __( 'You do not have permission to sync settings.', 'businora-ai-post-image-generator' ),
				],
				403
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$force      = ! empty( $_POST['force'] );
		$last_sync  = (int) get_option( 'businora_last_sync_time', 0 );
		$cache_time = 5 * MINUTE_IN_SECONDS;

		if ( $force || ( time() - $last_sync ) > $cache_time ) {
			$response = $this->server_client->request( 'GET', '/account/sync', [], true );

			if ( is_wp_error( $response ) ) {
				wp_send_json_error(
					[
						'code'    => $response->get_error_code(),
						'message' => $response->get_error_message(),
					],
					400
				);
			}

			$data = $response['data'] ?? [];
			$user = $data['user'] ?? [];
			$sub  = $data['subscription'] ?? [];

			if ( ! empty( $user['name'] ) ) {
				update_option( 'businora_user_name', sanitize_text_field( $user['name'] ), false );
			}
			if ( ! empty( $user['email'] ) ) {
				update_option( 'businora_user_email', sanitize_email( $user['email'] ), false );
			}
			if ( isset( $sub['plan'] ) ) {
				$synced_plan = sanitize_text_field( $sub['plan'] );
				update_option( 'businora_subscription_plan', $synced_plan, false );
				update_option( 'businora_license_plan', $synced_plan, false );
			}
			if ( isset( $sub['status'] ) ) {
				update_option( 'businora_license_status', sanitize_text_field( $sub['status'] ), false );
			}
			if ( isset( $sub['usage_limit'] ) ) {
				update_option( 'businora_usage_limit', (int) $sub['usage_limit'], false );
			}
			if ( isset( $sub['usage_count'] ) ) {
				update_option( 'businora_usage_count', (int) $sub['usage_count'], false );
			}
			if ( isset( $sub['trial_used'] ) ) {
				update_option( 'businora_trial_used', (int) $sub['trial_used'], false );
			}
			if ( array_key_exists( 'managed_trial_eligible', $sub ) ) {
				update_option( 'businora_managed_trial_eligible', ! empty( $sub['managed_trial_eligible'] ) ? '1' : '0', false );
			}
			if ( isset( $sub['entitlements'] ) && is_array( $sub['entitlements'] ) ) {
				update_option( 'businora_entitlements', $sub['entitlements'], false );
			}
			if ( 'free' === strtolower( $synced_plan ?? '' ) ) {
				delete_option( 'businora_license_expires_at' );
			} elseif ( isset( $sub['expires_at'] ) ) {
				update_option( 'businora_license_expires_at', sanitize_text_field( $sub['expires_at'] ), false );
			}

			// Clear cached license status so next license check uses fresh server data.
			delete_transient( 'businora_license_cache_ttl' );
			delete_option( 'businora_license_cache' );

			update_option( 'businora_last_sync_time', time(), false );
		}

		wp_send_json_success(
			[
				'message'      => __( 'Dashboard synchronized successfully.', 'businora-ai-post-image-generator' ),
				'name'         => get_option( 'businora_user_name' ),
				'email'        => get_option( 'businora_user_email' ),
				'plan'         => get_option( 'businora_subscription_plan' ),
				'usage_limit'  => get_option( 'businora_usage_limit' ),
				'usage_count'  => get_option( 'businora_usage_count' ),
				'managed_trial_eligible' => get_option( 'businora_managed_trial_eligible', null ),
			]
		);
	}

	/**
	 * Requests a billing customer-portal link from the Businora service.
	 */
	public function handle_billing_portal(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		NonceManager::verify(
			'billing_portal',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				[
					'code'    => 'INSUFFICIENT_PERMISSIONS',
					'message' => __( 'You do not have permission to view billing settings.', 'businora-ai-post-image-generator' ),
				],
				403
			);
		}

		$response = $this->server_client->request(
			'POST',
			'/billing/portal',
			[ 'return_url' => admin_url( 'admin.php?page=businora-account' ) ],
			true
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error(
				[
					'code'    => $response->get_error_code(),
					'message' => $response->get_error_message(),
				],
				400
			);
		}

		$data = $response['data'] ?? [];
		$url  = $data['url'] ?? '';

		if ( empty( $url ) ) {
			wp_send_json_error(
				[
					'code'    => 'PORTAL_ERROR',
					'message' => __( 'Failed to fetch billing redirect URL.', 'businora-ai-post-image-generator' ),
				],
				500
			);
		}

		wp_send_json_success( [ 'url' => esc_url_raw( $url ) ] );
	}

	/**
	 * Requests a hosted checkout link from the Businora service for upgrading the plan.
	 */
	public function handle_billing_checkout(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		NonceManager::verify(
			'billing_checkout',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				[
					'code'    => 'INSUFFICIENT_PERMISSIONS',
					'message' => __( 'You do not have permission to view billing settings.', 'businora-ai-post-image-generator' ),
				],
				403
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$plan = isset( $_POST['plan'] ) ? sanitize_key( wp_unslash( $_POST['plan'] ) ) : 'pro';
		if ( 'pro' !== $plan ) {
			wp_send_json_error( [ 'message' => __( 'Only the Pro plan is available for checkout.', 'businora-ai-post-image-generator' ) ], 400 );
		}

		$response = $this->server_client->request(
			'POST',
			'/billing/checkout',
			[
				'plan'       => $plan,
				'return_url' => admin_url( 'admin.php?page=businora-account' ),
			],
			true
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error(
				[
					'code'    => $response->get_error_code(),
					'message' => $response->get_error_message(),
				],
				400
			);
		}

		$data = $response['data'] ?? [];
		$url  = $data['url'] ?? '';

		if ( empty( $url ) ) {
			wp_send_json_error(
				[
					'code'    => 'CHECKOUT_ERROR',
					'message' => __( 'Failed to fetch billing checkout URL.', 'businora-ai-post-image-generator' ),
				],
				500
			);
		}

		wp_send_json_success( [ 'url' => esc_url_raw( $url ) ] );
	}

	/**
	 * Downgrades the user's active subscription plan back to free tier.
	 */
	public function handle_billing_downgrade(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		NonceManager::verify(
			'billing_downgrade',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				[
					'code'    => 'INSUFFICIENT_PERMISSIONS',
					'message' => __( 'You do not have permission to view billing settings.', 'businora-ai-post-image-generator' ),
				],
				403
			);
		}

		$response = $this->server_client->request(
			'POST',
			'/billing/downgrade',
			[],
			true
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error(
				[
					'code'    => $response->get_error_code(),
					'message' => $response->get_error_message(),
				],
				400
			);
		}

		// Update local cache options.
		update_option( 'businora_subscription_plan', 'free', false );
		update_option( 'businora_usage_limit', 0, false );
		update_option( 'businora_usage_count', 0, false );
		delete_option( 'businora_license_expires_at' );

		wp_send_json_success(
			[
				'message' => __( 'Downgraded to the Free Plan successfully. You can generate unlimited images with your own API key.', 'businora-ai-post-image-generator' ),
			]
		);
	}

	/**
	 * Saves incoming user credentials and maps license structures.
	 *
	 * Shared by the login/register handlers and the connect-code exchange.
	 *
	 * @param array $data API response payload.
	 */
	public static function save_user_session( array $data ): void {
		$user  = $data['user']        ?? [];
		$sub   = $data['subscription']?? [];
		$token = $data['token']       ?? '';
		$exp   = $data['expires_at']  ?? 0;
		$key   = $data['license_key'] ?? '';

		if ( ! empty( $user['name'] ) ) {
			update_option( 'businora_user_name', sanitize_text_field( $user['name'] ), false );
		}
		if ( ! empty( $user['email'] ) ) {
			update_option( 'businora_user_email', sanitize_email( $user['email'] ), false );
		}
		if ( ! empty( $token ) ) {
			update_option( 'businora_jwt_token', sanitize_text_field( $token ), false );
			update_option( 'businora_jwt_expires_at', (int) $exp, false );
		}
		if ( ! empty( $key ) ) {
			update_option( 'businora_license_key', KeyEncryptor::encrypt( $key ), false );
		}
		if ( ! empty( $data['hmac_secret'] ) ) {
			update_option( 'businora_hmac_secret', sanitize_text_field( $data['hmac_secret'] ), false );
		}

		// Sync subscription options.
		$subscription_plan = sanitize_text_field( $sub['plan'] ?? 'free' );
		update_option( 'businora_subscription_plan', $subscription_plan, false );
		update_option( 'businora_usage_limit', isset( $sub['usage_limit'] ) ? (int) $sub['usage_limit'] : 0, false );
		update_option( 'businora_usage_count', isset( $sub['usage_count'] ) ? (int) $sub['usage_count'] : 0, false );
		update_option( 'businora_trial_used', isset( $sub['trial_used'] ) ? (int) $sub['trial_used'] : 0, false );
		if ( array_key_exists( 'managed_trial_eligible', $sub ) ) {
			update_option( 'businora_managed_trial_eligible', ! empty( $sub['managed_trial_eligible'] ) ? '1' : '0', false );
		}
		if ( isset( $sub['entitlements'] ) && is_array( $sub['entitlements'] ) ) {
			update_option( 'businora_entitlements', $sub['entitlements'], false );
		}
		update_option( 'businora_license_status', sanitize_text_field( $sub['status'] ?? 'active' ), false );
		if ( 'free' === strtolower( $subscription_plan ) ) {
			delete_option( 'businora_license_expires_at' );
		} elseif ( isset( $sub['expires_at'] ) ) {
			update_option( 'businora_license_expires_at', sanitize_text_field( $sub['expires_at'] ), false );
		}
	}
}
