<?php
/**
 * WooCommerce shipping — zones, methods, and locations.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Manage WooCommerce shipping zones, shipping methods, and zone locations.
 */
class WooCommerce_Shipping_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'manage_woocommerce';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'woocommerce_shipping';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Manage WooCommerce shipping: zones, shipping methods, and zone locations (CRUD).', 'smarto-smart-mcp' );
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
				'action'       => array(
					'type'        => 'string',
					'enum'        => array( 'list_zones', 'get_zone', 'create_zone', 'update_zone', 'delete_zone', 'list_methods', 'get_method', 'create_method', 'update_method', 'delete_method', 'get_locations', 'update_locations' ),
					'description' => __( 'Operation to perform.', 'smarto-smart-mcp' ),
				),
				'zone_id'      => array(
					'type'        => 'integer',
					'description' => __( 'Shipping zone ID.', 'smarto-smart-mcp' ),
				),
				'method_id'    => array(
					'type'        => 'integer',
					'description' => __( 'Shipping method instance ID.', 'smarto-smart-mcp' ),
				),
				'name'         => array(
					'type'        => 'string',
					'description' => __( 'Zone name or method title.', 'smarto-smart-mcp' ),
				),
				'locations'    => array(
					'type'        => 'array',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'code' => array( 'type' => 'string' ),
							'type' => array( 'type' => 'string', 'enum' => array( 'country', 'state', 'continent', 'postcode' ) ),
						),
					),
					'description' => __( 'Zone locations: [{code: "US", type: "country"}, {code: "US:CA", type: "state"}, {code: "90001", type: "postcode"}].', 'smarto-smart-mcp' ),
				),
				'method_type'  => array(
					'type'        => 'string',
					'description' => __( 'Shipping method type ID (e.g. flat_rate, free_shipping, local_pickup).', 'smarto-smart-mcp' ),
				),
				'settings'     => array(
					'type'        => 'object',
					'description' => __( 'Method settings as key-value object (e.g. {"cost": "10", "title": "Flat Rate"}).', 'smarto-smart-mcp' ),
				),
				'enabled'      => array(
					'type'        => 'boolean',
					'description' => __( 'Whether the method is enabled.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action' ),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user      Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		$wc_error = WooCommerce_Helper::require_woocommerce();
		if ( null !== $wc_error ) {
			return $wc_error;
		}

		$action = $arguments['action'] ?? '';

		return match ( $action ) {
			'list_zones'        => $this->list_zones(),
			'get_zone'          => $this->get_zone( $arguments ),
			'create_zone'       => $this->create_zone( $arguments ),
			'update_zone'       => $this->update_zone( $arguments ),
			'delete_zone'       => $this->delete_zone( $arguments ),
			'list_methods'      => $this->list_methods( $arguments ),
			'get_method'        => $this->get_method( $arguments ),
			'create_method'     => $this->create_method( $arguments ),
			'update_method'     => $this->update_method( $arguments ),
			'delete_method'     => $this->delete_method( $arguments ),
			'get_locations'     => $this->get_locations( $arguments ),
			'update_locations'  => $this->update_locations( $arguments ),
			default             => $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) ),
		};
	}

	/**
	 * List shipping zones.
	 *
	 * @return array<string, mixed>
	 */
	private function list_zones(): array {
		$zones = \WC_Shipping_Zones::get_zones();
		$data  = array();

		foreach ( $zones as $zone ) {
			$data[] = $this->format_zone( $zone );
		}

		// Add the "Rest of the World" zone (ID 0).
		$world_zone = \WC_Shipping_Zones::get_zone( 0 );
		$data[] = $this->format_zone( array(
			'zone_id'    => 0,
			'zone_name'  => $world_zone->get_zone_name(),
			'zone_order' => count( $zones ) + 1,
			'zone_locations' => $world_zone->get_zone_locations(),
		) );

		return $this->success( array(
			'zones' => $data,
			'count' => count( $data ),
		) );
	}

	/**
	 * Get a single zone.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function get_zone( array $args ): array {
		$zone = $this->load_zone( (int) ( $args['zone_id'] ?? 0 ) );
		if ( ! $zone ) {
			return $this->error( __( 'Shipping zone not found.', 'smarto-smart-mcp' ) );
		}

		return $this->success( array(
			'zone' => $this->format_zone( $zone ),
		) );
	}

	/**
	 * Create a shipping zone.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function create_zone( array $args ): array {
		$name = sanitize_text_field( (string) ( $args['name'] ?? '' ) );
		if ( '' === $name ) {
			return $this->error( __( 'Zone name is required.', 'smarto-smart-mcp' ) );
		}

		$zone = new \WC_Shipping_Zone();
		$zone->set_zone_name( $name );
		$zone_id = $zone->save();

		// Set locations if provided.
		if ( isset( $args['locations'] ) && is_array( $args['locations'] ) ) {
			$this->set_zone_locations( $zone, $args['locations'] );
		}

		return $this->success( array(
			'created' => true,
			'zone_id' => $zone_id,
			'zone'    => $this->format_zone( $this->load_zone_data( $zone_id ) ),
		) );
	}

	/**
	 * Update a shipping zone.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_zone( array $args ): array {
		$zone = $this->load_zone( (int) ( $args['zone_id'] ?? 0 ) );
		if ( ! $zone ) {
			return $this->error( __( 'Shipping zone not found.', 'smarto-smart-mcp' ) );
		}

		if ( isset( $args['name'] ) ) {
			$zone->set_zone_name( sanitize_text_field( (string) $args['name'] ) );
		}
		$zone->save();

		if ( isset( $args['locations'] ) && is_array( $args['locations'] ) ) {
			$this->set_zone_locations( $zone, $args['locations'] );
		}

		return $this->success( array(
			'updated' => true,
			'zone_id' => $zone->get_id(),
			'zone'    => $this->format_zone( $this->load_zone_data( $zone->get_id() ) ),
		) );
	}

	/**
	 * Delete a shipping zone.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function delete_zone( array $args ): array {
		$zone_id = (int) ( $args['zone_id'] ?? 0 );
		if ( ! $zone_id ) {
			return $this->error( __( 'Zone ID is required.', 'smarto-smart-mcp' ) );
		}

		\WC_Shipping_Zones::delete_zone( $zone_id );

		return $this->success( array(
			'deleted' => true,
			'zone_id' => $zone_id,
		) );
	}

	/**
	 * List shipping methods for a zone.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function list_methods( array $args ): array {
		$zone = $this->load_zone( (int) ( $args['zone_id'] ?? 0 ) );
		if ( ! $zone ) {
			return $this->error( __( 'Shipping zone not found.', 'smarto-smart-mcp' ) );
		}

		$methods = $zone->get_shipping_methods();
		$data    = array();

		foreach ( $methods as $instance_id => $method ) {
			$data[] = $this->format_method( $method, $instance_id );
		}

		return $this->success( array(
			'zone_id' => $zone->get_id(),
			'methods' => $data,
			'count'   => count( $data ),
		) );
	}

	/**
	 * Get a single shipping method.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function get_method( array $args ): array {
		$zone_id    = (int) ( $args['zone_id'] ?? 0 );
		$method_id  = (int) ( $args['method_id'] ?? 0 );

		$zone = $this->load_zone( $zone_id );
		if ( ! $zone ) {
			return $this->error( __( 'Shipping zone not found.', 'smarto-smart-mcp' ) );
		}

		$methods = $zone->get_shipping_methods();
		if ( ! isset( $methods[ $method_id ] ) ) {
			return $this->error( __( 'Shipping method not found.', 'smarto-smart-mcp' ) );
		}

		return $this->success( array(
			'method' => $this->format_method( $methods[ $method_id ], $method_id ),
		) );
	}

	/**
	 * Create a shipping method.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function create_method( array $args ): array {
		$zone = $this->load_zone( (int) ( $args['zone_id'] ?? 0 ) );
		if ( ! $zone ) {
			return $this->error( __( 'Shipping zone not found.', 'smarto-smart-mcp' ) );
		}

		$method_type = sanitize_text_field( (string) ( $args['method_type'] ?? '' ) );
		if ( '' === $method_type ) {
			return $this->error( __( 'method_type is required (e.g. flat_rate, free_shipping, local_pickup).', 'smarto-smart-mcp' ) );
		}

		$instance_id = $zone->add_shipping_method( $method_type );

		if ( is_wp_error( $instance_id ) ) {
			return $this->error( $instance_id->get_error_message() );
		}

		// Apply settings if provided.
		if ( isset( $args['settings'] ) && is_array( $args['settings'] ) ) {
			$method = \WC_Shipping_Zones::get_shipping_method( $instance_id );
			if ( $method ) {
				foreach ( $args['settings'] as $key => $value ) {
					$method->update_option( $key, sanitize_text_field( (string) $value ) );
				}
			}
		}

		// Refresh zone data.
		$zone      = $this->load_zone( $zone->get_id() );
		$methods   = $zone->get_shipping_methods();
		$method    = $methods[ $instance_id ] ?? null;

		return $this->success( array(
			'created'     => true,
			'instance_id' => $instance_id,
			'method'      => $method ? $this->format_method( $method, $instance_id ) : null,
		) );
	}

	/**
	 * Update a shipping method.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_method( array $args ): array {
		$zone_id   = (int) ( $args['zone_id'] ?? 0 );
		$method_id = (int) ( $args['method_id'] ?? 0 );

		$zone = $this->load_zone( $zone_id );
		if ( ! $zone ) {
			return $this->error( __( 'Shipping zone not found.', 'smarto-smart-mcp' ) );
		}

		$methods = $zone->get_shipping_methods();
		if ( ! isset( $methods[ $method_id ] ) ) {
			return $this->error( __( 'Shipping method not found.', 'smarto-smart-mcp' ) );
		}

		$method = $methods[ $method_id ];

		if ( isset( $args['settings'] ) && is_array( $args['settings'] ) ) {
			foreach ( $args['settings'] as $key => $value ) {
				$method->update_option( $key, sanitize_text_field( (string) $value ) );
			}
		}

		if ( isset( $args['enabled'] ) ) {
			$method->set_option( 'enabled', $args['enabled'] ? 'yes' : 'no' );
		}

		return $this->success( array(
			'updated' => true,
			'method'  => $this->format_method( $method, $method_id ),
		) );
	}

	/**
	 * Delete a shipping method.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function delete_method( array $args ): array {
		$zone_id   = (int) ( $args['zone_id'] ?? 0 );
		$method_id = (int) ( $args['method_id'] ?? 0 );

		$zone = $this->load_zone( $zone_id );
		if ( ! $zone ) {
			return $this->error( __( 'Shipping zone not found.', 'smarto-smart-mcp' ) );
		}

		$zone->delete_shipping_method( $method_id );

		return $this->success( array(
			'deleted' => true,
			'method_id' => $method_id,
		) );
	}

	/**
	 * Get zone locations.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function get_locations( array $args ): array {
		$zone = $this->load_zone( (int) ( $args['zone_id'] ?? 0 ) );
		if ( ! $zone ) {
			return $this->error( __( 'Shipping zone not found.', 'smarto-smart-mcp' ) );
		}

		$locations = $zone->get_zone_locations();
		$data      = array();

		foreach ( $locations as $location ) {
			$data[] = array(
				'code' => $location->code,
				'type' => $location->type,
			);
		}

		return $this->success( array(
			'zone_id'   => $zone->get_id(),
			'locations' => $data,
		) );
	}

	/**
	 * Update zone locations.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_locations( array $args ): array {
		$zone = $this->load_zone( (int) ( $args['zone_id'] ?? 0 ) );
		if ( ! $zone ) {
			return $this->error( __( 'Shipping zone not found.', 'smarto-smart-mcp' ) );
		}

		if ( ! isset( $args['locations'] ) || ! is_array( $args['locations'] ) ) {
			return $this->error( __( 'locations array is required.', 'smarto-smart-mcp' ) );
		}

		$this->set_zone_locations( $zone, $args['locations'] );

		return $this->success( array(
			'updated'   => true,
			'zone_id'   => $zone->get_id(),
			'locations' => $args['locations'],
		) );
	}

	/**
	 * Load a shipping zone.
	 *
	 * @param int $zone_id Zone ID.
	 * @return \WC_Shipping_Zone|null
	 */
	private function load_zone( int $zone_id ): ?\WC_Shipping_Zone {
		try {
			$zone = new \WC_Shipping_Zone( $zone_id );
			if ( ! $zone->get_id() && 0 !== $zone_id ) {
				return null;
			}
			return $zone;
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/**
	 * Load zone data as array.
	 *
	 * @param int $zone_id Zone ID.
	 * @return array
	 */
	private function load_zone_data( int $zone_id ): array {
		$zone = $this->load_zone( $zone_id );
		if ( ! $zone ) {
			return array();
		}

		$locations = $zone->get_zone_locations();
		$loc_data  = array();
		foreach ( $locations as $loc ) {
			$loc_data[] = array( 'code' => $loc->code, 'type' => $loc->type );
		}

		return array(
			'zone_id'    => $zone->get_id(),
			'zone_name'  => $zone->get_zone_name(),
			'zone_order' => $zone->get_zone_order(),
			'locations'  => $loc_data,
		);
	}

	/**
	 * Set zone locations from an array of {code, type}.
	 *
	 * @param \WC_Shipping_Zone $zone      Zone object.
	 * @param array             $locations Location data.
	 */
	private function set_zone_locations( \WC_Shipping_Zone $zone, array $locations ): void {
		$cleaned = array();
		foreach ( $locations as $loc ) {
			if ( ! is_array( $loc ) || empty( $loc['code'] ) ) {
				continue;
			}
			$type = $loc['type'] ?? 'country';
			$cleaned[] = array(
				'code' => sanitize_text_field( (string) $loc['code'] ),
				'type' => sanitize_key( $type ),
			);
		}
		$zone->set_locations( $cleaned );
		$zone->save();
	}

	/**
	 * Format a zone for response.
	 *
	 * @param array|mixed $zone Zone data.
	 * @return array
	 */
	private function format_zone( $zone ): array {
		if ( $zone instanceof \WC_Shipping_Zone ) {
			$locations = $zone->get_zone_locations();
			$loc_data  = array();
			foreach ( $locations as $loc ) {
				$loc_data[] = array( 'code' => $loc->code, 'type' => $loc->type );
			}
			return array(
				'zone_id'    => $zone->get_id(),
				'zone_name'  => $zone->get_zone_name(),
				'zone_order' => $zone->get_zone_order(),
				'locations'  => $loc_data,
			);
		}

		if ( is_array( $zone ) ) {
			$locations = $zone['zone_locations'] ?? array();
			$loc_data  = array();
			foreach ( $locations as $loc ) {
				$loc_data[] = array( 'code' => $loc->code, 'type' => $loc->type );
			}
			return array(
				'zone_id'    => (int) ( $zone['zone_id'] ?? 0 ),
				'zone_name'  => $zone['zone_name'] ?? '',
				'zone_order' => (int) ( $zone['zone_order'] ?? 0 ),
				'locations'  => $loc_data,
			);
		}

		return array();
	}

	/**
	 * Format a shipping method for response.
	 *
	 * @param \WC_Shipping_Method $method      Method object.
	 * @param int                 $instance_id Instance ID.
	 * @return array
	 */
	private function format_method( $method, int $instance_id ): array {
		$settings = array();
		foreach ( $method->get_instance_form_fields() as $key => $field ) {
			$settings[ $key ] = $method->get_option( $key );
		}

		return array(
			'instance_id' => $instance_id,
			'id'          => $method->id,
			'title'       => $method->get_title(),
			'enabled'     => 'yes' === $method->enabled,
			'method_title' => $method->method_title,
			'settings'    => $settings,
		);
	}
}