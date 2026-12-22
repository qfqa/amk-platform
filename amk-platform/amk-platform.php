<?php
/**
 * Plugin Name:       AMK English Tutoring Platform
 * Plugin URI:        https://amkenglishtutoring.co.uk
 * Description:       Complete website platform for AMK English Tutoring: Elementor widgets for every page of the approved design, live-class timetable, masterclasses, a lightweight LMS (courses, lessons, Google Drive / Vimeo / Bunny video, progress), WooCommerce resources shop, student subscriptions, private student folders, enquiries, newsletter and one-click website setup.
 * Version:           2.5.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            OROGO ADVERTISING
 * Text Domain:       amk-platform
 * License:           GPL-2.0-or-later
 * Elementor tested up to: 4.4.3
 * WC requires at least: 8.0
 * WC tested up to:   11.3.1
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

define( 'AMK_VERSION', '2.5.0' );
define( 'AMK_FILE', __FILE__ );
define( 'AMK_DIR', plugin_dir_path( __FILE__ ) );
define( 'AMK_URL', plugin_dir_url( __FILE__ ) );
define( 'AMK_DB_VERSION', '5' );
define( 'AMK_MIN_ELEMENTOR', '3.18.0' );

require_once AMK_DIR . 'includes/helpers.php';
require_once AMK_DIR . 'includes/class-icons.php';
require_once AMK_DIR . 'includes/class-install.php';
require_once AMK_DIR . 'includes/class-caps.php';
require_once AMK_DIR . 'includes/class-settings.php';
require_once AMK_DIR . 'includes/class-emails.php';
require_once AMK_DIR . 'includes/class-security.php';
require_once AMK_DIR . 'includes/class-cpts.php';
require_once AMK_DIR . 'includes/class-submissions.php';
require_once AMK_DIR . 'includes/class-forms.php';
require_once AMK_DIR . 'includes/class-storage.php';
require_once AMK_DIR . 'includes/class-access.php';
require_once AMK_DIR . 'includes/drivers/interface-subscription-driver.php';
require_once AMK_DIR . 'includes/drivers/class-driver-wps.php';
require_once AMK_DIR . 'includes/drivers/class-driver-stripe-billing.php';
require_once AMK_DIR . 'includes/class-subscriptions.php';
require_once AMK_DIR . 'includes/class-video.php';
require_once AMK_DIR . 'includes/class-player.php';
require_once AMK_DIR . 'includes/class-lms.php';
require_once AMK_DIR . 'includes/class-watch.php';
require_once AMK_DIR . 'includes/class-quiz.php';
require_once AMK_DIR . 'includes/class-attendance.php';
require_once AMK_DIR . 'includes/class-announcements.php';
require_once AMK_DIR . 'includes/class-auth.php';
require_once AMK_DIR . 'includes/class-folders.php';
require_once AMK_DIR . 'includes/class-woo.php';
require_once AMK_DIR . 'includes/class-legal.php';
require_once AMK_DIR . 'includes/class-ui.php';
require_once AMK_DIR . 'includes/class-hub.php';
require_once AMK_DIR . 'includes/class-account.php';
require_once AMK_DIR . 'includes/class-parent-hub.php';
require_once AMK_DIR . 'includes/class-checkout.php';
require_once AMK_DIR . 'includes/class-layout.php';
require_once AMK_DIR . 'includes/class-content-updates.php';
require_once AMK_DIR . 'includes/class-setup.php';
require_once AMK_DIR . 'includes/class-admin.php';
require_once AMK_DIR . 'includes/class-students.php';
require_once AMK_DIR . 'includes/class-progress.php';
require_once AMK_DIR . 'includes/class-studio.php';
require_once AMK_DIR . 'includes/class-studio-api.php';
require_once AMK_DIR . 'includes/class-studio-people.php';
require_once AMK_DIR . 'includes/class-studio-classes.php';
require_once AMK_DIR . 'includes/class-studio-inbox.php';
require_once AMK_DIR . 'includes/class-studio-shop.php';
require_once AMK_DIR . 'includes/class-studio-site.php';
require_once AMK_DIR . 'includes/class-studio-settings.php';
require_once AMK_DIR . 'includes/class-features.php';
require_once AMK_DIR . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( 'AMK_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'AMK_Install', 'deactivate' ) );

// Declare WooCommerce HPOS + cart/checkout blocks compatibility.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

AMK_Plugin::instance();
