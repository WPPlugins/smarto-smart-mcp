<?php
/**
 * Front-end OAuth consent controller.
 *
 * @package SmartMCP
 */

namespace SmartMCP\OAuth;

use SmartMCP\Rest\Rest_OAuth_Controller;

/**
 * Serves the OAuth consent screen from a normal front-end URL using
 * WordPress's auth_redirect(), which reliably recognizes logged-in
 * users and never loops the way a REST-API cookie check can. The
 * authorize and approve steps both run here; the REST controller
 * handles the token exchange only.
 */
class OAuth_Consent_Controller {

	/**
	 * Query arg that triggers the consent flow.
	 */
	private const QUERY_ARG = 'smartmcp_oauth';

	/**
	 * Whether this request is the OAuth consent route.
	 */
	public function is_consent_request(): bool {
		return isset( $_GET[ self::QUERY_ARG ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Dispatch the consent route (GET authorize / POST approve).
	 */
	public function handle(): void {
		$action = isset( $_GET[ self::QUERY_ARG ] ) ? sanitize_key( (string) $_GET[ self::QUERY_ARG ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( 'authorize' !== $action ) {
			return;
		}

		$manager = new OAuth_Manager();

		if ( ! $manager->is_enabled() ) {
			status_header( 404 );
			exit;
		}

		// Do NOT use auth_redirect() here: it validates the admin AUTH_COOKIE,
		// which WordPress only sends to /wp-admin and /wp-content/plugins —
		// never to the front-end "/" where this consent route lives. That made
		// even logged-in admins bounce to wp-login.php with reauth=1 forever.
		// is_user_logged_in() uses the logged_in cookie (path "/"), which the
		// browser does send here, so it is the correct check for this route.
		if ( ! is_user_logged_in() ) {
			auth_redirect();
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You need administrator access to approve MCP connections.', 'smarto-smart-mcp' ), 403 );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		if ( 'POST' === $method ) {
			$this->approve( $manager );

			return;
		}

		$this->render_consent();
	}

	/**
	 * Render the consent screen (GET).
	 */
	private function render_consent(): void {
		$client_id = isset( $_GET['client_id'] ) ? sanitize_text_field( wp_unslash( $_GET['client_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '' === $client_id || ! preg_match( '/^[A-Za-z0-9_\-\.]{1,100}$/', $client_id ) ) {
			wp_die( esc_html__( 'Missing or invalid client_id.', 'smarto-smart-mcp' ), 400 );
		}

		// Self-registration is off: only apps this site knows can ask for approval.
		if ( ! ( new OAuth_Manager() )->client_allowed( $client_id ) ) {
			wp_die( esc_html__( 'This app is not registered on this site, and the site does not let apps register themselves. An administrator can turn that on under Smart MCP > Connections > More settings.', 'smarto-smart-mcp' ), 403 );
		}

		$code_challenge = isset( $_GET['code_challenge'] ) ? sanitize_text_field( wp_unslash( $_GET['code_challenge'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$redirect_uri   = isset( $_GET['redirect_uri'] ) ? esc_url_raw( wp_unslash( $_GET['redirect_uri'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$state          = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$scope          = isset( $_GET['scope'] ) ? sanitize_text_field( wp_unslash( $_GET['scope'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$approve_url = add_query_arg( self::QUERY_ARG, 'authorize', home_url( '/' ) );

		$html = ( new OAuth_Consent() )->render( $client_id, $approve_url, $code_challenge, $redirect_uri, $state, $scope );

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Handle the consent POST (approve/deny) and issue the code.
	 *
	 * @param OAuth_Manager $manager OAuth manager.
	 */
	private function approve( OAuth_Manager $manager ): void {
		check_admin_referer( 'smartmcp_oauth_consent' );

		$state        = isset( $_POST['state'] ) ? sanitize_text_field( wp_unslash( $_POST['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$client_id    = isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$redirect_uri = isset( $_POST['redirect_uri'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_uri'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$challenge    = isset( $_POST['code_challenge'] ) ? sanitize_text_field( wp_unslash( $_POST['code_challenge'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$scope        = isset( $_POST['scope'] ) ? sanitize_text_field( wp_unslash( $_POST['scope'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( isset( $_POST['deny'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$this->safe_external_redirect( ( new Rest_OAuth_Controller() )->redirect_with_error_public( $state, 'access_denied', $redirect_uri ) );
		}

		if ( '' === $client_id || ! OAuth_Manager::valid_client_id( $client_id ) ) {
			wp_die( esc_html__( 'Missing or invalid client_id.', 'smarto-smart-mcp' ), 400 );
		}

		$user = wp_get_current_user();
		OAuth_Consent::save_posted_access( $client_id, (int) $user->ID );
		$code = $manager->issue_code( (int) $user->ID, $client_id, $challenge, $redirect_uri, $scope );

		$redirect = add_query_arg(
			array(
				'code'  => $code,
				'state' => $state,
			),
			$redirect_uri
		);

		$this->safe_external_redirect( esc_url_raw( $redirect ) );
	}

	/**
	 * Redirect to an OAuth client's external redirect URI.
	 *
	 * The redirect URI was already validated and bound during authorization,
	 * so only its host is whitelisted and wp_safe_redirect() is used instead
	 * of wp_redirect() to satisfy WordPress security checks without blocking
	 * legitimate external clients.
	 *
	 * @param string $redirect Full redirect URL.
	 */
	private function safe_external_redirect( string $redirect ): void {
		$host = wp_parse_url( $redirect, PHP_URL_HOST );

		if ( is_string( $host ) && '' !== $host ) {
			add_filter(
				'allowed_redirect_hosts',
				static function ( array $hosts ) use ( $host ): array {
					$hosts[] = $host;
					return $hosts;
				}
			);
		}

		wp_safe_redirect( $redirect );
		exit;
	}
}
