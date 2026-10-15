<?php
/**
 * Widget manage tool.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Lists, adds, updates, or removes widgets in a sidebar. Operates on
 * the `sidebars_widgets` option and whitelisted `widget_*` options.
 */
class Widget_Manage_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_theme_options';
		$this->risk       = self::RISK_MEDIUM;		$this->internal   = true;	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'widget_manage';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'List, add, update, or remove widgets in a sidebar.', 'smarto-smart-mcp' );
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
				'action'      => array(
					'type'        => 'string',
					'enum'        => array( 'list', 'add', 'update', 'remove' ),
					'description' => __( 'What to do.', 'smarto-smart-mcp' ),
				),
				'sidebar'     => array(
					'type'        => 'string',
					'description' => __( 'Sidebar id, e.g. "sidebar-1".', 'smarto-smart-mcp' ),
				),
				'widget_type' => array(
					'type'        => 'string',
					'description' => __( 'Widget type id, e.g. "text", "recent-posts", "archives".', 'smarto-smart-mcp' ),
				),
				'widget_id'   => array(
					'type'        => 'string',
					'description' => __( 'Widget instance id, e.g. "text-2" (for update/remove).', 'smarto-smart-mcp' ),
				),
				'settings'    => array(
					'type'        => 'object',
					'description' => __( 'Widget settings (fields depend on the widget type).', 'smarto-smart-mcp' ),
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
		$action = isset( $arguments['action'] ) ? sanitize_key( (string) $arguments['action'] ) : '';

		switch ( $action ) {
			case 'list':
				return $this->list_widgets();

			case 'add':
				return $this->add_widget( $arguments );

			case 'update':
				return $this->update_widget( $arguments );

			case 'remove':
				return $this->remove_widget( $arguments );

			default:
				return $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) );
		}
	}

	/**
	 * List sidebars and their widgets.
	 *
	 * @return array<string, mixed>
	 */
	private function list_widgets(): array {
		$sidebars = (array) get_option( 'sidebars_widgets', array() );
		$result   = array();

		foreach ( $sidebars as $sidebar_id => $widgets ) {
			if ( ! is_array( $widgets ) || 'wp_inactive_widgets' === $sidebar_id ) {
				continue;
			}

			$result[] = array(
				'sidebar' => $sidebar_id,
				'widgets' => array_values( $widgets ),
			);
		}

		return $this->success( array( 'sidebars' => $result ) );
	}

	/**
	 * Add a widget instance to a sidebar.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @return array<string, mixed>
	 */
	private function add_widget( array $arguments ): array {
		$sidebar     = isset( $arguments['sidebar'] ) ? sanitize_key( (string) $arguments['sidebar'] ) : '';
		$widget_type = isset( $arguments['widget_type'] ) ? sanitize_key( (string) $arguments['widget_type'] ) : '';
		$settings    = isset( $arguments['settings'] ) && is_array( $arguments['settings'] ) ? $arguments['settings'] : array();

		if ( '' === $sidebar || '' === $widget_type ) {
			return $this->error( __( 'Provide a sidebar and widget_type.', 'smarto-smart-mcp' ) );
		}

		$widgets = $this->widget_instances( $widget_type );

		// Find the next free instance number.
		$next = 1;
		while ( isset( $widgets[ $next ] ) ) {
			++$next;
		}

		$widgets[ $next ] = $settings;
		$this->save_widget_instances( $widget_type, $widgets );

		// Append the widget to the sidebar.
		$sidebars               = (array) get_option( 'sidebars_widgets', array() );
		$sidebars[ $sidebar ][] = $widget_type . '-' . $next;
		update_option( 'sidebars_widgets', $sidebars );

		return $this->success(
			array(
				'widget_id' => $widget_type . '-' . $next,
				'sidebar'   => $sidebar,
				'message'   => __( 'Widget added.', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * Update an existing widget instance.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @return array<string, mixed>
	 */
	private function update_widget( array $arguments ): array {
		$widget_id = isset( $arguments['widget_id'] ) ? sanitize_text_field( (string) $arguments['widget_id'] ) : '';
		$settings  = isset( $arguments['settings'] ) && is_array( $arguments['settings'] ) ? $arguments['settings'] : array();

		if ( '' === $widget_id ) {
			return $this->error( __( 'Provide a widget_id.', 'smarto-smart-mcp' ) );
		}

		$parts = explode( '-', $widget_id );
		$type  = implode( '-', array_slice( $parts, 0, -1 ) );
		$num   = (int) end( $parts );

		if ( '' === $type || $num <= 0 ) {
			return $this->error( __( 'Invalid widget_id.', 'smarto-smart-mcp' ) );
		}

		$widgets = $this->widget_instances( $type );

		if ( ! isset( $widgets[ $num ] ) ) {
			return $this->error( __( 'Widget instance not found.', 'smarto-smart-mcp' ) );
		}

		$widgets[ $num ] = array_merge( (array) $widgets[ $num ], $settings );
		$this->save_widget_instances( $type, $widgets );

		return $this->success(
			array(
				'widget_id' => $widget_id,
				'message'   => __( 'Widget updated.', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * Remove a widget instance from its sidebar and delete it.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @return array<string, mixed>
	 */
	private function remove_widget( array $arguments ): array {
		$widget_id = isset( $arguments['widget_id'] ) ? sanitize_text_field( (string) $arguments['widget_id'] ) : '';

		if ( '' === $widget_id ) {
			return $this->error( __( 'Provide a widget_id.', 'smarto-smart-mcp' ) );
		}

		$parts = explode( '-', $widget_id );
		$type  = implode( '-', array_slice( $parts, 0, -1 ) );
		$num   = (int) end( $parts );

		// Remove from every sidebar.
		$sidebars = (array) get_option( 'sidebars_widgets', array() );

		foreach ( $sidebars as $sidebar_id => $widgets ) {
			if ( ! is_array( $widgets ) ) {
				continue;
			}

			$sidebars[ $sidebar_id ] = array_values(
				array_filter(
					$widgets,
					static fn ( string $item ): bool => $item !== $widget_id
				)
			);
		}

		update_option( 'sidebars_widgets', $sidebars );

		// Remove the instance data.
		$widgets = $this->widget_instances( $type );
		unset( $widgets[ $num ] );
		$this->save_widget_instances( $type, $widgets );

		return $this->success(
			array(
				'widget_id' => $widget_id,
				'message'   => __( 'Widget removed.', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * Read a widget type's instances option.
	 *
	 * @param string $type Widget type.
	 * @return array<int, mixed>
	 */
	private function widget_instances( string $type ): array {
		$option = get_option( 'widget_' . $type, array() );

		return is_array( $option ) ? $option : array();
	}

	/**
	 * Persist a widget type's instances option.
	 *
	 * @param string            $type     Widget type.
	 * @param array<int, mixed> $instances Instances.
	 */
	private function save_widget_instances( string $type, array $instances ): void {
		update_option( 'widget_' . $type, $instances );
	}
}
