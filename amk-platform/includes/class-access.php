<?php
/**
 * Roles, the single access rule (amk_user_has_access), manual enrolment,
 * parent links and wp-admin blocking.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Access.
 */
class AMK_Access {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'show_user_profile', array( __CLASS__, 'profile_fields' ), 5 );
		add_action( 'edit_user_profile', array( __CLASS__, 'profile_fields' ), 5 );
		add_action( 'personal_options_update', array( __CLASS__, 'save_profile' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_profile' ) );
		add_action( 'amk_daily', array( __CLASS__, 'daily_reconcile' ) );
		add_action( 'amk_sync_user', array( __CLASS__, 'sync_user' ) );
		add_action( 'wp_login', array( __CLASS__, 'on_login' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'block_admin' ), 1 );
		add_filter( 'show_admin_bar', array( __CLASS__, 'admin_bar' ) );
		add_filter( 'manage_users_columns', array( __CLASS__, 'user_columns' ) );
		add_filter( 'manage_users_custom_column', array( __CLASS__, 'user_column' ), 10, 3 );
		add_action( 'init', array( __CLASS__, 'maybe_migrate' ), 20 );
	}

	/**
	 * Run the 1.0.4 course access migration once (after the post types exist).
	 */
	public static function maybe_migrate() {
		if ( '1' === get_option( 'amk_access_v104' ) ) {
			return;
		}
		self::migrate_course_access();
		update_option( 'amk_access_v104', '1', true );
	}

	/**
	 * Roles that are "site members" (not staff).
	 *
	 * @return array
	 */
	public static function member_roles() {
		return array( 'amk_free', 'amk_student', 'amk_parent', 'customer', 'subscriber' );
	}

	/**
	 * Is this user a member (student/parent/free) rather than staff?
	 *
	 * @param WP_User $user User.
	 * @return bool
	 */
	public static function is_member( $user ) {
		if ( ! $user || ! $user->exists() ) {
			return false;
		}
		if ( user_can( $user, 'edit_posts' ) || user_can( $user, 'manage_woocommerce' ) || user_can( $user, 'manage_amk_settings' ) ) {
			return false;
		}
		return (bool) array_intersect( (array) $user->roles, self::member_roles() );
	}

	/**
	 * Parent role?
	 *
	 * @param int $user_id User id.
	 * @return bool
	 */
	public static function is_parent( $user_id ) {
		$u = get_userdata( $user_id );
		return $u && in_array( 'amk_parent', (array) $u->roles, true );
	}

	/** Option: do free courses need a log in? ('1' = yes, the default; '0' = no). */
	const SITE_OPTION = 'amk_free_login';

	/**
	 * Site level: "Free courses require login" (AMK Settings → Feature switches). Default ON.
	 *
	 * @return bool
	 */
	public static function site_requires_login() {
		return '0' !== (string) get_option( self::SITE_OPTION, '1' );
	}

	/**
	 * Course types.
	 *
	 * @return array
	 */
	public static function course_types() {
		return array(
			'free'     => __( 'Free course', 'amk-platform' ),
			'students' => __( 'Paid course — students only', 'amk-platform' ),
		);
	}

	/**
	 * Course level: "Login for this course".
	 *
	 * @return array
	 */
	public static function course_login_options() {
		return array(
			''         => __( 'Use site setting', 'amk-platform' ),
			'required' => __( 'Login required', 'amk-platform' ),
			'none'     => __( 'No login needed', 'amk-platform' ),
		);
	}

	/**
	 * Lesson level: "Access".
	 *
	 * @return array
	 */
	public static function lesson_access_options() {
		return array(
			''             => __( 'Use course setting', 'amk-platform' ),
			'public'       => __( 'No login needed (free preview)', 'amk-platform' ),
			'free_account' => __( 'Login required', 'amk-platform' ),
			'students'     => __( 'Students only', 'amk-platform' ),
		);
	}

	/**
	 * Is the course free (not "students only")? Old values public/free_account count as free;
	 * a course with no type saved stays students only (never opened by accident).
	 *
	 * @param int $course_id Course.
	 * @return bool
	 */
	public static function course_is_free( $course_id ) {
		return in_array( get_post_meta( $course_id, '_amk_access', true ), array( 'free', 'public', 'free_account' ), true );
	}

	/**
	 * The course's own login setting: ''|required|none ('' = use the site setting).
	 *
	 * @param int $course_id Course.
	 * @return string
	 */
	public static function course_login( $course_id ) {
		$v = (string) get_post_meta( $course_id, '_amk_login', true );
		if ( in_array( $v, array( 'required', 'none' ), true ) ) {
			return $v;
		}
		// Before 1.0.4 "Public" was a course access value.
		if ( '' === $v && 'public' === get_post_meta( $course_id, '_amk_access', true ) && ! metadata_exists( 'post', $course_id, '_amk_login' ) ) {
			return 'none';
		}
		return '';
	}

	/**
	 * Effective access of a course or lesson, and where it comes from.
	 *
	 * Priority: lesson setting → course setting → site setting. In a paid course only an
	 * explicit lesson "No login needed" (free preview) opens a lesson to more than students.
	 *
	 * @param WP_Post|int $post Course or lesson.
	 * @return array level (public|free_account|students), from (lesson|course|site|preview), preview (bool)
	 */
	public static function resolve( $post ) {
		$post = get_post( $post );
		$out  = array(
			'level'   => 'students',
			'from'    => 'course',
			'preview' => false,
		);
		if ( ! $post ) {
			return $out;
		}
		if ( 'amk_lesson' === $post->post_type ) {
			$course_id = (int) get_post_meta( $post->ID, '_amk_course_id', true );
			$course    = $course_id ? self::resolve( $course_id ) : $out;
			$paid      = 'students' === $course['level'];
			$own       = (string) get_post_meta( $post->ID, '_amk_access', true );
			if ( 'public' === $own ) {
				return array(
					'level'   => 'public',
					'from'    => 'lesson',
					'preview' => 'public' !== $course['level'],
				);
			}
			if ( 'students' === $own || ( 'free_account' === $own && ! $paid ) ) {
				return array(
					'level'   => $own,
					'from'    => 'lesson',
					'preview' => false,
				);
			}
			// "Use course setting" (or "Login required" in a paid course, where the paid rule wins).
			if ( '' === $own && $course_id && get_post_meta( $course_id, '_amk_preview_first', true ) && 'public' !== $course['level'] ) {
				$ids = AMK_LMS::lesson_ids( $course_id );
				if ( $ids && (int) $ids[0] === (int) $post->ID ) {
					return array(
						'level'   => 'public',
						'from'    => 'preview',
						'preview' => true,
					);
				}
			}
			$course['from']    = 'site' === $course['from'] ? 'site' : 'course';
			$course['preview'] = false;
			return $course;
		}
		if ( 'amk_course' !== $post->post_type || ! self::course_is_free( $post->ID ) ) {
			return $out;
		}
		$login = self::course_login( $post->ID );
		if ( 'required' === $login ) {
			$out['level'] = 'free_account';
		} elseif ( 'none' === $login ) {
			$out['level'] = 'public';
		} else {
			$out['level'] = self::site_requires_login() ? 'free_account' : 'public';
			$out['from']  = 'site';
		}
		return $out;
	}

	/**
	 * Effective access level of a course or lesson.
	 *
	 * @param WP_Post $post Post.
	 * @return string public|free_account|students
	 */
	public static function level( $post ) {
		$r = self::resolve( $post );
		return $r['level'];
	}

	/**
	 * Visitor-facing label of an access result.
	 *
	 * @param array $r Result of resolve().
	 * @return string
	 */
	public static function label( $r ) {
		if ( 'public' === $r['level'] ) {
			return $r['preview'] ? __( 'Free preview', 'amk-platform' ) : __( 'Free – no login', 'amk-platform' );
		}
		return 'free_account' === $r['level'] ? __( 'Free with account', 'amk-platform' ) : __( 'Students', 'amk-platform' );
	}

	/**
	 * Admin badge: coloured level ("Public", "Login", "Students") and why.
	 *
	 * @param WP_Post|int $post Course or lesson.
	 * @return string HTML.
	 */
	public static function badge( $post ) {
		$post = get_post( $post );
		$r    = self::resolve( $post );
		$name = array(
			'public'       => __( 'Public', 'amk-platform' ),
			'free_account' => __( 'Login', 'amk-platform' ),
			'students'     => __( 'Students', 'amk-platform' ),
		);
		$why  = array(
			'lesson'  => __( 'set on lesson', 'amk-platform' ),
			'course'  => $post && 'amk_lesson' === $post->post_type ? __( 'from course', 'amk-platform' ) : __( 'set on course', 'amk-platform' ),
			'site'    => __( 'from site', 'amk-platform' ),
			'preview' => __( 'first lesson preview', 'amk-platform' ),
		);
		$html = '<span class="amk-access amk-access--' . esc_attr( $r['level'] ) . '">' . esc_html( $name[ $r['level'] ] ) . '</span>';
		$note = $why[ $r['from'] ];
		if ( $r['preview'] && 'lesson' === $r['from'] ) {
			$note = __( 'free preview, set on lesson', 'amk-platform' );
		}
		return $html . ' <span class="amk-access-why">' . esc_html( $note ) . '</span>';
	}

	/**
	 * 1.0.4: course access values → course type + "Login for this course".
	 * public → free + no login needed; free_account → free + use site setting (same result while
	 * "Free courses require login" is ON, which is the default). Safe to run again.
	 */
	public static function migrate_course_access() {
		$ids = get_posts(
			array(
				'post_type'      => 'amk_course',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one-off upgrade.
					array(
						'key'     => '_amk_access',
						'value'   => array( 'public', 'free_account' ),
						'compare' => 'IN',
					),
				),
			)
		);
		foreach ( $ids as $id ) {
			$old = get_post_meta( $id, '_amk_access', true );
			if ( 'public' === $old ) {
				update_post_meta( $id, '_amk_login', 'none' );
			} elseif ( ! metadata_exists( 'post', $id, '_amk_login' ) ) {
				update_post_meta( $id, '_amk_login', '' );
			}
			update_post_meta( $id, '_amk_access', 'free' );
		}
		return count( $ids );
	}

	/**
	 * THE access rule.
	 *
	 * @param int   $user_id User id.
	 * @param mixed $object  Post/id, 'students', 'free_account', or array( 'type' => 'folder', 'owner' => id ).
	 * @return bool
	 */
	public static function user_has_access( $user_id, $object ) {
		$user_id = (int) $user_id;
		if ( $user_id && AMK_Caps::is_staff( $user_id ) ) {
			return true;
		}
		if ( is_array( $object ) && isset( $object['type'] ) && 'folder' === $object['type'] ) {
			$owner = isset( $object['owner'] ) ? (int) $object['owner'] : 0;
			if ( ! $user_id || ! $owner ) {
				return false;
			}
			if ( $owner === $user_id ) {
				return true;
			}
			return in_array( $owner, self::children_of( $user_id ), true );
		}
		if ( 'students' === $object ) {
			return self::is_student( $user_id );
		}
		if ( 'free_account' === $object ) {
			return $user_id > 0;
		}
		$post = get_post( $object );
		if ( ! $post || ! in_array( $post->post_type, array( 'amk_course', 'amk_lesson' ), true ) ) {
			return false;
		}
		if ( 'publish' !== $post->post_status ) {
			return false;
		}
		$level = self::level( $post );
		if ( 'public' === $level ) {
			return true;
		}
		if ( 'free_account' === $level ) {
			return $user_id > 0;
		}
		return self::is_student( $user_id );
	}

	/**
	 * Enrolled student right now (role + live expiry check of manual enrolment).
	 *
	 * @param int $user_id User id.
	 * @return bool
	 */
	public static function is_student( $user_id ) {
		if ( ! $user_id ) {
			return false;
		}
		if ( AMK_Caps::is_staff( $user_id ) ) {
			return true;
		}
		$u = get_userdata( $user_id );
		if ( ! $u || ! in_array( 'amk_student', (array) $u->roles, true ) ) {
			return false;
		}
		// If the only source is a manual enrolment that has passed its end date, deny at once
		// (the daily task removes the role later).
		if ( get_user_meta( $user_id, 'amk_manual_enrolled', true ) && ! self::manual_active( $user_id ) && ! self::subscription_grants( $user_id ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Manual enrolment active (ticked and not past its end date)?
	 *
	 * @param int $user_id User id.
	 * @return bool
	 */
	public static function manual_active( $user_id ) {
		if ( ! get_user_meta( $user_id, 'amk_manual_enrolled', true ) ) {
			return false;
		}
		$end = get_user_meta( $user_id, 'amk_manual_end', true );
		if ( $end && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end ) ) {
			$end_dt = new DateTimeImmutable( $end . ' 23:59:59', wp_timezone() );
			if ( amk_now() > $end_dt ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Does the active subscription driver grant access (including the grace period)?
	 *
	 * @param int $user_id User id.
	 * @return bool
	 */
	public static function subscription_grants( $user_id ) {
		$status = AMK_Subscriptions::driver()->user_status( $user_id );
		if ( 'active' === $status ) {
			delete_user_meta( $user_id, 'amk_sub_inactive_since' );
			return true;
		}
		// Cancelled from the Hub: access lasts until the end of the period already paid for.
		if ( in_array( $status, array( 'cancelled', 'expired' ), true ) && AMK_Subscriptions::paid_until( $user_id ) > time() ) {
			return true;
		}
		$grace = (int) amk_setting( 'grace_days', 0 );
		if ( 'none' !== $status && $grace > 0 ) {
			$since = (int) get_user_meta( $user_id, 'amk_sub_inactive_since', true );
			if ( ! $since ) {
				$since = time();
				update_user_meta( $user_id, 'amk_sub_inactive_since', $since );
			}
			return time() < $since + $grace * DAY_IN_SECONDS;
		}
		return false;
	}

	/**
	 * Recalculate one user's student role from all sources.
	 *
	 * @param int $user_id User id.
	 * @return bool Is student after sync.
	 */
	public static function sync_user( $user_id ) {
		$user = get_userdata( (int) $user_id );
		if ( ! $user || ! self::is_member( $user ) ) {
			return false;
		}
		$should = self::manual_active( $user->ID ) || self::subscription_grants( $user->ID );
		$is     = in_array( 'amk_student', (array) $user->roles, true );
		if ( $should && ! $is ) {
			$user->add_role( 'amk_student' );
			$user->remove_role( 'amk_free' );
			update_user_meta( $user->ID, 'amk_student_since', time() );
			do_action( 'amk_student_granted', $user->ID );
		} elseif ( ! $should && $is ) {
			$user->remove_role( 'amk_student' );
			if ( ! in_array( 'amk_parent', (array) $user->roles, true ) ) {
				$user->add_role( 'amk_free' );
			}
			do_action( 'amk_student_removed', $user->ID );
		}
		if ( ! $should && get_user_meta( $user->ID, 'amk_manual_enrolled', true ) && ! self::manual_active( $user->ID ) ) {
			// Manual enrolment expired: untick it so the admin sees the real state.
			update_user_meta( $user->ID, 'amk_manual_enrolled', '' );
			update_user_meta( $user->ID, 'amk_manual_expired_on', gmdate( 'Y-m-d' ) );
		}
		return $should;
	}

	/**
	 * Daily reconciliation: every student, every manual enrolment, every subscriber.
	 */
	public static function daily_reconcile() {
		$ids = get_users(
			array(
				'role__in' => array( 'amk_student' ),
				'fields'   => 'ID',
				'number'   => 2000,
			)
		);
		$manual = get_users(
			array(
				'meta_key'   => 'amk_manual_enrolled', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery
				'fields'     => 'ID',
				'number'     => 2000,
			)
		);
		$subs = AMK_Subscriptions::driver()->subscriber_user_ids();
		foreach ( array_unique( array_map( 'intval', array_merge( $ids, $manual, $subs ) ) ) as $id ) {
			self::sync_user( $id );
		}
		update_option( 'amk_last_reconcile', time(), false );
	}

	/**
	 * Re-check on login (cheap, keeps access exact even if a hook was missed).
	 *
	 * @param string  $login Login.
	 * @param WP_User $user  User.
	 */
	public static function on_login( $login, $user ) {
		if ( self::is_member( $user ) ) {
			self::sync_user( $user->ID );
		}
	}

	/**
	 * Students and parents never see wp-admin.
	 */
	public static function block_admin() {
		if ( wp_doing_ajax() || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ! is_user_logged_in() ) {
			return;
		}
		$user = wp_get_current_user();
		if ( self::is_member( $user ) && array_intersect( (array) $user->roles, array( 'amk_free', 'amk_student', 'amk_parent' ) ) ) {
			$script = isset( $_SERVER['SCRIPT_NAME'] ) ? basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) ) : '';
			if ( in_array( $script, array( 'admin-post.php', 'admin-ajax.php', 'async-upload.php' ), true ) ) {
				return;
			}
			wp_safe_redirect( amk_page_url( 'dashboard' ) );
			exit;
		}
	}

	/**
	 * Hide the admin bar for members.
	 *
	 * @param bool $show Show.
	 * @return bool
	 */
	public static function admin_bar( $show ) {
		if ( is_user_logged_in() && self::is_member( wp_get_current_user() ) ) {
			return false;
		}
		return $show;
	}

	/**
	 * Children (students) linked to a parent.
	 *
	 * @param int $parent_id Parent id.
	 * @return int[]
	 */
	public static function children_of( $parent_id ) {
		$kids = get_user_meta( $parent_id, 'amk_children', true );
		return array_values( array_filter( array_map( 'intval', (array) $kids ) ) );
	}

	/**
	 * Parents linked to a student.
	 *
	 * @param int $student_id Student id.
	 * @return int[]
	 */
	public static function parents_of( $student_id ) {
		$ids = get_users(
			array(
				'role'   => 'amk_parent',
				'fields' => 'ID',
				'number' => 50,
			)
		);
		$out = array();
		foreach ( $ids as $pid ) {
			if ( in_array( (int) $student_id, self::children_of( $pid ), true ) ) {
				$out[] = (int) $pid;
			}
		}
		return $out;
	}

	/**
	 * Link a parent to a student.
	 *
	 * @param int $parent_id  Parent.
	 * @param int $student_id Student.
	 */
	public static function link_parent( $parent_id, $student_id ) {
		$kids   = self::children_of( $parent_id );
		$kids[] = (int) $student_id;
		update_user_meta( $parent_id, 'amk_children', array_values( array_unique( $kids ) ) );
	}

	/**
	 * Class groups a student belongs to.
	 *
	 * @param int $user_id User id.
	 * @return int[]
	 */
	public static function groups_of( $user_id ) {
		return array_values( array_filter( array_map( 'intval', (array) get_user_meta( $user_id, 'amk_class_groups', true ) ) ) );
	}

	/**
	 * Number of students assigned to a class group.
	 *
	 * @param int $group_id Group id.
	 * @return int
	 */
	public static function count_group_students( $group_id ) {
		$ids   = get_users(
			array(
				'meta_key'     => 'amk_class_groups', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_compare' => 'EXISTS',
				'fields'       => 'ID',
				'number'       => 2000,
			)
		);
		$count = 0;
		foreach ( $ids as $uid ) {
			if ( in_array( (int) $group_id, self::groups_of( $uid ), true ) && self::is_student( (int) $uid ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Profile fields (admin only).
	 *
	 * @param WP_User $user User.
	 */
	public static function profile_fields( $user ) {
		if ( ! current_user_can( 'manage_amk_students' ) ) {
			return;
		}
		wp_nonce_field( 'amk_profile', 'amk_profile_nonce' );
		$groups   = get_posts(
			array(
				'post_type'      => 'amk_class_group',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 100,
				'orderby'        => 'menu_order title',
				'order'          => 'ASC',
			)
		);
		$mine     = self::groups_of( $user->ID );
		$is_parent = in_array( 'amk_parent', (array) $user->roles, true );
		$status   = AMK_Subscriptions::driver()->user_status( $user->ID );
		echo '<h2 id="amk-student">' . esc_html__( 'AMK student settings', 'amk-platform' ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th>' . esc_html__( 'Current access', 'amk-platform' ) . '</th><td><strong>' . ( self::is_student( $user->ID ) ? esc_html__( 'Enrolled student', 'amk-platform' ) : esc_html__( 'Free account', 'amk-platform' ) ) . '</strong> · ' . esc_html__( 'Subscription:', 'amk-platform' ) . ' ' . esc_html( AMK_Subscriptions::status_label( $status ) ) . '</td></tr>';
		echo '<tr><th><label for="amk_manual_enrolled">' . esc_html__( 'Enrolled student (manual)', 'amk-platform' ) . '</label></th><td><label><input type="checkbox" id="amk_manual_enrolled" name="amk_manual_enrolled" value="1" ' . checked( '1', get_user_meta( $user->ID, 'amk_manual_enrolled', true ), false ) . '> ' . esc_html__( 'Give student access without an online subscription (e.g. families who pay by bank transfer)', 'amk-platform' ) . '</label></td></tr>';
		echo '<tr><th><label for="amk_manual_end">' . esc_html__( 'Access ends on (optional)', 'amk-platform' ) . '</label></th><td><input type="date" id="amk_manual_end" name="amk_manual_end" value="' . esc_attr( get_user_meta( $user->ID, 'amk_manual_end', true ) ) . '"><p class="description">' . esc_html__( 'Leave empty for no end date. Access is removed automatically the day after.', 'amk-platform' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Class groups', 'amk-platform' ) . '</th><td>';
		if ( ! $groups ) {
			echo esc_html__( 'No class groups yet.', 'amk-platform' );
		}
		foreach ( $groups as $g ) {
			echo '<label style="display:block"><input type="checkbox" name="amk_class_groups[]" value="' . esc_attr( $g->ID ) . '" ' . checked( in_array( $g->ID, $mine, true ), true, false ) . '> ' . esc_html( $g->post_title ) . '</label>';
		}
		echo '</td></tr>';
		echo '<tr><th><label for="amk_drive_folder">' . esc_html__( 'Google Drive folder link (optional)', 'amk-platform' ) . '</label></th><td><input type="url" class="regular-text" id="amk_drive_folder" name="amk_drive_folder" value="' . esc_attr( get_user_meta( $user->ID, 'amk_drive_folder', true ) ) . '"></td></tr>';
		echo '<tr><th><label for="amk_live_doc">' . esc_html__( 'Live Google Doc link (optional)', 'amk-platform' ) . '</label></th><td><input type="url" class="regular-text" id="amk_live_doc" name="amk_live_doc" value="' . esc_attr( get_user_meta( $user->ID, 'amk_live_doc', true ) ) . '"></td></tr>';
		$consent = get_user_meta( $user->ID, 'amk_parent_consent', true );
		if ( $consent ) {
			echo '<tr><th>' . esc_html__( 'Parent/guardian consent', 'amk-platform' ) . '</th><td>' . esc_html( get_user_meta( $user->ID, 'amk_parent_email', true ) ) . ' — ' . esc_html( isset( $consent['date'] ) ? $consent['date'] : '' ) . '<br><small>' . esc_html( isset( $consent['wording'] ) ? $consent['wording'] : '' ) . '</small></td></tr>';
		}
		if ( $is_parent ) {
			$students = get_users(
				array(
					'role__in' => array( 'amk_student', 'amk_free' ),
					'number'   => 500,
					'orderby'  => 'display_name',
				)
			);
			$kids     = self::children_of( $user->ID );
			echo '<tr><th>' . esc_html__( 'Linked students (parent can view progress and folder, read-only)', 'amk-platform' ) . '</th><td><select name="amk_children[]" multiple size="6" style="min-width:320px">';
			foreach ( $students as $s ) {
				echo '<option value="' . esc_attr( $s->ID ) . '" ' . selected( in_array( $s->ID, $kids, true ), true, false ) . '>' . esc_html( $s->display_name . ' (' . $s->user_email . ')' ) . '</option>';
			}
			echo '</select><p class="description">' . esc_html__( 'Hold Ctrl (Windows) or Cmd (Mac) to select more than one.', 'amk-platform' ) . '</p></td></tr>';
		} else {
			$parents = self::parents_of( $user->ID );
			echo '<tr><th>' . esc_html__( 'Linked parent accounts', 'amk-platform' ) . '</th><td>';
			if ( $parents ) {
				foreach ( $parents as $pid ) {
					$p = get_userdata( $pid );
					echo '<a href="' . esc_url( get_edit_user_link( $pid ) ) . '">' . esc_html( $p->display_name ) . '</a><br>';
				}
			} else {
				echo esc_html__( 'None. Link a parent from the parent\'s profile (role "AMK Parent").', 'amk-platform' );
			}
			echo '</td></tr>';
		}
		echo '</table>';
	}

	/**
	 * Save profile fields.
	 *
	 * @param int $user_id User id.
	 */
	public static function save_profile( $user_id ) {
		if ( ! current_user_can( 'manage_amk_students' ) || ! isset( $_POST['amk_profile_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['amk_profile_nonce'] ) ), 'amk_profile' ) ) {
			return;
		}
		update_user_meta( $user_id, 'amk_manual_enrolled', empty( $_POST['amk_manual_enrolled'] ) ? '' : '1' );
		$end = isset( $_POST['amk_manual_end'] ) ? sanitize_text_field( wp_unslash( $_POST['amk_manual_end'] ) ) : '';
		update_user_meta( $user_id, 'amk_manual_end', preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end ) ? $end : '' );
		$groups = isset( $_POST['amk_class_groups'] ) ? array_map( 'absint', (array) $_POST['amk_class_groups'] ) : array();
		update_user_meta( $user_id, 'amk_class_groups', array_values( array_filter( $groups ) ) );
		update_user_meta( $user_id, 'amk_drive_folder', isset( $_POST['amk_drive_folder'] ) ? esc_url_raw( wp_unslash( $_POST['amk_drive_folder'] ) ) : '' );
		update_user_meta( $user_id, 'amk_live_doc', isset( $_POST['amk_live_doc'] ) ? esc_url_raw( wp_unslash( $_POST['amk_live_doc'] ) ) : '' );
		if ( isset( $_POST['amk_children'] ) || self::is_parent( $user_id ) ) {
			$kids = isset( $_POST['amk_children'] ) ? array_map( 'absint', (array) $_POST['amk_children'] ) : array();
			update_user_meta( $user_id, 'amk_children', array_values( array_filter( $kids ) ) );
		}
		self::sync_user( $user_id );
	}

	/**
	 * Users list column.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function user_columns( $cols ) {
		$cols['amk_access'] = __( 'AMK access', 'amk-platform' );
		return $cols;
	}

	/**
	 * Users list value.
	 *
	 * @param string $val     Value.
	 * @param string $col     Column.
	 * @param int    $user_id User id.
	 * @return string
	 */
	public static function user_column( $val, $col, $user_id ) {
		if ( 'amk_access' !== $col ) {
			return $val;
		}
		if ( self::is_parent( $user_id ) ) {
			return esc_html__( 'Parent', 'amk-platform' );
		}
		if ( AMK_Caps::is_staff( $user_id ) ) {
			return esc_html__( 'Staff', 'amk-platform' );
		}
		$label = self::is_student( $user_id ) ? __( 'Student', 'amk-platform' ) : __( 'Free account', 'amk-platform' );
		if ( get_user_meta( $user_id, 'amk_manual_enrolled', true ) ) {
			$label .= ' · ' . __( 'manual', 'amk-platform' );
		}
		return esc_html( $label );
	}
}
