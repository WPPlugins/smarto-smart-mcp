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
	private const DELETE_ACTION = 'smartmcp_audit_delete';
	private const STATUSES      = array( 'success', 'error', 'blocked' );

	/**
	 * Hook the export and clear handlers and the page styles.
	 */
	public function register_hooks(): void {
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( $this, 'handle_export' ) );
		add_action( 'admin_post_' . self::CLEAR_ACTION, array( $this, 'handle_clear' ) );
		add_action( 'admin_post_' . self::DELETE_ACTION, array( $this, 'handle_delete' ) );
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
		$this->enqueue_script( $hook );
		if ( false === strpos( $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'smart-mcp-audit', SMART_MCP_PLUGIN_URL . 'assets/admin/audit.css', array(), Assets::version( 'assets/admin/audit.css' ) );
	}

	/**
	 * One number in the rail.
	 *
	 * @param string $icon  Icon name.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $url   Optional link that filters the list.
	 */
	private function figure( string $icon, string $label, string $value, string $url = '' ): void {
		$paths = array(
			'list'   => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
			'tool'   => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.8-3.8a6 6 0 0 1-7.9 7.9l-6.9 6.9a2.1 2.1 0 0 1-3-3l6.9-6.9a6 6 0 0 1 7.9-7.9Z"/>',
			'chat'   => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2Z"/>',
			'alert'  => '<circle cx="12" cy="12" r="9"/><path d="M12 8v4M12 16h.01"/>',
			'clock'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			'shield' => '<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6Z"/><path d="m9 9 6 6M15 9l-6 6"/>',
		);
		$svg   = '<svg class="smcp-al-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . wp_kses(
			$paths[ $icon ],
			array(
				'path'   => array( 'd' => true ),
				'circle' => array(
					'cx' => true,
					'cy' => true,
					'r'  => true,
				),
			)
		) . '</svg>';
		$body  = '<div><span>' . esc_html( $label ) . '</span><strong>' . esc_html( $value ) . '</strong></div>';

		if ( '' !== $url ) {
			echo '<a class="smcp-al-figure" href="' . esc_url( $url ) . '">' . $svg . $body . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Both parts are escaped above.
			return;
		}
		echo '<div class="smcp-al-figure">' . $svg . $body . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Both parts are escaped above.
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

		$export_url  = wp_nonce_url(
			add_query_arg( array_merge( array( 'action' => self::EXPORT_ACTION ), $query ), admin_url( 'admin-post.php' ) ),
			self::EXPORT_ACTION
		);
		$base_url    = admin_url( 'admin.php?page=' . self::SLUG );
		$all_count   = $query ? $logger->count() : $total;
		$tool_count  = $logger->count( array( 'type' => 'tool' ) );
		$chat_count  = $logger->count( array( 'type' => 'chat' ) );
		$error_count = $logger->count( array( 'status' => 'error' ) );
		$block_count = $logger->count( array( 'status' => 'blocked' ) );
		$latest      = $query ? $logger->query( array( 'limit' => 1 ) ) : array_slice( $rows, 0, 1 );
		$first       = $total ? ( $paged - 1 ) * self::PER_PAGE + 1 : 0;
		$last        = ( $paged - 1 ) * self::PER_PAGE + count( $rows );
		?>
		<div class="wrap smcp-audit-page">
			<hr class="wp-header-end">

			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice after a redirect.
			if ( isset( $_GET['cleared'] ) || isset( $_GET['deleted'] ) ) :
				?>
				<div class="notice notice-success is-dismissible"><p>
					<?php
					$smcp_deleted = absint( wp_unslash( $_GET['cleared'] ?? $_GET['deleted'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					/* translators: %d: number of deleted log entries. */
					echo esc_html( sprintf( _n( '%d log entry deleted.', '%d log entries deleted.', $smcp_deleted, 'smarto-smart-mcp' ), $smcp_deleted ) );
					?>
				</p></div>
			<?php endif; ?>

			<div class="smcp-al-app">
				<aside class="smcp-al-rail" aria-label="<?php esc_attr_e( 'Log summary', 'smarto-smart-mcp' ); ?>">
					<div class="smcp-al-rail-title"><?php esc_html_e( 'Log summary', 'smarto-smart-mcp' ); ?></div>
					<?php
					$this->figure( 'list', __( 'All entries', 'smarto-smart-mcp' ), number_format_i18n( $all_count ), $base_url );
					$this->figure( 'tool', __( 'Tool calls', 'smarto-smart-mcp' ), number_format_i18n( $tool_count ), add_query_arg( 'type', 'tool', $base_url ) );
					$this->figure( 'chat', __( 'Chat messages', 'smarto-smart-mcp' ), number_format_i18n( $chat_count ), add_query_arg( 'type', 'chat', $base_url ) );
					$this->figure( 'alert', __( 'Errors', 'smarto-smart-mcp' ), number_format_i18n( $error_count ), $error_count ? add_query_arg( 'status', 'error', $base_url ) : '' );
					$this->figure( 'shield', __( 'Blocked', 'smarto-smart-mcp' ), number_format_i18n( $block_count ), $block_count ? add_query_arg( 'status', 'blocked', $base_url ) : '' );
					$this->figure(
						'clock',
						__( 'Last activity', 'smarto-smart-mcp' ),
						$latest
							/* translators: %s: time since the last log entry, such as "5 mins". */
							? sprintf( __( '%s ago', 'smarto-smart-mcp' ), human_time_diff( (int) mysql2date( 'U', (string) $latest[0]->created_at ), (int) current_time( 'timestamp' ) ) ) // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- created_at is stored in site time.
							: __( 'Nothing yet', 'smarto-smart-mcp' )
					);
					?>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="smcp-audit-clear">
						<h2><?php esc_html_e( 'Delete entries', 'smarto-smart-mcp' ); ?></h2>
						<p><?php esc_html_e( 'Permanently delete log entries. Export a CSV first if you need a copy.', 'smarto-smart-mcp' ); ?></p>
						<input type="hidden" name="action" value="<?php echo esc_attr( self::CLEAR_ACTION ); ?>">
						<?php wp_nonce_field( self::CLEAR_ACTION ); ?>
						<label for="smcp-al-period" class="smcp-al-period-label"><?php esc_html_e( 'Entries from', 'smarto-smart-mcp' ); ?></label>
						<select name="period" id="smcp-al-period">
							<option value="1"><?php esc_html_e( 'Today', 'smarto-smart-mcp' ); ?></option>
							<option value="3"><?php esc_html_e( 'The last 3 days', 'smarto-smart-mcp' ); ?></option>
							<option value="7"><?php esc_html_e( 'The last 7 days', 'smarto-smart-mcp' ); ?></option>
							<option value="all"><?php esc_html_e( 'All time', 'smarto-smart-mcp' ); ?></option>
						</select>
						<label class="smcp-al-check"><input type="checkbox" name="confirm" value="1" required> <span><?php esc_html_e( 'I understand this cannot be undone.', 'smarto-smart-mcp' ); ?></span></label>
						<button type="submit" class="smcp-al-btn is-danger" <?php disabled( 0, $all_count ); ?>><?php esc_html_e( 'Delete entries', 'smarto-smart-mcp' ); ?></button>
					</form>
				</aside>

				<div class="smcp-al-main">
					<div class="smcp-al-top">
						<div>
							<h2><?php esc_html_e( 'Activity', 'smarto-smart-mcp' ); ?></h2>
							<p class="displaying-num">
								<?php
								if ( $total ) {
									echo esc_html(
										sprintf(
											/* translators: 1: first entry shown, 2: last entry shown, 3: number of entries. */
											__( 'Showing %1$s to %2$s of %3$s', 'smarto-smart-mcp' ),
											number_format_i18n( $first ),
											number_format_i18n( $last ),
											number_format_i18n( $total )
										)
									);
								} else {
									/* translators: %s: number of log entries. */
									echo esc_html( sprintf( _n( '%s entry', '%s entries', $total, 'smarto-smart-mcp' ), number_format_i18n( $total ) ) );
								}
								?>
							</p>
						</div>
						<a class="smcp-al-btn smcp-audit-tools" href="<?php echo esc_url( $export_url ); ?>">
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg>
							<?php $query ? esc_html_e( 'Export filtered CSV', 'smarto-smart-mcp' ) : esc_html_e( 'Export CSV', 'smarto-smart-mcp' ); ?>
						</a>
					</div>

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
						<button type="submit" class="smcp-al-btn is-primary"><?php esc_html_e( 'Filter', 'smarto-smart-mcp' ); ?></button>
						<?php if ( $query ) : ?>
							<a class="smcp-al-reset" href="<?php echo esc_url( $base_url ); ?>"><?php esc_html_e( 'Clear filters', 'smarto-smart-mcp' ); ?></a>
						<?php endif; ?>
					</form>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="smcp-al-bulk" id="smcp-al-bulk">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::DELETE_ACTION ); ?>">
					<input type="hidden" name="back" value="<?php echo esc_attr( (string) add_query_arg( $query + ( $paged > 1 ? array( 'paged' => $paged ) : array() ), $base_url ) ); ?>">
					<?php wp_nonce_field( self::DELETE_ACTION ); ?>
					<?php if ( $rows ) : ?>
						<div class="smcp-al-bulkbar">
							<button type="submit" class="smcp-al-btn is-danger smcp-al-delete-selected" disabled><?php esc_html_e( 'Delete selected', 'smarto-smart-mcp' ); ?></button>
						</div>
					<?php endif; ?>
					<table class="smcp-audit-table">
						<thead>
							<tr>
								<td class="column-cb">
									<?php if ( $rows ) : ?>
										<label class="screen-reader-text" for="smcp-al-all"><?php esc_html_e( 'Select all', 'smarto-smart-mcp' ); ?></label><input type="checkbox" id="smcp-al-all">
									<?php endif; ?>
								</td>
								<th scope="col" class="column-when"><?php esc_html_e( 'When', 'smarto-smart-mcp' ); ?></th>
								<th scope="col" class="column-user"><?php esc_html_e( 'User', 'smarto-smart-mcp' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Activity', 'smarto-smart-mcp' ); ?></th>
								<th scope="col" class="column-status"><?php esc_html_e( 'Status', 'smarto-smart-mcp' ); ?></th>
								<td class="column-delete"></td>
							</tr>
						</thead>
						<tbody>
							<?php if ( ! $rows ) : ?>
								<tr class="smcp-al-empty"><td colspan="6">
									<?php
									if ( $query ) {
										esc_html_e( 'No entries match these filters.', 'smarto-smart-mcp' );
									} else {
										esc_html_e( 'No log entries yet. Activity appears here as soon as the AI is used.', 'smarto-smart-mcp' );
									}
									?>
								</td></tr>
							<?php endif; ?>
							<?php foreach ( $rows as $row ) : ?>
								<?php
								$is_tool = ! empty( $row->tool );
								$status  = (string) $row->status;
								$model   = trim( (string) $row->provider . ' ' . (string) $row->model );
								?>
								<tr>
									<td class="column-cb"><label class="screen-reader-text" for="smcp-al-<?php echo esc_attr( (string) $row->id ); ?>"><?php esc_html_e( 'Select entry', 'smarto-smart-mcp' ); ?></label><input type="checkbox" name="ids[]" value="<?php echo esc_attr( (string) $row->id ); ?>" id="smcp-al-<?php echo esc_attr( (string) $row->id ); ?>" class="smcp-al-cb"></td>
									<td class="column-when">
										<span class="smcp-al-date"><?php echo esc_html( mysql2date( get_option( 'date_format' ), (string) $row->created_at ) ); ?></span>
										<span class="smcp-al-time"><?php echo esc_html( mysql2date( get_option( 'time_format' ), (string) $row->created_at ) ); ?></span>
									</td>
									<td class="column-user"><?php echo esc_html( $this->user_label( (int) $row->user_id ) ); ?></td>
									<td class="column-activity">
										<?php if ( $is_tool ) : ?>
											<strong class="smcp-al-tool"><?php echo esc_html( (string) $row->tool ); ?></strong>
										<?php else : ?>
											<strong><?php esc_html_e( 'Chat message', 'smarto-smart-mcp' ); ?></strong>
											<span class="smcp-al-prompt"><?php echo esc_html( wp_trim_words( (string) $row->prompt, 20 ) ); ?></span>
										<?php endif; ?>
										<?php if ( '' !== $model ) : ?>
											<span class="smcp-al-model"><?php echo esc_html( $model ); ?></span>
										<?php endif; ?>
										<?php if ( $is_tool && ( $row->parameters || $row->result ) ) : ?>
											<details>
												<summary><?php esc_html_e( 'Parameters and result', 'smarto-smart-mcp' ); ?></summary>
												<?php if ( $row->parameters ) : ?>
													<div class="smcp-al-pre-label"><?php esc_html_e( 'Parameters', 'smarto-smart-mcp' ); ?></div>
													<pre><?php echo esc_html( $this->pretty( $row->parameters ) ); ?></pre>
												<?php endif; ?>
												<?php if ( $row->result ) : ?>
													<div class="smcp-al-pre-label"><?php esc_html_e( 'Result', 'smarto-smart-mcp' ); ?></div>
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
									<td class="column-status"><span class="smcp-audit-status is-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( ucfirst( $status ) ); ?></span></td>
									<td class="column-delete"><button type="submit" name="single" value="<?php echo esc_attr( (string) $row->id ); ?>" class="smcp-al-row-delete" aria-label="<?php esc_attr_e( 'Delete this entry', 'smarto-smart-mcp' ); ?>"><?php esc_html_e( 'Delete', 'smarto-smart-mcp' ); ?></button></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					</form>

					<?php if ( $pages > 1 ) : ?>
						<nav class="smcp-al-pages" aria-label="<?php esc_attr_e( 'Log pages', 'smarto-smart-mcp' ); ?>">
							<?php
							echo wp_kses_post(
								(string) paginate_links(
									array(
										'base'      => add_query_arg( 'paged', '%#%' ),
										'format'    => '',
										'current'   => $paged,
										'total'     => $pages,
										'end_size'  => 1,
										'mid_size'  => 1,
										'prev_text' => __( 'Previous', 'smarto-smart-mcp' ),
										'next_text' => __( 'Next', 'smarto-smart-mcp' ),
									)
								)
							);
							?>
						</nav>
					<?php endif; ?>
				</div>
			</div>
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
	 * Select all, the Delete selected button and "are you sure" prompts.
	 *
	 * @param string $hook Admin page hook.
	 */
	private function enqueue_script( string $hook ): void {
		if ( false === strpos( $hook, self::SLUG ) ) {
			return;
		}
		wp_register_script( 'smartmcp-audit-log', '', array(), SMART_MCP_VERSION, true );
		wp_enqueue_script( 'smartmcp-audit-log' );
		$t = array(
			'one'      => __( 'Delete this log entry? This cannot be undone.', 'smarto-smart-mcp' ),
			/* translators: %d: number of entries. */
			'selected' => __( 'Delete %d selected log entries? This cannot be undone.', 'smarto-smart-mcp' ),
		);
		wp_add_inline_script(
			'smartmcp-audit-log',
			'(function(){var T=' . wp_json_encode( $t ) . ';' . <<<'JS'
var form=document.getElementById('smcp-al-bulk');if(!form){return;}
var all=document.getElementById('smcp-al-all');var btn=form.querySelector('.smcp-al-delete-selected');
function boxes(){return Array.prototype.slice.call(form.querySelectorAll('.smcp-al-cb'));}
function sync(){var n=boxes().filter(function(b){return b.checked;}).length;if(btn){btn.disabled=!n;}if(all){all.checked=n>0&&n===boxes().length;all.indeterminate=n>0&&n<boxes().length;}}
if(all){all.addEventListener('change',function(){boxes().forEach(function(b){b.checked=all.checked;});sync();});}
form.addEventListener('change',function(e){if(e.target.classList.contains('smcp-al-cb')){sync();}});
form.addEventListener('submit',function(e){var single=e.submitter&&'single'===e.submitter.name;var n=boxes().filter(function(b){return b.checked;}).length;
if(!window.confirm(single?T.one:T.selected.replace('%d',n))){e.preventDefault();}});})();
JS
		);
	}

	/**
	 * Delete one entry (its row button) or the selected entries.
	 */
	public function handle_delete(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to delete log entries.', 'smarto-smart-mcp' ), 403 );
		}
		check_admin_referer( self::DELETE_ACTION );

		$single = isset( $_POST['single'] ) ? absint( wp_unslash( $_POST['single'] ) ) : 0;
		$ids    = $single ? array( $single ) : ( isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array() );
		$count  = ( new Audit_Logger() )->delete_ids( $ids );

		$back = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : '';
		$back = '' !== $back ? $back : admin_url( 'admin.php?page=' . self::SLUG );
		wp_safe_redirect( add_query_arg( 'deleted', $count, remove_query_arg( 'deleted', $back ) ) );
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
			$period  = isset( $_POST['period'] ) ? sanitize_key( wp_unslash( $_POST['period'] ) ) : 'all';
			$logger  = new Audit_Logger();
			$deleted = in_array( $period, array( '1', '3', '7' ), true ) ? $logger->delete_recent( (int) $period ) : $logger->clear();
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
