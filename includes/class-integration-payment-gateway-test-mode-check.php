<?php
/**
 * integration.payment_gateway_test_mode
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Integration_Payment_Gateway_Test_Mode_Check
 *
 * Flags an enabled payment gateway that is still in test (sandbox) mode on a
 * production site. It only knows gateways in the list below, each with the
 * single setting that switches test mode on. No other settings are read.
 *
 * Only on/off settings are read. No keys or credentials are read, stored or
 * shown.
 */
final class Integration_Payment_Gateway_Test_Mode_Check extends Abstract_Diagnostic_Check {

	/**
	 * Gateway id (or id prefix) => how to tell it is in test mode.
	 *
	 * 'values' lists the setting values that mean test mode. Every entry here
	 * should be confirmed against the gateway plugin before it is relied on.
	 *
	 * @var array<string,array{option:string,key:string,values:array,label:string}>
	 */
	private const GATEWAYS = array(
		'stripe'                => array(
			'option' => 'woocommerce_stripe_settings',
			'key'    => 'testmode',
			'values' => array( 'yes' ),
			'label'  => 'Stripe',
		),
		'ppcp-gateway'          => array(
			'option' => 'woocommerce-ppcp-settings',
			'key'    => 'sandbox_on',
			'values' => array( true, 1, '1', 'yes' ),
			'label'  => 'PayPal',
		),
		'paypal'                => array(
			'option' => 'woocommerce_paypal_settings',
			'key'    => 'testmode',
			'values' => array( 'yes' ),
			'label'  => 'PayPal Standard',
		),
		'braintree_credit_card' => array(
			'option' => 'woocommerce_braintree_credit_card_settings',
			'key'    => 'environment',
			'values' => array( 'sandbox' ),
			'label'  => 'Braintree',
		),
		'braintree_paypal'      => array(
			'option' => 'woocommerce_braintree_paypal_settings',
			'key'    => 'environment',
			'values' => array( 'sandbox' ),
			'label'  => 'Braintree PayPal',
		),
	);

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'integration.payment_gateway_test_mode',
			version: '1.0.0',
			name: __( 'Payment Gateway Test Mode', 'kodenzo-commerce-health' ),
			description: __( 'Flags an enabled payment gateway that is still in test mode on a production site.', 'kodenzo-commerce-health' ),
			category: 'integrations',
			requirements: array( 'woocommerce' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wc = $context->woocommerce();

		if ( ! $wc->is_active() ) {
			return $this->not_applicable( __( 'WooCommerce is not active, so payment gateways cannot be evaluated.', 'kodenzo-commerce-health' ) );
		}

		if ( function_exists( 'wp_get_environment_type' ) && 'production' !== wp_get_environment_type() ) {
			return $this->not_applicable( __( 'This site is not marked as a production environment, so test mode is expected.', 'kodenzo-commerce-health' ) );
		}

		$known   = array();
		$in_test = array();

		foreach ( $wc->get_payment_gateways() as $gateway_id => $gateway ) {
			if ( empty( $gateway['enabled'] ) ) {
				continue;
			}

			$definition = $this->match_gateway( (string) $gateway_id );

			if ( null === $definition ) {
				continue;
			}

			$known[] = (string) $gateway_id;

			if ( $this->is_in_test_mode( $definition ) ) {
				$in_test[ (string) $gateway_id ] = $definition['label'];
			}
		}

		if ( empty( $known ) ) {
			return $this->not_applicable( __( 'No enabled payment gateway is one this check can read.', 'kodenzo-commerce-health' ) );
		}

		if ( ! empty( $in_test ) ) {
			return $this->result(
				Diagnostic_Result::STATUS_WARNING,
				Diagnostic_Result::SEVERITY_MEDIUM,
				__( 'Payment Gateway Test Mode', 'kodenzo-commerce-health' ),
				sprintf(
					/* translators: %s: comma separated gateway names */
					__( 'These enabled payment gateways appear to be in test mode: %s.', 'kodenzo-commerce-health' ),
					implode( ', ', array_unique( array_values( $in_test ) ) )
				),
				array(
					'gateways_in_test_mode' => array_keys( $in_test ),
					'gateways_checked'      => $known,
				),
				array(
					'summary' => __( 'A gateway in test mode does not take real payments, so customers cannot pay with a real card.', 'kodenzo-commerce-health' ),
					'actions' => array(
						__( 'If this is a live store, switch the gateway to live mode in its settings and enter your live keys.', 'kodenzo-commerce-health' ),
						__( 'If this is a staging copy, you can ignore this finding.', 'kodenzo-commerce-health' ),
					),
				)
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_PASS,
			Diagnostic_Result::SEVERITY_INFO,
			__( 'Payment Gateway Test Mode', 'kodenzo-commerce-health' ),
			__( 'No enabled payment gateway this check can read is in test mode.', 'kodenzo-commerce-health' ),
			array( 'gateways_checked' => $known )
		);
	}

	/**
	 * @param string $gateway_id
	 * @return array{option:string,key:string,values:array,label:string}|null
	 */
	private function match_gateway( string $gateway_id ): ?array {
		foreach ( self::GATEWAYS as $id => $definition ) {
			if ( $gateway_id === $id || 0 === strpos( $gateway_id, $id . '_' ) ) {
				return $definition;
			}
		}

		return null;
	}

	/**
	 * Only a true/false answer leaves this method; the setting value is not
	 * kept anywhere.
	 *
	 * @param array{option:string,key:string,values:array,label:string} $definition
	 * @return bool
	 */
	private function is_in_test_mode( array $definition ): bool {
		$settings = get_option( $definition['option'], array() );

		if ( ! is_array( $settings ) || ! array_key_exists( $definition['key'], $settings ) ) {
			return false;
		}

		$value = $settings[ $definition['key'] ];

		return in_array( $value, $definition['values'], true );
	}
}
