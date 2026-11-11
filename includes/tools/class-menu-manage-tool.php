<?php
/**
 * Menu manage tool.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Creates navigation menus and adds/updates/removes menu items.
 */
class Menu_Manage_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_theme_options';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'menu_manage';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Create navigation menus and add, update, or remove menu items (pages, posts, custom links). Create the menu first, then add each item with its menu_id.', 'smarto-smart-mcp' );
	}

	/**
	 * Parameter schema.
	 *
	 * @return array<string, mixed>
	 */
	public function get_parameters(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'action'    => array(
					'type'        => 'string',
					'enum'        => array( 'create_menu', 'delete_menu', 'add_item', 'update_item', 'remove_item' ),
					'description' => __( 'What to do.', 'smarto-smart-mcp' ),
				),
				'menu_name' => array(
					'type'        => 'string',
					'description' => __( 'Menu name.', 'smarto-smart-mcp' ),
				),
				'menu_id'   => array(
					'type'        => 'integer',
					'description' => __( 'Menu term id.', 'smarto-smart-mcp' ),
				),
				'item_id'   => array(
					'type'        => 'integer',
					'description' => __( 'Menu item id (for update/remove).', 'smarto-smart-mcp' ),
				),
				'item_type' => array(
					'type'        => 'string',
					'enum'        => array( 'post_type', 'custom' ),
					'description' => __( 'Type of item to add.', 'smarto-smart-mcp' ),
				),
				'object_id' => array(
					'type'        => 'integer',
					'description' => __( 'Post id when adding a post-type item.', 'smarto-smart-mcp' ),
				),
				'url'       => array(
					'type'        => 'string',
					'description' => __( 'URL for a custom link item.', 'smarto-smart-mcp' ),
				),
				'title'     => array(
					'type'        => 'string',
					'description' => __( 'Menu item label.', 'smarto-smart-mcp' ),
				),
				'position'  => array(
					'type'        => 'integer',
					'description' => __( 'Menu item position.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action' ),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user     Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		$action    = isset( $arguments['action'] ) ? sanitize_key( (string) $arguments['action'] ) : '';
		$menu_name = isset( $arguments['menu_name'] ) ? sanitize_text_field( (string) $arguments['menu_name'] ) : '';
		$menu_id   = isset( $arguments['menu_id'] ) ? (int) $arguments['menu_id'] : 0;
		$item_id   = isset( $arguments['item_id'] ) ? (int) $arguments['item_id'] : 0;

		switch ( $action ) {
			case 'create_menu':
				if ( '' === $menu_name ) {
					return $this->error( __( 'Provide a menu name.', 'smarto-smart-mcp' ) );
				}

				$menu_id = wp_create_nav_menu( $menu_name );

				if ( is_wp_error( $menu_id ) ) {
					return $this->error( $menu_id->get_error_message() );
				}

				return $this->success(
					array(
						'menu_id'   => (int) $menu_id,
						'menu_name' => $menu_name,
						'message'   => __( 'Menu created.', 'smarto-smart-mcp' ),
					)
				);

			case 'delete_menu':
				if ( $menu_id <= 0 ) {
					return $this->error( __( 'Provide a menu id.', 'smarto-smart-mcp' ) );
				}

				$deleted = wp_delete_nav_menu( $menu_id );

				if ( is_wp_error( $deleted ) ) {
					return $this->error( $deleted->get_error_message() );
				}

				return $this->success(
					array(
						'menu_id' => $menu_id,
						'message' => __( 'Menu deleted.', 'smarto-smart-mcp' ),
					)
				);

			case 'add_item':
				return $this->add_item( $arguments, $menu_id );

			case 'update_item':
			case 'remove_item':
				return $this->manage_item( $action, $arguments, $item_id );

			default:
				return $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) );
		}
	}

	/**
	 * Add an item to a menu.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param int                  $menu_id   Menu term id.
	 * @return array<string, mixed>
	 */
	private function add_item( array $arguments, int $menu_id ): array {
		if ( $menu_id <= 0 ) {
			return $this->error( __( 'Provide a menu id.', 'smarto-smart-mcp' ) );
		}

		$item_type = isset( $arguments['item_type'] ) ? sanitize_key( (string) $arguments['item_type'] ) : '';
		$title     = isset( $arguments['title'] ) ? sanitize_text_field( (string) $arguments['title'] ) : '';
		$position  = isset( $arguments['position'] ) ? (int) $arguments['position'] : 0;

		$item = array(
			'menu-item-type'     => $item_type,
			'menu-item-title'    => $title,
			'menu-item-status'   => 'publish',
			'menu-item-position' => $position,
		);

		if ( 'post_type' === $item_type ) {
			$object_id = isset( $arguments['object_id'] ) ? (int) $arguments['object_id'] : 0;

			if ( $object_id <= 0 ) {
				return $this->error( __( 'Provide an object_id for post-type items.', 'smarto-smart-mcp' ) );
			}

			$item['menu-item-object']    = get_post_type( $object_id );
			$item['menu-item-object-id'] = $object_id;
			$item['menu-item-type']      = 'post_type';

			if ( '' === $title ) {
				$item['menu-item-title'] = get_the_title( $object_id );
			}
		} elseif ( 'custom' === $item_type ) {
			$url = isset( $arguments['url'] ) ? esc_url_raw( (string) $arguments['url'] ) : '';

			if ( '' === $url ) {
				return $this->error( __( 'Provide a URL for custom link items.', 'smarto-smart-mcp' ) );
			}

			$item['menu-item-url']  = $url;
			$item['menu-item-type'] = 'custom';
		} else {
			return $this->error( __( 'Provide a valid item_type.', 'smarto-smart-mcp' ) );
		}

		$item_id = wp_update_nav_menu_item( $menu_id, 0, $item );

		if ( is_wp_error( $item_id ) ) {
			return $this->error( $item_id->get_error_message() );
		}

		return $this->success(
			array(
				'menu_id' => $menu_id,
				'item_id' => (int) $item_id,
				'message' => __( 'Menu item added.', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * Update or remove a menu item.
	 *
	 * @param string               $action   'update_item' or 'remove_item'.
	 * @param array<string, mixed> $arguments Arguments.
	 * @param int                  $item_id  Menu item id.
	 * @return array<string, mixed>
	 */
	private function manage_item( string $action, array $arguments, int $item_id ): array {
		if ( $item_id <= 0 ) {
			return $this->error( __( 'Provide an item_id.', 'smarto-smart-mcp' ) );
		}

		if ( 'remove_item' === $action ) {
			$deleted = wp_delete_post( $item_id, true );

			if ( false === $deleted ) {
				return $this->error( __( 'Could not remove the menu item.', 'smarto-smart-mcp' ) );
			}

			return $this->success(
				array(
					'item_id' => $item_id,
					'message' => __( 'Menu item removed.', 'smarto-smart-mcp' ),
				)
			);
		}

		$item = array();

		if ( isset( $arguments['title'] ) ) {
			$item['menu-item-title'] = sanitize_text_field( (string) $arguments['title'] );
		}

		if ( isset( $arguments['url'] ) ) {
			$item['menu-item-url'] = esc_url_raw( (string) $arguments['url'] );
		}

		if ( isset( $arguments['position'] ) ) {
			$item['menu-item-position'] = (int) $arguments['position'];
		}

		if ( empty( $item ) ) {
			return $this->error( __( 'Nothing to update.', 'smarto-smart-mcp' ) );
		}

		$updated = wp_update_nav_menu_item( 0, $item_id, $item );

		if ( is_wp_error( $updated ) ) {
			return $this->error( $updated->get_error_message() );
		}

		return $this->success(
			array(
				'item_id' => $item_id,
				'message' => __( 'Menu item updated.', 'smarto-smart-mcp' ),
			)
		);
	}
}
