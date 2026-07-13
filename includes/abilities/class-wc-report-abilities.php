<?php
/**
 * WooCommerce sales report abilities.
 *
 * Provides MCP tools for WooCommerce revenue and order summaries.
 * Requires WooCommerce to be active.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers MCP abilities for WooCommerce sales reports.
 *
 * @since 1.0.0
 */
class ZehnMCP_WC_Report_Abilities {

	/**
	 * Tracked ability names.
	 *
	 * @var string[]
	 */
	private $ability_names = array();

	/**
	 * Returns the names of all registered abilities.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/**
	 * Registers all WC report abilities.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		$this->register_get_sales_summary();
	}

	/**
	 * Permission check for WooCommerce report operations.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function check_read_permission(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	// =========================================================================
	// get-sales-summary
	// =========================================================================

	/**
	 * Registers the get-sales-summary ability.
	 *
	 * @since 1.0.0
	 */
	private function register_get_sales_summary(): void {
		$this->ability_names[] = 'zehnmcp/get-sales-summary';

		ZehnMCP_register_ability(
			'zehnmcp/get-sales-summary',
			array(
				'label'               => __( 'Get Sales Summary', 'zehnmcp' ),
				'description'         => __( 'Returns a WooCommerce sales summary for a given period: gross revenue, net revenue, order count, average order value, items sold, refunds, and top 5 products by revenue.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_sales_summary' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'period'    => array(
							'type'        => 'string',
							'enum'        => array( 'today', 'week', 'month', 'last_month', 'year', 'custom' ),
							'description' => __( 'Reporting period. Defaults to "month". Use "custom" with date_from and date_to.', 'zehnmcp' ),
						),
						'date_from' => array(
							'type'        => 'string',
							'description' => __( 'Start date in Y-m-d format. Required when period is "custom".', 'zehnmcp' ),
						),
						'date_to'   => array(
							'type'        => 'string',
							'description' => __( 'End date in Y-m-d format. Required when period is "custom".', 'zehnmcp' ),
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'period'              => array( 'type' => 'string' ),
						'date_from'           => array( 'type' => 'string' ),
						'date_to'             => array( 'type' => 'string' ),
						'currency'            => array( 'type' => 'string' ),
						'orders_count'        => array( 'type' => 'integer' ),
						'gross_revenue'       => array( 'type' => 'number' ),
						'net_revenue'         => array( 'type' => 'number' ),
						'average_order_value' => array( 'type' => 'number' ),
						'items_sold'          => array( 'type' => 'integer' ),
						'refunds_amount'      => array( 'type' => 'number' ),
						'top_products'        => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'product_id'    => array( 'type' => 'integer' ),
									'name'          => array( 'type' => 'string' ),
									'quantity_sold' => array( 'type' => 'integer' ),
									'revenue'       => array( 'type' => 'number' ),
								),
							),
						),
					),
				),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => true,
				),
			)
		);
	}

	/**
	 * Executes the get-sales-summary ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_get_sales_summary( $input ) {
		$period    = sanitize_key( $input['period'] ?? 'month' );
		$date_from = sanitize_text_field( $input['date_from'] ?? '' );
		$date_to   = sanitize_text_field( $input['date_to'] ?? '' );

		$allowed_periods = array( 'today', 'week', 'month', 'last_month', 'year', 'custom' );
		if ( ! in_array( $period, $allowed_periods, true ) ) {
			$period = 'month';
		}

		$range = $this->get_date_range( $period, $date_from, $date_to );
		if ( is_wp_error( $range ) ) {
			return $range;
		}

		[ $from, $to ] = $range;

		// Prevent unbounded queries — cap at 366 days.
		$days_diff = ( $to->getTimestamp() - $from->getTimestamp() ) / DAY_IN_SECONDS;
		if ( $days_diff > 366 ) {
			return new \WP_Error( 'range_too_large', __( 'Date range cannot exceed 366 days. Use a shorter period or a custom range.', 'zehnmcp' ) );
		}

		// Cap at 5 000 orders to protect memory on large stores.
		$orders = wc_get_orders( array(
			'status'       => array( 'completed', 'processing', 'on-hold' ),
			'limit'        => 5000,
			'date_created' => $from->format( 'Y-m-d' ) . '...' . $to->format( 'Y-m-d' ),
			'orderby'      => 'date',
			'order'        => 'DESC',
		) );

		$gross_revenue = 0.0;
		$net_revenue   = 0.0;
		$refunds       = 0.0;
		$items_sold    = 0;
		$product_sales = array();

		foreach ( $orders as $order ) {
			$order_total     = (float) $order->get_total();
			$gross_revenue  += $order_total;
			$net_revenue    += $order_total - (float) $order->get_total_tax() - (float) $order->get_shipping_total();
			$refunds        += (float) $order->get_total_refunded();

			foreach ( $order->get_items() as $item ) {
				$qty    = (int) $item->get_quantity();
				$total  = (float) $item->get_total();
				$pid    = (int) $item->get_product_id();
				$name   = $item->get_name();

				$items_sold += $qty;

				if ( ! isset( $product_sales[ $pid ] ) ) {
					$product_sales[ $pid ] = array(
						'product_id'    => $pid,
						'name'          => $name,
						'quantity_sold' => 0,
						'revenue'       => 0.0,
					);
				}
				$product_sales[ $pid ]['quantity_sold'] += $qty;
				$product_sales[ $pid ]['revenue']       += $total;
			}
		}

		// Sort by revenue descending and return top 5 — guard against empty array.
		if ( ! empty( $product_sales ) ) {
			usort( $product_sales, static function ( $a, $b ) {
				return $b['revenue'] <=> $a['revenue'];
			} );
		}

		$top_products = array_slice( array_values( $product_sales ), 0, 5 );
		foreach ( $top_products as &$p ) {
			$p['revenue'] = round( $p['revenue'], 2 );
		}
		unset( $p );

		$order_count = count( $orders );
		$capped      = $order_count >= 5000;

		return array(
			'period'              => $period,
			'date_from'           => $from->format( 'Y-m-d' ),
			'date_to'             => $to->format( 'Y-m-d' ),
			'currency'            => get_woocommerce_currency(),
			'capped'              => $capped,
			'orders_count'        => $order_count,
			'gross_revenue'       => round( $gross_revenue, 2 ),
			'net_revenue'         => round( $net_revenue, 2 ),
			'average_order_value' => $order_count > 0 ? round( $gross_revenue / $order_count, 2 ) : 0,
			'items_sold'          => $items_sold,
			'refunds_amount'      => round( $refunds, 2 ),
			'top_products'        => $top_products,
		);
	}

	/**
	 * Resolves a period string or custom dates into a [DateTime $from, DateTime $to] range.
	 *
	 * @since 1.0.0
	 *
	 * @param string $period    Period key.
	 * @param string $date_from Custom start date (Y-m-d). Required when $period is 'custom'.
	 * @param string $date_to   Custom end date (Y-m-d). Required when $period is 'custom'.
	 * @return array|\WP_Error  Two-element array [DateTime, DateTime] or WP_Error.
	 */
	private function get_date_range( string $period, string $date_from, string $date_to ) {
		$tz    = wp_timezone();
		$today = new \DateTime( 'today', $tz );

		if ( 'custom' === $period ) {
			if ( ! $date_from || ! $date_to ) {
				return new \WP_Error( 'missing_dates', __( 'date_from and date_to are required when period is "custom".', 'zehnmcp' ) );
			}
			$from = \DateTime::createFromFormat( 'Y-m-d', $date_from, $tz );
			$to   = \DateTime::createFromFormat( 'Y-m-d', $date_to, $tz );
			if ( ! $from || ! $to ) {
				return new \WP_Error( 'invalid_dates', __( 'date_from and date_to must be in Y-m-d format.', 'zehnmcp' ) );
			}
			if ( $from > $to ) {
				return new \WP_Error( 'invalid_range', __( 'date_from must not be after date_to.', 'zehnmcp' ) );
			}
			return array( $from, $to );
		}

		switch ( $period ) {
			case 'today':
				return array( clone $today, clone $today );

			case 'week':
				$from = new \DateTime( 'monday this week', $tz );
				return array( $from, clone $today );

			case 'last_month':
				$from = new \DateTime( 'first day of last month', $tz );
				$to   = new \DateTime( 'last day of last month', $tz );
				return array( $from, $to );

			case 'year':
				$from = new \DateTime( 'first day of January this year', $tz );
				return array( $from, clone $today );

			case 'month':
			default:
				$from = new \DateTime( 'first day of this month', $tz );
				return array( $from, clone $today );
		}
	}
}
