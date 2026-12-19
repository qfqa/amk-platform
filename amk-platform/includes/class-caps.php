<?php
/**
 * Capabilities, the "AMK Site Manager" role and what that role can reach in wp-admin.
 *
 * Every AMK screen is registered with one of the manage_amk_* capabilities.
 * Administrators get all of them automatically. The Site Manager role is
 * WooCommerce's Shop Manager without the WordPress editing, user and theme
 * capabilities, plus the AMK capabilities. A few extras (media, pages,
 * testimonial approval, email delivery) are switched on by an administrator.
 *
 * @package AMK
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Capabilities and the Site Manager role.
 */
class AMK_Caps {

	const ROLE = 'amk_site_manager';

	/** Settings option for the administrator-only switches. */
	const OPTION = 'amk_site_manager';

	/**
	 * AMK capability names, without labels (safe before translations load).
	 *
	 * @return string[]
	 */
	public static function cap_names() {
		return array( 'manage_amk_learning', 'manage_amk_classes', 'manage_amk_students', 'manage_amk_content', 'manage_amk_inbox', 'manage_amk_settings' );
	}

	/**
	 * Capabilities behind each administrator switch, without labels (safe before translations load).
	 *
	 * @return array switch key => caps[]
	 */
	public static function switch_caps() {
		return array(
			'media'        => array( 'upload_files' ),
			'pages'        => array( 'edit_pages', 'edit_others_pages', 'edit_published_pages' ),
			'testimonials' => array( 'amk_approve_testimonials' ),
			'email'        => array( 'amk_email_delivery' ),
		);
	}

	/**
	 * AMK capabilities.
	 *
	 * @return array cap => label
	 */
	public static function caps() {
		return array(
			'manage_amk_learning' => __( 'Learning (courses, lessons, video links)', 'amk-platform' ),
			'manage_amk_classes'  => __( 'Classes (class groups, masterclasses, timetable)', 'amk-platform' ),
			'manage_amk_students' => __( 'Students (enrolment, class groups, folders)', 'amk-platform' ),
			'manage_amk_content'  => __( 'Content (testimonials, FAQs, legal text)', 'amk-platform' ),
			'manage_amk_inbox'    => __( 'Inbox (enquiries, subscribers)', 'amk-platform' ),
			'manage_amk_settings' => __( 'Settings (setup, settings, feature switches, troubleshooting)', 'amk-platform' ),
		);
	}

	/**
	 * Extra capabilities an administrator can allow for Site Managers.
	 *
	 * @return array switch key => array( label, caps[] )
	 */
	public static function switches() {
		return array(
			'media'        => array( __( 'Allow the Media Library (upload and choose images and files)', 'amk-platform' ), array( 'upload_files' ) ),
			'pages'        => array( __( 'Allow editing Pages with Elementor (existing pages only: no new, deleted or unpublished pages)', 'amk-platform' ), array( 'edit_pages', 'edit_others_pages', 'edit_published_pages' ) ),
			'testimonials' => array( __( 'Allow approving (publishing) testimonials and reviews', 'amk-platform' ), array( 'amk_approve_testimonials' ) ),
			'email'        => array( __( 'Allow the Email delivery screen (test emails, recipients)', 'amk-platform' ), array( 'amk_email_delivery' ) ),
		);
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'user_has_cap', array( __CLASS__, 'user_has_cap' ), 10, 4 );
		add_action( 'admin_menu', array( __CLASS__, 'trim_menu' ), 9999 );
		// The Customizer refuses the user while loading the theme, before admin_init.
		add_action( 'setup_theme', array( __CLASS__, 'guard_screens' ), 0 );
		// admin_menu runs before WordPress answers "page does not exist" for hidden pages.
		add_action( 'admin_menu', array( __CLASS__, 'guard_screens' ), 0 );
		add_action( 'admin_init', array( __CLASS__, 'guard_screens' ), 1 );
		add_action( 'in_admin_header', array( __CLASS__, 'quiet_notices' ), 1000 );
		add_action( 'admin_notices', array( __CLASS__, 'blocked_notice' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'trim_admin_bar' ), 999 );
		add_action( 'admin_post_amk_site_manager_save', array( __CLASS__, 'save_switches' ) );
		add_action( 'admin_post_amk_site_manager_create', array( __CLASS__, 'create_user' ) );
		add_filter( 'editable_roles', array( __CLASS__, 'editable_roles' ) );
	}

	/**
	 * Create or refresh the Site Manager role and give administrators the AMK capabilities.
	 */
	public static function sync_roles() {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::cap_names() as $cap ) {
				$admin->add_cap( $cap );
			}
			$admin->add_cap( 'amk_approve_testimonials' );
			$admin->add_cap( 'amk_email_delivery' );
		}
		remove_role( self::ROLE );
		add_role( self::ROLE, __( 'AMK Site Manager', 'amk-platform' ), self::role_caps() );
	}

	/**
	 * The Site Manager's own capabilities.
	 *
	 * @return array
	 */
	public static function role_caps() {
		$shop = get_role( 'shop_manager' );
		$caps = $shop ? $shop->capabilities : array(
			'read'                       => true,
			'manage_woocommerce'         => true,
			'view_woocommerce_reports'   => true,
			'view_admin_dashboard'       => true,
		);
		if ( ! $shop ) {
			foreach ( array( 'product', 'shop_order', 'shop_coupon' ) as $type ) {
				foreach ( array( 'edit_%s', 'read_%s', 'delete_%s', 'edit_%ss', 'edit_others_%ss', 'publish_%ss', 'read_private_%ss', 'delete_%ss', 'delete_private_%ss', 'delete_published_%ss', 'delete_others_%ss', 'edit_private_%ss', 'edit_published_%ss' ) as $pattern ) {
					$caps[ sprintf( $pattern, $type ) ] = true;
				}
				foreach ( array( 'manage_%s_terms', 'edit_%s_terms', 'delete_%s_terms', 'assign_%s_terms' ) as $pattern ) {
					$caps[ sprintf( $pattern, $type ) ] = true;
				}
			}
		}
		// Not for this role: WordPress posts/pages, comments, media, users, themes, menus, import/export, raw HTML.
		foreach ( array_keys( $caps ) as $cap ) {
			if ( preg_match( '/^(edit|delete|publish|read_private)_(posts|pages|others_posts|others_pages|published_posts|published_pages|private_posts|private_pages)$/', $cap )
				|| preg_match( '/^level_\d+$/', $cap )
				|| in_array( $cap, array( 'edit_theme_options', 'list_users', 'edit_users', 'create_users', 'promote_users', 'delete_users', 'remove_users', 'import', 'export', 'manage_links', 'manage_categories', 'moderate_comments', 'unfiltered_html', 'upload_files', 'edit_files', 'customize' ), true ) ) {
				unset( $caps[ $cap ] );
			}
		}
		$caps['read'] = true;
		foreach ( self::cap_names() as $cap ) {
			$caps[ $cap ] = true;
		}
		return $caps;
	}

	/**
	 * Is this user a Site Manager (and not an administrator)?
	 *
	 * @param int|WP_User|null $user User (default: current).
	 * @return bool
	 */
	public static function is_site_manager( $user = null ) {
		$user = null === $user ? wp_get_current_user() : ( $user instanceof WP_User ? $user : get_userdata( (int) $user ) );
		return $user && $user->exists() && in_array( self::ROLE, (array) $user->roles, true ) && empty( $user->allcaps['manage_options'] );
	}

	/**
	 * Administrator-only switches for Site Managers.
	 *
	 * @return array key => bool
	 */
	public static function switch_values() {
		$saved = get_option( self::OPTION, array() );
		$out   = array();
		foreach ( array_keys( self::switch_caps() ) as $k ) {
			$out[ $k ] = is_array( $saved ) && ! empty( $saved[ $k ] );
		}
		return $out;
	}

	/**
	 * Administrators get every AMK capability; Site Managers get the switched-on extras.
	 *
	 * @param array   $allcaps All caps.
	 * @param array   $caps    Required.
	 * @param array   $args    Args.
	 * @param WP_User $user    User.
	 * @return array
	 */
	public static function user_has_cap( $allcaps, $caps, $args, $user ) {
		if ( ! empty( $allcaps['manage_options'] ) ) {
			foreach ( self::cap_names() as $cap ) {
				$allcaps[ $cap ] = true;
			}
			$allcaps['amk_approve_testimonials'] = true;
			$allcaps['amk_email_delivery']       = true;
			return $allcaps;
		}
		if ( $user instanceof WP_User && in_array( self::ROLE, (array) $user->roles, true ) ) {
			$on = self::switch_values();
			foreach ( self::switch_caps() as $key => $caps_on ) {
				foreach ( $caps_on as $cap ) {
					if ( $on[ $key ] ) {
						$allcaps[ $cap ] = true;
					} else {
						unset( $allcaps[ $cap ] );
					}
				}
			}
		}
		return $allcaps;
	}

	/**
	 * Capabilities for an AMK post type: everything maps to one AMK capability.
	 *
	 * @param string $cap     AMK capability.
	 * @param string $publish Capability to publish (default: the same).
	 * @return array
	 */
	public static function post_type_caps( $cap, $publish = '' ) {
		return array(
			'edit_posts'             => $cap,
			'edit_others_posts'      => $cap,
			'edit_private_posts'     => $cap,
			'edit_published_posts'   => $cap,
			'publish_posts'          => $publish ? $publish : $cap,
			'read_private_posts'     => $cap,
			'delete_posts'           => $cap,
			'delete_private_posts'   => $cap,
			'delete_published_posts' => $cap,
			'delete_others_posts'    => $cap,
			'create_posts'           => $cap,
		);
	}

	/**
	 * Is the current user AMK staff (administrator or Site Manager)?
	 *
	 * @param int $user_id User (default: current).
	 * @return bool
	 */
	public static function is_staff( $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		return $user_id && ( user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'manage_amk_settings' ) );
	}

	/* ---------------------------------------------------------------------
	 * What a Site Manager can reach
	 * ------------------------------------------------------------------- */

	/**
	 * Post types a Site Manager may list and edit.
	 *
	 * @return string[]
	 */
	public static function allowed_post_types() {
		$types = array( 'amk_course', 'amk_lesson', 'amk_class_group', 'amk_masterclass', 'amk_testimonial', 'amk_faq', 'amk_enquiry', 'amk_subscriber', 'product', 'shop_order', 'shop_coupon', 'shop_order_refund' );
		if ( current_user_can( 'edit_pages' ) ) {
			$types[] = 'page';
		}
		return $types;
	}

	/**
	 * Is this wp-admin request allowed for a Site Manager?
	 *
	 * @param string $pagenow Script name (e.g. edit.php).
	 * @param array  $get     Query args.
	 * @return bool
	 */
	public static function screen_allowed( $pagenow, $get, $post = array() ) {
		$page = isset( $get['page'] ) ? (string) $get['page'] : '';
		switch ( $pagenow ) {
			case 'options.php':
				// Only the AMK settings form, posted.
				return isset( $post['option_page'] ) && 'amk_settings_group' === $post['option_page'];
			case 'index.php':
			case 'profile.php':
			case 'admin-ajax.php':
			case 'admin-post.php':
				return '' === $page || 0 === strpos( $page, 'amk' );
			case 'upload.php':
			case 'media-new.php':
			case 'async-upload.php':
			case 'media-upload.php':
				return current_user_can( 'upload_files' );
			case 'edit.php':
			case 'post-new.php':
				$type = isset( $get['post_type'] ) ? (string) $get['post_type'] : 'post';
				return in_array( $type, self::allowed_post_types(), true ) && ( 'post-new.php' !== $pagenow || 'page' !== $type );
			case 'post.php':
				$id   = isset( $get['post'] ) ? absint( $get['post'] ) : ( isset( $get['post_ID'] ) ? absint( $get['post_ID'] ) : 0 );
				$type = $id ? get_post_type( $id ) : '';
				return ! $id || in_array( $type, self::allowed_post_types(), true );
			case 'edit-tags.php':
			case 'term.php':
				$tax = isset( $get['taxonomy'] ) ? (string) $get['taxonomy'] : 'category';
				return in_array( $tax, array( 'product_cat', 'product_tag' ), true );
			case 'admin.php':
				if ( 0 === strpos( $page, 'amk' ) ) {
					return 'amk-site-manager' !== $page;
				}
				if ( in_array( $page, array( 'wc-orders', 'wc-reports' ), true ) ) {
					return true;
				}
				if ( 'wc-admin' === $page ) {
					$path = isset( $get['path'] ) ? (string) $get['path'] : '';
					return '' === $path || '/' === $path || 0 === strpos( $path, '/customers' ) || 0 === strpos( $path, '/analytics' ) || 0 === strpos( $path, '/marketing' );
				}
				return false;
		}
		return false;
	}

	/**
	 * Block every other wp-admin screen for Site Managers (not only the menu).
	 */
	public static function guard_screens() {
		if ( ! is_admin() || ! self::is_site_manager() || wp_doing_ajax() || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
			return;
		}
		global $pagenow;
		// Read-only routing decision; every screen checks its own nonce.
		if ( self::screen_allowed( (string) $pagenow, wp_unslash( $_GET ), wp_unslash( $_POST ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		wp_safe_redirect( add_query_arg( 'amk_blocked', '1', admin_url( 'admin.php?page=amk' ) ) );
		exit;
	}

	/**
	 * Notice after a blocked screen.
	 */
	public static function blocked_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $_GET['amk_blocked'] ) && self::is_site_manager() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'That screen is not available to Site Managers. Ask the website administrator if you need it.', 'amk-platform' ) . '</p></div>';
		}
	}

	/**
	 * Menu: Dashboard, WooCommerce (Orders, Customers, Products, Reports, Coupons), AMK menus, Profile.
	 */
	public static function trim_menu() {
		if ( ! self::is_site_manager() ) {
			return;
		}
		global $menu, $submenu, $_wp_submenu_nopriv;
		// WordPress marks "Add New Post" (post-new.php) as forbidden because the role
		// cannot write blog posts; that would also block "Add New" for AMK types and
		// products. post-new.php still checks the post type's own capability and the
		// screen guard above still refuses blog posts and pages.
		foreach ( array_keys( (array) $_wp_submenu_nopriv ) as $parent ) {
			unset( $_wp_submenu_nopriv[ $parent ]['post-new.php'] );
		}
		$keep_top = array( 'index.php', 'profile.php', 'woocommerce', 'edit.php?post_type=product', 'wc-admin&path=/analytics/overview', 'woocommerce-marketing' );
		$keep_top = array_merge( $keep_top, array_keys( AMK_Admin::top_menus() ) );
		if ( current_user_can( 'upload_files' ) ) {
			$keep_top[] = 'upload.php';
		}
		if ( current_user_can( 'edit_pages' ) ) {
			$keep_top[] = 'edit.php?post_type=page';
		}
		foreach ( (array) $menu as $i => $item ) {
			$slug = isset( $item[2] ) ? $item[2] : '';
			if ( 0 === strpos( $slug, 'separator' ) ) {
				continue;
			}
			if ( ! in_array( $slug, $keep_top, true ) ) {
				unset( $menu[ $i ] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}
		}
		$keep_sub = array(
			'woocommerce'                => array( 'wc-admin', 'wc-orders', 'edit.php?post_type=shop_order', 'wc-admin&path=/customers', 'wc-reports' ),
			'woocommerce-marketing'      => array( 'edit.php?post_type=shop_coupon' ),
			'edit.php?post_type=page'    => array( 'edit.php?post_type=page' ),
		);
		foreach ( $keep_sub as $parent => $allowed ) {
			if ( empty( $submenu[ $parent ] ) ) {
				continue;
			}
			foreach ( $submenu[ $parent ] as $i => $item ) {
				if ( ! in_array( $item[2], $allowed, true ) ) {
					unset( $submenu[ $parent ][ $i ] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				}
			}
		}
		foreach ( array_keys( (array) $submenu ) as $parent ) {
			if ( ! in_array( $parent, $keep_top, true ) ) {
				unset( $submenu[ $parent ] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}
		}
		if ( isset( $submenu['amk'] ) ) {
			foreach ( $submenu['amk'] as $i => $item ) {
				if ( 'amk-site-manager' === $item[2] ) {
					unset( $submenu['amk'][ $i ] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				}
			}
		}
	}

	/**
	 * No update nags or other plugins' notices for Site Managers: only AMK's own.
	 */
	public static function quiet_notices() {
		if ( ! self::is_site_manager() ) {
			return;
		}
		foreach ( array( 'admin_notices', 'all_admin_notices', 'user_admin_notices', 'network_admin_notices' ) as $hook ) {
			remove_all_actions( $hook );
		}
		add_action( 'admin_notices', array( __CLASS__, 'blocked_notice' ) );
		add_action( 'admin_notices', array( 'AMK_Features', 'admin_notice' ) );
	}

	/**
	 * Admin bar: only links a Site Manager can use.
	 *
	 * @param WP_Admin_Bar $bar Bar.
	 */
	public static function trim_admin_bar( $bar ) {
		if ( ! self::is_site_manager() ) {
			return;
		}
		$keep = array( 'top-secondary', 'my-account', 'user-actions', 'user-info', 'edit-profile', 'logout', 'site-name', 'view-site', 'dashboard', 'menu-toggle', 'amk-features' );
		foreach ( $bar->get_nodes() as $node ) {
			if ( in_array( $node->id, $keep, true ) || 0 === strpos( $node->id, 'amk-' ) ) {
				continue;
			}
			if ( 'edit' === $node->id && current_user_can( 'edit_pages' ) ) {
				continue;
			}
			$bar->remove_node( $node->id );
		}
	}

	/**
	 * Only administrators may hand out the Site Manager role.
	 *
	 * @param array $roles Roles.
	 * @return array
	 */
	public static function editable_roles( $roles ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			unset( $roles[ self::ROLE ], $roles['administrator'] );
		}
		return $roles;
	}

	/* ---------------------------------------------------------------------
	 * AMK Settings → Site Manager (administrators only)
	 * ------------------------------------------------------------------- */

	/**
	 * Screen.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only an administrator can change Site Manager access.', 'amk-platform' ), 403 );
		}
		$on = self::switch_values();
		// phpcs:disable WordPress.Security.NonceVerification
		$msg = isset( $_GET['amk_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['amk_msg'] ) ) : '';
		// phpcs:enable
		echo '<div class="wrap amk-admin"><h1>' . esc_html__( 'Site Manager', 'amk-platform' ) . '</h1>';
		if ( $msg ) {
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
		}
		echo '<p class="amk-lead">' . esc_html__( 'A Site Manager runs the day-to-day site: orders, customers, products and coupons in WooCommerce, and every AMK menu. They cannot change plugins, themes, users or WordPress settings, and other screens are blocked even by direct link.', 'amk-platform' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="amk-card"><h2>' . esc_html__( 'Extra access (off unless you switch it on)', 'amk-platform' ) . '</h2>';
		wp_nonce_field( 'amk_site_manager_save' );
		echo '<input type="hidden" name="action" value="amk_site_manager_save">';
		foreach ( self::switches() as $key => $def ) {
			echo '<p><label><input type="checkbox" name="switch[' . esc_attr( $key ) . ']" value="1" ' . checked( $on[ $key ], true, false ) . '> ' . esc_html( $def[0] ) . '</label></p>';
		}
		submit_button( __( 'Save Site Manager access', 'amk-platform' ) );
		echo '</form>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="amk-card"><h2>' . esc_html__( 'Create a Site Manager user', 'amk-platform' ) . '</h2>';
		echo '<p>' . esc_html__( 'They get an email from WordPress with a link to set their own password.', 'amk-platform' ) . '</p>';
		wp_nonce_field( 'amk_site_manager_create' );
		echo '<input type="hidden" name="action" value="amk_site_manager_create">';
		echo '<p><label for="amk-sm-name"><strong>' . esc_html__( 'Name', 'amk-platform' ) . '</strong></label><br><input id="amk-sm-name" name="name" type="text" class="regular-text" required></p>';
		echo '<p><label for="amk-sm-email"><strong>' . esc_html__( 'Email', 'amk-platform' ) . '</strong></label><br><input id="amk-sm-email" name="email" type="email" class="regular-text" required></p>';
		submit_button( __( 'Create Site Manager user', 'amk-platform' ), 'secondary' );
		echo '</form>';

		$users = get_users( array( 'role' => self::ROLE, 'orderby' => 'display_name' ) );
		echo '<div class="amk-card"><h2>' . esc_html__( 'Current Site Managers', 'amk-platform' ) . '</h2>';
		if ( $users ) {
			echo '<ul>';
			foreach ( $users as $u ) {
				echo '<li><a href="' . esc_url( get_edit_user_link( $u->ID ) ) . '">' . esc_html( $u->display_name ) . '</a> — ' . esc_html( $u->user_email ) . '</li>';
			}
			echo '</ul>';
		} else {
			echo '<p>' . esc_html__( 'None yet.', 'amk-platform' ) . '</p>';
		}
		echo '</div></div>';
	}

	/**
	 * Save the switches (administrators only).
	 */
	public static function save_switches() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'amk_site_manager_save' ) ) {
			wp_die( esc_html__( 'Only an administrator can change Site Manager access.', 'amk-platform' ), 403 );
		}
		$in  = isset( $_POST['switch'] ) && is_array( $_POST['switch'] ) ? wp_unslash( $_POST['switch'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$out = array();
		foreach ( array_keys( self::switch_caps() ) as $k ) {
			$out[ $k ] = ! empty( $in[ $k ] ) ? 1 : 0;
		}
		update_option( self::OPTION, $out, false );
		wp_safe_redirect( add_query_arg( 'amk_msg', rawurlencode( __( 'Site Manager access saved.', 'amk-platform' ) ), admin_url( 'admin.php?page=amk-site-manager' ) ) );
		exit;
	}

	/**
	 * Create a Site Manager user and send the set-password email.
	 *
	 * @param string $name  Name.
	 * @param string $email Email.
	 * @return int|WP_Error
	 */
	public static function add_site_manager( $name, $email ) {
		$name  = sanitize_text_field( $name );
		$email = sanitize_email( $email );
		if ( '' === $name || ! is_email( $email ) ) {
			return new WP_Error( 'amk_invalid', __( 'Please enter a name and a valid email address.', 'amk-platform' ) );
		}
		if ( email_exists( $email ) ) {
			return new WP_Error( 'amk_exists', __( 'There is already an account with that email address.', 'amk-platform' ) );
		}
		$base  = sanitize_user( strtolower( current( explode( '@', $email ) ) ), true );
		$login = $base ? $base : 'sitemanager';
		$n     = 1;
		while ( username_exists( $login ) ) {
			$login = $base . ( ++$n );
		}
		$parts = explode( ' ', $name, 2 );
		$id    = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => wp_generate_password( 32, true, true ),
				'display_name' => $name,
				'first_name'   => $parts[0],
				'last_name'    => isset( $parts[1] ) ? $parts[1] : '',
				'role'         => self::ROLE,
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		wp_new_user_notification( $id, null, 'user' );
		return (int) $id;
	}

	/**
	 * Handler for the "Create Site Manager user" button.
	 */
	public static function create_user() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'amk_site_manager_create' ) ) {
			wp_die( esc_html__( 'Only an administrator can create Site Manager users.', 'amk-platform' ), 403 );
		}
		$res = self::add_site_manager( isset( $_POST['name'] ) ? wp_unslash( $_POST['name'] ) : '', isset( $_POST['email'] ) ? wp_unslash( $_POST['email'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$msg = is_wp_error( $res ) ? $res->get_error_message() : __( 'Site Manager created. WordPress has emailed them a link to set their password.', 'amk-platform' );
		wp_safe_redirect( add_query_arg( 'amk_msg', rawurlencode( $msg ), admin_url( 'admin.php?page=amk-site-manager' ) ) );
		exit;
	}
}
