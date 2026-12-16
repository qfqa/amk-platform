<?php
/**
 * Feature switches (AMK Settings → Feature switches).
 *
 * When a feature is OFF the website still shows everything as normal. Using
 * the feature (clicking, submitting, opening a direct URL) shows a friendly
 * "coming soon" message instead, and every server handler refuses it too.
 * Administrators and Site Managers can still use and test everything.
 *
 * @package AMK
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Feature switches.
 */
class AMK_Features {

	const OPTION = 'amk_features';
	const ARG    = 'amk_feature';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_amk_features_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 90 );
		add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'bar_style' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'bar_style' ) );
		add_action( 'wp_footer', array( __CLASS__, 'modal' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'script_config' ), 30 );

		// Log in and sign up (front-end forms, wp-login.php and WooCommerce).
		add_filter( 'authenticate', array( __CLASS__, 'authenticate' ), 100 );
		add_filter( 'registration_errors', array( __CLASS__, 'registration_errors' ), 100 );
		add_filter( 'woocommerce_registration_errors', array( __CLASS__, 'registration_errors' ), 100 );

		// Direct URLs.
		add_action( 'template_redirect', array( __CLASS__, 'direct_urls' ), 0 );

		// WooCommerce.
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'cart_validation' ), 5, 2 );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'check_cart' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'checkout_validation' ), 10, 2 );
	}

	/**
	 * The switches: label, help, default message.
	 *
	 * @return array key => label, help, message
	 */
	public static function defs() {
		$accounts  = __( 'Student accounts are opening soon.', 'amk-platform' );
		$courses   = __( 'Courses are launching soon.', 'amk-platform' );
		$resources = __( 'Resources will be available to buy soon.', 'amk-platform' );
		return array(
			'login'              => array( __( 'Login', 'amk-platform' ), __( 'Logging in on the website, wp-login.php and My account.', 'amk-platform' ), $accounts ),
			'signup'             => array( __( 'Sign up', 'amk-platform' ), __( 'Creating student, parent and shop accounts.', 'amk-platform' ), $accounts ),
			'dashboard'          => array( __( 'Student dashboard', 'amk-platform' ), __( 'Opening the student and parent dashboard.', 'amk-platform' ), $accounts ),
			'free_courses'       => array( __( 'Free courses', 'amk-platform' ), __( 'Opening lessons of free courses.', 'amk-platform' ), $courses ),
			'paid_courses'       => array( __( 'Paid courses / membership checkout', 'amk-platform' ), __( 'Opening lessons of member courses, and buying the student membership.', 'amk-platform' ), $courses ),
			'resource_purchases' => array( __( 'Resource purchases', 'amk-platform' ), __( 'Adding paid resources to the basket and checking out.', 'amk-platform' ), $resources ),
			'free_downloads'     => array( __( 'Free resource downloads', 'amk-platform' ), __( 'Downloading free resources (direct download or £0 checkout).', 'amk-platform' ), __( 'Free resources will be available soon.', 'amk-platform' ) ),
			'private_folders'    => array( __( 'Private folders', 'amk-platform' ), __( 'Uploading to and opening files in student folders.', 'amk-platform' ), $accounts ),
			'masterclass'        => array( __( 'Masterclass booking', 'amk-platform' ), __( 'Adding masterclasses to the basket and checking out.', 'amk-platform' ), __( 'Masterclass booking is opening soon.', 'amk-platform' ) ),
			'newsletter'         => array( __( 'Newsletter', 'amk-platform' ), __( 'The newsletter sign-up forms.', 'amk-platform' ), __( 'Our newsletter is launching soon.', 'amk-platform' ) ),
			'contact'            => array( __( 'Contact form', 'amk-platform' ), __( 'The enquiry form. The message offers your email and phone instead.', 'amk-platform' ), __( 'Our contact form is opening soon. Please email or call us instead.', 'amk-platform' ) ),
			'review'             => array( __( 'Leave a review', 'amk-platform' ), __( 'The review form.', 'amk-platform' ), __( 'Reviews are opening soon.', 'amk-platform' ) ),
		);
	}

	/**
	 * Stored values.
	 *
	 * @return array on => key => bool, msg => key => string
	 */
	public static function stored() {
		$v = get_option( self::OPTION, array() );
		$v = is_array( $v ) ? $v : array();
		return array(
			'on'  => isset( $v['on'] ) && is_array( $v['on'] ) ? $v['on'] : array(),
			'msg' => isset( $v['msg'] ) && is_array( $v['msg'] ) ? $v['msg'] : array(),
		);
	}

	/**
	 * Is the feature switched on? (Everything is on until switched off.)
	 *
	 * @param string $key Feature.
	 * @return bool
	 */
	public static function on( $key ) {
		$s = self::stored();
		return ! isset( $s['on'][ $key ] ) || (bool) $s['on'][ $key ];
	}

	/**
	 * Features that are OFF.
	 *
	 * @return string[]
	 */
	public static function off_list() {
		$out = array();
		foreach ( array_keys( self::defs() ) as $k ) {
			if ( ! self::on( $k ) ) {
				$out[] = $k;
			}
		}
		return $out;
	}

	/**
	 * Is the feature blocked for this user? Staff are never blocked.
	 *
	 * @param string   $key     Feature.
	 * @param int|null $user_id User (default: current).
	 * @return bool
	 */
	public static function blocked( $key, $user_id = null ) {
		if ( self::on( $key ) ) {
			return false;
		}
		$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
		return ! ( $user_id && AMK_Caps::is_staff( $user_id ) );
	}

	/**
	 * Message shown to visitors.
	 *
	 * @param string $key Feature.
	 * @return string
	 */
	public static function message( $key ) {
		$defs = self::defs();
		$s    = self::stored();
		if ( ! empty( $s['msg'][ $key ] ) ) {
			return (string) $s['msg'][ $key ];
		}
		return isset( $defs[ $key ] ) ? $defs[ $key ][2] : __( 'This is opening soon.', 'amk-platform' );
	}

	/**
	 * "Contact us" link for the message.
	 *
	 * @param string $key Feature.
	 * @return string
	 */
	public static function contact_url( $key ) {
		$email = amk_setting( 'email' );
		if ( 'contact' === $key ) {
			return is_email( $email ) ? 'mailto:' . $email : amk_page_url( 'home' );
		}
		return amk_contact_url();
	}

	/**
	 * Error payload for AJAX handlers.
	 *
	 * @param string $key Feature.
	 * @return array
	 */
	public static function fail( $key ) {
		return array(
			'ok'      => false,
			'code'    => 'feature_off',
			'feature' => $key,
			'message' => self::message( $key ),
			'contact' => self::contact_url( $key ),
		);
	}

	/**
	 * URL that opens the message on the page.
	 *
	 * @param string $key Feature.
	 * @param string $url Page (default: the referring page or the home page).
	 * @return string
	 */
	public static function message_url( $key, $url = '' ) {
		if ( ! $url ) {
			$url = wp_get_referer();
		}
		if ( ! $url || false !== strpos( $url, 'admin-ajax.php' ) || false !== strpos( $url, 'admin-post.php' ) ) {
			$url = home_url( '/' );
		}
		$url = remove_query_arg( array( self::ARG, 'amk_file', 'amk_free_download', '_wpnonce', 'amk_join', 'add-to-cart' ), preg_replace( '/#.*$/', '', $url ) );
		return add_query_arg( self::ARG, $key, $url );
	}

	/**
	 * Refuse the request: JSON for AJAX, otherwise back to the page with the message.
	 *
	 * @param string $key Feature.
	 * @param string $url Page to show the message on.
	 */
	public static function deny( $key, $url = '' ) {
		if ( wp_doing_ajax() || ! empty( $_POST['amk_ajax'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- only picks the response format.
			wp_send_json_error( self::fail( $key ), 200 );
		}
		wp_safe_redirect( self::message_url( $key, $url ) );
		exit;
	}

	/**
	 * Stop the request when the feature is blocked.
	 *
	 * @param string $key Feature.
	 * @param string $url Page to show the message on.
	 */
	public static function guard( $key, $url = '' ) {
		if ( self::blocked( $key ) ) {
			self::deny( $key, $url );
		}
	}

	/* ------------------------------------------------------------------
	 * Log in / sign up
	 * ---------------------------------------------------------------- */

	/**
	 * Refuse log in for non-staff while Login is OFF (after the password check,
	 * so staff can still log in anywhere).
	 *
	 * @param WP_User|WP_Error|null $user User.
	 * @return WP_User|WP_Error|null
	 */
	public static function authenticate( $user ) {
		if ( $user instanceof WP_User && self::blocked( 'login', $user->ID ) ) {
			return new WP_Error( 'amk_feature_off', esc_html( self::message( 'login' ) ) );
		}
		return $user;
	}

	/**
	 * Refuse new accounts while Sign up is OFF.
	 *
	 * @param WP_Error $errors Errors.
	 * @return WP_Error
	 */
	public static function registration_errors( $errors ) {
		if ( self::blocked( 'signup' ) && is_wp_error( $errors ) ) {
			$errors->add( 'amk_feature_off', esc_html( self::message( 'signup' ) ) );
		}
		return $errors;
	}

	/* ------------------------------------------------------------------
	 * Direct URLs
	 * ---------------------------------------------------------------- */

	/**
	 * Dashboard, lessons, join links, downloads and folder files.
	 */
	public static function direct_urls() {
		// phpcs:disable WordPress.Security.NonceVerification -- only decides whether to show the message.
		if ( ! empty( $_GET['amk_join'] ) ) {
			self::guard( 'paid_courses', home_url( '/' ) );
		}
		if ( ! empty( $_GET['amk_free_download'] ) ) {
			self::guard( 'free_downloads' );
		}
		if ( ! empty( $_GET['amk_file'] ) ) {
			self::guard( 'private_folders', amk_page_url( 'dashboard' ) );
		}
		if ( ! empty( $_GET['amk_lesson_file'] ) ) {
			$feature = self::lesson_feature( absint( $_GET['amk_lesson_file'] ) );
			if ( $feature ) {
				self::guard( $feature );
			}
		}
		// phpcs:enable
		$dash = amk_page_id( 'dashboard' );
		if ( $dash && is_page( $dash ) ) {
			self::guard( 'dashboard', home_url( '/' ) );
		}
		if ( is_singular( 'amk_lesson' ) ) {
			$feature = self::lesson_feature( get_queried_object_id() );
			if ( $feature && self::blocked( $feature ) ) {
				$course = AMK_LMS::course_of( get_queried_object_id() );
				self::deny( $feature, $course ? get_permalink( $course ) : amk_page_url( 'courses' ) );
			}
		}
	}

	/**
	 * Which switch covers a lesson (or a course).
	 *
	 * @param int $post_id Lesson or course.
	 * @return string free_courses|paid_courses|''
	 */
	public static function lesson_feature( $post_id ) {
		$post = get_post( (int) $post_id );
		if ( ! $post || ! in_array( $post->post_type, array( 'amk_lesson', 'amk_course' ), true ) ) {
			return '';
		}
		return 'students' === AMK_Access::level( $post ) ? 'paid_courses' : 'free_courses';
	}

	/* ------------------------------------------------------------------
	 * WooCommerce
	 * ---------------------------------------------------------------- */

	/**
	 * Which switch covers a product.
	 *
	 * @param WC_Product|int $product Product.
	 * @return string
	 */
	public static function product_feature( $product ) {
		$product = is_object( $product ) ? $product : ( function_exists( 'wc_get_product' ) ? wc_get_product( $product ) : null );
		if ( ! $product ) {
			return '';
		}
		$id     = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		$parent = $product->get_parent_id() ? wc_get_product( $id ) : $product;
		if ( 'yes' === get_post_meta( $id, '_wps_sfw_product', true ) || ( class_exists( 'AMK_Subscriptions' ) && (int) AMK_Subscriptions::membership_product_id() === (int) $id ) ) {
			return 'paid_courses';
		}
		if ( $parent && $parent->get_meta( '_amk_masterclass_id' ) ) {
			return 'masterclass';
		}
		return 0.0 === (float) $product->get_price() ? 'free_downloads' : 'resource_purchases';
	}

	/**
	 * Refuse adding a product to the basket.
	 *
	 * @param bool $ok         Valid.
	 * @param int  $product_id Product.
	 * @return bool
	 */
	public static function cart_validation( $ok, $product_id ) {
		$feature = self::product_feature( $product_id );
		if ( $ok && $feature && self::blocked( $feature ) ) {
			wc_add_notice( esc_html( self::message( $feature ) ), 'error', array( 'amk_feature' => $feature ) );
			return false;
		}
		return $ok;
	}

	/**
	 * Features blocked by the basket's contents.
	 *
	 * @return string[]
	 */
	public static function blocked_in_cart() {
		$out = array();
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return $out;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			$feature = isset( $item['data'] ) ? self::product_feature( $item['data'] ) : '';
			if ( $feature && self::blocked( $feature ) ) {
				$out[ $feature ] = $feature;
			}
		}
		return array_values( $out );
	}

	/**
	 * Basket / checkout: products added earlier cannot be bought while OFF.
	 */
	public static function check_cart() {
		foreach ( self::blocked_in_cart() as $feature ) {
			wc_add_notice( esc_html( self::message( $feature ) ), 'error' );
		}
	}

	/**
	 * Checkout validation (also covers a direct POST to the checkout).
	 *
	 * @param array    $data   Posted data.
	 * @param WP_Error $errors Errors.
	 */
	public static function checkout_validation( $data, $errors ) {
		foreach ( self::blocked_in_cart() as $feature ) {
			$errors->add( 'amk_feature_off', esc_html( self::message( $feature ) ) );
		}
	}

	/* ------------------------------------------------------------------
	 * Front end: message dialog + script data
	 * ---------------------------------------------------------------- */

	/**
	 * Script data: features that are OFF for this visitor.
	 */
	public static function script_config() {
		$off = array();
		foreach ( self::off_list() as $k ) {
			if ( self::blocked( $k ) ) {
				$off[ $k ] = array(
					'message' => self::message( $k ),
					'contact' => self::contact_url( $k ),
				);
			}
		}
		if ( ! $off ) {
			return;
		}
		$products = array();
		$kinds    = array_intersect( array_keys( $off ), array( 'paid_courses', 'resource_purchases', 'free_downloads', 'masterclass' ) );
		if ( $kinds && function_exists( 'wc_get_products' ) ) {
			foreach ( wc_get_products( array( 'status' => 'publish', 'limit' => 500, 'return' => 'ids' ) ) as $pid ) {
				$f = self::product_feature( $pid );
				if ( isset( $off[ $f ] ) ) {
					$products[ $pid ] = $f;
				}
			}
		}
		$data = array(
			'off'       => $off,
			'products'  => (object) $products,
			'dashboard' => amk_page_url( 'dashboard' ),
		);
		wp_add_inline_script( 'amk-front', 'window.AMK_FEATURES=' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * The message dialog. Shown straight away when the URL carries ?amk_feature=…
	 * (no JavaScript needed); otherwise opened by the script.
	 */
	public static function modal() {
		$key  = isset( $_GET[ self::ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$defs = self::defs();
		$show = $key && isset( $defs[ $key ] ) && ! self::on( $key );
		if ( ! $show && ! self::off_list() ) {
			return;
		}
		$close = remove_query_arg( self::ARG );
		echo '<div class="amk amk-fmodal" id="amk-feature-modal"' . ( $show ? '' : ' hidden' ) . '>';
		echo '<a class="amk-fmodal__backdrop" href="' . esc_url( $close ) . '" data-amk-fmodal-close tabindex="-1" aria-hidden="true"></a>';
		echo '<div class="amk-fmodal__box" role="dialog" aria-modal="true" aria-labelledby="amk-fmodal-title" aria-describedby="amk-fmodal-msg">';
		echo '<h2 class="amk-fmodal__title" id="amk-fmodal-title">' . esc_html__( 'Coming soon', 'amk-platform' ) . '</h2>';
		echo '<p class="amk-fmodal__msg" id="amk-fmodal-msg">' . ( $show ? esc_html( self::message( $key ) ) : '' ) . '</p>';
		echo '<div class="amk-fmodal__actions"><a class="amk-btn amk-btn--gold" data-amk-fmodal-contact href="' . esc_url( self::contact_url( $show ? $key : '' ) ) . '">' . esc_html__( 'Contact us', 'amk-platform' ) . '</a> ';
		echo '<a class="amk-btn amk-btn--outline" href="' . esc_url( $close ) . '" data-amk-fmodal-close>' . esc_html__( 'Close', 'amk-platform' ) . '</a></div>';
		echo '</div></div>';
	}

	/* ------------------------------------------------------------------
	 * Admin
	 * ---------------------------------------------------------------- */

	/**
	 * "Login is OFF for visitors" in the admin bar, for staff.
	 *
	 * @param WP_Admin_Bar $bar Bar.
	 */
	public static function admin_bar( $bar ) {
		$off = self::off_list();
		if ( ! $off || ! is_user_logged_in() || ! AMK_Caps::is_staff( get_current_user_id() ) ) {
			return;
		}
		$defs  = self::defs();
		$url   = current_user_can( 'manage_amk_settings' ) ? admin_url( 'admin.php?page=amk-features' ) : false;
		/* translators: %s feature */
		$one   = __( '%s is OFF for visitors', 'amk-platform' );
		/* translators: %d number of features */
		$title = 1 === count( $off ) ? sprintf( $one, $defs[ $off[0] ][0] ) : sprintf( _n( '%d feature is OFF for visitors', '%d features are OFF for visitors', count( $off ), 'amk-platform' ), count( $off ) );
		$bar->add_node(
			array(
				'id'    => 'amk-features',
				'title' => esc_html( $title ),
				'href'  => $url,
				'meta'  => array( 'class' => 'amk-features-off' ),
			)
		);
		if ( count( $off ) > 1 ) {
			foreach ( $off as $k ) {
				$bar->add_node(
					array(
						'parent' => 'amk-features',
						'id'     => 'amk-features-' . $k,
						'title'  => esc_html( sprintf( $one, $defs[ $k ][0] ) ),
						'href'   => $url,
					)
				);
			}
		}
	}

	/**
	 * Admin-bar colour for the OFF notice.
	 */
	public static function bar_style() {
		if ( is_admin_bar_showing() && self::off_list() ) {
			wp_add_inline_style( 'admin-bar', '#wpadminbar .amk-features-off > .ab-item{background:#B32D2E;color:#fff}' );
		}
	}

	/**
	 * Notice on AMK screens while something is OFF.
	 */
	public static function admin_notice() {
		$off = self::off_list();
		if ( ! $off || ! class_exists( 'AMK_Admin' ) || ! AMK_Admin::is_amk_screen() || ! current_user_can( 'manage_amk_settings' ) ) {
			return;
		}
		$defs   = self::defs();
		$labels = array();
		foreach ( $off as $k ) {
			$labels[] = $defs[ $k ][0];
		}
		/* translators: %s list of features */
		echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( __( 'Switched OFF for visitors: %s. You can still use and test them while logged in.', 'amk-platform' ), implode( ', ', $labels ) ) ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=amk-features' ) ) . '">' . esc_html__( 'Feature switches', 'amk-platform' ) . '</a></p></div>';
	}

	/**
	 * Save switches and messages.
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_amk_settings' ) || ! check_admin_referer( 'amk_features_save' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		$defs   = self::defs();
		$launch = ! empty( $_POST['launch'] );
		$on     = isset( $_POST['on'] ) ? (array) wp_unslash( $_POST['on'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- keys checked below.
		$msg    = isset( $_POST['msg'] ) ? (array) wp_unslash( $_POST['msg'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitised below.
		$old    = self::stored();
		$value  = array(
			'on'  => array(),
			'msg' => $old['msg'],
		);
		foreach ( $defs as $k => $d ) {
			$value['on'][ $k ] = $launch || ! empty( $on[ $k ] );
			if ( ! $launch && isset( $msg[ $k ] ) ) {
				$m                  = sanitize_text_field( $msg[ $k ] );
				$value['msg'][ $k ] = ( $m === $d[2] ) ? '' : $m;
			}
		}
		self::update( $value );
		// Course access (not a launch switch: "Launch everything" leaves it as it is).
		if ( ! $launch && isset( $_POST['amk_free_login_sent'] ) ) {
			update_option( AMK_Access::SITE_OPTION, empty( $_POST['amk_free_login'] ) ? '0' : '1', true );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=amk-features&saved=' . ( $launch ? 'launch' : '1' ) ) );
		exit;
	}

	/**
	 * Store values.
	 *
	 * @param array $value on, msg.
	 */
	public static function update( $value ) {
		update_option( self::OPTION, $value, true );
	}

	/**
	 * Turn every switch on.
	 */
	public static function launch_all() {
		$s = self::stored();
		foreach ( array_keys( self::defs() ) as $k ) {
			$s['on'][ $k ] = true;
		}
		self::update( $s );
	}

	/**
	 * AMK Settings → Feature switches.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_amk_settings' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to see this page.', 'amk-platform' ), 403 );
		}
		$defs = self::defs();
		$s    = self::stored();
		echo '<div class="wrap amk-admin"><h1>' . esc_html__( 'Feature switches', 'amk-platform' ) . '</h1>';
		$saved = isset( $_GET['saved'] ) ? sanitize_key( wp_unslash( $_GET['saved'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $saved ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( 'launch' === $saved ? __( 'Everything is switched on. The website is fully open.', 'amk-platform' ) : __( 'Saved.', 'amk-platform' ) ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Switch a feature OFF to prepare it before launch. The website still shows everything (buttons, pages, course cards, prices). When a visitor tries to use a feature that is OFF, they see your message with a "Contact us" button, and the server refuses the action too. Administrators and Site Managers can still use and test everything while logged in.', 'amk-platform' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'amk_features_save' );
		echo '<input type="hidden" name="action" value="amk_features_save">';
		$req = AMK_Access::site_requires_login();
		echo '<h2>' . esc_html__( 'Course access', 'amk-platform' ) . '</h2>';
		echo '<table class="widefat striped amk-features amk-features--access"><tbody><tr><th scope="row"><label for="amk-free-login">' . esc_html__( 'Free courses require login', 'amk-platform' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'ON: visitors need a free account to watch free courses. OFF: anyone can watch free courses without logging in. A course can choose differently ("Login for this course"), and a lesson can choose differently again ("Access"). Paid courses are always for enrolled students only.', 'amk-platform' ) . '</p></th>';
		echo '<td><input type="hidden" name="amk_free_login_sent" value="1"><input type="checkbox" class="amk-switch" id="amk-free-login" name="amk_free_login" value="1" ' . checked( $req, true, false ) . '> <span class="amk-switch-state">' . esc_html( $req ? __( 'On', 'amk-platform' ) : __( 'OFF', 'amk-platform' ) ) . '</span></td></tr></tbody></table>';
		echo '<h2>' . esc_html__( 'Features', 'amk-platform' ) . '</h2>';
		echo '<table class="widefat striped amk-features"><thead><tr><th scope="col">' . esc_html__( 'Feature', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'On', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Message when OFF', 'amk-platform' ) . '</th></tr></thead><tbody>';
		foreach ( $defs as $k => $d ) {
			$id  = 'amk-feature-' . $k;
			$msg = ! empty( $s['msg'][ $k ] ) ? $s['msg'][ $k ] : $d[2];
			echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $d[0] ) . '</label><p class="description">' . esc_html( $d[1] ) . '</p></th>';
			echo '<td><input type="checkbox" class="amk-switch" id="' . esc_attr( $id ) . '" name="on[' . esc_attr( $k ) . ']" value="1" ' . checked( self::on( $k ), true, false ) . '> <span class="amk-switch-state">' . esc_html( self::on( $k ) ? __( 'On', 'amk-platform' ) : __( 'OFF', 'amk-platform' ) ) . '</span></td>';
			echo '<td><label class="screen-reader-text" for="' . esc_attr( $id ) . '-msg">' . esc_html__( 'Message when OFF', 'amk-platform' ) . '</label><input type="text" class="large-text" id="' . esc_attr( $id ) . '-msg" name="msg[' . esc_attr( $k ) . ']" value="' . esc_attr( $msg ) . '" maxlength="200"></td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="submit"><button class="button button-primary">' . esc_html__( 'Save switches', 'amk-platform' ) . '</button> ';
		echo '<button class="button button-hero amk-launch" name="launch" value="1" onclick="return confirm(this.dataset.c)" data-c="' . esc_attr__( 'Turn every feature on? Visitors will be able to use everything straight away.', 'amk-platform' ) . '">' . esc_html__( 'Launch everything', 'amk-platform' ) . '</button></p>';
		echo '</form></div>';
	}
}
