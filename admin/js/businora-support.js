/**
 * Help & Support page: copies the system report to the clipboard.
 *
 * Expects `businoraSupport.i18n.copied` (localized via wp_localize_script).
 *
 * @package Businora\ImageGenerator
 */
( function () {
	'use strict';

	function init() {
		var copyBtn  = document.getElementById( 'businora-copy-report-btn' );
		var reportEl = document.getElementById( 'businora-system-report' );

		if ( ! copyBtn || ! reportEl ) {
			return;
		}

		var copiedLabel = ( window.businoraSupport && window.businoraSupport.i18n && window.businoraSupport.i18n.copied ) || 'Copied!';

		copyBtn.addEventListener( 'click', function () {
			var originalText = copyBtn.textContent;

			var showCopied = function () {
				copyBtn.textContent = copiedLabel;
				copyBtn.disabled    = true;

				setTimeout( function () {
					copyBtn.textContent = originalText;
					copyBtn.disabled    = false;
				}, 1500 );
			};

			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( reportEl.value ).then( showCopied, function () {
					reportEl.select();
					document.execCommand( 'copy' );
					showCopied();
				} );
				return;
			}

			reportEl.select();
			document.execCommand( 'copy' );
			showCopied();
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
