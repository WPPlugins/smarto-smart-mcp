<?php
/**
 * Manage WooCommerce customers — list, search, get, create, update.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * List, search, get, create, and update WooCommerce customers.
 */
class WooCommerce_Customer_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'manage_woocommerce';
		$this->risk       = self::RISK_HIGH;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'woocommerce_customer';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Manage WooCommerce customers: list, search, get, create, update.', 'smarto-smart-mcp' );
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
					'enum'        => array( 'list', 'search', 'get', 'create', 'update' ),
					'description' => __( 'Operation to perform.', 'smarto-smart-mcp' ),
				),
				'id'        => array(
					'type'        => 'integer',
					'description' => __( 'Customer ID (required for get, update).', 'smarto-smart-mcp' ),
				),
				'search'    => array(
					'type'        => 'string',
					'description' => __( 'Search term (email, name, username).', 'smarto-smart-mcp' ),
				),
				'limit'     => array(
					'type'        => 'integer',
					'description' => __( 'Max results (default 20, max 100).', 'smarto-smart-mcp' ),
				),
				'page'      => array(
					'type'        => 'integer',
					'description' => __( 'Page number.', 'smarto-smart-mcp' ),
				),
				'email'     => array(
					'type'        => 'string',
					'description' => __( 'Customer email (create/update).', 'smarto-smart-mcp' ),
				),
				'first_name' => array(
					'type'        => 'string',
					'description' => __( 'First name.', 'smarto-smart-mcp' ),
				),
				'last_name'  => array(
					'type'        => 'string',
					'description' => __( 'Last name.', 'smarto-smart-mcp' ),
				),
				'username'  => array(
					'type'        => 'string',
					'description' => __( 'Username (required for create).', 'smarto-smart-mcp' ),
				),
				'password'  => array(
					'type'        => 'string',
					'description' => __( 'Password (create). Auto-generated if empty.', 'smarto-smart-mcp' ),
				),
				'billing'   => array(
					'type'        => 'object',
					'description' => __( 'Billing address. Fields: first_name, last_name, company, address_1, address_2, city, state, postcode, country, email, phone.', 'smarto-smart-mcp' ),
				),
				'shipping'  => array(
					'type'        => 'object',
					'description' => __( 'Shipping address. Same fields as billing.', 'smarto-smart-mcp' ),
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
			'list'   => $this->list_customers( $arguments ),
			'search' => $this->search_customers( $arguments ),
			'get'    => $this->get_customer( $arguments ),
			'create' => $this->create_customer( $arguments ),
			'update' => $this->update_customer( $arguments ),
			default  => $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) ),
		};
	}

	/**
	 * List customers.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function list_customers( array $args ): array {
		$query_args = array(
			'limit'  => min( (int) ( $args['limit'] ?? 20 ), 100 ),
			'page'   => max( 1, (int) ( $args['page'] ?? 1 ) ),
		);

		$customers = \WC_Customer::get_customers( $query_args );
		$total     = count( \WC_Customer::get_customers( array_merge( $query_args, array( 'limit' => -1 ) ) ) );

		$data = array();
		foreach ( $customers as $customer ) {
			if ( $customer instanceof \WC_Customer ) {
				$data[] = WooCommerce_Helper::format_customer( $customer );
			}
		}

		return $this->success( array(
			'customers' => $data,
			'total'     => $total,
			'page'      => max( 1, (int) ( $args['page'] ?? 1 ) ),
		) );
	}

	/**
	 * Search customers.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function search_customers( array $args ): array {
		$term   = sanitize_text_field( (string) ( $args['search'] ?? '' ) );
		$limit  = min( (int) ( $args['limit'] ?? 20 ), 100 );

		$customers = \WC_Customer::get_customers( array(
			'search' => $term,
			'limit'  => $limit,
		) );

		$data = array();
		foreach ( $customers as $customer ) {
			if ( $customer instanceof \WC_Customer ) {
				$data[] = WooCommerce_Helper::format_customer( $customer );
			}
		}

		return $this->success( array(
			'customers' => $data,
			'search'    => $term,
			'count'     => count( $data ),
		) );
	}

	/**
	 * Get a single customer.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function get_customer( array $args ): array {
		$id = (int) ( $args['id'] ?? 0 );

		if ( ! $id ) {
			return $this->error( __( 'Customer ID is required.', 'smarto-smart-mcp' ) );
		}

		$customer = new \WC_Customer( $id );

		if ( ! $customer->get_id() ) {
			return $this->error( __( 'Customer not found.', 'smarto-smart-mcp' ) );
		}

		return $this->success( array(
			'customer' => WooCommerce_Helper::format_customer( $customer ),
		) );
	}

	/**
	 * Create a customer.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function create_customer( array $args ): array {
		$email    = isset( $args['email'] ) ? sanitize_email( (string) $args['email'] ) : '';
		$username = isset( $args['username'] ) ? sanitize_user( (string) $args['username'] ) : '';
		$password = isset( $args['password'] ) ? (string) $args['password'] : wp_generate_password();

		if ( ! is_email( $email ) ) {
			return $this->error( __( 'A valid email is required.', 'smarto-smart-mcp' ) );
		}

		if ( email_exists( $email ) ) {
			return $this->error( __( 'A customer with this email already exists.', 'smarto-smart-mcp' ) );
		}

		$customer_id = wc_create_new_customer( $email, $username, $password );

		if ( is_wp_error( $customer_id ) ) {
			return $this->error( $customer_id->get_error_message() );
		}

		$customer = new \WC_Customer( $customer_id );

		if ( isset( $args['first_name'] ) ) {
			$customer->set_first_name( sanitize_text_field( (string) $args['first_name'] ) );
		}
		if ( isset( $args['last_name'] ) ) {
			$customer->set_last_name( sanitize_text_field( (string) $args['last_name'] ) );
		}
		if ( isset( $args['billing'] ) && is_array( $args['billing'] ) ) {
			$this->set_address( $customer, 'billing', $args['billing'] );
		}
		if ( isset( $args['shipping'] ) && is_array( $args['shipping'] ) ) {
			$this->set_address( $customer, 'shipping', $args['shipping'] );
		}

		$customer->save();

		return $this->success( array(
			'customer' => WooCommerce_Helper::format_customer( new \WC_Customer( $customer_id ) ),
			'created'  => true,
			'user_id'  => $customer_id,
		) );
	}

	/**
	 * Update a customer.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_customer( array $args ): array {
		$id = (int) ( $args['id'] ?? 0 );

		if ( ! $id ) {
			return $this->error( __( 'Customer ID is required.', 'smarto-smart-mcp' ) );
		}

		$customer = new \WC_Customer( $id );

		if ( ! $customer->get_id() ) {
			return $this->error( __( 'Customer not found.', 'smarto-smart-mcp' ) );
		}

		if ( isset( $args['email'] ) ) {
			$email = sanitize_email( (string) $args['email'] );
			if ( is_email( $email ) ) {
				$customer->set_email( $email );
			}
		}
		if ( isset( $args['first_name'] ) ) {
			$customer->set_first_name( sanitize_text_field( (string) $args['first_name'] ) );
		}
		if ( isset( $args['last_name'] ) ) {
			$customer->set_last_name( sanitize_text_field( (string) $args['last_name'] ) );
		}
		if ( isset( $args['billing'] ) && is_array( $args['billing'] ) ) {
			$this->set_address( $customer, 'billing', $args['billing'] );
		}
		if ( isset( $args['shipping'] ) && is_array( $args['shipping'] ) ) {
			$this->set_address( $customer, 'shipping', $args['shipping'] );
		}

		$customer->save();

		return $this->success( array(
			'customer' => WooCommerce_Helper::format_customer( new \WC_Customer( $id ) ),
			'updated'  => true,
		) );
	}

	/**
	 * Set address fields on a customer.
	 *
	 * @param \WC_Customer $customer Customer object.
	 * @param string       $type     'billing' or 'shipping'.
	 * @param array        $address  Address data.
	 */
	private function set_address( \WC_Customer $customer, string $type, array $address ): void {
		$setter = 'set_' . $type;
		$customer->$setter( array(
			'first_name' => isset( $address['first_name'] ) ? sanitize_text_field( (string) $address['first_name'] ) : '',
			'last_name'  => isset( $address['last_name'] ) ? sanitize_text_field( (string) $address['last_name'] ) : '',
			'company'    => isset( $address['company'] ) ? sanitize_text_field( (string) $address['company'] ) : '',
			'address_1'  => isset( $address['address_1'] ) ? sanitize_text_field( (string) $address['address_1'] ) : '',
			'address_2'  => isset( $address['address_2'] ) ? sanitize_text_field( (string) $address['address_2'] ) : '',
			'city'       => isset( $address['city'] ) ? sanitize_text_field( (string) $address['city'] ) : '',
			'state'      => isset( $address['state'] ) ? sanitize_text_field( (string) $address['state'] ) : '',
			'postcode'   => isset( $address['postcode'] ) ? sanitize_text_field( (string) $address['postcode'] ) : '',
			'country'    => isset( $address['country'] ) ? sanitize_text_field( (string) $address['country'] ) : '',
			'email'      => isset( $address['email'] ) ? sanitize_email( (string) $address['email'] ) : '',
			'phone'      => isset( $address['phone'] ) ? sanitize_text_field( (string) $address['phone'] ) : '',
		) );
	}
}