<?php

/**
 * View: Help & Support Page
 *
 * @package Businora\ImageGenerator\Admin
 */

if (! defined('ABSPATH')) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$license_manager = new \Businora\ImageGenerator\License\LicenseManager();
$license_data    = $license_manager->get_status(false);
$license_status  = $license_data['status'] ?? 'inactive';
$license_key     = get_option('businora_license_key', '');
$obfuscated_key  = '';

if (! empty($license_key)) {
	$obfuscated_key = substr($license_key, 0, 10) . '...' . substr($license_key, -4);
} else {
	$obfuscated_key = __('No License Connected', 'businora-ai-post-image-generator');
}

$status_labels = [
	'active'   => __('Active', 'businora-ai-post-image-generator'),
	'inactive' => __('Inactive', 'businora-ai-post-image-generator'),
	'expired'  => __('Expired', 'businora-ai-post-image-generator'),
];

$badge_classes = [
	'active'   => 'success',
	'inactive' => 'muted',
	'expired'  => 'error',
];

$badge_class  = $badge_classes[$license_status] ?? 'muted';
$status_label = $status_labels[$license_status] ?? $license_status;

// Gather system information for debug report
global $wp_version;
$theme_name   = wp_get_theme()->get('Name');
$php_version  = PHP_VERSION;
$plugins      = get_option('active_plugins', []);
$plugin_count = count($plugins);

$system_report = sprintf(
	"--- SYSTEM INFORMATION ---\n" .
		"WordPress Version: %s\n" .
		"PHP Version: %s\n" .
		"Active Theme: %s\n" .
		"Active Plugins: %d\n" .
		"Site URL: %s\n" .
		"License Key: %s\n" .
		"License Status: %s\n" .
		"Plugin Version: %s\n",
	$wp_version,
	$php_version,
	$theme_name,
	$plugin_count,
	get_site_url(),
	$obfuscated_key,
	ucfirst($license_status),
	BUSINORA_VERSION
);
?>
<div class="businora-wrap" id="businora-support-page">

	<div class="businora-page-header">
		<div class="businora-page-header__title">
			<h1><?php esc_html_e('Businora', 'businora-ai-post-image-generator'); ?></h1>
			<span class="businora-version-badge">v<?php echo esc_html(BUSINORA_VERSION); ?></span>
		</div>
		<div class="businora-page-header__status">
			<span class="businora-badge businora-badge--<?php echo esc_attr($badge_class); ?>" id="businora-license-status-badge">
				<span class="businora-status-dot businora-status-dot--<?php echo esc_attr($license_status); ?>"></span>
				<span><?php echo esc_html($status_label); ?></span>
			</span>
		</div>
	</div>

	<nav class="businora-subnav" role="navigation" aria-label="<?php esc_attr_e('Plugin navigation', 'businora-ai-post-image-generator'); ?>">
		<a href="<?php echo esc_url(admin_url('admin.php?page=businora-dashboard')); ?>" class="businora-subnav__link"><?php esc_html_e('Dashboard', 'businora-ai-post-image-generator'); ?></a>
		<a href="<?php echo esc_url(admin_url('admin.php?page=businora-history')); ?>" class="businora-subnav__link"><?php esc_html_e('History', 'businora-ai-post-image-generator'); ?></a>
		<a href="<?php echo esc_url(admin_url('admin.php?page=businora-brand-kit')); ?>" class="businora-subnav__link"><?php esc_html_e('Brand Kit', 'businora-ai-post-image-generator'); ?></a>
		<a href="<?php echo esc_url(admin_url('admin.php?page=businora-settings')); ?>" class="businora-subnav__link"><?php esc_html_e('Settings', 'businora-ai-post-image-generator'); ?></a>
		<a href="<?php echo esc_url(admin_url('admin.php?page=businora-account')); ?>" class="businora-subnav__link"><?php esc_html_e('Account & Billing', 'businora-ai-post-image-generator'); ?></a>
		<a href="<?php echo esc_url(admin_url('admin.php?page=businora-support')); ?>" class="businora-subnav__link businora-subnav__link--active"><?php esc_html_e('Help & Support', 'businora-ai-post-image-generator'); ?></a>
	</nav>

	<div class="businora-page-content">

		<div class="businora-grid">
			<!-- Col 1: Accordion FAQs -->
			<div class="businora-grid__col businora-grid__col--2-3">
				<div class="businora-card">
					<div class="businora-card__header businora-card__header--divided">
						<h2 class="businora-card__title">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
								<circle cx="12" cy="12" r="10" />
								<path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3" />
								<line x1="12" y1="17" x2="12.01" y2="17" />
							</svg>
							<?php esc_html_e('Frequently Asked Questions', 'businora-ai-post-image-generator'); ?>
						</h2>
					</div>
					<div class="businora-card__body businora-card__body--flush">

						<!-- Styled FAQ Accordion using details/summary -->
						<div class="businora-faq-accordion">
							<details class="businora-faq-item" open>
								<summary class="businora-faq-question">
									<span><?php esc_html_e('How do I connect an image provider?', 'businora-ai-post-image-generator'); ?></span>
									<svg class="businora-faq-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
										<polyline points="6 9 12 15 18 9" />
									</svg>
								</summary>
								<div class="businora-faq-answer">
									<p><?php esc_html_e('Free users can generate unlimited images with their own provider API key. Go to Settings, choose OpenAI or Google Gemini, enter your API key, select an available image model, and save your settings. Pro includes managed image generation without adding your own API key. Your provider account controls availability and usage charges when you use your own key.', 'businora-ai-post-image-generator'); ?></p>
									<ul>
										<li>
											<strong>OpenAI:</strong> <?php esc_html_e('Create and manage an API key in the', 'businora-ai-post-image-generator'); ?> <a href="https://platform.openai.com/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('OpenAI Developer Platform', 'businora-ai-post-image-generator'); ?></a>.
										</li>
										<li>
											<strong><?php esc_html_e('Google Gemini:', 'businora-ai-post-image-generator'); ?></strong> <?php esc_html_e('Create and manage an API key in', 'businora-ai-post-image-generator'); ?> <a href="https://aistudio.google.com/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Google AI Studio', 'businora-ai-post-image-generator'); ?></a>.
										</li>
									</ul>
								</div>
							</details>

							<details class="businora-faq-item">
								<summary class="businora-faq-question">
									<span><?php esc_html_e('How do I generate images for a post?', 'businora-ai-post-image-generator'); ?></span>
									<svg class="businora-faq-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
										<polyline points="6 9 12 15 18 9" />
									</svg>
								</summary>
								<div class="businora-faq-answer">
									<p><?php esc_html_e('Open the Dashboard, select an existing post, review the suggested image concepts, and adjust them if needed. Generate previews, select the images you want, and save them. The featured image is assigned to the post, while inline images are placed below their matching headings.', 'businora-ai-post-image-generator'); ?></p>
								</div>
							</details>

							<details class="businora-faq-item">
								<summary class="businora-faq-question">
									<span><?php esc_html_e('Can I generate featured images without inline images?', 'businora-ai-post-image-generator'); ?></span>
									<svg class="businora-faq-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
										<polyline points="6 9 12 15 18 9" />
									</svg>
								</summary>
								<div class="businora-faq-answer">
									<p><?php esc_html_e('Yes. In Brand Kit, set "Inline Images Per Post" to "0 Images (Featured Image Only)". You can change this setting at any time before generating images.', 'businora-ai-post-image-generator'); ?></p>
								</div>
							</details>

							<details class="businora-faq-item">
								<summary class="businora-faq-question">
									<span><?php esc_html_e('How do I customize the image style?', 'businora-ai-post-image-generator'); ?></span>
									<svg class="businora-faq-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
										<polyline points="6 9 12 15 18 9" />
									</svg>
								</summary>
								<div class="businora-faq-answer">
									<p><?php esc_html_e('Open the', 'businora-ai-post-image-generator'); ?> <a href="<?php echo esc_url(admin_url('admin.php?page=businora-brand-kit')); ?>"><?php esc_html_e('Brand Kit', 'businora-ai-post-image-generator'); ?></a> <?php esc_html_e('to choose a style, colors, mood, composition, target audience, and visual notes. You can also choose text mode, image aspect ratios, output format, and how many inline images to create.', 'businora-ai-post-image-generator'); ?></p>
								</div>
							</details>

							<details class="businora-faq-item">
								<summary class="businora-faq-question">
									<span><?php esc_html_e('Where are generated images saved?', 'businora-ai-post-image-generator'); ?></span>
									<svg class="businora-faq-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
										<polyline points="6 9 12 15 18 9" />
									</svg>
								</summary>
								<div class="businora-faq-answer">
									<p><?php esc_html_e('Saved images are added to your WordPress Media Library and attached to the selected post. Check the post in the editor before publishing, and add accurate alt text in the Media Library.', 'businora-ai-post-image-generator'); ?></p>
								</div>
							</details>

							<details class="businora-faq-item">
								<summary class="businora-faq-question">
									<span><?php esc_html_e('What should I check if image generation fails?', 'businora-ai-post-image-generator'); ?></span>
									<svg class="businora-faq-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
										<polyline points="6 9 12 15 18 9" />
									</svg>
								</summary>
								<div class="businora-faq-answer">
									<p><?php esc_html_e('First, confirm that your API key is saved correctly, your provider account has access to the selected model, and your provider account is active. Then try again with a shorter concept.', 'businora-ai-post-image-generator'); ?></p>
								</div>
							</details>
						</div>

					</div>
				</div>
			</div>

			<!-- Col 2: Contact Card & System Info -->
			<div class="businora-grid__col businora-grid__col--1-3">
				<!-- Contact Card -->
				<div class="businora-card">
					<div class="businora-card__header">
						<h2 class="businora-card__title">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
								<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z" />
								<polyline points="22,6 12,13 2,6" />
							</svg>
							<?php esc_html_e('Contact Support', 'businora-ai-post-image-generator'); ?>
						</h2>
					</div>
					<div class="businora-card__body">
						<p class="businora-support-contact__text">
							<?php esc_html_e('Have a question, feedback, or encountered a technical issue? Drop us an email and our support team will get back to you as soon as possible.', 'businora-ai-post-image-generator'); ?>
						</p>

						<div class="businora-support-contact__email-box">
							<a href="mailto:support@businora.com" class="businora-support-contact__email">
								support@businora.com
							</a>
						</div>

						<p class="businora-support-contact__note">
							<?php esc_html_e('If you have a bug to report, please copy and attach the System Info report below to your email.', 'businora-ai-post-image-generator'); ?>
						</p>
					</div>
				</div>

				<!-- System Report Box (Collapsible Accordion Details) -->
				<details class="businora-card businora-collapsible">
					<summary class="businora-collapsible__summary">
						<div class="businora-collapsible__title">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
								<rect x="2" y="2" width="20" height="8" rx="2" ry="2" />
								<rect x="2" y="14" width="20" height="8" rx="2" ry="2" />
								<line x1="6" y1="6" x2="6.01" y2="6" />
								<line x1="6" y1="18" x2="6.01" y2="18" />
							</svg>
							<span><?php esc_html_e('System Info Report', 'businora-ai-post-image-generator'); ?></span>
						</div>
						<svg class="businora-faq-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
							<polyline points="6 9 12 15 18 9" />
						</svg>
					</summary>
					<div class="businora-card__body businora-collapsible__body">
						<textarea id="businora-system-report" readonly class="businora-system-report"><?php echo esc_textarea($system_report); ?></textarea>

						<button type="button" class="businora-btn businora-btn--secondary businora-btn--full businora-system-report__copy" id="businora-copy-report-btn">
							<?php esc_html_e('Copy to Clipboard', 'businora-ai-post-image-generator'); ?>
						</button>
					</div>
				</details>
			</div>
		</div>

	</div>

</div>
