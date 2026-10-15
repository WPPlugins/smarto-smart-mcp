<?php
/**
 * Encrypted storage of AI provider API keys.
 *
 * Keys are encrypted with sodium_crypto_secretbox. The 32-byte key is
 * derived (SHA-256) from the site's auth + secure_auth salts, so the
 * ciphertext is useless without wp-config.php values.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Settings;

/**
 * Encrypts and decrypts provider API keys.
 */
class Api_Key_Manager {

	/**
	 * Option name storing encrypted keys.
	 */
	private const OPTION_NAME = 'smartmcp_api_keys';

	/**
	 * Singleton instance.
	 *
	 * @var Api_Key_Manager|null
	 */
	private static ?Api_Key_Manager $instance = null;

	/**
	 * Get the singleton instance.
	 */
	public static function get_instance(): Api_Key_Manager {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Derive a stable 32-byte encryption key from site salts.
	 */
	private function derive_key(): string {
		$material = (string) wp_salt( 'auth' ) . (string) wp_salt( 'secure_auth' ) . 'smart-mcp';

		return hash( 'sha256', $material, true );
	}

	/**
	 * Encrypt a plaintext API key.
	 *
	 * @param string $plaintext Plaintext key.
	 * @return string Base64 "nonce:ciphertext".
	 */
	public function encrypt( string $plaintext ): string {
		$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = sodium_crypto_secretbox( $plaintext, $nonce, $this->derive_key() );

		return base64_encode( $nonce . $cipher );
	}

	/**
	 * Decrypt a stored API key.
	 *
	 * @param string $stored Base64 "nonce:ciphertext".
	 * @return string Plaintext key, or empty string on failure.
	 */
	public function decrypt( string $stored ): string {
		$raw = base64_decode( $stored, true );
		if ( false === $raw || strlen( $raw ) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}

		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		$plain = sodium_crypto_secretbox_open( $cipher, $nonce, $this->derive_key() );

		return false === $plain ? '' : $plain;
	}

	/**
	 * Save a plaintext API key for a provider.
	 *
	 * @param string $provider  Provider id (e.g. 'openai').
	 * @param string $plaintext Plaintext key.
	 */
	public function save_key( string $provider, string $plaintext ): void {
		$keys              = $this->get_stored_keys();
		$keys[ $provider ] = $this->encrypt( $plaintext );
		update_option( self::OPTION_NAME, $keys );
	}

	/**
	 * Delete the stored key for a provider.
	 *
	 * @param string $provider Provider id.
	 */
	public function delete_key( string $provider ): void {
		$keys = $this->get_stored_keys();
		unset( $keys[ $provider ] );
		update_option( self::OPTION_NAME, $keys );
	}

	/**
	 * Retrieve the plaintext key for a provider.
	 *
	 * @param string $provider Provider id.
	 * @return string Plaintext, or empty string when unset.
	 */
	public function get_key( string $provider ): string {
		$stored = $this->get_stored_keys();

		return isset( $stored[ $provider ] ) ? $this->decrypt( $stored[ $provider ] ) : '';
	}

	/**
	 * Whether a provider has a stored key.
	 *
	 * @param string $provider Provider id.
	 */
	public function has_key( string $provider ): bool {
		return '' !== $this->get_key( $provider );
	}

	/**
	 * Get all stored encrypted keys.
	 *
	 * @return array<string, string>
	 */
	private function get_stored_keys(): array {
		$keys = get_option( self::OPTION_NAME, array() );

		return is_array( $keys ) ? $keys : array();
	}
}
