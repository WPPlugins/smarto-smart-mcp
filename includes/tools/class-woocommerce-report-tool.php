<?php
/**
 * WooCommerce reports and analytics — revenue, orders, products, stock.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Get WooCommerce reports and analytics data: revenue summaries, order stats,
 * top products, low stock alerts, and more.
 */
class WooCommerce_Report_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'manage_woocommerce';
		$this->risk       = self::RISK_LOW;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'woocommerce_report';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Get WooCommerce reports and analytics: revenue, orders, top products, stock status, and sales summaries.', 'smarto-smart-mcp' );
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
				'report'      => array(
					'type'        => 'string',
					'enum'        => array( 'revenue', 'orders', 'top_products', 'low_stock', 'out_of_stock', 'sales_summary' ),
					'description' => __( 'Report type.', 'smarto-smart-mcp' ),
				),
				'period'      => array(
					'type'        => 'string',
					'enum'        => array( 'today', 'yesterday', 'week', 'month', 'quarter', 'year', 'custom' ),
					'description' => __( 'Time period.', 'smarto-smart-mcp' ),
				),
				'date_after'  => array(
					'type'        => 'string',
					'description' => __( 'Start date (ISO 8601, for custom period).', 'smarto-smart-mcp' ),
				),
				'date_before' => array(
					'type'        => 'string',
					'description' => __( 'End date (ISO 8601, for custom period).', 'smarto-smart-mcp' ),
				),
				'limit'       => array(
					'type'        => 'integer',
					'description' => __( 'Max results (default 10, max 50).', 'smarto-smart-mcp' ),
				),
				'status'      => array(
					'type'        => 'string',
					'description' => __( 'Order status filter (e.g. completed, processing).', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'report' ),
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

		$report = $arguments['report'] ?? '';

		return match ( $report ) {
			'revenue'      => $this->revenue_report( $arguments ),
			'orders'       => $this->orders_report( $arguments ),
			'top_products' => $this->top_products( $arguments ),
			'low_stock'    => $this->low_stock( $arguments ),
			'out_of_stock' => $this->out_of_stock( $arguments ),
			'sales_summary' => $this->sales_summary( $arguments ),
			default        => $this->error( __( 'Invalid report type.', 'smarto-smart-mcp' ) ),
		};
	}

	/**
	 * Get date range from arguments.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array{start:\DateTime, end:\DateTime}
	 */
	private function get_date_range( array $args ): array {
		$now = current_time( 'timestamp' );
		$end = new \DateTime( '@' . $now );
		$end->setTimezone( new \DateTimeZone( wp_timezone_string() ) );

		$period = $args['period'] ?? 'month';

		if ( 'custom' === $period && isset( $args['date_after'] ) ) {
			$start = new \DateTime( (string) $args['date_after'] );
			if ( isset( $args['date_before'] ) ) {
				$end = new \DateTime( (string) $args['date_before'] );
			}
			return array( 'start' => $start, 'end' => $end );
		}

		return match ( $period ) {
			'today'     => array( 'start' => ( new \DateTime( '@' . $now ) )->setTimezone( new \DateTimeZone( wp_timezone_string() ) )->setTime( 0, 0, 0 ), 'end' => $end ),
			'yesterday' => array(
				'start' => ( new \DateTime( '@' . ( $now - DAY_IN_SECONDS ) ) )->setTimezone( new \DateTimeZone( wp_timezone_string() ) )->setTime( 0, 0, 0 ),
				'end'   => ( new \DateTime( '@' . ( $now - DAY_IN_SECONDS ) ) )->setTimezone( new \DateTimeZone( wp_timezone_string() ) )->setTime( 23, 59, 59 ),
			),
			'week'      => array( 'start' => ( new \DateTime( '@' . ( $now - WEEK_IN_SECONDS ) ) )->setTimezone( new \DateTimeZone( wp_timezone_string() ) ), 'end' => $end ),
			'quarter'   => array( 'start' => ( new \DateTime( '@' . ( $now - 90 * DAY_IN_SECONDS ) ) )->setTimezone( new \DateTimeZone( wp_timezone_string() ) ), 'end' => $end ),
			'year'      => array( 'start' => ( new \DateTime( '@' . ( $now - YEAR_IN_SECONDS ) ) )->setTimezone( new \DateTimeZone( wp_timezone_string() ) ), 'end' => $end ),
			default     => array( 'start' => ( new \DateTime( '@' . ( $now - MONTH_IN_SECONDS ) ) )->setTimezone( new \DateTimeZone( wp_timezone_string() ) ), 'end' => $end ),
		};
	}

	/**
	 * Revenue report.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function revenue_report( array $args ): array {
		$range = $this->get_date_range( $args );
		$status_filter = $args['status'] ?? 'completed';

		$orders = wc_get_orders( array(
			'date_created' => $range['start']->format( 'c' ) . '...' . $range['end']->format( 'c' ),
			'status'       => array( $status_filter ),
			'limit'        => -1,
			'return'       => 'ids',
		) );

		$total_revenue = 0;
		$total_tax     = 0;
		$total_shipping = 0;
		$total_discount = 0;
		$order_count   = count( $orders );

		// Sample for large datasets — use max 500 orders for calculation.
		$sample = array_slice( $orders, 0, 500 );

		foreach ( $sample as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				$total_revenue  += (float) $order->get_total();
				$total_tax      += (float) $order->get_total_tax();
				$total_shipping  += (float) $order->get_shipping_total();
				$total_discount  += (float) $order->get_discount_total();
			}
		}

		$currency = get_woocommerce_currency();

		return $this->success( array(
			'report'        => 'revenue',
			'period'        => $args['period'] ?? 'month',
			'date_from'     => $range['start']->format( 'Y-m-d' ),
			'date_to'       => $range['end']->format( 'Y-m-d' ),
			'currency'      => $currency,
			'total_revenue' => wc_format_decimal( $total_revenue, 2 ),
			'total_tax'     => wc_format_decimal( $total_tax, 2 ),
			'total_shipping' => wc_format_decimal( $total_shipping, 2 ),
			'total_discount' => wc_format_decimal( $total_discount, 2 ),
			'order_count'   => $order_count,
			'status'        => $status_filter,
			'average_order' => $order_count > 0 ? wc_format_decimal( $total_revenue / $order_count, 2 ) : '0.00',
			'sampled'       => $order_count > 500,
		) );
	}

	/**
	 * Orders report.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function orders_report( array $args ): array {
		$range = $this->get_date_range( $args );

		$query_args = array(
			'date_created' => $range['start']->format( 'c' ) . '...' . $range['end']->format( 'c' ),
			'limit'        => min( (int) ( $args['limit'] ?? 10 ), 50 ),
			'return'       => 'ids',
		);

		if ( isset( $args['status'] ) ) {
			$query_args['status'] = array( $args['status'] );
		}

		$order_ids = wc_get_orders( $query_args );

		// Status breakdown.
		$statuses = array();
		$all_ids  = wc_get_orders( array(
			'date_created' => $range['start']->format( 'c' ) . '...' . $range['end']->format( 'c' ),
			'limit'        => -1,
			'return'       => 'ids',
		) );

		foreach ( $all_ids as $oid ) {
			$o = wc_get_order( $oid );
			if ( $o ) {
				$s = $o->get_status();
				$statuses[ $s ] = ( $statuses[ $s ] ?? 0 ) + 1;
			}
		}

		$orders = array();
		foreach ( $order_ids as $oid ) {
			$order = wc_get_order( $oid );
			if ( $order ) {
				$orders[] = WooCommerce_Helper::format_order( $order );
			}
		}

		return $this->success( array(
			'report'        => 'orders',
			'period'        => $args['period'] ?? 'month',
			'date_from'     => $range['start']->format( 'Y-m-d' ),
			'date_to'       => $range['end']->format( 'Y-m-d' ),
			'orders'        => $orders,
			'status_counts' => $statuses,
			'total'         => count( $all_ids ),
		) );
	}

	/**
	 * Top products by sales.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function top_products( array $args ): array {
		$limit = min( (int) ( $args['limit'] ?? 10 ), 50 );

		$products = wc_get_products( array(
			'limit'   => $limit,
			'orderby' => 'total_sales',
			'order'   => 'DESC',
		) );

		$data = array();
		foreach ( $products as $product ) {
			$data[] = array(
				'id'          => $product->get_id(),
				'name'        => $product->get_name(),
				'sku'         => $product->get_sku(),
				'price'       => $product->get_price(),
				'total_sales' => $product->get_total_sales(),
				'stock'       => $product->get_stock_quantity(),
				'permalink'   => get_permalink( $product->get_id() ),
			);
		}

		return $this->success( array(
			'report'   => 'top_products',
			'products' => $data,
		) );
	}

	/**
	 * Low stock products.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function low_stock( array $args ): array {
		$limit = min( (int) ( $args['limit'] ?? 20 ), 50 );

		$products = wc_get_products( array(
			'limit'        => $limit,
			'manage_stock' => true,
			'stock_status' => 'instock',
			'orderby'      => 'stock_quantity',
			'order'        => 'ASC',
		) );

		$data = array();
		foreach ( $products as $product ) {
			if ( $product->get_stock_quantity() !== null && $product->get_stock_quantity() < 10 ) {
				$data[] = array(
					'id'         => $product->get_id(),
					'name'       => $product->get_name(),
					'sku'        => $product->get_sku(),
					'stock'      => $product->get_stock_quantity(),
					'permalink'  => get_permalink( $product->get_id() ),
				);
			}
		}

		return $this->success( array(
			'report'   => 'low_stock',
			'products' => $data,
			'count'    => count( $data ),
		) );
	}

	/**
	 * Out of stock products.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function out_of_stock( array $args ): array {
		$limit = min( (int) ( $args['limit'] ?? 20 ), 50 );

		$products = wc_get_products( array(
			'limit'        => $limit,
			'stock_status' => 'outofstock',
		) );

		$data = array();
		foreach ( $products as $product ) {
			$data[] = array(
				'id'        => $product->get_id(),
				'name'      => $product->get_name(),
				'sku'       => $product->get_sku(),
				'permalink' => get_permalink( $product->get_id() ),
			);
		}

		return $this->success( array(
			'report'   => 'out_of_stock',
			'products' => $data,
			'count'    => count( $data ),
		) );
	}

	/**
	 * Sales summary — quick overview of key metrics.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function sales_summary( array $args ): array {
		$range = $this->get_date_range( $args );

		$completed = wc_get_orders( array(
			'date_created' => $range['start']->format( 'c' ) . '...' . $range['end']->format( 'c' ),
			'status'       => array( 'completed', 'processing' ),
			'limit'        => -1,
			'return'       => 'ids',
		) );

		$total_revenue = 0;
		$sample = array_slice( $completed, 0, 500 );
		foreach ( $sample as $oid ) {
			$order = wc_get_order( $oid );
			if ( $order ) {
				$total_revenue += (float) $order->get_total();
			}
		}

		$new_customers = count( get_users( array(
			'date_query' => array(
				array(
					'after'     => $range['start']->format( 'Y-m-d H:i:s' ),
					'before'    => $range['end']->format( 'Y-m-d H:i:s' ),
					'inclusive' => true,
				),
			),
			'role'    => 'customer',
			'fields'  => 'ID',
			'number'  => -1,
		) ) );

		$currency = get_woocommerce_currency();

		return $this->success( array(
			'report'         => 'sales_summary',
			'period'         => $args['period'] ?? 'month',
			'date_from'      => $range['start']->format( 'Y-m-d' ),
			'date_to'        => $range['end']->format( 'Y-m-d' ),
			'currency'       => $currency,
			'total_orders'   => count( $completed ),
			'total_revenue'  => wc_format_decimal( $total_revenue, 2 ),
			'new_customers'  => $new_customers,
			'average_order'  => count( $completed ) > 0
				? wc_format_decimal( $total_revenue / count( $completed ), 2 )
				: '0.00',
			'sampled'        => count( $completed ) > 500,
		) );
	}
}