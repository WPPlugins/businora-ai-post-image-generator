<?php
/**
 * View: Account & Billing Page
 *
 * @package Businora\ImageGenerator\Admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$user_name    = get_option( 'businora_user_name', '' );
$user_email   = get_option( 'businora_user_email', '' );
$plan         = strtolower( (string) get_option( 'businora_subscription_plan', 'free' ) );
$usage_count  = (int) get_option( 'businora_usage_count', 0 );
$usage_limit  = (int) get_option( 'businora_usage_limit', 0 );
$jwt_token    = get_option( 'businora_jwt_token', '' );
$is_logged_in = ! empty( $jwt_token );

if ( $is_logged_in ) {
	$last_sync = (int) get_option( 'businora_last_sync_time', 0 );
	if ( ( time() - $last_sync ) > 60 ) {
		$client   = new \Businora\ImageGenerator\API\ServerClient();
		$sync_res = $client->request( 'GET', '/account/sync', [], true );
		if ( ! is_wp_error( $sync_res ) && ! empty( $sync_res['data'] ) ) {
			$s_data = $sync_res['data'];
			$s_user = $s_data['user'] ?? [];
			$s_sub  = $s_data['subscription'] ?? [];

			if ( ! empty( $s_user['name'] ) ) {
				update_option( 'businora_user_name', sanitize_text_field( $s_user['name'] ), false );
				$user_name = $s_user['name'];
			}
			if ( ! empty( $s_user['email'] ) ) {
				update_option( 'businora_user_email', sanitize_email( $s_user['email'] ), false );
				$user_email = $s_user['email'];
			}
			if ( isset( $s_sub['plan'] ) ) {
				$plan = strtolower( (string) $s_sub['plan'] );
				update_option( 'businora_subscription_plan', $plan, false );
			}
			if ( isset( $s_sub['usage_count'] ) ) {
				$usage_count = (int) $s_sub['usage_count'];
				update_option( 'businora_usage_count', $usage_count, false );
			}
			if ( isset( $s_sub['usage_limit'] ) ) {
				$usage_limit = (int) $s_sub['usage_limit'];
				update_option( 'businora_usage_limit', $usage_limit, false );
			}
			if ( array_key_exists( 'managed_trial_eligible', $s_sub ) ) {
				update_option( 'businora_managed_trial_eligible', ! empty( $s_sub['managed_trial_eligible'] ) ? '1' : '0', false );
			}
			update_option( 'businora_last_sync_time', time(), false );
		}
	}
}

$license_manager = new \Businora\ImageGenerator\License\LicenseManager();

$license_status  = $license_manager->get_local_status();

$status_labels = [
	'active'    => __( 'Active', 'businora-ai-post-image-generator' ),
	'inactive'  => __( 'Inactive', 'businora-ai-post-image-generator' ),
	'expired'   => __( 'Expired', 'businora-ai-post-image-generator' ),
	'suspended' => __( 'Suspended', 'businora-ai-post-image-generator' ),
];

$badge_classes = [
	'active'    => 'success',
	'inactive'  => 'muted',
	'expired'   => 'error',
	'suspended' => 'error',
];

$badge_class  = $badge_classes[ $license_status ] ?? 'muted';
$status_label = $status_labels[ $license_status ] ?? $license_status;
?>
<div class="businora-wrap" id="businora-account-page">

	<div class="businora-page-header">
		<div class="businora-page-header__title">
			<h1><?php esc_html_e( 'Businora', 'businora-ai-post-image-generator' ); ?></h1>
			<span class="businora-version-badge">v<?php echo esc_html( BUSINORA_VERSION ); ?></span>
		</div>
		<div class="businora-page-header__status">
			<span class="businora-badge businora-badge--<?php echo esc_attr( $badge_class ); ?>" id="businora-license-status-badge">
				<span class="businora-status-dot businora-status-dot--<?php echo esc_attr( $license_status ); ?>"></span>
				<span><?php echo esc_html( $status_label ); ?></span>
			</span>
		</div>
	</div>

	<nav class="businora-subnav" role="navigation" aria-label="<?php esc_attr_e( 'Plugin navigation', 'businora-ai-post-image-generator' ); ?>">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-dashboard' ) ); ?>" class="businora-subnav__link"><?php esc_html_e( 'Dashboard', 'businora-ai-post-image-generator' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-history' ) ); ?>" class="businora-subnav__link"><?php esc_html_e( 'History', 'businora-ai-post-image-generator' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-brand-kit' ) ); ?>" class="businora-subnav__link"><?php esc_html_e( 'Brand Kit', 'businora-ai-post-image-generator' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-settings' ) ); ?>" class="businora-subnav__link"><?php esc_html_e( 'Settings', 'businora-ai-post-image-generator' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-account' ) ); ?>" class="businora-subnav__link businora-subnav__link--active"><?php esc_html_e( 'Account & Billing', 'businora-ai-post-image-generator' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-support' ) ); ?>" class="businora-subnav__link"><?php esc_html_e( 'Help & Support', 'businora-ai-post-image-generator' ); ?></a>
	</nav>

	<div class="businora-page-content">

		<?php if ( ! $is_logged_in ) : ?>
			<!-- ── AUTHENTICATION INTERFACE (LOGGED OUT) ── -->
			<div class="businora-auth-container">
				<div class="businora-card businora-auth-card">
					<div class="businora-auth-header">
						<h2 class="businora-auth-header__title"><?php esc_html_e( 'Manage Subscription', 'businora-ai-post-image-generator' ); ?></h2>
						<p class="businora-auth-header__desc"><?php esc_html_e( 'Connect your account to access pricing plans, generate images, and track usage logs.', 'businora-ai-post-image-generator' ); ?></p>
					</div>

					<div class="businora-auth-tabs">
						<button type="button" class="businora-auth-tab businora-auth-tab--active" data-target="login"><?php esc_html_e( 'Login', 'businora-ai-post-image-generator' ); ?></button>
						<button type="button" class="businora-auth-tab" data-target="register"><?php esc_html_e( 'Register', 'businora-ai-post-image-generator' ); ?></button>
					</div>

					<!-- Form 1: Login -->
					<form id="businora-auth-login-form" class="businora-auth-form">
						<div class="businora-field-group">
							<label class="businora-field-label" for="login-email">
								<?php esc_html_e( 'Email Address', 'businora-ai-post-image-generator' ); ?>
								<span class="businora-field-required">*</span>
							</label>
							<input type="email" id="login-email" name="email" class="businora-input" placeholder="you@example.com" required>
						</div>

						<div class="businora-field-group">
							<label class="businora-field-label" for="login-password">
								<?php esc_html_e( 'Password', 'businora-ai-post-image-generator' ); ?>
								<span class="businora-field-required">*</span>
							</label>
							<div class="businora-input-with-action">
								<input type="password" id="login-password" name="password" class="businora-input" required>
								<button
									type="button"
									class="businora-input-toggle businora-password-toggle-visibility"
									data-target="login-password"
									aria-label="<?php esc_attr_e( 'Toggle password visibility', 'businora-ai-post-image-generator' ); ?>"
								>
									<svg class="icon-eye" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
									<svg class="icon-eye-off businora-is-hidden" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
								</button>
							</div>
						</div>

						<div class="businora-btn-row">
							<button type="submit" class="businora-btn businora-btn--primary">
								<?php esc_html_e( 'Sign In', 'businora-ai-post-image-generator' ); ?>
							</button>
							<button type="button" class="businora-btn businora-btn--secondary btn-forgot-password-toggle">
								<?php esc_html_e( 'Forgot Password?', 'businora-ai-post-image-generator' ); ?>
							</button>
						</div>
					</form>

					<!-- Form 2: Register -->
					<form id="businora-auth-register-form" class="businora-auth-form businora-is-hidden">
						<!-- Registration details (Step 1) -->
						<div id="businora-register-fields-wrapper">
							<div class="businora-field-group">
								<label class="businora-field-label" for="register-name">
									<?php esc_html_e( 'Full Name', 'businora-ai-post-image-generator' ); ?>
									<span class="businora-field-required">*</span>
								</label>
								<input type="text" id="register-name" name="name" class="businora-input" placeholder="John Doe" required>
							</div>

							<div class="businora-field-group">
								<label class="businora-field-label" for="register-email">
									<?php esc_html_e( 'Email Address', 'businora-ai-post-image-generator' ); ?>
									<span class="businora-field-required">*</span>
								</label>
								<input type="email" id="register-email" name="email" class="businora-input" placeholder="you@example.com" required>
							</div>

							<div class="businora-field-group">
								<label class="businora-field-label" for="register-password">
									<?php esc_html_e( 'Password', 'businora-ai-post-image-generator' ); ?>
									<span class="businora-field-required">*</span>
								</label>
								<div class="businora-input-with-action">
									<input type="password" id="register-password" name="password" class="businora-input" placeholder="Minimum 8 characters" required minlength="8">
									<button
										type="button"
										class="businora-input-toggle businora-password-toggle-visibility"
										data-target="register-password"
										aria-label="<?php esc_attr_e( 'Toggle password visibility', 'businora-ai-post-image-generator' ); ?>"
									>
										<svg class="icon-eye" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
										<svg class="icon-eye-off businora-is-hidden" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
									</button>
								</div>
							</div>

							<div class="businora-btn-row">
								<button type="submit" class="businora-btn businora-btn--primary">
									<?php esc_html_e( 'Create Account', 'businora-ai-post-image-generator' ); ?>
								</button>
							</div>
						</div>

						<!-- Verification OTP (Step 2) -->
						<div id="businora-register-otp-wrapper" class="businora-is-hidden">
							<div class="businora-field-group">
								<label class="businora-field-label" for="register-otp">
									<?php esc_html_e( 'Enter Verification Code', 'businora-ai-post-image-generator' ); ?>
									<span class="businora-field-required">*</span>
								</label>
								<input type="text" id="register-otp" name="otp" class="businora-input" placeholder="6-digit code" maxlength="6">
								<span class="businora-field-hint"><?php esc_html_e( 'We sent a verification code to your email.', 'businora-ai-post-image-generator' ); ?></span>
							</div>

							<div class="businora-btn-row">
								<button type="submit" id="businora-register-verify-btn" class="businora-btn businora-btn--primary">
									<?php esc_html_e( 'Verify & Complete', 'businora-ai-post-image-generator' ); ?>
								</button>
								<button type="button" id="businora-register-resend-btn" class="businora-btn businora-btn--secondary">
									<?php esc_html_e( 'Resend Code', 'businora-ai-post-image-generator' ); ?>
								</button>
								<button type="button" id="businora-register-cancel-otp-btn" class="businora-btn businora-btn--secondary">
									<?php esc_html_e( 'Change Details', 'businora-ai-post-image-generator' ); ?>
								</button>
							</div>
						</div>
					</form>

					<!-- Form 3: Forgot Password -->
					<form id="businora-auth-forgot-form" class="businora-auth-form businora-is-hidden">
						<!-- Step 1: Request Reset Code -->
						<div id="businora-forgot-step-1">
							<div class="businora-field-group">
								<label class="businora-field-label" for="forgot-email">
									<?php esc_html_e( 'Email Address', 'businora-ai-post-image-generator' ); ?>
									<span class="businora-field-required">*</span>
								</label>
								<input type="email" id="forgot-email" name="email" class="businora-input" placeholder="you@example.com" required>
							</div>
							<p class="businora-field-hint businora-mt-xs">
								<?php esc_html_e( 'Enter your account email and we will send you a 6-digit verification code.', 'businora-ai-post-image-generator' ); ?>
							</p>
						</div>

						<!-- Step 2: Enter OTP + New Password -->
						<div id="businora-forgot-step-2" class="businora-is-hidden">
							<div class="businora-notice businora-notice--info businora-is-hidden businora-mb-md" id="businora-forgot-email-sent-notice">
								<p>
									<?php
									printf(
										/* translators: %s: recipient email address */
										esc_html__( 'We sent a verification code to %s.', 'businora-ai-post-image-generator' ),
										'<strong id="businora-forgot-sent-email"></strong>'
									);
									?>
								</p>
							</div>

							<div class="businora-field-group">
								<label class="businora-field-label" for="forgot-otp">
									<?php esc_html_e( 'Verification Code', 'businora-ai-post-image-generator' ); ?>
									<span class="businora-field-required">*</span>
								</label>
								<input type="text" id="forgot-otp" name="otp" class="businora-input" placeholder="6-digit code" maxlength="6">
								<span class="businora-field-hint"><?php esc_html_e( 'Check your inbox (and spam folder) for the 6-digit code.', 'businora-ai-post-image-generator' ); ?></span>
							</div>

							<div class="businora-field-group">
								<label class="businora-field-label" for="forgot-new-password">
									<?php esc_html_e( 'New Password', 'businora-ai-post-image-generator' ); ?>
									<span class="businora-field-required">*</span>
								</label>
								<div class="businora-input-with-action">
									<input type="password" id="forgot-new-password" name="new_password" class="businora-input" placeholder="Minimum 8 characters" minlength="8">
									<button
										type="button"
										class="businora-input-toggle businora-password-toggle-visibility"
										data-target="forgot-new-password"
										aria-label="<?php esc_attr_e( 'Toggle password visibility', 'businora-ai-post-image-generator' ); ?>"
									>
										<svg class="icon-eye" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
										<svg class="icon-eye-off businora-is-hidden" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
									</button>
								</div>
							</div>
						</div>

						<div class="businora-btn-row">
							<!-- Step 1 submit button -->
							<button type="submit" id="businora-forgot-submit-btn" class="businora-btn businora-btn--primary">
								<?php esc_html_e( 'Send Reset Code', 'businora-ai-post-image-generator' ); ?>
							</button>
							<!-- Step 2 submit button -->
							<button type="button" id="businora-forgot-verify-btn" class="businora-btn businora-btn--primary businora-is-hidden">
								<?php esc_html_e( 'Reset Password', 'businora-ai-post-image-generator' ); ?>
							</button>
							<!-- Step 2 only: go back to email input -->
							<button type="button" id="businora-forgot-cancel-btn" class="businora-btn businora-btn--secondary businora-is-hidden">
								<?php esc_html_e( '← Back', 'businora-ai-post-image-generator' ); ?>
							</button>
							<!-- Step 1 only: return to login -->
							<button type="button" id="businora-forgot-to-login-btn" class="businora-btn businora-btn--secondary btn-back-to-login">
								<?php esc_html_e( 'Back to Login', 'businora-ai-post-image-generator' ); ?>
							</button>
						</div>
					</form>

				</div>
			</div>
		<?php else : ?>
			<!-- ── DASHBOARD VIEW (LOGGED IN) ── -->
			<div class="businora-profile-container">
				<div class="businora-grid">

					<!-- Left Col: Profile Details -->
					<div class="businora-grid__col businora-grid__col--1-3">
						<div class="businora-card">
							<div class="businora-card__header">
								<h2 class="businora-card__title">
									<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
									<?php esc_html_e( 'Account Profile', 'businora-ai-post-image-generator' ); ?>
								</h2>
							</div>
							<div class="businora-card__body">
								<div class="businora-profile-detail">
									<span class="businora-profile-detail__label"><?php esc_html_e( 'Name', 'businora-ai-post-image-generator' ); ?></span>
									<span class="businora-profile-detail__value"><?php echo esc_html( $user_name ); ?></span>
								</div>

								<div class="businora-profile-detail">
									<span class="businora-profile-detail__label"><?php esc_html_e( 'Email', 'businora-ai-post-image-generator' ); ?></span>
									<span class="businora-profile-detail__value"><?php echo esc_html( $user_email ); ?></span>
								</div>

								<div class="businora-profile-detail">
									<span class="businora-profile-detail__label"><?php esc_html_e( 'Token Status', 'businora-ai-post-image-generator' ); ?></span>
									<span class="businora-profile-detail__value businora-text-muted">
										<?php esc_html_e( 'Connected via JWT key', 'businora-ai-post-image-generator' ); ?>
									</span>
								</div>

								<div class="businora-mt-xl">
									<button type="button" id="businora-account-logout-btn" class="businora-btn businora-btn--danger businora-btn--full">
										<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
										<?php esc_html_e( 'Sign Out', 'businora-ai-post-image-generator' ); ?>
									</button>
								</div>
							</div>
						</div>
					</div>

					<!-- Right Col: Subscription State & Actions -->
					<div class="businora-grid__col businora-grid__col--2-3">
						<div class="businora-card">
							<div class="businora-card__header">
								<h2 class="businora-card__title">
									<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
									<?php esc_html_e( 'Subscription & Billing', 'businora-ai-post-image-generator' ); ?>
								</h2>
								<span class="businora-badge businora-badge--<?php echo 'pro' === $plan ? 'success' : 'info'; ?>">
									<?php echo esc_html( strtoupper( $plan ) ); ?>
								</span>
							</div>

							<div class="businora-card__body">

								<!-- Progress stats -->
								<div class="businora-usage-card">
									<div class="businora-usage-card__header">
										<span class="businora-usage-card__title"><?php esc_html_e( 'Monthly Usage Counter', 'businora-ai-post-image-generator' ); ?></span>
										<span class="businora-usage-card__count">
											<?php if ( $usage_limit <= 0 ) : ?>
												<?php esc_html_e( 'Unlimited Generations', 'businora-ai-post-image-generator' ); ?>
											<?php else : ?>
												<?php echo esc_html( sprintf( '%d / %d %s', $usage_count, $usage_limit, __( 'images generated', 'businora-ai-post-image-generator' ) ) ); ?>
											<?php endif; ?>
										</span>
									</div>

									<?php
									$percent = 100;
									if ( $usage_limit <= 0 ) {
										$percent = 100;
									} elseif ( $usage_limit > 0 ) {
										$percent = min( 100, max( 0, round( ( $usage_count / $usage_limit ) * 100 ) ) );
									}
									?>
									<div class="businora-usage-card__bar-track">
										<?php // Width is applied from data-businora-progress by businora-dashboard.js (no inline styles). ?>
										<div class="businora-usage-card__bar-fill" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $percent ); ?>" data-businora-progress="<?php echo esc_attr( (string) $percent ); ?>"></div>
									</div>

									<p class="businora-usage-card__hint">
										<?php if ( 'pro' === $plan ) : ?>
											<?php esc_html_e( 'You are on the Pro Plan (200 images/mo with our high-speed managed server key).', 'businora-ai-post-image-generator' ); ?>
										<?php else : ?>
											<?php
											esc_html_e( 'Your Free plan includes unlimited image generations using your own API key. Free-trial eligibility is verified securely by your Businora account.', 'businora-ai-post-image-generator' );
											?>
										<?php endif; ?>
									</p>
								</div>

								<!-- Pricing Plans Grid -->
								<div class="businora-pricing-plans-section businora-mt-xl">
									<h3 class="businora-pricing-title businora-mb-md"><?php esc_html_e( 'Choose Your Plan', 'businora-ai-post-image-generator' ); ?></h3>
									<div class="businora-pricing-grid">
										
										<!-- 1. Free Plan Card -->
										<div class="businora-pricing-card<?php echo 'free' === $plan ? ' businora-pricing-card--active' : ''; ?>">
											<div class="businora-pricing-card__header">
												<h4 class="businora-pricing-card__name"><?php esc_html_e( 'Free Plan', 'businora-ai-post-image-generator' ); ?></h4>
												<p class="businora-pricing-card__desc"><?php esc_html_e( 'For starters & casual bloggers.', 'businora-ai-post-image-generator' ); ?></p>
											</div>
											<div class="businora-pricing-card__price-box">
												<span class="businora-pricing-card__price">$0</span>
												<span class="businora-pricing-card__period"><?php esc_html_e( '/ month', 'businora-ai-post-image-generator' ); ?></span>
											</div>
											<ul class="businora-pricing-card__features">
												<li>
													<svg class="icon-check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
													<span><?php esc_html_e( '3 Free Trial Images', 'businora-ai-post-image-generator' ); ?> (<?php esc_html_e( 'no key needed', 'businora-ai-post-image-generator' ); ?>)</span>
												</li>
												<li>
													<svg class="icon-check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
													<span><?php esc_html_e( 'Unlimited image generations', 'businora-ai-post-image-generator' ); ?> (<?php esc_html_e( 'with your own API key', 'businora-ai-post-image-generator' ); ?>)</span>
												</li>
												<li>
													<svg class="icon-check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
													<span><?php esc_html_e( 'Full Access to All Settings', 'businora-ai-post-image-generator' ); ?></span>
												</li>
												<li>
													<svg class="icon-check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
													<span><?php esc_html_e( 'One-Click Image Generation', 'businora-ai-post-image-generator' ); ?></span>
												</li>
												<li>
													<svg class="icon-check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
													<span><?php esc_html_e( 'Featured & Inline Image Generation', 'businora-ai-post-image-generator' ); ?></span>
												</li>
												<li>
													<svg class="icon-check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
													<span><?php esc_html_e( 'Community Support', 'businora-ai-post-image-generator' ); ?></span>
												</li>
											</ul>
											<div class="businora-pricing-card__action">
												<?php if ( 'free' === $plan ) : ?>
													<button type="button" class="businora-btn businora-btn--active-plan businora-btn--full" disabled>
														<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true" class="businora-icon-gap"><polyline points="20 6 9 17 4 12"/></svg>
														<span><?php esc_html_e( 'Current Plan', 'businora-ai-post-image-generator' ); ?></span>
													</button>
												<?php else : ?>
													<button type="button" id="businora-account-downgrade-btn" class="businora-btn businora-btn--secondary businora-btn--full">
														<?php esc_html_e( 'Downgrade to Free', 'businora-ai-post-image-generator' ); ?>
													</button>
												<?php endif; ?>
											</div>
										</div>

										<!-- Pro Plan Card -->
										<div class="businora-pricing-card businora-pricing-card--pro<?php echo 'pro' === $plan ? ' businora-pricing-card--active' : ''; ?>">
											<span class="businora-pricing-card__badge"><?php esc_html_e( 'Hands-Free', 'businora-ai-post-image-generator' ); ?></span>
											<div class="businora-pricing-card__header">
												<h4 class="businora-pricing-card__name"><?php esc_html_e( 'Pro Plan', 'businora-ai-post-image-generator' ); ?></h4>
												<p class="businora-pricing-card__desc"><?php esc_html_e( 'Zero setup. No API keys needed.', 'businora-ai-post-image-generator' ); ?></p>
											</div>
											<div class="businora-pricing-card__price-box">
												<span class="businora-pricing-card__price">$18</span>
												<span class="businora-pricing-card__period"><?php esc_html_e( '/ month', 'businora-ai-post-image-generator' ); ?></span>
											</div>
											<ul class="businora-pricing-card__features">
												<li>
													<svg class="icon-check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
													<span><?php esc_html_e( '200 Managed Generations / month', 'businora-ai-post-image-generator' ); ?></span>
												</li>
												<li>
													<svg class="icon-check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
													<span><?php esc_html_e( 'No API keys required', 'businora-ai-post-image-generator' ); ?> (<?php esc_html_e( '100% plug & play', 'businora-ai-post-image-generator' ); ?>)</span>
												</li>
												<li>
													<svg class="icon-check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
													<span><?php esc_html_e( 'Full Access to All Settings', 'businora-ai-post-image-generator' ); ?></span>
												</li>
												<li>
													<svg class="icon-check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
													<span><?php esc_html_e( 'One-Click Image Generation', 'businora-ai-post-image-generator' ); ?></span>
												</li>
												<li>
													<svg class="icon-check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
													<span><?php esc_html_e( 'Featured & Inline Image Generation', 'businora-ai-post-image-generator' ); ?></span>
												</li>
												<li>
													<svg class="icon-check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
													<span><?php esc_html_e( 'Premium Support', 'businora-ai-post-image-generator' ); ?></span>
												</li>
											</ul>
											<div class="businora-pricing-card__action">
												<?php if ( 'pro' === $plan ) : ?>
													<button type="button" class="businora-btn businora-btn--active-plan businora-btn--full businora-mb-sm" disabled>
														<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true" class="businora-icon-gap"><polyline points="20 6 9 17 4 12"/></svg>
														<span><?php esc_html_e( 'Current Plan', 'businora-ai-post-image-generator' ); ?></span>
													</button>
													<button type="button" class="businora-btn businora-btn--secondary businora-btn--full businora-billing-portal-btn">
														<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="businora-icon-gap--xs businora-align-middle"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14L21 3"/></svg>
														<span class="businora-align-middle"><?php esc_html_e( 'Manage Billing', 'businora-ai-post-image-generator' ); ?></span>
													</button>
												<?php else : ?>
													<button type="button" class="businora-btn businora-btn--primary businora-btn--full btn-upgrade-tier" data-plan="pro" id="businora-account-upgrade-btn">
														<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2v20M17 5l-5-5-5 5"/></svg>
														<?php esc_html_e( 'Upgrade to Pro', 'businora-ai-post-image-generator' ); ?>
													</button>
												<?php endif; ?>
											</div>
										</div>

									</div>
								</div>

								<!-- Invoices billing listing -->
								<div class="businora-invoices-section businora-mt-xl">
									<h3 class="businora-invoices-title businora-mb-md"><?php esc_html_e( 'Billing Logs', 'businora-ai-post-image-generator' ); ?></h3>
									<div class="businora-table-card">
										<div class="businora-table-header">
											<div class="businora-table-head-cell businora-flex-2"><?php esc_html_e( 'Description', 'businora-ai-post-image-generator' ); ?></div>
											<div class="businora-table-head-cell businora-flex-1-5"><?php esc_html_e( 'Billing Cycle', 'businora-ai-post-image-generator' ); ?></div>
											<div class="businora-table-head-cell businora-flex-1 businora-align-end"><?php esc_html_e( 'Status', 'businora-ai-post-image-generator' ); ?></div>
										</div>
										<div class="businora-table-body">
											<div class="businora-table-row">
												<div class="businora-table-cell businora-flex-2 businora-font-semibold">
													<?php echo esc_html( sprintf( '%s — %s', __( 'Businora Server', 'businora-ai-post-image-generator' ), ucfirst( $plan ) ) ); ?>
												</div>
												<div class="businora-table-cell businora-flex-1-5 businora-text-secondary">
													<?php
													if ( 'pro' === $plan ) {
														echo esc_html__( 'Monthly Pro ($18/mo)', 'businora-ai-post-image-generator' );
													} else {
														echo esc_html__( 'Free Plan ($0/mo)', 'businora-ai-post-image-generator' );
													}
													?>
												</div>
												<div class="businora-table-cell businora-flex-1 businora-align-end">
													<span class="businora-badge businora-badge--success"><?php esc_html_e( 'Active', 'businora-ai-post-image-generator' ); ?></span>
												</div>
											</div>
										</div>
									</div>
								</div>

							</div>
						</div>
					</div>
				</div>
			</div>
		<?php endif; ?>

	</div>

</div>
