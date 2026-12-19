<?php
/**
 * Log in / register using WordPress auth: nonces, wp_signon, rate limit,
 * under-18 parent consent, parent auto-link, styled password reset.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Auth.
 */
class AMK_Auth {

	const MAX_FAILS   = 5;
	const FAIL_WINDOW = 900;

	/**
	 * Consent wording stored with each student registration.
	 *
	 * @return string
	 */
	public static function consent_wording() {
		return __( 'I confirm that my parent or guardian knows I am creating this account and agrees to it. Their email address is given above so they can be kept informed.', 'amk-platform' );
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		foreach ( array( 'admin_post_nopriv_amk_login', 'admin_post_amk_login', 'wp_ajax_nopriv_amk_login', 'wp_ajax_amk_login' ) as $h ) {
			add_action( $h, array( __CLASS__, 'handle_login' ) );
		}
		foreach ( array( 'admin_post_nopriv_amk_register', 'admin_post_amk_register', 'wp_ajax_nopriv_amk_register', 'wp_ajax_amk_register' ) as $h ) {
			add_action( $h, array( __CLASS__, 'handle_register' ) );
		}
		add_action( 'wp_ajax_nopriv_amk_auth_nonce', array( __CLASS__, 'ajax_nonce' ) );
		add_action( 'wp_ajax_amk_auth_nonce', array( __CLASS__, 'ajax_nonce' ) );
		add_action( 'login_enqueue_scripts', array( __CLASS__, 'login_styles' ) );
		add_filter( 'login_headerurl', array( __CLASS__, 'login_logo_url' ) );
		add_filter( 'login_headertext', array( __CLASS__, 'login_logo_text' ) );
		add_filter( 'logout_redirect', array( __CLASS__, 'logout_redirect' ), 10, 3 );
		add_filter( 'lostpassword_redirect', array( __CLASS__, 'after_lostpassword' ) );
		add_action( 'after_password_reset', array( __CLASS__, 'after_reset' ) );
		add_filter( 'wp_authenticate_user', array( __CLASS__, 'core_login_lockout' ), 30, 2 );
		add_action( 'wp_login_failed', array( __CLASS__, 'count_failure' ), 10, 2 );
		add_action( 'wp_login', array( __CLASS__, 'clear_failures' ), 5, 2 );
	}

	/**
	 * One lock bucket per account, whether the person typed the username or the email.
	 *
	 * @param string $login Username or email as typed.
	 * @return string
	 */
	public static function lock_key( $login ) {
		$login = trim( (string) $login );
		$user  = is_email( $login ) ? get_user_by( 'email', $login ) : get_user_by( 'login', $login );
		return $user ? $user->user_login : strtolower( $login );
	}

	/**
	 * Is this login (or this IP address) locked after too many failures?
	 *
	 * @param string $login Username or email.
	 * @return bool
	 */
	public static function is_locked( $login ) {
		return ! AMK_Security::rate_ok( 'login', self::MAX_FAILS, self::FAIL_WINDOW, self::lock_key( $login ), false )
			|| ! AMK_Security::rate_ok( 'login_ip', self::MAX_FAILS * 4, self::FAIL_WINDOW, '', false );
	}

	/**
	 * Count every failed log in: our form and wp-login.php both end here.
	 *
	 * @param string $login Username or email as typed.
	 */
	public static function count_failure( $login, $error = null ) {
		if ( is_wp_error( $error ) && 'amk_feature_off' === $error->get_error_code() ) {
			return;
		}
		AMK_Security::rate_hit( 'login', self::FAIL_WINDOW, self::lock_key( $login ) );
		AMK_Security::rate_hit( 'login_ip', self::FAIL_WINDOW );
	}

	/**
	 * A successful log in clears that account's failures.
	 *
	 * @param string  $login Login.
	 * @param WP_User $user  User.
	 */
	public static function clear_failures( $login, $user ) {
		AMK_Security::rate_clear( 'login', $user->user_login );
	}

	/**
	 * Fresh nonces for cached pages.
	 */
	public static function ajax_nonce() {
		nocache_headers();
		wp_send_json_success(
			array(
				'login'    => wp_create_nonce( 'amk_login' ),
				'register' => wp_create_nonce( 'amk_register' ),
			)
		);
	}

	/**
	 * Respond JSON or redirect.
	 *
	 * @param array  $result Result.
	 * @param string $tab    login|signup.
	 */
	private static function respond( $result, $tab ) {
		if ( wp_doing_ajax() ) {
			$result['ok'] ? wp_send_json_success( $result ) : wp_send_json_error( $result, 200 );
		}
		if ( $result['ok'] ) {
			wp_safe_redirect( $result['redirect'] );
			exit;
		}
		$back = wp_get_referer();
		$back = $back ? $back : amk_page_url( 'login' );
		$back = remove_query_arg( array( 'amk_auth', 'tab' ), preg_replace( '/#.*$/', '', $back ) );
		wp_safe_redirect( add_query_arg( array( 'amk_auth' => $result['code'], 'tab' => $tab ), $back ) . '#amk-auth' );
		exit;
	}

	/**
	 * Error messages.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function message( $code ) {
		$map = array(
			'bad_login' => __( 'The email/username or password is incorrect. Please try again.', 'amk-platform' ),
			'locked'    => __( 'Too many failed attempts. For your security please wait 15 minutes, or reset your password.', 'amk-platform' ),
			'nonce'     => __( 'Your session timed out. Please try again.', 'amk-platform' ),
			'invalid'   => __( 'Please check the highlighted fields.', 'amk-platform' ),
			'exists'    => __( 'We couldn\'t create an account with this email. If you already have an account, log in or reset your password.', 'amk-platform' ),
			'rate'      => __( 'Too many sign-ups from this connection. Please try again later.', 'amk-platform' ),
			'failed'    => __( 'Sorry, the account could not be created. Please try again or contact us.', 'amk-platform' ),
			'join'      => __( 'Create a free account (or log in) first — then you can complete your student membership.', 'amk-platform' ),
		);
		return isset( $map[ $code ] ) ? $map[ $code ] : '';
	}

	/**
	 * Safe redirect target after login.
	 *
	 * @param string  $requested Requested URL.
	 * @param WP_User $user      User.
	 * @return string
	 */
	public static function redirect_for( $requested, $user ) {
		$requested = $requested ? wp_validate_redirect( esc_url_raw( $requested ), '' ) : '';
		if ( $requested && false === strpos( $requested, 'wp-login.php' ) ) {
			return $requested;
		}
		if ( $user && AMK_Caps::is_site_manager( $user ) ) {
			return AMK_Studio::url();
		}
		if ( $user && AMK_Caps::is_staff( $user->ID ) ) {
			return admin_url( 'admin.php?page=amk' );
		}
		return amk_page_url( 'dashboard' );
	}

	/**
	 * Login.
	 */
	public static function handle_login() {
		$d     = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- verified below.
		$login = isset( $d['log'] ) ? sanitize_user( $d['log'] ) : '';
		if ( ! isset( $d['amk_nonce'] ) || ! wp_verify_nonce( $d['amk_nonce'], 'amk_login' ) ) {
			self::respond( array( 'ok' => false, 'code' => 'nonce', 'message' => self::message( 'nonce' ) ), 'login' );
		}
		if ( self::is_locked( $login ) ) {
			self::respond( array( 'ok' => false, 'code' => 'locked', 'message' => self::message( 'locked' ) ), 'login' );
		}
		$user = wp_signon(
			array(
				'user_login'    => $login,
				'user_password' => isset( $d['pwd'] ) ? (string) $d['pwd'] : '',
				'remember'      => ! empty( $d['remember'] ),
			),
			is_ssl()
		);
		if ( is_wp_error( $user ) && 'amk_feature_off' === $user->get_error_code() ) {
			AMK_Features::deny( 'login', amk_page_url( 'login' ) );
		}
		if ( is_wp_error( $user ) ) {
			// wp_signon() fires wp_login_failed, which counts the failure (count_failure).
			self::respond( array( 'ok' => false, 'code' => 'bad_login', 'message' => self::message( 'bad_login' ) ), 'login' );
		}
		wp_set_current_user( $user->ID );
		self::respond(
			array(
				'ok'       => true,
				'code'     => 'logged_in',
				'redirect' => self::redirect_for( isset( $d['redirect_to'] ) ? $d['redirect_to'] : '', $user ),
			),
			'login'
		);
	}

	/**
	 * Also lock wp-login.php after too many failures (same buckets).
	 *
	 * @param WP_User|WP_Error $user     User.
	 * @param string           $password Password.
	 * @return WP_User|WP_Error
	 */
	public static function core_login_lockout( $user, $password ) {
		if ( $user instanceof WP_User && self::is_locked( $user->user_login ) ) {
			return new WP_Error( 'amk_locked', self::message( 'locked' ) );
		}
		return $user;
	}

	/**
	 * Validate + create an account.
	 *
	 * @param array $d Data.
	 * @return array
	 */
	public static function register( $d ) {
		$f      = array(
			'name'         => isset( $d['name'] ) ? sanitize_text_field( $d['name'] ) : '',
			'email'        => isset( $d['email'] ) ? sanitize_email( $d['email'] ) : '',
			'password'     => isset( $d['password'] ) ? (string) $d['password'] : '',
			'type'         => ( isset( $d['account_type'] ) && 'parent' === $d['account_type'] ) ? 'parent' : 'student',
			'year'         => isset( $d['year'] ) ? sanitize_text_field( $d['year'] ) : '',
			'parent_email' => isset( $d['parent_email'] ) ? sanitize_email( $d['parent_email'] ) : '',
			'consent'      => ! empty( $d['parent_consent'] ),
			'terms'        => ! empty( $d['terms'] ),
		);
		$errors = array();
		if ( '' === $f['name'] || mb_strlen( $f['name'] ) > 80 ) {
			$errors['name'] = __( 'Please enter your full name.', 'amk-platform' );
		}
		if ( ! is_email( $f['email'] ) ) {
			$errors['email'] = __( 'Please enter a valid email address.', 'amk-platform' );
		}
		if ( strlen( $f['password'] ) < 8 ) {
			$errors['password'] = __( 'Please choose a password with at least 8 characters.', 'amk-platform' );
		}
		if ( 'student' === $f['type'] ) {
			if ( ! in_array( $f['year'], array( 'Year 10', 'Year 11', 'Other' ), true ) ) {
				$errors['year'] = __( 'Please choose your year group.', 'amk-platform' );
			}
			if ( ! is_email( $f['parent_email'] ) ) {
				$errors['parent_email'] = __( 'Please enter your parent or guardian\'s email address.', 'amk-platform' );
			} elseif ( strtolower( $f['parent_email'] ) === strtolower( $f['email'] ) ) {
				$errors['parent_email'] = __( 'Please use your parent or guardian\'s own email address, not yours.', 'amk-platform' );
			}
			if ( ! $f['consent'] ) {
				$errors['parent_consent'] = __( 'Please confirm that your parent or guardian agrees.', 'amk-platform' );
			}
		}
		if ( ! $f['terms'] ) {
			$errors['terms'] = __( 'Please agree to the terms & conditions and privacy policy.', 'amk-platform' );
		}
		if ( $errors ) {
			return array( 'ok' => false, 'code' => 'invalid', 'errors' => $errors, 'message' => self::message( 'invalid' ) );
		}
		if ( email_exists( $f['email'] ) ) {
			return array( 'ok' => false, 'code' => 'exists', 'errors' => array( 'email' => self::message( 'exists' ) ), 'message' => self::message( 'exists' ) );
		}
		if ( ! AMK_Security::rate_ok( 'register', 5, HOUR_IN_SECONDS ) ) {
			return array( 'ok' => false, 'code' => 'rate', 'message' => self::message( 'rate' ) );
		}
		$base     = sanitize_user( strtolower( strstr( $f['email'], '@', true ) ), true );
		$base     = $base ? $base : 'student';
		$username = $base;
		$i        = 1;
		while ( username_exists( $username ) ) {
			$username = $base . ( ++$i );
		}
		$parts = preg_split( '/\s+/', $f['name'], 2 );
		$uid   = wp_insert_user(
			array(
				'user_login'   => $username,
				'user_email'   => $f['email'],
				'user_pass'    => $f['password'],
				'display_name' => $f['name'],
				'first_name'   => $parts[0],
				'last_name'    => isset( $parts[1] ) ? $parts[1] : '',
				'role'         => 'parent' === $f['type'] ? 'amk_parent' : 'amk_free',
			)
		);
		if ( is_wp_error( $uid ) ) {
			return array( 'ok' => false, 'code' => 'failed', 'message' => self::message( 'failed' ) );
		}
		update_user_meta( $uid, 'amk_account_type', $f['type'] );
		update_user_meta( $uid, 'show_admin_bar_front', 'false' );
		if ( 'student' === $f['type'] ) {
			update_user_meta( $uid, 'amk_year', $f['year'] );
			update_user_meta( $uid, 'amk_parent_email', strtolower( $f['parent_email'] ) );
			update_user_meta(
				$uid,
				'amk_parent_consent',
				array(
					'wording' => self::consent_wording(),
					'date'    => gmdate( 'c' ),
					'ip_hash' => amk_ip_hash(),
				)
			);
			// Link to an existing parent account with that email.
			$parent = get_user_by( 'email', $f['parent_email'] );
			if ( $parent && in_array( 'amk_parent', (array) $parent->roles, true ) ) {
				AMK_Access::link_parent( $parent->ID, $uid );
			}
			if ( amk_setting_on( 'notify_parent_consent' ) ) {
				self::email_parent( $uid, $f );
			}
		} else {
			// Parent: link every student who named this email.
			$kids = get_users(
				array(
					'meta_key'   => 'amk_parent_email', // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_value' => strtolower( $f['email'] ), // phpcs:ignore WordPress.DB.SlowDBQuery
					'fields'     => 'ID',
				)
			);
			foreach ( $kids as $kid ) {
				AMK_Access::link_parent( $uid, (int) $kid );
			}
		}
		do_action( 'amk_registered', $uid, $f['type'] );
		return array( 'ok' => true, 'code' => 'registered', 'user_id' => (int) $uid );
	}

	/**
	 * Parent/guardian confirmation email.
	 *
	 * @param int   $uid Student id.
	 * @param array $f   Fields.
	 */
	private static function email_parent( $uid, $f ) {
		$biz  = amk_setting( 'business_name' );
		$body = '<p>' . esc_html__( 'Hello,', 'amk-platform' ) . '</p>'
			/* translators: 1 student name 2 business */
			. '<p>' . esc_html( sprintf( __( '%1$s has created a free student account on the %2$s website and gave your email address as their parent or guardian.', 'amk-platform' ), $f['name'], $biz ) ) . '</p>'
			. '<p>' . esc_html__( 'The account gives access to free courses and resources, and a private folder for their work that only they, you (if you create a parent account with this email) and the tutor can see.', 'amk-platform' ) . '</p>'
			. AMK_Emails::table(
				array(
					__( 'Student', 'amk-platform' )    => $f['name'],
					__( 'Email', 'amk-platform' )      => $f['email'],
					__( 'Year group', 'amk-platform' ) => $f['year'],
				)
			)
			. '<p>' . esc_html__( 'You can create your own parent account with this email address to follow their progress.', 'amk-platform' ) . '</p>'
			. AMK_Emails::button( add_query_arg( 'tab', 'signup', amk_page_url( 'login' ) ), __( 'Create a parent account', 'amk-platform' ) )
			/* translators: %s contact */
			. '<p>' . esc_html( sprintf( __( 'If you did not agree to this, please reply to this email or contact us (%s) and we will close the account.', 'amk-platform' ), AMK_Forms::fallback_contact() ) ) . '</p>';
		/* translators: %s business name */
		$res = AMK_Emails::send( $f['parent_email'], sprintf( __( 'Your child created an account with %s', 'amk-platform' ), $biz ), $body, array( 'reply_to' => amk_setting( 'email' ) ) );
		update_user_meta( $uid, 'amk_parent_notified', $res['ok'] ? gmdate( 'c' ) : 'failed: ' . $res['error'] );
	}

	/**
	 * Register handler.
	 */
	public static function handle_register() {
		AMK_Features::guard( 'signup', amk_page_url( 'login' ) );
		$d = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- verified below.
		if ( ! isset( $d['amk_nonce'] ) || ! wp_verify_nonce( $d['amk_nonce'], 'amk_register' ) ) {
			self::respond( array( 'ok' => false, 'code' => 'nonce', 'message' => self::message( 'nonce' ) ), 'signup' );
		}
		if ( ! empty( $d[ AMK_Security::HONEYPOT ] ) ) {
			self::respond( array( 'ok' => false, 'code' => 'failed', 'message' => self::message( 'failed' ) ), 'signup' );
		}
		$res = self::register( $d );
		if ( ! $res['ok'] ) {
			self::respond( $res, 'signup' );
		}
		wp_set_current_user( $res['user_id'] );
		wp_set_auth_cookie( $res['user_id'], true, is_ssl() );
		$res['redirect'] = self::redirect_for( isset( $d['redirect_to'] ) ? $d['redirect_to'] : '', get_userdata( $res['user_id'] ) );
		self::respond( $res, 'signup' );
	}

	/**
	 * Style wp-login.php (password reset) to match.
	 */
	public static function login_styles() {
		wp_enqueue_style( 'amk-login', AMK_URL . 'assets/css/wp-login.css', array(), AMK_VERSION );
	}

	/**
	 * Logo link.
	 *
	 * @return string
	 */
	public static function login_logo_url() {
		return home_url( '/' );
	}

	/**
	 * Logo text.
	 *
	 * @return string
	 */
	public static function login_logo_text() {
		return amk_setting( 'business_name' );
	}

	/**
	 * After logout go home.
	 *
	 * @param string  $to        Redirect.
	 * @param string  $requested Requested.
	 * @param WP_User $user      User.
	 * @return string
	 */
	public static function logout_redirect( $to, $requested, $user ) {
		if ( $user && AMK_Access::is_member( $user ) ) {
			return home_url( '/' );
		}
		return $to;
	}

	/**
	 * After "lost password" form: back to our login page.
	 *
	 * @param string $to Redirect.
	 * @return string
	 */
	public static function after_lostpassword( $to ) {
		return add_query_arg( 'amk_auth', 'reset_sent', amk_page_url( 'login' ) );
	}

	/**
	 * After the new password is set: clear lockouts.
	 *
	 * @param WP_User $user User.
	 */
	public static function after_reset( $user ) {
		AMK_Security::rate_clear( 'login', $user->user_login );
		AMK_Security::rate_clear( 'login', $user->user_email );
	}
}
