<?php
/**
 * Admin menu and admin screens: Overview, Video links, How to use.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
class AMK_Admin {

	/**
	 * Start.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
		add_action( 'admin_menu', array( __CLASS__, 'order_menu' ), 999 );
		// admin_menu runs before WordPress refuses unknown pages, so old links still redirect.
		add_action( 'admin_menu', array( __CLASS__, 'legacy_redirects' ), 0 );
		add_action( 'admin_init', array( __CLASS__, 'legacy_redirects' ), 0 );
		add_action( 'current_screen', array( __CLASS__, 'seen_subscribers' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_amk_save_video_links', array( __CLASS__, 'save_video_links' ) );
		add_action( 'admin_post_amk_video_csv_export', array( __CLASS__, 'video_csv_export' ) );
		add_action( 'admin_post_amk_video_csv_import', array( __CLASS__, 'video_csv_import' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( AMK_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Plugin list links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=amk-setup' ) ) . '">' . esc_html__( 'Setup', 'amk-platform' ) . '</a>' );
		return $links;
	}

	/**
	 * The six AMK menus: slug => array( title, capability, icon, position ).
	 *
	 * @return array
	 */
	public static function top_menus() {
		return array(
			'edit.php?post_type=amk_course'      => array( __( 'AMK Learning', 'amk-platform' ), 'manage_amk_learning', 'dashicons-welcome-learn-more', '3.11' ),
			'edit.php?post_type=amk_class_group' => array( __( 'AMK Classes', 'amk-platform' ), 'manage_amk_classes', 'dashicons-calendar-alt', '3.12' ),
			'amk-students'                       => array( __( 'AMK Students', 'amk-platform' ), 'manage_amk_students', 'dashicons-groups', '3.13' ),
			'edit.php?post_type=amk_testimonial' => array( __( 'AMK Content', 'amk-platform' ), 'manage_amk_content', 'dashicons-format-quote', '3.14' ),
			'edit.php?post_type=amk_enquiry'     => array( __( 'AMK Inbox', 'amk-platform' ), 'manage_amk_inbox', 'dashicons-email-alt', '3.15' ),
			'amk'                                => array( __( 'AMK Settings', 'amk-platform' ), 'manage_amk_settings', 'dashicons-admin-generic', '3.16' ),
		);
	}

	/**
	 * Menu parent of each AMK post type.
	 *
	 * @param string $post_type Post type.
	 * @return string
	 */
	public static function parent_of( $post_type ) {
		$map = array(
			'amk_course'      => 'edit.php?post_type=amk_course',
			'amk_lesson'      => 'edit.php?post_type=amk_course',
			'amk_class_group' => 'edit.php?post_type=amk_class_group',
			'amk_masterclass' => 'edit.php?post_type=amk_class_group',
			'amk_testimonial' => 'edit.php?post_type=amk_testimonial',
			'amk_faq'         => 'edit.php?post_type=amk_testimonial',
			'amk_enquiry'     => 'edit.php?post_type=amk_enquiry',
			'amk_subscriber'  => 'edit.php?post_type=amk_enquiry',
		);
		return isset( $map[ $post_type ] ) ? $map[ $post_type ] : 'amk';
	}

	/**
	 * Unread items in the inbox.
	 *
	 * @param bool $fresh Skip the per-request cache.
	 * @return array enquiries, subscribers
	 */
	public static function inbox_counts( $fresh = false ) {
		static $cache = null;
		if ( null !== $cache && ! $fresh ) {
			return $cache;
		}
		$new_enq = get_posts(
			array(
				'post_type'      => 'amk_enquiry',
				'post_status'    => 'any',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'meta_key'       => '_amk_status', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => 'new', // phpcs:ignore WordPress.DB.SlowDBQuery
				'no_found_rows'  => true,
			)
		);
		$seen    = (int) get_user_meta( get_current_user_id(), 'amk_subscribers_seen', true );
		$new_sub = get_posts(
			array(
				'post_type'      => 'amk_subscriber',
				'post_status'    => 'any',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'date_query'     => array( array( 'after' => gmdate( 'Y-m-d H:i:s', $seen ), 'column' => 'post_date_gmt' ) ),
			)
		);
		$cache = array(
			'enquiries'   => count( $new_enq ),
			'subscribers' => count( $new_sub ),
		);
		return $cache;
	}

	/**
	 * A count bubble.
	 *
	 * @param int $n Count.
	 * @return string
	 */
	private static function bubble( $n ) {
		return $n ? ' <span class="awaiting-mod count-' . (int) $n . '"><span class="pending-count">' . (int) $n . '</span></span>' : '';
	}

	/**
	 * Register the AMK menus.
	 */
	public static function menu() {
		$inbox = self::inbox_counts();
		foreach ( self::top_menus() as $slug => $m ) {
			$label = $m[0];
			$cb    = null;
			if ( 'edit.php?post_type=amk_enquiry' === $slug ) {
				$label .= self::bubble( $inbox['enquiries'] + $inbox['subscribers'] );
			} elseif ( 'amk-students' === $slug ) {
				$label .= self::bubble( AMK_Folders::count_awaiting() );
				$cb     = array( 'AMK_Students', 'render_page' );
			} elseif ( 'amk' === $slug ) {
				$cb = array( __CLASS__, 'render_overview' );
			}
			add_menu_page( $m[0], $label, $m[1], $slug, $cb ? $cb : '', $m[2], $m[3] );
		}
		// Learning.
		add_submenu_page( 'edit.php?post_type=amk_course', __( 'Video links', 'amk-platform' ), __( 'Video links', 'amk-platform' ), 'manage_amk_learning', 'amk-video-links', array( __CLASS__, 'render_video_links' ) );
		// Classes.
		add_submenu_page( 'edit.php?post_type=amk_class_group', __( 'Timetable', 'amk-platform' ), __( 'Timetable', 'amk-platform' ), 'manage_amk_classes', 'amk-timetable', array( __CLASS__, 'render_timetable' ) );
		// Students.
		add_submenu_page( 'amk-students', __( 'Students', 'amk-platform' ), __( 'Students', 'amk-platform' ), 'manage_amk_students', 'amk-students', array( 'AMK_Students', 'render_page' ) );
		$awaiting = AMK_Folders::count_awaiting();
		add_submenu_page( 'amk-students', __( 'Student folders', 'amk-platform' ), __( 'Student folders', 'amk-platform' ) . self::bubble( $awaiting ), 'manage_amk_students', 'amk-folders', array( 'AMK_Folders', 'render_admin' ) );
		// Content.
		add_submenu_page( 'edit.php?post_type=amk_testimonial', __( 'Legal text', 'amk-platform' ), __( 'Legal text', 'amk-platform' ), 'manage_amk_content', 'amk-legal', array( 'AMK_Legal', 'render_admin' ) );
		// Settings.
		add_submenu_page( 'amk', __( 'Overview', 'amk-platform' ), __( 'Overview', 'amk-platform' ), 'manage_amk_settings', 'amk', array( __CLASS__, 'render_overview' ) );
		add_submenu_page( 'amk', __( 'Full website setup', 'amk-platform' ), __( 'Setup', 'amk-platform' ), 'manage_amk_settings', 'amk-setup', array( 'AMK_Setup', 'render_page' ) );
		add_submenu_page( 'amk', __( 'Settings', 'amk-platform' ), __( 'Settings', 'amk-platform' ), 'manage_amk_settings', 'amk-settings', array( 'AMK_Settings', 'render_page' ) );
		add_submenu_page( 'amk', __( 'Feature switches', 'amk-platform' ), __( 'Feature switches', 'amk-platform' ), 'manage_amk_settings', 'amk-features', array( 'AMK_Features', 'render_page' ) );
		add_submenu_page( 'amk', __( 'Site Manager', 'amk-platform' ), __( 'Site Manager', 'amk-platform' ), 'manage_options', 'amk-site-manager', array( 'AMK_Caps', 'render_page' ) );
		add_submenu_page( 'amk', __( 'Email delivery', 'amk-platform' ), __( 'Email delivery', 'amk-platform' ), 'amk_email_delivery', 'amk-email', array( 'AMK_Submissions', 'render_email_delivery' ) );
		add_submenu_page( 'amk', __( 'Troubleshooting', 'amk-platform' ), __( 'Troubleshooting', 'amk-platform' ), 'manage_amk_settings', 'amk-troubleshooting', array( 'AMK_Settings', 'render_troubleshooting' ) );
		add_submenu_page( 'amk', __( 'How to use', 'amk-platform' ), __( 'How to use', 'amk-platform' ), 'manage_amk_settings', 'amk-help', array( __CLASS__, 'render_help' ) );
	}

	/**
	 * Order each AMK sub-menu (WordPress adds post types in between) and add the inbox bubbles.
	 */
	public static function order_menu() {
		global $submenu;
		$orders = array(
			'edit.php?post_type=amk_course'      => array( 'edit.php?post_type=amk_course', 'edit.php?post_type=amk_lesson', 'amk-video-links' ),
			'edit.php?post_type=amk_class_group' => array( 'edit.php?post_type=amk_class_group', 'edit.php?post_type=amk_masterclass', 'amk-timetable' ),
			'amk-students'                       => array( 'amk-students', 'amk-folders' ),
			'edit.php?post_type=amk_testimonial' => array( 'edit.php?post_type=amk_testimonial', 'edit.php?post_type=amk_faq', 'amk-legal' ),
			'edit.php?post_type=amk_enquiry'     => array( 'edit.php?post_type=amk_enquiry', 'edit.php?post_type=amk_subscriber' ),
			'amk'                                => array( 'amk', 'amk-setup', 'amk-settings', 'amk-features', 'amk-site-manager', 'amk-email', 'amk-troubleshooting', 'amk-help' ),
		);
		$inbox  = self::inbox_counts();
		foreach ( $orders as $parent => $order ) {
			if ( empty( $submenu[ $parent ] ) ) {
				continue;
			}
			$items = $submenu[ $parent ];
			foreach ( $items as $i => $item ) {
				if ( 'edit.php?post_type=amk_enquiry' === $item[2] ) {
					$items[ $i ][0] .= self::bubble( $inbox['enquiries'] );
				} elseif ( 'edit.php?post_type=amk_subscriber' === $item[2] ) {
					$items[ $i ][0] .= self::bubble( $inbox['subscribers'] );
				}
			}
			usort(
				$items,
				function ( $a, $b ) use ( $order ) {
					$ia = array_search( $a[2], $order, true );
					$ib = array_search( $b[2], $order, true );
					$ia = false === $ia ? 50 : $ia;
					$ib = false === $ib ? 50 : $ib;
					return $ia - $ib;
				}
			);
			$submenu[ $parent ] = $items; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	}

	/**
	 * Old AMK admin links keep working: they go to the same screen in its new menu.
	 */
	public static function legacy_redirects() {
		global $pagenow;
		// phpcs:disable WordPress.Security.NonceVerification -- read-only redirect.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$map  = array(
			'amk-overview'      => 'admin.php?page=amk',
			'amk-video'         => 'admin.php?page=amk-video-links',
			'amk-enquiries'     => 'edit.php?post_type=amk_enquiry',
			'amk-subscribers'   => 'edit.php?post_type=amk_subscriber',
			'amk-email-delivery' => 'admin.php?page=amk-email',
			'amk-feature-switches' => 'admin.php?page=amk-features',
		);
		if ( 'admin.php' === $pagenow && isset( $map[ $page ] ) ) {
			wp_safe_redirect( admin_url( $map[ $page ] ) );
			exit;
		}
		// Settings tab links from before the Feature switches screen.
		if ( 'admin.php' === $pagenow && 'amk-settings' === $page && isset( $_GET['tab'] ) && 'features' === $_GET['tab'] ) {
			wp_safe_redirect( admin_url( 'admin.php?page=amk-features' ) );
			exit;
		}
		// phpcs:enable
	}

	/**
	 * Mark subscribers as seen when the list is opened.
	 *
	 * @param WP_Screen $screen Screen.
	 */
	public static function seen_subscribers( $screen ) {
		if ( $screen && 'edit-amk_subscriber' === $screen->id ) {
			update_user_meta( get_current_user_id(), 'amk_subscribers_seen', time() );
		}
	}

	/**
	 * Is the current admin screen one of ours?
	 *
	 * @return bool
	 */
	public static function is_amk_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		if ( false !== strpos( (string) $screen->id, 'amk' ) ) {
			return true;
		}
		return in_array( $screen->post_type, array( 'amk_course', 'amk_lesson', 'amk_class_group', 'amk_masterclass', 'amk_testimonial', 'amk_faq', 'amk_enquiry', 'amk_subscriber', 'product' ), true ) || in_array( $screen->id, array( 'user-edit', 'profile', 'users' ), true );
	}

	/**
	 * Admin assets (only on AMK screens).
	 */
	public static function assets() {
		if ( ! self::is_amk_screen() ) {
			return;
		}
		wp_enqueue_style( 'amk-admin', AMK_URL . 'assets/css/admin.css', array(), AMK_VERSION );
		wp_enqueue_script( 'amk-admin', AMK_URL . 'assets/js/admin.js', array(), AMK_VERSION, true );
		wp_localize_script(
			'amk-admin',
			'AMKAdmin',
			array(
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'choose' => __( 'Choose image', 'amk-platform' ),
				'use'    => __( 'Use this image', 'amk-platform' ),
				'saved'  => __( 'Order saved', 'amk-platform' ),
				'error'  => __( 'Could not save — please reload the page.', 'amk-platform' ),
				'sure'   => __( 'Are you sure?', 'amk-platform' ),
				/* translators: %s provider name, e.g. YouTube */
				'detected'  => __( 'Detected: %s', 'amk-platform' ),
				'providers' => AMK_Video::providers(),
				'driveCheck' => wp_create_nonce( 'amk_drive_check' ),
				'checking'   => __( 'Checking…', 'amk-platform' ),
				'checkFail'  => __( 'The check did not finish. Reload the page to try again.', 'amk-platform' ),
			)
		);
		$screen = get_current_screen();
		if ( $screen && false !== strpos( (string) $screen->id, 'amk-settings' ) ) {
			wp_enqueue_media();
		}
	}

	/* ---------------------------------------------------------------------
	 * Overview
	 * ------------------------------------------------------------------- */

	/**
	 * AMK Classes → Timetable: weekly groups and upcoming masterclasses.
	 */
	public static function render_timetable() {
		if ( ! current_user_can( 'manage_amk_classes' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to see this page.', 'amk-platform' ), 403 );
		}
		$days   = AMK_CPTs::options( 'day' );
		$order  = array_flip( array_keys( $days ) );
		$groups = AMK_LMS::class_groups();
		usort(
			$groups,
			function ( $a, $b ) use ( $order ) {
				$da = get_post_meta( $a->ID, '_amk_day', true );
				$db = get_post_meta( $b->ID, '_amk_day', true );
				$oa = isset( $order[ $da ] ) ? $order[ $da ] : 99;
				$ob = isset( $order[ $db ] ) ? $order[ $db ] : 99;
				return $oa === $ob ? strcmp( (string) get_post_meta( $a->ID, '_amk_start', true ), (string) get_post_meta( $b->ID, '_amk_start', true ) ) : $oa - $ob;
			}
		);
		$status = array(
			'open'    => __( 'Open', 'amk-platform' ),
			'filling' => __( 'Filling up', 'amk-platform' ),
			'full'    => __( 'Full', 'amk-platform' ),
		);
		echo '<div class="wrap amk-admin"><h1 class="wp-heading-inline">' . esc_html__( 'Timetable', 'amk-platform' ) . '</h1> <a class="page-title-action" href="' . esc_url( admin_url( 'post-new.php?post_type=amk_class_group' ) ) . '">' . esc_html__( 'Add class group', 'amk-platform' ) . '</a><hr class="wp-header-end">';
		echo '<h2>' . esc_html__( 'Weekly class groups', 'amk-platform' ) . '</h2>';
		echo '<table class="widefat striped amk-timetable"><thead><tr><th scope="col">' . esc_html__( 'When', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Class group', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Places', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Students linked', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Meeting link', 'amk-platform' ) . '</th></tr></thead><tbody>';
		if ( ! $groups ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No class groups yet.', 'amk-platform' ) . '</td></tr>';
		}
		foreach ( $groups as $g ) {
			$av  = AMK_LMS::class_availability( $g->ID );
			$url = (string) get_post_meta( $g->ID, '_amk_meeting_url', true );
			/* translators: 1: places left, 2: total, 3: status */
			$places = $av['total'] ? sprintf( __( '%1$d of %2$d left · %3$s', 'amk-platform' ), $av['left'], $av['total'], $status[ $av['status'] ] ) : $status[ $av['status'] ];
			echo '<tr><td>' . esc_html( AMK_LMS::class_when( $g->ID ) ) . '</td><td><a href="' . esc_url( get_edit_post_link( $g->ID ) ) . '">' . esc_html( get_the_title( $g ) ) . '</a></td><td>' . esc_html( $places ) . '</td><td>' . (int) AMK_Access::count_group_students( $g->ID ) . '</td><td>' . ( $url ? '✓ ' . esc_html__( 'Set', 'amk-platform' ) : '<span class="amk-warn">' . esc_html__( 'Missing', 'amk-platform' ) . '</span>' ) . '</td></tr>';
		}
		echo '</tbody></table>';

		echo '<h2 style="margin-top:2em">' . esc_html__( 'Upcoming masterclasses', 'amk-platform' ) . ' <a class="page-title-action" href="' . esc_url( admin_url( 'post-new.php?post_type=amk_masterclass' ) ) . '">' . esc_html__( 'Add masterclass', 'amk-platform' ) . '</a></h2>';
		echo '<table class="widefat striped amk-timetable"><thead><tr><th scope="col">' . esc_html__( 'When', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Masterclass', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Places left', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Product', 'amk-platform' ) . '</th></tr></thead><tbody>';
		$mcs = AMK_LMS::upcoming_masterclasses( 50 );
		if ( ! $mcs ) {
			echo '<tr><td colspan="4">' . esc_html__( 'No upcoming masterclasses.', 'amk-platform' ) . '</td></tr>';
		}
		foreach ( $mcs as $m ) {
			$pid  = (int) get_post_meta( $m->ID, '_amk_product_id', true );
			$prod = ( $pid && function_exists( 'wc_get_product' ) ) ? wc_get_product( $pid ) : null;
			$cap  = (int) get_post_meta( $m->ID, '_amk_capacity', true );
			if ( $prod && $prod->managing_stock() ) {
				$left = (string) max( 0, (int) $prod->get_stock_quantity() );
			} else {
				$left = $cap > 0 ? (string) $cap : __( 'No limit', 'amk-platform' );
			}
			echo '<tr><td>' . esc_html( AMK_LMS::masterclass_when( $m->ID ) ) . '</td><td><a href="' . esc_url( get_edit_post_link( $m->ID ) ) . '">' . esc_html( get_the_title( $m ) ) . '</a></td><td>' . esc_html( $left ) . '</td><td>' . ( $prod ? '<a href="' . esc_url( get_edit_post_link( $pid ) ) . '">' . esc_html( $prod->get_name() ) . '</a>' : '—' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Overview. screen.
	 */
	public static function render_overview() {
		if ( ! current_user_can( 'manage_amk_settings' ) ) {
			return;
		}
		$enquiries = wp_count_posts( 'amk_enquiry' );
		$new       = (int) self::count_meta( 'amk_enquiry', '_amk_status', 'new' );
		$subs      = wp_count_posts( 'amk_subscriber' );
		$students  = count( get_users( array( 'role' => 'amk_student', 'fields' => 'ID' ) ) );
		$free      = count( get_users( array( 'role' => 'amk_free', 'fields' => 'ID' ) ) );
		$awaiting  = AMK_Folders::count_awaiting();
		$setup     = AMK_Setup::is_done();

		echo '<div class="wrap amk-admin"><h1>' . esc_html__( 'AMK English Tutoring', 'amk-platform' ) . '</h1>';
		if ( ! $setup && current_user_can( 'manage_amk_settings' ) ) {
			echo '<div class="amk-callout amk-callout--gold"><h2>' . esc_html__( 'Start here: build the whole website in one click', 'amk-platform' ) . '</h2><p>' . esc_html__( 'The setup creates every page, the menus, the courses and lessons, the resources shop, the class timetable, the student membership and the legal pages, ready for your own words and photos.', 'amk-platform' ) . '</p><p><a class="button button-primary button-hero" href="' . esc_url( admin_url( 'admin.php?page=amk-setup' ) ) . '">' . esc_html__( 'Open Full website setup', 'amk-platform' ) . '</a></p></div>';
		}
		echo '<div class="amk-cards">';
		$cards = array(
			array( __( 'New enquiries', 'amk-platform' ), $new, admin_url( 'edit.php?post_type=amk_enquiry' ), sprintf( /* translators: %d count */ __( '%d in total', 'amk-platform' ), isset( $enquiries->publish ) ? (int) $enquiries->publish + (int) $enquiries->private : 0 ) ),
			array( __( 'Files waiting for feedback', 'amk-platform' ), $awaiting, admin_url( 'admin.php?page=amk-folders' ), __( 'In student folders', 'amk-platform' ) ),
			array( __( 'Enrolled students', 'amk-platform' ), $students, admin_url( 'users.php?role=amk_student' ), sprintf( /* translators: %d count */ __( '%d free accounts', 'amk-platform' ), $free ) ),
			array( __( 'Newsletter subscribers', 'amk-platform' ), isset( $subs->private ) ? (int) $subs->private + (int) $subs->publish : 0, admin_url( 'edit.php?post_type=amk_subscriber' ), __( 'With saved consent', 'amk-platform' ) ),
		);
		foreach ( $cards as $c ) {
			echo '<a class="amk-card" href="' . esc_url( $c[2] ) . '"><span class="amk-card__num">' . esc_html( number_format_i18n( $c[1] ) ) . '</span><strong>' . esc_html( $c[0] ) . '</strong><span>' . esc_html( $c[3] ) . '</span></a>';
		}
		echo '</div>';

		if ( $setup ) {
			AMK_Setup::render_checklist();
		}

		echo '<h2>' . esc_html__( 'Quick links', 'amk-platform' ) . '</h2><ul class="amk-links">';
		$links = array(
			admin_url( 'admin.php?page=amk-video-links' )                => __( 'Paste video links for lessons', 'amk-platform' ),
			admin_url( 'edit.php?post_type=amk_class_group' )            => __( 'Edit class groups and the timetable', 'amk-platform' ),
			admin_url( 'edit.php?post_type=amk_masterclass' )            => __( 'Add a masterclass', 'amk-platform' ),
			admin_url( 'edit.php?post_type=product&product_cat=resources' ) => __( 'Resources in the shop', 'amk-platform' ),
			admin_url( 'users.php' )                                     => __( 'Students, parents and enrolment (Users)', 'amk-platform' ),
			admin_url( 'edit.php?post_type=amk_testimonial&post_status=pending' ) => __( 'Reviews waiting for approval', 'amk-platform' ),
			admin_url( 'admin.php?page=amk-help' )                       => __( 'How to use this website', 'amk-platform' ),
		);
		foreach ( $links as $url => $label ) {
			echo '<li><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Count posts of a type with a meta value.
	 *
	 * @param string $pt    Post type.
	 * @param string $key   Meta key.
	 * @param string $value Value.
	 * @return int
	 */
	private static function count_meta( $pt, $key, $value ) {
		$q = new WP_Query(
			array(
				'post_type'      => $pt,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => $key, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $value, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return (int) $q->found_posts;
	}

	/* ---------------------------------------------------------------------
	 * Video links
	 * ------------------------------------------------------------------- */

	/**
	 * Lessons grouped by course (all statuses except bin).
	 *
	 * @return array course_id => [ 'title' => …, 'lessons' => WP_Post[] ]
	 */
	public static function lessons_by_course() {
		$out     = array();
		$courses = get_posts(
			array(
				'post_type'      => 'amk_course',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => -1,
				'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
			)
		);
		foreach ( $courses as $c ) {
			$out[ $c->ID ] = array( 'title' => $c->post_title, 'status' => $c->post_status, 'lessons' => array() );
		}
		$out[0]  = array( 'title' => __( 'Lessons without a course', 'amk-platform' ), 'status' => 'publish', 'lessons' => array() );
		$lessons = get_posts(
			array(
				'post_type'      => 'amk_lesson',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => -1,
				'orderby'        => array( 'menu_order' => 'ASC', 'ID' => 'ASC' ),
			)
		);
		foreach ( $lessons as $l ) {
			$cid = (int) get_post_meta( $l->ID, '_amk_course_id', true );
			$cid = isset( $out[ $cid ] ) ? $cid : 0;
			$out[ $cid ]['lessons'][] = $l;
		}
		if ( ! $out[0]['lessons'] ) {
			unset( $out[0] );
		}
		return $out;
	}

	/**
	 * Count lessons with / without a video.
	 *
	 * @return array [with, total]
	 */
	public static function video_counts() {
		$with  = 0;
		$total = 0;
		foreach ( self::lessons_by_course() as $c ) {
			foreach ( $c['lessons'] as $l ) {
				++$total;
				if ( AMK_Video::has_video( $l->ID ) ) {
					++$with;
				}
			}
		}
		return array( $with, $total );
	}

	/**
	 * Video links screen.
	 */
	public static function render_video_links() {
		if ( ! current_user_can( 'manage_amk_learning' ) ) {
			return;
		}
		$errors = get_transient( 'amk_video_errors_' . get_current_user_id() );
		$errors = is_array( $errors ) ? $errors : array();
		delete_transient( 'amk_video_errors_' . get_current_user_id() );
		list( $with, $total ) = self::video_counts();

		echo '<div class="wrap amk-admin"><h1>' . esc_html__( 'Video links', 'amk-platform' ) . '</h1>';
		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$n = absint( $_GET['saved'] ); // phpcs:ignore WordPress.Security.NonceVerification
			/* translators: %d number of lessons */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d lesson updated.', '%d lessons updated.', $n, 'amk-platform' ), $n ) ) . '</p></div>';
		}
		if ( isset( $_GET['imported'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$n = absint( $_GET['imported'] ); // phpcs:ignore WordPress.Security.NonceVerification
			/* translators: %d number of lessons */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( 'CSV imported: %d lesson updated.', 'CSV imported: %d lessons updated.', $n, 'amk-platform' ), $n ) ) . '</p></div>';
		}
		if ( isset( $_GET['csv_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The CSV file could not be read. Please upload the file you exported from this screen (columns: course, lesson, drive_link).', 'amk-platform' ) . '</p></div>';
		}
		if ( $errors ) {
			/* translators: %d number of lessons */
			echo '<div class="notice notice-error"><p>' . esc_html( sprintf( _n( '%d link was not saved — see the message in red below.', '%d links were not saved — see the messages in red below.', count( $errors ), 'amk-platform' ), count( $errors ) ) ) . '</p></div>';
		}

		/* translators: 1: lessons with a video, 2: all lessons */
		echo '<p class="amk-count"><strong>' . esc_html( sprintf( __( '%1$d of %2$d lessons have a video', 'amk-platform' ), $with, $total ) ) . '</strong></p>';
		$nolen = AMK_Watch::drive_without_length();
		if ( $nolen ) {
			/* translators: %d number of lessons */
			echo '<div class="notice notice-warning" data-amk-nolength><p>⚠️ ' . esc_html( sprintf( _n( '%d Google Drive lesson has no length. Type its "Video playback time" on the lesson: watch tracking needs it to work out how much a student watched.', '%d Google Drive lessons have no length. Type their "Video playback time" on each lesson: watch tracking needs it to work out how much a student watched.', $nolen, 'amk-platform' ), $nolen ) ) . '</p></div>';
		}
		echo '<div class="amk-callout"><h2>' . esc_html__( 'How to add a Google Drive video', 'amk-platform' ) . '</h2><ol>'
			. '<li>' . esc_html__( 'Upload the video to Google Drive.', 'amk-platform' ) . '</li>'
			. '<li>' . esc_html__( 'Right-click it → Share → under "General access" choose "Anyone with the link" and role "Viewer".', 'amk-platform' ) . '</li>'
			. '<li>' . esc_html__( 'Click the ⚙ (settings) in the Share box and untick "Viewers and commenters can see the option to download, print and copy".', 'amk-platform' ) . '</li>'
			. '<li>' . esc_html__( 'Click "Copy link" and paste it next to the lesson below. Any Drive link format works — it is turned into a player link automatically.', 'amk-platform' ) . '</li></ol>'
			. '<p>' . esc_html__( 'AMK video player: with a Google Drive API key (AMK Settings → Video), Drive videos play in the AMK player. The Status column shows "Drive – custom player ✓" when Google lets the AMK player stream the file, or "Drive – fallback player" with the reason (for example downloading switched off for viewers) — then the Drive player is used, as before.', 'amk-platform' ) . '</p>'
			. '<p>' . esc_html__( 'YouTube (recommended for free courses): upload the video as "Unlisted" and paste any YouTube link — watch, youtu.be, Shorts or embed. The provider is detected from the link you paste and shown next to it.', 'amk-platform' ) . '</p>'
			. '<p class="amk-warn"><strong>' . esc_html__( 'Please note:', 'amk-platform' ) . '</strong> ' . esc_html__( 'Videos are only shown to people who are allowed to watch the lesson, and on computers a transparent cover hides Drive\'s pop-out button (AMK Settings → Video → "Hide Drive pop-out button"). But anyone who gets hold of a Drive link can still share it — the cover does not prevent that. For paid lessons, Bunny Stream (with token security) or a paid Vimeo plan with domain privacy is safer; you can change the provider per lesson.', 'amk-platform' ) . '</p></div>';

		$courses = self::lessons_by_course();
		if ( ! $courses ) {
			echo '<p>' . esc_html__( 'There are no lessons yet. Run AMK Settings → Setup or add a course and lessons first.', 'amk-platform' ) . '</p></div>';
			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'amk_save_video_links', 'amk_nonce' );
		echo '<input type="hidden" name="action" value="amk_save_video_links">';
		foreach ( $courses as $cid => $c ) {
			echo '<h2 class="amk-course-title">' . esc_html( $c['title'] ) . ( 'publish' !== $c['status'] ? ' <em>(' . esc_html( $c['status'] ) . ')</em>' : '' ) . '</h2>';
			echo '<table class="widefat striped amk-video-table"><thead><tr><th class="amk-col-lesson">' . esc_html__( 'Lesson', 'amk-platform' ) . '</th><th class="amk-col-provider">' . esc_html__( 'Provider', 'amk-platform' ) . '</th><th>' . esc_html__( 'Video link', 'amk-platform' ) . '</th><th class="amk-col-access">' . esc_html__( 'Access', 'amk-platform' ) . '</th><th class="amk-col-status">' . esc_html__( 'Status', 'amk-platform' ) . '</th></tr></thead><tbody>';
			if ( ! $c['lessons'] ) {
				echo '<tr><td colspan="5">' . esc_html__( 'No lessons in this course yet.', 'amk-platform' ) . '</td></tr>';
			}
			foreach ( $c['lessons'] as $l ) {
				$err      = isset( $errors[ $l->ID ] ) ? $errors[ $l->ID ] : null;
				$provider = $err ? $err['provider'] : AMK_Video::provider( $l->ID );
				$value    = $err ? $err['input'] : (string) get_post_meta( $l->ID, '_amk_video_input', true );
				$id       = 'amk-video-' . $l->ID;
				echo '<tr id="lesson-' . esc_attr( $l->ID ) . '"><td><label for="' . esc_attr( $id ) . '"><a href="' . esc_url( get_edit_post_link( $l->ID ) ) . '">' . esc_html( $l->post_title ) . '</a></label>' . ( 'publish' !== $l->post_status ? ' <em>(' . esc_html( $l->post_status ) . ')</em>' : '' ) . '</td>';
				echo '<td><select name="provider[' . esc_attr( $l->ID ) . ']" aria-label="' . esc_attr__( 'Video provider', 'amk-platform' ) . '" data-amk-video-provider>';
				foreach ( AMK_Video::providers() as $k => $lab ) {
					echo '<option value="' . esc_attr( $k ) . '" ' . selected( $k, $provider, false ) . '>' . esc_html( $lab ) . '</option>';
				}
				echo '</select></td>';
				echo '<td><input type="text" class="large-text" id="' . esc_attr( $id ) . '" name="video[' . esc_attr( $l->ID ) . ']" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr__( 'Paste a Google Drive or YouTube link', 'amk-platform' ) . '" data-amk-video-input><span class="amk-detected" data-amk-detected aria-live="polite"></span>';
				echo '<input type="hidden" name="was[' . esc_attr( $l->ID ) . ']" value="' . esc_attr( $err ? '' : $value ) . '"><input type="hidden" name="was_provider[' . esc_attr( $l->ID ) . ']" value="' . esc_attr( $err ? '' : $provider ) . '">';
				if ( $err ) {
					echo '<p class="amk-field-error" role="alert">' . esc_html( $err['error'] ) . '</p>';
				}
				$acc = (string) get_post_meta( $l->ID, '_amk_access', true );
				echo '</td><td><select name="access[' . esc_attr( $l->ID ) . ']" aria-label="' . esc_attr( sprintf( /* translators: %s lesson title */ __( 'Access for %s', 'amk-platform' ), $l->post_title ) ) . '">';
				foreach ( AMK_Access::lesson_access_options() as $k => $lab ) {
					echo '<option value="' . esc_attr( $k ) . '" ' . selected( $k, $acc, false ) . '>' . esc_html( $lab ) . '</option>';
				}
				echo '</select><input type="hidden" name="was_access[' . esc_attr( $l->ID ) . ']" value="' . esc_attr( $acc ) . '"><div class="amk-access-now">' . wp_kses_post( AMK_Access::badge( $l ) ) . '</div>';
				echo '</td><td>' . ( AMK_Video::has_video( $l->ID ) ? '<span class="amk-ok">✓ ' . esc_html__( 'Video set', 'amk-platform' ) . '</span><br><span class="amk-provider">' . esc_html( AMK_Video::provider_label( $l->ID ) ) . '</span><div class="amk-player-check" data-amk-player-check="' . (int) $l->ID . '">' . AMK_Player::status_html( $l->ID ) . '</div>' . AMK_Watch::length_html( $l->ID ) : '<span class="amk-no">✗ ' . esc_html__( 'Video coming soon', 'amk-platform' ) . '</span>' ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		submit_button( __( 'Save all', 'amk-platform' ), 'primary large', 'submit', true );
		echo '</form>';

		echo '<h2>' . esc_html__( 'Many links at once (optional)', 'amk-platform' ) . '</h2><p>' . esc_html__( 'Download the list as a spreadsheet (CSV), paste the Drive links into the drive_link column, save it as CSV and upload it again. Lessons are matched by their ID (or by course and lesson title).', 'amk-platform' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=amk_video_csv_export' ), 'amk_video_csv_export' ) ) . '">' . esc_html__( 'Download CSV', 'amk-platform' ) . '</a></p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'amk_video_csv_import', 'amk_nonce' );
		echo '<input type="hidden" name="action" value="amk_video_csv_import"><label for="amk-video-csv">' . esc_html__( 'Upload CSV', 'amk-platform' ) . '</label> <input type="file" id="amk-video-csv" name="csv" accept=".csv,text/csv"> ';
		submit_button( __( 'Import links', 'amk-platform' ), 'secondary', 'submit', false );
		echo '</form></div>';
	}

	/**
	 * Save one lesson link; returns '' on success or an error message.
	 *
	 * @param int    $lesson_id Lesson.
	 * @param string $provider  Provider.
	 * @param string $input     Raw link.
	 * @return string
	 */
	public static function save_one( $lesson_id, $provider, $input ) {
		$input = trim( (string) $input );
		if ( '' === $input ) {
			delete_post_meta( $lesson_id, '_amk_video' );
			delete_post_meta( $lesson_id, '_amk_video_input' );
			delete_post_meta( $lesson_id, '_amk_video_rkey' );
			delete_post_meta( $lesson_id, '_amk_drive_check' );
			delete_post_meta( $lesson_id, '_amk_vimeo_check' );
			delete_post_meta( $lesson_id, '_amk_vimeo_meta' );
			update_post_meta( $lesson_id, '_amk_video_provider', array_key_exists( $provider, AMK_Video::providers() ) ? $provider : 'drive' );
			return '';
		}
		return AMK_Video::save( $lesson_id, $provider, $input );
	}

	/**
	 * Handle "Save all".
	 */
	public static function save_video_links() {
		if ( ! current_user_can( 'manage_amk_learning' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		check_admin_referer( 'amk_save_video_links', 'amk_nonce' );
		$videos    = isset( $_POST['video'] ) ? (array) wp_unslash( $_POST['video'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$providers = isset( $_POST['provider'] ) ? (array) wp_unslash( $_POST['provider'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$was       = isset( $_POST['was'] ) ? (array) wp_unslash( $_POST['was'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$was_prov  = isset( $_POST['was_provider'] ) ? (array) wp_unslash( $_POST['was_provider'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$errors    = array();
		$done      = array();
		foreach ( $videos as $id => $input ) {
			$id       = absint( $id );
			// A pasted embed code becomes its address first (sanitising would strip the <iframe> with it).
			$input    = sanitize_text_field( AMK_Video::clean_input( (string) $input ) );
			$provider = isset( $providers[ $id ] ) ? sanitize_key( $providers[ $id ] ) : 'drive';
			if ( ! $id || 'amk_lesson' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$old      = isset( $was[ $id ] ) ? sanitize_text_field( (string) $was[ $id ] ) : null;
			$old_prov = isset( $was_prov[ $id ] ) ? sanitize_key( $was_prov[ $id ] ) : null;
			if ( $old === $input && $old_prov === $provider ) {
				continue;
			}
			$err = self::save_one( $id, $provider, $input );
			if ( $err ) {
				$errors[ $id ] = array(
					'input'    => $input,
					'provider' => $provider,
					'error'    => $err,
				);
			} else {
				$done[ $id ] = true;
			}
		}
		// Lesson access (Use course setting / No login needed / Login required / Students only).
		$access     = isset( $_POST['access'] ) ? (array) wp_unslash( $_POST['access'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$was_access = isset( $_POST['was_access'] ) ? (array) wp_unslash( $_POST['was_access'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$opts       = AMK_Access::lesson_access_options();
		foreach ( $access as $id => $val ) {
			$id  = absint( $id );
			$val = sanitize_key( (string) $val );
			if ( ! $id || 'amk_lesson' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) || ! array_key_exists( $val, $opts ) ) {
				continue;
			}
			$old = isset( $was_access[ $id ] ) ? sanitize_key( (string) $was_access[ $id ] ) : null;
			if ( $old === $val && (string) get_post_meta( $id, '_amk_access', true ) === $val ) {
				continue;
			}
			update_post_meta( $id, '_amk_access', $val );
			$done[ $id ] = true;
		}
		$saved = count( $done );
		if ( $errors ) {
			set_transient( 'amk_video_errors_' . get_current_user_id(), $errors, 10 * MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=amk-video-links&saved=' . $saved ) );
		exit;
	}

	/**
	 * CSV export.
	 */
	public static function video_csv_export() {
		if ( ! current_user_can( 'manage_amk_learning' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		check_admin_referer( 'amk_video_csv_export' );
		$rows = array();
		foreach ( self::lessons_by_course() as $c ) {
			foreach ( $c['lessons'] as $l ) {
				$rows[] = array( $c['title'], $l->post_title, (string) get_post_meta( $l->ID, '_amk_video_input', true ), AMK_Video::provider( $l->ID ), $l->ID );
			}
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=amk-video-links-' . gmdate( 'Y-m-d' ) . '.csv' );
		echo amk_build_csv( array( 'course', 'lesson', 'drive_link', 'provider', 'lesson_id' ), $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV, cells escaped by amk_build_csv.
		exit;
	}

	/**
	 * CSV import.
	 */
	public static function video_csv_import() {
		if ( ! current_user_can( 'manage_amk_learning' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		check_admin_referer( 'amk_video_csv_import', 'amk_nonce' );
		$back = admin_url( 'admin.php?page=amk-video-links' );
		if ( empty( $_FILES['csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['csv']['tmp_name'] ) || (int) $_FILES['csv']['size'] > 2 * MB_IN_BYTES ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			wp_safe_redirect( add_query_arg( 'csv_error', 1, $back ) );
			exit;
		}
		$result = self::import_csv_file( $_FILES['csv']['tmp_name'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( null === $result ) {
			wp_safe_redirect( add_query_arg( 'csv_error', 1, $back ) );
			exit;
		}
		if ( $result['errors'] ) {
			set_transient( 'amk_video_errors_' . get_current_user_id(), $result['errors'], 10 * MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( add_query_arg( 'imported', $result['saved'], $back ) );
		exit;
	}

	/**
	 * Import a CSV file (testable without an upload).
	 *
	 * @param string $path File path.
	 * @return array|null saved / errors, null when unreadable.
	 */
	public static function import_csv_file( $path ) {
		$fh = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			return null;
		}
		$head = fgetcsv( $fh, 0, ',', '"', '\\' );
		if ( ! $head ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return null;
		}
		$head = array_map(
			function ( $h ) {
				return strtolower( trim( preg_replace( '/^\xEF\xBB\xBF/', '', (string) $h ) ) );
			},
			$head
		);
		$col  = array_flip( $head );
		if ( ! isset( $col['drive_link'] ) || ( ! isset( $col['lesson_id'] ) && ! isset( $col['lesson'] ) ) ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return null;
		}
		$index = array();
		foreach ( self::lessons_by_course() as $c ) {
			foreach ( $c['lessons'] as $l ) {
				$index[ strtolower( trim( $c['title'] ) ) . '|' . strtolower( trim( $l->post_title ) ) ] = $l->ID;
			}
		}
		$saved  = 0;
		$errors = array();
		while ( ( $row = fgetcsv( $fh, 0, ',', '"', '\\' ) ) !== false ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition
			$get = function ( $k ) use ( $row, $col ) {
				if ( ! isset( $col[ $k ] ) || ! isset( $row[ $col[ $k ] ] ) ) {
					return '';
				}
				// Undo the formula-injection guard added on export.
				return trim( preg_replace( "/^'(?=[=+\-@\t\r])/", '', (string) $row[ $col[ $k ] ] ) );
			};
			$id = absint( $get( 'lesson_id' ) );
			if ( ! $id || 'amk_lesson' !== get_post_type( $id ) ) {
				$key = strtolower( $get( 'course' ) ) . '|' . strtolower( $get( 'lesson' ) );
				$id  = isset( $index[ $key ] ) ? $index[ $key ] : 0;
			}
			if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$link     = sanitize_text_field( AMK_Video::clean_input( $get( 'drive_link' ) ) );
			$provider = sanitize_key( $get( 'provider' ) );
			$provider = $provider ? $provider : AMK_Video::provider( $id );
			if ( $link === (string) get_post_meta( $id, '_amk_video_input', true ) && $provider === AMK_Video::provider( $id ) ) {
				continue;
			}
			$err = self::save_one( $id, $provider, $link );
			if ( $err ) {
				$errors[ $id ] = array(
					'input'    => $link,
					'provider' => $provider,
					'error'    => $err,
				);
			} else {
				++$saved;
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return array(
			'saved'  => $saved,
			'errors' => $errors,
		);
	}

	/* ---------------------------------------------------------------------
	 * How to use
	 * ------------------------------------------------------------------- */

	/**
	 * How to use screen.
	 */
	public static function render_help() {
		if ( ! current_user_can( 'manage_amk_settings' ) ) {
			return;
		}
		$sections = array(
			'studio'     => array(
				__( 'AMK Studio (new in 2.0.0; Students and Messages in 2.1.0; Quizzes, Classes and Announcements in 2.2.0; Resources and Orders & payments in 2.3.0; Website content and Settings in 2.4.0)', 'amk-platform' ),
				array(
					__( 'AMK Studio is a simpler place to run the website: open yoursite/studio, or "AMK Studio" in the black bar at the top. Site Managers go straight there when they log in; administrators keep WordPress admin and have an "Open WordPress admin" link in Studio.', 'amk-platform' ),
					__( 'Home shows what needs your attention, a few numbers, the launch checklist and recent activity.', 'amk-platform' ),
					__( 'Courses & videos: "New course" builds a course in three steps (name, who it is for, lesson titles). Click a lesson to edit it step by step: Details, Video, Who can watch and Files. Changes save by themselves; most changes have an Undo button for 10 seconds.', 'amk-platform' ),
					__( 'Paste a YouTube, Vimeo, Google Drive or Bunny Stream link and Studio says straight away whether it was recognised. Type the length for Google Drive videos (hours, minutes, seconds).', 'amk-platform' ),
					__( 'Course settings in Studio hold the course\'s own completion rules (minimum watched, Lock Mark complete, Lock Next lesson, Prevent skipping ahead).', 'amk-platform' ),
					__( 'Students: click a student to see their real watch time, review files in their private folder and send feedback (they and their parent get an email), or change their account: free access until a date, password email, parent link and private notes. "Add student" and "Import" create accounts; each person is emailed a link to set a password.', 'amk-platform' ),
					__( 'Messages: read and reply to enquiries (your reply is emailed from the website and their answer comes back to your business email), approve or hide reviews, and manage newsletter subscribers. Approving reviews needs the Site Manager switch in AMK Settings → Site Manager.', 'amk-platform' ),
					__( 'Quizzes: in a lesson, open the "Quiz" step and add up to 10 multiple-choice questions. Choose the pass mark, the number of tries and whether students must pass to complete the lesson. Scores show in Students → Progress, with "Reset quiz".', 'amk-platform' ),
					__( 'Classes & attendance: class groups (with their students and Google Meet link), masterclasses (the booking follows the price and places), term dates and holidays, and a timetable preview. To take the register, open "Register", choose the class and date, tap Present, Late or Absent and press "Save register". Parents see their child\'s attendance on their dashboard.', 'amk-platform' ),
					__( 'Announcements: write a message, choose who gets it (everyone, members, one class group or its parents) and send it now or at a set time. It shows on their dashboard and goes by email with an unsubscribe link; tick "Important class information" for things everyone must know, such as a cancelled class.', 'amk-platform' ),
					__( 'Resources: "Upload a resource" takes you through six steps (title, category, free or premium and price, the PDF, a cover picture, publish). Studio makes the shop product for you. Click a resource to change its details, replace the PDF (people who bought it get the new file), set download limits or delete it (with Undo).', 'amk-platform' ),
					__( 'Orders & payments: open an order to see what was bought, refund it in full or in part (Stripe and PayPal send the money back automatically; for other methods, send it back yourself), resend the receipt or add a private note. Subscriptions shows failed membership payments with "Send payment reminder". Membership plans, Discount codes and Payment connections are in the same screen; connecting Stripe or PayPal is for the administrator.', 'amk-platform' ),
					__( 'Website content: change the top bar, the Home page hero and key numbers, the About page, contact details, social links, the AQA badge, FAQs, the legal pages (with a "Last updated" date) and the main photos. Text in [square brackets] is example text that visitors don\'t see: Studio lists every place that still has some. In Elementor, the AMK widgets on the Home and About pages have a "Use the text from AMK Studio" switch (on by default).', 'amk-platform' ),
					__( 'Settings: each card says whether it is done or needs action. Feature switches (with "Launch everything"), Video services with a Test button for each, Learning rules, Email (sender name, who gets emails, a test email and which notifications you get), Site Manager users (administrators only) and your profile photo. Payment connections and video keys are for the administrator.', 'amk-platform' ),
					__( 'New Site Managers see a one-minute tour on their first visit. Start it again from Help → "Start the tour again". The "?" button at the top of each Studio screen explains that screen step by step.', 'amk-platform' ),
				),
			),
			'start'      => array(
				__( 'First steps', 'amk-platform' ),
				array(
					__( 'Go to AMK Settings → Setup and click "Build my website". It is safe to click again later: it only adds what is missing and never overwrites your changes.', 'amk-platform' ),
					__( 'Work through the "What\'s left to do" list on AMK Settings → Overview. Each item ticks itself when it is done.', 'amk-platform' ),
					__( 'Check your business details in AMK Settings → Settings (phone, email, reply time, term dates). Every page uses them, so you only change them once.', 'amk-platform' ),
				),
			),
			'pages'      => array(
				__( 'Editing pages', 'amk-platform' ),
				array(
					__( 'Open a page in Pages and click "Edit with Elementor". Every section is one AMK widget: click it and change the text on the left.', 'amk-platform' ),
					__( 'Text in [square brackets] is a reminder for you. Visitors never see it, so a section stays hidden until you replace the brackets with real words.', 'amk-platform' ),
					__( 'Put *stars* around words in a heading to give them the gold highlight.', 'amk-platform' ),
					__( 'Links can be a normal web address or a shortcut: amk:cta (discovery call), amk:join (membership checkout), amk:page:classes#timetable, amk:contact:discovery-call, amk:phone, amk:email.', 'amk-platform' ),
					__( 'Each widget has an "Animations" switch in its Style tab. Visitors who ask their device for reduced motion never see animations.', 'amk-platform' ),
					__( 'The header and footer on all other pages (shop, basket, checkout, account) come from AMK Settings → Settings and Appearance → Menus.', 'amk-platform' ),
				),
			),
			'classes'    => array(
				__( 'Classes, timetable and masterclasses', 'amk-platform' ),
				array(
					__( 'AMK Classes → Class groups: day, time, places and the Google Meet link. "Places left" and "Filling fast / Full" update by themselves from the students you assign.', 'amk-platform' ),
					__( 'AMK Classes → Masterclasses: date, time, price and places. A WooCommerce product is created for each one so people can reserve a place; sold-out and past masterclasses hide themselves.', 'amk-platform' ),
					__( 'Students see the "Join class" button on their dashboard only for their own group, from a few minutes before the start time.', 'amk-platform' ),
				),
			),
			'students'   => array(
				__( 'Students, parents and enrolment', 'amk-platform' ),
				array(
					__( 'Paying for the AMK Student Membership enrols a student automatically, and cancels access when the subscription ends.', 'amk-platform' ),
					__( 'To enrol someone by hand (bank transfer, cash), open Users → the student → "AMK enrolment", tick "Enrolled by hand" and choose an end date. Access ends by itself on that date.', 'amk-platform' ),
					__( 'Assign each student to their class group on the same screen. Parents are linked automatically when they register with the parent email the student gave, or by hand on the parent\'s profile.', 'amk-platform' ),
					__( 'Students and parents never see the WordPress dashboard; they use the Student dashboard page.', 'amk-platform' ),
				),
			),
			'courses'    => array(
				__( 'Courses, lessons and videos', 'amk-platform' ),
				array(
					__( 'AMK Learning → Courses: "Who can watch" sets Public, Free account or Students. A single lesson can override this.', 'amk-platform' ),
					__( 'AMK Learning → Video links: paste all the video links (Google Drive, YouTube, Vimeo or Bunny Stream) on one screen and click "Save all".', 'amk-platform' ),
					__( 'Worksheets and view-only PDFs are added on the lesson screen. They are stored privately and only people who can watch the lesson can open them.', 'amk-platform' ),
					__( 'Drag lessons on the course screen to change their order.', 'amk-platform' ),
				),
			),
			'vimeo'      => array(
				__( 'Vimeo videos', 'amk-platform' ),
				array(
					__( 'Paste the Vimeo link or the whole embed code in AMK Learning → Video links or on the lesson screen. The page shows "Detected: Vimeo" and keeps the private part of unlisted links by itself.', 'amk-platform' ),
					__( 'Vimeo lessons always play in the AMK player: play/pause, 10 seconds back and forward, progress bar, time, volume, speed, captions (when the video has them) and full screen. Students cannot click through to vimeo.com.', 'amk-platform' ),
					__( 'In Vimeo choose Privacy → "Embed only" (best) or "Unlisted", "Where can this be embedded?" → "Specific domains" with your website, and turn downloads off. Embed only and Unlisted need a paid plan; on the Free plan the video must be Public.', 'amk-platform' ),
					__( 'Hide the title, byline, portrait, Like, Watch later and Share once for all videos with an embed preset: profile picture → Settings → Videos → Embed presets → "+ Add new preset" → tick "Also apply to all existing videos".', 'amk-platform' ),
					__( 'What the Free plan cannot hide: Vimeo\'s own controls, its Like, Watch later and Share buttons and its logo. The AMK player crops and covers them so they cannot be tapped, but parts of them can show for a moment while the video loads. Creator and higher plans hide the controls and buttons; the logo needs Professional or higher.', 'amk-platform' ),
					__( 'AMK Settings → Video → Vimeo: optional access token and "Check video", which warns about downloads, privacy, embedding and Vimeo\'s buttons. Full guide: docs/VIDEO-SETUP.md in the plugin folder.', 'amk-platform' ),
				),
			),
			'watch'      => array(
				__( 'Watch time and completion', 'amk-platform' ),
				array(
					__( 'Students\' watched time is measured while the video really plays and the tab is on screen: skipping ahead does not count, watching again is not counted twice, and normal speeds up to 2× count. The page tells them, for example: "Watched 14:20 of 19:30 (73%). Watch at least 90% to complete this lesson."', 'amk-platform' ),
					__( 'AMK Settings → Learning: the minimum to complete (90%), "Lock Mark complete until reached" (on), "Lock Next lesson until this lesson is complete" (off), "Prevent skipping ahead" (off) and the mute rule. A course can have its own rules (the "Watch tracking" fields on the course screen).', 'amk-platform' ),
					__( 'Every lesson needs its length. Vimeo, YouTube (with the Google API key) and Bunny Stream (with the Bunny API key) lengths are filled in by themselves; type Google Drive lengths in "Video playback time" (hours, minutes, seconds) on the lesson screen. AMK Learning → Video links shows ⚠️ for Drive lessons without one. Opening a YouTube or Bunny lesson once while logged in as an admin also saves its length.', 'amk-platform' ),
					__( 'Google Drive\'s own player does not tell the website what was played. When it is used (the AMK player is off or falls back), the time the lesson was open on screen is counted instead and labelled "Estimated (Drive)" everywhere. AMK Settings → Learning can let students complete Drive lessons by hand.', 'amk-platform' ),
					__( 'AMK Students → Progress: filter by student, course, class group and date; see each lesson\'s length, watched time, %, first and last watched and how it was completed. ⚠️ Skipped marks lessons completed below the minimum (before tracking began in 1.2.0, or by an admin) or passed over. Download the CSV, reset a lesson, or mark it complete for a student.', 'amk-platform' ),
					__( 'Linked parents see the same summary (read only) on their dashboard.', 'amk-platform' ),
				),
			),
			'hub'        => array(
				__( 'Student and parent dashboards (AMK Hub)', 'amk-platform' ),
				array(
					__( 'Students and parents manage everything from the dashboard page (AMK Hub). The old WooCommerce "My account" page and its addresses now open the matching Hub section; WooCommerce still uses its own pages for lost passwords, adding a card and changing the membership card.', 'amk-platform' ),
					__( 'Student menu: Dashboard, My courses, My progress, My folder, My resources, Membership, Orders & receipts, Account settings, Help. On phones the menu sits at the top.', 'amk-platform' ),
					__( 'Membership: plan, status, price, next payment, card (last 4 digits) and member since. Students change their card through the subscription plugin, and cancel with a confirm box: access stays until the end of the paid month, then the account becomes a free account. Rejoin is offered after cancelling. A failed payment shows a red banner with "Pay now" on every Hub section.', 'amk-platform' ),
					__( 'Orders & receipts: every order with its status, a detail page and a receipt to print or save as PDF. My resources: every bought or free download with the downloads left and the expiry date. A full refund removes the download (and, for the membership, the course access) at once.', 'amk-platform' ),
					__( 'Account settings: name, email (changed only after the student clicks the link sent to the new address), country, postcode, password, saved cards, email choices and the linked parent. "Request account deletion" sends you a message in Studio → Messages and an email; nothing is deleted until you delete the user yourself.', 'amk-platform' ),
					__( 'Parents: Overview (watched this week, lessons completed, attendance, next live class, course bars, latest feedback and announcement), the child\'s progress lesson by lesson, the child\'s folder (view and download only), Attendance, Announcements, Membership & payments, Resources, Account settings and Help. A parent with several children switches between them at the top; a parent can never open a child who is not linked to them. "Watched this week" counts from version 2.5.0.', 'amk-platform' ),
				),
			),
			'folders'    => array(
				__( 'Private folders and feedback', 'amk-platform' ),
				array(
					__( 'Students upload work from their dashboard. You get an email, and the file appears in AMK Students → Student folders.', 'amk-platform' ),
					__( 'Write feedback and set the status to "Marked". The student (and their parent, if linked) gets an email.', 'amk-platform' ),
					__( 'Files are stored outside the public uploads area and are only sent to the student, their linked parents and you.', 'amk-platform' ),
				),
			),
			'shop'       => array(
				__( 'Resources shop', 'amk-platform' ),
				array(
					__( 'Resources are WooCommerce products in the "Resources" category. Price £0 = free download. Tag them "Language" or "Literature" for the subject filter.', 'amk-platform' ),
					__( 'Add the PDF under Product data → Downloadable files. Downloads are protected and only work for the buyer.', 'amk-platform' ),
					__( 'The resources created by the setup are Drafts until you add the real file and click Publish.', 'amk-platform' ),
				),
			),
			'payments'   => array(
				__( 'Payments', 'amk-platform' ),
				array(
					__( 'Checkout shows two choices only: Stripe (card, Apple Pay, Google Pay and Klarna for one-off purchases) and PayPal. Connect both under WooCommerce → Settings → Payments.', 'amk-platform' ),
					__( 'Klarna is never offered for the monthly membership, because it cannot take repeat payments.', 'amk-platform' ),
					__( 'The checkout is in two steps ("Your details", then "Payment") with the order summary beside it (on top, folded, on phones). For the membership it shows "Billed monthly · cancel any time", what is paid today, then every month and the next payment date, and the button says the amount ("Pay £49.00 and join"). Buyers who are not logged in can create an account as they pay.', 'amk-platform' ),
					__( 'If no payment method is switched on, visitors see "Payments are not available yet – please contact us" and administrators see a notice with a link to Studio → Settings → Payments.', 'amk-platform' ),
					__( 'The step-by-step guide is in the plugin folder: docs/SETUP-PAYMENTS.md.', 'amk-platform' ),
				),
			),
			'forms'      => array(
				__( 'Enquiries, reviews and newsletter', 'amk-platform' ),
				array(
					__( 'Every enquiry is saved in AMK Inbox → Enquiries even if an email fails. Set where they are emailed in AMK Settings → Email delivery and send a test email.', 'amk-platform' ),
					__( 'If emails do not arrive, install a free SMTP plugin (for example "WP Mail SMTP") and connect it to your email account.', 'amk-platform' ),
					__( 'Reviews from the "Leave a review" form arrive as Pending in AMK Content → Testimonials. Only publish real reviews, in the reviewer\'s own words.', 'amk-platform' ),
					__( 'Newsletter sign-ups are in AMK Inbox → Subscribers with the consent wording and date. Use "Export CSV" to copy them into your mailing tool.', 'amk-platform' ),
				),
			),
			'legal'      => array(
				__( 'Legal pages', 'amk-platform' ),
				array(
					__( 'The Privacy Policy, Cookie Policy and Terms & Conditions are STARTER TEXT. Have them checked (for example by a solicitor) before the website goes live.', 'amk-platform' ),
					__( 'Notes in [square brackets] are only shown to you in the editor.', 'amk-platform' ),
				),
			),
			'problems'   => array(
				__( 'If something goes wrong', 'amk-platform' ),
				array(
					__( 'Elementor slow or freezing: AMK Settings → Troubleshooting → switch off widget groups one by one.', 'amk-platform' ),
					__( 'Page looks unstyled after a change: Elementor → Tools → Regenerate CSS & Data.', 'amk-platform' ),
					__( 'Plugin updates may improve the starter text. Only text you never changed is updated, and you can undo it in AMK Settings → Troubleshooting.', 'amk-platform' ),
				),
			),
		);
		echo '<div class="wrap amk-admin amk-help"><h1>' . esc_html__( 'How to use your website', 'amk-platform' ) . '</h1><nav class="amk-help__toc" aria-label="' . esc_attr__( 'Contents', 'amk-platform' ) . '"><ul>';
		foreach ( $sections as $k => $s ) {
			echo '<li><a href="#amk-help-' . esc_attr( $k ) . '">' . esc_html( $s[0] ) . '</a></li>';
		}
		echo '</ul></nav>';
		foreach ( $sections as $k => $s ) {
			echo '<section class="amk-help__sec" id="amk-help-' . esc_attr( $k ) . '"><h2>' . esc_html( $s[0] ) . '</h2><ul>';
			foreach ( $s[1] as $line ) {
				echo '<li>' . esc_html( $line ) . '</li>';
			}
			echo '</ul></section>';
		}
		echo '<p class="amk-credit">' . esc_html__( 'Designed & developed by OROGO ADVERTISING.', 'amk-platform' ) . '</p></div>';
	}
}
