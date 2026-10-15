<?php
/**
 * Context admin page — site-level instructions for AI agents.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

use SmartMCP\Settings\Settings;

/**
 * Renders the Context subpage: a read-only system context preview and an
 * editable user context textarea with on/off toggle.
 */
class Context_Page {

	/**
	 * Option names.
	 */
	public const CONTEXT_ENABLED_OPTION  = 'smartmcp_context_enabled';
	public const CONTEXT_CONTENT_OPTION  = 'smartmcp_context_content';

	/**
	 * Page slug.
	 */
	public const PAGE_SLUG = 'smart-mcp-context';

	/**
	 * Render the full page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$notice = $this->handle_post();

		echo '<div class="wrap">';
		echo '<div class="smcp-ui smcp-context-page" id="smartmcp-context-page">';

		echo '<header class="smcp-page-header">';
		echo '<div class="smcp-page-title-group">';
		echo '<h1>' . esc_html__( 'Context', 'smarto-smart-mcp' ) . '</h1>';
		echo '<p>' . esc_html__( 'Review the system context agents receive, then add site-specific instructions that apply in every conversation.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';
		echo '</header>';

		if ( $notice ) {
			Page_Helpers::render_notice( $notice['message'], $notice['type'] );
		}

		$this->render_system_context_section();
		$this->render_user_context_section();

		echo '</div>';
		echo '</div>';
	}

	/**
	 * Handle POST submissions.
	 *
	 * @return array{type:string,message:string}|null
	 */
	private function handle_post(): ?array {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- REQUEST_METHOD is a server-set constant compared against a literal.
		if ( ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) !== 'POST' ) {
			return null;
		}

		$action = isset( $_POST['smartmcp_context_action'] )
			? sanitize_key( wp_unslash( $_POST['smartmcp_context_action'] ) )
			: '';

		if ( ! in_array( $action, array( 'toggle_context', 'save_context' ), true ) ) {
			return null;
		}

		check_admin_referer( 'smartmcp_context' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage context.', 'smarto-smart-mcp' ) );
		}

		if ( 'toggle_context' === $action ) {
			return $this->handle_toggle();
		}

		return $this->handle_save();
	}

	/**
	 * Handle toggle action.
	 *
	 * @return array{type:string,message:string}
	 */
	private function handle_toggle(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_post() via check_admin_referer().
		$enable = isset( $_POST['context_enabled'] ) && '1' === sanitize_key( wp_unslash( $_POST['context_enabled'] ) );
		update_option( self::CONTEXT_ENABLED_OPTION, $enable ? '1' : '0' );

		return array(
			'type'    => 'success',
			'message' => $enable
				? __( 'User context enabled for agents.', 'smarto-smart-mcp' )
				: __( 'User context disabled for agents. Content is kept.', 'smarto-smart-mcp' ),
		);
	}

	/**
	 * Handle save action.
	 *
	 * @return array{type:string,message:string}
	 */
	private function handle_save(): array {
		// Nonce verified in handle_post() via check_admin_referer(); content sanitized below.
		$raw = isset( $_POST['context_content'] ) ? wp_unslash( $_POST['context_content'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( is_array( $raw ) ) {
			$raw = '';
		}

		$content = sanitize_textarea_field( $raw );
		update_option( self::CONTEXT_CONTENT_OPTION, $content );

		return array(
			'type'    => 'success',
			'message' => __( 'User context saved.', 'smarto-smart-mcp' ),
		);
	}

	/**
	 * Render the system context section.
	 */
	private function render_system_context_section(): void {
		$preview = $this->build_system_context();
		$excerpt = $this->truncate_lines( $preview, 8 );
		?>
		<section class="smcp-card">
			<div class="smcp-card-header">
				<div class="smcp-card-title-area">
					<h2><?php esc_html_e( 'System context', 'smarto-smart-mcp' ); ?></h2>
					<p><?php esc_html_e( 'Read-only instructions Smart MCP generates for this site. Shown here for visibility and not editable from this page.', 'smarto-smart-mcp' ); ?></p>
				</div>
			</div>

			<details>
				<summary><?php esc_html_e( 'Show full system context', 'smarto-smart-mcp' ); ?></summary>
				<pre class="smartmcp-system-preview is-full"><?php echo esc_html( $preview ); ?></pre>
			</details>
			<pre class="smartmcp-system-preview is-excerpt"><?php echo esc_html( $excerpt ); ?></pre>
		</section>
		<?php
	}

	/**
	 * Build the system context string.
	 *
	 * @return string
	 */
	private function build_system_context(): string {
		global $wp_version;

		$settings = Settings::get_instance()->get_all();

		$provider_labels = array(
			'openai'     => 'OpenAI',
			'anthropic'  => 'Anthropic (Claude)',
			'openrouter' => 'OpenRouter',
			'gemini'     => 'Google Gemini',
			'custom'     => 'Custom (OpenAI-compatible)',
		);

		$provider_id = (string) ( $settings['provider'] ?? 'openai' );
		$provider    = $provider_labels[ $provider_id ] ?? ucfirst( $provider_id );
		$model       = (string) ( $settings['default_model'] ?? '' );

		$lines = array(
			'## Smart MCP — System Context',
			'',
			'### Environment',
			'- WordPress: ' . $wp_version,
			'- PHP: ' . PHP_VERSION,
			'- Smart MCP: ' . SMART_MCP_VERSION,
			'- Site URL: ' . get_site_url(),
			'- Locale: ' . get_locale(),
			'- Multisite: ' . ( is_multisite() ? 'Yes' : 'No' ),
			'- Debug mode: ' . ( ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ? 'On' : 'Off' ),
			'',
			'### AI Provider',
			'- Provider: ' . $provider,
			'- Default model: ' . ( $model ?: 'Not configured' ),
			'- Permission policy: ' . ( $settings['permission_policy'] ?? 'standard' ),
			'',
			'### Rules',
			'- When the user asks you to DO something, just DO it by calling the relevant tool immediately.',
			'- Do NOT do dry-run checks before doing the real action.',
			'- After a tool completes, confirm concisely what happened in 1 sentence.',
			'- Do not narrate your thought process or explain what you are about to do.',
		);

		if ( $this->is_user_context_enabled() && $this->get_user_context() !== '' ) {
			$lines = array_merge(
				$lines,
				array(
					'',
					'### Site-specific instructions',
					'The site owner has provided additional context below. Follow these instructions in every conversation.',
				)
			);
		}

		return implode( "\n", $lines );
	}

	/**
	 * Render the user context section.
	 */
	private function render_user_context_section(): void {
		$is_enabled   = $this->is_user_context_enabled();
		$content      = $this->get_user_context();
		$submit_value = $is_enabled ? '0' : '1';
		$toggle_label = $is_enabled
			? __( 'Disable user context', 'smarto-smart-mcp' )
			: __( 'Enable user context', 'smarto-smart-mcp' );
		$toggle_class = $is_enabled ? 'smcp-btn smcp-btn-secondary' : 'smcp-btn smcp-btn-primary';
		$status_class = $is_enabled ? 'is-on' : 'is-off';
		$status_label = $is_enabled ? __( 'On', 'smarto-smart-mcp' ) : __( 'Off', 'smarto-smart-mcp' );
		$hint         = $is_enabled
			? __( 'User-added context is prepended to the system instructions shown to agents.', 'smarto-smart-mcp' )
			: __( 'User-added context is hidden from agents. Content stays in place and is used again when you re-enable.', 'smarto-smart-mcp' );
		$form_url     = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		?>
		<section class="smcp-card">
			<div class="smcp-card-header">
				<div class="smcp-card-title-area">
					<h2><?php esc_html_e( 'User context', 'smarto-smart-mcp' ); ?></h2>
					<p><?php esc_html_e( 'Additional instructions provided by this site owner for all connected agents.', 'smarto-smart-mcp' ); ?></p>
				</div>
			</div>

			<div class="smcp-toggle-row">
				<div class="smcp-toggle-info">
					<span class="smcp-toggle-label"><?php esc_html_e( 'User context', 'smarto-smart-mcp' ); ?>: <?php echo esc_html( $status_label ); ?></span>
					<span class="smcp-toggle-sub"><?php echo esc_html( $hint ); ?></span>
				</div>
				<form method="post" action="<?php echo esc_url( $form_url ); ?>">
					<?php wp_nonce_field( 'smartmcp_context' ); ?>
					<input type="hidden" name="smartmcp_context_action" value="toggle_context">
					<input type="hidden" name="context_enabled" value="<?php echo esc_attr( $submit_value ); ?>">
					<button type="submit" class="<?php echo esc_attr( $toggle_class ); ?>"><?php echo esc_html( $toggle_label ); ?></button>
				</form>
			</div>

			<div class="smcp-field">
				<label><?php esc_html_e( 'Custom instructions', 'smarto-smart-mcp' ); ?></label>
				<p class="description"><?php esc_html_e( 'Write instructions the AI should follow in every conversation. Markdown is supported.', 'smarto-smart-mcp' ); ?></p>
			</div>

			<form method="post" action="<?php echo esc_url( $form_url ); ?>" class="smcp-field">
				<?php wp_nonce_field( 'smartmcp_context' ); ?>
				<input type="hidden" name="smartmcp_context_action" value="save_context">

				<textarea
					name="context_content"
					id="smartmcp-context-content"
					rows="12"
					class="large-text code"
					placeholder="<?php esc_attr_e( 'Write site-specific instructions for the AI…', 'smarto-smart-mcp' ); ?>"
					<?php echo $is_enabled ? '' : 'disabled'; ?>
				><?php echo esc_textarea( $content ); ?></textarea>
				<p class="description"><?php esc_html_e( 'This content is only sent to the AI once per conversation when the chat starts, not with every message.', 'smarto-smart-mcp' ); ?></p>

				<div class="smcp-save-row">
					<button type="submit" class="smcp-btn smcp-btn-primary" <?php echo $is_enabled ? '' : 'disabled'; ?>>
						<?php esc_html_e( 'Save context', 'smarto-smart-mcp' ); ?>
					</button>
				</div>
			</form>
		</section>
		<?php
	}

	/**
	 * Whether user context is enabled.
	 *
	 * @return bool
	 */
	public static function is_user_context_enabled(): bool {
		return (bool) filter_var(
			get_option( self::CONTEXT_ENABLED_OPTION, '1' ),
			FILTER_VALIDATE_BOOLEAN
		);
	}

	/**
	 * Get the user context content.
	 *
	 * @return string
	 */
	public static function get_user_context(): string {
		$raw = get_option( self::CONTEXT_CONTENT_OPTION, '' );
		return is_string( $raw ) ? $raw : '';
	}

	/**
	 * Truncate a string to a given number of lines.
	 *
	 * @param string $text      The text to truncate.
	 * @param int    $max_lines Maximum number of lines.
	 * @return string
	 */
	private function truncate_lines( string $text, int $max_lines ): string {
		if ( $max_lines < 1 ) {
			return '...';
		}

		$normalized = preg_replace( '/\r\n?/', "\n", $text ) ?? $text;
		$lines      = explode( "\n", ltrim( $normalized, "\n" ) );

		if ( count( $lines ) <= $max_lines ) {
			return implode( "\n", $lines );
		}

		$excerpt = array_slice( $lines, 0, $max_lines );
		$excerpt[] = '...';

		return implode( "\n", $excerpt );
	}
}
