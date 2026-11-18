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
 * session saves that post's fields, and the first write to each meta key
 * saves that key's old value. Undo puts them back and moves posts created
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

	private const SKIP_TYPES = array( 'revision', 'customize_changeset', 'oembed_cache', 'user_request', 'smartmcp_skill' );

	private const FIELDS = array( 'post_title', 'post_content', 'post_excerpt', 'post_status', 'post_name', 'post_parent', 'menu_order', 'post_password', 'comment_status', 'ping_status', 'post_date', 'post_date_gmt' );

	private static string $session = '';

	private static bool $active = false;

	private static bool $restoring = false;

	private static int $user_id = 0;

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
		add_action( 'smartmcp_cleanup_old_conversations', array( self::class, 'cleanup' ) );
	}

	/**
	 * Name the session for following tool calls, e.g. chat-12.
	 *
	 * @param string $session Session key.
	 */
	public static function set_session( string $session ): void {
		self::$session    = sanitize_key( $session );
		self::$saved      = array();
		self::$saved_keys = array();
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
	 */
	public static function start( WP_User $user ): void {
		global $wpdb;

		self::$active  = true;
		self::$user_id = (int) $user->ID;
		self::$touched = array();
		if ( '' === self::$session ) {
			self::$session = 'u' . $user->ID . '-' . gmdate( 'Ymd' );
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
		foreach ( self::read_index() as $key => $session ) {
			if ( (int) $session['user'] !== (int) $user->ID && ! user_can( $user, 'manage_options' ) ) {
				continue;
			}
			$out[] = array(
				'session' => $key,
				'current' => $key === self::$session,
				'started' => gmdate( 'Y-m-d H:i', (int) $session['started'] ) . ' UTC',
				'changed' => self::titles( (array) $session['posts'] ),
				'created' => self::titles( (array) $session['created'] ),
				'ts'      => (int) $session['started'],
			);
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
	 * @param string  $session Session key; the current one when empty.
	 * @param WP_User $user    Acting user.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function undo( string $session, WP_User $user ) {
		$session = '' === $session ? self::$session : sanitize_key( $session );
		$index   = self::read_index();

		if ( '' === $session || ! isset( $index[ $session ] ) ) {
			return new \WP_Error( 'smartmcp_undo', __( 'There are no changes to undo for this conversation.', 'smarto-smart-mcp' ) );
		}
		$entry = $index[ $session ];
		if ( (int) $entry['user'] !== (int) $user->ID && ! user_can( $user, 'manage_options' ) ) {
			return new \WP_Error( 'smartmcp_undo', __( 'You can only undo your own changes.', 'smarto-smart-mcp' ) );
		}

		$restored = array();
		$trashed  = array();
		$skipped  = array();

		self::$restoring = true;
		try {
			foreach ( (array) $entry['posts'] as $post_id ) {
				$post_id = (int) $post_id;
				if ( ! user_can( $user, 'edit_post', $post_id ) ) {
					$skipped[] = $post_id;
					continue;
				}
				if ( self::restore_post( $post_id, $session ) ) {
					$restored[] = $post_id;
				}
			}
			foreach ( (array) $entry['created'] as $post_id ) {
				$post_id = (int) $post_id;
				if ( 'attachment' === get_post_type( $post_id ) ) {
					continue;
				}
				if ( get_post( $post_id ) && user_can( $user, 'delete_post', $post_id ) && wp_trash_post( $post_id ) ) {
					$trashed[] = $post_id;
				}
			}
		} finally {
			self::$restoring = false;
		}

		unset( $index[ $session ] );
		update_option( self::OPTION, $index, false );
		Elementor_Tree::clear_cache();

		return array(
			'restored' => self::titles( $restored ),
			'trashed'  => self::titles( $trashed ),
			'skipped'  => $skipped,
		);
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
