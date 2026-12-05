<?php
/**
 * Dashboard page view.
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
?>
<?php
$businora_license_manager = new Businora\ImageGenerator\License\LicenseManager();
$businora_license_status  = $businora_license_manager->get_local_status();

$businora_status_labels = [
	'active'    => __( 'Active', 'businora-ai-post-image-generator' ),
	'inactive'  => __( 'Inactive', 'businora-ai-post-image-generator' ),
	'expired'   => __( 'Expired', 'businora-ai-post-image-generator' ),
	'suspended' => __( 'Suspended', 'businora-ai-post-image-generator' ),
];

$businora_badge_classes = [
	'active'    => 'success',
	'inactive'  => 'muted',
	'expired'   => 'error',
	'suspended' => 'error',
];

$badge_class  = $businora_badge_classes[ $businora_license_status ] ?? 'muted';
$status_label = $businora_status_labels[ $businora_license_status ] ?? $businora_license_status;
?>
<div class="businora-wrap" id="businora-dashboard">

	<?php
		$has_active_license = ( 'active' === $businora_license_status );
		// Trial eligibility is enforced by the Businora server, never this site.
		$show_setup_notice = ! $has_active_license;

		if ( $show_setup_notice ) :
			?>
			<div class="businora-notice businora-notice--info" id="businora-setup-notice">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
				<p>
					<?php
					if ( ! $has_active_license ) {
						printf(
							wp_kses(
								/* translators: %s: Link to Settings page */
								__( 'Welcome! To get started, <a href="%s">activate your license key</a>.', 'businora-ai-post-image-generator' ),
								[ 'a' => [ 'href' => [] ] ]
							),
							esc_url( admin_url( 'admin.php?page=businora-settings' ) )
						);
					}
					?>
				</p>
			</div>
		<?php else : ?>
			<?php
			/*
			 * Keep account notices in the same dashboard location as the
			 * license-activation message. This renderer outputs a Free-trial or
			 * Pro-limit notice only when one applies.
			 */
			\Businora\ImageGenerator\Admin\Admin::maybe_render_limit_warning();
			?>
		<?php endif; ?>
	
	<div class="businora-page-header">
		<div class="businora-page-header__title">
			<h1><?php esc_html_e( 'Businora', 'businora-ai-post-image-generator' ); ?></h1>
			<span class="businora-version-badge">v<?php echo esc_html( BUSINORA_VERSION ); ?></span>
		</div>
		<div class="businora-page-header__status">
			<span class="businora-badge businora-badge--<?php echo esc_attr( $badge_class ); ?>" id="businora-license-status-badge">
				<span class="businora-status-dot businora-status-dot--<?php echo esc_attr( $businora_license_status ); ?>"></span>
				<span><?php echo esc_html( $status_label ); ?></span>
			</span>
		</div>
	</div>

	<nav class="businora-subnav" role="navigation" aria-label="<?php esc_attr_e( 'Plugin navigation', 'businora-ai-post-image-generator' ); ?>">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-dashboard' ) ); ?>" class="businora-subnav__link businora-subnav__link--active">
			<?php esc_html_e( 'Dashboard', 'businora-ai-post-image-generator' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-history' ) ); ?>" class="businora-subnav__link">
			<?php esc_html_e( 'History', 'businora-ai-post-image-generator' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-brand-kit' ) ); ?>" class="businora-subnav__link">
			<?php esc_html_e( 'Brand Kit', 'businora-ai-post-image-generator' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-settings' ) ); ?>" class="businora-subnav__link">
			<?php esc_html_e( 'Settings', 'businora-ai-post-image-generator' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-account' ) ); ?>" class="businora-subnav__link">
			<?php esc_html_e( 'Account & Billing', 'businora-ai-post-image-generator' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-support' ) ); ?>" class="businora-subnav__link">
			<?php esc_html_e( 'Help & Support', 'businora-ai-post-image-generator' ); ?>
		</a>
	</nav>

	<div class="businora-page-content">

		<div class="businora-stat-grid" id="businora-stat-grid">
			<div class="businora-stat-card businora-skeleton" aria-busy="true">
				<div class="businora-stat-card__icon businora-stat-card__icon--purple">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/></svg>
				</div>
				<div class="businora-stat-card__body">
					<div class="businora-stat-card__label"><?php esc_html_e( 'Total Generated', 'businora-ai-post-image-generator' ); ?></div>
					<div class="businora-stat-card__value" id="stat-total">—</div>
					<div class="businora-stat-card__sub" id="stat-total-sub"></div>
				</div>
			</div>

			<div class="businora-stat-card businora-skeleton" aria-busy="true">
				<div class="businora-stat-card__icon businora-stat-card__icon--green">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
				</div>
				<div class="businora-stat-card__body">
					<div class="businora-stat-card__label"><?php esc_html_e( 'Featured Images', 'businora-ai-post-image-generator' ); ?></div>
					<div class="businora-stat-card__value" id="stat-featured">—</div>
					<div class="businora-stat-card__sub" id="stat-featured-sub"></div>
				</div>
			</div>

			<div class="businora-stat-card businora-skeleton" aria-busy="true">
				<div class="businora-stat-card__icon businora-stat-card__icon--blue">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h7"/></svg>
				</div>
				<div class="businora-stat-card__body">
					<div class="businora-stat-card__label"><?php esc_html_e( 'Inline Images', 'businora-ai-post-image-generator' ); ?></div>
					<div class="businora-stat-card__value" id="stat-inline">—</div>
					<div class="businora-stat-card__sub" id="stat-inline-sub"></div>
				</div>
			</div>

		</div>

		<!-- Generator Launch Block -->
		<div class="businora-card businora-generator-launch-card">
			<h2 class="businora-generator-launch-card__title"><?php esc_html_e( 'Generate Images for WordPress Post', 'businora-ai-post-image-generator' ); ?></h2>
			<p class="businora-generator-launch-card__desc">
				<?php esc_html_e( 'Select an existing WordPress post. Our engine will automatically analyze the content, extract high-converting image concepts, generate previews, and insert them directly.', 'businora-ai-post-image-generator' ); ?>
			</p>
			<button type="button" class="businora-btn businora-btn--white businora-generator-launch-card__btn" id="businora-launch-generator-btn">
				<svg class="businora-btn__icon businora-icon-gap--sm businora-align-middle" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 4V2M15 16v-2M8 9H6M20 9h-2M9 11l-6 6v3h3l6-6M19 5l-3 3M19 13l-3-3"/></svg>
				<?php esc_html_e( 'Generate Images', 'businora-ai-post-image-generator' ); ?>
			</button>
		</div>

		<!-- Generator Modal Container -->
		<div id="businora-generator-modal" class="businora-modal-overlay businora-is-hidden">
			<div class="businora-modal-container">
				<div class="businora-modal-header">
					<h3 class="businora-modal-title"><?php esc_html_e( 'Blog Image Generator', 'businora-ai-post-image-generator' ); ?></h3>
					<button type="button" class="businora-modal-close" aria-label="Close">&times;</button>
				</div>
				<div class="businora-modal-body">
					<!-- Step 1: Content Source Selection -->
					<div id="businora-generator-step-1" class="businora-generator-step">
						<?php
						$license_status = get_option( 'businora_license_status', 'inactive' );
						if ( 'active' !== $license_status ) :
							?>
							<div class="businora-activation-prompt-box">
								<div class="businora-activation-prompt-icon">
									<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10zM12 8v4M12 16h.01"/></svg>
								</div>
								<h4 class="businora-activation-prompt-title"><?php esc_html_e( 'Account Activation Required', 'businora-ai-post-image-generator' ); ?></h4>
								<p class="businora-activation-prompt-desc">
									<?php esc_html_e( 'To use the AI Image Generator, link your site and activate your free account. You can use your own OpenAI or Google Gemini API key for unlimited image generation.', 'businora-ai-post-image-generator' ); ?>
								</p>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-account' ) ); ?>" class="businora-btn businora-btn--primary">
									<?php esc_html_e( 'Go to Account & Billing', 'businora-ai-post-image-generator' ); ?>
								</a>
							</div>
						<?php else : ?>
							<div class="businora-field-group">
								<label for="businora-generator-post-search" class="businora-field-label"><?php esc_html_e( 'Select Post to Analyze:', 'businora-ai-post-image-generator' ); ?></label>
								<div class="businora-search-wrapper">
									<input
										type="text"
										id="businora-generator-post-search"
										class="businora-input"
										placeholder="<?php esc_attr_e( 'Search posts by title...', 'businora-ai-post-image-generator' ); ?>"
										autocomplete="off"
									>
									<input type="hidden" id="businora-generator-post-select" value="">
									<div id="businora-post-search-results" class="businora-search-results-list businora-is-hidden"></div>
								</div>
							</div>

							<div class="businora-btn-row businora-mt-lg">
								<button type="button" class="businora-btn businora-btn--primary" id="businora-generator-analyze-btn">
									<?php esc_html_e( 'Analyze Content', 'businora-ai-post-image-generator' ); ?>
								</button>
							</div>
						<?php endif; ?>
					</div>

					<!-- Step 2: Concept Review & Title Customization -->
					<div id="businora-generator-step-2" class="businora-generator-step businora-is-hidden">
						<div id="businora-concepts-form">
							<!-- Populated via Javascript -->
						</div>

						<div class="businora-style-prompt-field">
							<label for="businora-style-prompt" class="businora-field-label">
								<?php esc_html_e( 'Additional Instructions', 'businora-ai-post-image-generator' ); ?>
								<span class="businora-field-optional"><?php esc_html_e( '(Optional)', 'businora-ai-post-image-generator' ); ?></span>
							</label>
							<textarea
								id="businora-style-prompt"
								class="businora-input businora-style-prompt-textarea"
								rows="3"
								placeholder="<?php esc_attr_e( 'e.g. Use warm tones, flat illustration style, avoid people.', 'businora-ai-post-image-generator' ); ?>"
							></textarea>
							<p class="businora-field-hint"><?php esc_html_e( 'These instructions will be considered when generating all images in this batch.', 'businora-ai-post-image-generator' ); ?></p>
						</div>

						<div class="businora-btn-row businora-mt-lg businora-gap-sm">
							<button type="button" class="businora-btn businora-btn--secondary" id="businora-generator-back-to-1"><?php esc_html_e( 'Back', 'businora-ai-post-image-generator' ); ?></button>
							<button type="button" class="businora-btn businora-btn--primary" id="businora-generator-generate-btn"><?php esc_html_e( 'Generate Previews', 'businora-ai-post-image-generator' ); ?></button>
						</div>
					</div>

					<!-- Step 3: Slider Preview & Manual Prompt Regeneration -->
					<div id="businora-generator-step-3" class="businora-generator-step businora-is-hidden">
						<div class="businora-slider-container">
							<div class="businora-slides-wrapper" id="businora-slides-container">
								<!-- Slider items loaded dynamically -->
							</div>
							<div class="businora-slider-nav">
								<button type="button" class="businora-slider-nav-btn businora-slider-nav-btn--prev" id="businora-generator-prev-slide">&larr;</button>
								<span id="businora-generator-slide-counter">1 / 3</span>
								<button type="button" class="businora-slider-nav-btn businora-slider-nav-btn--next" id="businora-generator-next-slide">&rarr;</button>
							</div>
						</div>

						<div class="businora-btn-row businora-mt-lg businora-gap-sm">
							<button type="button" class="businora-btn businora-btn--secondary" id="businora-generator-back-to-2"><?php esc_html_e( 'Back to Concepts', 'businora-ai-post-image-generator' ); ?></button>
							<button type="button" class="businora-btn businora-btn--primary" id="businora-generator-complete-btn"><?php esc_html_e( 'Complete & Import to Media Library', 'businora-ai-post-image-generator' ); ?></button>
						</div>
					</div>
				</div>
			</div>
		</div>

	</div><!-- .businora-page-content -->

	<!-- Premium Loading Overlay -->
	<div id="businora-premium-loader" class="businora-loader-overlay businora-is-hidden">
		<div class="businora-loader-card">
			<div class="businora-loader-spinner-wrap">
				<div class="businora-loader-spinner"></div>
				<div class="businora-loader-glow"></div>
				<div class="businora-loader-inner-icon">
					<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83" />
					</svg>
				</div>
			</div>
			<h3 class="businora-loader-title"><?php esc_html_e( 'AI Processing...', 'businora-ai-post-image-generator' ); ?></h3>
			<p class="businora-loader-desc" id="businora-loader-text"><?php esc_html_e( 'Please wait while our engine handles the magic.', 'businora-ai-post-image-generator' ); ?></p>
		</div>
	</div>

</div><!-- .businora-wrap -->
