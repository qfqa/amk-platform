<?php
/**
 * AMK Studio: the full-screen management app at /studio (2.0.0).
 *
 * The page itself is a small HTML shell; everything on it is drawn by
 * assets/studio/*.js (Preact + htm, bundled, no CDN) from the REST routes
 * in AMK_Studio_API (namespace amk/v1).
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Studio route, page, access and redirects.
 */
class AMK_Studio {

	/** Query variable of the Studio route. */
	const QV = 'amk_studio';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 0 );
		add_action( 'admin_init', array( __CLASS__, 'redirect_site_manager' ), 0 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 35 );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 20, 3 );
	}

	/**
	 * /studio → index.php?amk_studio=1.
	 */
	public static function rewrite() {
		add_rewrite_rule( '^studio/?$', 'index.php?' . self::QV . '=1', 'top' );
	}

	/**
	 * Allow the query variable.
	 *
	 * @param array $vars Vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = self::QV;
		return $vars;
	}

	/**
	 * Studio address (optionally with a screen, e.g. "courses/12").
	 *
	 * @param string $screen Screen path inside Studio.
	 * @return string
	 */
	public static function url( $screen = '' ) {
		$base = get_option( 'permalink_structure' ) ? home_url( '/studio/' ) : add_query_arg( self::QV, '1', home_url( '/' ) );
		return $screen ? $base . '#/' . ltrim( $screen, '/' ) : $base;
	}

	/**
	 * Can this user open Studio (any AMK management capability)?
	 *
	 * @param int $user_id User (0 = current).
	 * @return bool
	 */
	public static function can_open( $user_id = 0 ) {
		$user_id = $user_id ? $user_id : get_current_user_id();
		if ( ! $user_id ) {
			return false;
		}
		foreach ( AMK_Caps::cap_names() as $cap ) {
			if ( user_can( $user_id, $cap ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Studio sections: key => label, capability, built (in this version), classic wp-admin address.
	 *
	 * @return array
	 */
	public static function sections() {
		return array(
			'home'          => array( __( 'Home', 'amk-platform' ), 'read', true, '' ),
			'courses'       => array( __( 'Courses & videos', 'amk-platform' ), 'manage_amk_learning', true, admin_url( 'edit.php?post_type=amk_course' ) ),
			'students'      => array( __( 'Students', 'amk-platform' ), 'manage_amk_students', true, admin_url( 'admin.php?page=amk-students' ) ),
			'classes'       => array( __( 'Classes & attendance', 'amk-platform' ), 'manage_amk_classes', true, admin_url( 'edit.php?post_type=amk_class_group' ) ),
			'resources'     => array( __( 'Resources', 'amk-platform' ), 'manage_woocommerce', true, admin_url( 'edit.php?post_type=product' ) ),
			'orders'        => array( __( 'Orders & payments', 'amk-platform' ), 'manage_woocommerce', true, admin_url( 'edit.php?post_type=shop_order' ) ),
			'messages'      => array( __( 'Messages', 'amk-platform' ), 'manage_amk_inbox', true, admin_url( 'edit.php?post_type=amk_enquiry' ) ),
			'announcements' => array( __( 'Announcements', 'amk-platform' ), 'manage_amk_students', true, '' ),
			'website'       => array( __( 'Website content', 'amk-platform' ), 'manage_amk_content', true, admin_url( 'edit.php?post_type=amk_faq' ) ),
			'settings'      => array( __( 'Settings', 'amk-platform' ), 'manage_amk_settings', true, admin_url( 'admin.php?page=amk-settings' ) ),
			'help'          => array( __( 'Help', 'amk-platform' ), 'read', true, admin_url( 'admin.php?page=amk-help' ) ),
		);
	}

	/**
	 * Is this request the Studio page?
	 *
	 * @return bool
	 */
	public static function is_request() {
		return (bool) get_query_var( self::QV );
	}

	/**
	 * Draw Studio (or send the visitor to log in).
	 */
	public static function maybe_render() {
		if ( ! self::is_request() ) {
			return;
		}
		nocache_headers();
		if ( ! headers_sent() ) {
			header( 'X-Frame-Options: SAMEORIGIN' );
			header( 'Referrer-Policy: same-origin' );
			header( 'X-Robots-Tag: noindex, nofollow' );
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::url() ) );
			exit;
		}
		if ( ! self::can_open() ) {
			status_header( 403 );
			wp_die( esc_html__( 'AMK Studio is for the people who run this website. Your account does not have access to it.', 'amk-platform' ) . ' <a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the website', 'amk-platform' ) . '</a>', esc_html__( 'AMK Studio', 'amk-platform' ), array( 'response' => 403 ) );
		}
		self::render();
		exit;
	}

	/**
	 * Data the app starts with.
	 *
	 * @return array
	 */
	public static function boot() {
		$user  = wp_get_current_user();
		$name  = trim( $user->first_name ) ? trim( $user->first_name ) : $user->display_name;
		$parts = preg_split( '/\s+/', trim( $user->display_name ) );
		$init  = strtoupper( mb_substr( (string) $parts[0], 0, 1 ) . ( count( $parts ) > 1 ? mb_substr( (string) end( $parts ), 0, 1 ) : '' ) );
		$nav   = array();
		foreach ( self::sections() as $key => $s ) {
			if ( 'read' !== $s[1] && ! current_user_can( $s[1] ) ) {
				continue;
			}
			if ( in_array( $key, array( 'resources', 'orders' ), true ) && ! class_exists( 'WooCommerce' ) ) {
				continue;
			}
			$nav[] = array(
				'key'     => $key,
				'label'   => $s[0],
				'built'   => $s[2],
				'classic' => $s[3] ? esc_url_raw( $s[3] ) : '',
			);
		}
		$caps = array();
		foreach ( AMK_Caps::cap_names() as $cap ) {
			$caps[ str_replace( 'manage_amk_', '', $cap ) ] = current_user_can( $cap );
		}
		return array(
			'rest'      => esc_url_raw( rest_url( 'amk/v1/' ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'version'   => AMK_VERSION,
			'site'      => array(
				'name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'url'  => esc_url_raw( home_url( '/' ) ),
			),
			'user'      => array(
				'name'     => $name,
				'initials' => $init ? $init : 'A',
				'admin'    => current_user_can( 'manage_options' ),
				'photo'    => AMK_Studio_Settings::photo_url( $user->ID ),
				'tourDone' => AMK_Studio_Settings::tour_done(),
			),
			'caps'      => $caps,
			'nav'       => $nav,
			'wpAdmin'   => current_user_can( 'manage_options' ) ? esc_url_raw( admin_url() ) : '',
			'logout'    => esc_url_raw( wp_logout_url( home_url( '/' ) ) ),
			'today'     => wp_date( 'l j F' ),
			'hour'      => (int) wp_date( 'G' ),
			'providers' => AMK_Video::providers(),
			'subjects'  => AMK_CPTs::options( 'subject' ),
			'access'    => AMK_Access::lesson_access_options(),
			'loginOptions' => AMK_Access::course_login_options(),
			'rules'     => AMK_Watch::rules(),
			'maxUpload' => 50,
		);
	}

	/**
	 * The HTML shell.
	 */
	public static function render() {
		$base = AMK_URL . 'assets/studio/';
		$ver  = AMK_VERSION;
		$map  = array();
		foreach ( array( 'app', 'ui', 'api', 'home', 'courses', 'students', 'classes', 'messages', 'announcements', 'resources', 'orders', 'website', 'settings', 'tour', 'help' ) as $m ) {
			$map[ $base . $m . '.js' ] = $base . $m . '.js?ver=' . $ver;
		}
		$map[ AMK_URL . 'assets/vendor/preact/standalone.module.js' ] = AMK_URL . 'assets/vendor/preact/standalone.module.js?ver=' . $ver;
		$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES;
		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( __( 'AMK Studio', 'amk-platform' ) . ' · ' . get_bloginfo( 'name' ) ); ?></title>
		<?php if ( amk_setting_on( 'google_fonts' ) ) : ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&amp;family=Inter:wght@400;500;600;700&amp;display=swap"><?php // phpcs:ignore WordPress.WP.EnqueuedResources ?>
		<?php endif; ?>
<link rel="stylesheet" href="<?php echo esc_url( $base . 'studio.css?ver=' . $ver ); ?>"><?php // phpcs:ignore WordPress.WP.EnqueuedResources ?>
<script type="importmap"><?php echo wp_json_encode( array( 'imports' => $map ), $flags ); ?></script>
</head>
<body class="amk-studio-body">
<a class="st-skip" href="#st-main"><?php esc_html_e( 'Skip to content', 'amk-platform' ); ?></a>
<div id="amk-studio"><p class="st-loading"><?php esc_html_e( 'Opening AMK Studio…', 'amk-platform' ); ?></p></div>
<noscript><p class="st-loading"><?php esc_html_e( 'AMK Studio needs JavaScript. Please switch it on in your browser.', 'amk-platform' ); ?></p></noscript>
<script>window.AMK_STUDIO = <?php echo wp_json_encode( self::boot(), $flags ); ?>;</script>
<script type="module" src="<?php echo esc_url( $base . 'app.js?ver=' . $ver ); ?>"></script><?php // phpcs:ignore WordPress.WP.EnqueuedResources ?>
</body>
</html>
		<?php
	}

	/**
	 * Wp-admin screens Studio replaces for Site Managers in this version.
	 *
	 * @param string $pagenow Current admin file.
	 * @param array  $get     Query.
	 * @return string Studio screen ('' = stay in wp-admin).
	 */
	public static function replaced_screen( $pagenow, $get ) {
		$page = isset( $get['page'] ) ? (string) $get['page'] : '';
		$pt   = isset( $get['post_type'] ) ? (string) $get['post_type'] : '';
		if ( 'admin.php' === $pagenow && 'amk' === $page && ! empty( $get['amk_blocked'] ) ) {
			return 'blocked';
		}
		if ( 'index.php' === $pagenow || ( 'admin.php' === $pagenow && 'amk' === $page ) ) {
			return 'home';
		}
		if ( in_array( $pagenow, array( 'edit.php', 'post-new.php' ), true ) && in_array( $pt, array( 'amk_course', 'amk_lesson' ), true ) ) {
			return 'courses';
		}
		if ( 'admin.php' === $pagenow && 'amk-video-links' === $page ) {
			return 'courses';
		}
		if ( 'admin.php' === $pagenow && 'amk-students' === $page ) {
			$sid = isset( $get['student'] ) ? absint( $get['student'] ) : 0;
			return $sid ? 'students/' . $sid : 'students';
		}
		if ( 'admin.php' === $pagenow && 'amk-folders' === $page ) {
			$sid = isset( $get['student'] ) ? absint( $get['student'] ) : 0;
			return $sid ? 'students/' . $sid . '/folder' : 'students/filter/review';
		}
		if ( in_array( $pagenow, array( 'edit.php', 'admin.php' ), true ) && 'amk-timetable' === $page ) {
			return 'classes/timetable';
		}
		if ( in_array( $pagenow, array( 'edit.php', 'post-new.php' ), true ) && 'amk_class_group' === $pt ) {
			return 'classes';
		}
		if ( in_array( $pagenow, array( 'edit.php', 'post-new.php' ), true ) && 'amk_masterclass' === $pt ) {
			return 'classes/masterclasses';
		}
		if ( class_exists( 'WooCommerce' ) ) {
			if ( 'edit.php' === $pagenow && 'product' === $pt ) {
				return 'resources';
			}
			if ( 'post-new.php' === $pagenow && 'product' === $pt ) {
				return 'resources/new';
			}
			if ( in_array( $pagenow, array( 'edit.php', 'post-new.php' ), true ) && 'shop_coupon' === $pt ) {
				return 'orders/coupons';
			}
			if ( 'edit.php' === $pagenow && 'shop_order' === $pt ) {
				return 'orders';
			}
			if ( 'admin.php' === $pagenow && 'wc-orders' === $page ) {
				$oid = isset( $get['id'] ) ? absint( $get['id'] ) : 0;
				if ( isset( $get['action'] ) && 'edit' === $get['action'] && $oid ) {
					return 'orders/' . $oid;
				}
				return isset( $get['action'] ) && 'new' === $get['action'] ? '' : 'orders';
			}
		}
		if ( 'edit.php' === $pagenow && 'amk_enquiry' === $pt ) {
			return 'messages';
		}
		if ( in_array( $pagenow, array( 'edit.php', 'post-new.php' ), true ) && 'amk_faq' === $pt ) {
			return 'website/faqs';
		}
		if ( 'admin.php' === $pagenow && 'amk-legal' === $page ) {
			$doc = isset( $get['doc'] ) ? sanitize_key( $get['doc'] ) : '';
			return in_array( $doc, array( 'terms', 'privacy', 'cookies' ), true ) ? 'website/legal/' . $doc : 'website/legal';
		}
		if ( 'edit.php' === $pagenow && 'amk_subscriber' === $pt ) {
			return 'messages/subscribers';
		}
		if ( 'edit.php' === $pagenow && 'amk_testimonial' === $pt && isset( $get['post_status'] ) && 'pending' === $get['post_status'] ) {
			return 'messages/reviews';
		}
		if ( 'post.php' === $pagenow && isset( $get['post'] ) && ( ! isset( $get['action'] ) || 'edit' === $get['action'] ) ) {
			$id = absint( $get['post'] );
			$pt = get_post_type( $id );
			if ( 'amk_course' === $pt ) {
				return 'courses/' . $id;
			}
			if ( 'amk_lesson' === $pt ) {
				$course = (int) get_post_meta( $id, '_amk_course_id', true );
				return $course ? 'courses/' . $course . '/lesson/' . $id : 'courses';
			}
			if ( 'amk_enquiry' === $pt ) {
				return 'messages/enquiries/' . $id;
			}
			if ( 'amk_faq' === $pt ) {
				return 'website/faqs';
			}
			if ( 'amk_class_group' === $pt ) {
				return 'classes/groups/' . $id;
			}
			if ( 'amk_masterclass' === $pt ) {
				return 'classes/masterclasses/' . $id;
			}
			if ( 'shop_order' === $pt ) {
				return 'orders/' . $id;
			}
			if ( 'shop_coupon' === $pt ) {
				return 'orders/coupons';
			}
			if ( 'product' === $pt && function_exists( 'wc_get_product' ) ) {
				$p  = wc_get_product( $id );
				$mc = $p ? (int) $p->get_meta( '_amk_masterclass_id' ) : 0;
				if ( $mc ) {
					return 'classes/masterclasses/' . $mc;
				}
				if ( $p && ( 'yes' === $p->get_meta( '_wps_sfw_product' ) || 'yes' === $p->get_meta( '_amk_grants_access' ) ) ) {
					return 'orders/plans';
				}
				if ( AMK_Studio_Shop::is_resource( $p ) ) {
					return 'resources/' . $id;
				}
			}
		}
		return '';
	}

	/**
	 * Site Managers: the screens Studio has taken over open in Studio.
	 */
	public static function redirect_site_manager() {
		if ( ! AMK_Caps::is_site_manager() || wp_doing_ajax() || ( defined( 'DOING_CRON' ) && DOING_CRON ) || 'GET' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			return;
		}
		global $pagenow;
		$screen = self::replaced_screen( (string) $pagenow, wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === $screen ) {
			return;
		}
		wp_safe_redirect( 'home' === $screen ? self::url() : self::url( $screen ) );
		exit;
	}

	/**
	 * "AMK Studio" in the toolbar for everyone who can open it.
	 *
	 * @param WP_Admin_Bar $bar Bar.
	 */
	public static function admin_bar( $bar ) {
		if ( ! self::can_open() ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'amk-studio',
				'title' => esc_html__( 'AMK Studio', 'amk-platform' ),
				'href'  => self::url(),
			)
		);
	}

	/**
	 * After logging in through wp-login.php, Site Managers land in Studio.
	 *
	 * @param string           $to        Redirect.
	 * @param string           $requested Requested.
	 * @param WP_User|WP_Error $user      User.
	 * @return string
	 */
	public static function login_redirect( $to, $requested, $user ) {
		if ( $user instanceof WP_User && AMK_Caps::is_site_manager( $user ) ) {
			$req = (string) $requested;
			if ( '' === $req || 0 === strpos( $req, admin_url() ) ) {
				return self::url();
			}
		}
		return $to;
	}
}
