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
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_key' ),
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

		$actor    = Mcp_Auth::external_actor_user_id( 0 );
		$checks[] = array(
			'id'     => 'actor',
			'label'  => __( 'Account for AI apps', 'smarto-smart-mcp' ),
			'status' => $actor > 0 ? 'ok' : 'fail',
			'text'   => $actor > 0
				? sprintf( /* translators: %s: user display name. */ __( 'AI apps work as %s', 'smarto-smart-mcp' ), (string) get_the_author_meta( 'display_name', $actor ) )
				: __( 'Choose the account AI apps work as, under "Account used by AI clients" below.', 'smarto-smart-mcp' ),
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

		return new WP_REST_Response( array( 'success' => true ) );
	}

	/**
	 * Keys and recent connections.
	 */
	public function keys(): WP_REST_Response {
		return new WP_REST_Response( array( 'keys' => Mcp_Keys::all() ) );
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
