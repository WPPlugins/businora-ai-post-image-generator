/**
 * businora-history.js — History page interactions.
 *
 * Fetches and renders paginated generation history with live filters,
 * delete confirmations, and image preview.
 */
/* global businoraData */
( () => {
	'use strict';

	/**
	 * Single show/hide mechanism shared by markup, PHP and JS (defined in businora-admin.css).
	 * Never toggle element.style.display; each component's visible display mode lives in CSS.
	 */
	const HIDDEN_CLASS = 'businora-is-hidden';

	function escapeHtml( value ) {
		return String( value ?? '' ).replace( /[&<>"']/g, ( character ) => ( {
			'&': '&amp;',
			'<': '&lt;',
			'>': '&gt;',
			'"': '&quot;',
			"'": '&#039;'
		} )[ character ] );
	}

	function safeUrl( value ) {
		try {
			const url = new URL( String( value || '' ), window.location.origin );
			return ( 'http:' === url.protocol || 'https:' === url.protocol ) ? url.href : '';
		} catch ( error ) {
			return '';
		}
	}

	// ── State ────────────────────────────────────────────────────────────────

	let currentPage  = 1;
	let totalPages   = 1;
	let isFetching   = false;
	let loadedRows   = [];

	const state = {
		type:      '',
		status:    '',
		search:    '',
		date_from: '',
		date_to:   '',
	};

	// ── DOM refs ─────────────────────────────────────────────────────────────

	const tbody       = document.getElementById( 'businora-history-body' );
	const emptyState  = document.getElementById( 'businora-history-empty' );
	const countLabel  = document.getElementById( 'businora-history-count' );
	const prevBtn     = document.getElementById( 'businora-history-prev' );
	const nextBtn     = document.getElementById( 'businora-history-next' );
	const pageInfo    = document.getElementById( 'businora-history-page-info' );
	const filterType  = document.getElementById( 'businora-filter-type' );
	const filterStatus = document.getElementById( 'businora-filter-status' );
	const filterSearch = document.getElementById( 'businora-filter-search' );
	const filterFrom  = document.getElementById( 'businora-filter-date-from' );
	const filterTo    = document.getElementById( 'businora-filter-date-to' );
	const clearBtn    = document.getElementById( 'businora-filter-clear' );

	// ── AJAX helper ──────────────────────────────────────────────────────────

	/**
	 * Posts data to admin-ajax.php.
	 *
	 * @param {string} action
	 * @param {Object} data
	 * @returns {Promise<Object>}
	 */
	async function ajaxPost( action, data ) {
		const body = new URLSearchParams( { action, ...data } );
		const resp = await fetch( businoraData.ajaxUrl, {
			method:  'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body,
		} );
		return resp.json();
	}

	// ── Skeleton Loading ─────────────────────────────────────────────────────

	function showSkeleton() {
		if ( ! tbody ) return;
		tbody.innerHTML = Array.from( { length: 5 } ).map( () => `
			<div class="businora-table-row businora-table-row--skeleton">
				<div class="businora-table-cell businora-table-cell--thumb">
					<div class="businora-skeleton businora-skeleton--thumb"></div>
				</div>
				<div class="businora-table-cell businora-table-cell--main">
					<div class="businora-skeleton businora-skeleton--line businora-skeleton--w-medium"></div>
					<div class="businora-skeleton businora-skeleton--line businora-skeleton--w-short businora-skeleton--stacked"></div>
				</div>
				<div class="businora-table-cell businora-table-cell--badge">
					<div class="businora-skeleton businora-skeleton--badge"></div>
				</div>
				<div class="businora-table-cell businora-table-cell--meta">
					<div class="businora-skeleton businora-skeleton--line businora-skeleton--w-long"></div>
				</div>
				<div class="businora-table-cell businora-table-cell--actions"></div>
			</div>
		` ).join( '' );

		emptyState?.classList.add( HIDDEN_CLASS );
	}

	// ── Row Renderer ─────────────────────────────────────────────────────────

	/**
	 * Builds a single history row HTML string.
	 *
	 * @param {Object} row
	 * @returns {string}
	 */
	function buildRow( row ) {
		const isSuccess = row.status === 'success';
		row = {
			...row,
			id: Number.parseInt( row.id, 10 ) || 0,
			thumb_url: safeUrl( row.thumb_url ),
			image_url: safeUrl( row.image_url ),
			post_edit_url: safeUrl( row.post_edit_url ),
			provider: escapeHtml( row.provider ),
			model: escapeHtml( row.model ),
			format: escapeHtml( row.format ),
			error_message: escapeHtml( row.error_message ),
			error_code: escapeHtml( row.error_code ),
			post_title: escapeHtml( row.post_title ),
			heading: escapeHtml( row.heading ),
			created_at: escapeHtml( row.created_at ),
			created_human: escapeHtml( row.created_human ),
			width: Number.parseInt( row.width, 10 ) || 0,
			height: Number.parseInt( row.height, 10 ) || 0,
		};

		const thumb = row.thumb_url
			? `<img src="${ row.thumb_url }" alt="" class="businora-history-thumb" loading="lazy" />`
			: `<div class="businora-history-thumb businora-history-thumb--empty">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
				</div>`;

		const typeBadge = row.image_type === 'featured'
			? `<span class="businora-badge businora-badge--featured">Featured</span>`
			: `<span class="businora-badge businora-badge--inline">Inline</span>`;

		const statusBadge = isSuccess
			? `<span class="businora-badge businora-badge--success">
					<svg width="10" height="10" viewBox="0 0 10 10" fill="currentColor"><circle cx="5" cy="5" r="5"/></svg>
					Success
				</span>`
			: `<span class="businora-badge businora-badge--error">
					<svg width="10" height="10" viewBox="0 0 10 10" fill="currentColor"><circle cx="5" cy="5" r="5"/></svg>
					Failed
				</span>`;

		const metaLine = row.model
			? `${ row.provider } · ${ row.model }`
			: row.provider;

		const dimLine = ( row.width && row.height )
			? `${ row.width } × ${ row.height }px${ row.format ? ' · ' + row.format.toUpperCase() : '' }`
			: '';

		const errorBlock = ! isSuccess && row.error_message
			? `<span class="businora-history-error" title="${ row.error_message }">${ row.error_code || 'ERROR' }</span>`
			: '';

		const editLink = row.post_edit_url
			? `<a href="${ row.post_edit_url }" class="businora-history-post-link" title="Edit post">${ row.post_title }</a>`
			: `<span>${ row.post_title }</span>`;

		const headingLine = row.image_type === 'inline' && row.heading
			? `<div class="businora-history-heading">${ row.heading }</div>`
			: '';

		const previewBtn = isSuccess && row.image_url
			? `<a href="${ row.image_url }" target="_blank" rel="noopener noreferrer" class="businora-icon-btn" title="View full image" aria-label="View image">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
				</a>`
			: '';

		return `
			<div class="businora-table-row" data-id="${ row.id }">
				<div class="businora-table-cell businora-table-cell--thumb">
					${ thumb }
				</div>
				<div class="businora-table-cell businora-table-cell--main">
					<div class="businora-history-post-name">${ editLink } ${ errorBlock }</div>
					${ headingLine }
					<div class="businora-history-meta">${ metaLine }</div>
					${ dimLine ? `<div class="businora-history-dim">${ dimLine }</div>` : '' }
				</div>
				<div class="businora-table-cell businora-table-cell--badge">
					${ typeBadge }
					${ statusBadge }
				</div>
				<div class="businora-table-cell businora-table-cell--time">
					<span title="${ row.created_at }">${ row.created_human }</span>
				</div>
				<div class="businora-table-cell businora-table-cell--actions">
					${ previewBtn }
					<button class="businora-icon-btn businora-icon-btn--danger" data-action="delete" data-id="${ row.id }" title="Delete record" aria-label="Delete history record">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4h6v2"/></svg>
					</button>
				</div>
			</div>`;
	}

	// ── Fetch & Render ───────────────────────────────────────────────────────

	async function fetchHistory( page = 1 ) {
		if ( isFetching ) return;
		isFetching = true;
		showSkeleton();

		try {
			const result = await ajaxPost( 'businora_history_fetch', {
				nonce:     businoraData.nonces.history_fetch,
				page,
				type:      state.type,
				status:    state.status,
				search:    state.search,
				date_from: state.date_from,
				date_to:   state.date_to,
			} );

			if ( ! result.success ) {
				window.businoraToast( result.data?.message || 'Failed to load history.', 'error' );
				return;
			}

			const { rows, total, total_pages } = result.data;
			currentPage = page;
			totalPages  = total_pages;
			loadedRows  = rows;

			// Update count.
			if ( countLabel ) {
				countLabel.textContent = total === 1 ? '1 record' : `${ total } records`;
			}

			// Update pagination.
			if ( pageInfo ) pageInfo.textContent = `Page ${ currentPage } of ${ totalPages || 1 }`;
			if ( prevBtn )  prevBtn.disabled = currentPage <= 1;
			if ( nextBtn )  nextBtn.disabled = currentPage >= totalPages;

			// Render rows.
			if ( tbody ) {
				if ( rows.length === 0 ) {
					tbody.innerHTML = '';
					emptyState?.classList.remove( HIDDEN_CLASS );
				} else {
					tbody.innerHTML = rows.map( buildRow ).join( '' );
					emptyState?.classList.add( HIDDEN_CLASS );
				}
			}
		} catch ( err ) {
			window.businoraToast( 'Network error loading history.', 'error' );
		} finally {
			isFetching = false;
		}
	}

	// ── Delete ────────────────────────────────────────────────────────────────

	async function deleteRow( id, rowEl ) {
		try {
			rowEl.classList.add( 'is-deleting' );
			const result = await ajaxPost( 'businora_history_delete', {
				nonce:      businoraData.nonces.history_delete,
				history_id: id,
			} );

			if ( result.success ) {
				rowEl.classList.add( 'is-removed' );
				setTimeout( () => {
					rowEl.remove();
					const remaining = tbody ? tbody.querySelectorAll( '.businora-table-row:not(.businora-table-row--skeleton)' ).length : 0;
					if ( remaining === 0 ) fetchHistory( currentPage );
				}, 350 );
				window.businoraToast( result.data?.message || 'Record deleted.', 'success' );
			} else {
				rowEl.classList.remove( 'is-deleting' );
				window.businoraToast( result.data?.message || 'Delete failed.', 'error' );
			}
		} catch {
			rowEl.classList.remove( 'is-deleting' );
			window.businoraToast( 'Network error.', 'error' );
		}
	}

	// ── Event Delegation ─────────────────────────────────────────────────────

	function handleRowAction( e ) {
		const btn = e.target.closest( '[data-action]' );
		if ( ! btn ) return;

		const action = btn.dataset.action;
		const id     = parseInt( btn.dataset.id, 10 );
		const rowEl  = btn.closest( '.businora-table-row' );

		if ( action === 'delete' ) {
			const modal = document.getElementById( 'businora-confirm-modal' );
			if ( modal ) {
				modal.classList.remove( HIDDEN_CLASS );
				requestAnimationFrame( () => {
					requestAnimationFrame( () => modal.classList.add( 'is-visible' ) );
				} );
				modal.__pendingId  = id;
				modal.__pendingRow = rowEl;
			} else {
				deleteRow( id, rowEl );
			}
		}
	}

	function initConfirmModal() {
		const modal     = document.getElementById( 'businora-confirm-modal' );
		const yesBtn    = document.getElementById( 'businora-confirm-yes' );
		const cancelBtn = document.getElementById( 'businora-confirm-cancel' );

		if ( ! modal ) return;

		const closeModal = () => {
			modal.classList.remove( 'is-visible' );
			modal.addEventListener( 'transitionend', () => {
				if ( ! modal.classList.contains( 'is-visible' ) ) {
					modal.classList.add( HIDDEN_CLASS );
				}
			}, { once: true } );
		};

		cancelBtn?.addEventListener( 'click', closeModal );

		yesBtn?.addEventListener( 'click', async () => {
			closeModal();
			if ( modal.__pendingId && modal.__pendingRow ) {
				await deleteRow( modal.__pendingId, modal.__pendingRow );
				modal.__pendingId  = null;
				modal.__pendingRow = null;
			}
		} );

		modal.addEventListener( 'click', ( e ) => {
			if ( e.target === modal ) closeModal();
		} );
	}

	// ── Filters ──────────────────────────────────────────────────────────────

	function updateClearButtonVisibility() {
		if ( ! clearBtn ) return;
		const hasActiveFilter = 
			( filterType && filterType.value !== '' ) ||
			( filterStatus && filterStatus.value !== '' ) ||
			( filterSearch && filterSearch.value.trim() !== '' ) ||
			( filterFrom && filterFrom.value !== '' ) ||
			( filterTo && filterTo.value !== '' );

		clearBtn.classList.toggle( HIDDEN_CLASS, ! hasActiveFilter );
	}

	function applyFilters() {
		state.type      = filterType?.value   ?? '';
		state.status    = filterStatus?.value ?? '';
		state.search    = filterSearch?.value ?? '';
		state.date_from = filterFrom?.value   ?? '';
		state.date_to   = filterTo?.value     ?? '';
		updateClearButtonVisibility();
		fetchHistory( 1 );
	}

	let debounceTimer;
	function debounceApply() {
		clearTimeout( debounceTimer );
		debounceTimer = setTimeout( applyFilters, 350 );
	}

	function initFilters() {
		filterType?.addEventListener( 'change', applyFilters );
		filterStatus?.addEventListener( 'change', applyFilters );
		filterSearch?.addEventListener( 'input', debounceApply );
		filterFrom?.addEventListener( 'change', applyFilters );
		filterTo?.addEventListener( 'change', applyFilters );

		clearBtn?.addEventListener( 'click', () => {
			if ( filterType )   filterType.value   = '';
			if ( filterStatus ) filterStatus.value = '';
			if ( filterSearch ) filterSearch.value = '';
			if ( filterFrom )   filterFrom.value   = '';
			if ( filterTo )     filterTo.value     = '';
			applyFilters();
		} );

		updateClearButtonVisibility();
	}

	function initPagination() {
		prevBtn?.addEventListener( 'click', () => {
			if ( currentPage > 1 ) fetchHistory( currentPage - 1 );
		} );
		nextBtn?.addEventListener( 'click', () => {
			if ( currentPage < totalPages ) fetchHistory( currentPage + 1 );
		} );
	}

	// ── Bootstrap ────────────────────────────────────────────────────────────

	function init() {
		if ( ! tbody ) return;

		tbody.addEventListener( 'click', handleRowAction );

		initFilters();
		initPagination();
		initConfirmModal();

		fetchHistory( 1 );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
