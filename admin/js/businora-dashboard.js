/**
 * Businora - AI Post Image Generator — Dashboard JavaScript
 *
 * Handles dashboard stat loading and the global toast notification system.
 * All AJAX calls use fetch() with async/await.
 */

( function () {
	'use strict';

	// ── Toast Notification System ──────────────────────────────────────────

	/**
	 * Creates the toast container if it doesn't exist.
	 *
	 * @returns {HTMLElement}
	 */
	function getToastContainer() {
		let container = document.getElementById( 'businora-toast-container' );
		if ( ! container ) {
			container = document.createElement( 'div' );
			container.id = 'businora-toast-container';
			container.setAttribute( 'aria-live', 'polite' );
			container.setAttribute( 'aria-atomic', 'false' );
			document.body.appendChild( container );
		}
		return container;
	}

	/**
	 * Shows a toast notification.
	 *
	 * @param {string} message   The message to display.
	 * @param {string} type      'success' | 'error' | 'warning' | 'info'
	 * @param {number} duration  Auto-dismiss delay in ms (default: 4000).
	 */
	function showToast( message, type = 'info', duration = 7000 ) {
		const icons = {
			success: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>',
			error:   '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>',
			warning: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
			info:    '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>',
		};

		const toast = document.createElement( 'div' );
		toast.className   = `businora-toast businora-toast--${ type }`;
		toast.setAttribute( 'role', 'alert' );
		toast.innerHTML   = `
			${ icons[ type ] || icons.info }
			<span class="businora-toast__message"></span>
			<div class="businora-toast__progress"></div>
		`;
		toast.querySelector( '.businora-toast__message' ).textContent = String( message || '' );

		const container = getToastContainer();
		container.appendChild( toast );

		// Trigger transition on next frame.
		requestAnimationFrame( () => {
			requestAnimationFrame( () => toast.classList.add( 'is-visible' ) );
		} );

		// Click to dismiss.
		const dismiss = () => {
			toast.classList.remove( 'is-visible' );
			toast.addEventListener( 'transitionend', () => toast.remove(), { once: true } );
		};

		toast.addEventListener( 'click', dismiss );
		setTimeout( dismiss, duration );
	}

	// Expose globally so other scripts can use it.
	window.businoraToast = showToast;

	/**
	 * Displays a standard styled confirmation modal dialog.
	 *
	 * @param {string}   title      Modal title.
	 * @param {string}   message    Modal message.
	 * @param {string}   confirmLabel Label for confirm button.
	 * @param {Function} onConfirm  Callback when confirmed.
	 */
	function showConfirmModal( title, message, confirmLabel, onConfirm ) {
		const existing = document.getElementById( 'businora-confirm-modal' );
		if ( existing ) {
			existing.remove();
		}

		const backdrop     = document.createElement( 'div' );
		backdrop.id        = 'businora-confirm-modal';
		backdrop.className = 'businora-modal-backdrop';
		backdrop.innerHTML = `
			<div class="businora-modal" role="dialog" aria-modal="true" aria-labelledby="businora-modal-title">
				<h3 class="businora-modal__title" id="businora-modal-title"></h3>
				<p class="businora-modal__message"></p>
				<div class="businora-modal__actions">
					<button type="button" class="businora-btn businora-btn--secondary" id="businora-modal-cancel">Cancel</button>
					<button type="button" class="businora-btn businora-btn--danger"     id="businora-modal-confirm"></button>
				</div>
			</div>
		`;
		backdrop.querySelector( '.businora-modal__title' ).textContent = String( title || '' );
		backdrop.querySelector( '.businora-modal__message' ).textContent = String( message || '' );
		backdrop.querySelector( '#businora-modal-confirm' ).textContent = String( confirmLabel || '' );

		document.body.appendChild( backdrop );

		requestAnimationFrame( () => {
			requestAnimationFrame( () => backdrop.classList.add( 'is-visible' ) );
		} );

		const close = () => {
			backdrop.classList.remove( 'is-visible' );
			backdrop.addEventListener( 'transitionend', () => backdrop.remove(), { once: true } );
		};

		document.getElementById( 'businora-modal-cancel' ).addEventListener( 'click', close );
		backdrop.addEventListener( 'click', ( e ) => { if ( e.target === backdrop ) { close(); } } );
		document.addEventListener( 'keydown', ( e ) => { if ( e.key === 'Escape' ) { close(); } }, { once: true } );

		document.getElementById( 'businora-modal-confirm' ).addEventListener( 'click', () => {
			close();
			onConfirm();
		} );
	}

	window.showConfirmModal = showConfirmModal;

	// ── Dashboard Stats ────────────────────────────────────────────────────

	/**
	 * Loads dashboard statistics via AJAX and populates the stat cards.
	 * Removes skeleton state after data loads.
	 */
	async function loadDashboardStats() {
		const statGrid = document.getElementById( 'businora-stat-grid' );
		if ( ! statGrid ) {
			return;
		}

		try {
			const response = await fetch( businoraData.ajaxUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: new URLSearchParams( {
					action: 'businora_generator_get_stats',
					nonce: businoraData.nonces.dashboard_generator
				} )
			} );
			const result = await response.json();

			statGrid.querySelectorAll( '.businora-skeleton' ).forEach( ( card ) => {
				card.classList.remove( 'businora-skeleton' );
				card.removeAttribute( 'aria-busy' );
			} );

			const setStatValue = ( id, value ) => {
				const el = document.getElementById( id );
				if ( el ) {
					el.textContent = value;
				}
			};

			if ( result.success ) {
				setStatValue( 'stat-total',    result.data.total );
				setStatValue( 'stat-featured', result.data.featured );
				setStatValue( 'stat-inline',   result.data.inline );

				if ( result.data.usage_count !== undefined ) {
					const usageText = document.getElementById( 'businora-usage-count-text' );
					if ( usageText ) {
						const limit = Number( result.data.usage_limit );
						usageText.textContent = limit > 0
							? `${ result.data.usage_count } / ${ limit } images generated`
							: `${ result.data.usage_count } images generated`;
					}
				}
			} else {
				setStatValue( 'stat-total',    '0' );
				setStatValue( 'stat-featured', '0' );
				setStatValue( 'stat-inline',   '0' );
			}

		} catch ( error ) {
			showToast( businoraData.i18n.error, 'error' );
		}
	}

	/**
	 * Triggers a background sync to refresh limits/usage count silently.
	 */
	async function triggerBackgroundSync() {
		const nonce = businoraData.nonces?.account_sync;
		if ( ! nonce ) {
			return;
		}

		try {
			const body = new URLSearchParams( {
				action: 'businora_account_sync',
				nonce:  nonce
			} );

			await fetch( businoraData.ajaxUrl, {
				method:  'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body
			} );
		} catch ( e ) {
			// Fail silently in the background.
		}
	}

	// ── Progress Bars ──────────────────────────────────────────────────────

	/**
	 * Applies widths to every progress bar declared as
	 * <div class="..." data-businora-progress="42"></div>, so templates never need
	 * inline style attributes for dynamic values. Values are clamped to 0–100.
	 *
	 * @param {ParentNode} root Element to search (defaults to the whole document).
	 */
	function applyProgressBars( root = document ) {
		root.querySelectorAll( '[data-businora-progress]' ).forEach( ( bar ) => {
			const value = Number.parseFloat( bar.dataset.businoraProgress );
			const pct   = Number.isFinite( value ) ? Math.min( 100, Math.max( 0, value ) ) : 0;
			bar.style.width = `${ pct }%`;
			bar.setAttribute( 'aria-valuenow', String( Math.round( pct ) ) );
		} );
	}

	// Expose so scripts that render bars later can re-apply widths.
	window.businoraApplyProgressBars = applyProgressBars;

	// ── Init ───────────────────────────────────────────────────────────────

	document.addEventListener( 'DOMContentLoaded', () => {
		applyProgressBars();

		if ( document.getElementById( 'businora-dashboard' ) ) {
			loadDashboardStats();
			triggerBackgroundSync();
		}
	} );

}() );
