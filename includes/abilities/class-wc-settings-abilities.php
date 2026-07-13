<?php
/**
 * WooCommerce settings MCP abilities.
 *
 * Registers tools for reading and updating WooCommerce store settings
 * via MCP. Settings are stored as WordPress options.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the WooCommerce settings abilities.
 *
 * @since 1.0.0
 */
class ZehnMCP_WC_Settings_Abilities {

	/**
	 * Tracked ability names.
	 *
	 * @var string[]
	 */
	private $ability_names = array();

	/**
	 * Returns the ability names registered by this class.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/**
	 * Registers all WooCommerce settings abilities.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		$this->register_get_wc_settings();
		$this->register_update_wc_settings();
	}

	/**
	 * Permission check for reading and updating WooCommerce settings.
	 *
	 * @return bool
	 */
	public function check_permission(): bool {
		return current_user_can( 'manage_options' );
	}

	// -------------------------------------------------------------------------
	// get-wc-settings
	// -------------------------------------------------------------------------

	public function register_get_wc_settings(): void {
		$this->ability_names[] = 'zehnmcp/get-wc-settings';

		ZehnMCP_register_ability(
			'zehnmcp/get-wc-settings',
			array(
				'label'               => __( 'Get WooCommerce Settings', 'zehnmcp' ),
				'description'         => __( 'Returns WooCommerce store settings grouped by category: general, currency, tax, shipping, payment_gateways, or all groups at once.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_wc_settings' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'group' => array(
							'type'        => 'string',
							'enum'        => array( 'general', 'currency', 'tax', 'shipping', 'payment_gateways', 'all' ),
							'description' => __( 'Settings group to return. Default: all.', 'zehnmcp' ),
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'settings' => array( 'type' => 'object' ),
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

	public function execute_get_wc_settings( $input ) {
		$group = sanitize_key( $input['group'] ?? 'all' );

		$allowed_groups = array( 'general', 'currency', 'tax', 'shipping', 'payment_gateways', 'all' );
		if ( ! in_array( $group, $allowed_groups, true ) ) {
			return new \WP_Error(
				'invalid_group',
				__( 'Invalid settings group. Allowed values: general, currency, tax, shipping, payment_gateways, all.', 'zehnmcp' )
			);
		}

		$groups = array();

		if ( 'general' === $group || 'all' === $group ) {
			$groups['general'] = array(
				'store_address'              => get_option( 'woocommerce_store_address' ),
				'store_address_2'            => get_option( 'woocommerce_store_address_2' ),
				'store_city'                 => get_option( 'woocommerce_store_city' ),
				'store_postcode'             => get_option( 'woocommerce_store_postcode' ),
				'store_country'              => get_option( 'woocommerce_default_country' ),
				'sell_in_countries'          => get_option( 'woocommerce_allowed_countries' ),
				'enable_coupons'             => get_option( 'woocommerce_enable_coupons' ),
				'calc_discounts_sequentially' => get_option( 'woocommerce_calc_discounts_sequentially' ),
			);
		}

		if ( 'currency' === $group || 'all' === $group ) {
			$groups['currency'] = array(
				'currency'           => get_option( 'woocommerce_currency' ),
				'currency_pos'       => get_option( 'woocommerce_currency_pos' ),
				'price_thousand_sep' => get_option( 'woocommerce_price_thousand_sep' ),
				'price_decimal_sep'  => get_option( 'woocommerce_price_decimal_sep' ),
				'price_num_decimals' => get_option( 'woocommerce_price_num_decimals' ),
			);
		}

		if ( 'tax' === $group || 'all' === $group ) {
			$groups['tax'] = array(
				'calc_taxes'           => get_option( 'woocommerce_calc_taxes' ),
				'prices_include_tax'   => get_option( 'woocommerce_prices_include_tax' ),
				'tax_based_on'         => get_option( 'woocommerce_tax_based_on' ),
				'shipping_tax_class'   => get_option( 'woocommerce_shipping_tax_class' ),
				'tax_round_at_subtotal' => get_option( 'woocommerce_tax_round_at_subtotal' ),
				'tax_classes'          => get_option( 'woocommerce_tax_classes' ),
				'tax_display_shop'     => get_option( 'woocommerce_tax_display_shop' ),
				'tax_display_cart'     => get_option( 'woocommerce_tax_display_cart' ),
				'price_display_suffix' => get_option( 'woocommerce_price_display_suffix' ),
				'tax_total_display'    => get_option( 'woocommerce_tax_total_display' ),
			);
		}

		if ( 'shipping' === $group || 'all' === $group ) {
			$groups['shipping'] = array(
				'ship_to_countries'        => get_option( 'woocommerce_ship_to_countries' ),
				'default_customer_address' => get_option( 'woocommerce_default_customer_address' ),
				'calc_shipping'            => get_option( 'woocommerce_enable_shipping_calc' ),
				'hide_shipping_cost'       => get_option( 'woocommerce_shipping_cost_requires_address' ),
			);
		}

		if ( 'payment_gateways' === $group || 'all' === $group ) {
			$groups['payment_gateways'] = $this->get_payment_gateways();
		}

		// When a specific group (not 'all') is requested, return just that group's data.
		if ( 'all' !== $group ) {
			return array( 'settings' => $groups[ $group ] ?? array() );
		}

		return array( 'settings' => $groups );
	}

	/**
	 * Returns available payment gateways with their enabled status.
	 *
	 * @return array
	 */
	private function get_payment_gateways(): array {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return array();
		}

		$gateways = WC()->payment_gateways()->payment_gateways();
		$result   = array();

		foreach ( $gateways as $gateway ) {
			$result[] = array(
				'id'      => $gateway->id,
				'title'   => $gateway->get_title(),
				'enabled' => 'yes' === $gateway->enabled,
			);
		}

		return $result;
	}

	// -------------------------------------------------------------------------
	// update-wc-settings
	// -------------------------------------------------------------------------

	public function register_update_wc_settings(): void {
		$this->ability_names[] = 'zehnmcp/update-wc-settings';

		ZehnMCP_register_ability(
			'zehnmcp/update-wc-settings',
			array(
				'label'               => __( 'Update WooCommerce Settings', 'zehnmcp' ),
				'description'         => __( 'Updates WooCommerce store settings for a given group. Only allowlisted keys are accepted to prevent arbitrary option writes.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_update_wc_settings' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'group'    => array(
							'type'        => 'string',
							'enum'        => array( 'general', 'currency', 'tax', 'shipping' ),
							'description' => __( 'Settings group to update.', 'zehnmcp' ),
						),
						'settings' => array(
							'type'        => 'object',
							'description' => __( 'Key-value pairs of settings to update. Only allowlisted keys for the chosen group are accepted.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'group', 'settings' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'updated_count' => array( 'type' => 'integer' ),
						'updated'       => array( 'type' => 'object' ),
					),
				),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_update_wc_settings( $input ) {
		$group    = sanitize_key( $input['group'] ?? '' );
		$settings = $input['settings'] ?? array();

		$allowed_groups = array( 'general', 'currency', 'tax', 'shipping' );
		if ( ! in_array( $group, $allowed_groups, true ) ) {
			return new \WP_Error(
				'invalid_group',
				__( 'Invalid settings group. Allowed values: general, currency, tax, shipping.', 'zehnmcp' )
			);
		}

		if ( ! is_array( $settings ) || empty( $settings ) ) {
			return new \WP_Error(
				'missing_settings',
				__( 'The settings parameter must be a non-empty object.', 'zehnmcp' )
			);
		}

		/**
		 * Allowlist map: group => [ input_key => option_name ]
		 * Only these keys may be written. Arbitrary option names are not accepted.
		 */
		$allowlist = array(
			'general'  => array(
				'store_address'   => 'woocommerce_store_address',
				'store_address_2' => 'woocommerce_store_address_2',
				'store_city'      => 'woocommerce_store_city',
				'store_postcode'  => 'woocommerce_store_postcode',
				'store_country'   => 'woocommerce_default_country',
				'enable_coupons'  => 'woocommerce_enable_coupons',
			),
			'currency' => array(
				'currency'           => 'woocommerce_currency',
				'currency_pos'       => 'woocommerce_currency_pos',
				'price_thousand_sep' => 'woocommerce_price_thousand_sep',
				'price_decimal_sep'  => 'woocommerce_price_decimal_sep',
				'price_num_decimals' => 'woocommerce_price_num_decimals',
			),
			'tax'      => array(
				'calc_taxes'         => 'woocommerce_calc_taxes',
				'prices_include_tax' => 'woocommerce_prices_include_tax',
				'tax_display_shop'   => 'woocommerce_tax_display_shop',
				'tax_display_cart'   => 'woocommerce_tax_display_cart',
			),
			'shipping' => array(
				'ship_to_countries'        => 'woocommerce_ship_to_countries',
				'default_customer_address' => 'woocommerce_default_customer_address',
			),
		);

		/**
		 * Per-key value validators/sanitizers.
		 * Returns the sanitized value or a WP_Error on invalid input.
		 */
		$validators = array(
			'enable_coupons'      => function ( $val ) {
				$val = sanitize_key( $val );
				if ( ! in_array( $val, array( 'yes', 'no' ), true ) ) {
					return new \WP_Error( 'invalid_value', __( 'enable_coupons must be yes or no.', 'zehnmcp' ) );
				}
				return $val;
			},
			'calc_taxes'          => function ( $val ) {
				$val = sanitize_key( $val );
				if ( ! in_array( $val, array( 'yes', 'no' ), true ) ) {
					return new \WP_Error( 'invalid_value', __( 'calc_taxes must be yes or no.', 'zehnmcp' ) );
				}
				return $val;
			},
			'prices_include_tax'  => function ( $val ) {
				$val = sanitize_key( $val );
				if ( ! in_array( $val, array( 'yes', 'no' ), true ) ) {
					return new \WP_Error( 'invalid_value', __( 'prices_include_tax must be yes or no.', 'zehnmcp' ) );
				}
				return $val;
			},
			'tax_display_shop'    => function ( $val ) {
				$val = sanitize_key( $val );
				if ( ! in_array( $val, array( 'incl', 'excl' ), true ) ) {
					return new \WP_Error( 'invalid_value', __( 'tax_display_shop must be incl or excl.', 'zehnmcp' ) );
				}
				return $val;
			},
			'tax_display_cart'    => function ( $val ) {
				$val = sanitize_key( $val );
				if ( ! in_array( $val, array( 'incl', 'excl' ), true ) ) {
					return new \WP_Error( 'invalid_value', __( 'tax_display_cart must be incl or excl.', 'zehnmcp' ) );
				}
				return $val;
			},
			'currency'            => function ( $val ) {
				$val = strtoupper( sanitize_text_field( $val ) );
				if ( function_exists( 'get_woocommerce_currencies' ) ) {
					$currencies = array_keys( get_woocommerce_currencies() );
					if ( ! in_array( $val, $currencies, true ) ) {
						return new \WP_Error( 'invalid_currency', __( 'Invalid currency code.', 'zehnmcp' ) );
					}
				}
				return $val;
			},
			'currency_pos'        => function ( $val ) {
				$val = sanitize_key( $val );
				if ( ! in_array( $val, array( 'left', 'right', 'left_space', 'right_space' ), true ) ) {
					return new \WP_Error( 'invalid_value', __( 'currency_pos must be left, right, left_space, or right_space.', 'zehnmcp' ) );
				}
				return $val;
			},
			'price_num_decimals'  => function ( $val ) {
				$val = absint( $val );
				if ( $val > 4 ) {
					return new \WP_Error( 'invalid_value', __( 'price_num_decimals must be an integer between 0 and 4.', 'zehnmcp' ) );
				}
				return (string) $val;
			},
			'price_thousand_sep'  => function ( $val ) {
				$val = sanitize_text_field( $val );
				if ( mb_strlen( $val ) > 1 ) {
					return new \WP_Error( 'invalid_separator', __( 'Price separator must be a single character.', 'zehnmcp' ) );
				}
				return $val;
			},
			'price_decimal_sep'   => function ( $val ) {
				$val = sanitize_text_field( $val );
				if ( mb_strlen( $val ) > 1 ) {
					return new \WP_Error( 'invalid_separator', __( 'Price separator must be a single character.', 'zehnmcp' ) );
				}
				return $val;
			},
			'ship_to_countries'   => function ( $val ) {
				$val = sanitize_key( $val );
				if ( ! in_array( $val, array( 'all', 'specific', 'disabled' ), true ) ) {
					return new \WP_Error( 'invalid_value', __( 'ship_to_countries must be all, specific, or disabled.', 'zehnmcp' ) );
				}
				return $val;
			},
			'default_customer_address' => function ( $val ) {
				$val                     = sanitize_key( $val );
				$allowed_customer_address = array( 'base', 'none', 'geolocation', 'geolocation_ajax' );
				if ( ! in_array( $val, $allowed_customer_address, true ) ) {
					return new \WP_Error( 'invalid_value', __( 'default_customer_address must be base, none, geolocation, or geolocation_ajax.', 'zehnmcp' ) );
				}
				return $val;
			},
		);

		$group_allowlist = $allowlist[ $group ];
		$updated         = array();
		$skipped         = array();

		foreach ( $settings as $key => $value ) {
			$key = sanitize_key( $key );

			if ( ! isset( $group_allowlist[ $key ] ) ) {
				$skipped[] = $key;
				continue;
			}

			// Validate / sanitize.
			if ( isset( $validators[ $key ] ) ) {
				$sanitized = call_user_func( $validators[ $key ], $value );
				if ( is_wp_error( $sanitized ) ) {
					return $sanitized;
				}
			} else {
				$sanitized = sanitize_text_field( $value );
			}

			$option_name = $group_allowlist[ $key ];
			update_option( $option_name, $sanitized );
			$updated[ $key ] = $sanitized;
		}

		if ( empty( $updated ) ) {
			return new \WP_Error(
				'no_valid_keys',
				sprintf(
					/* translators: %s: comma-separated list of allowed keys */
					__( 'No valid settings keys provided for group "%1$s". Allowed keys: %2$s.', 'zehnmcp' ),
					$group,
					implode( ', ', array_keys( $group_allowlist ) )
				)
			);
		}

		return array(
			'updated_count' => count( $updated ),
			'updated'       => $updated,
		);
	}
}
