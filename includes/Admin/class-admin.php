<?php
/**
 * Admin controller: registers menus and enqueues assets.
 *
 * @package Businora\ImageGenerator\Admin
 */

namespace Businora\ImageGenerator\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin class.
 *
 * Registers the top-level admin menu and all sub-menus.
 * Enqueues CSS and JS only on plugin admin pages.
 *
 * Renders the plugin's Dashboard, History, Brand Kit, Settings, Account, and
 * Help & Support administration pages.
 */
class Admin {

	/**
	 * Menu slug for the top-level page (used to detect plugin pages for asset loading).
	 */
	const MENU_SLUG = 'businora-dashboard';

	/**
	 * Default admin menu position: directly below core "Settings" (80), so the plugin
	 * sits with other plugin menus instead of among core items.
	 * Site owners can change it via the `businora_admin_menu_position` filter.
	 */
	const MENU_POSITION = 81;

	/**
	 * Registers the plugin's top-level menu and sub-menu pages.
	 *
	 * Hook: admin_menu
	 */
	public function register_menus(): void {
		// Top-level menu.
		add_menu_page(
			__( 'Businora', 'businora-ai-post-image-generator' ),
			__( 'Businora', 'businora-ai-post-image-generator' ),
			'manage_options',
			self::MENU_SLUG,
			[ $this, 'render_dashboard' ],
			'dashicons-format-image',
			/**
			 * Filters the Businora top-level admin menu position.
			 *
			 * @param int $position Menu position. Default 81 (just below Settings).
			 */
			(int) apply_filters( 'businora_admin_menu_position', self::MENU_POSITION )
		);

		// Dashboard sub-menu (mirrors top-level).
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Dashboard — Businora', 'businora-ai-post-image-generator' ),
			__( 'Dashboard', 'businora-ai-post-image-generator' ),
			'manage_options',
			self::MENU_SLUG,
			[ $this, 'render_dashboard' ]
		);


		// History.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'History — Businora', 'businora-ai-post-image-generator' ),
			__( 'History', 'businora-ai-post-image-generator' ),
			'edit_posts',
			'businora-history',
			[ $this, 'render_history' ]
		);

		// Brand Kit.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Brand Kit — Businora', 'businora-ai-post-image-generator' ),
			__( 'Brand Kit', 'businora-ai-post-image-generator' ),
			'manage_options',
			'businora-brand-kit',
			[ $this, 'render_brand_kit' ]
		);

		// Settings.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Settings — Businora', 'businora-ai-post-image-generator' ),
			__( 'Settings', 'businora-ai-post-image-generator' ),
			'manage_options',
			'businora-settings',
			[ $this, 'render_settings' ]
		);

		// Account & Billing.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Account & Billing — Businora', 'businora-ai-post-image-generator' ),
			__( 'Account & Billing', 'businora-ai-post-image-generator' ),
			'manage_options',
			'businora-account',
			[ $this, 'render_account' ]
		);

		// Help & Support.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Help & Support — Businora', 'businora-ai-post-image-generator' ),
			__( 'Help & Support', 'businora-ai-post-image-generator' ),
			'manage_options',
			'businora-support',
			[ $this, 'render_support' ]
		);
	}

	/**
	 * Returns a cache-busting version string for a plugin asset.
	 *
	 * Combines the plugin version with the file's modification time so browsers,
	 * caching plugins and CDNs always load the current file after an update or
	 * a redeploy, without manually bumping BUSINORA_VERSION.
	 *
	 * @param string $relative_path Asset path relative to the plugin root.
	 * @return string
	 */
	private static function asset_version( string $relative_path ): string {
		$file  = BUSINORA_PLUGIN_DIR . ltrim( $relative_path, '/' );
		$mtime = is_readable( $file ) ? filemtime( $file ) : false;

		return false !== $mtime ? BUSINORA_VERSION . '.' . $mtime : BUSINORA_VERSION;
	}

	/**
	 * Enqueues plugin CSS and JavaScript on plugin pages and post editor screens.
	 *
	 * Hook: admin_enqueue_scripts
	 *
	 * @param string $hook_suffix The current admin page hook suffix.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		$is_plugin = $this->is_plugin_page( $hook_suffix );

		if ( ! $is_plugin ) {
			return;
		}

		// Main admin stylesheet.
		wp_enqueue_style(
			'businora-admin',
			BUSINORA_PLUGIN_URL . 'admin/css/businora-admin.css',
			[],
			self::asset_version( 'admin/css/businora-admin.css' )
		);

		// Dashboard JS (for toast notification support).
		wp_enqueue_script(
			'businora-dashboard',
			BUSINORA_PLUGIN_URL . 'admin/js/businora-dashboard.js',
			[],
			self::asset_version( 'admin/js/businora-dashboard.js' ),
			true
		);

		if ( strpos( $hook_suffix, 'businora-dashboard' ) !== false ) {
			wp_enqueue_script(
				'businora-generator',
				BUSINORA_PLUGIN_URL . 'admin/js/businora-generator.js',
				[ 'businora-dashboard' ],
				self::asset_version( 'admin/js/businora-generator.js' ),
				true
			);
		}

		// Settings page JS.
		if ( strpos( $hook_suffix, 'businora-settings' ) !== false ) {
			wp_enqueue_script(
				'businora-settings',
				BUSINORA_PLUGIN_URL . 'admin/js/businora-settings.js',
				[ 'businora-dashboard' ],
				self::asset_version( 'admin/js/businora-settings.js' ),
				true
			);
		}

		// Account & Billing JS.
		if ( strpos( $hook_suffix, 'businora-account' ) !== false ) {
			wp_enqueue_script(
				'businora-account',
				BUSINORA_PLUGIN_URL . 'admin/js/businora-account.js',
				[ 'businora-dashboard' ],
				self::asset_version( 'admin/js/businora-account.js' ),
				true
			);
		}

		// Brand Kit page JS.
		if ( strpos( $hook_suffix, 'businora-brand-kit' ) !== false ) {
			wp_enqueue_media();
			wp_enqueue_script(
				'businora-brand-kit',
				BUSINORA_PLUGIN_URL . 'admin/js/businora-brand-kit.js',
				[ 'businora-dashboard' ],
				self::asset_version( 'admin/js/businora-brand-kit.js' ),
				true
			);
		}


		// History page JS.
		if ( strpos( $hook_suffix, 'businora-history' ) !== false ) {
			wp_enqueue_script(
				'businora-history',
				BUSINORA_PLUGIN_URL . 'admin/js/businora-history.js',
				[ 'businora-dashboard' ],
				self::asset_version( 'admin/js/businora-history.js' ),
				true
			);
		}

		// Help & Support page JS.
		if ( strpos( $hook_suffix, 'businora-support' ) !== false ) {
			wp_enqueue_script(
				'businora-support',
				BUSINORA_PLUGIN_URL . 'admin/js/businora-support.js',
				[],
				self::asset_version( 'admin/js/businora-support.js' ),
				true
			);
			wp_localize_script(
				'businora-support',
				'businoraSupport',
				[
					'i18n' => [
						'copied' => __( 'Copied!', 'businora-ai-post-image-generator' ),
					],
				]
			);
		}



		$server_url = \Businora\ImageGenerator\API\ServerClient::get_server_url();
		$server_url = is_wp_error( $server_url ) ? '' : trailingslashit( $server_url );

		// Pass PHP data to JavaScript.
		wp_localize_script(
			'businora-dashboard',
			'businoraData',
			[
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonces'    => \Businora\ImageGenerator\Security\NonceManager::all(),
				'pluginUrl' => BUSINORA_PLUGIN_URL,
				'version'   => BUSINORA_VERSION,
				'serverUrl' => $server_url,
				'hasKey'    => [
					'openai' => ! empty( get_option( 'businora_api_key_openai', '' ) ),
					'gemini' => ! empty( get_option( 'businora_api_key_gemini', '' ) ),
				],
				'currentModels' => [
					'openai' => (string) get_option( 'businora_provider_model_openai', 'dall-e-3' ),
					'gemini' => (string) get_option( 'businora_provider_model_gemini', 'imagen-3.0-generate-002' ),
				],
				'openaiAnalysisModel' => (string) get_option( 'businora_openai_analysis_model', 'gpt-4o-mini' ),
				'geminiAnalysisModel' => (string) get_option( 'businora_gemini_analysis_model', 'gemini-2.0-flash' ),
				'i18n'      => [
					'generating'  => __( 'Generating...', 'businora-ai-post-image-generator' ),
					'success'     => __( 'Done!', 'businora-ai-post-image-generator' ),
					'error'       => __( 'An error occurred. Please try again.', 'businora-ai-post-image-generator' ),
					'confirm'     => __( 'Are you sure?', 'businora-ai-post-image-generator' ),
					'cancel'      => __( 'Cancel', 'businora-ai-post-image-generator' ),
				],
			]
		);
	}



	// ── Page Renderers ────────────────────────────────────────────────────────

	/**
	 * Helper: Syncs account details from Server to keep status and limits 100% fresh.
	 */
	private function sync_account_on_load(): void {
		$jwt_token = get_option( 'businora_jwt_token', '' );
		if ( ! empty( $jwt_token ) ) {
			$client   = new \Businora\ImageGenerator\API\ServerClient();
			$response = $client->request( 'GET', '/account/sync', [], true );
			if ( ! is_wp_error( $response ) ) {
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
					delete_transient( 'businora_license_cache_ttl' );
					delete_option( 'businora_license_cache' );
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
					// Server remains authoritative; this is only the latest synced value for display.
					update_option( 'businora_trial_used', (int) $sub['trial_used'], false );
				}
				if ( array_key_exists( 'managed_trial_eligible', $sub ) ) {
					update_option( 'businora_managed_trial_eligible', ! empty( $sub['managed_trial_eligible'] ) ? '1' : '0', false );
				}
								if ( isset( $sub['entitlements'] ) && is_array( $sub['entitlements'] ) ) {
									// Read-only cache for UI rendering; server endpoints enforce access.
									update_option( 'businora_entitlements', $sub['entitlements'], false );
								}
				if ( 'free' === strtolower( $synced_plan ?? '' ) ) {
					delete_option( 'businora_license_expires_at' );
				} elseif ( isset( $sub['expires_at'] ) ) {
					update_option( 'businora_license_expires_at', sanitize_text_field( $sub['expires_at'] ), false );
				}
				update_option( 'businora_last_sync_time', time(), false );
			}
		}
	}

	/**
	 * Renders the Dashboard page.
	 */
	public function render_dashboard(): void {
		$this->sync_account_on_load();
		$this->render_view( 'dashboard' );
	}

	/**
	 * Renders the History page.
	 */
	public function render_history(): void {
		$this->render_view( 'history' );
	}

	/**
	 * Renders the Brand Kit page.
	 */
	public function render_brand_kit(): void {
		\Businora\ImageGenerator\Admin\BrandKit::sync_from_server();
		$this->render_view( 'brand-kit' );
	}

	/**
	 * Renders the Settings page.
	 */
	public function render_settings(): void {
		$this->sync_account_on_load();
		$this->render_view( 'settings' );
	}

	/**
	 * Renders the Account & Billing page.
	 */
	public function render_account(): void {
		$this->sync_account_on_load();
		$this->render_view( 'account' );
	}

	/**
	 * Renders the Help & Support page.
	 */
	public function render_support(): void {
		$this->render_view( 'support' );
	}

	// ── Helpers ───────────────────────────────────────────────────────────────

	/**
	 * Determines whether the current page is a plugin admin page.
	 *
	 * @param string $hook_suffix The current admin page hook suffix.
	 *
	 * @return bool
	 */
	private function is_plugin_page( string $hook_suffix ): bool {
		return strpos( $hook_suffix, 'businora' ) !== false;
	}

	/**
	 * Renders the global generation notice for a completed Free trial or Pro limit.
	 */
	public static function maybe_render_limit_warning(): void {
		$usage_limit = (int) get_option( 'businora_usage_limit', 0 );
		$usage_count = (int) get_option( 'businora_usage_count', 0 );
		$plan        = sanitize_key( (string) get_option( 'businora_subscription_plan', 'free' ) );
		$trial_used  = (int) get_option( 'businora_trial_used', 0 );
		$provider    = sanitize_key( (string) get_option( 'businora_provider', 'openai' ) );
		$has_api_key = '' !== \Businora\ImageGenerator\Security\KeyEncryptor::get_plaintext_key( $provider );
		$managed_trial_eligible = get_option( 'businora_managed_trial_eligible', null );
		$managed_trial_ineligible = null !== $managed_trial_eligible && ! (bool) $managed_trial_eligible;

		if ( 'free' === $plan && ! $has_api_key && $managed_trial_ineligible ) {
			?>
			<div class="businora-notice businora-notice--info businora-mb-md">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
				<p>
					<strong><?php esc_html_e( 'Personal API key required:', 'businora-ai-post-image-generator' ); ?></strong>
					<?php esc_html_e( 'Free trial images are available only on live public websites. To generate images on localhost or staging, add your own OpenAI or Google Gemini API key in Settings.', 'businora-ai-post-image-generator' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-settings' ) ); ?>"><?php esc_html_e( 'Add API Key', 'businora-ai-post-image-generator' ); ?></a>
				</p>
			</div>
			<?php
			return;
		}

		if ( 'free' === $plan && $trial_used >= 3 && ! $has_api_key ) {
			?>
			<div class="businora-notice businora-notice--info businora-mb-md">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
				<p>
					<strong><?php esc_html_e( 'Free trial complete:', 'businora-ai-post-image-generator' ); ?></strong>
					<?php esc_html_e( 'You have used your 3 free trial images. Add your OpenAI or Google Gemini API key to continue generating unlimited images on the Free plan.', 'businora-ai-post-image-generator' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-settings' ) ); ?>"><?php esc_html_e( 'Add API Key', 'businora-ai-post-image-generator' ); ?></a>
				</p>
			</div>
			<?php
			return;
		}

		if ( 'pro' === $plan && $usage_limit > 0 && $usage_count >= $usage_limit ) {
			?>
			<div class="businora-notice businora-notice--warning businora-mb-md">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
				<p>
					<strong><?php esc_html_e( 'Generation Limit Reached:', 'businora-ai-post-image-generator' ); ?></strong>
					<?php
					printf(
						/* translators: %d: Managed image-generation limit. */
						esc_html__( 'You have reached the limit of %d managed image generations for your Pro plan. Please try again next billing cycle.', 'businora-ai-post-image-generator' ),
						(int) $usage_limit
					);
					?>
				</p>
			</div>
			<?php
		}
	}

	/**
	 * Loads a view template from admin/views/.
	 *
	 * @param string $view View name (without .php extension).
	 * @param array  $args Optional data, available to the template as $args (no extract()).
	 */
	private function render_view( string $view, array $args = [] ): void {
		$file = BUSINORA_PLUGIN_DIR . 'admin/views/' . sanitize_file_name( $view ) . '.php';

		if ( file_exists( $file ) ) {
			include $file;
		}
	}

	/**
	 * Handles the redirect back from the Businora server after "Connect".
	 *
	 * The URL carries only a single-use authorization code and the state value.
	 * No credentials are ever passed in the URL: the code is exchanged
	 * server-to-server over HTTPS for the license key and session token.
	 *
	 * Hook: admin_init
	 */
	public function handle_connect_callback(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Protected by the single-use, user-bound state value below.
		if ( ! isset( $_GET['businora_connect_callback'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to connect this site.', 'businora-ai-post-image-generator' ), '', [ 'response' => 403 ] );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code  = isset( $_GET['code'] ) ? sanitize_key( wp_unslash( $_GET['code'] ) ) : '';

		// CSRF protection: the state must have been issued to this user, and is consumed on first use.
		$transient_key = 'businora_connect_state_' . $state;
		$state_owner   = '' !== $state ? get_transient( $transient_key ) : false;
		if ( false === $state_owner || (int) $state_owner !== get_current_user_id() ) {
			wp_die( esc_html__( 'Invalid connection state. Request timed out or was forged.', 'businora-ai-post-image-generator' ), '', [ 'back_link' => true ] );
		}
		delete_transient( $transient_key );

		if ( ! preg_match( '/^[a-f0-9]{64}$/', $code ) ) {
			wp_die( esc_html__( 'Connection response is missing required parameters.', 'businora-ai-post-image-generator' ), '', [ 'back_link' => true ] );
		}

		$client   = new \Businora\ImageGenerator\API\ServerClient();
		$response = $client->request(
			'POST',
			'/auth/connect/exchange',
			[
				'code'     => $code,
				'state'    => $state,
				'site_url' => (string) get_site_url(),
			],
			false
		);

		if ( is_wp_error( $response ) ) {
			wp_die( esc_html( $response->get_error_message() ), '', [ 'back_link' => true ] );
		}

		\Businora\ImageGenerator\AJAX\AjaxAccount::save_user_session( (array) ( $response['data'] ?? [] ) );

		// Clear cached license state so the new plan is shown immediately.
		( new \Businora\ImageGenerator\License\LicenseManager() )->refresh_cache();

		set_transient( 'businora_connect_success', '1', 30 );

		wp_safe_redirect( admin_url( 'admin.php?page=businora-settings' ) );
		exit;
	}

	/**
	 * Renders a global success banner if the license was successfully connected.
	 */
	public static function maybe_render_connect_success_notice(): void {
		if ( get_transient( 'businora_connect_success' ) ) {
			delete_transient( 'businora_connect_success' );
			?>
			<div class="businora-notice businora-notice--success businora-mb-md">
				<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" class="businora-text-success"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
				<p>
					<?php esc_html_e( 'Success! Your license has been connected and activated.', 'businora-ai-post-image-generator' ); ?>
				</p>
			</div>
			<?php
		}
	}
}
