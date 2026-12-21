<?php
/**
 * TEST SITES ONLY (copy to wp-content/mu-plugins/): records emails instead of sending them,
 * so the browser tests can submit forms on a machine without a mail server. When the
 * option amk_test_offline_payments is set, the cheque payment method is allowed at checkout.
 *
 * @package AMK
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'pre_wp_mail',
	function ( $null, $atts ) {
		$log   = (array) get_option( 'amk_test_mail_log', array() );
		$log[] = array( 'to' => $atts['to'], 'subject' => $atts['subject'], 'time' => time() );
		update_option( 'amk_test_mail_log', array_slice( $log, -50 ), false );
		return true;
	},
	10,
	2
);

// The browser tests switch this on for a moment to pay for an order by cheque (no card details on a test site).
add_filter(
	'amk_extra_allowed_gateways',
	function ( $ids ) {
		if ( get_option( 'amk_test_offline_payments' ) ) {
			$ids[] = 'cheque';
		}
		return $ids;
	}
);
