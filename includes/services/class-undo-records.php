<?php
/**
 * Undo for changes outside posts: site settings, users and WooCommerce orders.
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
 * Works next to Change_Tracker and uses its session. During a tool run it saves
 * the value before the first change of each option (only for settings tools),
 * user (only for user tools) and WooCommerce order, and at the end of the run
 * a fingerprint of the value after. Undo puts the saved value back only when
 * the item still matches that fingerprint, so a later change by a person, a
 * payment or another plugin is never overwritten.
 *
 * One non-autoloaded option per session.
 */
final class Undo_Records {

	private const PREFIX = 'smartmcp_undo_x_';

	private const INDEX = 'smartmcp_undo_x_index';

	private const ABSENT = '__smartmcp_absent__';

	private const MAX_SESSIONS = 30;

	private const MAX_AGE = 14 * DAY_IN_SECONDS;

	private const MAX_VALUE_BYTES = 2 * MB_IN_BYTES;

	/**
	 * Free tools whose option writes are recorded. Add-ons add theirs with smartmcp_undo_option_tools.
	 */
	private const OPTION_TOOLS = array( 'woocommerce_store', 'woocommerce_tax', 'woocommerce_shipping', 'widget_manage', 'menu_manage' );

	/**
	 * Free tools whose user writes are recorded. Add-ons add theirs with smartmcp_undo_user_tools.
	 */
	private const USER_TOOLS = array( 'woocommerce_customer' );

	private const SKIP_OPTIONS = array( 'cron', 'rewrite_rules', 'active_plugins', 'active_sitewide_plugins', 'recently_activated', 'uninstall_plugins', 'auto_updater.lock', 'core_updater.lock', 'db_version', 'initial_db_version', 'db_upgraded', 'can_compress_scripts', 'template', 'stylesheet', 'current_theme', 'theme_switched', 'finished_splitting_shared_terms', 'fresh_site' );

	private const SKIP_OPTION_PREFIXES = array( '_transient_', '_site_transient_', 'smartmcp_', '_wc_session', 'action_scheduler', 'wc_' );

	private const SKIP_OPTION_SUFFIXES = array( '_version', '_lock', '_cache', '_children' );

	private const SKIP_USER_META = array( 'session_tokens', 'wc_last_active', 'last_update', 'community-events-location', 'default_password_nag' );

	private const SKIP_USER_META_PREFIXES = array( '_woocommerce_persistent_cart', 'smartmcp_', 'wp_dashboard', 'meta-box-order', 'closedpostboxes', 'metaboxhidden', 'manageedit', 'screen_layout' );

	private const USER_FIELDS = array( 'user_email', 'user_url', 'display_name', 'user_nicename' );

	private const ORDER_ITEM_TYPES = array(
		'line_item' => 'WC_Order_Item_Product',
		'fee'       => 'WC_Order_Item_Fee',
		'shipping'  => 'WC_Order_Item_Shipping',
		'coupon'    => 'WC_Order_Item_Coupon',
		'tax'       => 'WC_Order_Item_Tax',
	);

	private const ORDER_PROPS = array( 'customer_id', 'customer_note', 'payment_method', 'payment_method_title', 'currency', 'prices_include_tax', 'discount_total', 'discount_tax', 'shipping_total', 'shipping_tax', 'cart_tax', 'total' );

	private static bool $restoring = false;

	/**
	 * Records of sessions loaded in this request.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $data = array();

	/**
	 * Items first changed or changed again in the running tool, as "kind|id".
	 *
	 * @var array<string, true>
	 */
	private static array $run = array();

	/**
	 * Hook WordPress and WooCommerce writes.
	 */
	public static function register(): void {
		add_filter( 'pre_update_option', array( self::class, 'before_update_option' ), 10, 3 );
		add_action( 'add_option', array( self::class, 'before_add_option' ) );
		add_action( 'delete_option', array( self::class, 'before_delete_option' ) );

		add_filter( 'wp_pre_insert_user_data', array( self::class, 'before_user' ), 10, 3 );
		add_filter( 'update_user_metadata', array( self::class, 'before_user_meta' ), 10, 3 );
		add_filter( 'add_user_metadata', array( self::class, 'before_user_meta' ), 10, 3 );
		add_filter( 'delete_user_metadata', array( self::class, 'before_user_meta' ), 10, 3 );
		add_action( 'user_register', array( self::class, 'user_created' ) );

		add_action( 'woocommerce_before_order_object_save', array( self::class, 'before_order' ) );
		add_action( 'woocommerce_new_order', array( self::class, 'order_created' ) );
		add_action( 'woocommerce_refund_created', array( self::class, 'refund_created' ), 10, 2 );

		add_action( 'smartmcp_cleanup_old_conversations', array( self::class, 'cleanup' ) );
	}

	/**
	 * Session to record into, or '' when nothing should be recorded now.
	 */
	private static function session(): string {
		return self::$restoring || Change_Tracker::is_restoring() ? '' : Change_Tracker::session();
	}

	/**
	 * Whether the running tool's writes of this kind are recorded.
	 *
	 * @param string $kind options or users.
	 */
	private static function tool_tracks( string $kind ): bool {
		$tool = Change_Tracker::tool();
		if ( '' === $tool ) {
			return false;
		}
		if ( 'options' === $kind ) {
			/**
			 * Tools whose site setting (option) changes undo_changes can put back.
			 *
			 * @param string[] $tools Tool names.
			 */
			$tools = (array) apply_filters( 'smartmcp_undo_option_tools', self::OPTION_TOOLS );
		} else {
			/**
			 * Tools whose user and customer changes undo_changes can put back.
			 *
			 * @param string[] $tools Tool names.
			 */
			$tools = (array) apply_filters( 'smartmcp_undo_user_tools', self::USER_TOOLS );
		}
		return in_array( $tool, $tools, true );
	}

	/**
	 * Before an existing option is updated. Returns the new value unchanged.
	 *
	 * @param mixed  $value     New value.
	 * @param string $option    Option name.
	 * @param mixed  $old_value Value before.
	 * @return mixed
	 */
	public static function before_update_option( $value, $option, $old_value ) {
		$session = self::session();
		if ( '' !== $session && self::option_tracked( (string) $option ) ) {
			$exists = self::ABSENT !== get_option( (string) $option, self::ABSENT );
			self::record_option( $session, (string) $option, $exists ? $old_value : self::ABSENT );
		}
		return $value;
	}

	/**
	 * Before a new option is added.
	 *
	 * @param string $option Option name.
	 */
	public static function before_add_option( $option ): void {
		$session = self::session();
		if ( '' !== $session && self::option_tracked( (string) $option ) ) {
			self::record_option( $session, (string) $option, self::ABSENT );
		}
	}

	/**
	 * Before an option is deleted.
	 *
	 * @param string $option Option name.
	 */
	public static function before_delete_option( $option ): void {
		$session = self::session();
		if ( '' !== $session && self::option_tracked( (string) $option ) ) {
			self::record_option( $session, (string) $option, get_option( (string) $option, self::ABSENT ) );
		}
	}

	/**
	 * Whether an option change is recorded now.
	 *
	 * @param string $option Option name.
	 */
	private static function option_tracked( string $option ): bool {
		if ( ! self::tool_tracks( 'options' ) || in_array( $option, self::SKIP_OPTIONS, true ) ) {
			return false;
		}
		foreach ( self::SKIP_OPTION_PREFIXES as $prefix ) {
			if ( str_starts_with( $option, $prefix ) ) {
				return false;
			}
		}
		foreach ( self::SKIP_OPTION_SUFFIXES as $suffix ) {
			if ( str_ends_with( $option, $suffix ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Save an option's value before its first change in the session.
	 *
	 * @param string $session Session key.
	 * @param string $option  Option name.
	 * @param mixed  $before  Value, or ABSENT.
	 */
	private static function record_option( string $session, string $option, $before ): void {
		$data = self::load( $session );
		self::$run[ 'options|' . $option ] = true;
		if ( isset( $data['options'][ $option ] ) || in_array( 'option:' . $option, $data['too_large'], true ) ) {
			return;
		}
		if ( strlen( (string) maybe_serialize( $before ) ) > self::MAX_VALUE_BYTES ) {
			$data['too_large'][] = 'option:' . $option;
		} else {
			$data['options'][ $option ] = array( 'before' => $before );
		}
		self::$data[ $session ] = $data;
	}

	/**
	 * Before a user row is updated. Returns the data unchanged.
	 *
	 * @param array $data    User data for the database.
	 * @param bool  $update  Whether this is an update.
	 * @param int   $user_id User id.
	 * @return array
	 */
	public static function before_user( $data, $update, $user_id ) {
		$session = self::session();
		if ( '' !== $session && $update && $user_id && self::tool_tracks( 'users' ) ) {
			self::record_user( $session, (int) $user_id, null );
		}
		return $data;
	}

	/**
	 * Before a user meta write. Returns the short-circuit value unchanged.
	 *
	 * @param mixed  $check   Short-circuit value.
	 * @param int    $user_id User id.
	 * @param string $key     Meta key.
	 * @return mixed
	 */
	public static function before_user_meta( $check, $user_id, $key ) {
		$session = self::session();
		if ( '' !== $session && $user_id && self::user_meta_tracked( (string) $key ) && self::tool_tracks( 'users' ) ) {
			self::record_user( $session, (int) $user_id, (string) $key );
		}
		return $check;
	}

	/**
	 * Whether a user meta key is put back by undo.
	 *
	 * @param string $key Meta key.
	 */
	private static function user_meta_tracked( string $key ): bool {
		global $wpdb;

		if ( in_array( $key, self::SKIP_USER_META, true ) || $wpdb->get_blog_prefix() . 'user-settings' === $key || $wpdb->get_blog_prefix() . 'user-settings-time' === $key ) {
			return false;
		}
		foreach ( self::SKIP_USER_META_PREFIXES as $prefix ) {
			if ( str_starts_with( $key, $prefix ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Save a user's fields, or one meta key, before the first change in the session.
	 *
	 * @param string      $session Session key.
	 * @param int         $user_id User id.
	 * @param string|null $key     Meta key, or null for the user's own fields.
	 */
	private static function record_user( string $session, int $user_id, ?string $key ): void {
		$data = self::load( $session );
		if ( in_array( $user_id, $data['new_users'], true ) ) {
			return;
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}
		self::$run[ 'users|' . $user_id ] = true;

		$entry = $data['users'][ $user_id ] ?? array(
			'fields' => null,
			'meta'   => array(),
		);
		if ( null === $key && null === $entry['fields'] ) {
			$entry['fields'] = array();
			foreach ( self::USER_FIELDS as $field ) {
				$entry['fields'][ $field ] = (string) $user->$field;
			}
		}
		if ( null !== $key && ! array_key_exists( $key, $entry['meta'] ) ) {
			$entry['meta'][ $key ] = metadata_exists( 'user', $user_id, $key ) ? (array) get_user_meta( $user_id, $key ) : self::ABSENT;
		}
		$data['users'][ $user_id ] = $entry;
		self::$data[ $session ]    = $data;
	}

	/**
	 * A user created during a tool run. Undo does not delete users; it says so.
	 *
	 * @param int $user_id User id.
	 */
	public static function user_created( $user_id ): void {
		$session = self::session();
		if ( '' === $session ) {
			return;
		}
		$data                   = self::load( $session );
		$data['new_users'][]    = (int) $user_id;
		self::$data[ $session ] = $data;
	}

	/**
	 * Before a WooCommerce order is saved: keep the order as it is in the database.
	 *
	 * @param \WC_Abstract_Order $order Order being saved.
	 */
	public static function before_order( $order ): void {
		$session = self::session();
		if ( '' === $session || ! $order instanceof \WC_Order || 'shop_order' !== $order->get_type() || ! $order->get_id() ) {
			return;
		}
		$data = self::load( $session );
		$id   = (int) $order->get_id();
		self::$run[ 'orders|' . $id ] = true;
		if ( isset( $data['orders'][ $id ] ) || in_array( $id, $data['new_orders'], true ) ) {
			return;
		}
		// A fresh copy: the object being saved already holds the new values.
		$saved = wc_get_order( $id );
		if ( ! $saved instanceof \WC_Order || $saved === $order ) {
			return;
		}
		$data['orders'][ $id ]  = array( 'snap' => self::order_snapshot( $saved ) );
		self::$data[ $session ] = $data;
	}

	/**
	 * A WooCommerce order created during a tool run.
	 *
	 * @param int $order_id Order id.
	 */
	public static function order_created( $order_id ): void {
		$session = self::session();
		if ( '' === $session ) {
			return;
		}
		$data                   = self::load( $session );
		$data['new_orders'][]   = (int) $order_id;
		self::$data[ $session ] = $data;
	}

	/**
	 * A refund created during a tool run. Refunds are never reversed by undo.
	 *
	 * @param int   $refund_id Refund id.
	 * @param array $args      Refund arguments.
	 */
	public static function refund_created( $refund_id, $args ): void {
		$session = self::session();
		if ( '' === $session ) {
			return;
		}
		$data                    = self::load( $session );
		$order_id                = (int) ( $args['order_id'] ?? 0 );
		$data['refunds'][]       = array(
			'order'  => $order_id,
			'refund' => (int) $refund_id,
		);
		self::$data[ $session ] = $data;
	}

	/**
	 * End of a tool run: store a fingerprint of each item changed in it and save.
	 */
	public static function finish(): void {
		$session = Change_Tracker::session();
		if ( '' === $session || ! isset( self::$data[ $session ] ) ) {
			self::$run = array();
			return;
		}
		$data = self::$data[ $session ];
		foreach ( array_keys( self::$run ) as $item ) {
			list( $kind, $id ) = explode( '|', $item, 2 );
			if ( isset( $data[ $kind ][ $id ] ) ) {
				$data[ $kind ][ $id ]['after'] = self::fingerprint( $kind, $id, $data[ $kind ][ $id ] );
			}
		}
		self::$run = array();

		// Writes that left an option as it was are not worth an undo line.
		foreach ( $data['options'] as $option => $entry ) {
			if ( maybe_serialize( $entry['before'] ) === maybe_serialize( get_option( (string) $option, self::ABSENT ) ) ) {
				unset( $data['options'][ $option ] );
			}
		}

		self::$data[ $session ] = $data;
		self::save( $session );
	}

	/**
	 * Fingerprint of an item as it is now.
	 *
	 * @param string               $kind  options, users or orders.
	 * @param string|int           $id    Item id.
	 * @param array<string, mixed> $entry Record.
	 */
	private static function fingerprint( string $kind, $id, array $entry ): string {
		if ( 'options' === $kind ) {
			$now = get_option( (string) $id, self::ABSENT );
		} elseif ( 'users' === $kind ) {
			$user = get_userdata( (int) $id );
			$now  = array();
			foreach ( array_keys( (array) ( $entry['fields'] ?? array() ) ) as $field ) {
				$now[ $field ] = $user ? (string) $user->$field : '';
			}
			foreach ( array_keys( (array) $entry['meta'] ) as $key ) {
				$now[ 'meta:' . $key ] = metadata_exists( 'user', (int) $id, (string) $key ) ? (array) get_user_meta( (int) $id, (string) $key ) : self::ABSENT;
			}
		} else {
			$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $id ) : null;
			$now   = $order instanceof \WC_Order ? self::order_snapshot( $order ) : self::ABSENT;
		}
		return md5( (string) maybe_serialize( $now ) );
	}

	/**
	 * What undo needs to put an order back.
	 *
	 * @param \WC_Order $order Order.
	 * @return array<string, mixed>
	 */
	private static function order_snapshot( \WC_Order $order ): array {
		$props = array(
			'status'   => $order->get_status( 'edit' ),
			'billing'  => $order->get_address( 'billing' ),
			'shipping' => $order->get_address( 'shipping' ),
		);
		foreach ( self::ORDER_PROPS as $prop ) {
			$props[ $prop ] = $order->{'get_' . $prop}( 'edit' );
		}
		$items = array();
		foreach ( array_keys( self::ORDER_ITEM_TYPES ) as $type ) {
			foreach ( $order->get_items( $type ) as $item_id => $item ) {
				$item_data = $item->get_data();
				unset( $item_data['id'], $item_data['order_id'], $item_data['meta_data'] );
				$meta = array();
				foreach ( $item->get_meta_data() as $row ) {
					$row    = $row->get_data();
					$meta[] = array( (string) $row['key'], $row['value'] );
				}
				$items[ (int) $item_id ] = array(
					'type' => $type,
					'data' => $item_data,
					'meta' => $meta,
				);
			}
		}
		ksort( $items );
		return array(
			'props' => $props,
			'items' => $items,
		);
	}

	/**
	 * Short labels of what a session can undo here.
	 *
	 * @param string $session Session key.
	 * @return string[]
	 */
	public static function summary( string $session ): array {
		$data = self::load( $session );
		$out  = array();
		foreach ( array_keys( $data['options'] ) as $option ) {
			$out[] = self::option_label( (string) $option );
		}
		foreach ( array_keys( $data['users'] ) as $user_id ) {
			$out[] = self::user_label( (int) $user_id );
		}
		foreach ( array_keys( $data['orders'] ) as $order_id ) {
			$out[] = self::order_label( (int) $order_id );
		}
		foreach ( $data['new_orders'] as $order_id ) {
			/* translators: %s: order label. */
			$out[] = sprintf( __( '%s (created)', 'smarto-smart-mcp' ), self::order_label( (int) $order_id ) );
		}
		return $out;
	}

	/**
	 * Sessions that have records here: key => [user, started].
	 *
	 * @return array<string, array{user: int, started: int}>
	 */
	public static function sessions(): array {
		$index = get_option( self::INDEX, array() );
		return is_array( $index ) ? $index : array();
	}

	/**
	 * Put a session's options, users and orders back.
	 *
	 * @param string  $session Session key.
	 * @param WP_User $user    Acting user.
	 * @return array{restored: string[], not_undone: string[], kept: string[]}
	 */
	public static function undo( string $session, WP_User $user ): array {
		$out   = array(
			'restored'   => array(),
			'not_undone' => array(),
			'kept'       => array(),
		);
		$index = self::sessions();
		if ( ! isset( $index[ $session ] ) ) {
			return $out;
		}
		if ( (int) $index[ $session ]['user'] !== (int) $user->ID && ! user_can( $user, 'manage_options' ) ) {
			$out['not_undone'][] = __( 'Settings, users and orders: you can only undo your own changes.', 'smarto-smart-mcp' );
			return $out;
		}

		$data = self::load( $session );
		$left = $data;

		self::$restoring = true;
		try {
			$flush = false;
			foreach ( $data['options'] as $option => $entry ) {
				$option = (string) $option;
				$label  = self::option_label( $option );
				$cap    = str_starts_with( $option, 'woocommerce_' ) && user_can( $user, 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
				if ( ! user_can( $user, $cap ) ) {
					/* translators: %s: setting name. */
					$out['not_undone'][] = sprintf( __( '%s: you are not allowed to change site settings.', 'smarto-smart-mcp' ), $label );
					continue;
				}
				if ( isset( $entry['after'] ) && self::fingerprint( 'options', $option, $entry ) !== $entry['after'] ) {
					unset( $left['options'][ $option ] );
					/* translators: %s: setting name. */
					$out['kept'][] = sprintf( __( '%s: changed again after the AI changed it, so it was left as it is now.', 'smarto-smart-mcp' ), $label );
					continue;
				}
				if ( self::ABSENT === $entry['before'] ) {
					delete_option( $option );
				} else {
					update_option( $option, $entry['before'] );
				}
				unset( $left['options'][ $option ] );
				$out['restored'][] = $label;
				$flush             = $flush || in_array( $option, array( 'permalink_structure', 'category_base', 'tag_base' ), true );
			}
			if ( $flush ) {
				// Rebuilt on the next request with the restored permalinks.
				delete_option( 'rewrite_rules' );
			}

			foreach ( $data['users'] as $user_id => $entry ) {
				$user_id = (int) $user_id;
				$label   = self::user_label( $user_id );
				if ( ! get_userdata( $user_id ) ) {
					unset( $left['users'][ $user_id ] );
					continue;
				}
				if ( ! user_can( $user, 'edit_user', $user_id ) ) {
					/* translators: %s: user label. */
					$out['not_undone'][] = sprintf( __( '%s: you are not allowed to edit this user.', 'smarto-smart-mcp' ), $label );
					continue;
				}
				if ( isset( $entry['after'] ) && self::fingerprint( 'users', $user_id, $entry ) !== $entry['after'] ) {
					unset( $left['users'][ $user_id ] );
					/* translators: %s: user label. */
					$out['kept'][] = sprintf( __( '%s: changed again after the AI changed it, so it was left as it is now.', 'smarto-smart-mcp' ), $label );
					continue;
				}
				$skipped = self::restore_user( $user_id, $entry, $user );
				unset( $left['users'][ $user_id ] );
				$out['restored'][] = $label;
				if ( $skipped ) {
					/* translators: %s: user label. */
					$out['kept'][] = sprintf( __( '%s: the role was left as it is now (changing roles needs the right to promote users).', 'smarto-smart-mcp' ), $label );
				}
			}

			$refunded = array();
			foreach ( $data['refunds'] as $refund ) {
				$refunded[ (int) $refund['order'] ] = true;
				/* translators: 1: refund id, 2: order label. */
				$out['kept'][] = sprintf( __( 'Refund #%1$d on %2$s: refunds cannot be undone, the money was already returned.', 'smarto-smart-mcp' ), (int) $refund['refund'], self::order_label( (int) $refund['order'] ) );
			}
			$left['refunds'] = array();

			foreach ( $data['orders'] as $order_id => $entry ) {
				$order_id = (int) $order_id;
				$label    = self::order_label( $order_id );
				$order    = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
				if ( ! $order instanceof \WC_Order ) {
					unset( $left['orders'][ $order_id ] );
					continue;
				}
				if ( ! user_can( $user, 'edit_shop_orders' ) ) {
					/* translators: %s: order label. */
					$out['not_undone'][] = sprintf( __( '%s: you are not allowed to edit orders.', 'smarto-smart-mcp' ), $label );
					continue;
				}
				if ( isset( $refunded[ $order_id ] ) ) {
					unset( $left['orders'][ $order_id ] );
					/* translators: %s: order label. */
					$out['kept'][] = sprintf( __( '%s: left as it is because it has a refund from this conversation.', 'smarto-smart-mcp' ), $label );
					continue;
				}
				if ( isset( $entry['after'] ) && self::fingerprint( 'orders', $order_id, $entry ) !== $entry['after'] ) {
					unset( $left['orders'][ $order_id ] );
					/* translators: %s: order label. */
					$out['kept'][] = sprintf( __( '%s: changed again after the AI changed it (for example a payment or a person), so it was left as it is now.', 'smarto-smart-mcp' ), $label );
					continue;
				}
				if ( self::restore_order( $order, (array) $entry['snap'] ) ) {
					unset( $left['orders'][ $order_id ] );
					$out['restored'][] = $label;
				} else {
					/* translators: %s: order label. */
					$out['not_undone'][] = sprintf( __( '%s: could not be put back.', 'smarto-smart-mcp' ), $label );
				}
			}

			$left['new_orders'] = array();
			foreach ( $data['new_orders'] as $order_id ) {
				$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order_id ) : null;
				if ( ! $order instanceof \WC_Order || 'trash' === $order->get_status() ) {
					continue;
				}
				$label = self::order_label( (int) $order_id );
				if ( ! user_can( $user, 'delete_shop_orders' ) || ! $order->delete( false ) ) {
					$left['new_orders'][] = (int) $order_id;
					/* translators: %s: order label. */
					$out['not_undone'][] = sprintf( __( '%s: could not be moved to the trash.', 'smarto-smart-mcp' ), $label );
					continue;
				}
				/* translators: %s: order label. */
				$out['restored'][] = sprintf( __( '%s moved to the trash', 'smarto-smart-mcp' ), $label );
			}

			foreach ( $data['new_users'] as $user_id ) {
				if ( get_userdata( (int) $user_id ) ) {
					/* translators: %s: user label. */
					$out['kept'][] = sprintf( __( '%s: created in this conversation and kept. Undo never deletes user accounts; delete it in Users if it is not wanted.', 'smarto-smart-mcp' ), self::user_label( (int) $user_id ) );
				}
			}
			$left['new_users'] = array();

			foreach ( $data['too_large'] as $item ) {
				/* translators: %s: setting name. */
				$out['kept'][] = sprintf( __( '%s: too large to save before the change, so it was left as it is now.', 'smarto-smart-mcp' ), self::option_label( substr( (string) $item, 7 ) ) );
			}
			$left['too_large'] = array();
		} finally {
			self::$restoring = false;
		}

		self::$data[ $session ] = $left;
		self::save( $session );
		return $out;
	}

	/**
	 * Put a user's fields and meta back.
	 *
	 * @param int                  $user_id User id.
	 * @param array<string, mixed> $entry   Record.
	 * @param WP_User              $actor   Acting user.
	 * @return bool Whether the role was skipped.
	 */
	private static function restore_user( int $user_id, array $entry, WP_User $actor ): bool {
		global $wpdb;

		if ( ! empty( $entry['fields'] ) ) {
			add_filter( 'send_email_change_email', '__return_false' );
			wp_update_user( array( 'ID' => $user_id ) + (array) $entry['fields'] );
			remove_filter( 'send_email_change_email', '__return_false' );
		}

		$skipped   = false;
		$role_keys = array( $wpdb->get_blog_prefix() . 'capabilities', $wpdb->get_blog_prefix() . 'user_level' );
		foreach ( (array) $entry['meta'] as $key => $values ) {
			$key = (string) $key;
			if ( in_array( $key, $role_keys, true ) && ! user_can( $actor, 'promote_user', $user_id ) ) {
				$skipped = true;
				continue;
			}
			delete_user_meta( $user_id, $key );
			if ( self::ABSENT !== $values ) {
				foreach ( (array) $values as $value ) {
					add_user_meta( $user_id, $key, wp_slash( $value ) );
				}
			}
		}
		clean_user_cache( $user_id );
		return $skipped;
	}

	/**
	 * Put an order back: items, addresses, payment, totals and status. Order
	 * emails are not sent while this runs.
	 *
	 * @param \WC_Order            $order Order.
	 * @param array<string, mixed> $snap  Snapshot.
	 */
	private static function restore_order( \WC_Order $order, array $snap ): bool {
		$filters = array();
		foreach ( WC()->mailer()->get_emails() as $email ) {
			$filters[] = 'woocommerce_email_enabled_' . $email->id;
		}
		foreach ( $filters as $filter ) {
			add_filter( $filter, '__return_false', 999 );
		}

		try {
			$saved   = (array) ( $snap['items'] ?? array() );
			$current = array();
			foreach ( array_keys( self::ORDER_ITEM_TYPES ) as $type ) {
				foreach ( $order->get_items( $type ) as $item_id => $item ) {
					$current[ (int) $item_id ] = $item;
				}
			}
			foreach ( array_keys( $current ) as $item_id ) {
				if ( ! isset( $saved[ $item_id ] ) ) {
					$order->remove_item( $item_id );
				}
			}
			foreach ( $saved as $item_id => $row ) {
				$class = self::ORDER_ITEM_TYPES[ $row['type'] ] ?? '';
				$item  = $current[ (int) $item_id ] ?? ( class_exists( $class ) ? new $class() : null );
				if ( ! $item ) {
					continue;
				}
				$item->set_props( (array) $row['data'] );
				foreach ( $item->get_meta_data() as $meta ) {
					$item->delete_meta_data( $meta->key );
				}
				foreach ( (array) $row['meta'] as $meta ) {
					$item->add_meta_data( (string) $meta[0], $meta[1], false );
				}
				if ( ! isset( $current[ (int) $item_id ] ) ) {
					$order->add_item( $item );
				}
			}

			$props = (array) ( $snap['props'] ?? array() );
			$order->set_address( (array) ( $props['billing'] ?? array() ), 'billing' );
			$order->set_address( (array) ( $props['shipping'] ?? array() ), 'shipping' );
			foreach ( self::ORDER_PROPS as $prop ) {
				if ( array_key_exists( $prop, $props ) ) {
					$order->{'set_' . $prop}( $props[ $prop ] );
				}
			}
			$status = (string) ( $props['status'] ?? '' );
			if ( '' !== $status && $status !== $order->get_status( 'edit' ) ) {
				$order->set_status( $status, __( 'Status put back by Smart MCP undo.', 'smarto-smart-mcp' ) );
			}
			$order->save();
			return true;
		} catch ( \Throwable $e ) {
			unset( $e );
			return false;
		} finally {
			foreach ( $filters as $filter ) {
				remove_filter( $filter, '__return_false', 999 );
			}
		}
	}

	/**
	 * A session's records.
	 *
	 * @param string $session Session key.
	 * @return array<string, mixed>
	 */
	private static function load( string $session ): array {
		if ( ! isset( self::$data[ $session ] ) ) {
			$stored = get_option( self::PREFIX . $session, array() );
			self::$data[ $session ] = array_merge(
				array(
					'options'    => array(),
					'users'      => array(),
					'orders'     => array(),
					'new_users'  => array(),
					'new_orders' => array(),
					'refunds'    => array(),
					'too_large'  => array(),
				),
				is_array( $stored ) ? $stored : array()
			);
		}
		return self::$data[ $session ];
	}

	/**
	 * Store a session's records and keep the index in step.
	 *
	 * @param string $session Session key.
	 */
	private static function save( string $session ): void {
		$data  = self::$data[ $session ];
		$index = self::sessions();
		$empty = ! array_filter( $data );

		$was             = self::$restoring;
		self::$restoring = true;
		try {
			if ( $empty ) {
				delete_option( self::PREFIX . $session );
				unset( $index[ $session ] );
			} else {
				update_option( self::PREFIX . $session, $data, false );
				if ( ! isset( $index[ $session ] ) ) {
					$index[ $session ] = array(
						'user'    => Change_Tracker::user_id() ? Change_Tracker::user_id() : get_current_user_id(),
						'started' => time(),
					);
				}
				uasort( $index, static fn( $a, $b ) => (int) $a['started'] <=> (int) $b['started'] );
				while ( count( $index ) > self::MAX_SESSIONS ) {
					delete_option( self::PREFIX . (string) array_key_first( $index ) );
					array_shift( $index );
				}
			}
			update_option( self::INDEX, $index, false );
		} finally {
			self::$restoring = $was;
		}
	}

	/**
	 * Daily: remove records older than two weeks.
	 */
	public static function cleanup(): void {
		$index  = self::sessions();
		$cutoff = time() - self::MAX_AGE;
		foreach ( $index as $session => $entry ) {
			if ( (int) $entry['started'] < $cutoff ) {
				delete_option( self::PREFIX . $session );
				unset( $index[ $session ] );
			}
		}
		update_option( self::INDEX, $index, false );
	}

	/**
	 * Label for a setting.
	 *
	 * @param string $option Option name.
	 */
	private static function option_label( string $option ): string {
		/* translators: %s: option name. */
		return sprintf( __( 'Setting "%s"', 'smarto-smart-mcp' ), $option );
	}

	/**
	 * Label for a user.
	 *
	 * @param int $user_id User id.
	 */
	private static function user_label( int $user_id ): string {
		$user = get_userdata( $user_id );
		/* translators: 1: user name, 2: user id. */
		return sprintf( __( 'User %1$s (#%2$d)', 'smarto-smart-mcp' ), $user ? $user->display_name : '', $user_id );
	}

	/**
	 * Label for an order.
	 *
	 * @param int $order_id Order id.
	 */
	private static function order_label( int $order_id ): string {
		/* translators: %d: order id. */
		return sprintf( __( 'Order #%d', 'smarto-smart-mcp' ), $order_id );
	}
}
