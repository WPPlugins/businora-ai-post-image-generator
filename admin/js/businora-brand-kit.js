/**
 * Businora - AI Post Image Generator — Brand Kit JavaScript
 *
 * Handles bidirectional color pickers syncing, visual notes counters,
 * WordPress Media Library uploader integrations, range sliders, and secure
 * settings saves via AJAX.
 */

( function () {
	'use strict';

	// ── Helpers ────────────────────────────────────────────────────────────

	/**
	 * Sets a button to loading state.
	 *
	 * @param {HTMLButtonElement} btn    The button element.
	 * @param {string}            label Loading label text.
	 */
	function setLoading( btn, label ) {
		btn.disabled = true;
		if ( ! btn.dataset.originalText ) {
			btn.dataset.originalText = btn.textContent.trim();
		}
		btn.textContent = label;
		btn.classList.add( 'is-loading' );
	}

	/**
	 * Restores a button from loading state.
	 *
	 * @param {HTMLButtonElement} btn The button element.
	 */
	function clearLoading( btn ) {
		btn.disabled = false;
		if ( btn.dataset.originalText ) {
			btn.textContent = btn.dataset.originalText;
			delete btn.dataset.originalText;
		}
		btn.classList.remove( 'is-loading' );
	}

	/**
	 * Makes an AJAX POST request.
	 *
	 * @param {string} action AJAX action slug.
	 * @param {object} data   Data payload.
	 * @returns {Promise<object>} JSON response.
	 */
	async function ajaxPost( action, data = {} ) {
		const body = new URLSearchParams( { action, ...data } );

		const response = await fetch( businoraData.ajaxUrl, {
			method:  'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body,
		} );

		return response.json();
	}

	// ── Bidirectional Color Sync ──────────────────────────────────────────

	/**
	 * Binds input sync between color picker swatch and hex text field.
	 *
	 * @param {string} pickerId The color input element ID.
	 * @param {string} hexId    The hex text input element ID.
	 */
	function initColorSync( pickerId, hexId ) {
		const picker = document.getElementById( pickerId );
		const hex    = document.getElementById( hexId );

		if ( ! picker || ! hex ) {
			return;
		}

		// When color swatch updates, update hex text field.
		picker.addEventListener( 'input', () => {
			hex.value = picker.value.toUpperCase();
		} );

		// When hex field changes, validate and update color swatch.
		hex.addEventListener( 'input', () => {
			let val = hex.value.trim();

			// Prepend '#' if missing.
			if ( val && ! val.startsWith( '#' ) ) {
				val = '#' + val;
			}

			// Validate hex structure (# followed by exactly 6 hex chars).
			const hexPattern = /^#([A-Fa-f0-9]{6})$/;
			if ( hexPattern.test( val ) ) {
				picker.value = val;
			}
		} );

		// Enforce format on blur.
		hex.addEventListener( 'blur', () => {
			let val = hex.value.trim();
			if ( val && ! val.startsWith( '#' ) ) {
				val = '#' + val;
			}
			const hexPattern = /^#([A-Fa-f0-9]{6})$/;
			if ( ! hexPattern.test( val ) ) {
				// Revert to picker's current color value.
				hex.value = picker.value.toUpperCase();
			} else {
				hex.value = val.toUpperCase();
			}
		} );
	}

	// ── Visual notes Counter ───────────────────────────────────────────────

	function initNotesCounter() {
		const notes = document.getElementById( 'businora-brand-notes' );
		const count = document.getElementById( 'businora-notes-count' );

		if ( ! notes || ! count ) {
			return;
		}

		notes.addEventListener( 'input', () => {
			const len = notes.value.length;
			count.textContent = String( len );
		} );
	}





	// ── Visibility Toggles ─────────────────────────────────────────────────

	// ── Submit Save Form ───────────────────────────────────────────────────

	function initBrandKitForm() {
		const form    = document.getElementById( 'businora-brand-kit-form' );
		const saveBtn = document.getElementById( 'businora-brand-save' );

		if ( ! form || ! saveBtn ) {
			return;
		}

		form.addEventListener( 'submit', async ( e ) => {
			e.preventDefault();

			setLoading( saveBtn, 'Saving Settings...' );

			// Basic style/color options.
			const style     = document.getElementById( 'businora-brand-style' )?.value ?? 'photorealistic';
			const primary   = document.getElementById( 'businora-brand-primary-hex' )?.value ?? '';
			const secondary = document.getElementById( 'businora-brand-secondary-hex' )?.value ?? '';
			const notes     = document.getElementById( 'businora-brand-notes' )?.value ?? '';

			const imageTextMode  = document.getElementById( 'businora-image-text-mode' )?.value ?? 'both_image';

			// Modifiers.
			const mood        = document.getElementById( 'businora-brand-mood' )?.value ?? 'default';
			const composition = document.getElementById( 'businora-brand-composition' )?.value ?? 'default';
			const audience    = document.getElementById( 'businora-brand-audience' )?.value ?? '';

			// Image aspect ratios and formatting.
			const featRatio   = document.getElementById( 'businora-featured-ratio' )?.value ?? '16:9';
			const inlineRatio = document.getElementById( 'businora-inline-ratio' )?.value ?? '16:9';
			const format      = document.getElementById( 'businora-output-format' )?.value ?? 'webp';
			const inlineCount = document.getElementById( 'businora-inline-count' )?.value ?? '2';

			try {
				const result = await ajaxPost( 'businora_brand_kit_save', {
					nonce:                  businoraData.nonces.brand_kit_save,
					brand_style:            style,
					primary_color:          primary,
					secondary_color:        secondary,
					brand_notes:            notes,
					image_text_mode:        imageTextMode,
					brand_mood:             mood,
					brand_composition:      composition,
					brand_audience:         audience,
					featured_aspect_ratio:  featRatio,
					inline_aspect_ratio:    inlineRatio,
					output_format:          format,
					inline_count:           inlineCount,
				} );


				if ( result.success ) {
					window.businoraToast( result.data?.message || 'Brand Kit configurations preserved!', 'success' );
				} else {
					window.businoraToast( result.data?.message || 'Failed to save configurations.', 'error' );
				}
			} catch {
				window.businoraToast( businoraData.i18n.error, 'error' );
			} finally {
				clearLoading( saveBtn );
			}
		} );

		// Reset to Defaults listener.
		const resetBtn = document.getElementById( 'businora-brand-reset' );
		if ( resetBtn ) {
			resetBtn.addEventListener( 'click', () => {
				const doReset = () => {
					// Reset basic style/colors.
					const styleEl = document.getElementById( 'businora-brand-style' );
					if ( styleEl ) styleEl.value = 'photorealistic';

					const priHex = document.getElementById( 'businora-brand-primary-hex' );
					if ( priHex ) priHex.value = '';
					const priColor = document.getElementById( 'businora-brand-primary' );
					if ( priColor ) priColor.value = '#ffffff';

					const secHex = document.getElementById( 'businora-brand-secondary-hex' );
					if ( secHex ) secHex.value = '';
					const secColor = document.getElementById( 'businora-brand-secondary' );
					if ( secColor ) secColor.value = '#ffffff';

					const notesEl = document.getElementById( 'businora-brand-notes' );
					if ( notesEl ) notesEl.value = '';
					const notesCount = document.getElementById( 'businora-notes-count' );
					if ( notesCount ) notesCount.textContent = '0';

					// Reset generation mode & text mode.
					const genMode = document.getElementById( 'businora-generation-mode' );
					if ( genMode ) genMode.value = 'auto';
					const textMode = document.getElementById( 'businora-image-text-mode' );
					if ( textMode ) textMode.value = 'both_image';

					// Reset modifiers.
					const moodEl = document.getElementById( 'businora-brand-mood' );
					if ( moodEl ) moodEl.value = 'default';
					const compEl = document.getElementById( 'businora-brand-composition' );
					if ( compEl ) compEl.value = 'default';
					const audEl = document.getElementById( 'businora-brand-audience' );
					if ( audEl ) audEl.value = '';

					// Reset ratios, dimensions, format & counts.
					const featRatio = document.getElementById( 'businora-featured-ratio' );
					if ( featRatio ) featRatio.value = '16:9';
					const inlineRatio = document.getElementById( 'businora-inline-ratio' );
					if ( inlineRatio ) inlineRatio.value = '16:9';

					const featW = document.getElementById( 'businora-featured-width' );
					if ( featW ) featW.value = '1200';
					const featH = document.getElementById( 'businora-featured-height' );
					if ( featH ) featH.value = '630';

					const inW = document.getElementById( 'businora-inline-width' );
					if ( inW ) inW.value = '800';
					const inH = document.getElementById( 'businora-inline-height' );
					if ( inH ) inH.value = '600';

					const formatEl = document.getElementById( 'businora-output-format' );
					if ( formatEl ) formatEl.value = 'webp';
					const countEl = document.getElementById( 'businora-inline-count' );
					if ( countEl ) countEl.value = '2';

					// Trigger form submission to save defaults to database.
					form.requestSubmit();
				};

				if ( typeof window.showConfirmModal === 'function' ) {
					window.showConfirmModal(
						'Reset Brand Kit Settings',
						'Are you sure you want to reset all Brand Kit settings to their default values?',
						'Reset Defaults',
						doReset
					);
				} else if ( confirm( 'Are you sure you want to reset all Brand Kit settings to their default values?' ) ) {
					doReset();
				}
			} );
		}
	}

	// ── Init ───────────────────────────────────────────────────────────────

	document.addEventListener( 'DOMContentLoaded', () => {
		if ( ! document.getElementById( 'businora-brand-kit' ) ) {
			return;
		}

		initColorSync( 'businora-brand-primary', 'businora-brand-primary-hex' );
		initColorSync( 'businora-brand-secondary', 'businora-brand-secondary-hex' );
		initNotesCounter();
		initBrandKitForm();
	} );

}() );
