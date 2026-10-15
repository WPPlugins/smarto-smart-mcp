<?php
/**
 * Audit Log admin page.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

use SmartMCP\Audit\Audit_Logger;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows every chat message and tool call Smart MCP recorded, with filters,
 * CSV export and an explicit "Clear log" action.
 */
class Audit_Log_Page {

	public const SLUG = 'smart-mcp-audit';

	private const PER_PAGE      = 25;
	private const EXPORT_ACTION = 'smartmcp_audit_export';
	private const CLEAR_ACTION  = 'smartmcp_audit_clear';
	private const STATUSES      = array( 'success', 'error', 'blocked' );

	/**
	 * Hook the export and clear handlers and the page styles.
	 */
	public function register_hooks(): void {
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( $this, 'handle_export' ) );
		add_action( 'admin_post_' . self::CLEAR_ACTION, array( $this, 'handle_clear' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
	}

	/**
	 * Filters from the request, sanitized.
	 *
	 * @return array{type: string, tool: string, status: string}
	 */
	private function filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters for a listing page.
		$type   = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		$tool   = isset( $_GET['tool'] ) ? sanitize_text_field( wp_unslash( $_GET['tool'] ) ) : '';
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		// phpcs:enable

		return array(
			'type'   => in_array( $type, array( 'chat', 'tool' ), true ) ? $type : '',
			'tool'   => $tool,
			'status' => in_array( $status, self::STATUSES, true ) ? $status : '',
		);
	}

	/**
	 * Page styles, added through the WordPress style API.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_styles( string $hook ): void {
		if ( false === strpos( $hook, self::SLUG ) ) {
			return;
		}
		wp_register_style( 'smart-mcp-audit', false, array(), SMART_MCP_VERSION );
		wp_enqueue_style( 'smart-mcp-audit' );
		wp_add_inline_style(
			'smart-mcp-audit',
			'.smcp-audit-filters{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:12px 0}
			.smcp-audit-table td{vertical-align:top}
			.smcp-audit-table .column-when{width:150px}
			.smcp-audit-table .column-status{width:90px}
			.smcp-audit-status{display:inline-block;padding:2px 8px;border-radius:10px;font-size:12px;font-weight:600;background:#f0f0f1}
			.smcp-audit-status.is-success{background:#edfaef;color:#00a32a}
			.smcp-audit-status.is-error{background:#fcf0f1;color:#d63638}
			.smcp-audit-status.is-blocked{background:#fcf9e8;color:#996800}
			.smcp-audit-table pre{white-space:pre-wrap;word-break:break-word;max-height:320px;overflow:auto;background:#f6f7f7;padding:8px;margin:6px 0 0}
			.smcp-audit-table summary{cursor:pointer;color:#2271b1}
			.smcp-audit-clear{margin-top:28px;padding:16px;border:1px solid #dcdcde;background:#fff;max-width:640px}'
		);
	}

	/**
	 * Pretty-print a stored JSON value for display.
	 *
	 * @param string|null $json  Stored JSON.
	 * @param int         $limit Maximum characters.
	 */
	private function pretty( ?string $json, int $limit = 4000 ): string {
		if ( null === $json || '' === $json ) {
			return '';
		}
		$decoded = json_decode( $json, true );
		$text    = null === $decoded ? $json : (string) wp_json_encode( $decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return strlen( $text ) > $limit ? substr( $text, 0, $limit ) . "\n…" : $text;
	}

	/**
	 * Display name for a user ID, cached per request.
	 *
	 * @param int $user_id User ID.
	 */
	private function user_label( int $user_id ): string {
		static $cache = array();
		if ( ! isset( $cache[ $user_id ] ) ) {
			$user              = $user_id ? get_userdata( $user_id ) : false;
			$cache[ $user_id ] = $user ? $user->display_name : __( 'External client', 'smarto-smart-mcp' );
		}
		return $cache[ $user_id ];
	}

	/**
	 * Render the page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$logger  = new Audit_Logger();
		$filters = $this->filters();
		$query   = array_filter( $filters );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Pagination only.
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$total = $logger->count( $query );
		$rows  = $logger->query(
			$query + array(
				'limit'  => self::PER_PAGE,
				'offset' => ( $paged - 1 ) * self::PER_PAGE,
			)
		);
		$pages = (int) ceil( $total / self::PER_PAGE );
		$tools = $logger->tool_names();

		$export_url = wp_nonce_url(
			add_query_arg( array_merge( array( 'action' => self::EXPORT_ACTION ), $query ), admin_url( 'admin-post.php' ) ),
			self::EXPORT_ACTION
		);
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Audit Log', 'smarto-smart-mcp' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( $export_url ); ?>"><?php esc_html_e( 'Export CSV', 'smarto-smart-mcp' ); ?></a>
			<hr class="wp-header-end">
			<p><?php esc_html_e( 'Every chat message and every tool call made through Smart MCP, from the chat, MCP clients and Telegram, with its result.', 'smarto-smart-mcp' ); ?></p>

			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice after a redirect.
			if ( isset( $_GET['cleared'] ) ) :
				?>
				<div class="notice notice-success is-dismissible"><p>
					<?php
					/* translators: %d: number of deleted log entries. */
					echo esc_html( sprintf( _n( '%d log entry deleted.', '%d log entries deleted.', absint( wp_unslash( $_GET['cleared'] ) ), 'smarto-smart-mcp' ), absint( wp_unslash( $_GET['cleared'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					?>
				</p></div>
			<?php endif; ?>

			<form method="get" class="smcp-audit-filters">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<label class="screen-reader-text" for="smcp-audit-type"><?php esc_html_e( 'Type', 'smarto-smart-mcp' ); ?></label>
				<select name="type" id="smcp-audit-type">
					<option value=""><?php esc_html_e( 'All entries', 'smarto-smart-mcp' ); ?></option>
					<option value="tool" <?php selected( $filters['type'], 'tool' ); ?>><?php esc_html_e( 'Tool calls', 'smarto-smart-mcp' ); ?></option>
					<option value="chat" <?php selected( $filters['type'], 'chat' ); ?>><?php esc_html_e( 'Chat messages', 'smarto-smart-mcp' ); ?></option>
				</select>
				<label class="screen-reader-text" for="smcp-audit-tool"><?php esc_html_e( 'Tool', 'smarto-smart-mcp' ); ?></label>
				<select name="tool" id="smcp-audit-tool">
					<option value=""><?php esc_html_e( 'All tools', 'smarto-smart-mcp' ); ?></option>
					<?php foreach ( $tools as $tool ) : ?>
						<option value="<?php echo esc_attr( $tool ); ?>" <?php selected( $filters['tool'], $tool ); ?>><?php echo esc_html( $tool ); ?></option>
					<?php endforeach; ?>
				</select>
				<label class="screen-reader-text" for="smcp-audit-status"><?php esc_html_e( 'Status', 'smarto-smart-mcp' ); ?></label>
				<select name="status" id="smcp-audit-status">
					<option value=""><?php esc_html_e( 'All statuses', 'smarto-smart-mcp' ); ?></option>
					<?php foreach ( self::STATUSES as $status ) : ?>
						<option value="<?php echo esc_attr( $status ); ?>" <?php selected( $filters['status'], $status ); ?>><?php echo esc_html( ucfirst( $status ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'smarto-smart-mcp' ); ?></button>
				<span class="displaying-num">
					<?php
					/* translators: %s: number of log entries. */
					echo esc_html( sprintf( _n( '%s entry', '%s entries', $total, 'smarto-smart-mcp' ), number_format_i18n( $total ) ) );
					?>
				</span>
			</form>

			<table class="widefat striped smcp-audit-table">
				<thead>
					<tr>
						<th scope="col" class="column-when"><?php esc_html_e( 'When', 'smarto-smart-mcp' ); ?></th>
						<th scope="col"><?php esc_html_e( 'User', 'smarto-smart-mcp' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Activity', 'smarto-smart-mcp' ); ?></th>
						<th scope="col" class="column-status"><?php esc_html_e( 'Status', 'smarto-smart-mcp' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Details', 'smarto-smart-mcp' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $rows ) : ?>
						<tr><td colspan="5"><?php esc_html_e( 'No log entries yet. Activity appears here as soon as the AI is used.', 'smarto-smart-mcp' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $rows as $row ) : ?>
						<?php
						$is_tool = ! empty( $row->tool );
						$status  = (string) $row->status;
						$model   = trim( (string) $row->provider . ' ' . (string) $row->model );
						?>
						<tr>
							<td class="column-when"><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (string) $row->created_at ) ); ?></td>
							<td><?php echo esc_html( $this->user_label( (int) $row->user_id ) ); ?></td>
							<td>
								<?php if ( $is_tool ) : ?>
									<strong><?php echo esc_html( (string) $row->tool ); ?></strong>
								<?php else : ?>
									<strong><?php esc_html_e( 'Chat message', 'smarto-smart-mcp' ); ?></strong>
									<br><?php echo esc_html( wp_trim_words( (string) $row->prompt, 20 ) ); ?>
								<?php endif; ?>
								<?php if ( '' !== $model ) : ?>
									<br><span class="description"><?php echo esc_html( $model ); ?></span>
								<?php endif; ?>
							</td>
							<td class="column-status"><span class="smcp-audit-status is-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( ucfirst( $status ) ); ?></span></td>
							<td>
								<?php if ( $is_tool && ( $row->parameters || $row->result ) ) : ?>
									<details>
										<summary><?php esc_html_e( 'Parameters and result', 'smarto-smart-mcp' ); ?></summary>
										<?php if ( $row->parameters ) : ?>
											<pre><?php echo esc_html( $this->pretty( $row->parameters ) ); ?></pre>
										<?php endif; ?>
										<?php if ( $row->result ) : ?>
											<pre><?php echo esc_html( $this->pretty( $row->result ) ); ?></pre>
										<?php endif; ?>
									</details>
								<?php elseif ( ! $is_tool && $row->prompt ) : ?>
									<details>
										<summary><?php esc_html_e( 'Full message', 'smarto-smart-mcp' ); ?></summary>
										<pre><?php echo esc_html( $this->pretty( $row->prompt ) ); ?></pre>
									</details>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( $pages > 1 ) : ?>
				<div class="tablenav bottom"><div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						(string) paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'format'  => '',
								'current' => $paged,
								'total'   => $pages,
							)
						)
					);
					?>
				</div></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="smcp-audit-clear">
				<h2><?php esc_html_e( 'Clear the log', 'smarto-smart-mcp' ); ?></h2>
				<p><?php esc_html_e( 'Permanently delete all log entries. Export a CSV first if you need a copy.', 'smarto-smart-mcp' ); ?></p>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::CLEAR_ACTION ); ?>">
				<?php wp_nonce_field( self::CLEAR_ACTION ); ?>
				<label><input type="checkbox" name="confirm" value="1" required> <?php esc_html_e( 'I understand this cannot be undone.', 'smarto-smart-mcp' ); ?></label>
				<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Delete all entries', 'smarto-smart-mcp' ); ?></button>
			</form>
		</div>
		<?php
	}

	/**
	 * One CSV field. Values that a spreadsheet could run as a formula are
	 * prefixed with an apostrophe.
	 *
	 * @param mixed $value Value.
	 */
	private function csv_field( $value ): string {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$value = "'" . $value;
		}
		return '"' . str_replace( '"', '""', $value ) . '"';
	}

	/**
	 * Download the filtered log as CSV (up to 5,000 entries).
	 */
	public function handle_export(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to export the log.', 'smarto-smart-mcp' ), 403 );
		}
		check_admin_referer( self::EXPORT_ACTION );

		$logger = new Audit_Logger();
		$query  = array_filter( $this->filters() );
		$lines  = array( implode( ',', array_map( array( $this, 'csv_field' ), array( 'id', 'date', 'user', 'tool', 'status', 'provider', 'model', 'prompt', 'parameters', 'result' ) ) ) );

		for ( $offset = 0; $offset < 5000; $offset += 200 ) {
			$rows = $logger->query(
				$query + array(
					'limit'  => 200,
					'offset' => $offset,
				)
			);
			foreach ( $rows as $row ) {
				$lines[] = implode(
					',',
					array_map(
						array( $this, 'csv_field' ),
						array( $row->id, $row->created_at, $this->user_label( (int) $row->user_id ), $row->tool, $row->status, $row->provider, $row->model, $row->prompt, $row->parameters, $row->result )
					)
				);
			}
			if ( count( $rows ) < 200 ) {
				break;
			}
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=smart-mcp-audit-' . gmdate( 'Y-m-d' ) . '.csv' );
		header( 'X-Content-Type-Options: nosniff' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file download, not HTML; every field is quoted by csv_field().
		echo "\xEF\xBB\xBF" . implode( "\r\n", $lines );
		exit;
	}

	/**
	 * Delete all entries after an explicit confirmation.
	 */
	public function handle_clear(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to clear the log.', 'smarto-smart-mcp' ), 403 );
		}
		check_admin_referer( self::CLEAR_ACTION );

		$deleted = 0;
		if ( isset( $_POST['confirm'] ) && '1' === sanitize_key( wp_unslash( $_POST['confirm'] ) ) ) {
			$deleted = ( new Audit_Logger() )->clear();
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::SLUG,
					'cleared' => $deleted,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
