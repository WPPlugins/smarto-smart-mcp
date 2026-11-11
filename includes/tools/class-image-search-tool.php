<?php
/**
 * Image search tool (Pixabay and Openverse).
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use SmartMCP\Settings\Api_Key_Manager;
use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds free images on Pixabay (when the site owner saved a Pixabay API key)
 * or Openverse (run by WordPress.org), so the AI gets real image URLs instead
 * of guessing them.
 */
class Image_Search_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'upload_files';
		$this->risk       = self::RISK_LOW;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'image_search';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Find free photos when the user wants an image but gave no URL: Pixabay when a Pixabay key is saved in Smart MCP settings, otherwise Openverse (WordPress.org). Upload one with media_upload, passing its caption as the credit.', 'smarto-smart-mcp' );
	}

	/**
	 * Parameter schema.
	 *
	 * @return array<string, mixed>
	 */
	public function get_parameters(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'query'  => array(
					'type'        => 'string',
					'description' => __( 'What the image should show, in a few English words, e.g. "san diego beach".', 'smarto-smart-mcp' ),
				),
				'source' => array(
					'type'        => 'string',
					'enum'        => array( 'auto', 'pixabay', 'openverse' ),
					'description' => __( 'Where to search. auto (default) uses Pixabay when its key is saved.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'query' ),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user     Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		$query = sanitize_text_field( (string) ( $arguments['query'] ?? '' ) );
		if ( '' === $query ) {
			return $this->error( __( 'Describe the image to search for.', 'smarto-smart-mcp' ) );
		}

		$source  = sanitize_key( (string) ( $arguments['source'] ?? 'auto' ) );
		$has_key = '' !== self::pixabay_key();
		$note    = '';
		if ( 'pixabay' === $source && ! $has_key ) {
			$note   = __( 'No Pixabay key is saved, so Openverse was used. The user can add a free Pixabay API key in Smart MCP > Settings.', 'smarto-smart-mcp' );
			$source = 'openverse';
		} elseif ( 'openverse' !== $source ) {
			$source = $has_key ? 'pixabay' : 'openverse';
		}

		$images = 'pixabay' === $source ? self::pixabay_search( $query ) : self::openverse_search( $query );
		$words  = preg_split( '/\s+/', $query );
		if ( array() === $images && count( $words ) > 2 ) {
			// Long searches often find nothing; try the first two words.
			$query  = implode( ' ', array_slice( $words, 0, 2 ) );
			$images = 'pixabay' === $source ? self::pixabay_search( $query ) : self::openverse_search( $query );
		}
		if ( is_string( $images ) ) {
			return $this->error( $images );
		}
		if ( ! $images ) {
			return $this->error( __( 'No images found. Try other words, or ask the user for an image URL.', 'smarto-smart-mcp' ) );
		}

		return $this->success(
			array(
				'source' => $source,
				'images' => $images,
				'note'   => trim( __( 'Pick the best match and upload it with media_upload, passing its caption so the creator is credited. If an upload fails, try the next image in this list.', 'smarto-smart-mcp' ) . ' ' . $note ),
			)
		);
	}

	/**
	 * The saved Pixabay API key, or an empty string.
	 */
	public static function pixabay_key(): string {
		return Api_Key_Manager::get_instance()->get_key( 'pixabay' );
	}

	/**
	 * Look up one Pixabay image by the ID in its page URL.
	 *
	 * @param int $id Pixabay image ID.
	 * @return array<string, string>|string Image, or an error message.
	 */
	public static function pixabay_image( int $id ) {
		if ( '' === self::pixabay_key() ) {
			return __( 'Pixabay page links need a free Pixabay API key in Smart MCP > Settings. Without it, use image_search or ask the user for another image URL.', 'smarto-smart-mcp' );
		}
		$data = self::get_json(
			add_query_arg(
				array(
					'key' => rawurlencode( self::pixabay_key() ),
					'id'  => $id,
				),
				'https://pixabay.com/api/'
			)
		);
		if ( is_string( $data ) ) {
			return $data;
		}
		if ( empty( $data['hits'][0] ) || ! is_array( $data['hits'][0] ) ) {
			return __( 'That Pixabay image was not found.', 'smarto-smart-mcp' );
		}
		return self::pixabay_item( $data['hits'][0] );
	}

	/**
	 * Fetch JSON, cached for a day (Pixabay asks API users to cache results for 24 hours).
	 *
	 * @param string $url URL.
	 * @return array<string, mixed>|string Data, or an error message.
	 */
	private static function get_json( string $url ) {
		$cache_key = 'smartmcp_img_' . md5( $url );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$response = wp_remote_get( $url, array( 'timeout' => 15 ) );
		if ( is_wp_error( $response ) ) {
			return $response->get_error_message();
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 400 === $code && false !== strpos( $url, 'pixabay.com' ) ) {
			$body = (string) wp_remote_retrieve_body( $response );
			if ( false !== stripos( $body, 'does not exist' ) ) {
				return __( 'That Pixabay image does not exist. Check the link, or use image_search.', 'smarto-smart-mcp' );
			}
			return __( 'Pixabay refused the request. The API key may be wrong: ask the user to check it in Smart MCP > Settings.', 'smarto-smart-mcp' );
		}
		if ( 200 !== $code ) {
			return __( 'The image search is not available right now. Try again, or ask the user for an image URL.', 'smarto-smart-mcp' );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return __( 'The image search sent an unreadable answer.', 'smarto-smart-mcp' );
		}
		set_transient( $cache_key, $data, DAY_IN_SECONDS );
		return $data;
	}

	/**
	 * Search Pixabay.
	 *
	 * @param string $query Search words.
	 * @return array<int, array<string, string>>|string Images, or an error message.
	 */
	private static function pixabay_search( string $query ) {
		$data = self::get_json(
			add_query_arg(
				array(
					'key'        => rawurlencode( self::pixabay_key() ),
					'q'          => rawurlencode( mb_substr( $query, 0, 100 ) ),
					'image_type' => 'photo',
					'safesearch' => 'true',
					'per_page'   => 6,
				),
				'https://pixabay.com/api/'
			)
		);
		if ( is_string( $data ) ) {
			return $data;
		}
		$images = array();
		foreach ( (array) ( $data['hits'] ?? array() ) as $item ) {
			if ( is_array( $item ) ) {
				$images[] = self::pixabay_item( $item );
			}
		}
		return $images;
	}

	/**
	 * Format a Pixabay hit.
	 *
	 * @param array<string, mixed> $item Hit.
	 * @return array<string, string>
	 */
	private static function pixabay_item( array $item ): array {
		return array(
			'url'     => esc_url_raw( (string) ( $item['largeImageURL'] ?? $item['webformatURL'] ?? '' ) ),
			'title'   => sanitize_text_field( (string) ( $item['tags'] ?? '' ) ),
			'size'    => (int) ( $item['imageWidth'] ?? 0 ) . 'x' . (int) ( $item['imageHeight'] ?? 0 ),
			/* translators: %s: Pixabay user name. */
			'caption' => sanitize_text_field( sprintf( __( 'Image by %s from Pixabay', 'smarto-smart-mcp' ), (string) ( $item['user'] ?? '' ) ) ),
		);
	}

	/**
	 * Search Openverse.
	 *
	 * @param string $query Search words.
	 * @return array<int, array<string, string>>|string Images, or an error message.
	 */
	private static function openverse_search( string $query ) {
		$data = self::get_json(
			add_query_arg(
				array(
					'q'            => rawurlencode( $query ),
					'page_size'    => 6,
					'license_type' => 'commercial',
					'mature'       => 'false',
				),
				'https://api.openverse.org/v1/images/'
			)
		);
		if ( is_string( $data ) ) {
			return $data;
		}
		$images = array();
		foreach ( (array) ( $data['results'] ?? array() ) as $item ) {
			if ( empty( $item['url'] ) ) {
				continue;
			}
			$license  = (string) ( $item['license'] ?? '' );
			$images[] = array(
				'url'     => esc_url_raw( (string) $item['url'] ),
				'title'   => sanitize_text_field( (string) ( $item['title'] ?? '' ) ),
				'size'    => (int) ( $item['width'] ?? 0 ) . 'x' . (int) ( $item['height'] ?? 0 ),
				'caption' => sanitize_text_field(
					sprintf(
						/* translators: 1: Image title, 2: Creator, 3: License, e.g. CC BY 2.0. */
						__( '"%1$s" by %2$s, %3$s', 'smarto-smart-mcp' ),
						(string) ( $item['title'] ?? '' ),
						(string) ( $item['creator'] ?? '' ),
						in_array( $license, array( 'cc0', 'pdm' ), true ) ? strtoupper( $license ) : 'CC ' . strtoupper( $license ) . ' ' . (string) ( $item['license_version'] ?? '' )
					)
				),
			);
		}
		return $images;
	}
}
