<?php
/**
 * WooCommerce store — settings, payment gateways, system status, and store data.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Manage WooCommerce store configuration: settings, payment gateways,
 * system status, and store data (continents, countries, currencies).
 */
class WooCommerce_Store_Tool extends Abstract_Tool {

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
		return 'woocommerce_store';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Manage WooCommerce store: settings, payment gateways, system status, and store data (countries, currencies, continents).', 'smarto-smart-mcp' );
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
				'action'   => array(
					'type'        => 'string',
					'enum'        => array(
						'get_settings', 'update_setting',
						'list_gateways', 'get_gateway', 'update_gateway',
						'get_system_status', 'list_tools', 'run_tool',
						'get_continents', 'get_countries', 'get_currencies',
					),
					'description' => __( 'Operation to perform.', 'smarto-smart-mcp' ),
				),
				'id'       => array(
					'type'        => 'string',
					'description' => __( 'Setting ID, gateway ID, or tool ID.', 'smarto-smart-mcp' ),
				),
				'value'    => array(
					'type'        => 'string',
					'description' => __( 'Setting value (update_setting).', 'smarto-smart-mcp' ),
				),
				'settings' => array(
					'type'        => 'object',
					'description' => __( 'Gateway settings object (update_gateway).', 'smarto-smart-mcp' ),
				),
				'enabled'  => array(
					'type'        => 'boolean',
					'description' => __( 'Whether a gateway is enabled.', 'smarto-smart-mcp' ),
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
			'get_settings'     => $this->get_settings(),
			'update_setting'   => $this->update_setting( $arguments ),
			'list_gateways'    => $this->list_gateways(),
			'get_gateway'      => $this->get_gateway( $arguments ),
			'update_gateway'   => $this->update_gateway( $arguments ),
			'get_system_status' => $this->get_system_status(),
			'list_tools'       => $this->list_tools(),
			'run_tool'         => $this->run_tool( $arguments ),
			'get_continents'   => $this->get_continents(),
			'get_countries'    => $this->get_countries(),
			'get_currencies'   => $this->get_currencies(),
			default            => $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) ),
		};
	}

	/**
	 * Get WooCommerce settings.
	 *
	 * @return array<string, mixed>
	 */
	private function get_settings(): array {
		$settings = array(
			'currency'              => get_woocommerce_currency(),
			'currency_symbol'       => get_woocommerce_currency_symbol(),
			'weight_unit'           => get_option( 'woocommerce_weight_unit' ),
			'dimension_unit'        => get_option( 'woocommerce_dimension_unit' ),
			'store_address'         => get_option( 'woocommerce_store_address' ),
			'store_address_2'       => get_option( 'woocommerce_store_address_2' ),
			'store_city'            => get_option( 'woocommerce_store_city' ),
			'store_postcode'        => get_option( 'woocommerce_store_postcode' ),
			'store_country'         => get_option( 'woocommerce_default_country' ),
			'allowed_countries'     => get_option( 'woocommerce_allowed_countries' ),
			'tax_enabled'           => wc_tax_enabled(),
			'calc_taxes'            => get_option( 'woocommerce_calc_taxes' ),
			'prices_include_tax'    => get_option( 'woocommerce_prices_include_tax' ),
			'enable_coupons'        => get_option( 'woocommerce_enable_coupons' ),
			'guest_checkout'        => get_option( 'woocommerce_enable_guest_checkout' ),
			'enable_signup'         => get_option( 'woocommerce_enable_signup_and_login_from_checkout' ),
			'stock_management'      => get_option( 'woocommerce_manage_stock' ),
			'hold_stock_minutes'    => get_option( 'woocommerce_hold_stock_minutes' ),
			'currency_position'     => get_option( 'woocommerce_currency_pos' ),
			'price_thousand_sep'    => get_option( 'woocommerce_price_thousand_sep' ),
			'price_decimal_sep'     => get_option( 'woocommerce_price_decimal_sep' ),
			'price_num_decimals'    => get_option( 'woocommerce_price_num_decimals' ),
		);

		return $this->success( array(
			'settings' => $settings,
		) );
	}

	/**
	 * Update a single setting.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_setting( array $args ): array {
		$id    = sanitize_key( (string) ( $args['id'] ?? '' ) );
		$value = sanitize_text_field( (string) ( $args['value'] ?? '' ) );

		if ( '' === $id ) {
			return $this->error( __( 'Setting ID is required.', 'smarto-smart-mcp' ) );
		}

		$option_name = 'woocommerce_' . $id;
		update_option( $option_name, $value );

		return $this->success( array(
			'updated' => true,
			'id'      => $id,
			'value'   => $value,
		) );
	}

	/**
	 * List payment gateways.
	 *
	 * @return array<string, mixed>
	 */
	private function list_gateways(): array {
		$gateways = WC()->payment_gateways()->get_available_payment_gateways();
		$all      = WC()->payment_gateways()->payment_gateways();
		$data     = array();

		foreach ( $all as $id => $gateway ) {
			$data[] = array(
				'id'          => $id,
				'title'       => $gateway->get_title(),
				'description' => $gateway->get_description(),
				'enabled'     => 'yes' === get_option( "woocommerce_{$id}_settings" )['enabled'] ?? $gateway->enabled,
				'order'       => isset( $gateway->order ) ? (int) $gateway->order : 0,
				'method_title' => $gateway->method_title,
				'has_fields'  => $gateway->has_fields(),
				'supports'    => $gateway->supports,
			);
		}

		return $this->success( array(
			'gateways' => $data,
			'count'    => count( $data ),
		) );
	}

	/**
	 * Get a single payment gateway.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function get_gateway( array $args ): array {
		$id = sanitize_key( (string) ( $args['id'] ?? '' ) );

		$gateways = WC()->payment_gateways()->payment_gateways();
		if ( ! isset( $gateways[ $id ] ) ) {
			return $this->error( __( 'Payment gateway not found.', 'smarto-smart-mcp' ) );
		}

		$gateway = $gateways[ $id ];
		$settings = get_option( "woocommerce_{$id}_settings", array() );

		return $this->success( array(
			'gateway' => array(
				'id'          => $id,
				'title'       => $gateway->get_title(),
				'description' => $gateway->get_description(),
				'method_title' => $gateway->method_title,
				'enabled'     => 'yes' === ( $settings['enabled'] ?? 'no' ),
				'settings'    => $settings,
				'supports'    => $gateway->supports,
			),
		) );
	}

	/**
	 * Update a payment gateway.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_gateway( array $args ): array {
		$id = sanitize_key( (string) ( $args['id'] ?? '' ) );

		$gateways = WC()->payment_gateways()->payment_gateways();
		if ( ! isset( $gateways[ $id ] ) ) {
			return $this->error( __( 'Payment gateway not found.', 'smarto-smart-mcp' ) );
		}

		$settings = get_option( "woocommerce_{$id}_settings", array() );

		if ( isset( $args['enabled'] ) ) {
			$settings['enabled'] = $args['enabled'] ? 'yes' : 'no';
		}

		if ( isset( $args['settings'] ) && is_array( $args['settings'] ) ) {
			foreach ( $args['settings'] as $key => $value ) {
				$settings[ $key ] = sanitize_text_field( (string) $value );
			}
		}

		update_option( "woocommerce_{$id}_settings", $settings );

		return $this->success( array(
			'updated' => true,
			'gateway' => $id,
		) );
	}

	/**
	 * Get system status.
	 *
	 * @return array<string, mixed>
	 */
	private function get_system_status(): array {
		if ( ! function_exists( 'wc_get_system_status' ) ) {
			// Fallback: return basic environment info.
			global $wp_version, $wpdb;

			return $this->success( array(
				'status' => array(
					'wordpress' => $wp_version,
					'woocommerce' => WC_VERSION,
					'php'        => PHP_VERSION,
					'mysql'      => $wpdb->db_version(),
					'site_url'   => get_site_url(),
					'theme'      => wp_get_theme()->get( 'Name' ),
					'debug_mode' => defined( 'WP_DEBUG' ) && WP_DEBUG,
					'memory_limit' => WP_MEMORY_LIMIT,
					'max_upload_size' => size_format( wp_max_upload_size() ),
				),
			) );
		}

		$status = wc_get_system_status();
		return $this->success( array( 'status' => $status ) );
	}

	/**
	 * List system status tools.
	 *
	 * @return array<string, mixed>
	 */
	private function list_tools(): array {
		$tools = WC_Admin_Status::get_tools();
		$data  = array();

		foreach ( $tools as $id => $tool ) {
			$data[] = array(
				'id'          => $id,
				'name'        => $tool['name'] ?? '',
				'description' => $tool['desc'] ?? '',
			);
		}

		return $this->success( array(
			'tools' => $data,
			'count' => count( $data ),
		) );
	}

	/**
	 * Run a system status tool.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function run_tool( array $args ): array {
		$id = sanitize_key( (string) ( $args['id'] ?? '' ) );

		if ( '' === $id ) {
			return $this->error( __( 'Tool ID is required.', 'smarto-smart-mcp' ) );
		}

		$tools = WC_Admin_Status::get_tools();
		if ( ! isset( $tools[ $id ] ) ) {
			return $this->error( __( 'Tool not found.', 'smarto-smart-mcp' ) );
		}

		$callback = $tools[ $id ]['callback'] ?? null;
		if ( is_callable( $callback ) ) {
			$result = call_user_func( $callback );
			return $this->success( array(
				'ran'    => true,
				'tool'   => $id,
				'result' => $result,
			) );
		}

		return $this->error( __( 'Tool has no callable callback.', 'smarto-smart-mcp' ) );
	}

	/**
	 * Get continents.
	 *
	 * @return array<string, mixed>
	 */
	private function get_continents(): array {
		$continents = WC()->countries->get_continents();
		$data       = array();

		foreach ( $continents as $code => $continent ) {
			$data[] = array(
				'code' => $code,
				'name' => $continent['name'],
			);
		}

		return $this->success( array(
			'continents' => $data,
		) );
	}

	/**
	 * Get countries.
	 *
	 * @return array<string, mixed>
	 */
	private function get_countries(): array {
		$countries = WC()->countries->get_allowed_countries();
		$data      = array();

		foreach ( $countries as $code => $name ) {
			$data[] = array(
				'code' => $code,
				'name' => $name,
			);
		}

		return $this->success( array(
			'countries' => $data,
		) );
	}

	/**
	 * Get currencies.
	 *
	 * @return array<string, mixed>
	 */
	private function get_currencies(): array {
		$currencies = get_woocommerce_currencies();
		$data       = array();

		foreach ( $currencies as $code => $name ) {
			$data[] = array(
				'code'   => $code,
				'name'   => $name,
				'symbol' => get_woocommerce_currency_symbol( $code ),
			);
		}

		return $this->success( array(
			'currencies' => $data,
			'current'    => get_woocommerce_currency(),
		) );
	}
}