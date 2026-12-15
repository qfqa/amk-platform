<?php
/**
 * AMK Students → Students: list, search, enrol / unenrol, class groups,
 * manual end date and parent links. No access to WordPress Users is needed.
 *
 * @package AMK
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Students screen.
 */
class AMK_Students {

	const PER_PAGE = 30;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_amk_student_update', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Can this account be managed here? Only site members (never staff).
	 *
	 * @param int $user_id User.
	 * @return bool
	 */
	public static function manageable( $user_id ) {
		$user = get_userdata( (int) $user_id );
		return $user && AMK_Access::is_member( $user ) && ! AMK_Caps::is_staff( $user->ID ) && ! user_can( $user, 'edit_posts' );
	}

	/**
	 * Enrol by hand until an end date (empty = no end date).
	 *
	 * @param int    $user_id User.
	 * @param string $end     Y-m-d or ''.
	 * @return bool
	 */
	public static function enrol( $user_id, $end ) {
		if ( ! self::manageable( $user_id ) || AMK_Access::is_parent( $user_id ) ) {
			return false;
		}
		$end = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $end ) ? $end : '';
		update_user_meta( $user_id, 'amk_manual_enrolled', '1' );
		update_user_meta( $user_id, 'amk_manual_end', $end );
		return AMK_Access::sync_user( $user_id );
	}

	/**
	 * Remove a manual enrolment (an active membership still gives access).
	 *
	 * @param int $user_id User.
	 * @return bool Still a student (through a membership).
	 */
	public static function unenrol( $user_id ) {
		if ( ! self::manageable( $user_id ) ) {
			return false;
		}
		update_user_meta( $user_id, 'amk_manual_enrolled', '' );
		return AMK_Access::sync_user( $user_id );
	}

	/**
	 * Set class groups.
	 *
	 * @param int   $user_id User.
	 * @param int[] $groups  Group ids.
	 * @return bool
	 */
	public static function set_groups( $user_id, $groups ) {
		if ( ! self::manageable( $user_id ) ) {
			return false;
		}
		$valid = wp_list_pluck( AMK_LMS::class_groups(), 'ID' );
		$ids   = array_values( array_intersect( array_map( 'absint', (array) $groups ), array_map( 'intval', $valid ) ) );
		update_user_meta( $user_id, 'amk_class_groups', $ids );
		return true;
	}

	/**
	 * Link a parent account (by email) to a student.
	 *
	 * @param int    $student_id Student.
	 * @param string $email      Parent's account email.
	 * @return true|WP_Error
	 */
	public static function link_parent( $student_id, $email ) {
		if ( ! self::manageable( $student_id ) || AMK_Access::is_parent( $student_id ) ) {
			return new WP_Error( 'amk_student', __( 'This account cannot have a parent link.', 'amk-platform' ) );
		}
		$parent = get_user_by( 'email', sanitize_email( $email ) );
		if ( ! $parent || ! AMK_Access::is_parent( $parent->ID ) || ! self::manageable( $parent->ID ) ) {
			return new WP_Error( 'amk_parent', __( 'No parent account uses that email. The parent first creates an account on the Log in page ("Parent or guardian").', 'amk-platform' ) );
		}
		AMK_Access::link_parent( $parent->ID, (int) $student_id );
		return true;
	}

	/**
	 * Remove a parent link.
	 *
	 * @param int $student_id Student.
	 * @param int $parent_id  Parent.
	 * @return bool
	 */
	public static function unlink_parent( $student_id, $parent_id ) {
		if ( ! self::manageable( $student_id ) || ! AMK_Access::is_parent( $parent_id ) ) {
			return false;
		}
		$kids = array_values( array_diff( AMK_Access::children_of( $parent_id ), array( (int) $student_id ) ) );
		update_user_meta( $parent_id, 'amk_children', $kids );
		return true;
	}

	/**
	 * Form handler.
	 */
	public static function handle() {
		$id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- verified next.
		if ( ! current_user_can( 'manage_amk_students' ) || ! check_admin_referer( 'amk_student_' . $id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		if ( ! self::manageable( $id ) ) {
			wp_die( esc_html__( 'This account cannot be changed here.', 'amk-platform' ), 403 );
		}
		$op  = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$msg = '';
		switch ( $op ) {
			case 'enrol':
				$end = isset( $_POST['end'] ) ? sanitize_text_field( wp_unslash( $_POST['end'] ) ) : '';
				$msg = self::enrol( $id, $end ) ? __( 'Enrolled. The student now has student access.', 'amk-platform' ) : __( 'Not enrolled: the end date is in the past, or this is a parent account.', 'amk-platform' );
				break;
			case 'unenrol':
				$msg = self::unenrol( $id ) ? __( 'Manual enrolment removed. The student still has access through their paid membership.', 'amk-platform' ) : __( 'Unenrolled. The account is now a free account.', 'amk-platform' );
				break;
			case 'groups':
				self::set_groups( $id, isset( $_POST['groups'] ) ? (array) wp_unslash( $_POST['groups'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- absint inside.
				$msg = __( 'Class groups saved.', 'amk-platform' );
				break;
			case 'link_parent':
				$res = self::link_parent( $id, isset( $_POST['parent_email'] ) ? sanitize_email( wp_unslash( $_POST['parent_email'] ) ) : '' );
				$msg = is_wp_error( $res ) ? $res->get_error_message() : __( 'Parent linked. They can now see progress and the folder (read only).', 'amk-platform' );
				break;
			case 'unlink_parent':
				self::unlink_parent( $id, isset( $_POST['parent_id'] ) ? absint( $_POST['parent_id'] ) : 0 );
				$msg = __( 'Parent link removed.', 'amk-platform' );
				break;
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'amk-students', 'student' => $id, 'amk_msg' => rawurlencode( $msg ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Matching members.
	 *
	 * @param string $search Search.
	 * @param string $type   all|student|free|parent.
	 * @param int    $page   Page.
	 * @return array users, total
	 */
	public static function query( $search, $type, $page ) {
		$roles = array(
			'student' => array( 'amk_student' ),
			'free'    => array( 'amk_free' ),
			'parent'  => array( 'amk_parent' ),
		);
		$args  = array(
			'role__in' => isset( $roles[ $type ] ) ? $roles[ $type ] : array( 'amk_student', 'amk_free', 'amk_parent' ),
			'orderby'  => 'display_name',
			'number'   => self::PER_PAGE,
			'paged'    => max( 1, (int) $page ),
			'fields'   => 'all',
		);
		if ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
		}
		$q = new WP_User_Query( $args );
		return array(
			'users' => $q->get_results(),
			'total' => (int) $q->get_total(),
		);
	}

	/**
	 * Enrolment summary.
	 *
	 * @param int $uid User.
	 * @return string
	 */
	private static function status( $uid ) {
		if ( AMK_Access::is_parent( $uid ) ) {
			return __( 'Parent', 'amk-platform' );
		}
		if ( ! AMK_Access::is_student( $uid ) ) {
			return __( 'Free account', 'amk-platform' );
		}
		$parts = array();
		if ( AMK_Access::manual_active( $uid ) ) {
			$end     = get_user_meta( $uid, 'amk_manual_end', true );
			/* translators: %s date */
			$parts[] = $end ? sprintf( __( 'enrolled by hand until %s', 'amk-platform' ), wp_date( 'j M Y', strtotime( $end ) ) ) : __( 'enrolled by hand, no end date', 'amk-platform' );
		}
		if ( AMK_Access::subscription_grants( $uid ) ) {
			$parts[] = __( 'paid membership', 'amk-platform' );
		}
		return __( 'Student', 'amk-platform' ) . ( $parts ? ' · ' . implode( ', ', $parts ) : '' );
	}

	/**
	 * Screen.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_amk_students' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to see this page.', 'amk-platform' ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification -- read-only filters.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$type   = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'all';
		$paged  = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;
		$one    = isset( $_GET['student'] ) ? absint( $_GET['student'] ) : 0;
		$msg    = isset( $_GET['amk_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['amk_msg'] ) ) : '';
		// phpcs:enable
		echo '<div class="wrap amk-admin"><h1 class="wp-heading-inline">' . esc_html__( 'Students', 'amk-platform' ) . '</h1><hr class="wp-header-end">';
		if ( $msg ) {
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
		}
		if ( $one && self::manageable( $one ) ) {
			self::render_one( $one );
			echo '</div>';
			return;
		}
		$base  = admin_url( 'admin.php?page=amk-students' );
		$types = array(
			'all'     => __( 'All', 'amk-platform' ),
			'student' => __( 'Students', 'amk-platform' ),
			'free'    => __( 'Free accounts', 'amk-platform' ),
			'parent'  => __( 'Parents', 'amk-platform' ),
		);
		echo '<ul class="subsubsub">';
		$links = array();
		foreach ( $types as $k => $l ) {
			$links[] = '<li><a href="' . esc_url( add_query_arg( 'type', $k, $base ) ) . '"' . ( $k === $type ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $l ) . '</a>';
		}
		echo implode( ' |</li>', $links ) . '</li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built above.
		echo '<form method="get" class="search-form"><input type="hidden" name="page" value="amk-students"><input type="hidden" name="type" value="' . esc_attr( $type ) . '">';
		echo '<p class="search-box"><label class="screen-reader-text" for="amk-student-search">' . esc_html__( 'Search students', 'amk-platform' ) . '</label><input type="search" id="amk-student-search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Name or email', 'amk-platform' ) . '"> <button class="button">' . esc_html__( 'Search', 'amk-platform' ) . '</button></p></form>';

		$res = self::query( $search, $type, $paged );
		echo '<table class="wp-list-table widefat fixed striped amk-students"><thead><tr><th scope="col">' . esc_html__( 'Name', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Email', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Access', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Class groups', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Parent / children', 'amk-platform' ) . '</th></tr></thead><tbody>';
		if ( ! $res['users'] ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No accounts found.', 'amk-platform' ) . '</td></tr>';
		}
		foreach ( $res['users'] as $u ) {
			$groups = array_filter( array_map( 'get_the_title', AMK_Access::groups_of( $u->ID ) ) );
			$family = AMK_Access::is_parent( $u->ID ) ? AMK_Access::children_of( $u->ID ) : AMK_Access::parents_of( $u->ID );
			$names  = array();
			foreach ( $family as $fid ) {
				$fu = get_userdata( $fid );
				if ( $fu ) {
					$names[] = $fu->display_name;
				}
			}
			echo '<tr><td><strong><a href="' . esc_url( add_query_arg( 'student', $u->ID, $base ) ) . '">' . esc_html( $u->display_name ) . '</a></strong></td><td>' . esc_html( $u->user_email ) . '</td><td>' . esc_html( self::status( $u->ID ) ) . '</td><td>' . esc_html( $groups ? implode( ', ', $groups ) : '—' ) . '</td><td>' . esc_html( $names ? implode( ', ', $names ) : '—' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		$pages = (int) ceil( $res['total'] / self::PER_PAGE );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => max( 1, $paged ), 'total' => $pages ) ) ) . '</div></div>';
		}
		echo '</div>';
	}

	/**
	 * One account.
	 *
	 * @param int $uid User.
	 */
	private static function render_one( $uid ) {
		$u      = get_userdata( $uid );
		$parent = AMK_Access::is_parent( $uid );
		$form   = function ( $op, $inner, $button, $class = 'button' ) use ( $uid ) {
			return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="amk-inline-form">'
				. wp_nonce_field( 'amk_student_' . $uid, '_wpnonce', true, false )
				. '<input type="hidden" name="action" value="amk_student_update"><input type="hidden" name="user_id" value="' . (int) $uid . '"><input type="hidden" name="op" value="' . esc_attr( $op ) . '">'
				. $inner . ' <button class="' . esc_attr( $class ) . '">' . esc_html( $button ) . '</button></form>';
		};
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=amk-students' ) ) . '">← ' . esc_html__( 'All students', 'amk-platform' ) . '</a></p>';
		echo '<div class="amk-card"><h2>' . esc_html( $u->display_name ) . '</h2><p>' . esc_html( $u->user_email ) . ' · ' . esc_html( self::status( $uid ) ) . '</p>';
		if ( ! $parent ) {
			echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=amk-folders&student=' . $uid ) ) . '">' . esc_html__( 'Open their folder', 'amk-platform' ) . '</a></p>';
		}
		echo '</div>';

		if ( ! $parent ) {
			$end = (string) get_user_meta( $uid, 'amk_manual_end', true );
			echo '<div class="amk-card"><h2>' . esc_html__( 'Enrolment', 'amk-platform' ) . '</h2>';
			echo '<p>' . esc_html__( 'Paid memberships enrol students automatically. Use this for students who pay another way. Leave the end date empty for no end date.', 'amk-platform' ) . '</p>';
			echo $form( 'enrol', '<label for="amk-end">' . esc_html__( 'Access until', 'amk-platform' ) . '</label> <input type="date" id="amk-end" name="end" value="' . esc_attr( $end ) . '">', AMK_Access::manual_active( $uid ) ? __( 'Save end date', 'amk-platform' ) : __( 'Enrol', 'amk-platform' ), 'button button-primary' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
			if ( get_user_meta( $uid, 'amk_manual_enrolled', true ) ) {
				echo $form( 'unenrol', '', __( 'Unenrol', 'amk-platform' ), 'button-link-delete' ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</div>';

			$mine  = AMK_Access::groups_of( $uid );
			$boxes = '';
			foreach ( AMK_LMS::class_groups() as $g ) {
				$boxes .= '<label style="display:block;margin:4px 0"><input type="checkbox" name="groups[]" value="' . (int) $g->ID . '" ' . checked( in_array( (int) $g->ID, $mine, true ), true, false ) . '> ' . esc_html( get_the_title( $g ) . ' — ' . AMK_LMS::class_when( $g->ID ) ) . '</label>';
			}
			echo '<div class="amk-card"><h2>' . esc_html__( 'Class groups', 'amk-platform' ) . '</h2><p>' . esc_html__( 'Students see the "Join class" button for these groups only.', 'amk-platform' ) . '</p>';
			echo $form( 'groups', $boxes ? $boxes : '<p>' . esc_html__( 'No class groups yet.', 'amk-platform' ) . '</p>', __( 'Save class groups', 'amk-platform' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			echo '</div>';

			echo '<div class="amk-card"><h2>' . esc_html__( 'Parent or guardian', 'amk-platform' ) . '</h2>';
			$pe = (string) get_user_meta( $uid, 'amk_parent_email', true );
			if ( $pe ) {
				/* translators: %s email */
				echo '<p>' . esc_html( sprintf( __( 'Parent email given at sign-up: %s', 'amk-platform' ), $pe ) ) . '</p>';
			}
			foreach ( AMK_Access::parents_of( $uid ) as $pid ) {
				$pu = get_userdata( $pid );
				echo '<p>' . esc_html( $pu->display_name . ' — ' . $pu->user_email ) . ' ' . $form( 'unlink_parent', '<input type="hidden" name="parent_id" value="' . (int) $pid . '">', __( 'Remove link', 'amk-platform' ), 'button-link-delete' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo $form( 'link_parent', '<label for="amk-pemail">' . esc_html__( 'Parent account email', 'amk-platform' ) . '</label> <input type="email" id="amk-pemail" name="parent_email" value="' . esc_attr( $pe ) . '" class="regular-text">', __( 'Link parent', 'amk-platform' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			echo '</div>';
		} else {
			echo '<div class="amk-card"><h2>' . esc_html__( 'Linked students', 'amk-platform' ) . '</h2>';
			$kids = AMK_Access::children_of( $uid );
			if ( ! $kids ) {
				echo '<p>' . esc_html__( 'None yet. Open a student and link this parent by email.', 'amk-platform' ) . '</p>';
			}
			foreach ( $kids as $kid ) {
				$ku = get_userdata( $kid );
				if ( $ku ) {
					echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=amk-students&student=' . $kid ) ) . '">' . esc_html( $ku->display_name ) . '</a></p>';
				}
			}
			echo '</div>';
		}
	}
}
