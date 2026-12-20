<?php
/**
 * AMK Studio REST API: students, their progress, private folders, accounts and parents.
 *
 * Every route uses AMK_Studio_API::perm(): logged in, REST nonce, manage_amk_students, rate limit on changes.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Students for AMK Studio.
 */
class AMK_Studio_People {

	const PER_PAGE  = 20;
	const MAX_SCAN  = 2000;
	const IMPORT_MAX = 500;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public static function routes() {
		$id  = '(?P<id>\d+)';
		$r   = WP_REST_Server::READABLE;
		$w   = WP_REST_Server::CREATABLE;
		$d   = WP_REST_Server::DELETABLE;
		$cap = 'manage_amk_students';
		$map = array(
			array( '/students', $r, 'students', '' ),
			array( '/students', $w, 'create_student', 'write' ),
			array( '/students/export', $r, 'export', '' ),
			array( '/students/import', $w, 'import', 'upload' ),
			array( '/students/' . $id, $r, 'student', '' ),
			array( '/students/' . $id, $w, 'update_student', 'write' ),
			array( '/students/' . $id . '/progress', $r, 'progress', '' ),
			array( '/students/' . $id . '/lessons/(?P<lesson>\d+)', $w, 'lesson_action', 'write' ),
			array( '/students/' . $id . '/access', $w, 'access', 'write' ),
			array( '/students/' . $id . '/password', $w, 'password', 'write' ),
			array( '/students/' . $id . '/parents', $w, 'add_parent', 'write' ),
			array( '/students/' . $id . '/parents/(?P<parent>\d+)', $d, 'remove_parent', 'write' ),
			array( '/students/' . $id . '/files', $r, 'files', '' ),
			array( '/students/' . $id . '/files', $w, 'upload', 'upload' ),
			array( '/folder-files/' . $id, $w, 'feedback', 'write' ),
			array( '/folder-files/' . $id, $d, 'delete_file', 'write' ),
			array( '/parents', $r, 'parents', '' ),
		);
		foreach ( $map as $m ) {
			register_rest_route(
				AMK_Studio_API::NS,
				$m[0],
				array(
					'methods'             => $m[1],
					'callback'            => array( __CLASS__, $m[2] ),
					'permission_callback' => AMK_Studio_API::perm( $cap, $m[3] ),
				)
			);
		}
	}

	/* ---------------------------------------------------------------------
	 * Shapes
	 * ------------------------------------------------------------------- */

	/**
	 * Initials for an avatar.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function initials( $name ) {
		$parts = preg_split( '/\s+/', trim( (string) $name ) );
		$out   = '';
		foreach ( array_slice( array_filter( $parts ), 0, 2 ) as $p ) {
			$out .= mb_strtoupper( mb_substr( $p, 0, 1 ) );
		}
		return '' !== $out ? $out : '?';
	}

	/**
	 * A student or parent account Studio may manage, or an error.
	 *
	 * @param int  $id          User.
	 * @param bool $parent_okay Parents allowed too.
	 * @return WP_User|WP_Error
	 */
	private static function member( $id, $parent_okay = false ) {
		$u = get_userdata( (int) $id );
		if ( ! $u || ! AMK_Students::manageable( $u->ID ) || ( ! $parent_okay && AMK_Access::is_parent( $u->ID ) ) ) {
			return new WP_Error( 'amk_missing', __( 'That student could not be found. The account may have been removed.', 'amk-platform' ), array( 'status' => 404 ) );
		}
		return $u;
	}

	/**
	 * Membership in plain words.
	 *
	 * @param int $uid User.
	 * @return array key, label, tone, detail, manual, end, sub, subUrl
	 */
	public static function membership( $uid ) {
		$sub    = AMK_Subscriptions::driver()->user_status( $uid );
		$manual = AMK_Access::manual_active( $uid );
		$end    = (string) get_user_meta( $uid, 'amk_manual_end', true );
		$out    = array(
			'manual' => $manual,
			'end'    => $manual ? $end : '',
			'sub'    => $sub,
			'subUrl' => self::subscription_url( $uid ),
		);
		if ( AMK_Access::is_parent( $uid ) ) {
			return $out + array(
				'key'    => 'parent',
				'label'  => __( 'Parent', 'amk-platform' ),
				'tone'   => 'grey',
				'detail' => '',
			);
		}
		if ( AMK_Access::is_student( $uid ) ) {
			if ( 'active' === $sub ) {
				$detail = $manual ? __( 'Paid membership, also given free access by hand.', 'amk-platform' ) : __( 'Paid membership.', 'amk-platform' );
				return $out + array(
					'key'    => 'member',
					'label'  => __( 'Active member', 'amk-platform' ),
					'tone'   => 'teal',
					'detail' => $detail,
				);
			}
			if ( $manual ) {
				return $out + array(
					'key'    => 'member',
					/* translators: %s: date */
					'label'  => $end ? sprintf( __( 'Free access until %s', 'amk-platform' ), wp_date( 'j M Y', strtotime( $end . ' 12:00:00' ) ) ) : __( 'Free access', 'amk-platform' ),
					'tone'   => 'teal',
					'detail' => $end ? __( 'Given by hand. Access ends after this date.', 'amk-platform' ) : __( 'Given by hand, with no end date.', 'amk-platform' ),
				);
			}
			return $out + array(
				'key'    => 'member',
				'label'  => __( 'Member (grace period)', 'amk-platform' ),
				'tone'   => 'gold',
				'detail' => __( 'The last payment did not go through. Access continues for the grace period set in AMK Settings.', 'amk-platform' ),
			);
		}
		if ( in_array( $sub, array( 'on-hold', 'pending' ), true ) ) {
			return $out + array(
				'key'    => 'problem',
				'label'  => __( 'Payment failed', 'amk-platform' ),
				'tone'   => 'red',
				'detail' => __( 'The membership payment did not go through, so the account has no student access.', 'amk-platform' ),
			);
		}
		if ( in_array( $sub, array( 'cancelled', 'expired' ), true ) ) {
			return $out + array(
				'key'    => 'free',
				'label'  => __( 'Membership ended', 'amk-platform' ),
				'tone'   => 'grey',
				'detail' => __( 'The paid membership was cancelled or has ended.', 'amk-platform' ),
			);
		}
		return $out + array(
			'key'    => 'free',
			'label'  => __( 'Free account', 'amk-platform' ),
			'tone'   => 'navy',
			'detail' => __( 'Can use free courses and resources only.', 'amk-platform' ),
		);
	}

	/**
	 * Where staff can see a member's subscription (or '' when there is none to show).
	 *
	 * @param int $uid User.
	 * @return string
	 */
	private static function subscription_url( $uid ) {
		$driver = AMK_Subscriptions::driver();
		if ( 'stripe_billing' === $driver->id() ) {
			$sub = (string) get_user_meta( $uid, 'amk_stripe_sub', true );
			return preg_match( '/^sub_[A-Za-z0-9]+$/', $sub ) ? 'https://dashboard.stripe.com/subscriptions/' . $sub : '';
		}
		if ( 'none' === $driver->user_status( $uid ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return '';
		}
		$hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		return esc_url_raw( $hpos ? admin_url( 'admin.php?page=wc-orders&_customer_user=' . (int) $uid ) : admin_url( 'edit.php?post_type=shop_order&_customer_user=' . (int) $uid ) );
	}

	/**
	 * Class group names of a user.
	 *
	 * @param int $uid User.
	 * @return string[]
	 */
	private static function group_names( $uid ) {
		$out = array();
		foreach ( AMK_Access::groups_of( $uid ) as $g ) {
			if ( 'amk_class_group' === get_post_type( $g ) ) {
				$out[] = get_the_title( $g );
			}
		}
		return $out;
	}

	/**
	 * Files waiting for review, per student.
	 *
	 * @return array student_id => count
	 */
	private static function awaiting_by_student() {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT student_id, COUNT(*) AS n FROM {$wpdb->prefix}amk_files WHERE status = 'awaiting' GROUP BY student_id" ); // phpcs:ignore WordPress.DB
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->student_id ] = (int) $r->n;
		}
		return $out;
	}

	/**
	 * Progress over every course a student has started.
	 *
	 * @param int $uid User.
	 * @return array done, lessons, percent, skipped, text
	 */
	public static function progress_summary( $uid ) {
		$f    = AMK_Progress::filters( array() );
		$done = 0;
		$all  = 0;
		$skip = 0;
		foreach ( AMK_Progress::courses_of( $uid, $f ) as $c ) {
			$s     = AMK_Progress::summary( AMK_Progress::lessons( $uid, $c ) );
			$done += $s['done'];
			$all  += $s['lessons'];
			$skip += $s['skipped'];
		}
		$pct = $all ? (int) floor( $done * 100 / $all ) : 0;
		return array(
			'done'    => $done,
			'lessons' => $all,
			'percent' => $pct,
			'skipped' => $skip,
			/* translators: 1: lessons completed, 2: lessons in the courses started */
			'text'    => $all ? sprintf( __( '%1$d of %2$d lessons completed', 'amk-platform' ), $done, $all ) : __( 'No lessons started yet', 'amk-platform' ),
		);
	}

	/**
	 * What needs doing for a student (short phrases).
	 *
	 * @param int   $uid      User.
	 * @param array $awaiting student => files waiting.
	 * @param array $mem      membership().
	 * @param array $progress progress_summary().
	 * @return array review (int), attention (bool), list (string[])
	 */
	private static function needs( $uid, $awaiting, $mem, $progress ) {
		$list   = array();
		$review = isset( $awaiting[ $uid ] ) ? $awaiting[ $uid ] : 0;
		$alert  = false;
		if ( $review ) {
			/* translators: %d: number of files */
			$list[] = sprintf( _n( '%d file to review', '%d files to review', $review, 'amk-platform' ), $review );
		}
		if ( 'problem' === $mem['key'] ) {
			$list[] = __( 'Payment failed', 'amk-platform' );
			$alert  = true;
		}
		if ( $mem['manual'] && $mem['end'] ) {
			$days = (int) floor( ( strtotime( $mem['end'] . ' 23:59:59' ) - current_time( 'timestamp' ) ) / DAY_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- local dates.
			if ( $days <= 14 ) {
				/* translators: %s: date */
				$list[] = sprintf( __( 'Free access ends %s', 'amk-platform' ), wp_date( 'j M', strtotime( $mem['end'] . ' 12:00:00' ) ) );
				$alert  = true;
			}
		}
		if ( $progress['skipped'] ) {
			/* translators: %d: number of lessons */
			$list[] = sprintf( _n( '⚠ %d skipped lesson', '⚠ %d skipped lessons', $progress['skipped'], 'amk-platform' ), $progress['skipped'] );
			$alert  = true;
		}
		return array(
			'review'    => $review,
			'attention' => $alert,
			'list'      => $list,
		);
	}

	/**
	 * A row of the students list.
	 *
	 * @param WP_User $u        User.
	 * @param array   $awaiting student => files.
	 * @return array
	 */
	private static function row( $u, $awaiting ) {
		$mem  = self::membership( $u->ID );
		$prog = self::progress_summary( $u->ID );
		$need = self::needs( $u->ID, $awaiting, $mem, $prog );
		return array(
			'id'        => $u->ID,
			'name'      => $u->display_name,
			'email'     => $u->user_email,
			'initials'  => self::initials( $u->display_name ),
			'groups'    => self::group_names( $u->ID ),
			'mem'       => array(
				'key'   => $mem['key'],
				'label' => $mem['label'],
				'tone'  => $mem['tone'],
			),
			'progress'  => $prog,
			'needs'     => $need['list'],
			'review'    => $need['review'],
			'attention' => $need['attention'],
		);
	}

	/**
	 * Every student and free account matching a search (ids, sorted by name).
	 *
	 * @param string $search Search.
	 * @return WP_User[]
	 */
	private static function all_members( $search ) {
		$args = array(
			'role__in' => array( 'amk_student', 'amk_free', 'customer', 'subscriber' ),
			'orderby'  => 'display_name',
			'order'    => 'ASC',
			'number'   => self::MAX_SCAN,
			'fields'   => 'all',
		);
		if ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
		}
		$out = array();
		foreach ( get_users( $args ) as $u ) {
			if ( AMK_Students::manageable( $u->ID ) && ! AMK_Access::is_parent( $u->ID ) ) {
				$out[] = $u;
			}
		}
		return $out;
	}

	/**
	 * Students matching a filter, with the counts for each filter.
	 *
	 * @param string $filter all|members|free|review|attention|group-{id}.
	 * @param string $search Search.
	 * @return array rows (full rows, unpaged), counts
	 */
	private static function filtered( $filter, $search ) {
		$awaiting = self::awaiting_by_student();
		$rows     = array();
		$counts   = array(
			'all'       => 0,
			'members'   => 0,
			'free'      => 0,
			'review'    => 0,
			'attention' => 0,
		);
		$group    = 0 === strpos( $filter, 'group-' ) ? absint( substr( $filter, 6 ) ) : 0;
		foreach ( self::all_members( $search ) as $u ) {
			$row = self::row( $u, $awaiting );
			++$counts['all'];
			$counts['members']   += 'member' === $row['mem']['key'] ? 1 : 0;
			$counts['free']      += 'member' !== $row['mem']['key'] ? 1 : 0;
			$counts['review']    += $row['review'] ? 1 : 0;
			$counts['attention'] += $row['attention'] ? 1 : 0;
			$keep = 'all' === $filter
				|| ( 'members' === $filter && 'member' === $row['mem']['key'] )
				|| ( 'free' === $filter && 'member' !== $row['mem']['key'] )
				|| ( 'review' === $filter && $row['review'] )
				|| ( 'attention' === $filter && $row['attention'] )
				|| ( $group && in_array( $group, AMK_Access::groups_of( $u->ID ), true ) );
			if ( $keep ) {
				$rows[] = $row;
			}
		}
		return array( $rows, $counts );
	}

	/**
	 * The filter asked for (only known values).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return string
	 */
	private static function filter_of( $req ) {
		$f = sanitize_key( (string) $req->get_param( 'filter' ) );
		if ( preg_match( '/^group-\d+$/', $f ) || in_array( $f, array( 'members', 'free', 'review', 'attention' ), true ) ) {
			return $f;
		}
		return 'all';
	}

	/**
	 * Class groups to choose from.
	 *
	 * @return array id, name
	 */
	private static function groups() {
		$out = array();
		foreach ( AMK_LMS::class_groups() as $g ) {
			$out[] = array(
				'id'   => $g->ID,
				'name' => get_the_title( $g ),
			);
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * List, export
	 * ------------------------------------------------------------------- */

	/**
	 * GET /students?filter=&search=&page=.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function students( $req ) {
		$search          = sanitize_text_field( (string) $req->get_param( 'search' ) );
		$filter          = self::filter_of( $req );
		list( $rows, $c ) = self::filtered( $filter, mb_substr( $search, 0, 80 ) );
		$page            = max( 1, (int) $req->get_param( 'page' ) );
		$pages           = max( 1, (int) ceil( count( $rows ) / self::PER_PAGE ) );
		$page            = min( $page, $pages );
		return rest_ensure_response(
			array(
				'rows'    => array_slice( $rows, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE ),
				'total'   => count( $rows ),
				'page'    => $page,
				'pages'   => $pages,
				'counts'  => $c,
				'groups'  => self::groups(),
				'filter'  => $filter,
				'parents' => count( get_users( array( 'role' => 'amk_parent', 'fields' => 'ID', 'number' => self::MAX_SCAN ) ) ),
			)
		);
	}

	/**
	 * GET /students/export?filter=&search=: CSV text (cells guarded against spreadsheet formulas).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function export( $req ) {
		list( $rows ) = self::filtered( self::filter_of( $req ), mb_substr( sanitize_text_field( (string) $req->get_param( 'search' ) ), 0, 80 ) );
		$out          = array();
		foreach ( $rows as $r ) {
			$out[] = array(
				$r['name'],
				$r['email'],
				$r['mem']['label'],
				implode( '; ', $r['groups'] ),
				$r['progress']['lessons'] ? $r['progress']['done'] . '/' . $r['progress']['lessons'] : '',
				$r['progress']['lessons'] ? $r['progress']['percent'] . '%' : '',
				implode( '; ', $r['needs'] ),
			);
		}
		return rest_ensure_response(
			array(
				'filename' => 'amk-students-' . gmdate( 'Y-m-d' ) . '.csv',
				'csv'      => amk_build_csv( array( 'Name', 'Email', 'Membership', 'Class groups', 'Lessons completed', 'Completed %', 'Needs' ), $out ),
				'count'    => count( $out ),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * One student
	 * ------------------------------------------------------------------- */

	/**
	 * Everything about one student for the detail panel.
	 *
	 * @param WP_User $u User.
	 * @return array
	 */
	public static function detail( $u ) {
		$parents = array();
		foreach ( AMK_Access::parents_of( $u->ID ) as $pid ) {
			$p = get_userdata( $pid );
			if ( $p ) {
				$parents[] = array(
					'id'    => $p->ID,
					'name'  => $p->display_name,
					'email' => $p->user_email,
				);
			}
		}
		$mem  = self::membership( $u->ID );
		$prog = self::progress_summary( $u->ID );
		$need = self::needs( $u->ID, self::awaiting_by_student(), $mem, $prog );
		return array(
			'id'          => $u->ID,
			'name'        => $u->display_name,
			'first'       => (string) $u->first_name,
			'last'        => (string) $u->last_name,
			'email'       => $u->user_email,
			'initials'    => self::initials( $u->display_name ),
			'groups'      => AMK_Access::groups_of( $u->ID ),
			'groupNames'  => self::group_names( $u->ID ),
			'mem'         => $mem,
			'parents'     => $parents,
			'parentEmail' => (string) get_user_meta( $u->ID, 'amk_parent_email', true ),
			'notes'       => (string) get_user_meta( $u->ID, 'amk_staff_notes', true ),
			'joined'      => wp_date( 'j M Y', strtotime( $u->user_registered . ' UTC' ) ),
			'progress'    => $prog,
			'needs'       => $need['list'],
			'review'      => $need['review'],
			'allGroups'   => self::groups(),
		);
	}

	/**
	 * GET /students/{id}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function student( $req ) {
		$u = self::member( $req['id'] );
		return is_wp_error( $u ) ? $u : rest_ensure_response( self::detail( $u ) );
	}

	/**
	 * Check and clean the account fields sent.
	 *
	 * @param WP_REST_Request $req Request.
	 * @param int             $uid User being changed (0 for a new one).
	 * @return array|WP_Error Fields present.
	 */
	private static function account_fields( $req, $uid ) {
		$p   = $req->get_json_params();
		$p   = is_array( $p ) ? $p : $req->get_params();
		$out = array();
		foreach ( array( 'first', 'last' ) as $k ) {
			if ( array_key_exists( $k, $p ) ) {
				$v = trim( sanitize_text_field( (string) $p[ $k ] ) );
				if ( 'first' === $k && '' === $v ) {
					return AMK_Studio_API::invalid( 'first', __( 'Type the student\'s first name.', 'amk-platform' ) );
				}
				if ( mb_strlen( $v ) > 60 ) {
					return AMK_Studio_API::invalid( $k, __( 'Keep names under 60 characters.', 'amk-platform' ) );
				}
				$out[ $k ] = $v;
			}
		}
		if ( array_key_exists( 'email', $p ) ) {
			$e = strtolower( trim( (string) $p['email'] ) );
			if ( ! is_email( $e ) ) {
				return AMK_Studio_API::invalid( 'email', __( 'Type a full email address, like name@example.com.', 'amk-platform' ) );
			}
			$owner = email_exists( $e );
			if ( $owner && (int) $owner !== (int) $uid ) {
				return AMK_Studio_API::invalid( 'email', __( 'Another account already uses this email address.', 'amk-platform' ) );
			}
			$out['email'] = sanitize_email( $e );
		}
		if ( array_key_exists( 'groups', $p ) ) {
			$valid = array_map( 'intval', wp_list_pluck( AMK_LMS::class_groups(), 'ID' ) );
			$ids   = array_values( array_unique( array_map( 'absint', (array) $p['groups'] ) ) );
			if ( array_diff( $ids, $valid ) ) {
				return AMK_Studio_API::invalid( 'groups', __( 'Choose class groups from the list.', 'amk-platform' ) );
			}
			$out['groups'] = $ids;
		}
		if ( array_key_exists( 'notes', $p ) ) {
			$n = sanitize_textarea_field( (string) $p['notes'] );
			if ( mb_strlen( $n ) > 5000 ) {
				return AMK_Studio_API::invalid( 'notes', __( 'Notes can be up to 5,000 characters.', 'amk-platform' ) );
			}
			$out['notes'] = $n;
		}
		return $out;
	}

	/**
	 * POST /students/{id} {first, last, email, groups, notes}: answers the old values for Undo.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_student( $req ) {
		$u = self::member( $req['id'] );
		if ( is_wp_error( $u ) ) {
			return $u;
		}
		$f = self::account_fields( $req, $u->ID );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		$before = array();
		$user   = array( 'ID' => $u->ID );
		if ( isset( $f['first'] ) || isset( $f['last'] ) ) {
			$before['first']      = (string) $u->first_name;
			$before['last']       = (string) $u->last_name;
			$first                = isset( $f['first'] ) ? $f['first'] : (string) $u->first_name;
			$last                 = isset( $f['last'] ) ? $f['last'] : (string) $u->last_name;
			$user['first_name']   = $first;
			$user['last_name']    = $last;
			$user['display_name'] = trim( $first . ' ' . $last );
		}
		if ( isset( $f['email'] ) && $f['email'] !== $u->user_email ) {
			$before['email']    = $u->user_email;
			$user['user_email'] = $f['email'];
		}
		if ( count( $user ) > 1 ) {
			$res = wp_update_user( $user );
			if ( is_wp_error( $res ) ) {
				return new WP_Error( 'amk_save', __( 'The account could not be saved. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
			}
		}
		if ( isset( $f['groups'] ) ) {
			$before['groups'] = AMK_Access::groups_of( $u->ID );
			AMK_Students::set_groups( $u->ID, $f['groups'] );
		}
		if ( isset( $f['notes'] ) ) {
			$before['notes'] = (string) get_user_meta( $u->ID, 'amk_staff_notes', true );
			update_user_meta( $u->ID, 'amk_staff_notes', $f['notes'] );
		}
		return rest_ensure_response(
			array(
				'student' => self::detail( get_userdata( $u->ID ) ),
				'before'  => $before,
			)
		);
	}

	/**
	 * POST /students/{id}/access {op: give|remove|restore, until, manual}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function access( $req ) {
		$u = self::member( $req['id'] );
		if ( is_wp_error( $u ) ) {
			return $u;
		}
		$op     = sanitize_key( (string) $req->get_param( 'op' ) );
		$until  = trim( (string) $req->get_param( 'until' ) );
		$before = array(
			'manual' => (bool) get_user_meta( $u->ID, 'amk_manual_enrolled', true ),
			'until'  => (string) get_user_meta( $u->ID, 'amk_manual_end', true ),
		);
		if ( 'give' === $op || ( 'restore' === $op && $req->get_param( 'manual' ) ) ) {
			if ( '' !== $until ) {
				$dt = DateTimeImmutable::createFromFormat( '!Y-m-d', $until, wp_timezone() );
				if ( ! $dt || $dt->format( 'Y-m-d' ) !== $until ) {
					return AMK_Studio_API::invalid( 'until', __( 'Choose a date from the calendar.', 'amk-platform' ) );
				}
				if ( 'give' === $op && $until < wp_date( 'Y-m-d' ) ) {
					return AMK_Studio_API::invalid( 'until', __( 'Choose today or a later date.', 'amk-platform' ) );
				}
			}
			AMK_Students::enrol( $u->ID, $until );
		} elseif ( 'remove' === $op || 'restore' === $op ) {
			AMK_Students::unenrol( $u->ID );
		} else {
			return AMK_Studio_API::invalid( 'op', __( 'Sorry, that did not work. Please try again.', 'amk-platform' ) );
		}
		$mem = self::membership( $u->ID );
		if ( 'remove' === $op ) {
			$msg = 'member' === $mem['key'] ? __( 'Free access removed. They still have access through their paid membership.', 'amk-platform' ) : __( 'Access removed. The account is now a free account.', 'amk-platform' );
		} elseif ( 'give' === $op ) {
			/* translators: %s: date */
			$msg = '' !== $until ? sprintf( __( 'Free access given until %s.', 'amk-platform' ), wp_date( 'j M Y', strtotime( $until . ' 12:00:00' ) ) ) : __( 'Free access given, with no end date.', 'amk-platform' );
		} else {
			$msg = __( 'Undone.', 'amk-platform' );
		}
		return rest_ensure_response(
			array(
				'student' => self::detail( get_userdata( $u->ID ) ),
				'before'  => $before,
				'message' => $msg,
			)
		);
	}

	/**
	 * POST /students/{id}/password: WordPress's "set a new password" email.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function password( $req ) {
		$u = self::member( $req['id'], true );
		if ( is_wp_error( $u ) ) {
			return $u;
		}
		if ( ! AMK_Security::rate_ok( 'studio_reset', 3, HOUR_IN_SECONDS, 'u' . $u->ID ) ) {
			return new WP_Error( 'amk_rate', __( 'A password email was sent to this account several times in the last hour. Please wait before sending another.', 'amk-platform' ), array( 'status' => 429 ) );
		}
		$res = retrieve_password( $u->user_login );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'amk_mail', __( 'The email could not be sent. Check AMK Settings → Email delivery, then try again.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		/* translators: %s: email address */
		return rest_ensure_response( array( 'message' => sprintf( __( 'Password email sent to %s.', 'amk-platform' ), $u->user_email ) ) );
	}

	/**
	 * POST /students/{id}/parents {email} or {id} (Undo).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function add_parent( $req ) {
		$u = self::member( $req['id'] );
		if ( is_wp_error( $u ) ) {
			return $u;
		}
		$pid = absint( $req->get_param( 'parent' ) );
		if ( $pid ) {
			$p = get_userdata( $pid );
			if ( ! $p || ! AMK_Access::is_parent( $pid ) || ! AMK_Students::manageable( $pid ) ) {
				return AMK_Studio_API::invalid( 'email', __( 'That parent account could not be found.', 'amk-platform' ) );
			}
			AMK_Access::link_parent( $pid, $u->ID );
		} else {
			$email = strtolower( trim( (string) $req->get_param( 'email' ) ) );
			if ( ! is_email( $email ) ) {
				return AMK_Studio_API::invalid( 'email', __( 'Type the parent\'s email address.', 'amk-platform' ) );
			}
			$res = AMK_Students::link_parent( $u->ID, $email );
			if ( is_wp_error( $res ) ) {
				return AMK_Studio_API::invalid( 'email', $res->get_error_message() );
			}
		}
		return rest_ensure_response( self::detail( get_userdata( $u->ID ) ) );
	}

	/**
	 * DELETE /students/{id}/parents/{parent}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function remove_parent( $req ) {
		$u = self::member( $req['id'] );
		if ( is_wp_error( $u ) ) {
			return $u;
		}
		$pid = absint( $req['parent'] );
		if ( ! in_array( $pid, AMK_Access::parents_of( $u->ID ), true ) ) {
			return new WP_Error( 'amk_missing', __( 'That parent is no longer linked.', 'amk-platform' ), array( 'status' => 404 ) );
		}
		AMK_Students::unlink_parent( $u->ID, $pid );
		return rest_ensure_response( self::detail( get_userdata( $u->ID ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Progress
	 * ------------------------------------------------------------------- */

	/**
	 * GET /students/{id}/progress: each started course with its lessons.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function progress( $req ) {
		$u = self::member( $req['id'] );
		if ( is_wp_error( $u ) ) {
			return $u;
		}
		$courses = array();
		$qall    = array();
		foreach ( AMK_Progress::courses_of( $u->ID, AMK_Progress::filters( array() ) ) as $c ) {
			$rows    = AMK_Progress::lessons( $u->ID, $c );
			$s       = AMK_Progress::summary( $rows );
			$lessons = array();
			foreach ( $rows as $r ) {
				$lessons[] = array(
					'id'        => $r['lesson'],
					'title'     => $r['title'],
					'percent'   => null === $r['percent'] ? null : (int) $r['percent'],
					'line'      => $r['video'] ? AMK_Progress::watched_text( $r['watched'], $r['length'], (int) $r['percent'] ) . ( $r['estimated'] ? ' · ' . __( 'Estimated (Drive)', 'amk-platform' ) : '' ) : __( 'No video', 'amk-platform' ),
					'watched'   => $r['watched'] > 0,
					'completed' => $r['completed'],
					'how'       => $r['completed'] ? AMK_Progress::how( $r['how'] ) : '',
					'flag'      => $r['flag'],
					'last'      => $r['last'] ? AMK_Progress::when( $r['last'] ) : '',
					'quiz'      => null === $r['quiz'] ? null : array(
						'best'   => $r['quiz']['best'],
						'passed' => $r['quiz']['passed'],
						'tries'  => $r['quiz']['tries'],
						'text'   => AMK_Progress::quiz_text( $r['quiz'] ),
					),
				);
				if ( null !== $r['quiz'] ) {
					$qall[] = $r['quiz'];
				}
			}
			$courses[] = array(
				'id'      => $c,
				'title'   => get_the_title( $c ),
				'done'    => $s['done'],
				'lessons' => $s['lessons'],
				'skipped' => $s['skipped'],
				'percent' => $s['lessons'] ? (int) floor( $s['done'] * 100 / $s['lessons'] ) : 0,
				'rows'    => $lessons,
			);
		}
		return rest_ensure_response(
			array(
				'courses'    => $courses,
				'quizzes'    => self::quiz_summary( $qall ),
				'attendance' => AMK_Attendance::summary( $u->ID, 8 ),
			)
		);
	}

	/**
	 * Quiz summary for the Progress tab.
	 *
	 * @param array $all Quiz results of the lessons shown (best, passed, tries).
	 * @return array|null quizzes, taken, passed, average, text
	 */
	private static function quiz_summary( $all ) {
		if ( ! $all ) {
			return null;
		}
		$taken  = 0;
		$passed = 0;
		$sum    = 0;
		foreach ( $all as $q ) {
			if ( $q['tries'] ) {
				++$taken;
				$sum += (int) $q['best'];
			}
			$passed += $q['passed'] ? 1 : 0;
		}
		$avg = $taken ? (int) round( $sum / $taken ) : null;
		/* translators: 1 quizzes passed 2 quizzes 3 average best score */
		$text = $taken ? sprintf( __( '%1$d of %2$d quizzes passed · average best score %3$d%%', 'amk-platform' ), $passed, count( $all ), $avg ) : sprintf( /* translators: %d quizzes */ _n( '%d quiz, not taken yet', '%d quizzes, none taken yet', count( $all ), 'amk-platform' ), count( $all ) );
		return array(
			'quizzes' => count( $all ),
			'taken'   => $taken,
			'passed'  => $passed,
			'average' => $avg,
			'text'    => $text,
		);
	}

	/**
	 * POST /students/{id}/lessons/{lesson} {op: reset|quizreset|complete|uncomplete}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function lesson_action( $req ) {
		$u = self::member( $req['id'] );
		if ( is_wp_error( $u ) ) {
			return $u;
		}
		$lesson = absint( $req['lesson'] );
		$op     = sanitize_key( (string) $req->get_param( 'op' ) );
		if ( 'amk_lesson' !== get_post_type( $lesson ) ) {
			return new WP_Error( 'amk_missing', __( 'That lesson could not be found. It may have been deleted.', 'amk-platform' ), array( 'status' => 404 ) );
		}
		if ( 'reset' === $op ) {
			AMK_Watch::reset( $u->ID, $lesson );
			$msg = __( 'Lesson reset: watch time and completion cleared.', 'amk-platform' );
		} elseif ( 'quizreset' === $op ) {
			AMK_Quiz::reset( $u->ID, $lesson );
			$msg = __( 'Quiz reset: the student can take it again from the start.', 'amk-platform' );
		} elseif ( 'complete' === $op || 'uncomplete' === $op ) {
			AMK_Watch::set_complete( $u->ID, $lesson, 'complete' === $op, 'admin' );
			$msg = 'complete' === $op ? __( 'Marked complete.', 'amk-platform' ) : __( 'No longer marked complete.', 'amk-platform' );
		} else {
			return AMK_Studio_API::invalid( 'op', __( 'Sorry, that did not work. Please try again.', 'amk-platform' ) );
		}
		$res            = self::progress( $req );
		$data           = $res->get_data();
		$data['message'] = $msg;
		return rest_ensure_response( $data );
	}

	/* ---------------------------------------------------------------------
	 * Private folder
	 * ------------------------------------------------------------------- */

	/**
	 * A folder file for the screen.
	 *
	 * @param object $f Row.
	 * @return array
	 */
	private static function file_data( $f ) {
		$labels = array(
			'awaiting' => __( 'Waiting for you', 'amk-platform' ),
			'feedback' => __( 'Feedback sent', 'amk-platform' ),
			'new'      => __( 'Added by you', 'amk-platform' ),
		);
		$by     = (int) $f->uploaded_by === (int) $f->student_id ? 'student' : 'tutor';
		return array(
			'id'          => (int) $f->id,
			'name'        => (string) $f->original_name,
			'size'        => size_format( (int) $f->size ),
			'status'      => (string) $f->status,
			'statusLabel' => isset( $labels[ $f->status ] ) ? $labels[ $f->status ] : (string) $f->status,
			'feedback'    => (string) $f->feedback,
			'feedbackAt'  => $f->feedback_at ? AMK_Progress::when( $f->feedback_at ) : '',
			'added'       => AMK_Progress::when( $f->created_at ),
			'by'          => $by,
			'url'         => esc_url_raw( wp_specialchars_decode( AMK_Folders::url( (int) $f->id ) ) ),
		);
	}

	/**
	 * Files of a student, for the screen.
	 *
	 * @param int $uid Student.
	 * @return array
	 */
	private static function files_of( $uid ) {
		return array_map( array( __CLASS__, 'file_data' ), AMK_Folders::files_of( $uid ) );
	}

	/**
	 * GET /students/{id}/files.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function files( $req ) {
		$u = self::member( $req['id'] );
		if ( is_wp_error( $u ) ) {
			return $u;
		}
		return rest_ensure_response(
			array(
				'files'   => self::files_of( $u->ID ),
				'maxMb'   => 50,
				'parents' => count( AMK_Access::parents_of( $u->ID ) ),
			)
		);
	}

	/**
	 * POST /students/{id}/files (multipart "file"): a file from the tutor.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function upload( $req ) {
		$u = self::member( $req['id'] );
		if ( is_wp_error( $u ) ) {
			return $u;
		}
		$files = $req->get_file_params();
		if ( empty( $files['file'] ) || ! is_array( $files['file'] ) || UPLOAD_ERR_OK !== (int) $files['file']['error'] || ! is_uploaded_file( $files['file']['tmp_name'] ) ) {
			return AMK_Studio_API::invalid( 'file', __( 'Choose a file to upload (PDF, Word, PowerPoint or a picture, up to 50 MB).', 'amk-platform' ) );
		}
		$up  = $files['file'];
		$res = AMK_Folders::add_file( $u->ID, get_current_user_id(), $up['tmp_name'], (string) $up['name'], (int) $up['size'], true );
		if ( is_wp_error( $res ) ) {
			return AMK_Studio_API::invalid( 'file', $res->get_error_message() );
		}
		return rest_ensure_response( array( 'files' => self::files_of( $u->ID ) ) );
	}

	/**
	 * A folder file whose student Studio may manage.
	 *
	 * @param int $id File.
	 * @return object|WP_Error
	 */
	private static function folder_file( $id ) {
		$f = AMK_Folders::get( (int) $id );
		if ( ! $f ) {
			return new WP_Error( 'amk_missing', __( 'That file could not be found. It may have been deleted.', 'amk-platform' ), array( 'status' => 404 ) );
		}
		$u = self::member( (int) $f->student_id );
		return is_wp_error( $u ) ? $u : $f;
	}

	/**
	 * POST /folder-files/{id} {feedback}: save feedback and email the student (and linked parents).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function feedback( $req ) {
		$f = self::folder_file( $req['id'] );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		$text = trim( sanitize_textarea_field( (string) $req->get_param( 'feedback' ) ) );
		if ( '' === $text ) {
			return AMK_Studio_API::invalid( 'feedback', __( 'Write your feedback before sending it.', 'amk-platform' ) );
		}
		if ( mb_strlen( $text ) > 10000 ) {
			return AMK_Studio_API::invalid( 'feedback', __( 'Feedback can be up to 10,000 characters.', 'amk-platform' ) );
		}
		if ( $text === (string) $f->feedback ) {
			return AMK_Studio_API::invalid( 'feedback', __( 'This feedback has already been sent. Change it to send it again.', 'amk-platform' ) );
		}
		AMK_Folders::save_feedback( (int) $f->id, $text, 'feedback' );
		$sent = array();
		if ( amk_setting_on( 'notify_student_feedback' ) ) {
			$sent[] = __( 'the student', 'amk-platform' );
		}
		if ( amk_setting_on( 'notify_parent_feedback' ) && AMK_Access::parents_of( (int) $f->student_id ) ) {
			$sent[] = __( 'their parent', 'amk-platform' );
		}
		/* translators: %s: who was emailed */
		$msg = $sent ? sprintf( __( 'Feedback sent. We emailed %s.', 'amk-platform' ), implode( __( ' and ', 'amk-platform' ), $sent ) ) : __( 'Feedback saved. Emails about feedback are switched off in AMK Settings.', 'amk-platform' );
		return rest_ensure_response(
			array(
				'files'   => self::files_of( (int) $f->student_id ),
				'message' => $msg,
			)
		);
	}

	/**
	 * DELETE /folder-files/{id} (cannot be undone: the screen asks first).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_file( $req ) {
		$f = self::folder_file( $req['id'] );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		AMK_Folders::delete( (int) $f->id );
		return rest_ensure_response( array( 'files' => self::files_of( (int) $f->student_id ) ) );
	}

	/* ---------------------------------------------------------------------
	 * New accounts
	 * ------------------------------------------------------------------- */

	/**
	 * Create one account (shared by "Add student" and the CSV import).
	 *
	 * @param array $f first, last, email, type (student|free), until, groups, parent.
	 * @return int|WP_Error User id.
	 */
	private static function create_account( $f ) {
		$base     = sanitize_user( strtolower( strstr( $f['email'], '@', true ) ), true );
		$base     = $base ? $base : 'student';
		$username = $base;
		$i        = 1;
		while ( username_exists( $username ) ) {
			$username = $base . ( ++$i );
		}
		$uid = wp_insert_user(
			array(
				'user_login'   => $username,
				'user_email'   => $f['email'],
				'user_pass'    => wp_generate_password( 24, true, true ),
				'display_name' => trim( $f['first'] . ' ' . $f['last'] ),
				'first_name'   => $f['first'],
				'last_name'    => $f['last'],
				'role'         => 'amk_free',
			)
		);
		if ( is_wp_error( $uid ) ) {
			return $uid;
		}
		update_user_meta( $uid, 'amk_account_type', 'student' );
		update_user_meta( $uid, 'show_admin_bar_front', 'false' );
		update_user_meta( $uid, 'amk_added_by_staff', get_current_user_id() );
		if ( ! empty( $f['groups'] ) ) {
			AMK_Students::set_groups( $uid, $f['groups'] );
		}
		if ( 'student' === $f['type'] ) {
			AMK_Students::enrol( $uid, $f['until'] );
		}
		if ( ! empty( $f['parent'] ) ) {
			update_user_meta( $uid, 'amk_parent_email', $f['parent'] );
			$p = get_user_by( 'email', $f['parent'] );
			if ( $p && AMK_Access::is_parent( $p->ID ) ) {
				AMK_Access::link_parent( $p->ID, $uid );
			}
		}
		wp_new_user_notification( $uid, null, 'user' );
		return (int) $uid;
	}

	/**
	 * Check one new account's fields.
	 *
	 * @param array $p Raw fields.
	 * @return array|WP_Error Clean fields, or an error naming the field.
	 */
	private static function new_account_fields( $p ) {
		$f = array(
			'first'  => trim( sanitize_text_field( (string) ( isset( $p['first'] ) ? $p['first'] : '' ) ) ),
			'last'   => trim( sanitize_text_field( (string) ( isset( $p['last'] ) ? $p['last'] : '' ) ) ),
			'email'  => strtolower( trim( (string) ( isset( $p['email'] ) ? $p['email'] : '' ) ) ),
			'type'   => isset( $p['type'] ) && 'free' === $p['type'] ? 'free' : 'student',
			'until'  => trim( (string) ( isset( $p['until'] ) ? $p['until'] : '' ) ),
			'groups' => array(),
			'parent' => strtolower( trim( (string) ( isset( $p['parent'] ) ? $p['parent'] : '' ) ) ),
		);
		if ( '' === $f['first'] ) {
			return AMK_Studio_API::invalid( 'first', __( 'Type the student\'s first name.', 'amk-platform' ) );
		}
		if ( mb_strlen( $f['first'] ) > 60 || mb_strlen( $f['last'] ) > 60 ) {
			return AMK_Studio_API::invalid( mb_strlen( $f['first'] ) > 60 ? 'first' : 'last', __( 'Keep names under 60 characters.', 'amk-platform' ) );
		}
		if ( ! is_email( $f['email'] ) ) {
			return AMK_Studio_API::invalid( 'email', __( 'Type a full email address, like name@example.com.', 'amk-platform' ) );
		}
		if ( email_exists( $f['email'] ) ) {
			return AMK_Studio_API::invalid( 'email', __( 'An account already uses this email address. Search for it in the list instead.', 'amk-platform' ) );
		}
		$f['email'] = sanitize_email( $f['email'] );
		if ( '' !== $f['until'] ) {
			$dt = DateTimeImmutable::createFromFormat( '!Y-m-d', $f['until'], wp_timezone() );
			if ( ! $dt || $dt->format( 'Y-m-d' ) !== $f['until'] || $f['until'] < wp_date( 'Y-m-d' ) ) {
				return AMK_Studio_API::invalid( 'until', __( 'Choose today or a later date, or leave it empty for no end date.', 'amk-platform' ) );
			}
		}
		if ( '' !== $f['parent'] && ! is_email( $f['parent'] ) ) {
			return AMK_Studio_API::invalid( 'parent', __( 'Type the parent\'s full email address, or leave it empty.', 'amk-platform' ) );
		}
		if ( '' !== $f['parent'] && $f['parent'] === $f['email'] ) {
			return AMK_Studio_API::invalid( 'parent', __( 'The parent\'s email must be different from the student\'s.', 'amk-platform' ) );
		}
		$f['parent'] = sanitize_email( $f['parent'] );
		if ( ! empty( $p['groups'] ) ) {
			$valid = array_map( 'intval', wp_list_pluck( AMK_LMS::class_groups(), 'ID' ) );
			$ids   = array_values( array_unique( array_map( 'absint', (array) $p['groups'] ) ) );
			if ( array_diff( $ids, $valid ) ) {
				return AMK_Studio_API::invalid( 'groups', __( 'Choose class groups from the list.', 'amk-platform' ) );
			}
			$f['groups'] = $ids;
		}
		return $f;
	}

	/**
	 * POST /students {first, last, email, type, until, groups, parent}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_student( $req ) {
		$p = $req->get_json_params();
		$f = self::new_account_fields( is_array( $p ) ? $p : $req->get_params() );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		$uid = self::create_account( $f );
		if ( is_wp_error( $uid ) ) {
			return new WP_Error( 'amk_save', __( 'The account could not be created. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		$u = get_userdata( $uid );
		return rest_ensure_response(
			array(
				'student' => self::detail( $u ),
				/* translators: %s: email address */
				'message' => sprintf( __( 'Account created. We emailed %s a link to set a password.', 'amk-platform' ), $u->user_email ),
			)
		);
	}

	/**
	 * Read an uploaded CSV into rows of fields.
	 *
	 * @param string $path File.
	 * @return array|WP_Error Rows (line, raw fields).
	 */
	private static function read_csv( $path ) {
		$fh = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			return AMK_Studio_API::invalid( 'file', __( 'The file could not be read.', 'amk-platform' ) );
		}
		$first = fgets( $fh );
		if ( false === $first ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return AMK_Studio_API::invalid( 'file', __( 'The file is empty.', 'amk-platform' ) );
		}
		$first = preg_replace( '/^\xEF\xBB\xBF/', '', $first );
		$sep   = substr_count( $first, ';' ) > substr_count( $first, ',' ) ? ';' : ',';
		$head  = array_map(
			function ( $h ) {
				return preg_replace( '/[^a-z]/', '', strtolower( (string) $h ) );
			},
			str_getcsv( $first, $sep, '"', '\\' )
		);
		$alias = array(
			'first'  => array( 'firstname', 'first', 'forename' ),
			'last'   => array( 'lastname', 'last', 'surname', 'familyname' ),
			'name'   => array( 'name', 'fullname', 'studentname' ),
			'email'  => array( 'email', 'emailaddress', 'studentemail' ),
			'group'  => array( 'classgroup', 'group', 'class' ),
			'until'  => array( 'accessuntil', 'freeaccessuntil', 'until' ),
			'type'   => array( 'account', 'accounttype', 'type' ),
			'parent' => array( 'parentemail', 'parent', 'guardianemail' ),
		);
		$col   = array();
		foreach ( $alias as $k => $names ) {
			foreach ( $head as $i => $h ) {
				if ( in_array( $h, $names, true ) && ! isset( $col[ $k ] ) ) {
					$col[ $k ] = $i;
				}
			}
		}
		if ( ! isset( $col['email'] ) || ( ! isset( $col['first'] ) && ! isset( $col['name'] ) ) ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return AMK_Studio_API::invalid( 'file', __( 'The first row must name the columns, with at least "First name" (or "Name") and "Email". Download the template to see how.', 'amk-platform' ) );
		}
		$rows = array();
		$line = 1;
		while ( false !== ( $cells = fgetcsv( $fh, 0, $sep, '"', '\\' ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition
			++$line;
			if ( ! array_filter( array_map( 'trim', array_map( 'strval', $cells ) ) ) ) {
				continue;
			}
			if ( count( $rows ) >= self::IMPORT_MAX ) {
				fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				/* translators: %d: maximum rows */
				return AMK_Studio_API::invalid( 'file', sprintf( __( 'Import up to %d students at a time.', 'amk-platform' ), self::IMPORT_MAX ) );
			}
			$get = function ( $k ) use ( $col, $cells ) {
				return isset( $col[ $k ], $cells[ $col[ $k ] ] ) ? trim( (string) $cells[ $col[ $k ] ] ) : '';
			};
			$first = $get( 'first' );
			$last  = $get( 'last' );
			if ( '' === $first && '' !== $get( 'name' ) ) {
				$parts = preg_split( '/\s+/', $get( 'name' ), 2 );
				$first = $parts[0];
				$last  = isset( $parts[1] ) ? $parts[1] : '';
			}
			$rows[] = array(
				'line'   => $line,
				'first'  => $first,
				'last'   => $last,
				'email'  => $get( 'email' ),
				'group'  => $get( 'group' ),
				'until'  => $get( 'until' ),
				'type'   => $get( 'type' ),
				'parent' => $get( 'parent' ),
			);
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $rows ) {
			return AMK_Studio_API::invalid( 'file', __( 'The file has no students in it (only the first row with the column names).', 'amk-platform' ) );
		}
		return $rows;
	}

	/**
	 * A date as typed in a spreadsheet (2026-07-31 or 31/07/2026), as Y-m-d.
	 *
	 * @param string $v Value.
	 * @return string '' when empty, 'bad' when not a date.
	 */
	private static function sheet_date( $v ) {
		$v = trim( $v );
		if ( '' === $v ) {
			return '';
		}
		if ( preg_match( '#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $v, $m ) ) {
			$v = sprintf( '%04d-%02d-%02d', $m[3], $m[2], $m[1] );
		}
		$dt = DateTimeImmutable::createFromFormat( '!Y-m-d', $v, wp_timezone() );
		return $dt && $dt->format( 'Y-m-d' ) === $v ? $v : 'bad';
	}

	/**
	 * POST /students/import (multipart "file", "mode": check|add).
	 * "check" answers what would happen to each row; "add" creates the rows that are fine.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function import( $req ) {
		$files = $req->get_file_params();
		if ( empty( $files['file'] ) || UPLOAD_ERR_OK !== (int) $files['file']['error'] || ! is_uploaded_file( $files['file']['tmp_name'] ) ) {
			return AMK_Studio_API::invalid( 'file', __( 'Choose the spreadsheet saved as CSV.', 'amk-platform' ) );
		}
		$up = $files['file'];
		if ( 'csv' !== strtolower( pathinfo( (string) $up['name'], PATHINFO_EXTENSION ) ) || (int) $up['size'] > MB_IN_BYTES ) {
			return AMK_Studio_API::invalid( 'file', __( 'Choose a CSV file (in Excel or Google Sheets: File → Save as / Download → CSV), up to 1 MB.', 'amk-platform' ) );
		}
		$rows = self::read_csv( $up['tmp_name'] );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$add    = 'add' === $req->get_param( 'mode' );
		$groups = array();
		foreach ( AMK_LMS::class_groups() as $g ) {
			$groups[ strtolower( trim( get_the_title( $g ) ) ) ] = $g->ID;
		}
		$seen  = array();
		$out   = array();
		$added = 0;
		foreach ( $rows as $r ) {
			$until = self::sheet_date( $r['until'] );
			$type  = strtolower( $r['type'] );
			$f     = array(
				'first'  => $r['first'],
				'last'   => $r['last'],
				'email'  => $r['email'],
				'type'   => ( false !== strpos( $type, 'free' ) && '' === $until ) ? 'free' : 'student',
				'until'  => 'bad' === $until ? '' : $until,
				'parent' => $r['parent'],
				'groups' => array(),
			);
			$problem = '';
			if ( 'bad' === $until ) {
				$problem = __( 'The "access until" date is not a date (use 31/07/2026).', 'amk-platform' );
			} elseif ( '' !== $r['group'] ) {
				$key = strtolower( trim( $r['group'] ) );
				if ( isset( $groups[ $key ] ) ) {
					$f['groups'] = array( $groups[ $key ] );
				} else {
					/* translators: %s: class group name */
					$problem = sprintf( __( 'There is no class group called "%s".', 'amk-platform' ), $r['group'] );
				}
			}
			$email = strtolower( $r['email'] );
			if ( '' === $problem && isset( $seen[ $email ] ) ) {
				/* translators: %d: line number */
				$problem = sprintf( __( 'Same email as line %d.', 'amk-platform' ), $seen[ $email ] );
			}
			if ( '' === $problem ) {
				$clean = self::new_account_fields( $f );
				if ( is_wp_error( $clean ) ) {
					$problem = $clean->get_error_message();
				}
			}
			$seen[ $email ] = $r['line'];
			$row            = array(
				'line'    => $r['line'],
				'name'    => trim( $r['first'] . ' ' . $r['last'] ),
				'email'   => $r['email'],
				'what'    => 'free' === $f['type'] ? __( 'Free account', 'amk-platform' ) : ( '' !== $f['until'] ? sprintf( /* translators: %s: date */ __( 'Student, free access until %s', 'amk-platform' ), wp_date( 'j M Y', strtotime( $f['until'] . ' 12:00:00' ) ) ) : __( 'Student, free access with no end date', 'amk-platform' ) ),
				'problem' => $problem,
				'added'   => false,
			);
			if ( $add && '' === $problem ) {
				$uid = self::create_account( $clean );
				if ( is_wp_error( $uid ) ) {
					$row['problem'] = __( 'The account could not be created.', 'amk-platform' );
				} else {
					$row['added'] = true;
					++$added;
				}
			}
			$out[] = $row;
		}
		$bad = count(
			array_filter(
				$out,
				function ( $r ) {
					return '' !== $r['problem'];
				}
			)
		);
		return rest_ensure_response(
			array(
				'rows'  => $out,
				'ready' => count( $out ) - $bad,
				'bad'   => $bad,
				'added' => $added,
				'mode'  => $add ? 'add' : 'check',
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Parents
	 * ------------------------------------------------------------------- */

	/**
	 * GET /parents?search=&page=.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function parents( $req ) {
		$search = mb_substr( sanitize_text_field( (string) $req->get_param( 'search' ) ), 0, 80 );
		$args   = array(
			'role'    => 'amk_parent',
			'orderby' => 'display_name',
			'order'   => 'ASC',
			'number'  => self::MAX_SCAN,
		);
		if ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
		}
		$all = array();
		foreach ( get_users( $args ) as $p ) {
			if ( ! AMK_Students::manageable( $p->ID ) ) {
				continue;
			}
			$kids = array();
			foreach ( AMK_Access::children_of( $p->ID ) as $k ) {
				$ku = get_userdata( $k );
				if ( $ku ) {
					$kids[] = array(
						'id'   => $ku->ID,
						'name' => $ku->display_name,
					);
				}
			}
			$all[] = array(
				'id'       => $p->ID,
				'name'     => $p->display_name,
				'email'    => $p->user_email,
				'initials' => self::initials( $p->display_name ),
				'children' => $kids,
			);
		}
		$page  = max( 1, (int) $req->get_param( 'page' ) );
		$pages = max( 1, (int) ceil( count( $all ) / self::PER_PAGE ) );
		$page  = min( $page, $pages );
		return rest_ensure_response(
			array(
				'rows'  => array_slice( $all, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE ),
				'total' => count( $all ),
				'page'  => $page,
				'pages' => $pages,
			)
		);
	}
}
