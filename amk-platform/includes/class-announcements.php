<?php
/**
 * Announcements: a message for everyone, members, a class group or a group's parents.
 * Shown on the recipients' dashboards and sent by branded email in batches.
 *
 * Stored as the private post type amk_announcement (no front-end URLs, no REST of its own,
 * create_posts => do_not_allow). Recipients are fixed when sending starts.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Announcements.
 */
class AMK_Announcements {

	const PT        = 'amk_announcement';
	const CAP       = 'manage_amk_students';
	const BATCH     = 25;
	const OPTOUT    = 'amk_announce_optout';
	const INBOX     = 'amk_announcements';
	const KEEP      = 30;
	const SHOW_DAYS = 60;
	const PER_PAGE  = 10;
	const MAX_DAYS  = 90;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'amk_announce_send', array( __CLASS__, 'start' ) );
		add_action( 'amk_announce_batch', array( __CLASS__, 'run_batch' ) );
		add_action( 'amk_daily', array( __CLASS__, 'catch_up' ) );
		add_action( 'template_redirect', array( __CLASS__, 'unsubscribe_page' ), 1 );
	}

	/**
	 * The private post type.
	 */
	public static function register() {
		register_post_type(
			self::PT,
			array(
				'labels'              => array(
					'name'          => __( 'Announcements', 'amk-platform' ),
					'singular_name' => __( 'Announcement', 'amk-platform' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'show_in_nav_menus'   => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title', 'editor' ),
				'map_meta_cap'        => true,
				'capability_type'     => array( 'amk_announcement_item', 'amk_announcement_items' ),
				'capabilities'        => array_merge( AMK_Caps::post_type_caps( self::CAP ), array( 'create_posts' => 'do_not_allow' ) ),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Labels
	 * ------------------------------------------------------------------- */

	/**
	 * Audiences.
	 *
	 * @return array
	 */
	public static function audiences() {
		return array(
			'everyone'      => __( 'Everyone with an account', 'amk-platform' ),
			'members'       => __( 'Members only', 'amk-platform' ),
			'group'         => __( 'A class group', 'amk-platform' ),
			'group_parents' => __( 'Parents of a class group', 'amk-platform' ),
		);
	}

	/**
	 * States.
	 *
	 * @return array
	 */
	public static function states() {
		return array(
			'scheduled' => __( 'Scheduled', 'amk-platform' ),
			'sending'   => __( 'Sending', 'amk-platform' ),
			'sent'      => __( 'Sent', 'amk-platform' ),
			'cancelled' => __( 'Cancelled', 'amk-platform' ),
		);
	}

	/**
	 * "Parents of GCSE Language — Year 11".
	 *
	 * @param string $audience Audience.
	 * @param int    $group    Group.
	 * @return string
	 */
	public static function audience_label( $audience, $group ) {
		$title = $group ? get_the_title( $group ) : '';
		if ( '' === $title && $group ) {
			$title = __( 'a class group that was deleted', 'amk-platform' );
		}
		if ( 'group' === $audience ) {
			/* translators: %s: class group */
			return sprintf( __( 'Class group: %s', 'amk-platform' ), $title );
		}
		if ( 'group_parents' === $audience ) {
			/* translators: %s: class group */
			return sprintf( __( 'Parents of %s', 'amk-platform' ), $title );
		}
		$a = self::audiences();
		return isset( $a[ $audience ] ) ? $a[ $audience ] : '';
	}

	/* ---------------------------------------------------------------------
	 * Recipients
	 * ------------------------------------------------------------------- */

	/**
	 * Who an audience reaches right now (user IDs).
	 *
	 * @param string $audience Audience.
	 * @param int    $group    Group.
	 * @return int[]
	 */
	public static function recipients( $audience, $group = 0 ) {
		$out = array();
		if ( 'group' === $audience || 'group_parents' === $audience ) {
			$kids = AMK_Attendance::members( (int) $group );
			if ( 'group' === $audience ) {
				return $kids;
			}
			foreach ( $kids as $kid ) {
				foreach ( AMK_Access::parents_of( $kid ) as $p ) {
					if ( AMK_Students::manageable( $p ) ) {
						$out[ $p ] = $p;
					}
				}
			}
			return array_values( $out );
		}
		$roles = 'members' === $audience ? array( 'amk_student' ) : array( 'amk_student', 'amk_free', 'amk_parent' );
		$ids   = get_users(
			array(
				'role__in' => $roles,
				'fields'   => 'ID',
				'number'   => 5000,
			)
		);
		foreach ( $ids as $uid ) {
			$uid = (int) $uid;
			if ( ! AMK_Students::manageable( $uid ) ) {
				continue;
			}
			if ( 'members' === $audience && ( AMK_Access::is_parent( $uid ) || ! AMK_Access::is_student( $uid ) ) ) {
				continue;
			}
			$out[] = $uid;
		}
		return $out;
	}

	/**
	 * Has this person turned off announcement emails?
	 *
	 * @param int $uid User.
	 * @return bool
	 */
	public static function opted_out( $uid ) {
		return '1' === (string) get_user_meta( $uid, self::OPTOUT, true );
	}

	/**
	 * Count for the form: people, emails that will go, people who unsubscribed.
	 *
	 * @param string $audience  Audience.
	 * @param int    $group     Group.
	 * @param bool   $important Important class information (ignores unsubscribes).
	 * @return array people, emails, optedOut
	 */
	public static function count( $audience, $group, $important ) {
		$ids  = self::recipients( $audience, $group );
		$out  = 0;
		$mail = 0;
		foreach ( $ids as $uid ) {
			$u = get_userdata( $uid );
			if ( ! $u || ! is_email( $u->user_email ) ) {
				continue;
			}
			if ( ! $important && self::opted_out( $uid ) ) {
				++$out;
				continue;
			}
			++$mail;
		}
		return array(
			'people'   => count( $ids ),
			'emails'   => $mail,
			'optedOut' => $out,
		);
	}

	/* ---------------------------------------------------------------------
	 * Sending
	 * ------------------------------------------------------------------- */

	/**
	 * Start sending: fix the recipients, show it on their dashboards, queue the emails.
	 *
	 * @param int $id Announcement.
	 * @return bool
	 */
	public static function start( $id ) {
		$id   = (int) $id;
		$post = get_post( $id );
		if ( ! $post || self::PT !== $post->post_type || 'scheduled' !== get_post_meta( $id, '_amk_state', true ) ) {
			return false;
		}
		$audience  = (string) get_post_meta( $id, '_amk_audience', true );
		$group     = (int) get_post_meta( $id, '_amk_group', true );
		$important = 'important' === get_post_meta( $id, '_amk_kind', true );
		$ids       = self::recipients( $audience, $group );
		$queue     = array();
		$out       = 0;
		foreach ( $ids as $uid ) {
			$inbox = array_values( array_diff( array_map( 'intval', (array) get_user_meta( $uid, self::INBOX, true ) ), array( $id ) ) );
			array_unshift( $inbox, $id );
			update_user_meta( $uid, self::INBOX, array_slice( $inbox, 0, self::KEEP ) );
			$u = get_userdata( $uid );
			if ( ! $u || ! is_email( $u->user_email ) ) {
				continue;
			}
			if ( ! $important && self::opted_out( $uid ) ) {
				++$out;
				continue;
			}
			$queue[] = $uid;
		}
		update_post_meta( $id, '_amk_recipients', $ids );
		update_post_meta( $id, '_amk_queue', $queue );
		update_post_meta( $id, '_amk_emails', count( $queue ) );
		update_post_meta( $id, '_amk_opted_out', $out );
		update_post_meta( $id, '_amk_sent', 0 );
		update_post_meta( $id, '_amk_failed', 0 );
		update_post_meta( $id, '_amk_sent_at', time() );
		update_post_meta( $id, '_amk_state', $queue ? 'sending' : 'sent' );
		wp_update_post(
			array(
				'ID'            => $id,
				'post_date'     => current_time( 'mysql' ),
				'post_date_gmt' => current_time( 'mysql', true ),
			)
		);
		if ( $queue ) {
			self::run_batch( $id );
		}
		return true;
	}

	/**
	 * Send the next batch of emails; schedule another batch while some are left.
	 *
	 * @param int $id Announcement.
	 * @return int Emails tried.
	 */
	public static function run_batch( $id ) {
		$id = (int) $id;
		if ( 'sending' !== get_post_meta( $id, '_amk_state', true ) ) {
			return 0;
		}
		$lock = 'amk_announce_lock_' . $id;
		if ( get_transient( $lock ) ) {
			return 0;
		}
		set_transient( $lock, 1, 2 * MINUTE_IN_SECONDS );
		$queue  = array_map( 'intval', (array) get_post_meta( $id, '_amk_queue', true ) );
		$batch  = array_slice( $queue, 0, self::BATCH );
		$sent   = (int) get_post_meta( $id, '_amk_sent', true );
		$failed = (int) get_post_meta( $id, '_amk_failed', true );
		foreach ( $batch as $uid ) {
			$res = self::send_one( $id, $uid );
			if ( $res ) {
				++$sent;
			} else {
				++$failed;
			}
		}
		$left = array_slice( $queue, count( $batch ) );
		update_post_meta( $id, '_amk_queue', $left );
		update_post_meta( $id, '_amk_sent', $sent );
		update_post_meta( $id, '_amk_failed', $failed );
		delete_transient( $lock );
		if ( $left ) {
			if ( ! wp_next_scheduled( 'amk_announce_batch', array( $id ) ) ) {
				wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'amk_announce_batch', array( $id ) );
			}
		} else {
			update_post_meta( $id, '_amk_state', 'sent' );
		}
		return count( $batch );
	}

	/**
	 * One email.
	 *
	 * @param int $id  Announcement.
	 * @param int $uid Recipient.
	 * @return bool
	 */
	public static function send_one( $id, $uid ) {
		$u    = get_userdata( $uid );
		$post = get_post( $id );
		if ( ! $u || ! $post || ! is_email( $u->user_email ) ) {
			return false;
		}
		$important = 'important' === get_post_meta( $id, '_amk_kind', true );
		$name      = trim( $u->first_name ) ? trim( $u->first_name ) : $u->display_name;
		/* translators: %s: first name */
		$body  = '<p>' . esc_html( sprintf( __( 'Hello %s,', 'amk-platform' ), $name ) ) . '</p>';
		$body .= '<h1 style="font:700 21px Georgia,serif;color:#12233F;margin:0 0 12px">' . esc_html( $post->post_title ) . '</h1>';
		$body .= wpautop( esc_html( $post->post_content ) );
		$body .= AMK_Emails::button( amk_page_url( 'dashboard' ), __( 'Open your dashboard', 'amk-platform' ) );
		$args  = array();
		if ( $important ) {
			$body .= '<p style="font-size:12px;color:#5A6478">' . esc_html__( 'This is important class information, so it is sent to everyone it concerns.', 'amk-platform' ) . '</p>';
		} else {
			$url             = self::unsubscribe_url( $uid );
			$body           .= '<p style="font-size:12px;color:#5A6478">' . esc_html__( 'You get these emails because you have an account with us.', 'amk-platform' ) . ' <a href="' . esc_url( $url ) . '" style="color:#5A6478">' . esc_html__( 'Unsubscribe from announcement emails', 'amk-platform' ) . '</a></p>';
			$args['headers'] = array( 'List-Unsubscribe: <' . esc_url_raw( $url ) . '>', 'List-Unsubscribe-Post: List-Unsubscribe=One-Click' );
		}
		$res = AMK_Emails::send( $u->user_email, $post->post_title, $body, $args );
		return ! empty( $res['ok'] );
	}

	/**
	 * Start anything overdue and carry on with half-sent announcements
	 * (also when WP-Cron does not run on its own).
	 */
	public static function catch_up() {
		$due = get_posts(
			array(
				'post_type'      => self::PT,
				'post_status'    => 'private',
				'posts_per_page' => 20,
				'fields'         => 'ids',
				'meta_query'     => array( array( 'key' => '_amk_state', 'value' => array( 'scheduled', 'sending' ), 'compare' => 'IN' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $due as $id ) {
			$state = get_post_meta( $id, '_amk_state', true );
			if ( 'scheduled' === $state && (int) get_post_meta( $id, '_amk_send_at', true ) <= time() ) {
				self::start( $id );
			} elseif ( 'sending' === $state && ! wp_next_scheduled( 'amk_announce_batch', array( (int) $id ) ) ) {
				self::run_batch( $id );
			}
		}
	}

	/* ---------------------------------------------------------------------
	 * Unsubscribe
	 * ------------------------------------------------------------------- */

	/**
	 * Signature for a user's unsubscribe link.
	 *
	 * @param int $uid User.
	 * @return string
	 */
	private static function token( $uid ) {
		return substr( hash_hmac( 'sha256', 'amk-unsub|' . (int) $uid, wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * The signed link.
	 *
	 * @param int $uid User.
	 * @return string
	 */
	public static function unsubscribe_url( $uid ) {
		return add_query_arg(
			array(
				'amk_unsub' => (int) $uid,
				't'         => self::token( $uid ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Is the link genuine?
	 *
	 * @param int    $uid   User.
	 * @param string $token Token.
	 * @return bool
	 */
	public static function token_ok( $uid, $token ) {
		return $uid > 0 && is_string( $token ) && hash_equals( self::token( $uid ), $token ) && get_userdata( $uid );
	}

	/**
	 * The unsubscribe page: GET asks (so link scanners change nothing); POST does it.
	 * A one-click POST from the email app (RFC 8058) unsubscribes straight away.
	 */
	public static function unsubscribe_page() {
		// phpcs:disable WordPress.Security.NonceVerification -- the signed token is the check; no logged-in session is involved.
		if ( ! isset( $_GET['amk_unsub'] ) ) {
			return;
		}
		$uid   = absint( $_GET['amk_unsub'] );
		$token = isset( $_GET['t'] ) ? sanitize_text_field( wp_unslash( $_GET['t'] ) ) : '';
		$post  = 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$what  = isset( $_POST['amk_do'] ) ? sanitize_key( wp_unslash( $_POST['amk_do'] ) ) : ( isset( $_POST['List-Unsubscribe'] ) ? 'off' : '' );
		// phpcs:enable
		nocache_headers();
		if ( ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex, nofollow' );
		}
		$title = __( 'Announcement emails', 'amk-platform' );
		if ( ! AMK_Security::rate_ok( 'unsub', 20, 10 * MINUTE_IN_SECONDS ) || ! self::token_ok( $uid, $token ) ) {
			wp_die( esc_html__( 'This link is not valid. Please use the link in the latest email, or log in to your account.', 'amk-platform' ), esc_html( $title ), array( 'response' => 400 ) );
		}
		$action = esc_url( self::unsubscribe_url( $uid ) );
		if ( $post && 'off' === $what ) {
			update_user_meta( $uid, self::OPTOUT, '1' );
			$msg = '<h1>' . esc_html__( 'You are unsubscribed', 'amk-platform' ) . '</h1><p>' . esc_html__( 'You will not get announcement emails any more. Important class information is still sent, and announcements still show on your dashboard.', 'amk-platform' ) . '</p>'
				. '<form method="post" action="' . $action . '"><input type="hidden" name="amk_do" value="on"><button type="submit" class="button">' . esc_html__( 'Subscribe again', 'amk-platform' ) . '</button></form>';
		} elseif ( $post && 'on' === $what ) {
			delete_user_meta( $uid, self::OPTOUT );
			$msg = '<h1>' . esc_html__( 'You are subscribed again', 'amk-platform' ) . '</h1><p>' . esc_html__( 'You will get announcement emails again.', 'amk-platform' ) . '</p>';
		} else {
			$msg = '<h1>' . esc_html__( 'Unsubscribe from announcement emails?', 'amk-platform' ) . '</h1><p>' . esc_html__( 'You will stop getting announcement emails. Important class information is still sent, and announcements still show on your dashboard.', 'amk-platform' ) . '</p>'
				. '<form method="post" action="' . $action . '"><input type="hidden" name="amk_do" value="off"><button type="submit" class="button button-primary">' . esc_html__( 'Unsubscribe', 'amk-platform' ) . '</button></form>';
		}
		$msg .= '<p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the website', 'amk-platform' ) . '</a></p>';
		wp_die( $msg, esc_html( $title ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
	}

	/* ---------------------------------------------------------------------
	 * Dashboard
	 * ------------------------------------------------------------------- */

	/**
	 * Recent announcements for a person (last 60 days, newest first).
	 *
	 * @param int $uid   User.
	 * @param int $limit How many.
	 * @return WP_Post[]
	 */
	public static function for_user( $uid, $limit = 3 ) {
		$out   = array();
		$since = time() - self::SHOW_DAYS * DAY_IN_SECONDS;
		foreach ( array_map( 'intval', (array) get_user_meta( $uid, self::INBOX, true ) ) as $id ) {
			$p = get_post( $id );
			if ( ! $p || self::PT !== $p->post_type || 'private' !== $p->post_status || ! in_array( get_post_meta( $id, '_amk_state', true ), array( 'sending', 'sent' ), true ) ) {
				continue;
			}
			if ( (int) get_post_meta( $id, '_amk_sent_at', true ) < $since ) {
				continue;
			}
			$out[] = $p;
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * The dashboard box.
	 *
	 * @param int $uid User.
	 * @return string HTML
	 */
	public static function dashboard_html( $uid ) {
		$list = self::for_user( $uid );
		if ( ! $list ) {
			return '';
		}
		$html = '<section class="amk-ann" aria-labelledby="amk-ann-h"><h2 class="amk-dash__h" id="amk-ann-h">' . esc_html__( 'Announcements', 'amk-platform' ) . '</h2><ul class="amk-ann__list">';
		foreach ( $list as $p ) {
			$important = 'important' === get_post_meta( $p->ID, '_amk_kind', true );
			$html     .= '<li class="amk-ann__item' . ( $important ? ' is-important' : '' ) . '"><div class="amk-ann__top"><strong class="amk-ann__title">' . esc_html( $p->post_title ) . '</strong><span class="amk-ann__date">' . esc_html( wp_date( 'j M Y', (int) get_post_meta( $p->ID, '_amk_sent_at', true ) ) ) . '</span></div>';
			if ( $important ) {
				$html .= '<span class="amk-ann__tag">' . esc_html__( 'Important class information', 'amk-platform' ) . '</span>';
			}
			$html .= '<div class="amk-ann__text">' . wpautop( esc_html( $p->post_content ) ) . '</div></li>';
		}
		return $html . '</ul></section>';
	}

	/* ---------------------------------------------------------------------
	 * Studio REST
	 * ------------------------------------------------------------------- */

	/**
	 * Register the routes.
	 */
	public static function routes() {
		$id  = '(?P<id>\d+)';
		$map = array(
			array( '/announcements', WP_REST_Server::READABLE, 'index', '' ),
			array( '/announcements', WP_REST_Server::CREATABLE, 'create', 'write' ),
			array( '/announcements/count', WP_REST_Server::CREATABLE, 'count_route', 'check' ),
			array( '/announcements/' . $id . '/cancel', WP_REST_Server::CREATABLE, 'cancel', 'write' ),
			array( '/announcements/' . $id, WP_REST_Server::DELETABLE, 'delete', 'write' ),
			array( '/announcements/' . $id . '/restore', WP_REST_Server::CREATABLE, 'restore', 'write' ),
		);
		foreach ( $map as $m ) {
			register_rest_route(
				AMK_Studio_API::NS,
				$m[0],
				array(
					'methods'             => $m[1],
					'callback'            => array( __CLASS__, $m[2] ),
					'permission_callback' => AMK_Studio_API::perm( self::CAP, $m[3] ),
				)
			);
		}
	}

	/**
	 * An announcement for the history list.
	 *
	 * @param WP_Post $p Post.
	 * @return array
	 */
	public static function row( $p ) {
		$state  = (string) get_post_meta( $p->ID, '_amk_state', true );
		$states = self::states();
		$at     = (int) get_post_meta( $p->ID, '_amk_send_at', true );
		$sent   = (int) get_post_meta( $p->ID, '_amk_sent_at', true );
		return array(
			'id'            => $p->ID,
			'subject'       => $p->post_title,
			'message'       => $p->post_content,
			'audience'      => (string) get_post_meta( $p->ID, '_amk_audience', true ),
			'audienceLabel' => self::audience_label( (string) get_post_meta( $p->ID, '_amk_audience', true ), (int) get_post_meta( $p->ID, '_amk_group', true ) ),
			'important'     => 'important' === get_post_meta( $p->ID, '_amk_kind', true ),
			'state'         => $state,
			'stateLabel'    => isset( $states[ $state ] ) ? $states[ $state ] : '',
			'when'          => $sent ? wp_date( 'j M Y, g:i a', $sent ) : ( $at ? wp_date( 'j M Y, g:i a', $at ) : '' ),
			'people'        => count( (array) get_post_meta( $p->ID, '_amk_recipients', true ) ),
			'emails'        => (int) get_post_meta( $p->ID, '_amk_emails', true ),
			'sent'          => (int) get_post_meta( $p->ID, '_amk_sent', true ),
			'failed'        => (int) get_post_meta( $p->ID, '_amk_failed', true ),
			'left'          => count( (array) get_post_meta( $p->ID, '_amk_queue', true ) ),
			'optedOut'      => (int) get_post_meta( $p->ID, '_amk_opted_out', true ),
		);
	}

	/**
	 * GET /announcements?page=.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function index( $req ) {
		self::catch_up();
		$page   = max( 1, absint( $req->get_param( 'page' ) ) );
		$q      = new WP_Query(
			array(
				'post_type'      => self::PT,
				'post_status'    => 'private',
				'posts_per_page' => self::PER_PAGE,
				'paged'          => $page,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$items  = array();
		foreach ( $q->posts as $p ) {
			$items[] = self::row( $p );
		}
		$groups = array();
		foreach ( AMK_LMS::class_groups() as $g ) {
			$groups[] = array(
				'id'    => $g->ID,
				'title' => $g->post_title,
			);
		}
		return rest_ensure_response(
			array(
				'items'     => $items,
				'page'      => $page,
				'pages'     => max( 1, (int) $q->max_num_pages ),
				'total'     => (int) $q->found_posts,
				'groups'    => $groups,
				'audiences' => self::audiences(),
				'timezone'  => wp_timezone_string(),
			)
		);
	}

	/**
	 * Check the audience part of a request.
	 *
	 * @param array $p Params.
	 * @return array|WP_Error audience, group
	 */
	private static function audience_of( $p ) {
		$audience = isset( $p['audience'] ) ? sanitize_key( (string) $p['audience'] ) : '';
		if ( ! isset( self::audiences()[ $audience ] ) ) {
			return AMK_Studio_API::invalid( 'audience', __( 'Choose who gets this announcement.', 'amk-platform' ) );
		}
		$group = 0;
		if ( 'group' === $audience || 'group_parents' === $audience ) {
			$group = isset( $p['group'] ) ? absint( $p['group'] ) : 0;
			if ( ! $group || 'amk_class_group' !== get_post_type( $group ) || 'publish' !== get_post_status( $group ) ) {
				return AMK_Studio_API::invalid( 'group', __( 'Choose the class group.', 'amk-platform' ) );
			}
		}
		return array( $audience, $group );
	}

	/**
	 * POST /announcements/count {audience, group, important}: who it would reach.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function count_route( $req ) {
		$p = (array) $req->get_json_params();
		$a = self::audience_of( $p );
		if ( is_wp_error( $a ) ) {
			return $a;
		}
		return rest_ensure_response( self::count( $a[0], $a[1], ! empty( $p['important'] ) ) );
	}

	/**
	 * POST /announcements {subject, message, audience, group, important, when: now|later, sendAt: 'Y-m-d H:i' site time}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create( $req ) {
		$p       = (array) $req->get_json_params();
		$subject = mb_substr( trim( sanitize_text_field( isset( $p['subject'] ) ? (string) $p['subject'] : '' ) ), 0, 120 );
		$message = trim( sanitize_textarea_field( isset( $p['message'] ) ? (string) $p['message'] : '' ) );
		if ( '' === $subject ) {
			return AMK_Studio_API::invalid( 'subject', __( 'Give the announcement a subject. It is the email\'s subject line too.', 'amk-platform' ) );
		}
		if ( '' === $message ) {
			return AMK_Studio_API::invalid( 'message', __( 'Write the message.', 'amk-platform' ) );
		}
		if ( mb_strlen( $message ) > 5000 ) {
			return AMK_Studio_API::invalid( 'message', __( 'Keep the message under 5,000 characters.', 'amk-platform' ) );
		}
		$a = self::audience_of( $p );
		if ( is_wp_error( $a ) ) {
			return $a;
		}
		list( $audience, $group ) = $a;
		$important                = ! empty( $p['important'] );
		$c                        = self::count( $audience, $group, $important );
		if ( ! $c['people'] ) {
			return AMK_Studio_API::invalid( 'audience', __( 'No one would get this announcement: there is no one in that audience yet.', 'amk-platform' ) );
		}
		$later = isset( $p['when'] ) && 'later' === $p['when'];
		$at    = time();
		if ( $later ) {
			$raw = isset( $p['sendAt'] ) ? str_replace( 'T', ' ', (string) $p['sendAt'] ) : '';
			$dt  = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $raw, wp_timezone() );
			if ( ! $dt || $dt->format( 'Y-m-d H:i' ) !== $raw ) {
				return AMK_Studio_API::invalid( 'sendAt', __( 'Choose the date and time to send it.', 'amk-platform' ) );
			}
			$at = $dt->getTimestamp();
			if ( $at <= time() + 60 ) {
				return AMK_Studio_API::invalid( 'sendAt', __( 'Choose a time that is still to come, or send it now.', 'amk-platform' ) );
			}
			if ( $at > time() + self::MAX_DAYS * DAY_IN_SECONDS ) {
				/* translators: %d: days */
				return AMK_Studio_API::invalid( 'sendAt', sprintf( __( 'Announcements can be scheduled up to %d days ahead.', 'amk-platform' ), self::MAX_DAYS ) );
			}
		}
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => self::PT,
					'post_status'  => 'private',
					'post_title'   => $subject,
					'post_content' => $message,
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return new WP_Error( 'amk_save', __( 'The announcement could not be saved. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		update_post_meta( $id, '_amk_audience', $audience );
		update_post_meta( $id, '_amk_group', $group );
		update_post_meta( $id, '_amk_kind', $important ? 'important' : 'info' );
		update_post_meta( $id, '_amk_send_at', $at );
		update_post_meta( $id, '_amk_state', 'scheduled' );
		update_post_meta( $id, '_amk_author', get_current_user_id() );
		if ( $later ) {
			wp_schedule_single_event( $at, 'amk_announce_send', array( (int) $id ) );
			/* translators: %s: date and time */
			$msg = sprintf( __( 'Scheduled for %s.', 'amk-platform' ), wp_date( 'l j F, g:i a', $at ) );
		} else {
			self::start( $id );
			$row = self::row( get_post( $id ) );
			/* translators: 1: people, 2: emails sent */
			$msg = sprintf( _n( 'Sent to %1$d person (%2$d email so far).', 'Sent to %1$d people (%2$d emails so far).', $row['people'], 'amk-platform' ), $row['people'], $row['sent'] );
			if ( $row['left'] ) {
				$msg .= ' ' . __( 'The rest of the emails go out over the next few minutes.', 'amk-platform' );
			}
		}
		return rest_ensure_response(
			array(
				'item'    => self::row( get_post( $id ) ),
				'message' => $msg,
			)
		);
	}

	/**
	 * An announcement, or an error.
	 *
	 * @param int  $id      Announcement.
	 * @param bool $trashed Allow trashed.
	 * @return WP_Post|WP_Error
	 */
	private static function get_one( $id, $trashed = false ) {
		$p = get_post( (int) $id );
		if ( ! $p || self::PT !== $p->post_type || ( ! $trashed && 'trash' === $p->post_status ) ) {
			return new WP_Error( 'amk_missing', __( 'That announcement could not be found. It may have been deleted.', 'amk-platform' ), array( 'status' => 404 ) );
		}
		return $p;
	}

	/**
	 * POST /announcements/{id}/cancel: a scheduled announcement is not sent.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function cancel( $req ) {
		$p = self::get_one( $req['id'] );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		if ( 'scheduled' !== get_post_meta( $p->ID, '_amk_state', true ) ) {
			return AMK_Studio_API::invalid( 'state', __( 'Only a scheduled announcement can be cancelled. This one has already been sent.', 'amk-platform' ) );
		}
		wp_clear_scheduled_hook( 'amk_announce_send', array( (int) $p->ID ) );
		update_post_meta( $p->ID, '_amk_state', 'cancelled' );
		return rest_ensure_response( array( 'item' => self::row( $p ) ) );
	}

	/**
	 * DELETE /announcements/{id}: off the history and the dashboards (undo: restore). Emails already sent stay sent.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete( $req ) {
		$p = self::get_one( $req['id'] );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$state = get_post_meta( $p->ID, '_amk_state', true );
		if ( 'scheduled' === $state || 'sending' === $state ) {
			return AMK_Studio_API::invalid( 'state', 'sending' === $state ? __( 'This announcement is still being sent. Delete it when sending has finished.', 'amk-platform' ) : __( 'Cancel the announcement before deleting it.', 'amk-platform' ) );
		}
		wp_trash_post( $p->ID );
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/**
	 * POST /announcements/{id}/restore.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function restore( $req ) {
		$p = self::get_one( $req['id'], true );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		if ( 'trash' === $p->post_status ) {
			AMK_Studio_API::untrash( $p->ID );
		}
		return rest_ensure_response( array( 'item' => self::row( get_post( $p->ID ) ) ) );
	}
}
