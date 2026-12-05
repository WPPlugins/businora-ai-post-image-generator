/**
 * Businora - AI Post Image Generator — Account & Subscription JavaScript
 *
 * Handles:
 *   - Login / Register / Forgot Password form tabs toggles
 *   - AJAX account registration & login submission
 *   - JWT credentials local caching lifecycle
 *   - Sync counts, upgrade redirects, and sign outs
 */

(function () {
	'use strict';

	// ── Helpers ────────────────────────────────────────────────────────────

	/**
	 * Sets a button to loading state.
	 *
	 * @param {HTMLButtonElement} btn    The button element.
	 * @param {string}            label Loading label text.
	 */
	function setLoading(btn, label) {
		if (!btn) return;
		btn.disabled = true;
		if (!btn.dataset.originalText) {
			btn.dataset.originalText = btn.textContent.trim();
		}
		btn.textContent = label;
		btn.classList.add('is-loading');
	}

	/**
	 * Restores a button from loading state.
	 *
	 * @param {HTMLButtonElement} btn The button element.
	 */
	function clearLoading(btn) {
		if (!btn) return;
		btn.disabled = false;
		if (btn.dataset.originalText) {
			btn.textContent = btn.dataset.originalText;
			delete btn.dataset.originalText;
		}
		btn.classList.remove('is-loading');
	}

	/**
	 * Makes an AJAX POST request to admin-ajax.php.
	 *
	 * @param {string} action WP AJAX action name.
	 * @param {object} data   Additional POST data.
	 *
	 * @returns {Promise<object>} Parsed JSON response.
	 */
	async function ajaxPost(action, data = {}) {
		const body = new URLSearchParams({ action, ...data });

		try {
			const response = await fetch(businoraData.ajaxUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body,
			});

			return await response.json();
		} catch (err) {
			return {
				success: false,
				data: {
					message: businoraData?.i18n?.error || 'An unexpected error occurred. Please try again.',
				},
			};
		}
	}

	// ── Toggles & Tab Switching ─────────────────────────────────────────────

	function initAuthToggles() {
		const tabs = document.querySelectorAll('.businora-auth-tab');
		const forms = document.querySelectorAll('.businora-auth-form');
		const authTabs = document.querySelector('.businora-auth-tabs');
		const loginForm = document.getElementById('businora-auth-login-form');
		const forgotForm = document.getElementById('businora-auth-forgot-form');

		if (!tabs.length || !forms.length) {
			return;
		}

		tabs.forEach((tab) => {
			tab.addEventListener('click', () => {
				// Remove active tabs
				tabs.forEach((t) => t.classList.remove('businora-auth-tab--active'));
				tab.classList.add('businora-auth-tab--active');

				// Hide all forms
				forms.forEach((f) => f.classList.add('businora-is-hidden'));

				// Show target form
				const target = tab.dataset.target;
				const form = document.getElementById(`businora-auth-${target}-form`);
				if (form) {
					form.classList.remove('businora-is-hidden');
				}
			});
		});

		// Switch to Forgot Password — hide tabs
		document.querySelectorAll('.btn-forgot-password-toggle').forEach((btn) => {
			btn.addEventListener('click', () => {
				forms.forEach((f) => f.classList.add('businora-is-hidden'));
				if (forgotForm) {
					forgotForm.classList.remove('businora-is-hidden');
				}
				tabs.forEach((t) => t.classList.remove('businora-auth-tab--active'));
				authTabs?.classList.add('businora-is-hidden');
			});
		});

		// Back to Login from Forgot — restore tabs
		document.querySelectorAll('.btn-back-to-login').forEach((btn) => {
			btn.addEventListener('click', () => {
				forms.forEach((f) => f.classList.add('businora-is-hidden'));
				if (loginForm) {
					loginForm.classList.remove('businora-is-hidden');
				}
				// Restore tab bar and set Login as active
				authTabs?.classList.remove('businora-is-hidden');
				const loginTab = document.querySelector('.businora-auth-tab[data-target="login"]');
				if (loginTab) {
					loginTab.classList.add('businora-auth-tab--active');
				}
			});
		});
	}

	// ── Password Toggle ───────────────────────────────────────────────────

	function initPasswordToggles() {
		const toggles = document.querySelectorAll('.businora-password-toggle-visibility');
		toggles.forEach((toggle) => {
			const targetId = toggle.dataset.target;
			const input = document.getElementById(targetId);
			if (!input) {
				return;
			}

			toggle.addEventListener('click', () => {
				const isShowing = input.type === 'text';
				input.type = isShowing ? 'password' : 'text';
				toggle.setAttribute('aria-pressed', String(!isShowing));
				toggle.setAttribute('aria-label', isShowing ? 'Show password' : 'Hide password');

				const iconEye = toggle.querySelector('.icon-eye');
				const iconEyeOff = toggle.querySelector('.icon-eye-off');

				// Same show/hide class used everywhere (businora-admin.css).
				iconEye?.classList.toggle('businora-is-hidden', !isShowing);
				iconEyeOff?.classList.toggle('businora-is-hidden', isShowing);
			});
		});
	}

	// ── AJAX Action Form Handlers ──────────────────────────────────────────

	function initAuthSubmissions() {
		const loginForm = document.getElementById('businora-auth-login-form');
		const registerForm = document.getElementById('businora-auth-register-form');
		const forgotForm = document.getElementById('businora-auth-forgot-form');

		// 1. User Login
		if (loginForm) {
			loginForm.addEventListener('submit', async (e) => {
				e.preventDefault();
				const btn = loginForm.querySelector('button[type="submit"]');
				const email = loginForm.querySelector('#login-email')?.value.trim() ?? '';
				const pass = loginForm.querySelector('#login-password')?.value ?? '';

				setLoading(btn, 'Signing In...');

				try {
					const response = await ajaxPost('businora_account_login', {
						nonce: businoraData.nonces.account_login,
						email: email,
						password: pass,
					});

					if (response.success) {
						window.businoraToast(response.data?.message ?? 'Logged in successfully!', 'success');
						setTimeout(() => window.location.reload(), 350);
					} else {
						window.businoraToast(response.data?.message ?? 'Login failed. Please check your credentials.', 'error');
						clearLoading(btn);
					}
				} catch {
					window.businoraToast(businoraData.i18n.error, 'error');
					clearLoading(btn);
				}
			});
		}

		// 2. User Registration
		if (registerForm) {
			let hasSentOtp = false;

			const fieldsWrapper = document.getElementById('businora-register-fields-wrapper');
			const otpSection = document.getElementById('businora-register-otp-wrapper') || document.getElementById('businora-register-otp-section');
			const cancelBtn = document.getElementById('businora-register-cancel-otp-btn');
			const submitBtn = document.getElementById('businora-register-submit-btn') || registerForm.querySelector('button[type="submit"]');

			// Handle changing details back to step 1
			if (cancelBtn) {
				cancelBtn.addEventListener('click', () => {
					hasSentOtp = false;
					fieldsWrapper?.classList.remove('businora-is-hidden');
					otpSection?.classList.add('businora-is-hidden');
					const otpInput = registerForm.querySelector('#register-otp');
					if (otpInput) {
						otpInput.required = false;
						otpInput.value = '';
					}
					if (submitBtn) {
						submitBtn.textContent = 'Request Verification Code';
					}
				});
			}

			// Handle resending verification OTP code
			const resendBtn = document.getElementById('businora-register-resend-btn');
			if (resendBtn) {
				resendBtn.addEventListener('click', async () => {
					const email = registerForm.querySelector('#register-email')?.value.trim() ?? '';
					if (!email) {
						window.businoraToast('Email address is required.', 'warning');
						return;
					}

					setLoading(resendBtn, 'Resending...');
					try {
						const response = await ajaxPost('businora_account_send_otp', {
							nonce: businoraData.nonces.account_register,
							email: email,
						});

						if (response.success) {
							window.businoraToast(response.data?.message ?? 'New verification code sent!', 'success');
						} else {
							window.businoraToast(response.data?.message ?? 'Failed to resend code.', 'error');
						}
					} catch {
						window.businoraToast(businoraData.i18n.error, 'error');
					} finally {
						clearLoading(resendBtn);
					}
				});
			}

			registerForm.addEventListener('submit', async (e) => {
				e.preventDefault();
				const name = registerForm.querySelector('#register-name')?.value.trim() ?? '';
				const email = registerForm.querySelector('#register-email')?.value.trim() ?? '';
				const pass = registerForm.querySelector('#register-password')?.value ?? '';

				if (!name || !email || !pass) {
					window.businoraToast('All details are required.', 'warning');
					return;
				}

				if (pass.length < 8) {
					window.businoraToast('Password must be at least 8 characters long.', 'warning');
					return;
				}

				if (!hasSentOtp) {
					// Step 1: Send registration OTP
					setLoading(submitBtn, 'Sending code...');

					try {
						const response = await ajaxPost('businora_account_send_otp', {
							nonce: businoraData.nonces.account_register,
							email: email,
						});

						if (response.success) {
							window.businoraToast(response.data?.message ?? 'Verification code sent!', 'success');
							hasSentOtp = true;
							fieldsWrapper?.classList.add('businora-is-hidden');
							otpSection?.classList.remove('businora-is-hidden');
							cancelBtn?.classList.remove('businora-is-hidden');
							if (submitBtn) {
								submitBtn.textContent = 'Verify & Register';
							}
							const otpInput = registerForm.querySelector('#register-otp');
							if (otpInput) {
								otpInput.value = '';
								otpInput.required = true;
								otpInput.focus();
							}
						} else {
							window.businoraToast(response.data?.message ?? 'Failed to send verification code.', 'error');
						}
					} catch {
						window.businoraToast(businoraData.i18n.error, 'error');
					} finally {
						clearLoading(submitBtn);
						if (!hasSentOtp && submitBtn) {
							submitBtn.textContent = 'Request Verification Code';
						}
					}
				} else {
					// Step 2: Verify OTP and Register
					const otpInput = registerForm.querySelector('#register-otp');
					const otp = otpInput?.value.trim() ?? '';
					const verifyBtn = document.getElementById('businora-register-verify-btn') || submitBtn;

					if (! /^\d{6}$/.test(otp)) {
						window.businoraToast('Please enter a valid 6-digit code.', 'warning');
						otpInput?.focus();
						return;
					}

					setLoading(verifyBtn, 'Verifying...');

					try {
						const response = await ajaxPost('businora_account_register', {
							nonce: businoraData.nonces.account_register,
							name: name,
							email: email,
							password: pass,
							otp: otp,
						});

						if (response.success) {
							window.businoraToast(response.data?.message ?? 'Account registered successfully!', 'success');
							setTimeout(() => window.location.reload(), 1200);
						} else {
							window.businoraToast(response.data?.message ?? 'Failed to register account.', 'error');
							clearLoading(verifyBtn);
						}
					} catch {
						window.businoraToast(businoraData.i18n.error, 'error');
						clearLoading(verifyBtn);
					}
				}
			});
		}

		// 3. User Forgot Password (2-step OTP flow)
		if (forgotForm) {
			let forgotOtpSent = false;
			let forgotEmail = '';

			const forgotOtpSection = document.getElementById('businora-forgot-step-2');
			const forgotEmailWrapper = document.getElementById('businora-forgot-step-1');
			const forgotCancelBtn = document.getElementById('businora-forgot-cancel-btn');
			const forgotToLoginBtn = document.getElementById('businora-forgot-to-login-btn');
			const forgotEmailNotice = document.getElementById('businora-forgot-email-sent-notice');
			const forgotSentEmail = document.getElementById('businora-forgot-sent-email');
			const forgotSubmitBtn = document.getElementById('businora-forgot-submit-btn');

			// "← Back" button — go back to Step 1
			if (forgotCancelBtn) {
				forgotCancelBtn.addEventListener('click', () => {
					forgotOtpSent = false;
					forgotEmailWrapper?.classList.remove('businora-is-hidden');
					forgotOtpSection?.classList.add('businora-is-hidden');
					forgotEmailNotice?.classList.add('businora-is-hidden');
					forgotToLoginBtn?.classList.remove('businora-is-hidden');
					forgotCancelBtn.classList.add('businora-is-hidden');
					if (forgotSubmitBtn) {
						forgotSubmitBtn.textContent = 'Send Reset Code';
					}
				});
			}

			forgotForm.addEventListener('submit', async (e) => {
				e.preventDefault();

				if (!forgotOtpSent) {
					// Step 1: Send OTP to email
					const emailInput = forgotForm.querySelector('#forgot-email');
					forgotEmail = emailInput?.value.trim() ?? '';

					if (!forgotEmail) {
						window.businoraToast('Please enter your email address.', 'warning');
						return;
					}

					setLoading(forgotSubmitBtn, 'Sending...');

					try {
						const response = await ajaxPost('businora_account_forgot_password', {
							nonce: businoraData.nonces.account_forgot_password,
							email: forgotEmail,
						});

						if (response.success) {
							window.businoraToast(response.data?.message ?? 'Reset code sent!', 'success');
							forgotOtpSent = true;
							forgotEmailWrapper?.classList.add('businora-is-hidden');
							forgotOtpSection?.classList.remove('businora-is-hidden');
							forgotCancelBtn?.classList.remove('businora-is-hidden');
							forgotToLoginBtn?.classList.add('businora-is-hidden');
							// Show email confirmation notice
							if (forgotSentEmail) {
								forgotSentEmail.textContent = forgotEmail;
							}
							forgotEmailNotice?.classList.remove('businora-is-hidden');
							if (forgotSubmitBtn) {
								forgotSubmitBtn.textContent = 'Set New Password';
							}
							const otpInput = forgotForm.querySelector('#forgot-otp');
							if (otpInput) {
								otpInput.value = '';
								otpInput.focus();
							}
						} else {
							window.businoraToast(response.data?.message ?? 'Failed to send reset code.', 'error');
						}
					} catch {
						window.businoraToast(businoraData.i18n.error, 'error');
					} finally {
						clearLoading(forgotSubmitBtn);
						if (!forgotOtpSent && forgotSubmitBtn) {
							forgotSubmitBtn.textContent = 'Send Reset Code';
						} else if (forgotOtpSent && forgotSubmitBtn) {
							forgotSubmitBtn.textContent = 'Set New Password';
						}
					}

				} else {
					// Step 2: Verify OTP + set new password
					const otp = forgotForm.querySelector('#forgot-otp')?.value.trim() ?? '';
					const newPassword = forgotForm.querySelector('#forgot-new-password')?.value ?? '';

					if (! /^\d{6}$/.test(otp)) {
						window.businoraToast('Please enter the 6-digit code from your email.', 'warning');
						forgotForm.querySelector('#forgot-otp')?.focus();
						return;
					}

					if (newPassword.length < 8) {
						window.businoraToast('New password must be at least 8 characters.', 'warning');
						forgotForm.querySelector('#forgot-new-password')?.focus();
						return;
					}

					setLoading(forgotSubmitBtn, 'Resetting...');

					try {
						const response = await ajaxPost('businora_account_reset_password', {
							nonce: businoraData.nonces.account_forgot_password,
							email: forgotEmail,
							otp: otp,
							new_password: newPassword,
						});

						if (response.success) {
							window.businoraToast(response.data?.message ?? 'Password reset! You can now log in.', 'success');
							// Switch back to login form after success
							setTimeout(() => {
								const loginTab = document.querySelector('.businora-auth-tab[data-target="login"]');
								if (loginTab) {
									loginTab.click();
								}
								// Pre-fill email on login form
								const loginEmailInput = document.getElementById('login-email');
								if (loginEmailInput) {
									loginEmailInput.value = forgotEmail;
								}
							}, 1200);
						} else {
							window.businoraToast(response.data?.message ?? 'Failed to reset password.', 'error');
							clearLoading(forgotSubmitBtn);
							if (forgotSubmitBtn) {
								forgotSubmitBtn.textContent = 'Set New Password';
							}
						}
					} catch {
						window.businoraToast(businoraData.i18n.error, 'error');
						clearLoading(forgotSubmitBtn);
						if (forgotSubmitBtn) {
							forgotSubmitBtn.textContent = 'Set New Password';
						}
					}
				}
			});
		}
	}


	// ── Logged In Dashboard Controls ────────────────────────────────────────

	function initProfileControls() {
		const logoutBtn = document.getElementById('businora-account-logout-btn');
		const syncBtn = document.getElementById('businora-account-sync-btn');
		const upgradeBtn = document.getElementById('businora-account-upgrade-btn');
		const manageBtn = document.getElementById('businora-account-manage-btn');

		// 1. Sign Out
		if (logoutBtn) {
			logoutBtn.addEventListener('click', async () => {
				setLoading(logoutBtn, 'Signing Out...');
				try {
					const response = await ajaxPost('businora_account_logout', {
						nonce: businoraData.nonces.account_logout,
					});

					window.businoraToast(response.data?.message ?? 'Signed out successfully.', 'info');
					setTimeout(() => window.location.reload(), 1200);
				} catch {
					window.businoraToast(businoraData.i18n.error, 'error');
					clearLoading(logoutBtn);
				}
			});
		}
		// 2. Sync Status & Limits
		if (syncBtn) {
			syncBtn.addEventListener('click', async () => {
				setLoading(syncBtn, 'Syncing...');
				try {
					const response = await ajaxPost('businora_account_sync', {
						nonce: businoraData.nonces.account_sync,
						force: 1,
					});

					if (response.success) {
						window.businoraToast(response.data?.message ?? 'Account synchronized successfully.', 'success');
						setTimeout(() => window.location.reload(), 800);
					} else {
						window.businoraToast(response.data?.message ?? 'Failed to sync account.', 'error');
						clearLoading(syncBtn);
					}
				} catch {
					window.businoraToast(businoraData.i18n.error, 'error');
					clearLoading(syncBtn);
				}
			});
		}



		// 3. Billing & Portals (Upgrade / Manage)
		document.querySelectorAll('.btn-upgrade-tier').forEach((btn) => {
			btn.addEventListener('click', async () => {
				const selectedPlan = btn.dataset.plan || 'pro';
				setLoading(btn, 'Redirecting...');
				try {
					const response = await ajaxPost('businora_billing_checkout', {
						nonce: businoraData.nonces.billing_checkout,
						plan: selectedPlan,
					});

					if (response.success && response.data?.url) {
						window.open( response.data.url, '_blank' );
						clearLoading(btn);
					} else {
						window.businoraToast(response.data?.message ?? 'Failed to open the checkout page.', 'error');
						clearLoading(btn);
					}
				} catch {
					window.businoraToast(businoraData.i18n.error, 'error');
					clearLoading(btn);
				}
			});
		});

		const manageBtns = document.querySelectorAll( '#businora-account-manage-btn, .businora-billing-portal-btn' );
		manageBtns.forEach( ( btn ) => {
			btn.addEventListener( 'click', async () => {
				setLoading( btn, 'Redirecting...' );
				try {
					const response = await ajaxPost( 'businora_billing_portal', {
						nonce: businoraData.nonces.billing_portal,
					} );

					if ( response.success && response.data?.url ) {
						window.open( response.data.url, '_blank' );
						clearLoading( btn );
					} else {
						window.businoraToast( response.data?.message ?? 'Failed to open the billing portal.', 'error' );
						clearLoading( btn );
					}
				} catch {
					window.businoraToast( businoraData.i18n.error, 'error' );
					clearLoading( btn );
				}
			} );
		} );

		// 4. Downgrade Plan
		const downgradeBtn = document.getElementById('businora-account-downgrade-btn');
		if (downgradeBtn) {
			downgradeBtn.addEventListener('click', () => {
				if ( typeof window.showConfirmModal === 'function' ) {
					window.showConfirmModal(
						'Downgrade Plan',
						'Are you sure you want to cancel your Pro membership and downgrade to the Free Plan? You can continue generating unlimited images with your own API key.',
						'Downgrade',
						async () => {
							setLoading(downgradeBtn, 'Downgrading...');
							try {
								const response = await ajaxPost('businora_billing_downgrade', {
									nonce: businoraData.nonces.billing_downgrade,
								});

								if (response.success) {
									window.businoraToast(response.data?.message ?? 'Downgraded successfully.', 'success');
									setTimeout(() => window.location.reload(), 1200);
								} else {
									window.businoraToast(response.data?.message ?? 'Failed to downgrade.', 'error');
									clearLoading(downgradeBtn);
								}
							} catch {
								window.businoraToast(businoraData.i18n.error, 'error');
								clearLoading(downgradeBtn);
							}
						}
					);
				} else {
					if ( confirm( 'Are you sure you want to cancel your Pro membership and downgrade to the Free Plan? You can continue generating unlimited images with your own API key.' ) ) {
						(async () => {
							setLoading(downgradeBtn, 'Downgrading...');
							try {
								const response = await ajaxPost('businora_billing_downgrade', {
									nonce: businoraData.nonces.billing_downgrade,
								});

								if (response.success) {
									window.businoraToast(response.data?.message ?? 'Downgraded successfully.', 'success');
									setTimeout(() => window.location.reload(), 1200);
								} else {
									window.businoraToast(response.data?.message ?? 'Failed to downgrade.', 'error');
									clearLoading(downgradeBtn);
								}
							} catch {
								window.businoraToast(businoraData.i18n.error, 'error');
								clearLoading(downgradeBtn);
							}
						})();
					}
				}
			});
		}
	}

	// ── Init ───────────────────────────────────────────────────────────────

	document.addEventListener('DOMContentLoaded', () => {
		if (!document.getElementById('businora-account-page')) {
			return;
		}

		initAuthToggles();
		initPasswordToggles();
		initAuthSubmissions();
		initProfileControls();

		// Auto-sync if redirected back from checkout portal successfully
		const urlParams = new URLSearchParams(window.location.search);
		if (urlParams.has('upgrade_success')) {
			// Remove the parameter from URL to avoid repeated syncs on manual refresh
			const cleanUrl = window.location.pathname + '?page=businora-account';
			window.history.replaceState({}, document.title, cleanUrl);

			(async function () {
				window.businoraToast('Verifying subscription...', 'info');
				try {
					const response = await ajaxPost('businora_account_sync', {
						nonce: businoraData.nonces.account_sync,
						force: 1,
					});
					if (response.success) {
						window.businoraToast('Subscription verified successfully!', 'success');
						setTimeout(() => window.location.reload(), 1200);
					} else {
						window.location.reload();
					}
				} catch {
					window.location.reload();
				}
			}());
		}
	});

}());
