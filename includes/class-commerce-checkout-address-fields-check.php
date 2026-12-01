<?php
/**
 * commerce.checkout_address_fields
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Commerce_Checkout_Address_Fields_Check
 *
 * For stores on the classic checkout, reports address fields that have been
 * removed while the store uses shipping or tax. Removing fields is a normal
 * thing to do on some stores (digital goods, for example), so the wording
 * describes what is missing and why it matters, not that the store is broken.
 *
 * The checkout block ignores these field filters, so this check does not
 * apply to it. Filters that only run while a customer is on the checkout page
 * cannot be seen during a scan; the check reports what the filters return at
 * scan time.
 */
final class Commerce_Checkout_Address_Fields_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'commerce.checkout_address_fields',
			version: '1.0.0',
			name: __( 'Checkout Address Fields', 'kodenzo-commerce-health' ),
			description: __( 'On the classic checkout, reports removed address fields on a store that uses shipping or tax.', 'kodenzo-commerce-health' ),
			category: 'commerce',
			requirements: array( 'woocommerce' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wc = $context->woocommerce();

		if ( ! $wc->is_active() ) {
			return $this->not_applicable( __( 'WooCommerce is not active, so checkout fields cannot be evaluated.', 'kodenzo-commerce-health' ) );
		}

		$checkout = $wc->page_content_kind( 'checkout' );

		if ( ! in_array( $checkout['kind'], array( 'shortcode', 'both' ), true ) ) {
			return $this->not_applicable( __( 'The checkout does not use the classic checkout shortcode, so these field settings do not apply.', 'kodenzo-commerce-health' ) );
		}

		try {
			$keys = $wc->get_classic_checkout_billing_field_keys();
		} catch ( \Throwable $e ) {
			$keys = null;
		}

		if ( null === $keys ) {
			return $this->result(
				Diagnostic_Result::STATUS_ERROR,
				null,
				__( 'Checkout Address Fields', 'kodenzo-commerce-health' ),
				__( 'The checkout fields could not be read, so this check was skipped.', 'kodenzo-commerce-health' ),
				array(),
				null,
				0,
				'fields_unreadable'
			);
		}

		$uses_location = $wc->is_shipping_enabled() || $wc->is_tax_enabled();

		$missing_critical = array();
		$missing_useful   = array();

		if ( ! in_array( 'billing_email', $keys, true ) ) {
			$missing_critical[] = 'billing_email';
		}

		if ( $uses_location ) {
			if ( ! in_array( 'billing_country', $keys, true ) ) {
				$missing_critical[] = 'billing_country';
			}

			foreach ( array( 'billing_postcode', 'billing_address_1' ) as $field ) {
				if ( ! in_array( $field, $keys, true ) ) {
					$missing_useful[] = $field;
				}
			}
		}

		$evidence = array(
			'uses_shipping_or_tax' => $uses_location,
			'missing_required'     => $missing_critical,
			'missing_location'     => $missing_useful,
		);

		if ( ! empty( $missing_critical ) ) {
			return $this->result(
				Diagnostic_Result::STATUS_FAIL,
				Diagnostic_Result::SEVERITY_HIGH,
				__( 'Checkout Address Fields', 'kodenzo-commerce-health' ),
				sprintf(
					/* translators: %s: comma separated field names */
					__( 'These checkout fields have been removed: %s.', 'kodenzo-commerce-health' ),
					implode( ', ', $missing_critical )
				),
				$evidence,
				array(
					'summary' => __( 'Order emails, shipping and tax depend on these fields.', 'kodenzo-commerce-health' ),
					'actions' => array(
						__( 'Check your theme, a checkout-fields plugin or custom code that removes checkout fields, and restore these fields.', 'kodenzo-commerce-health' ),
						__( 'Test a checkout in each country you sell to after you change them.', 'kodenzo-commerce-health' ),
					),
				)
			);
		}

		if ( ! empty( $missing_useful ) ) {
			return $this->result(
				Diagnostic_Result::STATUS_WARNING,
				Diagnostic_Result::SEVERITY_MEDIUM,
				__( 'Checkout Address Fields', 'kodenzo-commerce-health' ),
				sprintf(
					/* translators: %s: comma separated field names */
					__( 'These checkout fields are removed while the store uses shipping or tax: %s.', 'kodenzo-commerce-health' ),
					implode( ', ', $missing_useful )
				),
				$evidence,
				array(
					'summary' => __( 'Removing fields is fine for some stores, but tax and shipping rates often depend on the postcode and address.', 'kodenzo-commerce-health' ),
					'actions' => array(
						__( 'If this is intended, test checkout in every country you sell to and confirm tax and shipping options still appear.', 'kodenzo-commerce-health' ),
						__( 'Test again after every WooCommerce update.', 'kodenzo-commerce-health' ),
					),
				)
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_PASS,
			Diagnostic_Result::SEVERITY_INFO,
			__( 'Checkout Address Fields', 'kodenzo-commerce-health' ),
			__( 'The checkout fields that shipping, tax and order emails rely on are present.', 'kodenzo-commerce-health' ),
			$evidence
		);
	}
}
