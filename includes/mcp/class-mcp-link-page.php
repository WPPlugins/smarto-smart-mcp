<?php
/**
 * Approval page for a connection request.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Mcp;

use SmartMCP\Admin\Assets;
use SmartMCP\Admin\Mcp_Actor_Section;
use SmartMCP\Admin\Smart_MCP_Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end page where an administrator approves or denies an app that asks
 * for an API key (see Mcp_Link). Served from a normal front-end address, like
 * the OAuth approval page, so signing in works on every host.
 */
class Mcp_Link_Page {

	private const NONCE = 'smartmcp_link_approve';

	/**
	 * Whether this request is for the approval page.
	 */
	public function is_request(): bool {
		return isset( $_GET[ Mcp_Link::QUERY_ARG ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Show the page, or handle Approve and Deny.
	 */
	public function handle(): void {
		$action = isset( $_GET[ Mcp_Link::QUERY_ARG ] ) ? sanitize_key( (string) $_GET[ Mcp_Link::QUERY_ARG ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'approve' !== $action ) {
			return;
		}

		// The logged_in cookie is sent to the front end; the admin cookie is not.
		if ( ! is_user_logged_in() ) {
			auth_redirect();
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You need administrator access to approve MCP connections.', 'smarto-smart-mcp' ), 403 );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'POST' === $method ) {
			check_admin_referer( self::NONCE );
			$request = Mcp_Link::read_request( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is checked in read_request().
			if ( is_wp_error( $request ) ) {
				wp_die( esc_html( $request->get_error_message() ), 400 );
			}
			if ( isset( $_POST['deny'] ) ) {
				$this->back(
					$request['return'],
					array(
						'smcp_error' => 'denied',
						'smcp_state' => $request['state'],
					)
				);
			}
			$problem = Mcp_Actor_Section::apply_posted_choice();
			if ( '' !== $problem ) {
				wp_die( esc_html( $problem ), esc_html__( 'Approve a connection', 'smarto-smart-mcp' ), array( 'back_link' => true ) );
			}
			$this->back(
				$request['return'],
				array(
					'smcp_code'  => Mcp_Link::approve( $request, get_current_user_id() ),
					'smcp_state' => $request['state'],
				)
			);
		}

		$request = Mcp_Link::read_request( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is checked in read_request().
		if ( is_wp_error( $request ) ) {
			wp_die( esc_html( $request->get_error_message() ), 400 );
		}

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		echo $this->render( $request ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in render().
		exit;
	}

	/**
	 * Send the browser back to the app.
	 *
	 * @param string                $url  Return address, checked in Mcp_Link::read_request().
	 * @param array<string, string> $args Values for the app.
	 */
	private function back( string $url, array $args ): void {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( is_string( $host ) && '' !== $host ) {
			add_filter(
				'allowed_redirect_hosts',
				static function ( array $hosts ) use ( $host ): array {
					$hosts[] = $host;
					return $hosts;
				}
			);
		}
		wp_safe_redirect( esc_url_raw( add_query_arg( $args, $url ) ) );
		exit;
	}

	/**
	 * The page.
	 *
	 * @param array<string, string> $request Request from Mcp_Link::read_request().
	 */
	private function render( array $request ): string {
		$site     = (string) get_bloginfo( 'name' );
		$admin    = wp_get_current_user();
		$actor_id = Mcp_Auth::external_actor_user_id( 0 );
		$actor    = $actor_id ? get_userdata( $actor_id ) : false;
		$full     = 'full' === Mcp_Actor_Section::current_mode();
		$offered  = null !== apply_filters( 'smartmcp_mcp_full_access', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Documented in includes/admin/class-mcp-actor-section.php.

		wp_enqueue_style( 'smart-mcp-oauth-consent', SMART_MCP_PLUGIN_URL . 'assets/admin/oauth-consent.css', array(), Assets::version( 'assets/admin/oauth-consent.css' ) );
		ob_start();
		wp_print_styles( array( 'smart-mcp-oauth-consent' ) );
		$styles = ob_get_clean();

		$hidden = '';
		foreach ( array(
			'app_name'  => $request['name'],
			'app'       => $request['app'],
			'app_url'   => $request['app_url'],
			'return'    => $request['return'],
			'challenge' => $request['challenge'],
			'state'     => $request['state'],
		) as $field => $value ) {
			$hidden .= '<input type="hidden" name="' . esc_attr( $field ) . '" value="' . esc_attr( $value ) . '">';
		}

		$rows  = $this->row(
			__( 'Approving as', 'smarto-smart-mcp' ),
			'<span class="smcp-user">' . get_avatar( $admin->ID, 24, '', '', array( 'class' => 'smcp-avatar' ) ) . '<strong>' . esc_html( (string) $admin->display_name ) . '</strong> <span class="smcp-muted">' . esc_html( (string) $admin->user_login ) . '</span></span>'
		);
		$rows .= $this->row(
			__( 'Asked by', 'smarto-smart-mcp' ),
			'<strong>' . esc_html( $request['host'] ) . '</strong><span class="smcp-chip">' . esc_html( $request['app_url'] ) . '</span>'
		);
		if ( $actor ) {
			$roles = implode( ', ', array_map( 'translate_user_role', array_map( 'ucfirst', (array) $actor->roles ) ) );
			$rows .= $this->row(
				__( 'It works as', 'smarto-smart-mcp' ),
				'<strong>' . esc_html( (string) $actor->display_name ) . '</strong> <span class="smcp-muted">' . esc_html( $roles ) . '</span>'
			);
		}

		$permissions = add_query_arg(
			array(
				'page' => Smart_MCP_Admin::SLUG_CONNECT,
				'view' => 'permissions',
			),
			admin_url( 'admin.php' )
		);
		$choice = Mcp_Actor_Section::choice_fieldset();
		if ( '' !== $choice ) {
			$access = __( 'Depends on the account you choose below.', 'smarto-smart-mcp' );
		} else {
			$access = $full
				? __( 'Full access: content plus plugins, themes, updates, users, settings and code.', 'smarto-smart-mcp' )
				: __( 'Content only: posts, pages, media, comments and store products. It cannot install or update plugins and themes.', 'smarto-smart-mcp' );
		}
		if ( ! $full && ! $offered ) {
			$access .= ' ' . __( 'Full access is part of Smart MCP Pro.', 'smarto-smart-mcp' );
		}
		$rows .= $this->row(
			__( 'What it can do', 'smarto-smart-mcp' ),
			esc_html( $access ) . ( '' !== $choice ? '' : ' <a href="' . esc_url( $permissions ) . '" target="_blank" rel="noopener">' . esc_html__( 'Change on the Permissions page', 'smarto-smart-mcp' ) . '</a>' )
		);

		$alerts = '';
		if ( ! $actor && '' === $choice ) {
			$alerts .= '<div class="smcp-alert">' . esc_html__( 'No WordPress account is set up for AI clients yet, so tools will be refused after you approve. Choose one on Smart MCP > Connections > Permissions > What can AI apps do on this site?', 'smarto-smart-mcp' ) . '</div>';
		}
		if ( ! Mcp_Link::access_on() ) {
			$alerts .= '<div class="smcp-alert">' . esc_html__( 'Access for AI apps is off on this site right now. Approving turns it on, so this app can connect.', 'smarto-smart-mcp' ) . '</div>';
		}

		$check = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';
		$lock  = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>';

		$allows = '<ul class="smcp-allows">'
			. '<li>' . $check . esc_html__( 'Get its own API key and use this site\'s MCP tools within the access shown above.', 'smarto-smart-mcp' ) . '</li>'
			. '<li>' . $check . esc_html__( 'Every action is recorded in the Audit Log.', 'smarto-smart-mcp' ) . '</li>'
			. '<li>' . $check . esc_html__( 'You can pause or remove the key at any time on Smart MCP > Connections.', 'smarto-smart-mcp' ) . '</li>'
			. '</ul>';

		/* translators: 1: app name, 2: site name. */
		$heading = sprintf( __( 'Connect %1$s to %2$s', 'smarto-smart-mcp' ), $request['name'], $site );
		/* translators: 1: app name, 2: address of the app. */
		$lead = sprintf( __( '%1$s on %2$s is asking to use this site\'s MCP tools. Only approve if you started this connection yourself.', 'smarto-smart-mcp' ), $request['name'], $request['host'] );

		return '<!DOCTYPE html>
<html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title>' . esc_html__( 'Approve a connection', 'smarto-smart-mcp' ) . ' - ' . esc_html( $site ) . '</title>
' . $styles . '
</head>
<body class="smcp-consent">
<main class="smcp-wrap">
	<div class="smcp-brand"><span class="smcp-brand-mark" aria-hidden="true">' . \SmartMCP\Admin\Connect\App_Logos::svg( 'smart-mcp' ) . '</span><span>' . esc_html__( 'Smart MCP', 'smarto-smart-mcp' ) . '</span></div>
	<div class="smcp-card">
		<div class="smcp-link" aria-hidden="true">
			<span class="smcp-node smcp-node-client">' . esc_html( strtoupper( substr( $request['name'], 0, 1 ) ) ) . '</span>
			<span class="smcp-link-line"></span>
			<span class="smcp-node smcp-node-site"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18"/><path d="M7 6.5h.01M10 6.5h.01"/></svg></span>
		</div>
		<h1 class="smcp-title">' . esc_html( $heading ) . '</h1>
		<p class="smcp-lead">' . esc_html( $lead ) . '</p>
		' . $alerts . '
		<dl class="smcp-details">' . $rows . '</dl>
		<div class="smcp-section-label">' . esc_html__( 'Approving lets it', 'smarto-smart-mcp' ) . '</div>
		' . $allows . '
		<form method="post" action="' . esc_url( Mcp_Link::approve_url() ) . '" class="smcp-form">
			' . $hidden . '
			' . $choice . '
			' . wp_nonce_field( self::NONCE, '_wpnonce', true, false ) . '
			<div class="smcp-actions">
			<button type="submit" class="smcp-approve">' . esc_html__( 'Approve', 'smarto-smart-mcp' ) . '</button>
			<button type="submit" name="deny" value="1" class="smcp-deny">' . esc_html__( 'Deny', 'smarto-smart-mcp' ) . '</button>
			</div>
		</form>
	</div>
	<p class="smcp-foot">' . $lock . esc_html( sprintf( /* translators: %s: site name. */ __( 'Secured by Smart MCP on %s', 'smarto-smart-mcp' ), $site ) ) . '</p>
</main>
</body>
</html>';
	}

	/**
	 * One detail row. Values are escaped by the caller.
	 *
	 * @param string $label Label.
	 * @param string $value Escaped HTML value.
	 */
	private function row( string $label, string $value ): string {
		return '<div class="smcp-detail"><dt>' . esc_html( $label ) . '</dt><dd>' . $value . '</dd></div>';
	}
}
