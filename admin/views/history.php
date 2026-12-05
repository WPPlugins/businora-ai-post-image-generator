<?php
/**
 * History page view.
 *
 * @package Businora\ImageGenerator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

if ( ! current_user_can( 'edit_posts' ) ) {
	wp_die( esc_html__( 'You do not have permission to access this page.', 'businora-ai-post-image-generator' ) );
}
?>
<div class="businora-wrap" id="businora-history">

	<div class="businora-page-header">
		<div class="businora-page-header__title">
			<h1><?php esc_html_e( 'Businora', 'businora-ai-post-image-generator' ); ?></h1>
			<span class="businora-version-badge">v<?php echo esc_html( BUSINORA_VERSION ); ?></span>
		</div>
	</div>

	<nav class="businora-subnav" role="navigation" aria-label="<?php esc_attr_e( 'Plugin navigation', 'businora-ai-post-image-generator' ); ?>">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-dashboard' ) ); ?>" class="businora-subnav__link"><?php esc_html_e( 'Dashboard', 'businora-ai-post-image-generator' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-history' ) ); ?>" class="businora-subnav__link businora-subnav__link--active"><?php esc_html_e( 'History', 'businora-ai-post-image-generator' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-brand-kit' ) ); ?>" class="businora-subnav__link"><?php esc_html_e( 'Brand Kit', 'businora-ai-post-image-generator' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-settings' ) ); ?>" class="businora-subnav__link"><?php esc_html_e( 'Settings', 'businora-ai-post-image-generator' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-account' ) ); ?>" class="businora-subnav__link"><?php esc_html_e( 'Account & Billing', 'businora-ai-post-image-generator' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=businora-support' ) ); ?>" class="businora-subnav__link"><?php esc_html_e( 'Help & Support', 'businora-ai-post-image-generator' ); ?></a>
	</nav>

	<div class="businora-page-content">

		<!-- ── History Card ── -->
		<div class="businora-card">
			<div class="businora-card__header">
				<div class="businora-card__header-left">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
					<h2 class="businora-card__title"><?php esc_html_e( 'Generation History', 'businora-ai-post-image-generator' ); ?></h2>
					<span class="businora-history-count-pill" id="businora-history-count"><?php esc_html_e( 'Loading…', 'businora-ai-post-image-generator' ); ?></span>
				</div>
			</div>

			<div class="businora-card__body">

				<!-- ── Filter Bar ── -->
				<div class="businora-history-filters">
					<div class="businora-history-filter-group">
						<div class="businora-input-icon-wrap">
							<svg class="businora-input-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
							<input
								type="search"
								id="businora-filter-search"
								class="businora-input businora-input--search"
								placeholder="<?php esc_attr_e( 'Search by post title…', 'businora-ai-post-image-generator' ); ?>"
								aria-label="<?php esc_attr_e( 'Search history by post title', 'businora-ai-post-image-generator' ); ?>"
							/>
						</div>
					</div>

					<div class="businora-history-filter-group">
						<select id="businora-filter-type" class="businora-input" aria-label="<?php esc_attr_e( 'Filter by image type', 'businora-ai-post-image-generator' ); ?>">
							<option value=""><?php esc_html_e( 'All Types', 'businora-ai-post-image-generator' ); ?></option>
							<option value="featured"><?php esc_html_e( 'Featured', 'businora-ai-post-image-generator' ); ?></option>
							<option value="inline"><?php esc_html_e( 'Inline', 'businora-ai-post-image-generator' ); ?></option>
						</select>
					</div>

					<div class="businora-history-filter-group">
						<select id="businora-filter-status" class="businora-input" aria-label="<?php esc_attr_e( 'Filter by status', 'businora-ai-post-image-generator' ); ?>">
							<option value=""><?php esc_html_e( 'All Statuses', 'businora-ai-post-image-generator' ); ?></option>
							<option value="success"><?php esc_html_e( 'Success', 'businora-ai-post-image-generator' ); ?></option>
							<option value="error"><?php esc_html_e( 'Failed', 'businora-ai-post-image-generator' ); ?></option>
						</select>
					</div>

					<div class="businora-history-filter-group businora-history-filter-group--dates">
						<input type="date" id="businora-filter-date-from" class="businora-input businora-input--date" aria-label="<?php esc_attr_e( 'Date from', 'businora-ai-post-image-generator' ); ?>" />
						<span class="businora-filter-date-sep"><?php esc_html_e( 'to', 'businora-ai-post-image-generator' ); ?></span>
						<input type="date" id="businora-filter-date-to" class="businora-input businora-input--date" aria-label="<?php esc_attr_e( 'Date to', 'businora-ai-post-image-generator' ); ?>" />
					</div>

					<button type="button" class="businora-btn businora-btn--ghost businora-btn--sm businora-is-hidden" id="businora-filter-clear">
						<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
						<?php esc_html_e( 'Clear', 'businora-ai-post-image-generator' ); ?>
					</button>
				</div>

				<!-- ── Table Header ── -->
				<div class="businora-table-header">
					<div class="businora-table-head-cell businora-table-cell--thumb"></div>
					<div class="businora-table-head-cell businora-table-cell--main"><?php esc_html_e( 'Post / Heading', 'businora-ai-post-image-generator' ); ?></div>
					<div class="businora-table-head-cell businora-table-cell--badge"><?php esc_html_e( 'Type & Status', 'businora-ai-post-image-generator' ); ?></div>
					<div class="businora-table-head-cell businora-table-cell--time"><?php esc_html_e( 'Generated', 'businora-ai-post-image-generator' ); ?></div>
					<div class="businora-table-head-cell businora-table-cell--actions"><?php esc_html_e( 'Actions', 'businora-ai-post-image-generator' ); ?></div>
				</div>

				<!-- ── Table Body (JS-rendered) ── -->
				<div class="businora-table-body" id="businora-history-body" role="list" aria-label="<?php esc_attr_e( 'Generation history list', 'businora-ai-post-image-generator' ); ?>">
					<!-- Rows injected by businora-history.js -->
				</div>

				<!-- ── Empty State ── -->
				<div class="businora-history-empty businora-is-hidden" id="businora-history-empty" role="status">
					<svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
					<h3><?php esc_html_e( 'No history records found', 'businora-ai-post-image-generator' ); ?></h3>
					<p><?php esc_html_e( 'Generate your first image to see records here. Try clearing the filters if you expect entries.', 'businora-ai-post-image-generator' ); ?></p>
				</div>

				<!-- ── Pagination ── -->
				<div class="businora-history-pagination">
					<button type="button" class="businora-btn businora-btn--ghost businora-btn--sm" id="businora-history-prev" disabled aria-label="<?php esc_attr_e( 'Previous page', 'businora-ai-post-image-generator' ); ?>">
						<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
						<?php esc_html_e( 'Previous', 'businora-ai-post-image-generator' ); ?>
					</button>
					<span class="businora-history-page-info" id="businora-history-page-info">Page 1 of 1</span>
					<button type="button" class="businora-btn businora-btn--ghost businora-btn--sm" id="businora-history-next" disabled aria-label="<?php esc_attr_e( 'Next page', 'businora-ai-post-image-generator' ); ?>">
						<?php esc_html_e( 'Next', 'businora-ai-post-image-generator' ); ?>
						<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
					</button>
				</div>

			</div>
		</div>

	</div><!-- .businora-page-content -->

</div><!-- .businora-wrap -->

<!-- ── Delete Confirmation Modal ── -->
<div class="businora-modal-backdrop businora-is-hidden" id="businora-confirm-modal" role="dialog" aria-modal="true" aria-labelledby="businora-confirm-title">
	<div class="businora-modal">
		<div class="businora-modal__icon businora-modal__icon--danger">
			<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4h6v2"/></svg>
		</div>
		<h3 id="businora-confirm-title" class="businora-modal__title"><?php esc_html_e( 'Delete History Record', 'businora-ai-post-image-generator' ); ?></h3>
		<p class="businora-modal__body"><?php esc_html_e( 'This will permanently remove the history record. The generated image in your Media Library will not be deleted.', 'businora-ai-post-image-generator' ); ?></p>
		<div class="businora-modal__actions">
			<button type="button" class="businora-btn businora-btn--secondary" id="businora-confirm-cancel"><?php esc_html_e( 'Cancel', 'businora-ai-post-image-generator' ); ?></button>
			<button type="button" class="businora-btn businora-btn--danger" id="businora-confirm-yes"><?php esc_html_e( 'Yes, Delete', 'businora-ai-post-image-generator' ); ?></button>
		</div>
	</div>
</div>
