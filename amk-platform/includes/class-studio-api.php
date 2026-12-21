<?php
/**
 * AMK Studio REST routes (namespace amk/v1).
 *
 * Every route: logged-in user, a valid wp_rest nonce in X-WP-Nonce, an AMK
 * capability, sanitised input and escaped output (the app writes text with
 * textContent). Routes that change something are rate-limited per user.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST routes for Studio.
 */
class AMK_Studio_API {

	/** Namespace. */
	const NS = 'amk/v1';

	/** Lesson file types. */
	const FILE_TYPES = array( 'pdf', 'docx', 'doc', 'pptx', 'jpg', 'jpeg', 'png' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/* ---------------------------------------------------------------------
	 * Permissions
	 * ------------------------------------------------------------------- */

	/**
	 * Permission callback for a capability. $limit: '' (read), 'write', 'check' (link checks while typing) or 'upload'.
	 *
	 * @param string $cap   Capability.
	 * @param string $limit Rate-limit bucket.
	 * @return callable
	 */
	public static function perm( $cap, $limit = '' ) {
		return function ( $request ) use ( $cap, $limit ) {
			return AMK_Studio_API::check( $request, $cap, $limit );
		};
	}

	/**
	 * The checks behind perm().
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $cap     Capability.
	 * @param string          $limit   Rate-limit bucket.
	 * @return true|WP_Error
	 */
	public static function check( $request, $cap, $limit = '' ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'amk_login', __( 'You have been logged out. Please log in again.', 'amk-platform' ), array( 'status' => 401 ) );
		}
		$nonce = (string) $request->get_header( 'x_wp_nonce' );
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error( 'amk_nonce', __( 'This page has been open a long time. Reload it and try again.', 'amk-platform' ), array( 'status' => 403 ) );
		}
		if ( 'amk_studio' === $cap ? ! AMK_Studio::can_open() : ! current_user_can( $cap ) ) {
			return new WP_Error( 'amk_cap', __( 'Sorry, your account is not allowed to do that.', 'amk-platform' ), array( 'status' => 403 ) );
		}
		if ( $limit ) {
			$max = 'upload' === $limit ? 30 : ( 'check' === $limit ? 300 : 120 );
			$win = 'upload' === $limit ? 10 * MINUTE_IN_SECONDS : MINUTE_IN_SECONDS;
			if ( ! AMK_Security::rate_ok( 'studio_' . $limit, $max, $win, 'u' . get_current_user_id() ) ) {
				return new WP_Error( 'amk_rate', __( 'That was a lot of changes in a short time. Please wait a minute and try again.', 'amk-platform' ), array( 'status' => 429 ) );
			}
		}
		return true;
	}

	/**
	 * A post of a type the user may edit, or an error.
	 *
	 * @param int    $id Post.
	 * @param string $pt Post type.
	 * @return WP_Post|WP_Error
	 */
	private static function post_of( $id, $pt ) {
		$post = get_post( (int) $id );
		if ( ! $post || $pt !== $post->post_type || 'trash' === $post->post_status ) {
			return new WP_Error( 'amk_missing', 'amk_course' === $pt ? __( 'That course could not be found. It may have been deleted.', 'amk-platform' ) : __( 'That lesson could not be found. It may have been deleted.', 'amk-platform' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error( 'amk_cap', __( 'Sorry, your account is not allowed to do that.', 'amk-platform' ), array( 'status' => 403 ) );
		}
		return $post;
	}

	/**
	 * A trashed post of a type (for restore).
	 *
	 * @param int    $id Post.
	 * @param string $pt Post type.
	 * @return WP_Post|WP_Error
	 */
	private static function trashed_of( $id, $pt ) {
		$post = get_post( (int) $id );
		if ( ! $post || $pt !== $post->post_type ) {
			return new WP_Error( 'amk_missing', __( 'That could not be found.', 'amk-platform' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error( 'amk_cap', __( 'Sorry, your account is not allowed to do that.', 'amk-platform' ), array( 'status' => 403 ) );
		}
		return $post;
	}

	/**
	 * A validation error (422) with the field it is about.
	 *
	 * @param string $field   Field.
	 * @param string $message Message.
	 * @return WP_Error
	 */
	public static function invalid( $field, $message ) {
		return new WP_Error(
			'amk_invalid',
			$message,
			array(
				'status' => 422,
				'field'  => $field,
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Routes
	 * ------------------------------------------------------------------- */

	/**
	 * Register the routes.
	 */
	public static function routes() {
		$id  = '(?P<id>\d+)';
		$r   = WP_REST_Server::READABLE;
		$w   = WP_REST_Server::CREATABLE;
		$d   = WP_REST_Server::DELETABLE;
		$lrn = 'manage_amk_learning';
		$map = array(
			array( '/home', $r, 'home', 'read' ),
			array( '/badges', $r, 'badges', 'read' ),
			array( '/courses', $r, 'courses', $lrn ),
			array( '/courses', $w, 'create_course', $lrn, 'write' ),
			array( '/courses/' . $id, $r, 'course', $lrn ),
			array( '/courses/' . $id, $w, 'update_course', $lrn, 'write' ),
			array( '/courses/' . $id, $d, 'delete_course', $lrn, 'write' ),
			array( '/courses/' . $id . '/restore', $w, 'restore_course', $lrn, 'write' ),
			array( '/courses/' . $id . '/order', $w, 'order', $lrn, 'write' ),
			array( '/courses/' . $id . '/lessons', $w, 'create_lesson', $lrn, 'write' ),
			array( '/lessons/' . $id, $r, 'lesson', $lrn ),
			array( '/lessons/' . $id, $w, 'update_lesson', $lrn, 'write' ),
			array( '/lessons/' . $id, $d, 'delete_lesson', $lrn, 'write' ),
			array( '/lessons/' . $id . '/restore', $w, 'restore_lesson', $lrn, 'write' ),
			array( '/lessons/' . $id . '/duplicate', $w, 'duplicate_lesson', $lrn, 'write' ),
			array( '/lessons/' . $id . '/move', $w, 'move_lesson', $lrn, 'write' ),
			array( '/lessons/' . $id . '/files', $w, 'upload_file', $lrn, 'upload' ),
			array( '/lessons/' . $id . '/files/(?P<file>[A-Za-z0-9]{1,20})', $d, 'delete_file', $lrn, 'write' ),
			array( '/video/detect', $w, 'detect', $lrn, 'check' ),
		);
		foreach ( $map as $m ) {
			register_rest_route(
				self::NS,
				$m[0],
				array(
					'methods'             => $m[1],
					'callback'            => array( __CLASS__, $m[2] ),
					'permission_callback' => self::perm( 'read' === $m[3] ? 'amk_studio' : $m[3], isset( $m[4] ) ? $m[4] : '' ),
				)
			);
		}
	}

	/**
	 * Route list for the permission test: path pattern, method, capability, rate bucket.
	 *
	 * @return array
	 */
	public static function route_caps() {
		$out    = array();
		$routes = rest_get_server()->get_routes( self::NS );
		foreach ( $routes as $path => $handlers ) {
			foreach ( $handlers as $h ) {
				if ( isset( $h['methods'] ) && is_array( $h['methods'] ) ) {
					foreach ( array_keys( $h['methods'] ) as $method ) {
						$out[] = array( $path, $method );
					}
				}
			}
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Home
	 * ------------------------------------------------------------------- */

	/**
	 * Counts that need action (sidebar badges).
	 *
	 * @return array
	 */
	public static function badge_counts() {
		$out = array();
		if ( current_user_can( 'manage_amk_learning' ) ) {
			list( $with, $total ) = AMK_Admin::video_counts();
			$out['courses']       = max( 0, $total - $with );
		}
		if ( current_user_can( 'manage_amk_students' ) ) {
			$out['students'] = AMK_Folders::count_awaiting();
		}
		if ( current_user_can( 'manage_amk_classes' ) ) {
			$out['classes'] = count( AMK_Attendance::due_today() );
		}
		if ( current_user_can( 'manage_amk_inbox' ) ) {
			$inbox            = AMK_Admin::inbox_counts( true );
			$out['messages']  = (int) $inbox['enquiries'] + self::pending_reviews();
		}
		if ( class_exists( 'WooCommerce' ) && current_user_can( 'manage_woocommerce' ) ) {
			$out['orders'] = count( AMK_Studio_Shop::failed_renewals() );
		}
		return $out;
	}

	/**
	 * Reviews waiting for approval.
	 *
	 * @return int
	 */
	private static function pending_reviews() {
		$c = wp_count_posts( 'amk_testimonial' );
		return isset( $c->pending ) ? (int) $c->pending : 0;
	}

	/**
	 * GET /badges.
	 *
	 * @return WP_REST_Response
	 */
	public static function badges() {
		return rest_ensure_response( self::badge_counts() );
	}

	/**
	 * GET /home.
	 *
	 * @return WP_REST_Response
	 */
	public static function home() {
		$attention = array();
		$numbers   = array();
		if ( current_user_can( 'manage_amk_learning' ) ) {
			list( $with, $total ) = AMK_Admin::video_counts();
			if ( $total - $with > 0 ) {
				$attention[] = array(
					'tone'   => 'red',
					/* translators: %d: number of lessons */
					'title'  => sprintf( _n( '%d lesson doesn\'t have a video yet', '%d lessons don\'t have a video yet', $total - $with, 'amk-platform' ), $total - $with ),
					'detail' => __( 'Students see "Video coming soon" on these lessons.', 'amk-platform' ),
					'action' => __( 'Add videos', 'amk-platform' ),
					'route'  => 'courses',
				);
			}
			$no_len = AMK_Watch::drive_without_length();
			if ( $no_len ) {
				$attention[] = array(
					'tone'   => 'gold',
					/* translators: %d: number of lessons */
					'title'  => sprintf( _n( '%d Google Drive lesson has no video length', '%d Google Drive lessons have no video length', $no_len, 'amk-platform' ), $no_len ),
					'detail' => __( 'Type the length on the lesson\'s Video step, so watch time can be worked out.', 'amk-platform' ),
					'action' => __( 'Fix', 'amk-platform' ),
					'route'  => 'courses',
				);
			}
			/* translators: 1: lessons with a video, 2: all lessons */
			$numbers[] = array( sprintf( __( '%1$d/%2$d', 'amk-platform' ), $with, $total ), __( 'Lessons with video', 'amk-platform' ) );
		}
		if ( current_user_can( 'manage_amk_students' ) ) {
			$awaiting = AMK_Folders::count_awaiting();
			if ( $awaiting ) {
				$attention[] = array(
					'tone'    => 'gold',
					/* translators: %d: number of files */
					'title'   => sprintf( _n( '%d file from a student is waiting for feedback', '%d files from students are waiting for feedback', $awaiting, 'amk-platform' ), $awaiting ),
					'detail'  => __( 'In the students\' private folders.', 'amk-platform' ),
					'action'  => __( 'Review', 'amk-platform' ),
					'route'   => 'students/filter/review',
				);
			}
			$numbers[] = array( (string) count( get_users( array( 'role' => 'amk_student', 'fields' => 'ID' ) ) ), __( 'Enrolled students', 'amk-platform' ) );
			$numbers[] = array( (string) count( get_users( array( 'role' => 'amk_free', 'fields' => 'ID' ) ) ), __( 'Free accounts', 'amk-platform' ) );
		}
		if ( current_user_can( 'manage_amk_classes' ) ) {
			$due = AMK_Studio_Classes::attention();
			if ( $due ) {
				$attention[] = $due;
			}
		}
		if ( current_user_can( 'manage_amk_inbox' ) ) {
			$inbox = AMK_Admin::inbox_counts( true );
			if ( $inbox['enquiries'] ) {
				$attention[] = array(
					'tone'    => 'gold',
					/* translators: %d: number of enquiries */
					'title'   => sprintf( _n( '%d new enquiry', '%d new enquiries', $inbox['enquiries'], 'amk-platform' ), $inbox['enquiries'] ),
					'detail'  => __( 'Messages sent through the website\'s forms.', 'amk-platform' ),
					'action'  => __( 'Open', 'amk-platform' ),
					'route'   => 'messages',
				);
			}
			$reviews = self::pending_reviews();
			if ( $reviews ) {
				$attention[] = array(
					'tone'    => 'teal',
					/* translators: %d: number of reviews */
					'title'   => sprintf( _n( '%d new review to approve', '%d new reviews to approve', $reviews, 'amk-platform' ), $reviews ),
					'detail'  => __( 'Not shown on the website until you approve it.', 'amk-platform' ),
					'action'  => __( 'Read', 'amk-platform' ),
					'route'   => 'messages/reviews',
				);
			}
		}
		if ( current_user_can( AMK_Studio_Site::CAP ) ) {
			$todo = count( AMK_Studio_Site::placeholders() );
			if ( $todo ) {
				$attention[] = array(
					'tone'   => 'gold',
					/* translators: %d: number of website parts */
					'title'  => sprintf( _n( '%d part of the website still has example text', '%d parts of the website still have example text', $todo, 'amk-platform' ), $todo ),
					'detail' => __( 'Text in [square brackets] is hidden from visitors until you replace it.', 'amk-platform' ),
					'action' => __( 'Fill in', 'amk-platform' ),
					'route'  => 'website',
				);
			}
		}
		if ( class_exists( 'WooCommerce' ) && current_user_can( 'manage_woocommerce' ) ) {
			$failed = count( AMK_Studio_Shop::failed_renewals() );
			if ( $failed ) {
				$attention[] = array(
					'tone'   => 'red',
					/* translators: %d: number of memberships */
					'title'  => sprintf( _n( '%d membership payment failed', '%d membership payments failed', $failed, 'amk-platform' ), $failed ),
					'detail' => __( 'The membership is on hold until it is paid. Send the member a payment reminder.', 'amk-platform' ),
					'action' => __( 'See who', 'amk-platform' ),
					'route'  => 'orders/subscriptions/failed',
				);
			}
		}
		$sales = self::sales_this_month();
		if ( null !== $sales ) {
			$numbers[] = array( $sales, __( 'Sales this month', 'amk-platform' ) );
		}
		$checklist = null;
		if ( current_user_can( 'manage_amk_settings' ) && AMK_Setup::is_done() ) {
			$items = array();
			foreach ( AMK_Setup::checklist() as $key => $it ) {
				$items[] = array(
					'key'   => $key,
					'label' => wp_strip_all_tags( $it[0] ),
					'done'  => (bool) $it[1],
					'url'   => esc_url_raw( $it[2] ),
				);
			}
			$checklist = $items;
		}
		return rest_ensure_response(
			array(
				'attention' => $attention,
				'numbers'   => $numbers,
				'checklist' => $checklist,
				'setupDone' => AMK_Setup::is_done(),
				'setupUrl'  => current_user_can( 'manage_amk_settings' ) ? esc_url_raw( admin_url( 'admin.php?page=amk-setup' ) ) : '',
				'activity'  => self::activity(),
				'badges'    => self::badge_counts(),
			)
		);
	}

	/**
	 * Paid orders this month, as £ text (null when the shop is off or not allowed).
	 *
	 * @return string|null
	 */
	private static function sales_this_month() {
		if ( ! function_exists( 'wc_get_orders' ) || ! current_user_can( 'view_woocommerce_reports' ) ) {
			return null;
		}
		$start  = wp_date( 'Y-m-01 00:00:00' );
		$orders = wc_get_orders(
			array(
				'type'         => 'shop_order', // Not refunds (they have the same statuses).
				'status'       => array( 'wc-processing', 'wc-completed' ),
				'date_created' => '>=' . strtotime( get_gmt_from_date( $start ) ),
				'limit'        => 500,
				'return'       => 'objects',
			)
		);
		$sum = 0.0;
		foreach ( $orders as $o ) {
			$sum += (float) $o->get_total() - (float) $o->get_total_refunded();
		}
		return html_entity_decode( wp_strip_all_tags( wc_price( $sum, array( 'decimals' => $sum === floor( $sum ) ? 0 : 2 ) ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Recent activity: lessons completed, new accounts, orders.
	 *
	 * @return array
	 */
	private static function activity() {
		global $wpdb;
		$items = array();
		if ( current_user_can( 'manage_amk_students' ) ) {
			$rows = $wpdb->get_results( "SELECT user_id, lesson_id, completed_at FROM {$wpdb->prefix}amk_progress ORDER BY completed_at DESC LIMIT 8" ); // phpcs:ignore WordPress.DB
			foreach ( (array) $rows as $r ) {
				$u = get_userdata( (int) $r->user_id );
				if ( ! $u ) {
					continue;
				}
				$w    = AMK_Watch::get( (int) $r->user_id, (int) $r->lesson_id );
				$text = $w && $w['percent'] ? sprintf(
					/* translators: 1: lesson title, 2: percent watched */
					__( 'completed "%1$s" (watched %2$d%%)', 'amk-platform' ),
					get_the_title( (int) $r->lesson_id ),
					(int) $w['percent']
				) : sprintf(
					/* translators: %s: lesson title */
					__( 'completed "%s"', 'amk-platform' ),
					get_the_title( (int) $r->lesson_id )
				);
				$items[] = array(
					'who'  => $u->display_name,
					'text' => $text,
					'time' => strtotime( $r->completed_at . ' UTC' ),
				);
			}
			$users = get_users(
				array(
					'role__in' => array( 'amk_student', 'amk_free', 'amk_parent' ),
					'orderby'  => 'registered',
					'order'    => 'DESC',
					'number'   => 5,
				)
			);
			foreach ( $users as $u ) {
				$items[] = array(
					'who'  => __( 'New account:', 'amk-platform' ),
					'text' => $u->display_name,
					'time' => strtotime( $u->user_registered . ' UTC' ),
				);
			}
		}
		if ( function_exists( 'wc_get_orders' ) && current_user_can( 'view_woocommerce_reports' ) ) {
			foreach ( wc_get_orders( array( 'type' => 'shop_order', 'limit' => 5, 'status' => array( 'wc-processing', 'wc-completed' ) ) ) as $o ) {
				$names = array();
				foreach ( $o->get_items() as $it ) {
					$names[] = $it->get_name();
				}
				$items[] = array(
					'who'  => __( 'Order:', 'amk-platform' ),
					'text' => implode( ', ', $names ),
					'time' => $o->get_date_created() ? $o->get_date_created()->getTimestamp() : 0,
				);
			}
		}
		usort(
			$items,
			function ( $a, $b ) {
				return $b['time'] - $a['time'];
			}
		);
		$items = array_slice( $items, 0, 8 );
		foreach ( $items as &$it ) {
			/* translators: %s: time, e.g. "2 hours" */
			$it['when'] = $it['time'] ? sprintf( __( '%s ago', 'amk-platform' ), human_time_diff( $it['time'] ) ) : '';
			unset( $it['time'] );
		}
		return $items;
	}

	/* ---------------------------------------------------------------------
	 * Courses
	 * ------------------------------------------------------------------- */

	/**
	 * Course row.
	 *
	 * @param WP_Post $c    Course.
	 * @param bool    $full With lessons and rules.
	 * @return array
	 */
	public static function course_data( $c, $full = false ) {
		$ids  = AMK_LMS::lesson_ids( $c->ID, false );
		$with = 0;
		foreach ( $ids as $l ) {
			if ( AMK_Video::has_video( $l ) ) {
				++$with;
			}
		}
		$type = AMK_Access::course_is_free( $c->ID ) ? 'free' : 'students';
		$out  = array(
			'id'           => $c->ID,
			'title'        => $c->post_title,
			'status'       => 'publish' === $c->post_status ? 'publish' : 'draft',
			'subject'      => (string) get_post_meta( $c->ID, '_amk_subject', true ),
			'subjectLabel' => AMK_LMS::subject_label( $c->ID ),
			'type'         => $type,
			'accessLabel'  => AMK_Access::label( AMK_Access::resolve( $c ) ),
			'lessons'      => count( $ids ),
			'withVideo'    => $with,
		);
		if ( $full ) {
			$out['summary']      = $c->post_excerpt;
			$out['login']        = (string) get_post_meta( $c->ID, '_amk_login', true );
			$out['previewFirst'] = (bool) get_post_meta( $c->ID, '_amk_preview_first', true );
			$out['featured']     = (bool) get_post_meta( $c->ID, '_amk_featured', true );
			$out['url']          = esc_url_raw( get_permalink( $c ) );
			$out['rules']        = array(
				'min'           => (string) get_post_meta( $c->ID, '_amk_watch_min', true ),
				'lock_complete' => (string) get_post_meta( $c->ID, '_amk_watch_lock_complete', true ),
				'lock_next'     => (string) get_post_meta( $c->ID, '_amk_watch_lock_next', true ),
				'no_skip'       => (string) get_post_meta( $c->ID, '_amk_watch_no_skip', true ),
			);
			$out['effective']    = AMK_Watch::rules( $c->ID );
			$out['siteRules']    = AMK_Watch::rules();
			$out['lessonList']   = array();
			foreach ( $ids as $i => $l ) {
				$out['lessonList'][] = self::lesson_row( get_post( $l ), $i + 1 );
			}
		}
		return $out;
	}

	/**
	 * GET /courses.
	 *
	 * @return WP_REST_Response
	 */
	public static function courses() {
		$posts = get_posts(
			array(
				'post_type'      => 'amk_course',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => 200,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'date'       => 'ASC',
				),
			)
		);
		$out   = array();
		foreach ( $posts as $c ) {
			$out[] = self::course_data( $c );
		}
		return rest_ensure_response( $out );
	}

	/**
	 * GET /courses/{id}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function course( $req ) {
		$c = self::post_of( $req['id'], 'amk_course' );
		return is_wp_error( $c ) ? $c : rest_ensure_response( self::course_data( $c, true ) );
	}

	/**
	 * Read and check the course fields present in a request.
	 *
	 * @param array $p      Params.
	 * @param bool  $create Creating (title required).
	 * @return array|WP_Error
	 */
	private static function course_fields( $p, $create ) {
		$f = array();
		if ( $create || array_key_exists( 'title', $p ) ) {
			$t = trim( sanitize_text_field( (string) ( isset( $p['title'] ) ? $p['title'] : '' ) ) );
			if ( '' === $t ) {
				return self::invalid( 'title', __( 'Give the course a name.', 'amk-platform' ) );
			}
			if ( mb_strlen( $t ) > 150 ) {
				return self::invalid( 'title', __( 'Keep the course name under 150 characters.', 'amk-platform' ) );
			}
			$f['title'] = $t;
		}
		if ( array_key_exists( 'summary', $p ) ) {
			$s = sanitize_textarea_field( (string) $p['summary'] );
			if ( mb_strlen( $s ) > 600 ) {
				return self::invalid( 'summary', __( 'Keep the summary under 600 characters.', 'amk-platform' ) );
			}
			$f['summary'] = $s;
		}
		if ( array_key_exists( 'subject', $p ) ) {
			$s = sanitize_key( (string) $p['subject'] );
			if ( '' !== $s && ! array_key_exists( $s, AMK_CPTs::options( 'subject' ) ) ) {
				return self::invalid( 'subject', __( 'Choose a subject from the list.', 'amk-platform' ) );
			}
			$f['subject'] = $s;
		}
		if ( $create || array_key_exists( 'type', $p ) ) {
			$s = sanitize_key( (string) ( isset( $p['type'] ) ? $p['type'] : 'students' ) );
			if ( ! array_key_exists( $s, AMK_Access::course_types() ) ) {
				return self::invalid( 'type', __( 'Choose who the course is for.', 'amk-platform' ) );
			}
			$f['type'] = $s;
		}
		if ( array_key_exists( 'login', $p ) ) {
			$s = sanitize_key( (string) $p['login'] );
			if ( ! array_key_exists( $s, AMK_Access::course_login_options() ) ) {
				return self::invalid( 'login', __( 'Choose a login option from the list.', 'amk-platform' ) );
			}
			$f['login'] = $s;
		}
		foreach ( array( 'previewFirst', 'featured' ) as $k ) {
			if ( array_key_exists( $k, $p ) ) {
				$f[ $k ] = rest_sanitize_boolean( $p[ $k ] );
			}
		}
		if ( array_key_exists( 'status', $p ) ) {
			$f['status'] = 'publish' === $p['status'] ? 'publish' : 'draft';
		}
		if ( array_key_exists( 'rules', $p ) && is_array( $p['rules'] ) ) {
			$rules = array();
			foreach ( $p['rules'] as $k => $v ) {
				$v = trim( (string) $v );
				if ( 'min' === $k ) {
					if ( '' !== $v && ( ! ctype_digit( $v ) || (int) $v < 1 || (int) $v > 100 ) ) {
						return self::invalid( 'rules.min', __( 'The minimum must be a whole number from 1 to 100, or empty to use the site setting.', 'amk-platform' ) );
					}
					$rules['min'] = $v;
				} elseif ( in_array( $k, array( 'lock_complete', 'lock_next', 'no_skip' ), true ) ) {
					$rules[ $k ] = in_array( $v, array( 'on', 'off' ), true ) ? $v : '';
				}
			}
			$f['rules'] = $rules;
		}
		return $f;
	}

	/**
	 * Current values of the given course fields (for undo).
	 *
	 * @param WP_Post $c Course.
	 * @param array   $f Fields.
	 * @return array
	 */
	private static function course_before( $c, $f ) {
		$all = self::course_data( $c, true );
		$out = array();
		foreach ( array_keys( $f ) as $k ) {
			if ( 'rules' === $k ) {
				$out['rules'] = array_intersect_key( $all['rules'], $f['rules'] );
			} elseif ( isset( $all[ $k ] ) ) {
				$out[ $k ] = $all[ $k ];
			}
		}
		return $out;
	}

	/**
	 * Write course fields.
	 *
	 * @param int   $id Course.
	 * @param array $f  Fields from course_fields().
	 */
	private static function apply_course( $id, $f ) {
		$post = array( 'ID' => $id );
		if ( isset( $f['title'] ) ) {
			$post['post_title'] = $f['title'];
		}
		if ( isset( $f['summary'] ) ) {
			$post['post_excerpt'] = $f['summary'];
		}
		if ( isset( $f['status'] ) ) {
			$post['post_status'] = $f['status'];
		}
		if ( count( $post ) > 1 ) {
			wp_update_post( wp_slash( $post ) );
		}
		if ( isset( $f['subject'] ) ) {
			update_post_meta( $id, '_amk_subject', $f['subject'] );
		}
		if ( isset( $f['type'] ) ) {
			update_post_meta( $id, '_amk_access', $f['type'] );
		}
		if ( isset( $f['login'] ) ) {
			update_post_meta( $id, '_amk_login', $f['login'] );
		}
		if ( 'none' === (string) get_post_meta( $id, '_amk_login', true ) && ! AMK_Access::course_is_free( $id ) ) {
			update_post_meta( $id, '_amk_login', '' ); // Paid courses stay "students only".
		}
		if ( isset( $f['previewFirst'] ) ) {
			update_post_meta( $id, '_amk_preview_first', $f['previewFirst'] ? '1' : '' );
		}
		if ( isset( $f['featured'] ) ) {
			update_post_meta( $id, '_amk_featured', $f['featured'] ? '1' : '' );
		}
		if ( isset( $f['rules'] ) ) {
			foreach ( $f['rules'] as $k => $v ) {
				update_post_meta( $id, '_amk_watch_' . $k, $v );
			}
		}
	}

	/**
	 * POST /courses (new-course wizard).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_course( $req ) {
		$p = (array) $req->get_json_params();
		$f = self::course_fields( $p, true );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		$titles = array();
		foreach ( (array) ( isset( $p['lessons'] ) ? $p['lessons'] : array() ) as $t ) {
			$t = trim( sanitize_text_field( (string) $t ) );
			if ( '' !== $t ) {
				$titles[] = mb_substr( $t, 0, 150 );
			}
		}
		if ( count( $titles ) > 60 ) {
			return self::invalid( 'lessons', __( 'Add up to 60 lessons here; you can add more later.', 'amk-platform' ) );
		}
		$last = get_posts(
			array(
				'post_type'      => 'amk_course',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'orderby'        => 'menu_order',
				'order'          => 'DESC',
				'fields'         => 'ids',
			)
		);
		$id   = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => 'amk_course',
					'post_title'  => $f['title'],
					'post_status' => 'draft',
					'menu_order'  => $last ? (int) get_post_field( 'menu_order', $last[0] ) + 1 : 1,
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return new WP_Error( 'amk_save', __( 'The course could not be saved. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		unset( $f['title'] );
		self::apply_course( $id, $f );
		foreach ( $titles as $i => $t ) {
			$lid = wp_insert_post(
				wp_slash(
					array(
						'post_type'   => 'amk_lesson',
						'post_title'  => $t,
						'post_status' => 'publish' === ( isset( $f['status'] ) ? $f['status'] : 'draft' ) ? 'publish' : 'draft',
						'menu_order'  => $i + 1,
					)
				)
			);
			if ( $lid && ! is_wp_error( $lid ) ) {
				update_post_meta( $lid, '_amk_course_id', $id );
			}
		}
		return rest_ensure_response( self::course_data( get_post( $id ), true ) );
	}

	/**
	 * POST /courses/{id}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_course( $req ) {
		$c = self::post_of( $req['id'], 'amk_course' );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$f = self::course_fields( (array) $req->get_json_params(), false );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		$before = self::course_before( $c, $f );
		self::apply_course( $c->ID, $f );
		return rest_ensure_response(
			array(
				'course' => self::course_data( get_post( $c->ID ), true ),
				'before' => $before,
			)
		);
	}

	/**
	 * Put trashed posts back with their old status.
	 *
	 * @param int $id Post.
	 */
	public static function untrash( $id ) {
		$keep = function ( $new, $post_id, $previous ) {
			return $previous ? $previous : 'draft';
		};
		add_filter( 'wp_untrash_post_status', $keep, 10, 3 );
		wp_untrash_post( $id );
		remove_filter( 'wp_untrash_post_status', $keep, 10 );
	}

	/**
	 * DELETE /courses/{id}: the course and its lessons go to the bin (undo: restore).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_course( $req ) {
		$c = self::post_of( $req['id'], 'amk_course' );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$ids = AMK_LMS::lesson_ids( $c->ID, false );
		update_post_meta( $c->ID, '_amk_studio_trashed', $ids );
		foreach ( $ids as $l ) {
			wp_trash_post( $l );
		}
		wp_trash_post( $c->ID );
		return rest_ensure_response( array( 'deleted' => $c->ID ) );
	}

	/**
	 * POST /courses/{id}/restore.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function restore_course( $req ) {
		$c = self::trashed_of( $req['id'], 'amk_course' );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		if ( 'trash' === $c->post_status ) {
			self::untrash( $c->ID );
		}
		foreach ( array_map( 'intval', (array) get_post_meta( $c->ID, '_amk_studio_trashed', true ) ) as $l ) {
			if ( 'amk_lesson' === get_post_type( $l ) && 'trash' === get_post_status( $l ) && current_user_can( 'edit_post', $l ) ) {
				self::untrash( $l );
			}
		}
		delete_post_meta( $c->ID, '_amk_studio_trashed' );
		return rest_ensure_response( self::course_data( get_post( $c->ID ), true ) );
	}

	/**
	 * POST /courses/{id}/order {ids: []}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function order( $req ) {
		$c = self::post_of( $req['id'], 'amk_course' );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$ids  = array_map( 'absint', (array) $req->get_param( 'ids' ) );
		$mine = AMK_LMS::lesson_ids( $c->ID, false );
		sort( $mine );
		$sent = $ids;
		sort( $sent );
		if ( $sent !== $mine ) {
			return self::invalid( 'ids', __( 'The lesson list changed in the meantime. Reload the page and try again.', 'amk-platform' ) );
		}
		$before = AMK_LMS::lesson_ids( $c->ID, false );
		foreach ( $ids as $i => $id ) {
			wp_update_post(
				array(
					'ID'         => $id,
					'menu_order' => $i + 1,
				)
			);
		}
		return rest_ensure_response(
			array(
				'course' => self::course_data( get_post( $c->ID ), true ),
				'before' => $before,
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Lessons
	 * ------------------------------------------------------------------- */

	/**
	 * Lesson row (lists).
	 *
	 * @param WP_Post $l Lesson.
	 * @param int     $n Number in the course.
	 * @return array
	 */
	public static function lesson_row( $l, $n = 0 ) {
		$len = AMK_Watch::duration( $l->ID );
		$has = AMK_Video::has_video( $l->ID );
		return array(
			'id'            => $l->ID,
			'n'             => $n,
			'title'         => $l->post_title,
			'status'        => 'publish' === $l->post_status ? 'publish' : 'draft',
			'hasVideo'      => $has,
			'provider'      => $has ? AMK_Video::provider( $l->ID ) : '',
			'providerLabel' => $has ? AMK_Video::provider_label( $l->ID ) : '',
			'length'        => $len,
			'lengthText'    => $len ? AMK_Watch::clock( $len ) : '',
			'access'        => (string) get_post_meta( $l->ID, '_amk_access', true ),
			'accessLabel'   => AMK_Access::label( AMK_Access::resolve( $l ) ),
			'editMe'        => (bool) get_post_meta( $l->ID, '_amk_edit_me', true ),
			'hasQuiz'       => AMK_Quiz::has( $l->ID ),
		);
	}

	/**
	 * Full lesson (editor).
	 *
	 * @param WP_Post $l Lesson.
	 * @return array
	 */
	public static function lesson_data( $l ) {
		$course = AMK_LMS::course_of( $l->ID );
		$ids    = $course ? AMK_LMS::lesson_ids( $course, false ) : array( $l->ID );
		$pos    = array_search( $l->ID, $ids, true );
		$out    = self::lesson_row( $l, false === $pos ? 0 : $pos + 1 );
		$len    = AMK_Watch::duration( $l->ID );
		$files  = array();
		foreach ( AMK_LMS::files( $l->ID ) as $f ) {
			$files[] = array(
				'id'   => (string) $f['id'],
				'name' => (string) $f['name'],
				'mode' => 'view' === $f['mode'] ? 'view' : 'download',
				'size' => size_format( (int) $f['size'] ),
				'url'  => esc_url_raw( AMK_LMS::file_url( $l->ID, $f['id'] ) ),
			);
		}
		$out['course']       = $course;
		$out['courseTitle']  = $course ? get_the_title( $course ) : '';
		$out['summary']      = (string) $l->post_content;
		$out['link']         = (string) get_post_meta( $l->ID, '_amk_video_input', true );
		$out['lengthSource'] = AMK_Watch::duration_source( $l->ID );
		$out['hms']          = array(
			'h' => $len ? (string) floor( $len / 3600 ) : '',
			'm' => $len ? (string) floor( ( $len % 3600 ) / 60 ) : '',
			's' => $len ? (string) ( $len % 60 ) : '',
		);
		$out['gdoc']         = (string) get_post_meta( $l->ID, '_amk_gdoc_url', true );
		$out['files']        = $files;
		$out['url']          = esc_url_raw( get_permalink( $l ) );
		$out['next']         = ( false !== $pos && isset( $ids[ $pos + 1 ] ) ) ? (int) $ids[ $pos + 1 ] : 0;
		$quiz                = AMK_Quiz::get( $l->ID );
		$out['quiz']         = array(
			'questions' => $quiz['questions'],
			'pass'      => '' === (string) $quiz['pass'] ? '' : (string) $quiz['pass'],
			'tries'     => (string) $quiz['tries'],
			'must_pass' => (bool) $quiz['must_pass'],
		);
		$out['quizSitePass'] = AMK_Quiz::site_pass();
		return $out;
	}

	/**
	 * GET /lessons/{id}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function lesson( $req ) {
		$l = self::post_of( $req['id'], 'amk_lesson' );
		return is_wp_error( $l ) ? $l : rest_ensure_response( self::lesson_data( $l ) );
	}

	/**
	 * POST /courses/{id}/lessons {title}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_lesson( $req ) {
		$c = self::post_of( $req['id'], 'amk_course' );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$t = trim( sanitize_text_field( (string) $req->get_param( 'title' ) ) );
		$t = '' === $t ? __( 'New lesson', 'amk-platform' ) : mb_substr( $t, 0, 150 );
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => 'amk_lesson',
					'post_title'  => $t,
					'post_status' => 'draft',
					'menu_order'  => self::last_order( $c->ID ) + 1,
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return new WP_Error( 'amk_save', __( 'The lesson could not be saved. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		update_post_meta( $id, '_amk_course_id', $c->ID );
		return rest_ensure_response( self::lesson_data( get_post( $id ) ) );
	}

	/**
	 * Highest menu_order of a course's lessons.
	 *
	 * @param int $course Course.
	 * @return int
	 */
	private static function last_order( $course ) {
		$max = 0;
		foreach ( AMK_LMS::lesson_ids( $course, false ) as $l ) {
			$max = max( $max, (int) get_post_field( 'menu_order', $l ) );
		}
		return $max;
	}

	/**
	 * POST /lessons/{id}: title, summary, status, access, link, hms, gdoc, editMe, quiz.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_lesson( $req ) {
		$l = self::post_of( $req['id'], 'amk_lesson' );
		if ( is_wp_error( $l ) ) {
			return $l;
		}
		$p      = (array) $req->get_json_params();
		$cur    = self::lesson_data( $l );
		$before = array();
		$post   = array( 'ID' => $l->ID );
		if ( array_key_exists( 'title', $p ) ) {
			$t = trim( sanitize_text_field( (string) $p['title'] ) );
			if ( '' === $t ) {
				return self::invalid( 'title', __( 'Give the lesson a title.', 'amk-platform' ) );
			}
			if ( mb_strlen( $t ) > 150 ) {
				return self::invalid( 'title', __( 'Keep the title under 150 characters.', 'amk-platform' ) );
			}
			$post['post_title'] = $t;
			$before['title']    = $cur['title'];
		}
		if ( array_key_exists( 'summary', $p ) ) {
			$s = sanitize_textarea_field( (string) $p['summary'] );
			if ( mb_strlen( $s ) > 3000 ) {
				return self::invalid( 'summary', __( 'Keep the summary under 3,000 characters.', 'amk-platform' ) );
			}
			$post['post_content'] = $s;
			$before['summary']    = $cur['summary'];
		}
		if ( array_key_exists( 'status', $p ) ) {
			$post['post_status'] = 'publish' === $p['status'] ? 'publish' : 'draft';
			$before['status']    = $cur['status'];
		}
		$access = null;
		if ( array_key_exists( 'access', $p ) ) {
			$access = sanitize_key( (string) $p['access'] );
			if ( ! array_key_exists( $access, AMK_Access::lesson_access_options() ) ) {
				return self::invalid( 'access', __( 'Choose who can watch from the list.', 'amk-platform' ) );
			}
			$before['access'] = $cur['access'];
		}
		$gdoc = null;
		if ( array_key_exists( 'gdoc', $p ) ) {
			$gdoc = esc_url_raw( trim( (string) $p['gdoc'] ), array( 'https' ) );
			if ( '' !== trim( (string) $p['gdoc'] ) && ( '' === $gdoc || ! preg_match( '#^https://docs\.google\.com/#i', $gdoc ) ) ) {
				return self::invalid( 'gdoc', __( 'Paste a Google Docs link (it starts with https://docs.google.com/).', 'amk-platform' ) );
			}
			$before['gdoc'] = $cur['gdoc'];
		}
		$secs = null;
		if ( array_key_exists( 'hms', $p ) && is_array( $p['hms'] ) ) {
			$h = isset( $p['hms']['h'] ) ? trim( (string) $p['hms']['h'] ) : '';
			$m = isset( $p['hms']['m'] ) ? trim( (string) $p['hms']['m'] ) : '';
			$s = isset( $p['hms']['s'] ) ? trim( (string) $p['hms']['s'] ) : '';
			if ( '' === $h . $m . $s ) {
				$secs = 0;
			} else {
				$secs = AMK_Watch::parse_hms( $h, $m, $s );
				if ( is_wp_error( $secs ) || false === $secs || null === $secs ) {
					return self::invalid( 'hms', is_wp_error( $secs ) ? $secs->get_error_message() : __( 'Check the video length: hours 0–23, minutes and seconds 0–59.', 'amk-platform' ) );
				}
			}
			$before['hms'] = $cur['hms'];
		}
		$quiz = null;
		if ( array_key_exists( 'quiz', $p ) ) {
			$quiz = AMK_Quiz::sanitize( $p['quiz'] );
			if ( is_wp_error( $quiz ) ) {
				return $quiz;
			}
			$before['quiz'] = $cur['quiz'];
		}
		$link = null;
		if ( array_key_exists( 'link', $p ) ) {
			$raw  = AMK_Video::clean_input( (string) $p['link'] );
			$link = trim( sanitize_text_field( $raw ) );
			if ( '' !== $link ) {
				$det = self::detect_link( $link );
				if ( ! $det['ok'] ) {
					return self::invalid( 'link', $det['error'] );
				}
			}
			$before['link'] = $cur['link'];
		}
		if ( count( $post ) > 1 ) {
			wp_update_post( wp_slash( $post ) );
		}
		if ( null !== $access ) {
			update_post_meta( $l->ID, '_amk_access', $access );
		}
		if ( null !== $gdoc ) {
			update_post_meta( $l->ID, '_amk_gdoc_url', $gdoc );
		}
		if ( null !== $quiz ) {
			AMK_Quiz::save( $l->ID, $quiz );
		}
		if ( array_key_exists( 'editMe', $p ) ) {
			$before['editMe'] = $cur['editMe'];
			update_post_meta( $l->ID, '_amk_edit_me', rest_sanitize_boolean( $p['editMe'] ) ? '1' : '' );
		}
		if ( null !== $link ) {
			if ( '' === $link ) {
				delete_post_meta( $l->ID, '_amk_video' );
				delete_post_meta( $l->ID, '_amk_video_input' );
				delete_post_meta( $l->ID, '_amk_video_rkey' );
				delete_post_meta( $l->ID, '_amk_drive_check' );
				delete_post_meta( $l->ID, '_amk_video_was' );
				if ( 'manual' !== AMK_Watch::duration_source( $l->ID ) ) {
					AMK_Watch::set_duration( $l->ID, 0, '' );
				}
			} elseif ( $link !== $cur['link'] ) {
				$err = AMK_Video::save( $l->ID, AMK_Video::detect( $link ) ? AMK_Video::detect( $link ) : 'drive', $link );
				if ( $err ) {
					return self::invalid( 'link', $err );
				}
			}
		}
		if ( null !== $secs ) {
			$auto = AMK_Watch::duration_source( $l->ID );
			if ( $secs ) {
				AMK_Watch::set_duration( $l->ID, $secs, 'manual' );
			} elseif ( 'manual' === $auto || '' === $auto ) {
				AMK_Watch::set_duration( $l->ID, 0, '' );
			}
		}
		return rest_ensure_response(
			array(
				'lesson' => self::lesson_data( get_post( $l->ID ) ),
				'before' => $before,
			)
		);
	}

	/**
	 * DELETE /lessons/{id} (to the bin; undo: restore).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_lesson( $req ) {
		$l = self::post_of( $req['id'], 'amk_lesson' );
		if ( is_wp_error( $l ) ) {
			return $l;
		}
		wp_trash_post( $l->ID );
		return rest_ensure_response( array( 'deleted' => $l->ID ) );
	}

	/**
	 * POST /lessons/{id}/restore.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function restore_lesson( $req ) {
		$l = self::trashed_of( $req['id'], 'amk_lesson' );
		if ( is_wp_error( $l ) ) {
			return $l;
		}
		if ( 'trash' === $l->post_status ) {
			self::untrash( $l->ID );
		}
		return rest_ensure_response( self::lesson_data( get_post( $l->ID ) ) );
	}

	/**
	 * POST /lessons/{id}/duplicate: a draft copy straight after the original.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function duplicate_lesson( $req ) {
		$l = self::post_of( $req['id'], 'amk_lesson' );
		if ( is_wp_error( $l ) ) {
			return $l;
		}
		$course = AMK_LMS::course_of( $l->ID );
		$id     = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'amk_lesson',
					/* translators: %s: lesson title */
					'post_title'   => mb_substr( sprintf( __( '%s (copy)', 'amk-platform' ), $l->post_title ), 0, 150 ),
					'post_content' => $l->post_content,
					'post_status'  => 'draft',
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return new WP_Error( 'amk_save', __( 'The copy could not be made. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		foreach ( array( '_amk_course_id', '_amk_access', '_amk_video_provider', '_amk_video', '_amk_video_input', '_amk_video_rkey', '_amk_video_was', '_amk_duration', '_amk_duration_s', '_amk_duration_src', '_amk_gdoc_url', '_amk_vimeo_meta', AMK_Quiz::META ) as $k ) {
			$v = get_post_meta( $l->ID, $k, true );
			if ( '' !== $v && null !== $v ) {
				update_post_meta( $id, $k, $v );
			}
		}
		foreach ( AMK_LMS::files( $l->ID ) as $f ) {
			$path = AMK_Storage::lesson_dir( $l->ID ) . $f['stored'];
			if ( is_readable( $path ) ) {
				AMK_LMS::add_file( $id, $path, $f['name'], $f['mode'] );
			}
		}
		if ( $course ) {
			$ids = AMK_LMS::lesson_ids( $course, false );
			$ids = array_values( array_diff( $ids, array( $id ) ) );
			$at  = array_search( $l->ID, $ids, true );
			array_splice( $ids, false === $at ? count( $ids ) : $at + 1, 0, array( $id ) );
			foreach ( $ids as $i => $lid ) {
				wp_update_post(
					array(
						'ID'         => $lid,
						'menu_order' => $i + 1,
					)
				);
			}
		}
		return rest_ensure_response( self::lesson_data( get_post( $id ) ) );
	}

	/**
	 * POST /lessons/{id}/move {course}: to the end of another course.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function move_lesson( $req ) {
		$l = self::post_of( $req['id'], 'amk_lesson' );
		if ( is_wp_error( $l ) ) {
			return $l;
		}
		$to = self::post_of( absint( $req->get_param( 'course' ) ), 'amk_course' );
		if ( is_wp_error( $to ) ) {
			return self::invalid( 'course', __( 'Choose the course to move the lesson to.', 'amk-platform' ) );
		}
		$from = AMK_LMS::course_of( $l->ID );
		$pos  = (int) $l->menu_order;
		update_post_meta( $l->ID, '_amk_course_id', $to->ID );
		wp_update_post(
			array(
				'ID'         => $l->ID,
				'menu_order' => self::last_order( $to->ID ) + 1,
			)
		);
		return rest_ensure_response(
			array(
				'lesson' => self::lesson_data( get_post( $l->ID ) ),
				'before' => array(
					'course' => $from,
					'order'  => $pos,
				),
			)
		);
	}

	/**
	 * POST /lessons/{id}/files (multipart: file, mode).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function upload_file( $req ) {
		$l = self::post_of( $req['id'], 'amk_lesson' );
		if ( is_wp_error( $l ) ) {
			return $l;
		}
		$files = $req->get_file_params();
		if ( empty( $files['file'] ) || ! is_array( $files['file'] ) || UPLOAD_ERR_OK !== (int) $files['file']['error'] || ! is_uploaded_file( $files['file']['tmp_name'] ) ) {
			return self::invalid( 'file', __( 'Choose a file to upload (PDF, Word, PowerPoint or a picture, up to 50 MB).', 'amk-platform' ) );
		}
		$up   = $files['file'];
		$name = sanitize_file_name( (string) $up['name'] );
		$v    = AMK_Storage::validate( $up['tmp_name'], $name, (int) $up['size'], self::FILE_TYPES, 50 * MB_IN_BYTES );
		if ( is_wp_error( $v ) ) {
			return self::invalid( 'file', $v->get_error_message() );
		}
		$stored = AMK_Storage::store( $up['tmp_name'], AMK_Storage::lesson_dir( $l->ID ) );
		if ( is_wp_error( $stored ) ) {
			return new WP_Error( 'amk_save', __( 'The file could not be saved. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		$list   = AMK_LMS::files( $l->ID );
		$list[] = array(
			'id'     => wp_generate_password( 10, false ),
			'name'   => $name,
			'stored' => $stored,
			'ext'    => $v['ext'],
			'size'   => $v['size'],
			'mode'   => 'download' === $req->get_param( 'mode' ) ? 'download' : 'view',
		);
		update_post_meta( $l->ID, '_amk_files', $list );
		return rest_ensure_response( self::lesson_data( get_post( $l->ID ) ) );
	}

	/**
	 * DELETE /lessons/{id}/files/{file}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_file( $req ) {
		$l = self::post_of( $req['id'], 'amk_lesson' );
		if ( is_wp_error( $l ) ) {
			return $l;
		}
		$list  = AMK_LMS::files( $l->ID );
		$found = false;
		foreach ( $list as $i => $f ) {
			if ( hash_equals( (string) $f['id'], (string) $req['file'] ) ) {
				AMK_Storage::delete( AMK_Storage::lesson_dir( $l->ID ) . $f['stored'] );
				unset( $list[ $i ] );
				$found = true;
			}
		}
		if ( ! $found ) {
			return new WP_Error( 'amk_missing', __( 'That file has already been removed.', 'amk-platform' ), array( 'status' => 404 ) );
		}
		update_post_meta( $l->ID, '_amk_files', array_values( $list ) );
		return rest_ensure_response( self::lesson_data( get_post( $l->ID ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Video
	 * ------------------------------------------------------------------- */

	/**
	 * What a pasted link is.
	 *
	 * @param string $link Link.
	 * @return array ok, provider, label, error, tip, lengthAuto
	 */
	public static function detect_link( $link ) {
		$link = AMK_Video::clean_input( $link );
		$out  = array(
			'ok'         => false,
			'provider'   => '',
			'label'      => '',
			'error'      => '',
			'tip'        => '',
			'lengthAuto' => false,
		);
		if ( '' === $link ) {
			return $out;
		}
		$host = strtolower( (string) wp_parse_url( preg_match( '#^[a-z][a-z0-9+.-]*://#i', $link ) ? $link : 'https://' . $link, PHP_URL_HOST ) );
		if ( preg_match( '/(^|\.)mux\.com$/', $host ) ) {
			$out['provider'] = 'mux';
			$out['label']    = 'Mux';
			$out['error']    = __( 'Mux videos are not connected to this website yet. Use a YouTube, Vimeo, Google Drive or Bunny link for now.', 'amk-platform' );
			return $out;
		}
		$provider = AMK_Video::detect( $link );
		if ( '' === $provider ) {
			$out['error'] = __( 'This link was not recognised. Paste the link from YouTube, Vimeo, Google Drive or Bunny Stream.', 'amk-platform' );
			return $out;
		}
		$r = AMK_Video::normalise( $provider, $link );
		$out['provider']   = $provider;
		$out['label']      = AMK_Video::providers()[ $provider ];
		$out['tip']        = AMK_Video::provider_note( $provider );
		$out['lengthAuto'] = 'drive' !== $provider;
		if ( $r['error'] ) {
			$out['error'] = $r['error'];
			return $out;
		}
		$out['ok'] = true;
		return $out;
	}

	/**
	 * POST /video/detect {link}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function detect( $req ) {
		return rest_ensure_response( self::detect_link( sanitize_text_field( AMK_Video::clean_input( (string) $req->get_param( 'link' ) ) ) ) );
	}
}
