<?php
/**
 * "Account used by AI clients" section on the Connect page.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

use SmartMCP\Mcp\Mcp_Auth;
use SmartMCP\Settings\Settings;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * External MCP clients (Claude, ChatGPT and others) act as a
 * WordPress account. By default it is a non-administrator; an administrator
 * can explicitly let them use their own account, limited to content tools.
 * This section shows which account is used, lets an administrator choose,
 * and can create a dedicated Editor account.
 */
class Mcp_Actor_Section {

	private const SAVE_ACTION   = 'smartmcp_set_mcp_actor';
	private const CREATE_ACTION = 'smartmcp_create_mcp_actor';
	private const ADMIN_ACTION  = 'smartmcp_mcp_admin_account';

	/**
	 * Hook the form handlers.
	 */
	public function register_hooks(): void {
		add_action( 'admin_post_' . self::SAVE_ACTION, array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::CREATE_ACTION, array( $this, 'handle_create' ) );
		add_action( 'admin_post_' . self::ADMIN_ACTION, array( $this, 'handle_admin_account' ) );
	}

	/**
	 * Turn "Let AI clients use my administrator account" on (for the current
	 * administrator, after the confirmation box is ticked) or off.
	 */
	public function handle_admin_account(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change this setting.', 'smarto-smart-mcp' ), 403 );
		}
		check_admin_referer( self::ADMIN_ACTION );

		$settings = Settings::get_instance();
		$enable   = isset( $_POST['enable'] ) && '1' === sanitize_key( wp_unslash( $_POST['enable'] ) );

		if ( $enable ) {
			if ( ! isset( $_POST['confirm'] ) || '1' !== sanitize_key( wp_unslash( $_POST['confirm'] ) ) ) {
				$this->redirect( 'confirm-needed' );
			}
			$settings->set( 'mcp_admin_actor_id', get_current_user_id() );
			$settings->set( 'mcp_admin_actor_since', current_time( 'mysql', true ) );
		} else {
			$settings->set( 'mcp_admin_actor_id', 0 );
			$settings->set( 'mcp_admin_actor_since', '' );
		}

		// Keep a record of who changed the account AI clients use.
		( new \SmartMCP\Audit\Audit_Logger() )->log(
			array(
				'user_id'    => get_current_user_id(),
				'tool'       => 'connect_admin_account',
				'parameters' => array( 'enabled' => $enable ),
				'status'     => 'success',
			)
		);

		$this->redirect( $enable ? 'admin-on' : 'admin-off' );
	}

	/**
	 * Back to the Connect page with a status flag.
	 *
	 * @param string $status Status key.
	 */
	private function redirect( string $status ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => Smart_MCP_Admin::SLUG_CONNECT,
					'smcp-actor' => $status,
				),
				admin_url( 'admin.php' )
			) . '#smcp-actor'
		);
		exit;
	}

	/**
	 * Save the chosen account (0 = automatic).
	 */
	public function handle_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change this setting.', 'smarto-smart-mcp' ), 403 );
		}
		check_admin_referer( self::SAVE_ACTION );

		$user_id = isset( $_POST['mcp_external_user_id'] ) ? absint( wp_unslash( $_POST['mcp_external_user_id'] ) ) : 0;
		if ( $user_id && ! Mcp_Auth::is_non_admin_editor( $user_id ) ) {
			$this->redirect( 'invalid' );
		}

		Settings::get_instance()->set( 'mcp_external_user_id', $user_id );
		$this->use_separate_account();
		$this->redirect( 'saved' );
	}

	/**
	 * Create a dedicated Editor account for AI clients and select it.
	 */
	public function handle_create(): void {
		if ( ! current_user_can( 'create_users' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to create users.', 'smarto-smart-mcp' ), 403 );
		}
		check_admin_referer( self::CREATE_ACTION );

		$login  = 'smart-mcp-ai';
		$suffix = 2;
		while ( username_exists( $login ) ) {
			$login = 'smart-mcp-ai-' . $suffix;
			++$suffix;
		}

		$user_id = wp_insert_user(
			array(
				'user_login'   => $login,
				// A long random password nobody knows. The account is only used by AI clients.
				'user_pass'    => wp_generate_password( 64, true, true ),
				'display_name' => __( 'Smart MCP (AI clients)', 'smarto-smart-mcp' ),
				'nickname'     => __( 'Smart MCP (AI clients)', 'smarto-smart-mcp' ),
				'role'         => 'editor',
			)
		);

		if ( is_wp_error( $user_id ) ) {
			$this->redirect( 'create-failed' );
		}

		Settings::get_instance()->set( 'mcp_external_user_id', (int) $user_id );
		$this->use_separate_account();
		$this->redirect( 'created' );
	}

	/**
	 * Choosing or creating a separate account switches away from the
	 * administrator account.
	 */
	private function use_separate_account(): void {
		$settings = Settings::get_instance();
		if ( (int) $settings->get( 'mcp_admin_actor_id', 0 ) ) {
			$settings->set( 'mcp_admin_actor_id', 0 );
			$settings->set( 'mcp_admin_actor_since', '' );
		}
	}

	/**
	 * Render the section.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings    = Settings::get_instance();
		$users       = Mcp_Auth::eligible_users();
		$configured  = (int) $settings->get( 'mcp_external_user_id', 0 );
		$admin_id    = Mcp_Auth::admin_actor_id();
		$admin_user  = $admin_id ? get_userdata( $admin_id ) : false;
		$admin_since = (string) $settings->get( 'mcp_admin_actor_since', '' );
		$extension   = has_filter( 'smartmcp_mcp_external_user_id' );
		$actor_id    = Mcp_Auth::default_actor_id();
		$actor       = null;
		foreach ( $users as $candidate ) {
			if ( $candidate['id'] === $actor_id ) {
				$actor = $candidate;
			}
		}
		$has_editor  = (bool) array_filter(
			$users,
			static function ( $candidate ) {
				return $candidate['can_edit_pages'];
			}
		);
		$separate_on = ! $admin_user;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only status after a redirect.
		$status   = isset( $_GET['smcp-actor'] ) ? sanitize_key( wp_unslash( $_GET['smcp-actor'] ) ) : '';
		$messages = array(
			'saved'          => array( 'success', __( 'Saved. AI clients use the selected account from their next request.', 'smarto-smart-mcp' ) ),
			'created'        => array( 'success', __( 'Created an Editor account for AI clients and selected it.', 'smarto-smart-mcp' ) ),
			'invalid'        => array( 'error', __( 'That account cannot be used. Choose a user who can edit posts and is not an administrator.', 'smarto-smart-mcp' ) ),
			'create-failed'  => array( 'error', __( 'The account could not be created.', 'smarto-smart-mcp' ) ),
			'admin-on'       => array( 'success', __( 'AI clients now use your account for content.', 'smarto-smart-mcp' ) ),
			'admin-off'      => array( 'success', __( 'AI clients no longer use your administrator account.', 'smarto-smart-mcp' ) ),
			'confirm-needed' => array( 'error', __( 'Tick the confirmation box to continue.', 'smarto-smart-mcp' ) ),
		);
		?>
		<section class="smcp-connect-step-card smcp-actor" id="smcp-actor">
			<h2 class="smcp-actor-title"><?php esc_html_e( 'Account used by AI clients', 'smarto-smart-mcp' ); ?></h2>
			<p class="smcp-actor-intro">
				<?php esc_html_e( 'Claude, ChatGPT and other external clients work as a WordPress account. Pick one of the two options below.', 'smarto-smart-mcp' ); ?>
			</p>

			<?php if ( isset( $messages[ $status ] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $messages[ $status ][0] ); ?> inline"><p><?php echo esc_html( $messages[ $status ][1] ); ?></p></div>
			<?php endif; ?>

			<?php if ( $extension ) : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e( 'An add-on such as Smart MCP Pro is managing the account AI clients use. The options below apply when it is not active.', 'smarto-smart-mcp' ); ?></p></div>
			<?php endif; ?>

			<div class="smcp-actor-status <?php echo ( $admin_user || $actor ) ? 'is-set' : 'is-unset'; ?>">
				<span class="smcp-actor-status-dot" aria-hidden="true"></span>
				<?php if ( $admin_user ) : ?>
					<span>
						<?php
						printf(
							/* translators: %s: user display name. */
							esc_html__( 'AI clients currently act as %s', 'smarto-smart-mcp' ),
							'<strong>' . esc_html( $admin_user->display_name ) . '</strong>'
						);
						?>
					</span>
					<span class="smcp-actor-tag"><?php esc_html_e( 'Administrator, content only', 'smarto-smart-mcp' ); ?></span>
				<?php elseif ( $actor ) : ?>
					<span>
						<?php
						printf(
							/* translators: %s: user display name. */
							esc_html__( 'AI clients currently act as %s', 'smarto-smart-mcp' ),
							'<strong>' . esc_html( $actor['name'] ) . '</strong>'
						);
						?>
					</span>
					<span class="smcp-actor-tag"><?php echo esc_html( $actor['roles'] ); ?></span>
				<?php else : ?>
					<span><?php esc_html_e( 'No account is set up for AI clients yet. Choose an option below.', 'smarto-smart-mcp' ); ?></span>
				<?php endif; ?>
			</div>

			<div class="smcp-actor-options">
				<div class="smcp-actor-option<?php echo $separate_on ? ' is-selected' : ''; ?>">
					<div class="smcp-actor-option-head">
						<span class="smcp-actor-radio" aria-hidden="true"></span>
						<h3><?php esc_html_e( 'A separate account', 'smarto-smart-mcp' ); ?></h3>
						<?php if ( $separate_on ) : ?>
							<span class="smcp-actor-badge"><?php esc_html_e( 'In use', 'smarto-smart-mcp' ); ?></span>
						<?php else : ?>
							<span class="smcp-actor-badge is-muted"><?php esc_html_e( 'Recommended', 'smarto-smart-mcp' ); ?></span>
						<?php endif; ?>
					</div>
					<p class="smcp-actor-option-desc"><?php esc_html_e( 'AI clients work as an Editor or another account that is not an administrator. Posts they create show that account as the author.', 'smarto-smart-mcp' ); ?></p>

					<?php if ( $separate_on && $actor && ! $actor['can_edit_pages'] ) : ?>
						<p class="smcp-actor-warn"><?php esc_html_e( 'This account cannot edit pages, so page and Elementor tools will be refused. Choose an Editor, create one, or use your administrator account.', 'smarto-smart-mcp' ); ?></p>
					<?php endif; ?>

					<?php if ( $users ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="smcp-actor-form">
							<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>">
							<?php wp_nonce_field( self::SAVE_ACTION ); ?>
							<label for="smcp-actor-user" class="smcp-actor-label"><?php esc_html_e( 'Account', 'smarto-smart-mcp' ); ?></label>
							<div class="smcp-actor-row">
								<select name="mcp_external_user_id" id="smcp-actor-user">
									<option value="0" <?php selected( $configured, 0 ); ?>><?php esc_html_e( 'Automatic (the most capable)', 'smarto-smart-mcp' ); ?></option>
									<?php foreach ( $users as $candidate ) : ?>
										<option value="<?php echo esc_attr( (string) $candidate['id'] ); ?>" <?php selected( $configured, $candidate['id'] ); ?>>
											<?php
											echo esc_html(
												$candidate['name'] . ' (' . $candidate['roles'] . ')' .
												( $candidate['can_edit_pages'] ? '' : ' - ' . __( 'cannot edit pages', 'smarto-smart-mcp' ) )
											);
											?>
										</option>
									<?php endforeach; ?>
								</select>
								<button type="submit" class="smcp-btn <?php echo $separate_on ? 'smcp-btn-secondary' : 'smcp-btn-primary'; ?>">
									<?php echo $separate_on ? esc_html__( 'Save', 'smarto-smart-mcp' ) : esc_html__( 'Use this account', 'smarto-smart-mcp' ); ?>
								</button>
							</div>
						</form>
					<?php endif; ?>

					<?php if ( ! $has_editor && current_user_can( 'create_users' ) ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="smcp-actor-form">
							<input type="hidden" name="action" value="<?php echo esc_attr( self::CREATE_ACTION ); ?>">
							<?php wp_nonce_field( self::CREATE_ACTION ); ?>
							<button type="submit" class="smcp-btn <?php echo $users ? 'smcp-btn-secondary' : 'smcp-btn-primary'; ?>"><?php esc_html_e( 'Create an Editor account for AI clients', 'smarto-smart-mcp' ); ?></button>
							<p class="smcp-actor-hint"><?php esc_html_e( 'Adds a user named "smart-mcp-ai" with the Editor role and a random password, used only by AI clients. You can remove it any time under Users.', 'smarto-smart-mcp' ); ?></p>
						</form>
					<?php endif; ?>
				</div>

				<div class="smcp-actor-option<?php echo $admin_user ? ' is-selected' : ''; ?>">
					<div class="smcp-actor-option-head">
						<span class="smcp-actor-radio" aria-hidden="true"></span>
						<h3><?php esc_html_e( 'My administrator account', 'smarto-smart-mcp' ); ?></h3>
						<?php if ( $admin_user ) : ?>
							<span class="smcp-actor-badge"><?php esc_html_e( 'In use', 'smarto-smart-mcp' ); ?></span>
						<?php endif; ?>
					</div>
					<p class="smcp-actor-option-desc"><?php esc_html_e( 'Best for sites with a single administrator. AI clients work as you, limited to content.', 'smarto-smart-mcp' ); ?></p>
					<ul class="smcp-actor-list">
						<li class="is-yes"><?php esc_html_e( 'Posts, pages, Elementor and block design', 'smarto-smart-mcp' ); ?></li>
						<li class="is-yes"><?php esc_html_e( 'Media, comments and store products', 'smarto-smart-mcp' ); ?></li>
						<li class="is-no"><?php esc_html_e( 'Plugins, themes, users, settings and site code', 'smarto-smart-mcp' ); ?></li>
					</ul>

					<?php if ( $admin_user ) : ?>
						<p class="smcp-actor-meta">
							<?php
							printf(
								/* translators: 1: user display name, 2: date. */
								esc_html__( 'On for %1$s since %2$s. Every action is recorded in the Audit Log.', 'smarto-smart-mcp' ),
								'<strong>' . esc_html( $admin_user->display_name ) . '</strong>',
								esc_html( $admin_since ? get_date_from_gmt( $admin_since, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '' )
							);
							?>
						</p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="smcp-actor-form">
							<input type="hidden" name="action" value="<?php echo esc_attr( self::ADMIN_ACTION ); ?>">
							<input type="hidden" name="enable" value="0">
							<?php wp_nonce_field( self::ADMIN_ACTION ); ?>
							<button type="submit" class="smcp-btn smcp-btn-secondary"><?php esc_html_e( 'Turn off', 'smarto-smart-mcp' ); ?></button>
						</form>
					<?php else : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="smcp-actor-form">
							<input type="hidden" name="action" value="<?php echo esc_attr( self::ADMIN_ACTION ); ?>">
							<input type="hidden" name="enable" value="1">
							<?php wp_nonce_field( self::ADMIN_ACTION ); ?>
							<label class="smcp-actor-confirm">
								<input type="checkbox" name="confirm" value="1" required>
								<span>
									<?php
									printf(
										/* translators: %s: user display name. */
										esc_html__( 'I understand that AI clients will create, edit and delete content as me (%s). Every action is recorded in the Audit Log, and I can turn this off at any time.', 'smarto-smart-mcp' ),
										esc_html( wp_get_current_user()->display_name )
									);
									?>
								</span>
							</label>
							<button type="submit" class="smcp-btn smcp-btn-primary"><?php esc_html_e( 'Use my account', 'smarto-smart-mcp' ); ?></button>
							<p class="smcp-actor-hint"><?php esc_html_e( 'Only connect AI clients you trust, and keep your API key or OAuth credentials private.', 'smarto-smart-mcp' ); ?></p>
						</form>
					<?php endif; ?>
				</div>
			</div>
		</section>
		<?php
	}
}
