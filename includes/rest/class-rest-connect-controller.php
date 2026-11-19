<?php
/**
 * REST routes for the Connect page.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Rest;

use SmartMCP\Mcp\Mcp_Activity;
use SmartMCP\Mcp\Mcp_Auth;
use SmartMCP\Mcp\Mcp_Keys;
use SmartMCP\Settings\Settings;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Readiness checks, per-app keys and the live connection check.
 */
class Rest_Connect_Controller extends Rest_Base {

	private const ECHO_PREFIX = 'smcp-echo-';

	/**
	 * Settings the page may switch on for the site owner.
	 */
	private const FIXES = array(
		'mcp'      => 'mcp_enabled',
		'external' => 'allow_external_mcp',
		'oauth'    => 'mcp_oauth_enabled',
	);

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		$admin = array( $this, 'permission_callback' );

		$this->register_route(
			'/connect/checks',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'checks' ),
				'permission_callback' => $admin,
			)
		);
		$this->register_route(
			'/connect/fix',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'fix' ),
				'permission_callback' => $admin,
			)
		);
		$this->register_route(
			'/connect/keys',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'keys' ),
					'permission_callback' => $admin,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_key' ),
					'permission_callback' => $admin,
				),
			)
		);
		$this->register_route(
			'/connect/keys/(?P<id>[a-z0-9]+)',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_key' ),
					'permission_callback' => $admin,
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'rename_key' ),
					'permission_callback' => $admin,
				),
			)
		);
		$this->register_route(
			'/connect/oauth/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_oauth' ),
				'permission_callback' => $admin,
			)
		);
		$this->register_route(
			'/connect/activity',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'activity' ),
				'permission_callback' => $admin,
			)
		);
		$this->register_route(
			'/connect/reach-test',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'reach_test' ),
				'permission_callback' => $admin,
			)
		);
		// The site calls itself here to see whether the Authorization header
		// survives the web server. It only answers whether a one-time test
		// token arrived, so it is safe to leave open.
		$this->register_route(
			'/connect/echo',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'echo_header' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Everything an AI app needs from the site, with a status and help each.
	 */
	public function checks(): WP_REST_Response {
		$settings = Settings::get_instance();
		$checks   = array();

		$checks[] = $this->setting_check( 'mcp', 1 === (int) $settings->get( 'mcp_enabled', 1 ), __( 'MCP server', 'smarto-smart-mcp' ), __( 'On', 'smarto-smart-mcp' ), __( 'Off: no AI app can connect.', 'smarto-smart-mcp' ) );
		$checks[] = $this->setting_check( 'external', 1 === (int) $settings->get( 'allow_external_mcp', 0 ), __( 'Access for AI apps', 'smarto-smart-mcp' ), __( 'On', 'smarto-smart-mcp' ), __( 'Off: apps outside wp-admin cannot connect yet.', 'smarto-smart-mcp' ) );

		$https    = is_ssl() || 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
		$checks[] = array(
			'id'     => 'https',
			'label'  => __( 'HTTPS', 'smarto-smart-mcp' ),
			'status' => $https ? 'ok' : 'warn',
			'text'   => $https ? __( 'Secure address', 'smarto-smart-mcp' ) : __( 'Claude.ai and ChatGPT need an https:// address. Desktop and coding apps still work.', 'smarto-smart-mcp' ),
		);

		$public   = $this->is_public();
		$checks[] = array(
			'id'     => 'public',
			'label'  => __( 'Reachable from the internet', 'smarto-smart-mcp' ),
			'status' => $public ? 'ok' : 'warn',
			'text'   => $public
				? __( 'Looks like a public site', 'smarto-smart-mcp' )
				: __( 'This looks like a local or private site. Claude.ai, ChatGPT and Claude connectors cannot reach it. Apps on this computer, like Claude Code or the Codex app, can.', 'smarto-smart-mcp' ),
		);

		$rest     = $this->rest_check();
		$checks[] = $rest;
		$checks[] = 'fail' === $rest['status']
			? array(
				'id'     => 'header',
				'label'  => __( 'API key reaches WordPress', 'smarto-smart-mcp' ),
				'status' => 'warn',
				'text'   => __( 'Tested once the REST API is open (see above).', 'smarto-smart-mcp' ),
			)
			: $this->header_check();

		$pretty   = '' !== (string) get_option( 'permalink_structure' );
		$checks[] = array(
			'id'     => 'permalinks',
			'label'  => __( 'Permalinks', 'smarto-smart-mcp' ),
			'status' => $pretty ? 'ok' : 'warn',
			'text'   => $pretty
				? __( 'Pretty addresses are on', 'smarto-smart-mcp' )
				: __( 'Your site uses plain permalinks, so Claude.ai and ChatGPT cannot find the server address. Choose "Post name" under Settings > Permalinks.', 'smarto-smart-mcp' ),
			'link'   => $pretty ? '' : admin_url( 'options-permalink.php' ),
		);

		$oauth_ready = ( new \SmartMCP\OAuth\OAuth_Manager() )->is_enabled();
		$checks[]    = array(
			'id'     => 'oauth',
			'label'  => __( 'Browser sign-in', 'smarto-smart-mcp' ),
			'status' => $oauth_ready ? 'ok' : 'info',
			'text'   => $oauth_ready
				? __( 'On', 'smarto-smart-mcp' )
				: __( 'Off: Claude.ai and ChatGPT need it. Apps that use an API key still work.', 'smarto-smart-mcp' ),
			'fix'    => $oauth_ready ? '' : 'oauth',
		);

		$hosting = $this->hosting_hint();
		if ( $hosting ) {
			$checks[] = array(
				'id'     => 'hosting',
				'label'  => __( 'Hosting', 'smarto-smart-mcp' ),
				'status' => 'info',
				'text'   => $hosting,
			);
		}

		$actor    = Mcp_Auth::external_actor_user_id( 0 );
		$checks[] = array(
			'id'     => 'actor',
			'label'  => __( 'Account for AI apps', 'smarto-smart-mcp' ),
			'status' => $actor > 0 ? 'ok' : 'fail',
			'text'   => $actor > 0
				? sprintf( /* translators: %s: user display name. */ __( 'AI apps work as %s', 'smarto-smart-mcp' ), (string) get_the_author_meta( 'display_name', $actor ) )
				: __( 'Choose what AI apps can do and the account they work as, in the Permissions tab.', 'smarto-smart-mcp' ),
			'fix'    => $actor > 0 ? '' : 'actor',
		);

		return new WP_REST_Response(
			array(
				'checks' => $checks,
				'oauth'  => 1 === (int) $settings->get( 'mcp_oauth_enabled', 0 ),
			)
		);
	}

	/**
	 * A hint when the host or CDN is known to block AI apps sometimes. Read
	 * from this request only, nothing is sent anywhere.
	 */
	private function hosting_hint(): string {
		$platform   = isset( $_SERVER['H_PLATFORM'] ) ? sanitize_text_field( wp_unslash( $_SERVER['H_PLATFORM'] ) ) : '';
		$cdn_loop   = isset( $_SERVER['HTTP_CDN_LOOP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CDN_LOOP'] ) ) : '';
		$hostinger  = 'hostinger' === strtolower( $platform ) || str_ends_with( (string) gethostname(), '.main-hosting.eu' );
		$cloudflare = ! empty( $_SERVER['HTTP_CF_RAY'] ) || false !== stripos( $cdn_loop, 'cloudflare' );
		if ( $hostinger && $cloudflare ) {
			return __( 'Hostinger, behind Cloudflare. If an app cannot connect, Hostinger\'s CDN or Cloudflare bot protection may block it: click Test from the internet.', 'smarto-smart-mcp' );
		}
		if ( $hostinger ) {
			return __( 'Hostinger. If an app cannot connect, Hostinger\'s CDN may block it: click Test from the internet.', 'smarto-smart-mcp' );
		}
		if ( $cloudflare ) {
			return __( 'Behind Cloudflare. If an app cannot connect, Cloudflare bot protection may block it: click Test from the internet.', 'smarto-smart-mcp' );
		}
		return '';
	}

	/**
	 * Ask wpsmarto.com to send this site's MCP address the requests an AI app
	 * sends, from the internet, and say who answered. Runs only when the site
	 * owner clicks the button; sends only the MCP address, never a key.
	 */
	public function reach_test(): WP_REST_Response {
		$endpoint = esc_url_raw( rest_url( 'smart-mcp/v1/mcp' ) );
		/**
		 * Filters the address of the "Test from the internet" service.
		 *
		 * @param string $url Service URL.
		 */
		$service  = (string) apply_filters( 'smartmcp_reach_test_service', 'https://wpsmarto.com/api/smart-mcp/reach-test' );
		$response = wp_remote_post(
			$service,
			array(
				'timeout' => 45,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( 'url' => $endpoint ) ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_REST_Response(
				array(
					'status' => 'warn',
					'text'   => __( 'The test service could not be reached from your server. Try again in a few minutes.', 'smarto-smart-mcp' ),
				)
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || ( $code >= 400 && empty( $data['error'] ) ) ) {
			return new WP_REST_Response(
				array(
					'status' => 'warn',
					'text'   => __( 'The test service could not be reached from your server. Try again in a few minutes.', 'smarto-smart-mcp' ),
				)
			);
		}
		if ( ! empty( $data['error'] ) ) {
			return new WP_REST_Response(
				array(
					'status' => 'warn',
					'text'   => sanitize_text_field( (string) $data['error'] ),
				)
			);
		}
		return new WP_REST_Response( $this->reach_message( $data ) );
	}

	/**
	 * What the test result means for the site owner.
	 *
	 * @param array<string, mixed> $data Test result.
	 * @return array{status: string, text: string, docs: string}
	 */
	private function reach_message( array $data ): array {
		$verdict  = sanitize_key( (string) ( $data['verdict'] ?? '' ) );
		$apps_ok  = ! empty( $data['apps_ok'] );
		$detail   = '';
		$provider = sanitize_key( (string) ( $data['provider'] ?? '' ) );
		foreach ( (array) ( $data['probes'] ?? array() ) as $probe ) {
			if ( is_array( $probe ) && ( $probe['verdict'] ?? '' ) === $verdict && ! empty( $probe['detail'] ) ) {
				$detail = sanitize_text_field( (string) $probe['detail'] );
				break;
			}
		}
		$docs = 'https://wpsmarto.com/smart-mcp/docs#cdn-hosting';

		switch ( $verdict ) {
			case 'ok':
			case 'rate_limited':
				return array(
					'status' => 'ok',
					'text'   => __( 'AI apps on the internet can reach your site. If an app still does not connect, check its key and setup.', 'smarto-smart-mcp' ),
					'docs'   => 'https://wpsmarto.com/smart-mcp/docs#fix-clients',
				);
			case 'cloudflare_bic':
				$text = $apps_ok
					? __( 'Claude, ChatGPT and most apps can reach your site. Cloudflare\'s Browser Integrity Check blocks some self-built agents (those using Python\'s default web client). To allow them, add a Cloudflare Configuration Rule that turns Browser Integrity Check off for /wp-json/smart-mcp/.', 'smarto-smart-mcp' )
					: __( 'Cloudflare\'s Browser Integrity Check blocks AI apps. Add a Cloudflare Configuration Rule that turns it off for /wp-json/smart-mcp/.', 'smarto-smart-mcp' );
				return array(
					'status' => $apps_ok ? 'info' : 'fail',
					'text'   => $text,
					'docs'   => $docs,
				);
			case 'cloudflare_challenge':
				$text = __( 'Cloudflare shows AI apps a challenge, so they cannot connect. This comes from Bot Fight Mode, Under Attack mode or a security rule. Bot Fight Mode also stops ChatGPT from connecting and cannot be limited to one path: turn it off under Security > Settings, or allow OpenAI\'s ChatGPT addresses with IP Access Rules. For a security rule, let /wp-json/smart-mcp/ through.', 'smarto-smart-mcp' );
				break;
			case 'cloudflare_block':
				/* translators: %s: Cloudflare error code. */
				$text = sprintf( __( 'A Cloudflare security rule blocks AI apps (error %s). Add a Cloudflare rule that skips security checks for /wp-json/smart-mcp/.', 'smarto-smart-mcp' ), $detail );
				break;
			case 'host_cdn_hostinger':
				$text = __( 'Hostinger\'s CDN blocks AI apps before they reach WordPress. Turn the CDN off on your website\'s CDN page in hPanel (it has no setting for one path). If Cloudflare is in front of your site, it already does the CDN\'s job.', 'smarto-smart-mcp' );
				break;
			case 'host_cdn':
				/* translators: %s: CDN name. */
				$text = sprintf( __( 'Your host\'s CDN (%s) blocks AI apps before they reach WordPress. Ask your host to let /wp-json/smart-mcp/ through, or turn the CDN off.', 'smarto-smart-mcp' ), $provider );
				break;
			case 'server_firewall':
				$text = __( 'A firewall on your server blocks AI apps. Ask your host to allow automated requests to /wp-json/smart-mcp/ and to keep the Authorization header.', 'smarto-smart-mcp' );
				break;
			case 'security_plugin':
				/* translators: %s: error code. */
				$text = sprintf( __( 'A security plugin or a REST API setting blocks AI apps (%s). Allow /wp-json/smart-mcp/ in it.', 'smarto-smart-mcp' ), $detail );
				$docs = 'https://wpsmarto.com/smart-mcp/docs#security-plugins';
				break;
			case 'not_found':
				$text = __( 'From the internet, the MCP server address was not found. Check that Smart MCP is active, that permalinks are not Plain, and that the site address in Settings > General is the one apps use.', 'smarto-smart-mcp' );
				break;
			case 'redirect':
				/* translators: %s: redirect target. */
				$text = sprintf( __( 'The MCP address redirects to %s. Apps should use the final address: check the site address in Settings > General and add the connector again.', 'smarto-smart-mcp' ), $detail );
				break;
			case 'unreachable':
				$text = __( 'Your site could not be reached from the internet (no answer or the address was not found). Apps on the internet cannot connect to local, private or password-protected sites.', 'smarto-smart-mcp' );
				break;
			default:
				/* translators: %s: HTTP status. */
				$text = sprintf( __( 'Something in front of your site answered AI apps with an unexpected response (%s). See the guide for what to check.', 'smarto-smart-mcp' ), $detail );
		}
		return array(
			'status' => 'fail',
			'text'   => $text,
			'docs'   => $docs,
		);
	}

	/**
	 * Switch on one of the settings an AI app needs.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function fix( WP_REST_Request $request ): WP_REST_Response {
		$body = $this->json_body( $request );
		$id   = isset( $body['id'] ) ? sanitize_key( (string) $body['id'] ) : '';

		if ( ! isset( self::FIXES[ $id ] ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Unknown setting.', 'smarto-smart-mcp' ) ), 400 );
		}

		Settings::get_instance()->set( self::FIXES[ $id ], 1 );
		if ( 'oauth' === $id ) {
			( new \SmartMCP\OAuth\OAuth_Manager() )->ensure_client();
		}

		return new WP_REST_Response( array( 'success' => true ) );
	}

	/**
	 * Keys and recent connections.
	 */
	public function keys(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'keys'  => Mcp_Keys::all(),
				'oauth' => ( new \SmartMCP\OAuth\OAuth_Manager() )->connections(),
			)
		);
	}

	/**
	 * Disconnect one browser sign-in connection.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function delete_oauth( WP_REST_Request $request ): WP_REST_Response {
		$manager = new \SmartMCP\OAuth\OAuth_Manager();

		if ( ! $manager->revoke_connection( (int) $request['id'] ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Connection not found.', 'smarto-smart-mcp' ) ), 404 );
		}

		return new WP_REST_Response( array( 'oauth' => $manager->connections() ) );
	}

	/**
	 * Create a key for one app. Also switches on the access an app needs.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create_key( WP_REST_Request $request ): WP_REST_Response {
		$body    = $this->json_body( $request );
		$name    = isset( $body['name'] ) ? substr( sanitize_text_field( (string) $body['name'] ), 0, 80 ) : '';
		$app     = isset( $body['app'] ) ? sanitize_key( (string) $body['app'] ) : '';
		$created = Mcp_Keys::create( $name, $app );

		$enabled  = array();
		$settings = Settings::get_instance();
		foreach ( array( 'mcp_enabled', 'allow_external_mcp' ) as $setting ) {
			if ( 1 !== (int) $settings->get( $setting, 'mcp_enabled' === $setting ? 1 : 0 ) ) {
				$settings->set( $setting, 1 );
				$enabled[] = $setting;
			}
		}

		return new WP_REST_Response(
			array(
				'id'      => $created['id'],
				'key'     => $created['plain'],
				'keys'    => Mcp_Keys::all(),
				'enabled' => $enabled,
			)
		);
	}

	/**
	 * Remove a key.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function delete_key( WP_REST_Request $request ): WP_REST_Response {
		if ( ! Mcp_Keys::delete( (string) $request['id'] ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Key not found.', 'smarto-smart-mcp' ) ), 404 );
		}

		return new WP_REST_Response( array( 'keys' => Mcp_Keys::all() ) );
	}

	/**
	 * Rename a connected app's key.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function rename_key( WP_REST_Request $request ): WP_REST_Response {
		$body = $this->json_body( $request );
		$name = isset( $body['name'] ) ? (string) $body['name'] : '';
		if ( '' === trim( $name ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Enter a name.', 'smarto-smart-mcp' ) ), 400 );
		}
		if ( ! Mcp_Keys::rename( (string) $request['id'], $name ) ) {
			return new WP_REST_Response( array( 'message' => __( 'This key cannot be renamed.', 'smarto-smart-mcp' ) ), 404 );
		}
		return new WP_REST_Response( array( 'keys' => Mcp_Keys::all() ) );
	}

	/**
	 * Requests from AI apps, newest first.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function activity( WP_REST_Request $request ): WP_REST_Response {
		$names = array();
		foreach ( Mcp_Keys::all() as $key ) {
			$names[ 'key:' . $key['id'] ] = $key['name'];
		}

		$events = array();
		foreach ( Mcp_Activity::events( absint( $request->get_param( 'since' ) ) ) as $event ) {
			$credential = (string) $event['credential'];
			if ( isset( $names[ $credential ] ) ) {
				$via = $names[ $credential ];
			} elseif ( 'oauth' === $credential ) {
				$via = __( 'Browser sign-in (OAuth)', 'smarto-smart-mcp' );
			} elseif ( 0 === strpos( $credential, 'key:' ) ) {
				$via = __( 'A removed key', 'smarto-smart-mcp' );
			} else {
				$via = __( 'Other sign-in', 'smarto-smart-mcp' );
			}

			$events[] = $event + array( 'via' => $via );
		}

		return new WP_REST_Response(
			array(
				'now'    => time(),
				'events' => $events,
			)
		);
	}

	/**
	 * Answer whether the one-time test token arrived in the Authorization header.
	 */
	public function echo_header(): WP_REST_Response {
		$header = Mcp_Auth::authorization_header();
		$token  = 0 === strpos( $header, 'Bearer ' . self::ECHO_PREFIX ) ? substr( $header, strlen( 'Bearer ' . self::ECHO_PREFIX ) ) : '';
		$seen   = '' !== $token && preg_match( '/^[a-zA-Z0-9]{20}$/', $token ) && get_transient( 'smartmcp_echo_' . $token );

		if ( $seen ) {
			delete_transient( 'smartmcp_echo_' . $token );
		}

		return new WP_REST_Response( array( 'seen' => (bool) $seen ) );
	}

	/**
	 * Check one on/off setting.
	 *
	 * @param string $id    Check id (also the fix id).
	 * @param bool   $on    Whether it is on.
	 * @param string $label Label.
	 * @param string $yes   Text when on.
	 * @param string $no    Text when off.
	 * @return array<string, string>
	 */
	private function setting_check( string $id, bool $on, string $label, string $yes, string $no ): array {
		return array(
			'id'     => $id,
			'label'  => $label,
			'status' => $on ? 'ok' : 'fail',
			'text'   => $on ? $yes : $no,
			'fix'    => $on ? '' : $id,
		);
	}

	/**
	 * Whether the site seems reachable from the internet.
	 */
	private function is_public(): bool {
		if ( 'local' === wp_get_environment_type() ) {
			return false;
		}

		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( '' === $host || 'localhost' === $host ) {
			return false;
		}

		foreach ( array( '.local', '.test', '.localhost', '.lan', '.internal', '.invalid', '.example', '.home.arpa' ) as $suffix ) {
			if ( str_ends_with( $host, $suffix ) ) {
				return false;
			}
		}

		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return (bool) filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		}

		return true;
	}

	/**
	 * Call Smart MCP's address on the site without signing in, like an AI app does
	 * before it sends its key. Security plugins that lock the REST API to logged-in
	 * users answer with a WordPress error; server firewalls usually with an HTML page.
	 *
	 * @return array<string, string>
	 */
	private function rest_check(): array {
		$check    = array(
			'id'    => 'rest',
			'label' => __( 'REST API open to AI apps', 'smarto-smart-mcp' ),
		);
		$response = wp_remote_post(
			rest_url( 'smart-mcp/v1/connect/echo' ),
			array(
				'timeout'   => 8,
				// Local sites often use self-signed certificates; this request only goes to the site itself.
				'sslverify' => false,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $check + array(
				'status' => 'warn',
				'text'   => __( 'Could not test: the site cannot call itself. If an AI app cannot connect, check that your security plugin or firewall allows /wp-json/smart-mcp/.', 'smarto-smart-mcp' ),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( 200 === $code && is_array( $data ) && array_key_exists( 'seen', $data ) ) {
			return $check + array(
				'status' => 'ok',
				'text'   => __( 'Yes', 'smarto-smart-mcp' ),
			);
		}

		if ( 404 === $code ) {
			return $check + array(
				'status' => 'fail',
				'text'   => __( 'The REST API is turned off or hidden on this site, so AI apps cannot reach Smart MCP. Turn the REST API back on in your security plugin, or allow /wp-json/smart-mcp/ in it.', 'smarto-smart-mcp' ),
			);
		}

		if ( is_array( $data ) && isset( $data['code'] ) ) {
			return $check + array(
				'status' => 'fail',
				'text'   => sprintf(
					/* translators: %s: error code from WordPress, e.g. rest_login_required. */
					__( 'A security plugin allows the REST API only for logged-in users (it answered "%s"). AI apps are not logged in to WordPress, so allow /wp-json/smart-mcp/ in that plugin\'s REST API setting.', 'smarto-smart-mcp' ),
					sanitize_text_field( (string) $data['code'] )
				),
			);
		}

		return $check + array(
			'status' => 'fail',
			'text'   => sprintf(
				/* translators: %d: HTTP status code. */
				__( 'A firewall on your server or host blocked the request (code %d). Allow /wp-json/smart-mcp/ in it, or ask your host to.', 'smarto-smart-mcp' ),
				$code
			),
		);
	}

	/**
	 * Send a test request to the site itself and see whether the
	 * Authorization header, which carries the API key, reaches WordPress.
	 *
	 * @return array<string, string>
	 */
	private function header_check(): array {
		$check = array(
			'id'    => 'header',
			'label' => __( 'API key reaches WordPress', 'smarto-smart-mcp' ),
		);

		$token = wp_generate_password( 20, false, false );
		set_transient( 'smartmcp_echo_' . $token, 1, MINUTE_IN_SECONDS );

		$response = wp_remote_post(
			rest_url( 'smart-mcp/v1/connect/echo' ),
			array(
				'timeout'   => 8,
				'headers'   => array( 'Authorization' => 'Bearer ' . self::ECHO_PREFIX . $token ),
				// Local sites often use self-signed certificates; this request only goes to the site itself.
				'sslverify' => false,
			)
		);

		delete_transient( 'smartmcp_echo_' . $token );

		if ( is_wp_error( $response ) ) {
			return $check + array(
				'status' => 'warn',
				'text'   => __( 'Could not test: the site cannot call itself. If an API key does not connect, ask your host to pass the Authorization header to PHP.', 'smarto-smart-mcp' ),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( 200 === $code && ! empty( $data['seen'] ) ) {
			return $check + array(
				'status' => 'ok',
				'text'   => __( 'Yes', 'smarto-smart-mcp' ),
			);
		}

		if ( 401 === $code || 403 === $code ) {
			return $check + array(
				'status' => 'fail',
				'text'   => __( 'A security plugin or firewall blocks requests that carry a key. Allow the Smart MCP address (/wp-json/smart-mcp/) in it, or use browser sign-in.', 'smarto-smart-mcp' ),
			);
		}

		if ( 200 === $code ) {
			return $check + array(
				'status' => 'fail',
				'text'   => __( 'Your server removes the Authorization header, so API keys cannot work yet. Ask your host to pass it to PHP, or add this line to .htaccess: SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1', 'smarto-smart-mcp' ),
			);
		}

		return $check + array(
			'status' => 'warn',
			/* translators: %d: HTTP status code. */
			'text'   => sprintf( __( 'Could not test (the site answered with code %d).', 'smarto-smart-mcp' ), $code ),
		);
	}
}
