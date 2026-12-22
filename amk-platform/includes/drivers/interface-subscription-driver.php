<?php
/**
 * Subscription driver interface. All subscription code goes through this adapter.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Subscription driver.
 */
interface AMK_Subscription_Driver {

	/**
	 * Driver id.
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Human label.
	 *
	 * @return string
	 */
	public function label();

	/**
	 * Is everything this driver needs installed and configured?
	 *
	 * @return bool
	 */
	public function is_available();

	/**
	 * What is missing (shown in admin notices).
	 *
	 * @return string
	 */
	public function missing_reason();

	/**
	 * Register the driver's hooks (status changes → AMK_Access::sync_user).
	 */
	public function register_hooks();

	/**
	 * Best subscription status of a user for products that grant student access.
	 *
	 * @param int $user_id User id.
	 * @return string active|on-hold|pending|cancelled|expired|none
	 */
	public function user_status( $user_id );

	/**
	 * All user ids that have (or had) a subscription — used by the daily reconciliation.
	 *
	 * @return int[]
	 */
	public function subscriber_user_ids();

	/**
	 * Refresh cached remote state before the daily reconciliation.
	 */
	public function reconcile();

	/**
	 * Where a student manages (cancels / changes card for) their subscription.
	 *
	 * @param int $user_id User id.
	 * @return string URL.
	 */
	public function manage_url( $user_id );

	/**
	 * Start a new subscription for the current user (redirects; never returns on success).
	 *
	 * @param int $product_id Membership product id.
	 * @return WP_Error|null
	 */
	public function start_checkout( $product_id );

	/**
	 * Configure a WooCommerce product as the monthly membership for this driver.
	 *
	 * @param int    $product_id Product id.
	 * @param string $interval   month|year.
	 */
	public function setup_product( $product_id, $interval = 'month' );

	/**
	 * Everything the Hub's Membership section shows for one user.
	 *
	 * Keys: sub_id, status (active|on-hold|pending|cancelled|expired|none), plan,
	 * price (float), interval (month|year|week|day), interval_n, next (timestamp),
	 * since (timestamp), method (text such as "Visa •••• 4242"), last4, pay_url,
	 * change_url, can_cancel (bool), can_reactivate (bool).
	 *
	 * @param int $user_id User id.
	 * @return array
	 */
	public function account( $user_id );

	/**
	 * Cancel the user's membership so it does not renew again.
	 *
	 * @param int $user_id User id.
	 * @return true|WP_Error
	 */
	public function cancel( $user_id );

	/**
	 * Undo a cancellation while the paid period is still running.
	 *
	 * @param int $user_id User id.
	 * @return true|WP_Error
	 */
	public function reactivate( $user_id );
}
