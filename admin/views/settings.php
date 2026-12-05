<?php
/**
 * Settings page view — License, Server URL, and API key management.
 *
 * @package Businora\ImageGenerator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( esc_html__( 'You do not have permission to access this page.', 'businora-ai-post-image-generator' ) );
}

$license_manager = new Businora\ImageGenerator\License\LicenseManager();
$license_status  = $license_manager->get_local_status();
$license_plan    = (string) get_option( 'businora_license_plan', get_option( 'businora_subscription_plan', 'free' ) );
$is_free_plan    = ( 'free' === strtolower( $license_plan ) );
$expires_at      = (string) get_option( 'businora_license_expires_at', '' );
if ( is_numeric( $expires_at ) ) {
	$expires_at = date_i18n( get_option( 'date_format' ), (int) $expires_at );
}
$sites_used      = 1;
$sites_allowed   = ( 'pro' === strtolower( $license_plan ) ) ? 5 : 1;

$server_url_res = \Businora\ImageGenerator\API\ServerClient::get_server_url();
if ( ! is_wp_error( $server_url_res ) ) {
	$state = wp_generate_password( 24, false );
	// Bind the state to the admin who started the flow; checked in Admin::handle_connect_callback().
	set_transient( 'businora_connect_state_' . $state, get_current_user_id(), 600 );
	$connect_url = add_query_arg(
		[
			'action'     => 'businora_server_connect_request',
			'site_url'   => rawurlencode( get_site_url() ),
			'return_url' => rawurlencode( admin_url( 'admin.php?page=businora-settings' ) ),
			'state'      => $state,
		],
		trailingslashit( $server_url_res ) . 'wp-admin/admin.php'
	);
} else {
	$connect_url = '#';
}
$current_provider = sanitize_key( (string) get_option( 'businora_provider', 'openai' ) );
$has_current_provider_key = '' !== (string) get_option( 'businora_api_key_' . $current_provider, '' );

$status_labels = [
	'active'    => __( 'Active', 'businora-ai-post-image-generator' ),
	'inactive'  => __( 'Inactive', 'businora-ai-post-image-generator' ),
	'expired'   => __( 'Expired', 'businora-ai-post-image-generator' ),
	'suspended' => __( 'Suspended', 'businora-ai-post-image-generator' ),
];

$providers = [
	'openai' => [
		'label' => 'OpenAI',
	],
	'gemini' => [
		'label' => 'Google Gemini',
	],
];
$current_model = sanitize_text_field( (string) get_option( 'businora_provider_model_' . $current_provider, '' ) );
?>
<div class="businora-wrap" id="businora-settings">

	<div class="businora-page-header">
		<div class="businora-page-header__title">
			<h1><?php esc_html_e( 'Businora', 'businora-ai-post-image-generator' ); ?></h1>
			<span class="businora-version-badge">v<?php echo esc_html( BUSINORA_VERSION ); ?></span>
		</div>
	</div>

	<nav class="businora-subnav" role="navigation" aria-label="<?php esc_attr_e( 'Plugin navigation', 'businora-ai-post-image-generator' ); ?>">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-dashboard' ) ); ?>" class="businora-subnav__link"><?php esc_html_e( 'Dashboard', 'businora-ai-post-image-generator' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-history' ) ); ?>" class="businora-subnav__link"><?php esc_html_e( 'History', 'businora-ai-post-image-generator' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-brand-kit' ) ); ?>" class="businora-subnav__link"><?php esc_html_e( 'Brand Kit', 'businora-ai-post-image-generator' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-settings' ) ); ?>" class="businora-subnav__link businora-subnav__link--active"><?php esc_html_e( 'Settings', 'businora-ai-post-image-generator' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-account' ) ); ?>" class="businora-subnav__link"><?php esc_html_e( 'Account & Billing', 'businora-ai-post-image-generator' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-support' ) ); ?>" class="businora-subnav__link"><?php esc_html_e( 'Help & Support', 'businora-ai-post-image-generator' ); ?></a>
	</nav>

	<div class="businora-page-content">

		<?php \Businora\ImageGenerator\Admin\Admin::maybe_render_connect_success_notice(); ?>

		<!-- ── License Section ──────────────────────────────────────────── -->
		<div class="businora-card" id="businora-license-card">
			<div class="businora-card__header">
				<h2 class="businora-card__title">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
					<?php esc_html_e( 'License', 'businora-ai-post-image-generator' ); ?>
				</h2>
				<span
					class="businora-badge businora-badge--<?php echo esc_attr( 'active' === $license_status ? 'success' : ( in_array( $license_status, [ 'expired', 'suspended' ], true ) ? 'error' : 'muted' ) ); ?>"
					id="businora-license-badge"
					aria-live="polite"
				>
					<span class="businora-status-dot businora-status-dot--<?php echo esc_attr( $license_status ); ?>"></span>
					<?php echo esc_html( $status_labels[ $license_status ] ?? $license_status ); ?>
				</span>
			</div>

			<div class="businora-card__body">

				<?php if ( in_array( $license_status, [ 'active', 'suspended' ], true ) ) : ?>
					<div class="businora-license-active-info" id="businora-license-active-info">
						<div class="businora-license-meta">
							<?php if ( $license_plan ) : ?>
								<div class="businora-license-meta__item">
									<span class="businora-license-meta__label"><?php esc_html_e( 'Plan', 'businora-ai-post-image-generator' ); ?></span>
									<span class="businora-license-meta__value"><?php echo esc_html( ucfirst( $license_plan ) ); ?></span>
								</div>
							<?php endif; ?>
							<?php if ( $is_free_plan ) : ?>
								<div class="businora-license-meta__item" id="businora-license-expiry-row">
									<span class="businora-license-meta__label"><?php esc_html_e( 'Access', 'businora-ai-post-image-generator' ); ?></span>
									<span class="businora-license-meta__value" id="businora-license-expiry"><?php esc_html_e( 'Lifetime', 'businora-ai-post-image-generator' ); ?></span>
								</div>
							<?php elseif ( $expires_at ) : ?>
								<div class="businora-license-meta__item" id="businora-license-expiry-row">
									<span class="businora-license-meta__label"><?php esc_html_e( 'Expires', 'businora-ai-post-image-generator' ); ?></span>
									<span class="businora-license-meta__value" id="businora-license-expiry"><?php echo esc_html( $expires_at ); ?></span>
								</div>
							<?php endif; ?>
						</div>
					</div>
				<?php else : ?>
					<div id="businora-onboarding-container" class="businora-settings-onboarding">
						<p class="businora-settings-desc">
							<?php esc_html_e( 'To start using Businora, please sign in or create a free account to instantly obtain and activate your license key.', 'businora-ai-post-image-generator' ); ?>
						</p>

						<div class="businora-mb-lg">
							<a href="<?php echo esc_url( $connect_url ); ?>" id="businora-connect-btn" class="businora-btn businora-btn--primary businora-btn--lg">
								<?php esc_html_e( 'Connect Account', 'businora-ai-post-image-generator' ); ?>
							</a>
						</div>

						<hr class="businora-divider">

						<div class="businora-manual-toggle-wrapper">
							<button type="button" class="businora-btn businora-btn--secondary businora-btn--lg businora-text-sm" id="businora-manual-key-toggle">
								<?php esc_html_e( 'Use manual license key', 'businora-ai-post-image-generator' ); ?>
							</button>
						</div>
					</div>

					<div id="businora-license-activate-form" class="businora-is-hidden businora-settings-activate-form">
						<p class="businora-settings-desc">
							<?php esc_html_e( 'Enter your license key to activate the plugin. You can find your license key in your purchase confirmation email.', 'businora-ai-post-image-generator' ); ?>
						</p>

						<div class="businora-field-group">
							<label for="businora-license-key-input" class="businora-field-label">
								<?php esc_html_e( 'License Key', 'businora-ai-post-image-generator' ); ?>
								<span class="businora-field-required" aria-hidden="true">*</span>
							</label>
							<div class="businora-input-with-action">
								<input
									type="password"
									id="businora-license-key-input"
									class="businora-input"
									placeholder="XXXXX-XXXXX-XXXXX-XXXXX-XXXXX"
									autocomplete="off"
								>
								<button
									type="button"
									class="businora-input-action-btn businora-input-toggle"
									id="businora-license-toggle"
									aria-label="<?php esc_attr_e( 'Toggle license key visibility', 'businora-ai-post-image-generator' ); ?>"
								>
									<svg class="icon-eye" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
									<svg class="icon-eye-off businora-is-hidden" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
								</button>
							</div>
						</div>

						<button
							type="button"
							class="businora-btn businora-btn--primary"
							id="businora-activate-btn"
							aria-label="<?php esc_attr_e( 'Activate license', 'businora-ai-post-image-generator' ); ?>"
						>
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
							<?php esc_html_e( 'Activate License', 'businora-ai-post-image-generator' ); ?>
						</button>
					</div>
				<?php endif; ?>

			</div><!-- .businora-card__body -->
		</div><!-- #businora-license-card -->

		<?php if ( 'pro' !== $license_plan || 'active' !== $license_status ) : ?>
		<!-- ── AI Provider Selection ─────────────────────────────────────── -->
		<div class="businora-card" id="businora-provider-card">
			<div class="businora-card__header">
				<h2 class="businora-card__title">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
					<?php esc_html_e( 'AI Provider & API Key', 'businora-ai-post-image-generator' ); ?>
				</h2>
			</div>

			<div class="businora-card__body">
				<p class="businora-settings-desc"><?php esc_html_e( 'Select your AI image provider and enter your API key. Your key is stored encrypted and never transmitted in plain text.', 'businora-ai-post-image-generator' ); ?></p>

				<?php
				$openai_analysis_saved = sanitize_text_field( (string) get_option( 'businora_openai_analysis_model', 'gpt-4o-mini' ) );
				$gemini_analysis_saved = sanitize_text_field( (string) get_option( 'businora_gemini_analysis_model', 'gemini-2.0-flash' ) );
				?>

				<!-- ── Provider Custom Dropdown ── -->
				<div class="businora-field-group businora-field-group--compact businora-mb-lg">
					<label class="businora-field-label">
						<?php esc_html_e( 'AI Provider', 'businora-ai-post-image-generator' ); ?>
					</label>
					<div class="bsn-provider-dropdown" id="bsn-user-provider-dropdown" data-selected="<?php echo esc_attr( $current_provider ); ?>">
						<button type="button" class="bsn-provider-dropdown__trigger" id="bsn-user-provider-trigger" aria-haspopup="listbox" aria-expanded="false">
							<span class="bsn-provider-dropdown__icon">
								<svg id="bsn-user-icon-openai" class="<?php echo esc_attr( 'gemini' === $current_provider ? 'businora-is-hidden' : '' ); ?>" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4l3 3"/></svg>
								<svg id="bsn-user-icon-gemini" class="<?php echo esc_attr( 'gemini' !== $current_provider ? 'businora-is-hidden' : '' ); ?>" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 22 8.5 22 15.5 12 22 2 15.5 2 8.5 12 2"/><line x1="12" y1="22" x2="12" y2="15.5"/><polyline points="22 8.5 12 15.5 2 8.5"/></svg>
							</span>
							<span class="bsn-provider-dropdown__label" id="bsn-user-provider-label">
								<?php echo 'gemini' === $current_provider ? esc_html__( 'Google Gemini', 'businora-ai-post-image-generator' ) : esc_html__( 'OpenAI (ChatGPT)', 'businora-ai-post-image-generator' ); ?>
							</span>
							<svg class="bsn-provider-dropdown__chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
						</button>
						<ul class="bsn-provider-dropdown__menu" role="listbox" id="bsn-user-provider-menu" aria-label="<?php esc_attr_e( 'Select AI Provider', 'businora-ai-post-image-generator' ); ?>">
							<li class="bsn-provider-dropdown__item <?php echo 'gemini' !== $current_provider ? 'bsn-provider-dropdown__item--selected' : ''; ?>"
								role="option" data-value="openai" aria-selected="<?php echo 'gemini' !== $current_provider ? 'true' : 'false'; ?>">
								<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4l3 3"/></svg>
								<?php esc_html_e( 'OpenAI (ChatGPT)', 'businora-ai-post-image-generator' ); ?>
								<svg class="<?php echo esc_attr( 'bsn-check' . ( 'gemini' !== $current_provider ? '' : ' businora-is-hidden' ) ); ?>" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
							</li>
							<li class="bsn-provider-dropdown__item <?php echo 'gemini' === $current_provider ? 'bsn-provider-dropdown__item--selected' : ''; ?>"
								role="option" data-value="gemini" aria-selected="<?php echo 'gemini' === $current_provider ? 'true' : 'false'; ?>">
								<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 22 8.5 22 15.5 12 22 2 15.5 2 8.5 12 2"/><line x1="12" y1="22" x2="12" y2="15.5"/><polyline points="22 8.5 12 15.5 2 8.5"/></svg>
								<?php esc_html_e( 'Google Gemini', 'businora-ai-post-image-generator' ); ?>
								<svg class="<?php echo esc_attr( 'bsn-check' . ( 'gemini' === $current_provider ? '' : ' businora-is-hidden' ) ); ?>" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
							</li>
						</ul>
					</div>
					<p class="businora-field-hint"><?php esc_html_e( 'Your own API key will be used with the selected provider.', 'businora-ai-post-image-generator' ); ?></p>
				</div>

				<!-- ── Model Selectors (2 columns) ── -->
				<div class="businora-settings-model-grid">
					<div class="businora-field-group businora-mb-0">
						<label for="businora-analysis-model-select" class="businora-field-label"><?php esc_html_e( 'Text Analysis Model', 'businora-ai-post-image-generator' ); ?></label>
						<select id="businora-analysis-model-select" class="businora-input"></select>
						<p class="businora-field-hint"><?php esc_html_e( 'Used for content analysis when using your own API key.', 'businora-ai-post-image-generator' ); ?></p>
					</div>
					<div class="businora-field-group businora-mb-0">
						<label for="businora-model-select" class="businora-field-label"><?php esc_html_e( 'Image Generation Model', 'businora-ai-post-image-generator' ); ?></label>
						<select id="businora-model-select" class="businora-input" aria-label="<?php esc_attr_e( 'Select AI model', 'businora-ai-post-image-generator' ); ?>"></select>
						<p class="businora-field-hint"><?php esc_html_e( 'Model used for generating images with your API key.', 'businora-ai-post-image-generator' ); ?></p>
					</div>
				</div>

				<div class="businora-field-group" id="businora-api-key-group">
					<label for="businora-api-key-input" class="businora-field-label" id="businora-api-key-label">
						<?php esc_html_e( 'API Key', 'businora-ai-post-image-generator' ); ?>
						<span class="businora-badge businora-badge--success" id="businora-api-key-saved"<?php echo $has_current_provider_key ? '' : ' hidden'; ?>><?php esc_html_e( 'Saved', 'businora-ai-post-image-generator' ); ?></span>
					</label>
					<input
						type="password"
						id="businora-api-key-input"
						class="businora-input"
						placeholder="<?php echo esc_attr( $has_current_provider_key ? '••••••••••••••••' : __( 'Paste your API key here', 'businora-ai-post-image-generator' ) ); ?>"
						autocomplete="off"
						spellcheck="false"
						aria-labelledby="businora-api-key-label"
						aria-describedby="businora-api-key-hint"
					>
					<p class="businora-field-hint" id="businora-api-key-hint">
						<?php esc_html_e( 'Your API key is encrypted before storage. Leave this field blank to keep the saved key.', 'businora-ai-post-image-generator' ); ?>
					</p>
					<p class="businora-key-status" id="businora-key-status" aria-live="polite"></p>
				</div>

				<div class="businora-btn-row">
					<button
						type="button"
						class="businora-btn businora-btn--primary"
						id="businora-api-key-save"
						aria-label="<?php esc_attr_e( 'Save API key', 'businora-ai-post-image-generator' ); ?>"
					>
						<?php esc_html_e( 'Save API Key', 'businora-ai-post-image-generator' ); ?>
					</button>
					<button
						type="button"
						class="businora-btn businora-btn--secondary"
						id="businora-api-key-remove"
						<?php echo $has_current_provider_key ? '' : 'hidden'; ?>
					>
						<?php esc_html_e( 'Remove Saved Key', 'businora-ai-post-image-generator' ); ?>
					</button>
				</div>

			</div>
		</div><!-- #businora-provider-card -->
		<?php endif; ?>



	</div><!-- .businora-page-content -->

</div><!-- .businora-wrap -->
