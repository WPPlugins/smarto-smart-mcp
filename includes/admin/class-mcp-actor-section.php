<?php
/**
 * "What can AI apps do on this site?" on the Connect page.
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
 * External MCP clients (Claude, ChatGPT and others) act as a WordPress
 * account. One question with one Save button:
 *
 * - Full access (only when an add-on such as Smart MCP Pro offers it, via the
 *   smartmcp_mcp_full_access filter and smartmcp_mcp_set_full_access action).
 * - Content only, as a separate account (an Editor), the default.
 * - Content only, as the administrator who turns it on.
 *
 * The stored settings are the same as before (mcp_external_user_id,
 * mcp_admin_actor_id), so existing choices carry over.
 */
class Mcp_Actor_Section {

	private const ACCESS_ACTION = 'smartmcp_set_mcp_access';
	private const CREATE_ACTION = 'smartmcp_create_mcp_actor';

	/**
	 * Hook the form handlers.
	 */
	public function register_hooks(): void {
		add_action( 'admin_post_' . self::ACCESS_ACTION, array( $this, 'handle_access' ) );
		add_action( 'admin_post_' . self::CREATE_ACTION, array( $this, 'handle_create' ) );
	}

	/**
	 * Whether an add-on offers Full access: null when not, else whether it is on.
	 */
	private static function full_access(): ?bool {
		/**
		 * Filters whether AI clients have full (administrator) access through an add-on.
		 * Return null when no add-on offers it.
		 *
		 * @param bool|null $full Full access on, or null.
		 */
		$full = apply_filters( 'smartmcp_mcp_full_access', null );
		return null === $full ? null : (bool) $full;
	}

	/**
	 * The current choice: full, admin or editor.
	 */
	public static function current_mode(): string {
		if ( true === self::full_access() ) {
			return 'full';
		}
		return Mcp_Auth::admin_actor_id() ? 'admin' : 'editor';
	}

	/**
	 * Save the answer.
	 */
	public function handle_access(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change this setting.', 'smarto-smart-mcp' ), 403 );
		}
		check_admin_referer( self::ACCESS_ACTION );

		$settings = Settings::get_instance();
		$mode     = isset( $_POST['access'] ) ? sanitize_key( wp_unslash( $_POST['access'] ) ) : '';
		$offered  = null !== self::full_access();

		if ( 'full' === $mode && ! $offered ) {
			$this->redirect( 'invalid' );
		}

		if ( 'admin' === $mode ) {
			$already = Mcp_Auth::admin_actor_id() === get_current_user_id();
			if ( ! $already && ( ! isset( $_POST['confirm_admin'] ) || '1' !== sanitize_key( wp_unslash( $_POST['confirm_admin'] ) ) ) ) {
				$this->redirect( 'confirm-needed' );
			}
			if ( ! $already ) {
				$settings->set( 'mcp_admin_actor_id', get_current_user_id() );
				$settings->set( 'mcp_admin_actor_since', current_time( 'mysql', true ) );
			}
		} else {
			if ( 'editor' === $mode ) {
				$user_id = isset( $_POST['mcp_external_user_id'] ) ? absint( wp_unslash( $_POST['mcp_external_user_id'] ) ) : 0;
				if ( $user_id && ! Mcp_Auth::is_non_admin_editor( $user_id ) ) {
					$this->redirect( 'invalid' );
				}
				$settings->set( 'mcp_external_user_id', $user_id );
			}
			$settings->set( 'mcp_admin_actor_id', 0 );
			$settings->set( 'mcp_admin_actor_since', '' );
		}

		if ( $offered ) {
			/**
			 * Turns an add-on's full access on or off.
			 *
			 * @param bool $full Full access on.
			 */
			do_action( 'smartmcp_mcp_set_full_access', 'full' === $mode );
		}

		( new \SmartMCP\Audit\Audit_Logger() )->log(
			array(
				'user_id'    => get_current_user_id(),
				'tool'       => 'connect_ai_access',
				'parameters' => array( 'access' => $mode ),
				'status'     => 'success',
			)
		);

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

		$this->redirect( is_wp_error( self::create_editor() ) ? 'create-failed' : 'created' );
	}

	/**
	 * Add the "smart-mcp-ai" Editor account for AI clients and select it.
	 * The caller checks create_users and manage_options.
	 *
	 * @return int|\WP_Error User id.
	 */
	private static function create_editor() {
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
			return $user_id;
		}

		$settings = Settings::get_instance();
		$settings->set( 'mcp_external_user_id', (int) $user_id );
		$settings->set( 'mcp_admin_actor_id', 0 );
		$settings->set( 'mcp_admin_actor_since', '' );
		if ( null !== self::full_access() ) {
			/** This action is documented in includes/admin/class-mcp-actor-section.php */
			do_action( 'smartmcp_mcp_set_full_access', false );
		}
		return (int) $user_id;
	}

	/**
	 * Whether AI clients have no account to work as, so every tool would be refused.
	 */
	public static function needs_choice(): bool {
		return 0 === Mcp_Auth::external_actor_user_id( 0 );
	}

	/**
	 * The account choice on an approval page, shown when no account is set yet,
	 * so the administrator fixes it in the same step instead of on another page.
	 */
	public static function choice_fieldset(): string {
		if ( ! self::needs_choice() || ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		$options = array();
		if ( null !== self::full_access() ) {
			$options['full'] = array( __( 'Everything (full access)', 'smarto-smart-mcp' ), __( 'Content plus plugins, themes, updates, users, settings and code, as an administrator. Needed to install or update plugins and themes.', 'smarto-smart-mcp' ) );
		}
		if ( current_user_can( 'create_users' ) ) {
			$options['create'] = array( __( 'Content only, as a new separate account (recommended)', 'smarto-smart-mcp' ), __( 'Adds a user named "smart-mcp-ai" with the Editor role and a random password, used only by AI apps. Posts, pages, media, comments and store products.', 'smarto-smart-mcp' ) );
		}
		$options['admin'] = array(
			__( 'Content only, as my administrator account', 'smarto-smart-mcp' ),
			/* translators: %s: user display name. */
			sprintf( __( 'The same content work, done as you (%s). Never plugins, themes, users, settings or code. Every action is recorded in the Audit Log.', 'smarto-smart-mcp' ), wp_get_current_user()->display_name ),
		);

		$default = isset( $options['create'] ) ? 'create' : 'admin';

		$out = '<fieldset class="smcp-access smcp-actor-choice"><legend class="smcp-section-label">' . esc_html__( 'Which account should AI apps use on this site?', 'smarto-smart-mcp' ) . '</legend>'
			. '<p class="smcp-access-note">' . esc_html__( 'No account is set up for AI apps yet. Choose one; it is saved when you approve.', 'smarto-smart-mcp' ) . '</p>';
		foreach ( $options as $value => $text ) {
			$out .= '<label class="smcp-level"><input type="radio" name="smartmcp_actor" value="' . esc_attr( $value ) . '"' . checked( $default, $value, false ) . '>'
				. '<span class="smcp-level-text"><strong>' . esc_html( $text[0] ) . '</strong><span class="smcp-muted">' . esc_html( $text[1] ) . '</span></span></label>';
		}
		return $out . '<p class="smcp-access-note">' . esc_html__( 'You can change it any time on Smart MCP > Connections > Permissions.', 'smarto-smart-mcp' ) . '</p></fieldset>';
	}

	/**
	 * Save the account chosen on an approval page. Call only after its nonce was checked.
	 *
	 * @return string Error message, or '' when saved or nothing had to be chosen.
	 */
	public static function apply_posted_choice(): string {
		if ( ! self::needs_choice() || ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		$choice = isset( $_POST['smartmcp_actor'] ) ? sanitize_key( wp_unslash( $_POST['smartmcp_actor'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The approval page checked its nonce.
		$offers = null !== self::full_access();
		if ( 'create' === $choice && current_user_can( 'create_users' ) ) {
			$created = self::create_editor();
			if ( is_wp_error( $created ) ) {
				/* translators: %s: why WordPress could not add the user. */
				return sprintf( __( 'The account for AI apps could not be created: %s', 'smarto-smart-mcp' ), $created->get_error_message() );
			}
		} elseif ( 'admin' === $choice || ( 'full' === $choice && $offers ) ) {
			$settings = Settings::get_instance();
			if ( 'admin' === $choice ) {
				$settings->set( 'mcp_admin_actor_id', get_current_user_id() );
				$settings->set( 'mcp_admin_actor_since', current_time( 'mysql', true ) );
			}
			if ( $offers ) {
				/** This action is documented in includes/admin/class-mcp-actor-section.php */
				do_action( 'smartmcp_mcp_set_full_access', 'full' === $choice );
			}
		} else {
			return __( 'Choose which account AI apps use on this site.', 'smarto-smart-mcp' );
		}

		( new \SmartMCP\Audit\Audit_Logger() )->log(
			array(
				'user_id'    => get_current_user_id(),
				'tool'       => 'connect_ai_access',
				'parameters' => array( 'access' => $choice ),
				'status'     => 'success',
			)
		);
		return '';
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
					'view'       => 'permissions',
				),
				admin_url( 'admin.php' )
			) . '#smcp-actor'
		);
		exit;
	}

	/**
	 * Who AI apps act as right now, in one sentence.
	 *
	 * @param string $mode Current mode.
	 */
	private function summary( string $mode ): string {
		if ( 'full' === $mode ) {
			$admins = get_users(
				array(
					'role'    => 'administrator',
					'number'  => 1,
					'orderby' => 'ID',
					'order'   => 'ASC',
				)
			);
			/* translators: %s: administrator display name. */
			return sprintf( __( 'Right now AI apps have full access as an administrator: apps with browser sign-in act as the administrator who approved them, apps with an API key act as %s.', 'smarto-smart-mcp' ), $admins ? $admins[0]->display_name : __( 'the first administrator', 'smarto-smart-mcp' ) );
		}
		if ( 'admin' === $mode ) {
			$user = get_userdata( Mcp_Auth::admin_actor_id() );
			/* translators: %s: user display name. */
			return sprintf( __( 'Right now AI apps work as %s, limited to content.', 'smarto-smart-mcp' ), $user ? $user->display_name : '' );
		}
		$actor = Mcp_Auth::default_actor_id();
		$user  = $actor ? get_userdata( $actor ) : false;
		if ( ! $user ) {
			return __( 'AI apps have no account to work as yet. Choose or create one below.', 'smarto-smart-mcp' );
		}
		$roles = wp_roles()->get_names();
		$role  = (string) ( $user->roles[0] ?? '' );
		/* translators: 1: user display name, 2: role. */
		return sprintf( __( 'Right now AI apps work as %1$s (%2$s), limited to what that account can do.', 'smarto-smart-mcp' ), $user->display_name, isset( $roles[ $role ] ) ? translate_user_role( $roles[ $role ] ) : $role );
	}

	/**
	 * Render the section.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings   = Settings::get_instance();
		$users      = Mcp_Auth::eligible_users();
		$configured = (int) $settings->get( 'mcp_external_user_id', 0 );
		$mode       = self::current_mode();
		$offered    = null !== self::full_access();
		$has_editor = (bool) array_filter( $users, static fn( $u ) => $u['can_edit_pages'] );
		$is_set     = 'editor' !== $mode || Mcp_Auth::default_actor_id();
		$can_create = ! $has_editor && current_user_can( 'create_users' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only status after a redirect.
		$status   = isset( $_GET['smcp-actor'] ) ? sanitize_key( wp_unslash( $_GET['smcp-actor'] ) ) : '';
		$messages = array(
			'saved'          => array( 'success', __( 'Saved. AI apps use this from their next request.', 'smarto-smart-mcp' ) ),
			'created'        => array( 'success', __( 'Created an Editor account for AI apps and selected it.', 'smarto-smart-mcp' ) ),
			'invalid'        => array( 'error', __( 'That choice cannot be used. Choose a user who can edit posts and is not an administrator.', 'smarto-smart-mcp' ) ),
			'create-failed'  => array( 'error', __( 'The account could not be created.', 'smarto-smart-mcp' ) ),
			'confirm-needed' => array( 'error', __( 'Tick the box to confirm that AI apps may work as your account.', 'smarto-smart-mcp' ) ),
		);
		?>
		<section class="smcp-connect-step-card smcp-actor" id="smcp-actor">
			<h2 class="smcp-actor-title"><?php esc_html_e( 'What can AI apps do on this site?', 'smarto-smart-mcp' ); ?></h2>

			<?php if ( isset( $messages[ $status ] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $messages[ $status ][0] ); ?> inline"><p><?php echo esc_html( $messages[ $status ][1] ); ?></p></div>
			<?php endif; ?>

			<div class="smcp-actor-status <?php echo $is_set ? 'is-set' : 'is-unset'; ?>">
				<span class="smcp-actor-status-dot" aria-hidden="true"></span>
				<span><?php echo esc_html( $this->summary( $mode ) ); ?></span>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="smcp-actor-form smcp-access-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACCESS_ACTION ); ?>">
				<?php wp_nonce_field( self::ACCESS_ACTION ); ?>
				<fieldset class="smcp-actor-options">
					<legend class="screen-reader-text"><?php esc_html_e( 'What can AI apps do on this site?', 'smarto-smart-mcp' ); ?></legend>

					<?php if ( $offered ) : ?>
						<div class="smcp-actor-option<?php echo 'full' === $mode ? ' is-selected' : ''; ?>">
							<label class="smcp-actor-option-head">
								<input type="radio" name="access" value="full" <?php checked( $mode, 'full' ); ?>>
								<strong><?php esc_html_e( 'Everything (full access)', 'smarto-smart-mcp' ); ?></strong>
							</label>
							<span class="smcp-actor-option-desc"><?php esc_html_e( 'Content plus plugins, themes, updates, users, settings and code, as an administrator. Needed to install or update plugins and themes. Only if you trust every connected app.', 'smarto-smart-mcp' ); ?></span>
						</div>
					<?php endif; ?>

					<div class="smcp-actor-option<?php echo 'editor' === $mode ? ' is-selected' : ''; ?>">
						<label class="smcp-actor-option-head">
							<input type="radio" name="access" value="editor" <?php checked( $mode, 'editor' ); ?>>
							<strong><?php esc_html_e( 'Content only, as a separate account', 'smarto-smart-mcp' ); ?></strong>
							<span class="smcp-actor-badge is-muted"><?php echo esc_html( $offered ? __( 'Safest', 'smarto-smart-mcp' ) : __( 'Recommended', 'smarto-smart-mcp' ) ); ?></span>
						</label>
						<span class="smcp-actor-option-desc"><?php esc_html_e( 'Posts, pages, media, comments and store products, as an Editor. Posts they write show that account as the author.', 'smarto-smart-mcp' ); ?></span>
						<?php if ( $users ) : ?>
							<span class="smcp-actor-row">
								<span class="screen-reader-text"><?php esc_html_e( 'Account', 'smarto-smart-mcp' ); ?></span>
								<select name="mcp_external_user_id" aria-label="<?php esc_attr_e( 'Account AI apps work as', 'smarto-smart-mcp' ); ?>">
									<option value="0" <?php selected( $configured, 0 ); ?>><?php esc_html_e( 'Automatic (the most capable)', 'smarto-smart-mcp' ); ?></option>
									<?php foreach ( $users as $candidate ) : ?>
										<option value="<?php echo esc_attr( (string) $candidate['id'] ); ?>" <?php selected( $configured, $candidate['id'] ); ?>>
											<?php echo esc_html( $candidate['name'] . ' (' . $candidate['roles'] . ')' . ( $candidate['can_edit_pages'] ? '' : ' - ' . __( 'cannot edit pages', 'smarto-smart-mcp' ) ) ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</span>
						<?php else : ?>
							<span class="smcp-actor-warn"><?php echo esc_html( $can_create ? __( 'There is no Editor account yet. Create one here.', 'smarto-smart-mcp' ) : __( 'There is no Editor account yet. Ask an administrator who can add users to create one.', 'smarto-smart-mcp' ) ); ?></span>
						<?php endif; ?>
						<?php if ( $can_create ) : ?>
							<span class="smcp-actor-row smcp-actor-create">
								<button type="submit" form="smcp-actor-create" class="smcp-btn smcp-btn-secondary"><?php esc_html_e( 'Create an Editor account for AI apps', 'smarto-smart-mcp' ); ?></button>
							</span>
							<span class="smcp-actor-option-desc"><?php esc_html_e( 'Adds a user named "smart-mcp-ai" with the Editor role and a random password, used only by AI apps. You can remove it any time under Users.', 'smarto-smart-mcp' ); ?></span>
						<?php endif; ?>
					</div>

					<div class="smcp-actor-option<?php echo 'admin' === $mode ? ' is-selected' : ''; ?>">
						<label class="smcp-actor-option-head">
							<input type="radio" name="access" value="admin" <?php checked( $mode, 'admin' ); ?>>
							<strong><?php esc_html_e( 'Content only, as my administrator account', 'smarto-smart-mcp' ); ?></strong>
						</label>
						<span class="smcp-actor-option-desc"><?php esc_html_e( 'The same content work, done as you. Never plugins, themes, users, settings or code. Good for sites with one administrator.', 'smarto-smart-mcp' ); ?></span>
						<?php if ( 'admin' !== $mode ) : ?>
							<label class="smcp-actor-confirm">
								<input type="checkbox" name="confirm_admin" value="1">
								<span>
									<?php
									printf(
										/* translators: %s: user display name. */
										esc_html__( 'I understand that AI apps will create, edit and delete content as me (%s). Every action is recorded in the Audit Log.', 'smarto-smart-mcp' ),
										esc_html( wp_get_current_user()->display_name )
									);
									?>
								</span>
							</label>
						<?php endif; ?>
					</div>
				</fieldset>
				<p><button type="submit" class="smcp-btn smcp-btn-primary"><?php esc_html_e( 'Save', 'smarto-smart-mcp' ); ?></button></p>
			</form>

			<?php if ( $can_create ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="smcp-actor-create" hidden>
					<input type="hidden" name="action" value="<?php echo esc_attr( self::CREATE_ACTION ); ?>">
					<?php wp_nonce_field( self::CREATE_ACTION ); ?>
				</form>
			<?php endif; ?>

			<?php if ( ! $offered ) : ?>
				<p class="smcp-actor-hint"><?php esc_html_e( 'With the free plugin, AI apps work with content only. Full control from an AI app (installing and updating plugins and themes, users, settings and site code) is part of Smart MCP Pro.', 'smarto-smart-mcp' ); ?></p>
			<?php endif; ?>

			<p class="smcp-actor-hint"><?php esc_html_e( 'Every action an AI app takes is recorded in the Audit Log. Keep your API keys private.', 'smarto-smart-mcp' ); ?></p>
		</section>
		<?php
	}
}
