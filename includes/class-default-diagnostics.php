<?php
/**
 * Registers the Free plugin's own built-in P0 diagnostic checks.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Default_Diagnostics
 *
 * Listens on the same 'kodenzo_ch_register_diagnostics' hook any
 * external code (including the future commerce-health-pro add-on) would
 * use — Commerce Health's own checks are just the first registrant, not a
 * special case (CH-CANON-013 Architecture Rule 10). Registration order
 * here follows CH-CANON-007 §60's recommended execution order: Commerce,
 * Reliability, Performance, Database, Configuration, Security, Integrations.
 */
final class Default_Diagnostics {

	/**
	 * @param Diagnostic_Registry $registry
	 * @return void
	 */
	public static function register( Diagnostic_Registry $registry ): void {
		$checks = array(
			// Commerce.
			new Commerce_Woocommerce_Installed_Check(),
			new Commerce_Woocommerce_Active_Check(),
			new Commerce_Woocommerce_Version_Check(),
			new Commerce_Woocommerce_Environment_Check(),
			new Commerce_Store_Configuration_Check(),
			new Commerce_Payment_Gateways_Check(),
			new Commerce_Checkout_Configuration_Check(),
			new Commerce_Woocommerce_Pages_Check(),
			new Commerce_Woocommerce_Cron_Dependency_Check(),
			new Commerce_Storefront_Reachable_Check(),
			new Commerce_Cart_Checkout_Reachable_Check(),
			new Commerce_Shipping_Configuration_Check(),
			new Commerce_Tax_Configuration_Check(),
			new Commerce_Checkout_Page_Content_Check(),
			new Commerce_Checkout_Address_Fields_Check(),
			new Commerce_Recent_Order_Failures_Check(),
			// Reliability.
			new Reliability_Wp_Cron_Check(),
			new Reliability_Action_Scheduler_Check(),
			new Reliability_Action_Scheduler_Failed_Check(),
			new Reliability_Action_Scheduler_Stale_Check(),
			// Performance.
			new Performance_Object_Cache_Check(),
			new Performance_Autoloaded_Options_Check(),
			// Database.
			new Database_Connection_Check(),
			new Database_Woocommerce_Tables_Check(),
			// Configuration.
			new Configuration_Wp_Debug_Check(),
			new Configuration_Debug_Display_Check(),
			new Configuration_Ssl_Check(),
			new Configuration_Home_Site_Url_Check(),
			new Configuration_Php_Version_Check(),
			new Configuration_Memory_Limit_Check(),
			new Configuration_Search_Engine_Visibility_Check(),
			// Security.
			new Security_Wordpress_Version_Check(),
			new Security_Plugin_Updates_Check(),
			// Integrations.
			new Integration_Payment_Gateway_Configuration_Check(),
			new Integration_Payment_Gateway_Test_Mode_Check(),
			new Integration_Webhook_Delivery_Check(),
		);

		foreach ( $checks as $check ) {
			if ( ! $registry->has( $check->get_id() ) ) {
				$registry->register( $check );
			}
		}
	}
}
