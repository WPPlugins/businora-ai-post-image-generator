<?php
/**
 * Brand Kit page view.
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
$license_data    = $license_manager->get_status( false );
$license_status  = $license_data['status'] ?? 'inactive';

$status_labels = [
	'active'   => __( 'Active', 'businora-ai-post-image-generator' ),
	'inactive' => __( 'Inactive', 'businora-ai-post-image-generator' ),
	'expired'  => __( 'Expired', 'businora-ai-post-image-generator' ),
];

$badge_classes = [
	'active'   => 'success',
	'inactive' => 'muted',
	'expired'  => 'error',
];

$badge_class  = $badge_classes[ $license_status ] ?? 'muted';
$status_label = $status_labels[ $license_status ] ?? $license_status;

// 1. Gather settings.
$brand_style  = get_option( 'businora_brand_style', 'photorealistic' );
$brand_colors = get_option( 'businora_brand_colors', [] );
$primary      = ! empty( $brand_colors[0] ) ? $brand_colors[0] : '';
$secondary    = ! empty( $brand_colors[1] ) ? $brand_colors[1] : '';
$brand_notes  = get_option( 'businora_brand_notes', '' );

$image_text_mode  = get_option( 'businora_image_text_mode', 'both_image' );

$brand_mood        = get_option( 'businora_brand_mood', 'default' );
$brand_composition = get_option( 'businora_brand_composition', 'default' );
$brand_audience    = get_option( 'businora_brand_audience', '' );

$feat_ratio    = get_option( 'businora_featured_aspect_ratio', '16:9' );
$inline_ratio  = get_option( 'businora_inline_aspect_ratio', '16:9' );
$format        = get_option( 'businora_output_format', 'webp' );
$inline_count  = (int) get_option( 'businora_inline_count', 2 );

$styles = [
	'photorealistic' => __( 'Photorealistic', 'businora-ai-post-image-generator' ),
	'illustrated'    => __( 'Illustrated', 'businora-ai-post-image-generator' ),
	'minimalist'     => __( 'Minimalist', 'businora-ai-post-image-generator' ),
	'abstract'       => __( 'Abstract', 'businora-ai-post-image-generator' ),
	'cinematic'      => __( 'Cinematic', 'businora-ai-post-image-generator' ),
];



$image_text_modes = [
	'both_text'     => __( 'Both images — AI renders title text inside image', 'businora-ai-post-image-generator' ),
	'both_image'    => __( 'Both images — Clean background only (no text)', 'businora-ai-post-image-generator' ),
	'featured_text' => __( 'Featured with text, Inline clean background', 'businora-ai-post-image-generator' ),
	'inline_text'   => __( 'Inline with text, Featured clean background', 'businora-ai-post-image-generator' ),
];

$moods = [
	'default' => __( 'Default (Balanced)', 'businora-ai-post-image-generator' ),
	'warm'    => __( 'Warm & Cozy', 'businora-ai-post-image-generator' ),
	'cool'    => __( 'Cool & Tech', 'businora-ai-post-image-generator' ),
	'vibrant' => __( 'Vibrant & Energetic', 'businora-ai-post-image-generator' ),
	'pastel'  => __( 'Pastel & Soft', 'businora-ai-post-image-generator' ),
	'dark'    => __( 'Dark & Moody', 'businora-ai-post-image-generator' ),
];

$compositions = [
	'default'     => __( 'Default Composition', 'businora-ai-post-image-generator' ),
	'close-up'    => __( 'Close-up', 'businora-ai-post-image-generator' ),
	'macro'       => __( 'Macro Detail', 'businora-ai-post-image-generator' ),
	'wide-angle'  => __( 'Wide Angle Shot', 'businora-ai-post-image-generator' ),
	'flat-lay'    => __( 'Flat Lay (Top Down)', 'businora-ai-post-image-generator' ),
	'isometric'   => __( 'Isometric Perspective', 'businora-ai-post-image-generator' ),
];

$ratios = [
	'16:9' => __( 'Landscape (16:9)', 'businora-ai-post-image-generator' ),
	'4:3'  => __( 'Standard (4:3)', 'businora-ai-post-image-generator' ),
	'1:1'  => __( 'Square (1:1)', 'businora-ai-post-image-generator' ),
	'3:4'  => __( 'Portrait (3:4)', 'businora-ai-post-image-generator' ),
	'9:16' => __( 'Tall Story (9:16)', 'businora-ai-post-image-generator' ),
];
?>
<div class="businora-wrap" id="businora-brand-kit">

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
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-brand-kit' ) ); ?>" class="businora-subnav__link businora-subnav__link--active"><?php esc_html_e( 'Brand Kit', 'businora-ai-post-image-generator' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-settings' ) ); ?>" class="businora-subnav__link"><?php esc_html_e( 'Settings', 'businora-ai-post-image-generator' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-account' ) ); ?>" class="businora-subnav__link"><?php esc_html_e( 'Account & Billing', 'businora-ai-post-image-generator' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-support' ) ); ?>" class="businora-subnav__link"><?php esc_html_e( 'Help & Support', 'businora-ai-post-image-generator' ); ?></a>
	</nav>

	<div class="businora-page-content">

		<form id="businora-brand-kit-form">

			<!-- ── Section 1: Brand Styles & Color Palette ── -->
			<div class="businora-card">
				<div class="businora-card__header">
					<h2 class="businora-card__title">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 22C17.5228 22 22 17.5228 22 12C22 6.47715 17.5228 2 12 2C6.47715 2 2 6.47715 2 12C2 14.7255 3.09032 17.1962 4.85857 19C5.34458 18.2366 6.13627 17.6534 7.07071 17.3323C8.48712 16.8458 10.0242 16.5789 11.6022 16.5161C10.6698 15.8239 10.071 14.7176 10.071 13.4643C10.071 11.3931 11.75 9.71429 13.8213 9.71429C15.8926 9.71429 17.5716 11.3931 17.5716 13.4643C17.5716 14.7176 16.9727 15.8239 16.0404 16.5161C17.6184 16.5789 19.1555 16.8458 20.5719 17.3323C20.8986 17.4443 21.218 17.5818 21.5284 17.7423C21.83 16.0094 22 14.0728 22 12H20C20 7.58172 16.4183 4 12 4C7.58172 4 4 7.58172 4 12C4 14.9392 5.58172 17.5093 7.93916 18.9197C7.56455 19.4674 7.33233 20.1065 7.33233 20.8038V22H12Z"/></svg>
						<?php esc_html_e( 'Brand Aesthetics & Colors', 'businora-ai-post-image-generator' ); ?>
					</h2>
				</div>
				<div class="businora-card__body">
					<div class="businora-field-group businora-field-group--narrow">
						<label for="businora-brand-style" class="businora-field-label">
							<?php esc_html_e( 'Brand Style Preset', 'businora-ai-post-image-generator' ); ?>
						</label>
						<select id="businora-brand-style" class="businora-input">
							<?php foreach ( $styles as $slug => $label ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $brand_style, $slug ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="businora-field-hint">
							<?php esc_html_e( 'Sets the global artistic style direction of all generated blog images.', 'businora-ai-post-image-generator' ); ?>
						</p>
					</div>

					<div class="businora-grid businora-mb-lg">
						<div class="businora-grid__col businora-grid__col--1-2">
							<div class="businora-field-group">
								<label for="businora-brand-primary-hex" class="businora-field-label">
									<?php esc_html_e( 'Primary Brand Color', 'businora-ai-post-image-generator' ); ?>
								</label>
								<div class="businora-color-picker-row">
									<input type="color" id="businora-brand-primary" class="businora-color-picker-preview" value="<?php echo esc_attr( $primary ?: '#ffffff' ); ?>" />
									<input type="text" id="businora-brand-primary-hex" class="businora-input businora-input-color-hex" value="<?php echo esc_attr( $primary ); ?>" pattern="^#([A-Fa-f0-9]{6})$" placeholder="#6C63FF" maxlength="7" autocomplete="off" />
								</div>
								<p class="businora-field-hint"><?php esc_html_e( 'Used for dominant color themes in the image graphics.', 'businora-ai-post-image-generator' ); ?></p>
							</div>
						</div>

						<div class="businora-grid__col businora-grid__col--1-2">
							<div class="businora-field-group">
								<label for="businora-brand-secondary-hex" class="businora-field-label">
									<?php esc_html_e( 'Secondary Brand Color', 'businora-ai-post-image-generator' ); ?>
								</label>
								<div class="businora-color-picker-row">
									<input type="color" id="businora-brand-secondary" class="businora-color-picker-preview" value="<?php echo esc_attr( $secondary ?: '#ffffff' ); ?>" />
									<input type="text" id="businora-brand-secondary-hex" class="businora-input businora-input-color-hex" value="<?php echo esc_attr( $secondary ); ?>" pattern="^#([A-Fa-f0-9]{6})$" placeholder="#FF6584" maxlength="7" autocomplete="off" />
								</div>
								<p class="businora-field-hint"><?php esc_html_e( 'Used for secondary accents and highlight details.', 'businora-ai-post-image-generator' ); ?></p>
							</div>
						</div>
					</div>

					<div class="businora-grid">
						<div class="businora-grid__col businora-grid__col--1-2">
							<div class="businora-field-group">
								<label for="businora-brand-mood" class="businora-field-label"><?php esc_html_e( 'Color Tone / Mood', 'businora-ai-post-image-generator' ); ?></label>
								<select id="businora-brand-mood" class="businora-input">
									<?php foreach ( $moods as $slug => $label ) : ?>
										<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $brand_mood, $slug ); ?>>
											<?php echo esc_html( $label ); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<p class="businora-field-hint"><?php esc_html_e( 'Guides the emotional and lighting tones of generated graphics.', 'businora-ai-post-image-generator' ); ?></p>
							</div>
						</div>

						<div class="businora-grid__col businora-grid__col--1-2">
							<div class="businora-field-group">
								<label for="businora-brand-composition" class="businora-field-label"><?php esc_html_e( 'Image Composition', 'businora-ai-post-image-generator' ); ?></label>
								<select id="businora-brand-composition" class="businora-input">
									<?php foreach ( $compositions as $slug => $label ) : ?>
										<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $brand_composition, $slug ); ?>>
											<?php echo esc_html( $label ); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<p class="businora-field-hint"><?php esc_html_e( 'Influences perspective, angle, and layouts of graphic assets.', 'businora-ai-post-image-generator' ); ?></p>
							</div>
						</div>
					</div>

					<div class="businora-field-group">
						<label for="businora-brand-audience" class="businora-field-label"><?php esc_html_e( 'Target Audience Focus', 'businora-ai-post-image-generator' ); ?></label>
						<input type="text" id="businora-brand-audience" class="businora-input businora-input--wide" value="<?php echo esc_attr( $brand_audience ); ?>" placeholder="<?php esc_attr_e( 'e.g., Corporate professionals, families, software engineers...', 'businora-ai-post-image-generator' ); ?>" />
						<p class="businora-field-hint"><?php esc_html_e( 'Guides prompt context to generate styles relevant to your readers.', 'businora-ai-post-image-generator' ); ?></p>
					</div>

					<div class="businora-field-group businora-field-group--wide">
						<label for="businora-brand-notes" class="businora-field-label">
							<?php esc_html_e( 'Visual Style Guidelines / Notes', 'businora-ai-post-image-generator' ); ?>
						</label>
						<textarea id="businora-brand-notes" class="businora-input businora-input--wide" rows="4" maxlength="200" placeholder="<?php esc_attr_e( 'e.g., Use bright clean lighting, corporate flat graphics style, no people, pastel color scheme...', 'businora-ai-post-image-generator' ); ?>"><?php echo esc_textarea( $brand_notes ); ?></textarea>
						<p class="businora-field-hint businora-field-hint--split">
							<span><?php esc_html_e( 'Provide specific style cues for prompts. Avoid text/overlay instructions.', 'businora-ai-post-image-generator' ); ?></span>
							<span id="businora-notes-counter"><span id="businora-notes-count"><?php echo esc_html( mb_strlen( $brand_notes ) ); ?></span> / 200</span>
						</p>
					</div>
				</div>
			</div>

			<!-- ── Section 2: Image Generation Mode ── -->
			<div class="businora-card">
				<div class="businora-card__header">
					<h2 class="businora-card__title">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 17h-2v-2h2v2zm2.07-7.75l-.9.92C11.45 12.9 11 13.5 11 15h-2v-.5c0-1.1.45-2.1 1.17-2.83l1.24-1.26c.37-.36.59-.86.59-1.41 0-1.1-.9-2-2-2s-2 .9-2 2H5c0-3.31 2.69-6 6-6s6 2.69 6 6c0 .88-.36 1.68-.93 2.25z"/></svg>
						<?php esc_html_e( 'Image Generation Mode', 'businora-ai-post-image-generator' ); ?>
					</h2>
				</div>
				<div class="businora-card__body">
					<p class="businora-settings-desc"><?php esc_html_e( 'Configure how the AI generates visual elements and typography for your blog posts.', 'businora-ai-post-image-generator' ); ?></p>

					<div class="businora-field-group businora-field-group--wide">
						<label for="businora-image-text-mode" class="businora-field-label"><?php esc_html_e( 'Image Mode:', 'businora-ai-post-image-generator' ); ?></label>
						<select id="businora-image-text-mode" class="businora-input">
							<?php foreach ( $image_text_modes as $slug => $label ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $image_text_mode, $slug ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="businora-field-hint"><?php esc_html_e( 'Controls whether the AI renders the post title as clean typography inside the image, or generates a clean background only. When text is enabled, the AI automatically decides the best left/right composition for the layout.', 'businora-ai-post-image-generator' ); ?></p>
					</div>
				</div>
			</div>

			<!-- ── Section 3: Aesthetic Dimensions & Custom Sizing ── -->
			<div class="businora-card">
				<div class="businora-card__header">
					<h2 class="businora-card__title">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><line x1="9" y1="3" x2="9" y2="21"/><line x1="15" y1="3" x2="15" y2="21"/></svg>
						<?php esc_html_e( 'Aspect Ratios & Output Formats', 'businora-ai-post-image-generator' ); ?>
					</h2>
				</div>
				<div class="businora-card__body">
					<div class="businora-grid">
						<!-- Featured Sizing -->
						<div class="businora-grid__col businora-grid__col--1-2">
							<div class="businora-field-group">
								<label for="businora-featured-ratio" class="businora-field-label"><?php esc_html_e( 'Featured Image Aspect Ratio:', 'businora-ai-post-image-generator' ); ?></label>
								<select id="businora-featured-ratio" class="businora-input">
									<?php foreach ( $ratios as $slug => $label ) : ?>
										<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $feat_ratio, $slug ); ?>>
											<?php echo esc_html( $label ); ?>
										</option>
									<?php endforeach; ?>
								</select>

								<p class="businora-field-hint"><?php esc_html_e( 'Choose the image shape best suited to your content.', 'businora-ai-post-image-generator' ); ?></p>
							</div>
						</div>

						<!-- Inline Sizing -->
						<div class="businora-grid__col businora-grid__col--1-2">
							<div class="businora-field-group">
								<label for="businora-inline-ratio" class="businora-field-label"><?php esc_html_e( 'Inline Image Aspect Ratio:', 'businora-ai-post-image-generator' ); ?></label>
								<select id="businora-inline-ratio" class="businora-input">
									<?php foreach ( $ratios as $slug => $label ) : ?>
										<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $inline_ratio, $slug ); ?>>
											<?php echo esc_html( $label ); ?>
										</option>
									<?php endforeach; ?>
								</select>

								<p class="businora-field-hint"><?php esc_html_e( 'Choose the image shape best suited to in-content visuals.', 'businora-ai-post-image-generator' ); ?></p>
							</div>
						</div>
					</div>

					<div class="businora-field-group businora-field-group--narrow">
						<label for="businora-output-format" class="businora-field-label"><?php esc_html_e( 'Output Image File Format:', 'businora-ai-post-image-generator' ); ?></label>
						<select id="businora-output-format" class="businora-input">
							<option value="webp" <?php selected( $format, 'webp' ); ?>><?php esc_html_e( 'WebP (Lossless Compress, Recommended)', 'businora-ai-post-image-generator' ); ?></option>
							<option value="jpg" <?php selected( $format, 'jpg' ); ?>><?php esc_html_e( 'JPEG (Standard Web Compressed)', 'businora-ai-post-image-generator' ); ?></option>
							<option value="png" <?php selected( $format, 'png' ); ?>><?php esc_html_e( 'PNG (High Quality Lossless)', 'businora-ai-post-image-generator' ); ?></option>
						</select>
						<p class="businora-field-hint"><?php esc_html_e( 'Images are downloaded, transcoded locally, and imported in the chosen format.', 'businora-ai-post-image-generator' ); ?></p>
					</div>

					<div class="businora-field-group businora-field-group--narrow businora-mt-md">
						<label for="businora-inline-count" class="businora-field-label"><?php esc_html_e( 'Inline Images Per Post:', 'businora-ai-post-image-generator' ); ?></label>
						<select id="businora-inline-count" class="businora-input">
							<option value="0" <?php selected( $inline_count, 0 ); ?>><?php esc_html_e( '0 Images (Featured Image Only)', 'businora-ai-post-image-generator' ); ?></option>
							<?php for ( $i = 1; $i <= 5; $i++ ) : ?>
								<option value="<?php echo (int) $i; ?>" <?php selected( $inline_count, $i ); ?>>
									<?php
									printf(
										esc_html(
											/* translators: %d: Number of images */
											_n( '%d Image', '%d Images', $i, 'businora-ai-post-image-generator' )
										),
										(int) $i
									);
									?>
								</option>
							<?php endfor; ?>
						</select>
						<p class="businora-field-hint"><?php esc_html_e( 'Default number of inline context-aware images to generate per content upload or post.', 'businora-ai-post-image-generator' ); ?></p>
					</div>


				</div>
			</div>

			<!-- ── Action Save button ── -->
			<div class="businora-btn-row businora-mt-lg">
				<button type="submit" class="businora-btn businora-btn--primary businora-btn--large" id="businora-brand-save">
					<?php esc_html_e( 'Save Brand Kit Settings', 'businora-ai-post-image-generator' ); ?>
				</button>
				<button type="button" class="businora-btn businora-btn--secondary businora-btn--large" id="businora-brand-reset">
					<?php esc_html_e( 'Reset to Defaults', 'businora-ai-post-image-generator' ); ?>
				</button>
			</div>

		</form>
	</div>

</div>
