<?php
/**
 * Restore points for AI changes, grouped by conversation.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Services;

use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * While a tool that changes things runs, the first write to each post in a
 * session saves that post's fields, and the first write to each meta key or
 * taxonomy saves its old value. Undo puts them back and moves posts created
 * in the session to the trash.
 *
 * Points live in one non-autoloaded option per post, not in post meta, so
 * code that loads all of a post's meta (sitemaps, page builders) never loads
 * them. Points from older versions (full meta snapshots in post meta) are
 * still read and restored.
 */
final class Change_Tracker {

	public const META = '_smartmcp_undo';

	private const OPTION = 'smartmcp_undo_sessions';

	private const MAX_SESSIONS = 30;

	private const MAX_PER_POST = 3;

	private const POINT_OPTION = 'smartmcp_undo_p';

	/**
	 * Restore points and sessions older than this are removed by the daily cleanup.
	 */
	private const MAX_AGE = 14 * DAY_IN_SECONDS;

	/**
	 * A single meta value bigger than this is not saved; undo leaves it as is.
	 */
	private const MAX_VALUE_BYTES = 2 * MB_IN_BYTES;

	private const SKIP_META = array( self::META, '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date' );

	// Orders are put back by Undo_Records, which also covers order items and HPOS.
	private const SKIP_TYPES = array( 'revision', 'customize_changeset', 'oembed_cache', 'user_request', 'smartmcp_skill', 'shop_order', 'shop_order_refund', 'shop_order_placehold' );

	private const FIELDS = array( 'post_title', 'post_content', 'post_excerpt', 'post_status', 'post_name', 'post_parent', 'menu_order', 'post_password', 'comment_status', 'ping_status', 'post_date', 'post_date_gmt' );

	private static string $session = '';

	private static bool $session_is_default = false;

	private static bool $active = false;

	private static bool $restoring = false;

	private static int $user_id = 0;

	private static string $tool = '';

	private static int $max_id = 0;

	/**
	 * Post ids touched by the running tool.
	 *
	 * @var array<int, true>
	 */
	private static array $touched = array();

	/**
	 * Post ids already saved for the current session in this request.
	 *
	 * @var array<int, true>
	 */
	private static array $saved = array();

	/**
	 * "post_id|meta_key" pairs already saved for the current session in this request.
	 *
	 * @var array<string, true>
	 */
	private static array $saved_keys = array();

	/**
	 * Hook WordPress writes.
	 */
	public static function register(): void {
		add_action( 'pre_post_update', array( self::class, 'before_post' ) );
		add_filter( 'update_post_metadata', array( self::class, 'before_meta' ), 10, 3 );
		add_filter( 'add_post_metadata', array( self::class, 'before_meta' ), 10, 3 );
		add_filter( 'delete_post_metadata', array( self::class, 'before_meta' ), 10, 3 );
		add_action( 'wp_insert_post', array( self::class, 'inserted' ), 10, 3 );
		add_action( 'set_object_terms', array( self::class, 'after_terms' ), 10, 6 );
		add_action( 'smartmcp_cleanup_old_conversations', array( self::class, 'cleanup' ) );
		Undo_Records::register();
	}

	/**
	 * Name the session for following tool calls, e.g. chat-12.
	 *
	 * @param string $session Session key.
	 */
	public static function set_session( string $session ): void {
		self::$session            = sanitize_key( $session );
		self::$session_is_default = false;
		self::$saved              = array();
		self::$saved_keys         = array();
	}

	/**
	 * Session key of the running tool calls, or '' outside a tool run.
	 */
	public static function session(): string {
		return self::$active ? self::$session : '';
	}

	/**
	 * Name of the conversation this request belongs to, in read and write tool
	 * runs alike (session() is empty for tools that do not write). '' when the
	 * caller never named one.
	 */
	public static function conversation(): string {
		return self::$session_is_default ? '' : self::$session;
	}

	/**
	 * Name of the running tool, or '' outside a tool run.
	 */
	public static function tool(): string {
		return self::$active ? self::$tool : '';
	}

	/**
	 * Id of the user the running tool acts as, or 0 outside a tool run.
	 */
	public static function user_id(): int {
		return self::$active ? self::$user_id : 0;
	}

	/**
	 * Whether a restore is writing right now.
	 */
	public static function is_restoring(): bool {
		return self::$restoring;
	}

	/**
	 * Start tracking for one tool run.
	 *
	 * @param WP_User $user Acting user.
	 * @param string  $tool Tool name.
	 */
	public static function start( WP_User $user, string $tool = '' ): void {
		global $wpdb;

		self::$active  = true;
		self::$user_id = (int) $user->ID;
		self::$tool    = $tool;
		self::$touched = array();
		if ( '' === self::$session ) {
			self::$session            = 'u' . $user->ID . '-' . gmdate( 'Ymd' );
			self::$session_is_default = true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Highest post id now, to tell new posts from existing ones.
		self::$max_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(ID) FROM %i', $wpdb->posts ) );
	}

	/**
	 * Stop tracking and return the touched post ids.
	 *
	 * @return int[]
	 */
	public static function finish(): array {
		if ( self::$active ) {
			Undo_Records::finish();
		}
		self::$active = false;
		return array_keys( self::$touched );
	}

	/**
	 * Before a post row update.
	 *
	 * @param int $post_id Post id.
	 */
	public static function before_post( $post_id ): void {
		if ( self::$active && ! self::$restoring ) {
			self::save_point( (int) $post_id );
		}
	}

	/**
	 * Before a post meta write. Returns the short-circuit value unchanged.
	 *
	 * @param mixed  $check     Short-circuit value.
	 * @param int    $object_id Post id.
	 * @param string $meta_key  Meta key.
	 * @return mixed
	 */
	public static function before_meta( $check, $object_id, $meta_key ) {
		if ( self::$active && ! self::$restoring && ! in_array( (string) $meta_key, self::SKIP_META, true ) ) {
			self::save_point( (int) $object_id );
			self::save_meta_key( (int) $object_id, (string) $meta_key );
		}
		return $check;
	}

	/**
	 * After a post's terms in one taxonomy were set (categories, tags, product
	 * type, featured). WordPress passes the old terms here; there is no hook before.
	 *
	 * @param int    $object_id  Object id.
	 * @param array  $terms      Terms sent.
	 * @param array  $tt_ids     New term taxonomy ids.
	 * @param string $taxonomy   Taxonomy.
	 * @param bool   $append     Whether terms were appended.
	 * @param array  $old_tt_ids Term taxonomy ids before the change.
	 */
	public static function after_terms( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ): void {
		if ( ! self::$active || self::$restoring ) {
			return;
		}
		$old = array();
		foreach ( (array) $old_tt_ids as $tt_id ) {
			$term = get_term_by( 'term_taxonomy_id', (int) $tt_id, (string) $taxonomy );
			if ( $term instanceof \WP_Term ) {
				$old[] = (int) $term->term_id;
			}
		}
		self::save_terms( (int) $object_id, (string) $taxonomy, $old );
	}

	/**
	 * Record posts created during a tool run.
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $post    Post.
	 * @param bool     $update  Whether this was an update.
	 */
	public static function inserted( $post_id, $post, $update ): void {
		if ( ! self::$active || self::$restoring || $update || (int) $post_id <= self::$max_id ) {
			return;
		}
		if ( in_array( $post->post_type, self::SKIP_TYPES, true ) || 'auto-draft' === $post->post_status ) {
			return;
		}
		self::$touched[ (int) $post_id ] = true;
		self::index( (int) $post_id, true );
	}

	/**
	 * Sessions the user can see, newest first.
	 *
	 * @param WP_User $user User.
	 * @return array<int, array<string, mixed>>
	 */
	public static function sessions( WP_User $user ): array {
		$out = array();
		$index = self::read_index();
		foreach ( Undo_Records::sessions() as $key => $session ) {
			if ( ! isset( $index[ $key ] ) ) {
				$index[ $key ] = $session + array(
					'posts'   => array(),
					'created' => array(),
				);
			}
		}
		foreach ( $index as $key => $session ) {
			$key = (string) $key;
			if ( (int) $session['user'] !== (int) $user->ID && ! user_can( $user, 'manage_options' ) ) {
				continue;
			}
			$row = array(
				'session'   => $key,
				'current'   => $key === self::$session,
				'started'   => gmdate( 'Y-m-d H:i', (int) $session['started'] ) . ' UTC',
				'changed'   => self::titles( (array) $session['posts'] ),
				'created'   => self::titles( (array) $session['created'] ),
				'revisions' => count( array_filter( (array) $session['posts'], static fn( $id ) => self::revision_of( (int) $id, $key ) > 0 ) ),
				'ts'        => (int) $session['started'],
			);
			$other = Undo_Records::summary( $key );
			if ( $other ) {
				$row['settings_users_orders'] = $other;
			}
			$out[] = $row;
		}
		usort( $out, static fn( $a, $b ) => array( $b['current'], $b['ts'] ) <=> array( $a['current'], $a['ts'] ) );
		return array_map(
			static function ( $row ) {
				unset( $row['ts'] );
				return $row;
			},
			$out
		);
	}

	/**
	 * Undo a session.
	 *
	 * restore_point puts back everything Smart MCP saved (fields, custom fields,
	 * terms, Elementor data). revision restores the WordPress revision saved
	 * before the first change instead (title, content, excerpt and the Elementor
	 * design). Either way the current version is saved as a revision first, so
	 * the undo itself can be reverted from the post's revisions.
	 *
	 * @param string  $session Session key; the current one when empty.
	 * @param WP_User $user    Acting user.
	 * @param string  $method  restore_point or revision.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function undo( string $session, WP_User $user, string $method = 'restore_point' ) {
		$session = '' === $session ? self::$session : sanitize_key( $session );
		$index   = self::read_index();

		if ( '' === $session ) {
			return new \WP_Error( 'smartmcp_undo', __( 'There are no changes to undo for this conversation.', 'smarto-smart-mcp' ) );
		}
		if ( ! isset( $index[ $session ] ) ) {
			$extra = self::merge_extra( Undo_Records::undo( $session, $user ), self::undo_extra( $session, $user ) );
			if ( ! $extra['restored'] && ! $extra['not_undone'] && ! $extra['kept'] ) {
				return new \WP_Error( 'smartmcp_undo', __( 'There are no changes to undo for this conversation.', 'smarto-smart-mcp' ) );
			}
			return self::with_extra(
				array(
					'method'   => $method,
					'restored' => array(),
					'trashed'  => array(),
				),
				$extra
			);
		}
		$entry = $index[ $session ];
		if ( (int) $entry['user'] !== (int) $user->ID && ! user_can( $user, 'manage_options' ) ) {
			return new \WP_Error( 'smartmcp_undo', __( 'You can only undo your own changes.', 'smarto-smart-mcp' ) );
		}

		$restored    = array();
		$trashed     = array();
		$kept_media  = 0;
		$left_posts  = array();
		$left_new    = array();
		$not_undone  = array();
		$sync        = array();
		$redo        = array();

		self::$restoring = true;
		try {
			foreach ( (array) $entry['posts'] as $post_id ) {
				$post_id = (int) $post_id;
				if ( ! get_post( $post_id ) ) {
					continue;
				}
				$label = self::titles( array( $post_id ) )[0];
				if ( ! self::user_can_undo( $user, 'edit_post', $post_id ) ) {
					$left_posts[] = $post_id;
					/* translators: %s: post title and id. */
					$not_undone[] = sprintf( __( '%s: you are not allowed to edit it.', 'smarto-smart-mcp' ), $label );
					continue;
				}

				$revision = 'revision' === $method ? self::revision_of( $post_id, $session ) : 0;
				if ( 'revision' === $method && ! $revision ) {
					$left_posts[] = $post_id;
					/* translators: %s: post title and id. */
					$not_undone[] = sprintf( __( '%s: no WordPress revision was saved for it (revisions are off for this content type). Undo it with the restore point method.', 'smarto-smart-mcp' ), $label );
					continue;
				}

				$current = self::snapshot( $post_id );
				$done    = $revision ? self::restore_from_revision( $post_id, $revision, $session ) : self::restore_post( $post_id, $session );
				if ( $done ) {
					$restored[] = $post_id;
					$sync[]     = $post_id;
					if ( $current ) {
						/* translators: 1: post title and id, 2: revision id. */
						$redo[] = sprintf( __( '%1$s: revision %2$d', 'smarto-smart-mcp' ), $label, $current );
					}
				}
			}
			foreach ( (array) $entry['created'] as $post_id ) {
				$post_id = (int) $post_id;
				$post    = get_post( $post_id );
				if ( ! $post || 'trash' === $post->post_status ) {
					continue;
				}
				if ( 'attachment' === $post->post_type ) {
					++$kept_media;
					continue;
				}
				if ( ! self::user_can_undo( $user, 'delete_post', $post_id ) || ! wp_trash_post( $post_id ) ) {
					$left_new[] = $post_id;
					/* translators: %s: post title and id. */
					$not_undone[] = sprintf( __( '%s: could not be moved to the trash.', 'smarto-smart-mcp' ), self::titles( array( $post_id ) )[0] );
					continue;
				}
				$trashed[] = $post_id;
				if ( 'product_variation' === $post->post_type && $post->post_parent ) {
					$sync[] = (int) $post->post_parent;
				}
			}
			foreach ( array_unique( $sync ) as $post_id ) {
				self::sync_product( $post_id );
			}
		} finally {
			self::$restoring = false;
		}

		// Keep what could not be undone, so a later undo can try again.
		if ( $left_posts || $left_new ) {
			$index[ $session ]['posts']   = $left_posts;
			$index[ $session ]['created'] = $left_new;
		} else {
			unset( $index[ $session ] );
		}
		update_option( self::OPTION, $index, false );
		Elementor_Tree::clear_cache();

		$result = array(
			'method'   => $method,
			'restored' => self::titles( $restored ),
			'trashed'  => self::titles( $trashed ),
		);
		if ( $redo ) {
			$result['redo_revisions'] = $redo;
			$result['redo_note']      = __( 'The version before this undo was saved as these WordPress revisions. To bring it back, restore the revision with revision_restore, or from the post\'s Revisions screen.', 'smarto-smart-mcp' );
		}
		if ( $kept_media ) {
			$result['media_kept'] = $kept_media;
		}
		if ( $not_undone ) {
			$result['not_undone'] = $not_undone;
		}
		return self::with_extra( $result, self::merge_extra( Undo_Records::undo( $session, $user ), self::undo_extra( $session, $user ) ) );
	}

	/**
	 * Combine the results of Undo_Records and add-ons.
	 *
	 * @param array{restored: string[], not_undone: string[], kept: string[]} $records Undo_Records result.
	 * @param array{restored: string[], not_undone: string[], kept: string[]} $extra   Add-on results.
	 * @return array{restored: string[], not_undone: string[], kept: string[]}
	 */
	private static function merge_extra( array $records, array $extra ): array {
		return array(
			'restored'   => array_merge( $records['restored'], $extra['restored'] ),
			'not_undone' => array_merge( $records['not_undone'], $extra['not_undone'] ),
			'kept'       => array_merge( $records['kept'], $extra['kept'] ),
		);
	}

	/**
	 * Items add-ons undo for a session, such as site-wide design settings.
	 *
	 * @param string  $session Session key.
	 * @param WP_User $user    Acting user.
	 * @return array{restored: string[], not_undone: string[], kept: string[]}
	 */
	private static function undo_extra( string $session, WP_User $user ): array {
		/**
		 * Undo add-on changes made in a session. Return labels of what was put
		 * back in 'restored', of what could not be in 'not_undone' (kept for a
		 * later try) and of what was deliberately left as it is in 'kept'.
		 *
		 * @param array   $extra   {restored: string[], not_undone: string[], kept: string[]}.
		 * @param string  $session Session key.
		 * @param WP_User $user    Acting user.
		 */
		$extra = apply_filters( 'smartmcp_undo_extra', array(), $session, $user );
		$extra = is_array( $extra ) ? $extra : array();
		return array(
			'restored'   => array_values( array_map( 'strval', (array) ( $extra['restored'] ?? array() ) ) ),
			'not_undone' => array_values( array_map( 'strval', (array) ( $extra['not_undone'] ?? array() ) ) ),
			'kept'       => array_values( array_map( 'strval', (array) ( $extra['kept'] ?? array() ) ) ),
		);
	}

	/**
	 * Add add-on undo results to an undo result.
	 *
	 * @param array<string, mixed>                                            $result Result.
	 * @param array{restored: string[], not_undone: string[], kept?: string[]} $extra  Add-on results.
	 * @return array<string, mixed>
	 */
	private static function with_extra( array $result, array $extra ): array {
		$result['restored'] = array_merge( (array) $result['restored'], $extra['restored'] );
		if ( ! empty( $extra['kept'] ) ) {
			$result['left_as_is']      = $extra['kept'];
			$result['left_as_is_note'] = __( 'These were deliberately left as they are now. Tell the user why.', 'smarto-smart-mcp' );
		}
		$not_undone         = array_merge( (array) ( $result['not_undone'] ?? array() ), $extra['not_undone'] );
		if ( $not_undone ) {
			$result['not_undone']      = $not_undone;
			$result['not_undone_note'] = __( 'These items were not undone. Tell the user; they stay in the list so undo can be tried again.', 'smarto-smart-mcp' );
		}
		return $result;
	}

	/**
	 * Save the post as it is now as a WordPress revision, even when its title
	 * and content match the latest revision (Elementor data and other copied
	 * meta may still differ). Elementor copies its data into the revision itself.
	 *
	 * @param int $post_id Post id.
	 * @return int Revision id, or 0 when revisions are off for this post.
	 */
	private static function snapshot( int $post_id ): int {
		$post = get_post( $post_id );
		if ( ! $post || 'auto-draft' === $post->post_status || ! wp_revisions_enabled( $post ) ) {
			return 0;
		}
		/**
		 * Whether Smart MCP saves a WordPress revision before AI changes and before an undo.
		 *
		 * @param bool     $save Default true.
		 * @param \WP_Post $post Post.
		 */
		if ( ! apply_filters( 'smartmcp_undo_revisions', true, $post ) ) {
			return 0;
		}

		$force           = static fn() => false;
		$was             = self::$restoring;
		self::$restoring = true;
		add_filter( 'wp_save_post_revision_check_for_changes', $force );
		try {
			$revision = wp_save_post_revision( $post_id );
		} finally {
			remove_filter( 'wp_save_post_revision_check_for_changes', $force );
			self::$restoring = $was;
		}
		return is_int( $revision ) && $revision > 0 ? $revision : 0;
	}

	/**
	 * The WordPress revision saved before a session's first change to a post.
	 *
	 * @param int    $post_id Post id.
	 * @param string $session Session key.
	 */
	private static function revision_of( int $post_id, string $session ): int {
		$revision = (int) ( self::get_points( $post_id )[ $session ]['revision'] ?? 0 );
		$found    = $revision ? wp_get_post_revision( $revision ) : null;
		return $found && (int) $found->post_parent === $post_id ? $revision : 0;
	}

	/**
	 * Put a post back from a WordPress revision and drop its restore point.
	 *
	 * @param int    $post_id  Post id.
	 * @param int    $revision Revision id.
	 * @param string $session  Session key.
	 */
	private static function restore_from_revision( int $post_id, int $revision, string $session ): bool {
		$result = wp_restore_post_revision( $revision );
		if ( ! $result || is_wp_error( $result ) ) {
			return false;
		}
		$points = self::get_points( $post_id );
		unset( $points[ $session ] );
		self::put_points( $post_id, $points );
		clean_post_cache( $post_id );
		return true;
	}

	/**
	 * After a WooCommerce product or variation is put back, refresh what
	 * WooCommerce derives from it: variable price ranges, cached prices and the
	 * lookup table the shop uses to filter and sort by price and stock.
	 *
	 * @param int $post_id Post id.
	 */
	private static function sync_product( int $post_id ): void {
		$type = get_post_type( $post_id );
		if ( ! function_exists( 'wc_get_product' ) || ! in_array( $type, array( 'product', 'product_variation' ), true ) ) {
			return;
		}
		try {
			$parent = 'product_variation' === $type ? (int) wp_get_post_parent_id( $post_id ) : 0;
			$ids    = $parent ? array( $post_id, $parent ) : array( $post_id );
			$variable = $parent ? $parent : ( 'variable' === \WC_Product_Factory::get_product_type( $post_id ) ? $post_id : 0 );
			if ( $variable ) {
				\WC_Product_Variable::sync( $variable );
			}
			$store = \WC_Data_Store::load( 'product' );
			foreach ( $ids as $id ) {
				wc_delete_product_transients( $id );
				// Sets total sales to its current value; WooCommerce's public way to rebuild one product's lookup row.
				if ( metadata_exists( 'post', $id, 'total_sales' ) && is_callable( array( $store, 'update_product_sales' ) ) ) {
					$store->update_product_sales( $id, (float) get_post_meta( $id, 'total_sales', true ), 'set' );
				}
			}
		} catch ( \Throwable $e ) {
			// The restore itself is done; derived WooCommerce data refreshes on the next product save.
			unset( $e );
		}
	}

	/**
	 * Whether a user may undo changes to a post.
	 *
	 * @param WP_User $user    User.
	 * @param string  $cap     edit_post or delete_post.
	 * @param int     $post_id Post id.
	 */
	public static function user_can_undo( WP_User $user, string $cap, int $post_id ): bool {
		/**
		 * Whether a user may undo changes to a post. Plugins whose post types
		 * use their own capability checks (forms, for example) answer here.
		 *
		 * @param bool    $can     What WordPress says for edit_post or delete_post.
		 * @param WP_User $user    User.
		 * @param string  $cap     edit_post or delete_post.
		 * @param int     $post_id Post id.
		 */
		return (bool) apply_filters( 'smartmcp_undo_user_can', user_can( $user, $cap, $post_id ), $user, $cap, $post_id );
	}

	/**
	 * Whether someone has the post open in an editor right now.
	 *
	 * @param int $post_id Post id.
	 */
	public static function open_in_editor( int $post_id ): bool {
		$lock = (string) get_post_meta( $post_id, '_edit_lock', true );
		$time = (int) strtok( $lock, ':' );
		/** This filter is documented in wp-admin/includes/ajax-actions.php */
		$window = (int) apply_filters( 'wp_check_post_lock_window', 150 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter, applied the same way core does.
		return $time > 0 && $time > time() - $window;
	}

	/**
	 * Save a post's state once per session.
	 *
	 * @param int $post_id Post id.
	 */
	private static function save_point( int $post_id ): void {
		if ( $post_id <= 0 || isset( self::$saved[ $post_id ] ) ) {
			return;
		}
		self::$saved[ $post_id ]   = true;
		self::$touched[ $post_id ] = true;

		if ( $post_id > self::$max_id ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! $post || in_array( $post->post_type, self::SKIP_TYPES, true ) || 'auto-draft' === $post->post_status ) {
			return;
		}

		$points = self::get_points( $post_id );
		if ( isset( $points[ self::$session ] ) ) {
			return;
		}

		$fields = array();
		foreach ( self::FIELDS as $field ) {
			$fields[ $field ] = $post->$field;
		}

		$points[ self::$session ] = array(
			'time'      => time(),
			'fields'    => $fields,
			'changed'   => array(),
			'too_large' => array(),
			'revision'  => self::snapshot( $post_id ),
		);
		self::put_points( $post_id, array_slice( $points, -self::MAX_PER_POST, null, true ) );
		self::index( $post_id, false );
	}

	/**
	 * Save one meta key's value before its first change in the session.
	 *
	 * @param int    $post_id Post id.
	 * @param string $key     Meta key.
	 */
	private static function save_meta_key( int $post_id, string $key ): void {
		$pair = $post_id . '|' . $key;
		if ( $post_id <= 0 || $post_id > self::$max_id || isset( self::$saved_keys[ $pair ] ) ) {
			return;
		}
		self::$saved_keys[ $pair ] = true;

		$points = self::get_points( $post_id );
		$point  = $points[ self::$session ] ?? null;
		// Older points hold every meta key already.
		if ( ! is_array( $point ) || isset( $point['meta'] ) ) {
			return;
		}
		$changed = (array) ( $point['changed'] ?? array() );
		$large   = (array) ( $point['too_large'] ?? array() );
		if ( array_key_exists( $key, $changed ) || in_array( $key, $large, true ) ) {
			return;
		}

		$values = metadata_exists( 'post', $post_id, $key ) ? (array) get_post_meta( $post_id, $key ) : null;
		if ( null !== $values && strlen( (string) maybe_serialize( $values ) ) > self::MAX_VALUE_BYTES ) {
			$large[] = $key;
		} else {
			$changed[ $key ] = $values;
		}

		$point['changed']         = $changed;
		$point['too_large']       = $large;
		$points[ self::$session ] = $point;
		self::put_points( $post_id, $points );
	}

	/**
	 * Save a post's terms in one taxonomy before their first change in the session.
	 *
	 * @param int   $post_id  Post id.
	 * @param string $taxonomy Taxonomy.
	 * @param int[] $term_ids Term ids before the change.
	 */
	private static function save_terms( int $post_id, string $taxonomy, array $term_ids ): void {
		$pair = $post_id . '|tax:' . $taxonomy;
		if ( $post_id <= 0 || $post_id > self::$max_id || isset( self::$saved_keys[ $pair ] ) ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! $post || ! is_object_in_taxonomy( $post->post_type, $taxonomy ) ) {
			return;
		}

		self::save_point( $post_id );
		self::$saved_keys[ $pair ] = true;

		$points = self::get_points( $post_id );
		$point  = $points[ self::$session ] ?? null;
		if ( ! is_array( $point ) || isset( $point['terms'][ $taxonomy ] ) ) {
			return;
		}
		$point['terms']              = (array) ( $point['terms'] ?? array() );
		$point['terms'][ $taxonomy ] = array_values( array_map( 'intval', $term_ids ) );
		$points[ self::$session ]    = $point;
		self::put_points( $post_id, $points );
	}

	/**
	 * A post's restore points, from its option or (older versions) its meta.
	 *
	 * @param int $post_id Post id.
	 * @return array<string, array<string, mixed>>
	 */
	private static function get_points( int $post_id ): array {
		$points = get_option( self::POINT_OPTION . $post_id, null );
		if ( null === $points ) {
			$points = get_post_meta( $post_id, self::META, true );
		}
		return is_array( $points ) ? $points : array();
	}

	/**
	 * Store a post's restore points, moving older ones out of post meta.
	 *
	 * @param int                                 $post_id Post id.
	 * @param array<string, array<string, mixed>> $points  Points.
	 */
	private static function put_points( int $post_id, array $points ): void {
		$was             = self::$restoring;
		self::$restoring = true;
		try {
			if ( $points ) {
				update_option( self::POINT_OPTION . $post_id, $points, false );
			} else {
				delete_option( self::POINT_OPTION . $post_id );
			}
			if ( metadata_exists( 'post', $post_id, self::META ) ) {
				delete_post_meta( $post_id, self::META );
			}
		} finally {
			self::$restoring = $was;
		}
	}

	/**
	 * Daily: remove restore points and sessions older than two weeks.
	 */
	public static function cleanup(): void {
		global $wpdb;

		$cutoff = time() - self::MAX_AGE;

		$index = self::read_index();
		foreach ( $index as $key => $session ) {
			if ( (int) $session['started'] < $cutoff ) {
				unset( $index[ $key ] );
			}
		}
		update_option( self::OPTION, $index, false );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin's own per-post options; no API lists options by prefix.
		$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s LIMIT 500', $wpdb->options, $wpdb->esc_like( self::POINT_OPTION ) . '%' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Posts that still hold restore points from older versions.
		$legacy = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT post_id FROM %i WHERE meta_key = %s LIMIT 500', $wpdb->postmeta, self::META ) );

		$post_ids = array_map( 'intval', (array) $legacy );
		foreach ( (array) $names as $name ) {
			$post_ids[] = (int) substr( (string) $name, strlen( self::POINT_OPTION ) );
		}

		foreach ( array_unique( array_filter( $post_ids ) ) as $post_id ) {
			$points = self::get_points( $post_id );
			$kept   = array_filter(
				$points,
				static fn( $point ) => is_array( $point ) && (int) ( $point['time'] ?? 0 ) >= $cutoff
			);
			if ( $kept !== $points || metadata_exists( 'post', $post_id, self::META ) ) {
				self::put_points( $post_id, $kept );
			}
		}
	}

	/**
	 * Put a post back to its saved state.
	 *
	 * @param int    $post_id Post id.
	 * @param string $session Session key.
	 */
	private static function restore_post( int $post_id, string $session ): bool {
		$points = self::get_points( $post_id );
		if ( ! isset( $points[ $session ] ) ) {
			return false;
		}
		$point = $points[ $session ];

		wp_update_post( wp_slash( array( 'ID' => $post_id ) + (array) $point['fields'] ) );

		if ( isset( $point['meta'] ) ) {
			// Older full snapshot: put every key back as it was.
			$saved_meta = (array) $point['meta'];
			foreach ( array_keys( (array) get_post_meta( $post_id ) ) as $key ) {
				if ( ! isset( $saved_meta[ $key ] ) && ! in_array( (string) $key, self::SKIP_META, true ) ) {
					delete_post_meta( $post_id, $key );
				}
			}
		} else {
			$saved_meta = (array) ( $point['changed'] ?? array() );
		}
		foreach ( $saved_meta as $key => $values ) {
			delete_post_meta( $post_id, $key );
			foreach ( (array) $values as $value ) {
				add_post_meta( $post_id, $key, wp_slash( $value ) );
			}
		}

		foreach ( (array) ( $point['terms'] ?? array() ) as $taxonomy => $term_ids ) {
			if ( taxonomy_exists( (string) $taxonomy ) ) {
				// Terms deleted since then are skipped by WordPress (ids that do not exist).
				wp_set_object_terms( $post_id, array_map( 'intval', (array) $term_ids ), (string) $taxonomy );
			}
		}

		unset( $points[ $session ] );
		self::put_points( $post_id, $points );
		clean_post_cache( $post_id );
		return true;
	}

	/**
	 * Add a post to the session index.
	 *
	 * @param int  $post_id Post id.
	 * @param bool $created Whether the post was created in the session.
	 */
	private static function index( int $post_id, bool $created ): void {
		$index = self::read_index();
		$entry = $index[ self::$session ] ?? array(
			'user'    => self::$user_id,
			'started' => time(),
			'posts'   => array(),
			'created' => array(),
		);
		$list  = $created ? 'created' : 'posts';
		if ( ! in_array( $post_id, $entry[ $list ], true ) ) {
			$entry[ $list ][] = $post_id;
		}
		$index[ self::$session ] = $entry;

		uasort( $index, static fn( $a, $b ) => (int) $a['started'] <=> (int) $b['started'] );
		$index = array_slice( $index, -self::MAX_SESSIONS, null, true );
		update_option( self::OPTION, $index, false );
	}

	/**
	 * Session index from the database.
	 *
	 * @return array<string, array{user: int, started: int, posts: int[], created: int[]}>
	 */
	private static function read_index(): array {
		$index = get_option( self::OPTION, array() );
		return is_array( $index ) ? $index : array();
	}

	/**
	 * Ids to "Title (#id)" labels.
	 *
	 * @param int[] $ids Post ids.
	 * @return string[]
	 */
	private static function titles( array $ids ): array {
		$out = array();
		foreach ( $ids as $id ) {
			$title = get_the_title( (int) $id );
			$out[] = ( '' === $title ? __( '(no title)', 'smarto-smart-mcp' ) : $title ) . ' (#' . (int) $id . ')';
		}
		return $out;
	}
}
