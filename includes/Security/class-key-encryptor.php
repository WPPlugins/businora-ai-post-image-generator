<?php
/**
 * Authenticated encryption (AES-256-GCM) for API keys.
 *
 * @package Businora\ImageGenerator\Security
 */

namespace Businora\ImageGenerator\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * API key encryptor.
 *
 * Format: `enc:v2:` + base64( iv[12] . tag[16] . ciphertext ), AES-256-GCM.
 * GCM authenticates the data, so any tampering or a wrong key is detected.
 *
 * Two independent keys, one per purpose:
 *   - Storage (wp_options on this site): derived from this installation's
 *     auth salt and site URL. Values cannot be read on another site.
 *   - Transmission (to the Businora server): derived from this site's own
 *     signing secret, issued by the server on login / connect / token refresh.
 *     Must match Businora\Server\Security\KeyDecryptor on the server.
 *
 * Values saved by earlier versions (`enc:AES256:`, AES-256-CBC) are still read
 * and are re-encrypted in the new format automatically on first use.
 */
class KeyEncryptor {

	/**
	 * Current authenticated format prefix.
	 */
	const PREFIX = 'enc:v2:';

	/**
	 * Legacy AES-256-CBC prefix (read-only).
	 */
	const LEGACY_PREFIX = 'enc:AES256:';

	/**
	 * Kept for backward compatibility with code referencing the old constant.
	 */
	const STORAGE_PREFIX = self::PREFIX;

	/**
	 * AEAD cipher and sizes.
	 */
	const CIPHER     = 'aes-256-gcm';
	const IV_LENGTH  = 12;
	const TAG_LENGTH = 16;

	/**
	 * Key-derivation contexts. TRANSMISSION_CONTEXT must match the server.
	 */
	const STORAGE_CONTEXT      = 'businora/client-storage/v2';
	const TRANSMISSION_CONTEXT = 'businora/api-key-transmission/v2';

	// ── Storage ──────────────────────────────────────────────────────────────

	/**
	 * Encrypts a value for storage in wp_options.
	 *
	 * @param string $plaintext The value to encrypt.
	 *
	 * @return string Encrypted value, or empty string on failure.
	 */
	public static function encrypt( string $plaintext ): string {
		if ( '' === $plaintext ) {
			return '';
		}

		return self::seal( $plaintext, self::storage_key(), self::STORAGE_CONTEXT );
	}

	/**
	 * Decrypts a stored value (current or legacy format).
	 *
	 * @param string $stored The stored encrypted value.
	 *
	 * @return string Plaintext, or empty string on failure.
	 */
	public static function decrypt( string $stored ): string {
		if ( str_starts_with( $stored, self::PREFIX ) ) {
			return self::open( $stored, self::storage_key(), self::STORAGE_CONTEXT );
		}

		if ( str_starts_with( $stored, self::LEGACY_PREFIX ) ) {
			return self::decrypt_legacy_cbc( $stored );
		}

		return '';
	}

	/**
	 * Returns the decrypted key for a provider, upgrading legacy values in place.
	 *
	 * @param string $provider Provider slug (e.g., 'openai', 'gemini').
	 *
	 * @return string Decrypted API key, or empty string.
	 */
	public static function get_plaintext_key( string $provider ): string {
		$option = 'businora_api_key_' . sanitize_key( $provider );
		$stored = (string) get_option( $option, '' );
		$plain  = self::decrypt( $stored );

		if ( '' !== $plain && str_starts_with( $stored, self::LEGACY_PREFIX ) ) {
			$upgraded = self::encrypt( $plain );
			if ( '' !== $upgraded ) {
				update_option( $option, $upgraded, false );
			}
		}

		return $plain;
	}

	/**
	 * Encrypts and saves an API key for a provider.
	 *
	 * @param string $provider  Provider slug.
	 * @param string $plaintext Plaintext API key.
	 *
	 * @return bool True on success.
	 */
	public static function save_key( string $provider, string $plaintext ): bool {
		$provider = sanitize_key( $provider );

		// An already-encrypted value means "keep the existing key".
		if ( self::is_encrypted( $plaintext ) ) {
			return true;
		}

		$encrypted = self::encrypt( $plaintext );

		if ( '' === $encrypted && '' !== $plaintext ) {
			return false;
		}

		return update_option( 'businora_api_key_' . $provider, $encrypted, false );
	}

	/**
	 * Whether a value is in any encrypted format this class produces.
	 *
	 * @param string $value Candidate value.
	 *
	 * @return bool
	 */
	public static function is_encrypted( string $value ): bool {
		return str_starts_with( $value, self::PREFIX ) || str_starts_with( $value, self::LEGACY_PREFIX );
	}

	// ── Transmission ─────────────────────────────────────────────────────────

	/**
	 * Encrypts a saved provider key for transmission to the Businora server.
	 *
	 * @param string $provider Provider slug.
	 *
	 * @return string Transmission payload, or empty string.
	 */
	public static function get_for_transmission( string $provider ): string {
		return self::encrypt_for_transmission( self::get_plaintext_key( $provider ) );
	}

	/**
	 * Encrypts a plaintext key for transmission (e.g. to verify a newly typed key).
	 *
	 * @param string $plaintext Plaintext API key.
	 *
	 * @return string Transmission payload, or empty string when this site has no signing secret.
	 */
	public static function encrypt_for_transmission( string $plaintext ): string {
		$site_secret = (string) get_option( 'businora_hmac_secret', '' );

		if ( '' === $plaintext || '' === $site_secret ) {
			return '';
		}

		return self::seal( $plaintext, hash_hmac( 'sha256', self::TRANSMISSION_CONTEXT, $site_secret, true ), self::TRANSMISSION_CONTEXT );
	}

	// ── Internals ────────────────────────────────────────────────────────────

	/**
	 * Encrypts and authenticates.
	 *
	 * @param string $plaintext Data.
	 * @param string $key       32-byte key.
	 * @param string $aad       Additional authenticated data (purpose label).
	 *
	 * @return string `enc:v2:` payload, or empty string.
	 */
	private static function seal( string $plaintext, string $key, string $aad ): string {
		$iv         = random_bytes( self::IV_LENGTH );
		$tag        = '';
		$ciphertext = openssl_encrypt( $plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, $aad, self::TAG_LENGTH );

		if ( false === $ciphertext ) {
			return '';
		}

		return self::PREFIX . base64_encode( $iv . $tag . $ciphertext );
	}

	/**
	 * Verifies and decrypts.
	 *
	 * @param string $payload `enc:v2:` payload.
	 * @param string $key     32-byte key.
	 * @param string $aad     Additional authenticated data.
	 *
	 * @return string Plaintext, or empty string if verification fails.
	 */
	private static function open( string $payload, string $key, string $aad ): string {
		$raw = base64_decode( substr( $payload, strlen( self::PREFIX ) ), true );

		if ( false === $raw || strlen( $raw ) <= self::IV_LENGTH + self::TAG_LENGTH ) {
			return '';
		}

		$plaintext = openssl_decrypt(
			substr( $raw, self::IV_LENGTH + self::TAG_LENGTH ),
			self::CIPHER,
			$key,
			OPENSSL_RAW_DATA,
			substr( $raw, 0, self::IV_LENGTH ),
			substr( $raw, self::IV_LENGTH, self::TAG_LENGTH ),
			$aad
		);

		return false === $plaintext ? '' : $plaintext;
	}

	/**
	 * Reads a value saved by versions before 1.0.0 final (AES-256-CBC).
	 *
	 * @param string $stored Legacy payload.
	 *
	 * @return string Plaintext, or empty string.
	 */
	private static function decrypt_legacy_cbc( string $stored ): string {
		$raw = base64_decode( substr( $stored, strlen( self::LEGACY_PREFIX ) ), true );

		if ( false === $raw || strlen( $raw ) <= 16 ) {
			return '';
		}

		$key       = substr( hash( 'sha256', wp_salt( 'auth' ) . get_site_url(), true ), 0, 32 );
		$plaintext = openssl_decrypt( substr( $raw, 16 ), 'AES-256-CBC', $key, OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );

		return false === $plaintext ? '' : $plaintext;
	}

	/**
	 * Storage key, unique to this installation.
	 *
	 * Migrating encrypted values to another site requires re-entering them.
	 *
	 * @return string 32-byte key.
	 */
	private static function storage_key(): string {
		return hash_hmac( 'sha256', self::STORAGE_CONTEXT . '|' . get_site_url(), wp_salt( 'auth' ), true );
	}
}
