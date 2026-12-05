/**
 * Businora - AI Post Image Generator — Settings JavaScript
 *
 * Handles:
 *   - License activation / deactivation
 *   - License-key show/hide toggle
 *   - Provider card selection
 */

( function () {
	'use strict';

	/**
	 * Single show/hide mechanism shared by markup, PHP and JS (defined in businora-admin.css).
	 * Never toggle element.style.display; each component's visible display mode lives in CSS.
	 */
	const HIDDEN_CLASS = 'businora-is-hidden';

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
	 * Makes an AJAX POST request to admin-ajax.php.
	 *
	 * @param {string} action WP AJAX action name (without 'wp_ajax_').
	 * @param {object} data   Additional POST data.
	 *
	 * @returns {Promise<object>} Parsed JSON response.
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

	// ── Show / Hide Toggle ─────────────────────────────────────────────────

	/**
	 * Initialises a show/hide toggle button for a password input.
	 *
	 * @param {string} toggleId The toggle button element ID.
	 * @param {string} inputId  The password input element ID.
	 */
	function initToggle( toggleId, inputId ) {
		const toggle = document.getElementById( toggleId );
		const input  = document.getElementById( inputId );

		if ( ! toggle || ! input ) {
			return;
		}

		toggle.addEventListener( 'click', () => {
			const isShowing = input.type === 'text';
			input.type = isShowing ? 'password' : 'text';
			toggle.setAttribute( 'aria-pressed', String( ! isShowing ) );
			toggle.setAttribute( 'aria-label', isShowing ? 'Show key' : 'Hide key' );

			const iconEye    = toggle.querySelector( '.icon-eye' );
			const iconEyeOff = toggle.querySelector( '.icon-eye-off' );

			iconEye?.classList.toggle( HIDDEN_CLASS, ! isShowing );
			iconEyeOff?.classList.toggle( HIDDEN_CLASS, isShowing );
		} );
	}

	// ── License Activation ─────────────────────────────────────────────────
 
	function initLicenseActivation() {
		const activateBtn = document.getElementById( 'businora-activate-btn' );
		const manualKeyToggle = document.getElementById( 'businora-manual-key-toggle' );
		const onboardingContainer = document.getElementById( 'businora-onboarding-container' );
		const activateForm = document.getElementById( 'businora-license-activate-form' );
		const connectBtn = document.getElementById( 'businora-connect-btn' );

		if ( connectBtn ) {
			connectBtn.addEventListener( 'click', async ( e ) => {
				e.preventDefault();

				if ( ! businoraData.serverUrl ) {
					window.businoraToast( 'Server URL is not configured.', 'error' );
					return;
				}

				connectBtn.classList.add( 'businora-is-busy' );
				const originalText = connectBtn.innerText;
				connectBtn.innerText = 'Checking connection...';

				try {
					const urlObj = new URL( connectBtn.href );
					const checkSiteUrl = urlObj.searchParams.get( 'site_url' ) || window.location.origin;

					const response = await fetch( `${businoraData.serverUrl}wp-json/businora-server/v1/auth/check-domain?site_url=${encodeURIComponent( checkSiteUrl )}` );
					const res = await response.json();

					if ( res.success && res.registered ) {
						// Domain is registered! Redirect browser to connect URL (SSO auto-connect).
						window.location.href = connectBtn.href;
					} else {
						// Domain is NOT registered! Display notice and switch to native login.
						window.businoraToast( 'Domain not connected yet. Redirecting to account login...', 'info' );
						setTimeout( () => {
							window.location.href = window.location.pathname + '?page=businora-account';
						}, 2000 );
					}
				} catch ( err ) {
					window.businoraToast( 'Could not connect to server. Please use manual license key.', 'error' );
					connectBtn.classList.remove( 'businora-is-busy' );
					connectBtn.innerText = originalText;
				}
			} );
		}

		if ( manualKeyToggle && onboardingContainer && activateForm ) {
			manualKeyToggle.addEventListener( 'click', () => {
				onboardingContainer.classList.add( HIDDEN_CLASS );
				activateForm.classList.remove( HIDDEN_CLASS );
			} );
		}

		if ( ! activateBtn ) {
			return;
		}

		activateBtn.addEventListener( 'click', async () => {
			const licenseKey = document.getElementById( 'businora-license-key-input' )?.value.trim() ?? '';

			if ( ! licenseKey ) {
				window.businoraToast( 'Please enter your license key.', 'warning' );
				return;
			}

			setLoading( activateBtn, 'Activating...' );

			try {
				const result = await ajaxPost( 'businora_license_activate', {
					nonce:       businoraData.nonces.license_activate,
					license_key: licenseKey,
				} );

				if ( result.success ) {
					window.businoraToast( result.data?.message ?? 'License activated successfully!', 'success' );
					setTimeout( () => window.location.reload(), 1200 );
				} else {
					window.businoraToast( result.data?.message ?? 'Activation failed. Please check your license key.', 'error' );
					clearLoading( activateBtn );
				}
			} catch {
				window.businoraToast( businoraData.i18n.error, 'error' );
				clearLoading( activateBtn );
			}
		} );
	}

	// ── License Deactivation ───────────────────────────────────────────────

	function initLicenseDeactivation() {
		const deactivateBtn = document.getElementById( 'businora-deactivate-btn' );

		if ( ! deactivateBtn ) {
			return;
		}

		deactivateBtn.addEventListener( 'click', () => {
			const doDeactivate = async () => {
				setLoading( deactivateBtn, 'Deactivating...' );

				try {
					const result = await ajaxPost( 'businora_license_deactivate', {
						nonce: businoraData.nonces.license_deactivate,
					} );

					window.businoraToast( result.data?.message ?? 'License deactivated.', 'info' );
					setTimeout( () => window.location.reload(), 1200 );
				} catch {
					window.businoraToast( businoraData.i18n.error, 'error' );
					clearLoading( deactivateBtn );
				}
			};

			if ( typeof window.showConfirmModal === 'function' ) {
				window.showConfirmModal(
					'Deactivate License',
					'This will free your license slot on this site. You can re-activate it at any time.',
					'Deactivate',
					doDeactivate
				);
			} else if ( confirm( 'Are you sure you want to deactivate your license?' ) ) {
				doDeactivate();
			}
		} );
	}

	// ── Provider Dropdown Selection (Custom Dropdown) ─────────────────

	function getSelectedProvider() {
		const dropdown = document.getElementById( 'bsn-user-provider-dropdown' );
		return dropdown ? dropdown.dataset.selected : 'openai';
	}

	function setSelectedProvider( val ) {
		const dropdown = document.getElementById( 'bsn-user-provider-dropdown' );
		if ( dropdown ) dropdown.dataset.selected = val;
	}

	function updateSavedKeyState( provider ) {
		const hasKey = Boolean( businoraData.hasKey?.[ provider ] );
		const savedBadge = document.getElementById( 'businora-api-key-saved' );
		const removeBtn = document.getElementById( 'businora-api-key-remove' );
		const apiKeyInput = document.getElementById( 'businora-api-key-input' );

		if ( savedBadge ) savedBadge.hidden = ! hasKey;
		if ( removeBtn ) removeBtn.hidden = ! hasKey;
		if ( apiKeyInput ) {
			apiKeyInput.placeholder = hasKey ? '••••••••••••••••' : 'Paste your API key here';
			apiKeyInput.setAttribute(
				'aria-label',
				hasKey
					? 'Saved API key. Enter a new API key to replace it.'
					: 'API key'
			);
		}
	}

	function initProviderSelection() {
		const trigger    = document.getElementById( 'bsn-user-provider-trigger' );
		const menu       = document.getElementById( 'bsn-user-provider-menu' );
		const labelEl    = document.getElementById( 'bsn-user-provider-label' );
		const iconOai    = document.getElementById( 'bsn-user-icon-openai' );
		const iconGem    = document.getElementById( 'bsn-user-icon-gemini' );
		const apiKeyInput = document.getElementById( 'businora-api-key-input' );
		const keyStatus   = document.getElementById( 'businora-key-status' );

		if ( ! trigger || ! menu ) return;

		const providerLabels = {
			'openai': 'OpenAI (ChatGPT)',
			'gemini': 'Google Gemini',
		};

		function openDropdown() {
			menu.classList.add( 'is-open' );
			trigger.setAttribute( 'aria-expanded', 'true' );
		}
		function closeDropdown() {
			menu.classList.remove( 'is-open' );
			trigger.setAttribute( 'aria-expanded', 'false' );
		}

		trigger.addEventListener( 'click', ( e ) => {
			e.stopPropagation();
			menu.classList.contains( 'is-open' ) ? closeDropdown() : openDropdown();
		} );

		document.addEventListener( 'click', ( e ) => {
			if ( ! e.target.closest( '#bsn-user-provider-dropdown' ) ) closeDropdown();
		} );

		menu.querySelectorAll( '.bsn-provider-dropdown__item' ).forEach( ( item ) => {
			item.addEventListener( 'click', () => {
				const val = item.dataset.value;
				setSelectedProvider( val );

				// Update trigger label + icons.
				if ( labelEl ) labelEl.textContent = providerLabels[ val ] || val;
				iconOai?.classList.toggle( HIDDEN_CLASS, 'gemini' === val );
				iconGem?.classList.toggle( HIDDEN_CLASS, 'gemini' !== val );

				// Update aria-selected on items.
				menu.querySelectorAll( '.bsn-provider-dropdown__item' ).forEach( ( li ) => {
					const isSelected = li.dataset.value === val;
					li.classList.toggle( 'bsn-provider-dropdown__item--selected', isSelected );
					li.setAttribute( 'aria-selected', isSelected ? 'true' : 'false' );
					const check = li.querySelector( '.bsn-check' );
					check?.classList.toggle( HIDDEN_CLASS, ! isSelected );
				} );

				// Saved keys stay server-side. Keep this field blank when switching
				// providers so an API key is never returned to browser JavaScript.
				if ( apiKeyInput ) {
					apiKeyInput.value = '';
				}
				updateSavedKeyState( val );

				// Refresh model dropdowns for the newly selected provider.
				const savedImageModel    = businoraData.currentModels?.[ val ] || '';
				const savedAnalysisModel = ( 'openai' === val )
					? ( businoraData.openaiAnalysisModel || 'gpt-4o-mini' )
					: ( businoraData.geminiAnalysisModel || 'gemini-2.0-flash' );

				fetchModelsList( val, '', savedImageModel );
				fetchAnalysisModelsList( val, '', savedAnalysisModel );

				// Clear key status.
				if ( keyStatus ) {
					keyStatus.textContent = '';
					keyStatus.className   = 'businora-key-status';
				}

				closeDropdown();
			} );
		} );

		if ( apiKeyInput ) {
			apiKeyInput.addEventListener( 'blur', () => {
				const provider = getSelectedProvider();
				const key = apiKeyInput.value.trim();
				// Skip values that are already encrypted (any `enc:` format).
				if ( key && ! key.startsWith( 'enc:' ) ) {
					const savedImageModel = businoraData.currentModels?.[ provider ] || '';
					const savedAnalysisModel = ( 'openai' === provider )
						? ( businoraData.openaiAnalysisModel || 'gpt-4o-mini' )
						: ( businoraData.geminiAnalysisModel || 'gemini-2.0-flash' );
					fetchModelsList( provider, key, savedImageModel );
					fetchAnalysisModelsList( provider, key, savedAnalysisModel );
				}
			} );
		}
	}

	// ── Analysis Model Selector ───────────────────────────────────

	/**
	 * Fetches analysis (LLM text) models for the given provider.
	 */
	async function fetchAnalysisModelsList( provider, apiKey = '', preselect = '' ) {
		const sel = document.getElementById( 'businora-analysis-model-select' );
		if ( ! sel ) return;

		sel.innerHTML = '<option value="">Loading...</option>';

		try {
			const result = await ajaxPost( 'businora_api_key_fetch_models', {
				nonce:    businoraData.nonces.api_key_fetch_models,
				provider,
				api_key:  apiKey,
				type:     'analysis',
			} );

			const models = result.success && result.data?.analysis_models
				? result.data.analysis_models
				: ( 'openai' === provider
					? { 'gpt-4o-mini': 'GPT-4o Mini', 'gpt-4o': 'GPT-4o' }
					: { 'gemini-2.0-flash': 'Gemini 2.0 Flash', 'gemini-1.5-flash': 'Gemini 1.5 Flash' }
				);

			rebuildSelect( sel, models, preselect );
		} catch {
			const fallback = 'openai' === provider
				? { 'gpt-4o-mini': 'GPT-4o Mini', 'gpt-4o': 'GPT-4o' }
				: { 'gemini-2.0-flash': 'Gemini 2.0 Flash', 'gemini-1.5-flash': 'Gemini 1.5 Flash' };
			rebuildSelect( sel, fallback, preselect );
		}
	}

	// ── Image Model Selector ───────────────────────────────────────

	/**
	 * Fetches dynamic models list from the API with options.
	 */
	async function fetchModelsList( provider, apiKey = '', preselect = '' ) {
		const sel = document.getElementById( 'businora-model-select' );
		if ( ! sel ) {
			return;
		}

		sel.innerHTML = '<option value="">Loading models...</option>';

		try {
			const result = await ajaxPost( 'businora_api_key_fetch_models', {
				nonce:    businoraData.nonces.api_key_fetch_models,
				provider,
				api_key:  apiKey,
			} );

			if ( result.success && result.data?.models ) {
				rebuildSelect( sel, result.data.models, preselect );
			} else if ( preselect ) {
				const fallback = {};
				fallback[ preselect ] = preselect;
				rebuildSelect( sel, fallback, preselect );
			}
		} catch {
			if ( preselect ) {
				const fallback = {};
				fallback[ preselect ] = preselect;
				rebuildSelect( sel, fallback, preselect );
			}
		}
	}

	/**
	 * Rebuilds a <select> element options from a models map.
	 */
	function rebuildSelect( sel, models, savedModel ) {
		sel.innerHTML = '';
		Object.entries( models ).forEach( ( [ slug, label ] ) => {
			const opt       = document.createElement( 'option' );
			opt.value       = slug;
			opt.textContent = label;
			if ( slug === savedModel ) opt.selected = true;
			sel.appendChild( opt );
		} );
	}

	/**
	 * Initialises the model selectors using the currently active provider.
	 */
	function initModelSelector() {
		const provider = getSelectedProvider();
		if ( ! provider ) return;

		const savedImageModel    = businoraData.currentModels?.[ provider ] || '';
		const savedAnalysisModel = ( 'openai' === provider )
			? ( businoraData.openaiAnalysisModel || 'gpt-4o-mini' )
			: ( businoraData.geminiAnalysisModel || 'gemini-2.0-flash' );

		fetchModelsList( provider, '', savedImageModel );
		fetchAnalysisModelsList( provider, '', savedAnalysisModel );
	}

	// ── API Key Saving ─────────────────────────────────────────────────────

	/**
	 * Validates then saves the API key.
	 * When a new key is typed: verify → if valid, save. If invalid, stop.
	 * When no new key (empty, or an already-encrypted `enc:` value): save directly (update model only).
	 */
	function initApiKeySaving() {
		const saveBtn     = document.getElementById( 'businora-api-key-save' );
		const apiKeyInput = document.getElementById( 'businora-api-key-input' );

		if ( ! saveBtn || ! apiKeyInput ) {
			return;
		}

		saveBtn.addEventListener( 'click', async () => {
			const provider = getSelectedProvider();
			if ( ! provider ) {
				window.businoraToast( 'Please select a provider first.', 'warning' );
				return;
			}

			const apiKey          = apiKeyInput.value.trim();
			const modelSel        = document.getElementById( 'businora-model-select' );
			const analysisModelSel = document.getElementById( 'businora-analysis-model-select' );
			const model           = modelSel ? modelSel.value : '';
			const analysisModel   = analysisModelSel ? analysisModelSel.value : '';
			const keyStatus       = document.getElementById( 'businora-key-status' );

			const hasKey = businoraData.hasKey?.[ provider ] || false;

			if ( '' === apiKey && ! hasKey ) {
				window.businoraToast( 'Please enter an API key.', 'warning' );
				return;
			}

			// Validate ONLY if it's a newly typed key (not empty, and does not start with 'enc:')
			if ( '' !== apiKey ) {
				if ( keyStatus ) {
					keyStatus.className   = 'businora-key-status is-checking';
					keyStatus.textContent = 'Verifying key…';
				}
				setLoading( saveBtn, 'Verifying…' );

				let isValid = false;
				try {
					const vResult = await ajaxPost( 'businora_api_key_validate', {
						nonce:   businoraData.nonces.api_key_validate,
						provider,
						api_key: apiKey,
					} );
					isValid = vResult.success && vResult.data?.valid;
					if ( keyStatus ) {
						if ( isValid ) {
							keyStatus.className   = 'businora-key-status is-valid';
							keyStatus.textContent = '✓ Key is valid';
						} else {
							keyStatus.className   = 'businora-key-status is-invalid';
							keyStatus.textContent = '✗ ' + ( vResult.data?.message || 'Invalid key — please check your credentials.' );
						}
					}
				} catch {
					if ( keyStatus ) {
						keyStatus.className   = 'businora-key-status is-invalid';
						keyStatus.textContent = '✗ Verification failed. Please try again.';
					}
					clearLoading( saveBtn );
					return;
				}

				if ( ! isValid ) {
					clearLoading( saveBtn );
					window.businoraToast( 'API key is invalid. Please check your credentials.', 'error' );
					return;
				}
			}

			setLoading( saveBtn, 'Saving…' );

			try {
				const result = await ajaxPost( 'businora_api_key_save', {
					nonce:          businoraData.nonces.api_key_save,
					provider,
					model,
					analysis_model: analysisModel,
					api_key:        apiKey,
				} );

				if ( result.success ) {
					window.businoraToast( result.data?.message || 'API key saved successfully!', 'success' );

					if ( ! businoraData.currentModels ) { businoraData.currentModels = {}; }
					businoraData.currentModels[ provider ] = model;

					if ( 'openai' === provider ) {
						businoraData.openaiAnalysisModel = analysisModel;
					} else {
						businoraData.geminiAnalysisModel = analysisModel;
					}

					if ( ! businoraData.hasKey ) { businoraData.hasKey = {}; }
					businoraData.hasKey[ provider ] = Boolean( result.data?.has_key );
					apiKeyInput.value = '';
					updateSavedKeyState( provider );
					if ( keyStatus ) {
						keyStatus.className   = 'businora-key-status is-valid';
						keyStatus.textContent = businoraData.hasKey[ provider ] ? 'Key saved.' : '';
					}

					businoraData.currentModel = model;
				} else {
					window.businoraToast( result.data?.message || 'Failed to save key.', 'error' );
				}
			} catch {
				window.businoraToast( businoraData.i18n.error, 'error' );
			} finally {
				clearLoading( saveBtn );
			}
		} );

		const removeBtn = document.getElementById( 'businora-api-key-remove' );
		if ( ! removeBtn ) {
			return;
		}

		removeBtn.addEventListener( 'click', async () => {
			const provider = getSelectedProvider();
			if ( ! provider || ! businoraData.hasKey?.[ provider ] ) {
				return;
			}

			setLoading( removeBtn, 'Removing...' );
			try {
				const result = await ajaxPost( 'businora_api_key_delete', {
					nonce:    businoraData.nonces.api_key_save,
					provider,
				} );

				if ( ! result.success ) {
					window.businoraToast( result.data?.message || 'Failed to remove the saved key.', 'error' );
					return;
				}

				businoraData.hasKey[ provider ] = Boolean( result.data?.has_key );
				apiKeyInput.value = '';
				updateSavedKeyState( provider );
				const keyStatus = document.getElementById( 'businora-key-status' );
				if ( keyStatus ) {
					keyStatus.className   = 'businora-key-status';
					keyStatus.textContent = 'API key removed.';
				}
				window.businoraToast( result.data?.message || 'Saved API key removed.', 'success' );
			} catch {
				window.businoraToast( businoraData.i18n.error, 'error' );
			} finally {
				clearLoading( removeBtn );
			}
		} );
	}

	// ── Init ───────────────────────────────────────────────────────────────

	document.addEventListener( 'DOMContentLoaded', () => {
		if ( ! document.getElementById( 'businora-settings' ) ) {
			return;
		}

		initToggle( 'businora-license-toggle', 'businora-license-key-input' );
		initLicenseActivation();
		initLicenseDeactivation();
		initProviderSelection();
		initModelSelector();
		initApiKeySaving();
	} );

}() );
