<?php
/**
 * The student account inside AMK Hub: membership, orders and receipts, resources,
 * account settings and help. WooCommerce's "My account" page redirects here; its
 * endpoints that emails, gateways and the payment-method flows rely on keep working.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hub account sections.
 */
class AMK_Account {

	/**
	 * Hub sections (query arg ?view=).
	 */
	const VIEWS = array( 'overview', 'courses', 'progress', 'folder', 'resources', 'membership', 'orders', 'account', 'help' );

	/**
	 * WooCommerce endpoints that stay on the WooCommerce page (they do work there).
	 */
	const KEEP = array( 'lost-password', 'customer-logout', 'add-payment-method', 'delete-payment-method', 'set-default-payment-method', 'wps-add-payment-method' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'redirect_my_account' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_receipt' ), 2 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_confirm_email' ), 3 );
		add_action( 'admin_post_amk_account', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_amk_account', array( __CLASS__, 'handle' ) );
		add_filter( 'woocommerce_get_view_order_url', array( __CLASS__, 'view_order_url' ), 20, 2 );
		add_action( 'wp_loaded', array( __CLASS__, 'trim_woo_account' ), 20 );
	}

	/**
	 * Hub URL of a section.
	 *
	 * @param string $view Section.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function url( $view = 'overview', $args = array() ) {
		if ( 'overview' !== $view ) {
			$args = array_merge( array( 'view' => $view ), $args );
		}
		return amk_page_url( 'dashboard', '', $args );
	}

	/**
	 * Current section.
	 *
	 * @return string
	 */
	public static function current_view() {
		$v = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification
		return in_array( $v, self::VIEWS, true ) ? $v : 'overview';
	}

	/* ---------------------------------------------------------------------
	 * WooCommerce "My account" → Hub
	 * ------------------------------------------------------------------- */

	/**
	 * Where a My account endpoint goes in the Hub ('' = stays on WooCommerce).
	 *
	 * @param string $endpoint Endpoint ('' for the account dashboard).
	 * @param string $value    Endpoint value (e.g. order id).
	 * @return string
	 */
	public static function map_endpoint( $endpoint, $value = '' ) {
		$keep = (array) apply_filters( 'amk_account_keep_endpoints', self::KEEP );
		if ( in_array( $endpoint, $keep, true ) ) {
			return '';
		}
		switch ( $endpoint ) {
			case 'orders':
				return self::url( 'orders' );
			case 'view-order':
				return self::url( 'orders', absint( $value ) ? array( 'order' => absint( $value ) ) : array() );
			case 'downloads':
				return self::url( 'resources' );
			case 'edit-account':
			case 'edit-address':
				return self::url( 'account' ) . '#amk-acc-details';
			case 'payment-methods':
				return self::url( 'account' ) . '#amk-acc-cards';
			case 'wps_subscriptions':
			case 'show-subscription':
			case 'subscriptions':
			case 'view-subscription':
				return self::url( 'membership' );
		}
		return self::url( 'overview' );
	}

	/**
	 * Send /my-account/ and its endpoints to the matching Hub section.
	 */
	public static function redirect_my_account() {
		if ( ! function_exists( 'is_account_page' ) || ! is_account_page() || is_admin() || wp_doing_ajax() ) {
			return;
		}
		if ( ! empty( $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- WooCommerce's own form handlers run on this page.
			return;
		}
		$endpoint = WC()->query->get_current_endpoint();
		if ( ! $endpoint ) {
			// WP Swings adds its endpoints with add_rewrite_endpoint(), outside WooCommerce's list.
			global $wp;
			foreach ( array( 'show-subscription', 'wps_subscriptions', 'wps-add-payment-method', 'wps_memberships' ) as $ep ) {
				if ( isset( $wp->query_vars[ $ep ] ) ) {
					$endpoint = $ep;
					break;
				}
			}
		}
		$value = $endpoint ? get_query_var( $endpoint ) : '';
		$target   = self::map_endpoint( (string) $endpoint, (string) $value );
		if ( '' === $target ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			$target = add_query_arg( 'redirect_to', rawurlencode( $target ), amk_page_url( 'login' ) );
		}
		wp_safe_redirect( $target );
		exit;
	}

	/**
	 * The WooCommerce pages that stay (add a card, reset password) lose WooCommerce's
	 * account menu and get a way back to the Hub.
	 */
	public static function trim_woo_account() {
		remove_action( 'woocommerce_account_navigation', 'woocommerce_account_navigation' );
		add_action( 'woocommerce_account_content', array( __CLASS__, 'woo_back_link' ), 1 );
	}

	/**
	 * "Back to AMK Hub" above the WooCommerce page content.
	 */
	public static function woo_back_link() {
		if ( is_user_logged_in() ) {
			echo '<p class="amk-acc-back"><a href="' . esc_url( self::url( 'account' ) . '#amk-acc-cards' ) . '">&larr; ' . esc_html__( 'Back to Account settings', 'amk-platform' ) . '</a></p>';
		}
	}

	/**
	 * Links to an order (emails, gateways) open the Hub order page.
	 *
	 * @param string   $url   URL.
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function view_order_url( $url, $order ) {
		return is_object( $order ) ? self::url( 'orders', array( 'order' => $order->get_id() ) ) : $url;
	}

	/* ---------------------------------------------------------------------
	 * Sidebar and header
	 * ------------------------------------------------------------------- */

	/**
	 * Sidebar links.
	 *
	 * @param string $view     Current section.
	 * @param string $base     Hub page URL.
	 * @param bool   $student  Student (or staff).
	 * @param int[]  $children Linked children.
	 * @param int    $child    Child whose folder is open.
	 * @return string
	 */
	public static function nav( $view, $base, $student, $children, $child ) {
		$link = function ( $key, $label, $icon, $href = '' ) use ( $view, $base, $child ) {
			$href   = $href ? $href : ( 'overview' === $key ? remove_query_arg( array( 'view', 'student', 'order' ), $base ) : add_query_arg( 'view', $key, remove_query_arg( array( 'student', 'order' ), $base ) ) );
			$active = $view === $key && ! ( 'folder' === $key && $child );
			return '<a href="' . esc_url( $href ) . '" data-amk-nav="' . esc_attr( $key ) . '"' . ( $active ? ' class="is-active" aria-current="page"' : '' ) . '>' . AMK_Icons::get( $icon, 18 ) . '<span>' . esc_html( $label ) . '</span></a>';
		};
		$html  = $link( 'overview', __( 'Dashboard', 'amk-platform' ), 'home' );
		$html .= $link( 'courses', __( 'My courses', 'amk-platform' ), 'video' );
		$html .= $link( 'progress', __( 'My progress', 'amk-platform' ), 'chart' );
		if ( $student || ! $children ) {
			$html .= $link( 'folder', __( 'My folder', 'amk-platform' ), 'folder', add_query_arg( 'view', 'folder', remove_query_arg( array( 'student', 'order' ), $base ) ) . '#amk-folder' );
		}
		foreach ( $children as $cid ) {
			$cu = get_userdata( $cid );
			if ( $cu ) {
				/* translators: %s child name */
				$html .= '<a href="' . esc_url( add_query_arg( array( 'view' => 'folder', 'student' => $cid ), $base ) ) . '"' . ( 'folder' === $view && $child === $cid ? ' class="is-active" aria-current="page"' : '' ) . '>' . AMK_Icons::get( 'folder', 18 ) . '<span>' . esc_html( sprintf( __( '%s\'s folder', 'amk-platform' ), $cu->first_name ? $cu->first_name : $cu->display_name ) ) . '</span></a>';
			}
		}
		$html .= $link( 'resources', __( 'My resources', 'amk-platform' ), 'download' );
		$html .= $link( 'membership', __( 'Membership', 'amk-platform' ), 'card' );
		$html .= $link( 'orders', __( 'Orders & receipts', 'amk-platform' ), 'basket' );
		$html .= $link( 'account', __( 'Account settings', 'amk-platform' ), 'user' );
		$html .= $link( 'help', __( 'Help', 'amk-platform' ), 'help' );
		$html .= '<a class="amk-dash__logout" href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">' . AMK_Icons::get( 'logout', 18 ) . '<span>' . esc_html__( 'Log out', 'amk-platform' ) . '</span></a>';
		return $html;
	}

	/**
	 * Kicker and title of a section.
	 *
	 * @param string $view Section.
	 * @return array [kicker, title]
	 */
	public static function heading( $view ) {
		$map = array(
			'courses'    => array( __( 'Your learning', 'amk-platform' ), __( 'My courses', 'amk-platform' ) ),
			'progress'   => array( __( 'How you are getting on', 'amk-platform' ), __( 'My progress', 'amk-platform' ) ),
			'resources'  => array( __( 'Download any time', 'amk-platform' ), __( 'My resources', 'amk-platform' ) ),
			'membership' => array( __( 'Your membership', 'amk-platform' ), __( 'Membership', 'amk-platform' ) ),
			'orders'     => array( __( 'Everything you have bought', 'amk-platform' ), __( 'Orders & receipts', 'amk-platform' ) ),
			'account'    => array( __( 'Keep your details up to date', 'amk-platform' ), __( 'Account settings', 'amk-platform' ) ),
			'help'       => array( __( 'We are here to help', 'amk-platform' ), __( 'Help', 'amk-platform' ) ),
		);
		return isset( $map[ $view ] ) ? $map[ $view ] : array( '', '' );
	}

	/**
	 * Header pill for members (null = use the Hub's usual badge).
	 *
	 * @param int $uid User.
	 * @return array|null [text, class]
	 */
	public static function member_pill( $uid ) {
		$a = AMK_Subscriptions::account( $uid );
		switch ( $a['state'] ) {
			case 'active':
				return array( __( 'Active member', 'amk-platform' ), 'amk-pill--member' );
			case 'ending':
				/* translators: %s date */
				return array( sprintf( __( 'Member until %s', 'amk-platform' ), self::date( $a['paid_until'] ) ), 'amk-pill--gold' );
			case 'failed':
				return array( __( 'Payment needed', 'amk-platform' ), 'amk-pill--alert' );
		}
		return null;
	}

	/**
	 * Messages shown at the top of every section (payment problem, WooCommerce notices, flash).
	 *
	 * @param int    $uid  User.
	 * @param string $view Section.
	 * @return string
	 */
	public static function top_notices( $uid, $view ) {
		$html = '';
		$a    = AMK_Subscriptions::account( $uid );
		if ( 'failed' === $a['state'] ) {
			$html .= '<div class="amk-acc-alert amk-acc-alert--error" role="alert" data-amk-failed-banner><div><strong>' . esc_html__( 'Your last membership payment did not go through', 'amk-platform' ) . '</strong><p>' . esc_html__( 'Please pay now to keep your courses, folder and live class documents. You can also change the card we charge.', 'amk-platform' ) . '</p></div><div class="amk-btn-row"><a class="amk-btn amk-btn--gold" href="' . esc_url( $a['pay_url'] ) . '">' . esc_html__( 'Pay now', 'amk-platform' ) . '</a>' . ( 'membership' !== $view ? '<a class="amk-btn amk-btn--outline-light" href="' . esc_url( self::url( 'membership' ) ) . '">' . esc_html__( 'See membership', 'amk-platform' ) . '</a>' : '' ) . '</div></div>';
		}
		if ( function_exists( 'wc_print_notices' ) && function_exists( 'WC' ) && WC()->session && wc_notice_count() > 0 ) {
			$html .= '<div class="amk-acc-woo">' . wc_print_notices( true ) . '</div>';
		}
		$flash = self::flash();
		if ( $flash && ! empty( $flash['msg'] ) ) {
			$err   = 'error' === $flash['type'];
			$html .= '<div class="amk-acc-alert amk-acc-alert--' . ( $err ? 'error' : 'ok' ) . '" role="' . ( $err ? 'alert' : 'status' ) . '" tabindex="-1" data-amk-flash>' . AMK_Icons::get( $err ? 'alert' : 'check', 20 ) . '<div><strong>' . esc_html( $flash['msg'] ) . '</strong>';
			if ( $err && ! empty( $flash['fields'] ) ) {
				$html .= '<ul class="amk-acc-alert__list">';
				foreach ( $flash['fields'] as $f => $m ) {
					$html .= '<li><a href="#amk-acc-' . esc_attr( $f ) . '">' . esc_html( $m ) . '</a></li>';
				}
				$html .= '</ul>';
			}
			$html .= '</div></div>';
		}
		return $html;
	}

	/**
	 * Render a section.
	 *
	 * @param string $view Section.
	 * @param int    $uid  User.
	 * @return string
	 */
	public static function section( $view, $uid ) {
		switch ( $view ) {
			case 'courses':
				return self::courses_view( $uid );
			case 'progress':
				return self::progress_view( $uid );
			case 'resources':
				return self::resources_view( $uid );
			case 'membership':
				return self::membership_view( $uid );
			case 'orders':
				$oid = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
				return $oid ? self::order_view( $uid, $oid ) : self::orders_view( $uid );
			case 'account':
				return self::account_view( $uid );
			case 'help':
				return self::help_view( $uid );
		}
		return '';
	}

	/* ---------------------------------------------------------------------
	 * Flash messages and field errors
	 * ------------------------------------------------------------------- */

	/**
	 * Field errors of the last action (kept for the whole render).
	 *
	 * @var array|null
	 */
	private static $flash = null;

	/**
	 * Read (once) the message left by the last action.
	 *
	 * @return array
	 */
	public static function flash() {
		if ( null === self::$flash ) {
			$uid         = get_current_user_id();
			$f           = $uid ? get_transient( 'amk_acc_flash_' . $uid ) : false;
			self::$flash = is_array( $f ) ? $f : array();
			if ( $f ) {
				delete_transient( 'amk_acc_flash_' . $uid );
			}
		}
		return self::$flash;
	}

	/**
	 * Leave a message for the next page.
	 *
	 * @param int    $uid    User.
	 * @param string $type   ok|error.
	 * @param string $msg    Message.
	 * @param array  $fields Field errors (name => message).
	 * @param array  $old    Values to put back in the form.
	 */
	public static function set_flash( $uid, $type, $msg, $fields = array(), $old = array() ) {
		set_transient(
			'amk_acc_flash_' . $uid,
			array(
				'type'   => $type,
				'msg'    => $msg,
				'fields' => $fields,
				'old'    => $old,
			),
			5 * MINUTE_IN_SECONDS
		);
	}

	/**
	 * Form field with its inline error.
	 *
	 * @param string $type  Input type (text, email, password, select).
	 * @param string $name  Name.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param array  $o     required, autocomplete, help, options, attrs.
	 * @return string
	 */
	public static function field( $type, $name, $label, $value = '', $o = array() ) {
		$o     = wp_parse_args( $o, array( 'required' => false, 'autocomplete' => '', 'help' => '', 'options' => array(), 'attrs' => '' ) );
		$flash = self::flash();
		$err   = isset( $flash['fields'][ $name ] ) ? $flash['fields'][ $name ] : '';
		if ( isset( $flash['old'][ $name ] ) && 'password' !== $type ) {
			$value = $flash['old'][ $name ];
		}
		$id    = 'amk-acc-' . $name;
		$desc  = $id . '-err' . ( $o['help'] ? ' ' . $id . '-help' : '' );
		$attrs = ( $o['required'] ? ' required aria-required="true"' : '' ) . ( $o['autocomplete'] ? ' autocomplete="' . esc_attr( $o['autocomplete'] ) . '"' : '' ) . ' aria-describedby="' . esc_attr( $desc ) . '"' . ( $err ? ' aria-invalid="true"' : '' ) . $o['attrs'];
		$html  = '<div class="amk-field amk-field--' . esc_attr( $type ) . ( $err ? ' has-error' : '' ) . '"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		if ( 'select' === $type ) {
			$html .= '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . $attrs . '>';
			foreach ( $o['options'] as $k => $l ) {
				$html .= '<option value="' . esc_attr( $k ) . '"' . selected( (string) $value, (string) $k, false ) . '>' . esc_html( $l ) . '</option>';
			}
			$html .= '</select>';
		} else {
			$html .= '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( 'password' === $type ? '' : $value ) . '"' . $attrs . '>';
		}
		if ( $o['help'] ) {
			$html .= '<span class="amk-field__help" id="' . esc_attr( $id ) . '-help">' . esc_html( $o['help'] ) . '</span>';
		}
		return $html . '<span class="amk-field__error" id="' . esc_attr( $id ) . '-err" data-amk-error="' . esc_attr( $name ) . '">' . esc_html( $err ) . '</span></div>';
	}

	/**
	 * Opening of an action form.
	 *
	 * @param string $do    Action.
	 * @param string $class Extra class.
	 * @return string
	 */
	private static function form_open( $do, $class = '' ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="amk-acc-form' . ( $class ? ' ' . esc_attr( $class ) : '' ) . '" data-amk-acc-form="' . esc_attr( $do ) . '" novalidate>'
			. '<input type="hidden" name="action" value="amk_account"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">'
			. wp_nonce_field( 'amk_account_' . $do, '_amk_nonce', false, false );
	}

	/**
	 * Date in the site's style, e.g. "22 January 2027".
	 *
	 * @param int $ts Timestamp.
	 * @return string
	 */
	public static function date( $ts ) {
		return $ts ? wp_date( 'j F Y', (int) $ts ) : '—';
	}

	/* ---------------------------------------------------------------------
	 * My courses and My progress
	 * ------------------------------------------------------------------- */

	/**
	 * Every course the user can open, with progress.
	 *
	 * @param int $uid User.
	 * @return string
	 */
	private static function courses_view( $uid ) {
		$started = AMK_LMS::started_courses( $uid );
		$open    = array();
		$locked  = 0;
		foreach ( AMK_LMS::courses() as $c ) {
			if ( amk_user_has_access( $uid, $c->ID ) ) {
				$open[ $c->ID ] = $c;
			} else {
				++$locked;
			}
		}
		// Started courses first.
		$list = array();
		foreach ( $started as $cid ) {
			if ( isset( $open[ $cid ] ) ) {
				$list[] = $open[ $cid ];
				unset( $open[ $cid ] );
			}
		}
		$list = array_merge( $list, array_values( $open ) );
		if ( ! $list ) {
			return '<div class="amk-box"><strong>' . esc_html__( 'No courses yet', 'amk-platform' ) . '</strong><p>' . esc_html__( 'Free courses appear here as soon as they are published. Members can open every paid course too.', 'amk-platform' ) . '</p>' . AMK_UI::btn( __( 'Browse the course library', 'amk-platform' ), 'amk:page:courses', 'navy' ) . '</div>';
		}
		$html = '<div class="amk-grid amk-grid--dash">';
		foreach ( $list as $i => $c ) {
			$html .= AMK_Hub::dash_course_card( $uid, $c, $i );
		}
		$html .= '</div>';
		if ( $locked && ! AMK_Access::is_student( $uid ) ) {
			/* translators: %d number of courses */
			$html .= '<div class="amk-upgrade"><div><strong>' . esc_html( sprintf( _n( '%d more course is for members', '%d more courses are for members', $locked, 'amk-platform' ), $locked ) ) . '</strong><p>' . esc_html__( 'Become a member to open every paid course and lesson.', 'amk-platform' ) . '</p></div><div class="amk-btn-row">' . AMK_UI::btn( __( 'See membership', 'amk-platform' ), self::url( 'membership' ), 'navy' ) . '</div></div>';
		}
		return $html;
	}

	/**
	 * The student's own lesson table and attendance.
	 *
	 * @param int $uid User.
	 * @return string
	 */
	private static function progress_view( $uid ) {
		$att  = AMK_Attendance::summary( $uid, 5 );
		$html = '';
		if ( $att ) {
			$html .= '<div class="amk-acc-stats"><div class="amk-acc-stat"><span>' . esc_html__( 'Class attendance', 'amk-platform' ) . '</span><strong>' . (int) $att['percent'] . '%</strong><small>' . esc_html( $att['text'] ) . '</small></div></div>';
		}
		return $html . self::progress_tables( $uid, true );
	}

	/**
	 * One table per course: lesson, watched vs length, quiz, status, last watched.
	 * The numbers are AMK_Progress::lessons(), the same rows Studio shows.
	 *
	 * @param int  $uid  Student.
	 * @param bool $self The student is looking at their own progress.
	 * @return string
	 */
	public static function progress_tables( $uid, $self = false ) {
		$courses = AMK_Progress::courses_of( $uid, AMK_Progress::filters( array() ) );
		$u       = get_userdata( $uid );
		$name    = $u ? ( $u->first_name ? $u->first_name : $u->display_name ) : '';
		if ( ! $courses ) {
			/* translators: %s child name */
			$msg = $self ? __( 'You haven\'t started a course yet.', 'amk-platform' ) : sprintf( __( '%s hasn\'t started a course yet.', 'amk-platform' ), $name );
			return '<div class="amk-box amk-acc-empty" data-amk-progress-empty><strong>' . esc_html( $msg ) . '</strong><p>' . esc_html__( 'Each lesson\'s watched time, quiz score and status appear here once the first lesson is opened.', 'amk-platform' ) . '</p>' . ( $self ? AMK_UI::btn( __( 'Browse the course library', 'amk-platform' ), 'amk:page:courses', 'navy' ) : '' ) . '</div>';
		}
		$html = '';
		$est  = false;
		foreach ( $courses as $course ) {
			if ( 'publish' !== get_post_status( $course ) ) {
				continue;
			}
			$rows  = AMK_Progress::lessons( $uid, $course );
			$s     = AMK_Progress::summary( $rows );
			$html .= '<section class="amk-acc-card amk-acc-ptable" data-amk-course="' . (int) $course . '"><div class="amk-acc-ptable__head"><h2>' . esc_html( get_the_title( $course ) ) . '</h2>';
			/* translators: 1 done 2 lessons */
			$html .= '<span class="amk-muted">' . esc_html( sprintf( __( '%1$d of %2$d lessons completed', 'amk-platform' ), $s['done'], $s['lessons'] ) ) . ( $s['watched'] ? ' · ' . esc_html( sprintf( /* translators: %s time */ __( '%s watched', 'amk-platform' ), AMK_Watch::words( $s['watched'] ) ) ) : '' ) . '</span></div>';
			$html .= '<div class="amk-acc-tablewrap"><table class="amk-acc-table amk-acc-table--progress"><thead><tr><th scope="col">' . esc_html__( 'Lesson', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Watched', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Quiz', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Status', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Last watched', 'amk-platform' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				if ( $r['flag'] ) {
					$st = array( '⚠ ' . __( 'Skipped', 'amk-platform' ), 'skip' );
				} elseif ( $r['completed'] ) {
					$st = array( __( 'Completed', 'amk-platform' ), 'done' );
				} elseif ( $r['watched'] > 0 || ( null !== $r['quiz'] && $r['quiz']['tries'] ) ) {
					$st = array( __( 'In progress', 'amk-platform' ), 'prog' );
				} else {
					$st = array( __( 'Not started', 'amk-platform' ), 'none' );
				}
				if ( ! $r['video'] ) {
					$watched = '—';
				} elseif ( ! $r['watched'] ) {
					$watched = __( 'Not started', 'amk-platform' );
				} else {
					$watched = AMK_Progress::watched_text( $r['watched'], $r['length'], (int) $r['percent'] );
				}
				if ( null === $r['quiz'] ) {
					$quiz = '–';
				} elseif ( ! $r['quiz']['tries'] ) {
					$quiz = __( 'Not tried', 'amk-platform' );
				} else {
					/* translators: %d percent */
					$quiz = sprintf( __( '%d%%', 'amk-platform' ), (int) $r['quiz']['best'] ) . ' · ' . ( $r['quiz']['passed'] ? __( 'passed', 'amk-platform' ) : __( 'not passed yet', 'amk-platform' ) );
				}
				$html .= '<tr data-amk-lesson="' . (int) $r['lesson'] . '"><th scope="row" data-label="' . esc_attr__( 'Lesson', 'amk-platform' ) . '">' . esc_html( $r['title'] ) . '</th>';
				$html .= '<td data-label="' . esc_attr__( 'Watched', 'amk-platform' ) . '">' . esc_html( $watched );
				if ( $r['estimated'] && $r['watched'] ) {
					$est   = true;
					$html .= ' <span class="amk-acc-est">' . esc_html__( 'estimated', 'amk-platform' ) . '</span>';
				}
				$html .= '</td><td data-label="' . esc_attr__( 'Quiz', 'amk-platform' ) . '">' . esc_html( $quiz ) . '</td>';
				$html .= '<td data-label="' . esc_attr__( 'Status', 'amk-platform' ) . '"><span class="amk-acc-lstatus amk-acc-lstatus--' . esc_attr( $st[1] ) . '"' . ( $r['flag'] ? ' title="' . esc_attr( $r['flag'] ) . '"' : '' ) . '>' . esc_html( $st[0] ) . '</span>' . ( $r['flag'] ? '<span class="amk-acc-flag">' . esc_html( $r['flag'] ) . '</span>' : '' ) . '</td>';
				$html .= '<td data-label="' . esc_attr__( 'Last watched', 'amk-platform' ) . '">' . esc_html( $r['last'] ? wp_date( 'j M Y', strtotime( $r['last'] . ' UTC' ) ) : '–' ) . '</td></tr>';
			}
			$html .= '</tbody></table></div></section>';
		}
		$html .= '<p class="amk-muted amk-acc-small">' . esc_html__( 'Watched time counts only the parts of each video really played, so skipping ahead does not count. "Estimated" lessons use Google Drive\'s player, which cannot report what was played: the time is how long the lesson was open on screen.', 'amk-platform' ) . '</p>';
		return $html;
	}

	/* ---------------------------------------------------------------------
	 * My resources
	 * ------------------------------------------------------------------- */

	/**
	 * Downloads the user can use right now (bought and free).
	 *
	 * @param int $uid User.
	 * @return array[]
	 */
	public static function downloads( $uid ) {
		$out = array();
		if ( ! function_exists( 'wc_get_customer_available_downloads' ) ) {
			return $out;
		}
		foreach ( wc_get_customer_available_downloads( $uid ) as $d ) {
			$order   = wc_get_order( $d['order_id'] );
			$expires = isset( $d['access_expires'] ) && $d['access_expires'] ? ( is_object( $d['access_expires'] ) ? $d['access_expires']->getTimestamp() : strtotime( (string) $d['access_expires'] ) ) : 0;
			$file    = isset( $d['file']['file'] ) ? (string) $d['file']['file'] : '';
			$out[]   = array(
				'product_id' => (int) $d['product_id'],
				'title'      => (string) $d['product_name'],
				'name'       => (string) $d['download_name'],
				'url'        => (string) $d['download_url'],
				'remaining'  => '' === (string) $d['downloads_remaining'] ? null : (int) $d['downloads_remaining'],
				'expires'    => $expires,
				'order_id'   => (int) $d['order_id'],
				'bought'     => $order && $order->get_date_created() ? $order->get_date_created()->getTimestamp() : 0,
				'free'       => $order ? 0 >= (float) $order->get_total() : false,
				'file'       => $file,
			);
		}
		// Free resources downloaded straight from the shop (setting "direct").
		if ( 'direct' === amk_setting( 'free_resource_mode' ) ) {
			$have = wp_list_pluck( $out, 'product_id' );
			foreach ( array_map( 'intval', (array) get_user_meta( $uid, 'amk_free_downloads', true ) ) as $pid ) {
				$p = wc_get_product( $pid );
				if ( ! $p || in_array( $pid, $have, true ) || 'publish' !== $p->get_status() || ! AMK_Woo::is_free( $p ) || ! $p->get_downloads() ) {
					continue;
				}
				$files = $p->get_downloads();
				$first = reset( $files );
				$out[] = array(
					'product_id' => $pid,
					'title'      => $p->get_name(),
					'name'       => $first->get_name(),
					'url'        => wp_nonce_url( add_query_arg( 'amk_free_download', $pid, home_url( '/' ) ), 'amk_free_download_' . $pid ),
					'remaining'  => null,
					'expires'    => 0,
					'order_id'   => 0,
					'bought'     => 0,
					'free'       => true,
					'file'       => $first->get_file(),
				);
			}
		}
		return $out;
	}

	/**
	 * File type and size, e.g. "PDF · 2.4 MB".
	 *
	 * @param string $file File URL or path.
	 * @return string
	 */
	private static function file_meta( $file ) {
		$path = (string) wp_parse_url( $file, PHP_URL_PATH );
		$ext  = strtoupper( pathinfo( $path, PATHINFO_EXTENSION ) );
		$size = '';
		$up   = wp_get_upload_dir();
		if ( 0 === strpos( $file, $up['baseurl'] ) ) {
			$local = $up['basedir'] . substr( $file, strlen( $up['baseurl'] ) );
			if ( false === strpos( $local, '..' ) && is_readable( $local ) ) {
				$size = size_format( (int) filesize( $local ), 1 );
			}
		}
		return implode( ' · ', array_filter( array( $ext, $size ) ) );
	}

	/**
	 * My resources.
	 *
	 * @param int $uid User.
	 * @return string
	 */
	private static function resources_view( $uid ) {
		$list = self::downloads( $uid );
		if ( ! $list ) {
			return '<div class="amk-box amk-acc-empty"><strong>' . esc_html__( 'No resources yet', 'amk-platform' ) . '</strong><p>' . esc_html__( 'Resources you buy, and free resources you download, appear here so you can download them again any time.', 'amk-platform' ) . '</p>' . AMK_UI::btn( __( 'Browse resources', 'amk-platform' ), 'amk:page:resources', 'navy' ) . '</div>';
		}
		$html = '<ul class="amk-acc-files">';
		foreach ( $list as $d ) {
			$terms = get_the_terms( $d['product_id'], 'product_cat' );
			$cat   = $terms && ! is_wp_error( $terms ) ? $terms[0]->name : '';
			$meta  = self::file_meta( $d['file'] );
			if ( $d['bought'] ) {
				/* translators: %s date */
				$meta .= ( $meta ? ' · ' : '' ) . sprintf( $d['free'] ? __( 'added %s', 'amk-platform' ) : __( 'bought %s', 'amk-platform' ), wp_date( 'j M Y', $d['bought'] ) );
			} elseif ( $d['free'] ) {
				$meta .= ( $meta ? ' · ' : '' ) . __( 'free', 'amk-platform' );
			}
			if ( null === $d['remaining'] ) {
				$left = __( 'Unlimited downloads', 'amk-platform' );
			} else {
				/* translators: %d downloads */
				$left = sprintf( _n( '%d download left', '%d downloads left', $d['remaining'], 'amk-platform' ), $d['remaining'] );
			}
			/* translators: %s date */
			$exp   = $d['expires'] ? sprintf( __( 'Available until %s', 'amk-platform' ), self::date( $d['expires'] ) ) : __( 'No expiry date', 'amk-platform' );
			$title = $d['title'] . ( $d['name'] && $d['name'] !== $d['title'] && count( $list ) > 1 ? ' — ' . $d['name'] : '' );
			$html .= '<li class="amk-acc-file" data-amk-download="' . (int) $d['product_id'] . '">';
			$html .= '<div class="amk-acc-file__icon" aria-hidden="true">' . AMK_Icons::get( 'file', 22 ) . '</div><div class="amk-acc-file__body">';
			if ( $cat ) {
				$html .= '<span class="amk-pill amk-pill--blue">' . esc_html( $cat ) . '</span>';
			}
			$html .= '<strong>' . esc_html( $title ) . '</strong><span class="amk-muted">' . esc_html( $meta ) . '</span><span class="amk-acc-file__limits">' . esc_html( $left . ' · ' . $exp ) . '</span></div>';
			/* translators: %s resource */
			$html .= '<a class="amk-btn amk-btn--navy" href="' . esc_url( $d['url'] ) . '" aria-label="' . esc_attr( sprintf( __( 'Download %s', 'amk-platform' ), $title ) ) . '">' . AMK_Icons::get( 'download', 18 ) . esc_html__( 'Download', 'amk-platform' ) . '</a></li>';
		}
		return $html . '</ul>';
	}

	/* ---------------------------------------------------------------------
	 * Membership
	 * ------------------------------------------------------------------- */

	/**
	 * "£49.00 per month".
	 *
	 * @param array $a Account.
	 * @return string
	 */
	public static function price_line( $a ) {
		$names = array(
			'day'   => array( __( 'per day', 'amk-platform' ), __( 'days', 'amk-platform' ) ),
			'week'  => array( __( 'per week', 'amk-platform' ), __( 'weeks', 'amk-platform' ) ),
			'month' => array( __( 'per month', 'amk-platform' ), __( 'months', 'amk-platform' ) ),
			'year'  => array( __( 'per year', 'amk-platform' ), __( 'years', 'amk-platform' ) ),
		);
		$n   = isset( $names[ $a['interval'] ] ) ? $names[ $a['interval'] ] : $names['month'];
		$per = $a['interval_n'] > 1 ? sprintf( /* translators: 1 number 2 unit */ __( 'every %1$d %2$s', 'amk-platform' ), $a['interval_n'], $n[1] ) : $n[0];
		if ( $a['price'] <= 0 ) {
			return '';
		}
		return amk_money( $a['price'] ) . ' ' . $per;
	}

	/**
	 * What membership includes (the same list as the checkout).
	 *
	 * @return string[]
	 */
	public static function benefits() {
		return (array) apply_filters(
			'amk_membership_benefits',
			array(
				__( 'All paid courses and lessons', 'amk-platform' ),
				__( 'Your private folder with feedback', 'amk-platform' ),
				__( 'Live class documents', 'amk-platform' ),
				__( 'Progress updates for parents', 'amk-platform' ),
			)
		);
	}

	/**
	 * Membership section.
	 *
	 * @param int $uid User.
	 * @return string
	 */
	private static function membership_view( $uid ) {
		$a     = AMK_Subscriptions::account( $uid );
		$state = $a['state'];
		$terms = amk_page_id( 'terms' ) ? '<a class="amk-acc-link" href="' . esc_url( amk_page_url( 'terms' ) ) . '">' . esc_html__( 'See membership terms', 'amk-platform' ) . ' &rarr;</a>' : '';
		$incl  = '<aside class="amk-acc-card amk-acc-incl"><h2>' . esc_html__( 'What\'s included', 'amk-platform' ) . '</h2>' . AMK_UI::ticks( self::benefits(), 'amk-acc-ticks' ) . $terms . '</aside>';
		$join  = AMK_Subscriptions::membership_product_id() || 'stripe_billing' === AMK_Subscriptions::driver()->id();

		if ( 'none' === $state || 'ended' === $state ) {
			$ended = 'ended' === $state;
			$html  = '<div class="amk-acc-grid"><section class="amk-acc-card amk-acc-join" data-amk-membership="' . esc_attr( $state ) . '"><div class="amk-acc-plan__head"><span>' . esc_html( $ended ? __( 'Your membership has ended', 'amk-platform' ) : __( 'Become a member', 'amk-platform' ) ) . '</span><strong>' . esc_html( $a['plan'] ) . '</strong>';
			$price = AMK_Subscriptions::price_text();
			if ( $price ) {
				$html .= '<span class="amk-acc-plan__price">' . esc_html( $price ) . '</span>';
			}
			$html .= '</div><div class="amk-acc-card__body">';
			if ( $ended ) {
				/* translators: %s date */
				$html .= '<p>' . esc_html( $a['next'] ? sprintf( __( 'Your membership ended on %s. Your account is now a free account: your folder, orders and resources are still here.', 'amk-platform' ), self::date( max( $a['paid_until'], $a['next'] ) ) ) : __( 'Your membership has ended. Your account is now a free account: your folder, orders and resources are still here.', 'amk-platform' ) ) . '</p>';
			} else {
				$html .= '<p>' . esc_html__( 'Members get every paid course, a private folder with feedback on their work and the documents from live classes. Cancel any time from this page.', 'amk-platform' ) . '</p>';
			}
			$html .= AMK_UI::ticks( self::benefits(), 'amk-acc-ticks' );
			if ( $join ) {
				$html .= '<div class="amk-btn-row"><a class="amk-btn amk-btn--gold amk-btn--lg" href="' . esc_url( add_query_arg( 'amk_join', '1', home_url( '/' ) ) ) . '" data-amk-join>' . esc_html( $ended ? __( 'Renew membership', 'amk-platform' ) : __( 'Join now', 'amk-platform' ) ) . '</a>' . AMK_UI::btn( __( 'See classes', 'amk-platform' ), 'amk:page:classes', 'outline' ) . '</div>';
			} else {
				$html .= '<div class="amk-btn-row">' . AMK_UI::btn( __( 'Ask about joining', 'amk-platform' ), amk_contact_url( 'discovery-call' ), 'navy' ) . '</div>';
			}
			return $html . '</div></section>' . ( $terms ? '<aside class="amk-acc-card amk-acc-incl"><h2>' . esc_html__( 'Questions?', 'amk-platform' ) . '</h2><p>' . esc_html__( 'Read the membership terms or send us a message before you join.', 'amk-platform' ) . '</p>' . $terms . '</aside>' : '' ) . '</div>';
		}

		if ( 'manual' === $state ) {
			$end = (string) get_user_meta( $uid, 'amk_manual_end', true );
			/* translators: %s date */
			$until = $end ? sprintf( __( 'Your access runs until %s.', 'amk-platform' ), self::date( strtotime( $end . ' 12:00:00' ) ) ) : __( 'Your access has no end date.', 'amk-platform' );
			return '<div class="amk-acc-grid"><section class="amk-acc-card amk-acc-plan" data-amk-membership="manual"><div class="amk-acc-plan__head"><span>' . esc_html__( 'Your plan', 'amk-platform' ) . '</span><strong>' . esc_html__( 'Student access', 'amk-platform' ) . '</strong></div><div class="amk-acc-card__body"><p>' . esc_html( sprintf( /* translators: %s tutor */ __( 'Your student access was added by %s, so there is nothing to pay here.', 'amk-platform' ), amk_setting( 'tutor_name' ) ) ) . ' ' . esc_html( $until ) . '</p></div></section>' . $incl . '</div>';
		}

		// Active, failed or ending.
		$status_text = array(
			'active' => __( 'Active', 'amk-platform' ),
			'failed' => __( 'Payment failed', 'amk-platform' ),
			'ending' => __( 'Cancelled', 'amk-platform' ),
		);
		$html  = '<div class="amk-acc-grid"><section class="amk-acc-card amk-acc-plan" data-amk-membership="' . esc_attr( $state ) . '">';
		$html .= '<div class="amk-acc-plan__head"><span>' . esc_html__( 'Your plan', 'amk-platform' ) . '</span><strong>' . esc_html( $a['plan'] ) . '</strong>';
		$line  = self::price_line( $a );
		if ( $line ) {
			$html .= '<span class="amk-acc-plan__price">' . esc_html( $line ) . '</span>';
		}
		$html .= '</div><dl class="amk-acc-facts">';
		$html .= '<div><dt>' . esc_html__( 'Status', 'amk-platform' ) . '</dt><dd><span class="amk-acc-dot amk-acc-dot--' . esc_attr( $state ) . '" aria-hidden="true">●</span> ' . esc_html( $status_text[ $state ] ) . '</dd></div>';
		if ( 'ending' === $state ) {
			$html .= '<div><dt>' . esc_html__( 'Access until', 'amk-platform' ) . '</dt><dd>' . esc_html( self::date( $a['paid_until'] ) ) . '</dd></div>';
		} else {
			$html .= '<div><dt>' . esc_html( 'failed' === $state ? __( 'Payment due', 'amk-platform' ) : __( 'Next payment', 'amk-platform' ) ) . '</dt><dd>' . esc_html( self::date( $a['next'] ) ) . '</dd></div>';
		}
		$html .= '<div><dt>' . esc_html__( 'Payment method', 'amk-platform' ) . '</dt><dd>' . esc_html( $a['method'] ? $a['method'] : '—' ) . '</dd></div>';
		$html .= '<div><dt>' . esc_html__( 'Member since', 'amk-platform' ) . '</dt><dd>' . esc_html( self::date( $a['since'] ) ) . '</dd></div></dl>';

		$html .= '<div class="amk-acc-card__body">';
		if ( 'failed' === $state ) {
			$html .= '<p class="amk-acc-warn">' . esc_html__( 'We could not take your last payment. Pay now to keep your access, or change the card we charge.', 'amk-platform' ) . '</p>';
		}
		if ( 'ending' === $state ) {
			/* translators: %s date */
			$html .= '<p>' . esc_html( sprintf( __( 'You cancelled your membership. You keep access to all courses until %s. After that your account becomes a free account. You won\'t be charged again.', 'amk-platform' ), self::date( $a['paid_until'] ) ) ) . '</p>';
		}
		$html .= '<div class="amk-btn-row amk-acc-actions">';
		if ( 'failed' === $state ) {
			$html .= '<a class="amk-btn amk-btn--gold" href="' . esc_url( $a['pay_url'] ) . '">' . esc_html__( 'Pay now', 'amk-platform' ) . '</a>';
		}
		if ( 'ending' !== $state && $a['change_url'] ) {
			$html .= '<a class="amk-btn amk-btn--navy" href="' . esc_url( $a['change_url'] ) . '" data-amk-change-method>' . esc_html__( 'Change payment method', 'amk-platform' ) . '</a>';
		}
		if ( 'ending' !== $state && $a['can_cancel'] ) {
			$html .= '<a class="amk-btn amk-btn--danger-outline" href="' . esc_url( self::url( 'membership', array( 'cancel' => 1 ) ) . '#amk-cancel' ) . '" data-amk-cancel-open aria-controls="amk-cancel" aria-expanded="false">' . esc_html__( 'Cancel membership', 'amk-platform' ) . '</a>';
		}
		if ( 'ending' === $state ) {
			if ( $a['can_reactivate'] ) {
				/* translators: %s date */
				$html .= self::form_open( 'reactivate', 'amk-acc-inline' ) . '<button type="submit" class="amk-btn amk-btn--gold">' . esc_html__( 'Rejoin', 'amk-platform' ) . '</button><span class="amk-muted">' . esc_html( sprintf( __( 'Nothing to pay today. Your next payment would be on %s.', 'amk-platform' ), self::date( $a['next'] ) ) ) . '</span></form>';
			} elseif ( $join ) {
				$html .= '<a class="amk-btn amk-btn--gold" href="' . esc_url( add_query_arg( 'amk_join', '1', home_url( '/' ) ) ) . '" data-amk-join>' . esc_html__( 'Rejoin', 'amk-platform' ) . '</a>';
			}
		}
		$html .= '</div>';

		if ( 'ending' !== $state && $a['can_cancel'] ) {
			$open  = ! empty( $_GET['cancel'] ); // phpcs:ignore WordPress.Security.NonceVerification
			$until = 'active' === $a['status'] && $a['next'] > time() ? $a['next'] : 0;
			$html .= '<div class="amk-acc-confirm" id="amk-cancel" role="alertdialog" aria-labelledby="amk-cancel-t" aria-describedby="amk-cancel-d" data-amk-cancel-box' . ( $open ? '' : ' hidden' ) . '>';
			$html .= '<h3 id="amk-cancel-t">' . esc_html__( 'Are you sure you want to cancel?', 'amk-platform' ) . '</h3>';
			/* translators: %s date */
			$html .= '<p id="amk-cancel-d">' . esc_html( $until ? sprintf( __( 'You\'ll keep access to all courses until %s. After that your account becomes a free account. You won\'t be charged again.', 'amk-platform' ), self::date( $until ) ) : __( 'Your access ends now because the last payment was not made. Your account becomes a free account and you won\'t be charged again.', 'amk-platform' ) ) . '</p>';
			$html .= self::form_open( 'cancel', 'amk-btn-row' ) . '<input type="hidden" name="confirm" value="1"><a class="amk-btn amk-btn--outline" href="' . esc_url( self::url( 'membership' ) ) . '" data-amk-cancel-close>' . esc_html__( 'Keep my membership', 'amk-platform' ) . '</a><button type="submit" class="amk-btn amk-btn--danger">' . esc_html__( 'Yes, cancel', 'amk-platform' ) . '</button></form></div>';
		}
		return $html . '</div></section>' . $incl . '</div>';
	}

	/* ---------------------------------------------------------------------
	 * Orders & receipts
	 * ------------------------------------------------------------------- */

	/**
	 * Orders of a customer (never anyone else's).
	 *
	 * @param int $uid User.
	 * @return WC_Order[]
	 */
	public static function orders( $uid ) {
		if ( ! $uid || ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		return wc_get_orders(
			array(
				'customer_id' => (int) $uid,
				'type'        => 'shop_order',
				'status'      => array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft' ) ),
				'limit'       => 100,
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);
	}

	/**
	 * Status pill of an order.
	 *
	 * @param WC_Order $o Order.
	 * @return string
	 */
	public static function status_pill( $o ) {
		$s     = $o->get_status();
		$map   = array(
			'completed'  => array( __( 'Paid', 'amk-platform' ), 'ok' ),
			'processing' => array( __( 'Paid', 'amk-platform' ), 'ok' ),
			'pending'    => array( __( 'Awaiting payment', 'amk-platform' ), 'wait' ),
			'on-hold'    => array( __( 'On hold', 'amk-platform' ), 'wait' ),
			'failed'     => array( __( 'Payment failed', 'amk-platform' ), 'bad' ),
			'cancelled'  => array( __( 'Cancelled', 'amk-platform' ), 'off' ),
			'refunded'   => array( __( 'Refunded', 'amk-platform' ), 'off' ),
		);
		$label = isset( $map[ $s ] ) ? $map[ $s ] : array( wc_get_order_status_name( $s ), 'off' );
		if ( 0 >= (float) $o->get_total() && 'completed' === $s ) {
			$label = array( __( 'Free', 'amk-platform' ), 'ok' );
		}
		if ( $o->get_total_refunded() > 0 && 'refunded' !== $s ) {
			$label = array( __( 'Part refunded', 'amk-platform' ), 'wait' );
		}
		return '<span class="amk-acc-status amk-acc-status--' . esc_attr( $label[1] ) . '">' . esc_html( $label[0] ) . '</span>';
	}

	/**
	 * Printable receipt URL.
	 *
	 * @param int $order_id Order.
	 * @return string
	 */
	public static function receipt_url( $order_id ) {
		return wp_nonce_url( add_query_arg( 'amk_receipt', (int) $order_id, home_url( '/' ) ), 'amk_receipt_' . (int) $order_id );
	}

	/**
	 * "Membership" + "and 2 more".
	 *
	 * @param WC_Order $o Order.
	 * @return string
	 */
	private static function items_text( $o ) {
		$names = array();
		foreach ( $o->get_items() as $item ) {
			$names[] = $item->get_name();
		}
		if ( ! $names ) {
			return '—';
		}
		$first = array_shift( $names );
		/* translators: 1 item 2 count */
		return $names ? sprintf( _n( '%1$s and %2$d more', '%1$s and %2$d more', count( $names ), 'amk-platform' ), $first, count( $names ) ) : $first;
	}

	/**
	 * Order list.
	 *
	 * @param int $uid User.
	 * @return string
	 */
	private static function orders_view( $uid ) {
		$orders = self::orders( $uid );
		if ( ! $orders ) {
			return '<div class="amk-box amk-acc-empty"><strong>' . esc_html__( 'No orders yet', 'amk-platform' ) . '</strong><p>' . esc_html__( 'When you buy a resource or join as a member, the order and its receipt appear here.', 'amk-platform' ) . '</p>' . AMK_UI::btn( __( 'Browse resources', 'amk-platform' ), 'amk:page:resources', 'navy' ) . '</div>';
		}
		$html  = '<div class="amk-acc-card amk-acc-orders"><table class="amk-acc-table"><caption class="amk-sr">' . esc_html__( 'Your orders', 'amk-platform' ) . '</caption><thead><tr>';
		$html .= '<th scope="col">' . esc_html__( 'Order', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Date', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Item', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Total', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Status', 'amk-platform' ) . '</th><th scope="col"><span class="amk-sr">' . esc_html__( 'Actions', 'amk-platform' ) . '</span></th></tr></thead><tbody>';
		foreach ( $orders as $o ) {
			$date  = $o->get_date_created() ? wp_date( 'j M Y', $o->get_date_created()->getTimestamp() ) : '';
			$html .= '<tr data-amk-order="' . (int) $o->get_id() . '"><th scope="row" data-label="' . esc_attr__( 'Order', 'amk-platform' ) . '"><a href="' . esc_url( self::url( 'orders', array( 'order' => $o->get_id() ) ) ) . '">#' . esc_html( $o->get_order_number() ) . '</a></th>';
			$html .= '<td data-label="' . esc_attr__( 'Date', 'amk-platform' ) . '">' . esc_html( $date ) . '</td><td data-label="' . esc_attr__( 'Item', 'amk-platform' ) . '">' . esc_html( self::items_text( $o ) ) . '</td>';
			$html .= '<td data-label="' . esc_attr__( 'Total', 'amk-platform' ) . '">' . wp_kses_post( wc_price( $o->get_total(), array( 'currency' => $o->get_currency() ) ) ) . '</td><td data-label="' . esc_attr__( 'Status', 'amk-platform' ) . '">' . self::status_pill( $o ) . '</td>';
			$html .= '<td class="amk-acc-table__acts"><a href="' . esc_url( self::url( 'orders', array( 'order' => $o->get_id() ) ) ) . '">' . esc_html__( 'View', 'amk-platform' ) . '<span class="amk-sr"> #' . esc_html( $o->get_order_number() ) . '</span></a>';
			if ( $o->is_paid() || 'refunded' === $o->get_status() ) {
				$html .= ' <a href="' . esc_url( self::receipt_url( $o->get_id() ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Receipt', 'amk-platform' ) . '<span class="amk-sr"> #' . esc_html( $o->get_order_number() ) . '</span></a>';
			} elseif ( $o->needs_payment() ) {
				$html .= ' <a href="' . esc_url( $o->get_checkout_payment_url() ) . '">' . esc_html__( 'Pay now', 'amk-platform' ) . '</a>';
			}
			$html .= '</td></tr>';
		}
		return $html . '</tbody></table></div>';
	}

	/**
	 * One order (only the customer's own).
	 *
	 * @param int $uid      User.
	 * @param int $order_id Order.
	 * @return string
	 */
	private static function order_view( $uid, $order_id ) {
		$o    = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		$back = '<a class="amk-acc-back" href="' . esc_url( self::url( 'orders' ) ) . '">&larr; ' . esc_html__( 'All orders', 'amk-platform' ) . '</a>';
		if ( ! $o || 'shop_order' !== $o->get_type() || (int) $o->get_customer_id() !== (int) $uid ) {
			return $back . '<div class="amk-box amk-acc-empty" data-amk-order-missing><strong>' . esc_html__( 'Order not found', 'amk-platform' ) . '</strong><p>' . esc_html__( 'We could not find that order in your account.', 'amk-platform' ) . '</p></div>';
		}
		$date  = $o->get_date_created() ? self::date( $o->get_date_created()->getTimestamp() ) : '';
		$html  = $back . '<section class="amk-acc-card amk-acc-order" data-amk-order-detail="' . (int) $o->get_id() . '"><div class="amk-acc-order__head"><div>';
		/* translators: %s order number */
		$html .= '<h2>' . esc_html( sprintf( __( 'Order #%s', 'amk-platform' ), $o->get_order_number() ) ) . '</h2><span class="amk-muted">' . esc_html( $date ) . '</span></div>' . self::status_pill( $o ) . '</div>';
		$html .= '<table class="amk-acc-table amk-acc-table--lines"><thead><tr><th scope="col">' . esc_html__( 'Item', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Total', 'amk-platform' ) . '</th></tr></thead><tbody>';
		foreach ( $o->get_items() as $item ) {
			$qty   = $item->get_quantity() > 1 ? ' × ' . (int) $item->get_quantity() : '';
			$html .= '<tr><td>' . esc_html( $item->get_name() . $qty ) . '</td><td>' . wp_kses_post( $o->get_formatted_line_subtotal( $item ) ) . '</td></tr>';
		}
		$html .= '</tbody><tfoot>';
		foreach ( $o->get_order_item_totals() as $key => $t ) {
			if ( 'payment_method' === $key ) {
				continue;
			}
			$html .= '<tr><th scope="row">' . wp_kses_post( rtrim( $t['label'], ':' ) ) . '</th><td>' . wp_kses_post( $t['value'] ) . '</td></tr>';
		}
		$html .= '</tfoot></table><dl class="amk-acc-facts amk-acc-facts--plain">';
		$html .= '<div><dt>' . esc_html__( 'Payment method', 'amk-platform' ) . '</dt><dd>' . esc_html( $o->get_payment_method_title() ? $o->get_payment_method_title() : '—' ) . '</dd></div>';
		$html .= '<div><dt>' . esc_html__( 'Receipt sent to', 'amk-platform' ) . '</dt><dd>' . esc_html( $o->get_billing_email() ) . '</dd></div></dl>';
		$downloads = $o->is_download_permitted() ? $o->get_downloadable_items() : array();
		if ( $downloads ) {
			$html .= '<h3>' . esc_html__( 'Downloads', 'amk-platform' ) . '</h3><ul class="amk-list">';
			foreach ( $downloads as $d ) {
				$html .= '<li><span>' . esc_html( $d['download_name'] ) . '</span><a href="' . esc_url( $d['download_url'] ) . '">' . esc_html__( 'Download', 'amk-platform' ) . '</a></li>';
			}
			$html .= '</ul>';
		}
		$html .= '<div class="amk-btn-row">';
		if ( $o->needs_payment() ) {
			$html .= '<a class="amk-btn amk-btn--gold" href="' . esc_url( $o->get_checkout_payment_url() ) . '">' . esc_html__( 'Pay now', 'amk-platform' ) . '</a>';
		}
		if ( $o->is_paid() || 'refunded' === $o->get_status() ) {
			$html .= '<a class="amk-btn amk-btn--navy" href="' . esc_url( self::receipt_url( $o->get_id() ) ) . '" target="_blank" rel="noopener" data-amk-receipt>' . AMK_Icons::get( 'download', 18 ) . esc_html__( 'Receipt (print or save as PDF)', 'amk-platform' ) . '</a>';
		}
		return $html . '</div></section>';
	}

	/**
	 * Printable receipt page (?amk_receipt=ID).
	 */
	public static function maybe_receipt() {
		if ( empty( $_GET['amk_receipt'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$id = absint( $_GET['amk_receipt'] ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( self::url( 'orders', array( 'order' => $id ) ) ), amk_page_url( 'login' ) ) );
			exit;
		}
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		$o     = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
		$own   = $o && 'shop_order' === $o->get_type() && (int) $o->get_customer_id() === get_current_user_id();
		if ( ! $o || ! wp_verify_nonce( $nonce, 'amk_receipt_' . $id ) || ! ( $own || current_user_can( 'manage_woocommerce' ) ) ) {
			status_header( 403 );
			wp_die( esc_html__( 'Sorry, you cannot see this receipt.', 'amk-platform' ), '', 403 );
		}
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo self::receipt_html( $o ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped while built.
		exit;
	}

	/**
	 * Receipt document.
	 *
	 * @param WC_Order $o Order.
	 * @return string
	 */
	public static function receipt_html( $o ) {
		$site  = get_bloginfo( 'name' );
		$date  = $o->get_date_created() ? self::date( $o->get_date_created()->getTimestamp() ) : '';
		$paid  = $o->get_date_paid() ? self::date( $o->get_date_paid()->getTimestamp() ) : '';
		$name  = trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() );
		$rows  = '';
		foreach ( $o->get_items() as $item ) {
			$rows .= '<tr><td>' . esc_html( $item->get_name() ) . '</td><td class="n">' . (int) $item->get_quantity() . '</td><td class="n">' . wp_kses_post( $o->get_formatted_line_subtotal( $item ) ) . '</td></tr>';
		}
		$tot = '';
		foreach ( $o->get_order_item_totals() as $t ) {
			$tot .= '<tr><th colspan="2">' . wp_kses_post( rtrim( $t['label'], ':' ) ) . '</th><td class="n">' . wp_kses_post( $t['value'] ) . '</td></tr>';
		}
		$from = array_filter( array( $site, (string) amk_setting( 'contact_email' ) ) );
		/* translators: %s order number */
		$title = sprintf( __( 'Receipt for order #%s', 'amk-platform' ), $o->get_order_number() );
		$css   = 'body{font:15px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;color:#1B2433;background:#F5F6FA;margin:0;padding:32px 16px}'
			. '.r{max-width:720px;margin:0 auto;background:#fff;border:1px solid #E3E6EE;border-radius:16px;padding:40px}'
			. 'h1{font:700 28px Georgia,serif;color:#12233F;margin:0 0 4px}.k{color:#5A6477;margin:0 0 24px}'
			. '.top{display:flex;justify-content:space-between;gap:24px;flex-wrap:wrap;border-bottom:3px solid #F2B035;padding-bottom:20px;margin-bottom:24px}'
			. '.b{font:700 20px Georgia,serif;color:#12233F}dl{display:grid;grid-template-columns:auto 1fr;gap:4px 16px;margin:0 0 24px}dt{color:#5A6477}dd{margin:0}'
			. 'table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:10px 0;border-bottom:1px solid #E3E6EE}td.n,th.n{text-align:right}tfoot th{font-weight:500;color:#5A6477}tfoot tr:last-child th,tfoot tr:last-child td{font-weight:700;color:#12233F;border-bottom:0}'
			. '.p{margin-top:28px;display:flex;gap:12px;flex-wrap:wrap}.btn{font:600 15px inherit;background:#12233F;color:#fff;border:0;border-radius:10px;padding:12px 20px;cursor:pointer;min-height:44px}.f{color:#5A6477;font-size:13px;margin-top:28px}'
			. '@media print{body{background:#fff;padding:0}.r{border:0;padding:0}.p{display:none}}';
		$html  = '<!DOCTYPE html><html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . esc_html( $title ) . '</title><style>' . $css . '</style></head><body><main class="r">';
		$html .= '<div class="top"><div><div class="b">' . esc_html( $site ) . '</div><div class="k">' . esc_html( implode( ' · ', array_slice( $from, 1 ) ) ) . '</div></div><div><h1>' . esc_html__( 'Receipt', 'amk-platform' ) . '</h1>';
		/* translators: %s order number */
		$html .= '<div class="k">' . esc_html( sprintf( __( 'Order #%s', 'amk-platform' ), $o->get_order_number() ) ) . '</div></div></div>';
		$html .= '<dl><dt>' . esc_html__( 'Order date', 'amk-platform' ) . '</dt><dd>' . esc_html( $date ) . '</dd>';
		if ( $paid ) {
			$html .= '<dt>' . esc_html__( 'Paid on', 'amk-platform' ) . '</dt><dd>' . esc_html( $paid ) . '</dd>';
		}
		$html .= '<dt>' . esc_html__( 'Billed to', 'amk-platform' ) . '</dt><dd>' . esc_html( trim( $name . ' · ' . $o->get_billing_email(), ' ·' ) ) . '</dd>';
		$html .= '<dt>' . esc_html__( 'Status', 'amk-platform' ) . '</dt><dd>' . esc_html( wp_strip_all_tags( self::status_pill( $o ) ) ) . '</dd></dl>';
		$html .= '<table><thead><tr><th>' . esc_html__( 'Item', 'amk-platform' ) . '</th><th class="n">' . esc_html__( 'Qty', 'amk-platform' ) . '</th><th class="n">' . esc_html__( 'Total', 'amk-platform' ) . '</th></tr></thead><tbody>' . $rows . '</tbody><tfoot>' . $tot . '</tfoot></table>';
		$html .= '<div class="p"><button type="button" class="btn" id="amk-print">' . esc_html__( 'Print or save as PDF', 'amk-platform' ) . '</button></div>';
		$html .= '<p class="f">' . esc_html__( 'Thank you for your order. Keep this receipt for your records.', 'amk-platform' ) . '</p>';
		$html .= '</main><script>document.getElementById("amk-print").addEventListener("click",function(){window.print();});</script></body></html>';
		return $html;
	}

	/* ---------------------------------------------------------------------
	 * Account settings
	 * ------------------------------------------------------------------- */

	/**
	 * Country list.
	 *
	 * @return array
	 */
	private static function countries() {
		if ( function_exists( 'WC' ) && WC()->countries ) {
			return array( '' => __( 'Choose…', 'amk-platform' ) ) + WC()->countries->get_countries();
		}
		return array(
			''   => __( 'Choose…', 'amk-platform' ),
			'GB' => __( 'United Kingdom (UK)', 'amk-platform' ),
		);
	}

	/**
	 * Is the user on the newsletter list?
	 *
	 * @param WP_User $u User.
	 * @return bool
	 */
	private static function on_newsletter( $u ) {
		return (bool) AMK_Submissions::find_subscriber( $u->user_email );
	}

	/**
	 * Account settings section.
	 *
	 * @param int $uid User.
	 * @return string
	 */
	private static function account_view( $uid ) {
		$u       = get_userdata( $uid );
		$pending = get_user_meta( $uid, 'amk_pending_email', true );
		$html    = '<div class="amk-acc-settings">';

		// Your details.
		$html .= '<section class="amk-acc-card" id="amk-acc-details"><h2>' . esc_html__( 'Your details', 'amk-platform' ) . '</h2>' . self::form_open( 'profile', 'amk-acc-form--grid' );
		$html .= self::field( 'text', 'first_name', __( 'First name', 'amk-platform' ), $u->first_name, array( 'required' => true, 'autocomplete' => 'given-name' ) );
		$html .= self::field( 'text', 'last_name', __( 'Last name', 'amk-platform' ), $u->last_name, array( 'required' => true, 'autocomplete' => 'family-name' ) );
		$html .= self::field( 'email', 'email', __( 'Email', 'amk-platform' ), $u->user_email, array( 'required' => true, 'autocomplete' => 'email', 'help' => __( 'If you change it, we send a link to the new address to confirm it.', 'amk-platform' ) ) );
		$html .= self::field( 'select', 'country', __( 'Country', 'amk-platform' ), get_user_meta( $uid, 'billing_country', true ) ? get_user_meta( $uid, 'billing_country', true ) : 'GB', array( 'options' => self::countries(), 'autocomplete' => 'country' ) );
		$html .= self::field( 'text', 'postcode', __( 'Postcode', 'amk-platform' ), (string) get_user_meta( $uid, 'billing_postcode', true ), array( 'autocomplete' => 'postal-code' ) );
		$html .= '<div class="amk-acc-form__foot"><button type="submit" class="amk-btn amk-btn--navy">' . esc_html__( 'Save changes', 'amk-platform' ) . '</button></div></form>';
		if ( is_array( $pending ) && ! empty( $pending['email'] ) && (int) $pending['exp'] > time() ) {
			/* translators: %s email */
			$html .= '<div class="amk-acc-note" data-amk-pending-email>' . AMK_Icons::get( 'mail', 18 ) . '<span>' . esc_html( sprintf( __( 'We sent a link to %s. Your email changes when you click it.', 'amk-platform' ), $pending['email'] ) ) . '</span>' . self::form_open( 'email_cancel', 'amk-acc-inline' ) . '<button type="submit" class="amk-linkbtn">' . esc_html__( 'Cancel the change', 'amk-platform' ) . '</button></form></div>';
		}
		$html .= '</section>';

		// Password.
		$html .= '<section class="amk-acc-card" id="amk-acc-password"><h2>' . esc_html__( 'Password', 'amk-platform' ) . '</h2><p class="amk-muted">' . esc_html__( 'Change your password securely.', 'amk-platform' ) . '</p>' . self::form_open( 'password' );
		$html .= self::field( 'password', 'current_password', __( 'Current password', 'amk-platform' ), '', array( 'required' => true, 'autocomplete' => 'current-password' ) );
		$html .= self::field( 'password', 'new_password', __( 'New password', 'amk-platform' ), '', array( 'required' => true, 'autocomplete' => 'new-password', 'help' => __( 'At least 8 characters.', 'amk-platform' ), 'attrs' => ' minlength="8"' ) );
		$html .= self::field( 'password', 'new_password2', __( 'New password again', 'amk-platform' ), '', array( 'required' => true, 'autocomplete' => 'new-password' ) );
		$html .= '<div class="amk-acc-form__foot"><button type="submit" class="amk-btn amk-btn--navy">' . esc_html__( 'Change password', 'amk-platform' ) . '</button></div></form></section>';

		// Saved payment methods.
		$html .= self::cards_html( $uid );

		// Emails.
		$news  = self::on_newsletter( $u );
		$ann   = ! get_user_meta( $uid, AMK_Announcements::OPTOUT, true );
		$fb    = ! get_user_meta( $uid, 'amk_no_feedback_email', true );
		$html .= '<section class="amk-acc-card" id="amk-acc-emails"><h2>' . esc_html__( 'Emails', 'amk-platform' ) . '</h2><p class="amk-muted">' . esc_html__( 'Choose which emails you get. Receipts and account emails are always sent.', 'amk-platform' ) . '</p>' . self::form_open( 'emails' );
		$html .= '<div class="amk-acc-checks">';
		$html .= '<label class="amk-check"><input type="checkbox" name="newsletter" value="1"' . checked( $news, true, false ) . '><span>' . esc_html__( 'New resources and masterclasses', 'amk-platform' ) . '</span></label>';
		$html .= '<label class="amk-check"><input type="checkbox" name="announcements" value="1"' . checked( $ann, true, false ) . '><span>' . esc_html__( 'Class announcements', 'amk-platform' ) . '</span></label>';
		$html .= '<label class="amk-check"><input type="checkbox" name="feedback" value="1"' . checked( $fb, true, false ) . '><span>' . esc_html__( 'Feedback on my work', 'amk-platform' ) . '</span></label>';
		$html .= '</div><div class="amk-acc-form__foot"><button type="submit" class="amk-btn amk-btn--navy">' . esc_html__( 'Save email choices', 'amk-platform' ) . '</button></div></form></section>';

		// Linked parent / children.
		$html .= '<section class="amk-acc-card" id="amk-acc-family">';
		if ( AMK_Access::is_parent( $uid ) ) {
			$kids  = AMK_Access::children_of( $uid );
			$html .= '<h2>' . esc_html__( 'Linked children', 'amk-platform' ) . '</h2>';
			$html .= self::people_list( $kids, __( 'No child account is linked yet. When your child signs up with your email as their parent email, it is linked automatically.', 'amk-platform' ) );
		} else {
			$html .= '<h2>' . esc_html__( 'Linked parent', 'amk-platform' ) . '</h2>';
			$html .= self::people_list( AMK_Access::parents_of( $uid ), __( 'No parent or guardian is linked to your account yet.', 'amk-platform' ) );
		}
		$html .= '<p class="amk-muted">' . esc_html__( 'To link or unlink a parent or guardian, send us a message.', 'amk-platform' ) . ' <a href="' . esc_url( amk_contact_url( 'other' ) ) . '">' . esc_html__( 'Contact us', 'amk-platform' ) . '</a></p></section>';

		// Deletion request.
		$asked = (int) get_user_meta( $uid, 'amk_deletion_requested', true );
		$html .= '<section class="amk-acc-card amk-acc-danger" id="amk-acc-delete"><h2>' . esc_html__( 'Delete my account', 'amk-platform' ) . '</h2>';
		if ( $asked ) {
			/* translators: %s date */
			$html .= '<p data-amk-deletion-sent>' . esc_html( sprintf( __( 'You asked us to delete your account on %s. We will be in touch by email to confirm before anything is deleted.', 'amk-platform' ), self::date( $asked ) ) ) . '</p>';
		} else {
			$html .= '<p>' . esc_html__( 'This sends a request to us. Nothing is deleted straight away: we check for any active membership or orders we must keep by law, then confirm with you by email.', 'amk-platform' ) . '</p>' . self::form_open( 'delete_request' );
			$html .= '<label class="amk-check"><input type="checkbox" name="confirm" value="1" required id="amk-acc-confirm" aria-describedby="amk-acc-confirm-err"><span>' . esc_html__( 'I want my account and its data to be deleted.', 'amk-platform' ) . '</span></label>';
			$flash = self::flash();
			$html .= '<span class="amk-field__error" id="amk-acc-confirm-err">' . esc_html( isset( $flash['fields']['confirm'] ) ? $flash['fields']['confirm'] : '' ) . '</span>';
			$html .= '<div class="amk-acc-form__foot"><button type="submit" class="amk-btn amk-btn--danger-outline">' . esc_html__( 'Request account deletion', 'amk-platform' ) . '</button></div></form>';
		}
		return $html . '</section></div>';
	}

	/**
	 * Name + email list.
	 *
	 * @param int[]  $ids   Users.
	 * @param string $empty Text when empty.
	 * @return string
	 */
	private static function people_list( $ids, $empty ) {
		$rows = '';
		foreach ( $ids as $id ) {
			$p = get_userdata( $id );
			if ( $p ) {
				$rows .= '<li><span class="amk-avatar amk-avatar--sm" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $p->display_name, 0, 1 ) ) ) . '</span><span><strong>' . esc_html( $p->display_name ) . '</strong><span class="amk-muted">' . esc_html( $p->user_email ) . '</span></span></li>';
			}
		}
		return $rows ? '<ul class="amk-acc-people">' . $rows . '</ul>' : '<p>' . esc_html( $empty ) . '</p>';
	}

	/**
	 * Saved cards (WooCommerce payment tokens) with remove / make default.
	 *
	 * @param int $uid User.
	 * @return string
	 */
	private static function cards_html( $uid ) {
		if ( ! function_exists( 'wc_get_customer_saved_methods_list' ) ) {
			return '';
		}
		$html  = '<section class="amk-acc-card" id="amk-acc-cards"><h2>' . esc_html__( 'Saved payment methods', 'amk-platform' ) . '</h2>';
		$list  = wc_get_customer_saved_methods_list( $uid );
		$rows  = '';
		foreach ( $list as $methods ) {
			foreach ( $methods as $m ) {
				$brand = isset( $m['method']['brand'] ) ? $m['method']['brand'] : '';
				$last4 = isset( $m['method']['last4'] ) ? $m['method']['last4'] : '';
				$label = trim( $brand . ( $last4 ? ' •••• ' . $last4 : '' ) );
				$rows .= '<li class="amk-acc-cardrow" data-amk-card><span class="amk-acc-cardrow__icon" aria-hidden="true">' . AMK_Icons::get( 'card', 20 ) . '</span><span class="amk-acc-cardrow__txt"><strong>' . esc_html( $label ? $label : __( 'Saved payment method', 'amk-platform' ) ) . '</strong>';
				if ( ! empty( $m['expires'] ) ) {
					/* translators: %s expiry */
					$rows .= '<span class="amk-muted">' . esc_html( sprintf( __( 'Expires %s', 'amk-platform' ), $m['expires'] ) ) . '</span>';
				}
				$rows .= '</span>';
				if ( ! empty( $m['is_default'] ) ) {
					$rows .= '<span class="amk-pill amk-pill--member">' . esc_html__( 'Default', 'amk-platform' ) . '</span>';
				}
				$rows .= '<span class="amk-acc-cardrow__acts">';
				foreach ( (array) $m['actions'] as $key => $act ) {
					$text  = 'delete' === $key ? __( 'Remove', 'amk-platform' ) : ( 'default' === $key ? __( 'Make default', 'amk-platform' ) : $act['name'] );
					$rows .= '<a class="amk-btn amk-btn--sm ' . ( 'delete' === $key ? 'amk-btn--danger-outline' : 'amk-btn--outline' ) . '" href="' . esc_url( $act['url'] ) . '" data-amk-card-action="' . esc_attr( $key ) . '"' . ( 'delete' === $key ? ' data-amk-confirm="' . esc_attr__( 'Remove this card? A membership charged to it needs another card before its next payment.', 'amk-platform' ) . '"' : '' ) . '>' . esc_html( $text ) . '<span class="amk-sr"> ' . esc_html( $label ) . '</span></a>';
				}
				$rows .= '</span></li>';
			}
		}
		$html .= $rows ? '<ul class="amk-acc-cards">' . $rows . '</ul>' : '<p class="amk-muted" data-amk-no-cards>' . esc_html__( 'You have no saved cards. Cards you save when you pay appear here.', 'amk-platform' ) . '</p>';
		$can_add = false;
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			foreach ( WC()->payment_gateways()->get_available_payment_gateways() as $g ) {
				if ( $g->supports( 'add_payment_method' ) || $g->supports( 'tokenization' ) ) {
					$can_add = true;
					break;
				}
			}
		}
		if ( $can_add ) {
			$html .= '<a class="amk-btn amk-btn--outline" href="' . esc_url( wc_get_account_endpoint_url( 'add-payment-method' ) ) . '">' . esc_html__( 'Add a card', 'amk-platform' ) . '</a>';
		}
		return $html . '</section>';
	}

	/* ---------------------------------------------------------------------
	 * Help
	 * ------------------------------------------------------------------- */

	/**
	 * Help section.
	 *
	 * @param int $uid User.
	 * @return string
	 */
	private static function help_view( $uid ) {
		$tutor = amk_setting( 'tutor_name' );
		$items = array(
			array(
				'q' => __( 'How do I cancel my membership?', 'amk-platform' ),
				'a' => __( 'Open Membership and choose "Cancel membership". You keep access until the end of the period you have paid for, and you are not charged again.', 'amk-platform' ),
			),
			array(
				'q' => __( 'How do I change the card I pay with?', 'amk-platform' ),
				'a' => __( 'Open Membership and choose "Change payment method". Saved cards are listed in Account settings, where you can remove one or make it the default.', 'amk-platform' ),
			),
			array(
				'q' => __( 'Where are the resources I bought?', 'amk-platform' ),
				'a' => __( 'Open My resources. Each file has a Download button and shows how many downloads are left and until when.', 'amk-platform' ),
			),
			array(
				'q' => __( 'How do I get a receipt?', 'amk-platform' ),
				'a' => __( 'Open Orders & receipts and choose Receipt next to an order. Print it or save it as a PDF from the print window.', 'amk-platform' ),
			),
			array(
				'q' => __( 'A payment failed. What should I do?', 'amk-platform' ),
				'a' => __( 'A message at the top of your dashboard has a Pay now button. You can also change your card in Membership first.', 'amk-platform' ),
			),
			array(
				'q' => __( 'I forgot my password.', 'amk-platform' ),
				'a' => __( 'Log out, then choose "Forgotten your password?" on the Log in page. If you know your current password, change it in Account settings.', 'amk-platform' ),
			),
		);
		$html  = '<div class="amk-acc-grid"><section class="amk-acc-card"><h2>' . esc_html__( 'Common questions', 'amk-platform' ) . '</h2>' . AMK_UI::accordion( $items ) . '</section>';
		/* translators: %s tutor */
		$html .= '<aside class="amk-acc-card amk-acc-incl"><h2>' . esc_html__( 'Still need help?', 'amk-platform' ) . '</h2><p>' . esc_html( sprintf( __( 'Send a message and %s will reply by email.', 'amk-platform' ), $tutor ) ) . '</p>' . AMK_UI::btn( __( 'Send a message', 'amk-platform' ), amk_contact_url( 'other' ), 'navy' ) . '</aside></div>';
		return $html;
	}

	/* ---------------------------------------------------------------------
	 * Actions
	 * ------------------------------------------------------------------- */

	/**
	 * Handle a Hub account form.
	 */
	public static function handle() {
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( self::url( 'account' ) ), amk_page_url( 'login' ) ) );
			exit;
		}
		$uid   = get_current_user_id();
		$nonce = isset( $_POST['_amk_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_amk_nonce'] ) ) : '';
		$views = array(
			'profile'        => 'account',
			'email_cancel'   => 'account',
			'password'       => 'account',
			'emails'         => 'account',
			'delete_request' => 'account',
			'cancel'         => 'membership',
			'reactivate'     => 'membership',
		);
		if ( ! isset( $views[ $do ] ) ) {
			wp_safe_redirect( self::url() );
			exit;
		}
		$back = self::url( $views[ $do ] );
		if ( ! wp_verify_nonce( $nonce, 'amk_account_' . $do ) ) {
			self::set_flash( $uid, 'error', __( 'This page had expired. Please try again.', 'amk-platform' ) );
			wp_safe_redirect( $back );
			exit;
		}
		if ( ! AMK_Security::rate_ok( 'acc_' . $do, 'password' === $do ? 6 : 12, 15 * MINUTE_IN_SECONDS, (string) $uid ) ) {
			self::set_flash( $uid, 'error', __( 'Too many tries. Please wait a few minutes and try again.', 'amk-platform' ) );
			wp_safe_redirect( $back );
			exit;
		}
		$res    = call_user_func( array( __CLASS__, 'do_' . $do ), $uid, wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each handler sanitises its fields.
		$anchor = isset( $res['anchor'] ) ? '#' . $res['anchor'] : '';
		self::set_flash( $uid, $res['ok'] ? 'ok' : 'error', $res['msg'], isset( $res['fields'] ) ? $res['fields'] : array(), isset( $res['old'] ) ? $res['old'] : array() );
		wp_safe_redirect( $back . $anchor );
		exit;
	}

	/**
	 * Failure result.
	 *
	 * @param string $msg    Message.
	 * @param array  $fields Field errors.
	 * @param string $anchor Section id.
	 * @param array  $old    Values to keep.
	 * @return array
	 */
	private static function fail( $msg, $fields = array(), $anchor = '', $old = array() ) {
		return array(
			'ok'     => false,
			'msg'    => $msg,
			'fields' => $fields,
			'anchor' => $anchor,
			'old'    => $old,
		);
	}

	/**
	 * Save name, country, postcode; start an email change.
	 *
	 * @param int   $uid User.
	 * @param array $p   Posted data.
	 * @return array
	 */
	public static function do_profile( $uid, $p ) {
		$first    = isset( $p['first_name'] ) ? sanitize_text_field( $p['first_name'] ) : '';
		$last     = isset( $p['last_name'] ) ? sanitize_text_field( $p['last_name'] ) : '';
		$email    = isset( $p['email'] ) ? sanitize_email( $p['email'] ) : '';
		$country  = isset( $p['country'] ) ? strtoupper( sanitize_key( $p['country'] ) ) : '';
		$postcode = isset( $p['postcode'] ) ? strtoupper( trim( sanitize_text_field( $p['postcode'] ) ) ) : '';
		$old      = compact( 'first', 'last', 'email', 'country', 'postcode' );
		$old      = array(
			'first_name' => $first,
			'last_name'  => $last,
			'email'      => isset( $p['email'] ) ? sanitize_text_field( $p['email'] ) : '',
			'country'    => $country,
			'postcode'   => $postcode,
		);
		$errors   = array();
		if ( '' === $first ) {
			$errors['first_name'] = __( 'Enter your first name.', 'amk-platform' );
		}
		if ( '' === $last ) {
			$errors['last_name'] = __( 'Enter your last name.', 'amk-platform' );
		}
		if ( ! is_email( $email ) ) {
			$errors['email'] = __( 'Enter a valid email address, like name@example.com.', 'amk-platform' );
		}
		$countries = self::countries();
		if ( '' !== $country && ! isset( $countries[ $country ] ) ) {
			$errors['country'] = __( 'Choose your country from the list.', 'amk-platform' );
		}
		if ( '' !== $postcode && class_exists( 'WC_Validation' ) && $country && ! WC_Validation::is_postcode( $postcode, $country ) ) {
			$errors['postcode'] = __( 'Enter a valid postcode.', 'amk-platform' );
		}
		$u = get_userdata( $uid );
		if ( ! $errors && strtolower( $email ) !== strtolower( $u->user_email ) ) {
			$owner = email_exists( $email );
			if ( $owner && (int) $owner !== (int) $uid ) {
				$errors['email'] = __( 'That email address belongs to another account.', 'amk-platform' );
			}
		}
		if ( $errors ) {
			return self::fail( __( 'Please check the highlighted fields.', 'amk-platform' ), $errors, 'amk-acc-details', $old );
		}
		wp_update_user(
			array(
				'ID'           => $uid,
				'first_name'   => $first,
				'last_name'    => $last,
				'display_name' => trim( $first . ' ' . $last ),
			)
		);
		update_user_meta( $uid, 'billing_first_name', $first );
		update_user_meta( $uid, 'billing_last_name', $last );
		update_user_meta( $uid, 'billing_country', $country );
		if ( class_exists( 'WC_Validation' ) && $postcode && $country ) {
			$postcode = wc_format_postcode( $postcode, $country );
		}
		update_user_meta( $uid, 'billing_postcode', $postcode );
		$msg = __( 'Your details are saved.', 'amk-platform' );
		if ( strtolower( $email ) !== strtolower( $u->user_email ) ) {
			$sent = self::start_email_change( $uid, $email );
			/* translators: %s email */
			$msg = $sent ? sprintf( __( 'Your details are saved. We sent a link to %s: click it to confirm your new email address.', 'amk-platform' ), $email ) : __( 'Your details are saved, but the confirmation email could not be sent. Please try again later.', 'amk-platform' );
		}
		return array(
			'ok'     => true,
			'msg'    => $msg,
			'anchor' => 'amk-acc-details',
		);
	}

	/**
	 * Store the new address and email it a confirmation link.
	 *
	 * @param int    $uid   User.
	 * @param string $email New address.
	 * @return bool Sent.
	 */
	public static function start_email_change( $uid, $email ) {
		$token = wp_generate_password( 32, false );
		update_user_meta(
			$uid,
			'amk_pending_email',
			array(
				'email' => $email,
				'hash'  => hash_hmac( 'sha256', $token, wp_salt( 'auth' ) ),
				'exp'   => time() + 2 * DAY_IN_SECONDS,
			)
		);
		$u    = get_userdata( $uid );
		$link = add_query_arg(
			array(
				'amk_email_confirm' => $token,
				'u'                 => $uid,
			),
			self::url( 'account' )
		);
		$body = '<p>' . esc_html( sprintf( /* translators: %s name */ __( 'Hi %s,', 'amk-platform' ), $u->first_name ? $u->first_name : $u->display_name ) ) . '</p>'
			. '<p>' . esc_html__( 'Please confirm this is your new email address for your AMK account. The link works for 48 hours.', 'amk-platform' ) . '</p>'
			. AMK_Emails::button( $link, __( 'Confirm my new email', 'amk-platform' ) )
			. '<p>' . esc_html__( 'If you did not ask for this, ignore this email and nothing changes.', 'amk-platform' ) . '</p>';
		$res  = AMK_Emails::send( $email, __( 'Confirm your new email address', 'amk-platform' ), $body );
		return ! empty( $res['ok'] );
	}

	/**
	 * Cancel a pending email change.
	 *
	 * @param int   $uid User.
	 * @param array $p   Posted data.
	 * @return array
	 */
	public static function do_email_cancel( $uid, $p ) {
		delete_user_meta( $uid, 'amk_pending_email' );
		return array(
			'ok'     => true,
			'msg'    => __( 'The email change is cancelled. Your email address stays the same.', 'amk-platform' ),
			'anchor' => 'amk-acc-details',
		);
	}

	/**
	 * Confirmation link (?amk_email_confirm=token&u=ID).
	 */
	public static function maybe_confirm_email() {
		if ( empty( $_GET['amk_email_confirm'] ) || empty( $_GET['u'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$token = sanitize_text_field( wp_unslash( $_GET['amk_email_confirm'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$uid   = absint( $_GET['u'] ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! is_user_logged_in() ) {
			$here = add_query_arg( array( 'amk_email_confirm' => $token, 'u' => $uid ), self::url( 'account' ) );
			wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( $here ), amk_page_url( 'login' ) ) );
			exit;
		}
		$me      = get_current_user_id();
		$pending = get_user_meta( $me, 'amk_pending_email', true );
		$ok      = $uid === $me && is_array( $pending ) && ! empty( $pending['hash'] ) && (int) $pending['exp'] > time()
			&& hash_equals( (string) $pending['hash'], hash_hmac( 'sha256', $token, wp_salt( 'auth' ) ) );
		if ( $ok ) {
			$owner = email_exists( $pending['email'] );
			if ( $owner && (int) $owner !== $me ) {
				$ok = false;
			}
		}
		if ( ! $ok || ! AMK_Security::rate_ok( 'acc_confirm', 10, HOUR_IN_SECONDS, (string) $me ) ) {
			self::set_flash( $me, 'error', __( 'This confirmation link is not valid any more. Change your email again to get a new link.', 'amk-platform' ) );
			wp_safe_redirect( self::url( 'account' ) . '#amk-acc-details' );
			exit;
		}
		$res = wp_update_user(
			array(
				'ID'         => $me,
				'user_email' => $pending['email'],
			)
		);
		delete_user_meta( $me, 'amk_pending_email' );
		if ( is_wp_error( $res ) ) {
			self::set_flash( $me, 'error', $res->get_error_message() );
		} else {
			update_user_meta( $me, 'billing_email', $pending['email'] );
			/* translators: %s email */
			self::set_flash( $me, 'ok', sprintf( __( 'Your email address is now %s.', 'amk-platform' ), $pending['email'] ) );
		}
		wp_safe_redirect( self::url( 'account' ) . '#amk-acc-details' );
		exit;
	}

	/**
	 * Change password (current + new).
	 *
	 * @param int   $uid User.
	 * @param array $p   Posted data.
	 * @return array
	 */
	public static function do_password( $uid, $p ) {
		$cur  = isset( $p['current_password'] ) ? (string) $p['current_password'] : '';
		$new  = isset( $p['new_password'] ) ? (string) $p['new_password'] : '';
		$new2 = isset( $p['new_password2'] ) ? (string) $p['new_password2'] : '';
		$u    = get_userdata( $uid );
		$err  = array();
		if ( '' === $cur || ! wp_check_password( $cur, $u->user_pass, $uid ) ) {
			$err['current_password'] = __( 'Your current password is not right.', 'amk-platform' );
		}
		if ( strlen( $new ) < 8 ) {
			$err['new_password'] = __( 'Use at least 8 characters.', 'amk-platform' );
		} elseif ( $new !== $new2 ) {
			$err['new_password2'] = __( 'The two new passwords are not the same.', 'amk-platform' );
		} elseif ( $new === $cur ) {
			$err['new_password'] = __( 'Choose a password you have not used here before.', 'amk-platform' );
		}
		if ( $err ) {
			return self::fail( __( 'Your password was not changed.', 'amk-platform' ), $err, 'amk-acc-password' );
		}
		// wp_update_user() keeps the current user logged in with fresh cookies.
		wp_update_user(
			array(
				'ID'        => $uid,
				'user_pass' => $new,
			)
		);
		return array(
			'ok'     => true,
			'msg'    => __( 'Your password is changed.', 'amk-platform' ),
			'anchor' => 'amk-acc-password',
		);
	}

	/**
	 * Email choices.
	 *
	 * @param int   $uid User.
	 * @param array $p   Posted data.
	 * @return array
	 */
	public static function do_emails( $uid, $p ) {
		$u    = get_userdata( $uid );
		$want = ! empty( $p['newsletter'] );
		$sub  = AMK_Submissions::find_subscriber( $u->user_email );
		if ( $want && ! $sub ) {
			AMK_Submissions::add_subscriber( $u->user_email, self::url( 'account' ), __( 'Ticked "New resources and masterclasses" in Hub → Account settings', 'amk-platform' ), 'account' );
		} elseif ( ! $want && $sub ) {
			wp_delete_post( $sub, true );
		}
		if ( empty( $p['announcements'] ) ) {
			update_user_meta( $uid, AMK_Announcements::OPTOUT, '1' );
		} else {
			delete_user_meta( $uid, AMK_Announcements::OPTOUT );
		}
		if ( empty( $p['feedback'] ) ) {
			update_user_meta( $uid, 'amk_no_feedback_email', '1' );
		} else {
			delete_user_meta( $uid, 'amk_no_feedback_email' );
		}
		return array(
			'ok'     => true,
			'msg'    => __( 'Your email choices are saved.', 'amk-platform' ),
			'anchor' => 'amk-acc-emails',
		);
	}

	/**
	 * Ask AMK to delete the account (goes to Studio → Messages; nothing is deleted here).
	 *
	 * @param int   $uid User.
	 * @param array $p   Posted data.
	 * @return array
	 */
	public static function do_delete_request( $uid, $p ) {
		if ( empty( $p['confirm'] ) ) {
			return self::fail( __( 'Tick the box to confirm you want your account deleted.', 'amk-platform' ), array( 'confirm' => __( 'Tick this box to confirm.', 'amk-platform' ) ), 'amk-acc-delete' );
		}
		if ( get_user_meta( $uid, 'amk_deletion_requested', true ) ) {
			return array(
				'ok'     => true,
				'msg'    => __( 'We already have your request.', 'amk-platform' ),
				'anchor' => 'amk-acc-delete',
			);
		}
		$u      = get_userdata( $uid );
		$a      = AMK_Subscriptions::account( $uid );
		$fields = array(
			__( 'Name', 'amk-platform' )            => $u->display_name,
			__( 'Email', 'amk-platform' )           => $u->user_email,
			__( 'Request', 'amk-platform' )         => __( 'Please delete my account and its data.', 'amk-platform' ),
			__( 'Membership', 'amk-platform' )      => AMK_Subscriptions::status_label( $a['status'] ),
			__( 'Orders', 'amk-platform' )          => (string) count( self::orders( $uid ) ),
			__( 'Account', 'amk-platform' )         => admin_url( 'user-edit.php?user_id=' . $uid ),
			__( 'Sent from page', 'amk-platform' )  => self::url( 'account' ),
		);
		$label  = __( 'Account deletion request', 'amk-platform' );
		$id     = AMK_Submissions::save_enquiry(
			$fields,
			array(
				'name'        => $u->display_name,
				'email'       => $u->user_email,
				'topic'       => 'account-deletion',
				'topic_label' => $label,
				'page'        => self::url( 'account' ),
				'user_id'     => $uid,
				'ip_hash'     => amk_ip_hash(),
			)
		);
		$body   = '<h2 style="margin:0 0 8px;font:600 22px Georgia,serif;color:#12233F">' . esc_html( $label ) . '</h2>'
			. AMK_Emails::table( $fields )
			. '<p>' . esc_html__( 'Nothing has been deleted. Check the account, then delete it from the Users screen when you are ready, and reply to confirm.', 'amk-platform' ) . '</p>';
		/* translators: %s name */
		$result = AMK_Emails::send( AMK_Emails::default_recipients(), sprintf( __( 'Account deletion request — %s', 'amk-platform' ), $u->display_name ), $body, array( 'reply_to' => $u->user_email, 'reply_to_name' => $u->display_name ) );
		if ( $id ) {
			AMK_Submissions::set_email_status( $id, $result );
		}
		update_user_meta( $uid, 'amk_deletion_requested', time() );
		return array(
			'ok'     => true,
			'msg'    => __( 'Your request is sent. We will confirm by email before anything is deleted.', 'amk-platform' ),
			'anchor' => 'amk-acc-delete',
		);
	}

	/**
	 * Cancel the membership.
	 *
	 * @param int   $uid User.
	 * @param array $p   Posted data.
	 * @return array
	 */
	public static function do_cancel( $uid, $p ) {
		if ( empty( $p['confirm'] ) ) {
			return self::fail( __( 'Please confirm that you want to cancel.', 'amk-platform' ) );
		}
		$res = AMK_Subscriptions::cancel( $uid );
		if ( is_wp_error( $res ) ) {
			return self::fail( $res->get_error_message() );
		}
		$until = AMK_Subscriptions::paid_until( $uid );
		return array(
			'ok'  => true,
			/* translators: %s date */
			'msg' => $until ? sprintf( __( 'Your membership is cancelled. You keep access until %s and you won\'t be charged again.', 'amk-platform' ), self::date( $until ) ) : __( 'Your membership is cancelled. You won\'t be charged again.', 'amk-platform' ),
		);
	}

	/**
	 * Restart a cancelled membership inside its paid period.
	 *
	 * @param int   $uid User.
	 * @param array $p   Posted data.
	 * @return array
	 */
	public static function do_reactivate( $uid, $p ) {
		$res = AMK_Subscriptions::reactivate( $uid );
		if ( is_wp_error( $res ) ) {
			return self::fail( $res->get_error_message() );
		}
		return array(
			'ok'  => true,
			'msg' => __( 'Welcome back! Your membership is active again.', 'amk-platform' ),
		);
	}
}
