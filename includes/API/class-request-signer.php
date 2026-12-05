<?php
/**
 * HMAC-SHA256 request signing for Plugin B API calls.
 *
 * @package Businora\ImageGenerator\API
 */

namespace Businora\ImageGenerator\API;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Request signer.
 *
 * Signs outbound requests to Plugin B using HMAC-SHA256.
 *
 * Signing string format (matches Plugin B's verification):
 *   "{X-Request-ID}:{X-Timestamp}:{JSON_BODY}"
 *
 * The HMAC secret is the shared secret exchanged during license activation,
 * stored locally in wp_options (not in plaintext — stored as-is since it is
 * already a random high-entropy value from Plugin B, not user input).
 *
 * GET requests have an empty body component: "{request_id}:{timestamp}:"
 */
class RequestSigner {

	// ── Public API ────────────────────────────────────────────────────────────

	/**
	 * Signs a request and returns the HMAC-SHA256 signature.
	 *
	 * @param string $request_id UUID v4 — the X-Request-ID header value.
	 * @param string $timestamp  Unix timestamp string — the X-Timestamp header value.
	 * @param string $body_json  JSON-encoded request body (empty string for GET).
	 *
	 * @return string Hex-encoded HMAC-SHA256 signature, or empty string if secret is missing.
	 */
	public function sign( string $request_id, string $timestamp, string $body_json = '' ): string {
		$secret = $this->get_secret();

		if ( '' === $secret ) {
			// Secret not yet available (license not activated). Return empty.
			// ServerClient will still send the header; Plugin B will reject unsigned requests.
			return '';
		}

		$signing_string = $request_id . ':' . $timestamp . ':' . $body_json;

		return hash_hmac( 'sha256', $signing_string, $secret );
	}

	/**
	 * Verifies an HMAC-SHA256 signature against a locally re-computed value.
	 *
	 * Used internally for testing and debugging only — Plugin B is the authoritative
	 * verifier on the server side.
	 *
	 * @param string $request_id        UUID v4.
	 * @param string $timestamp         Unix timestamp string.
	 * @param string $body_json         JSON-encoded body.
	 * @param string $received_signature The signature to verify against.
	 *
	 * @return bool True if the signature matches.
	 */
	public function verify( string $request_id, string $timestamp, string $body_json, string $received_signature ): bool {
		$expected = $this->sign( $request_id, $timestamp, $body_json );

		if ( '' === $expected ) {
			return false;
		}

		// Always use hash_equals() — timing-safe comparison.
		return hash_equals( $expected, $received_signature );
	}

	// ── Private Helpers ───────────────────────────────────────────────────────

	/**
	 * Returns the HMAC shared secret from wp_options.
	 *
	 * @return string The secret, or empty string if not yet set.
	 */
	private function get_secret(): string {
		return (string) get_option( 'businora_hmac_secret', '' );
	}
}
