<?php
/**
 * One-click "Full website setup" and the "What's left to do" checklist.
 *
 * Every step is safe to run again: it only adds what is missing and never
 * overwrites content the owner has changed.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Setup.
 */
class AMK_Setup {

	/**
	 * Log lines of the current run.
	 *
	 * @var array
	 */
	private static $log = array();

	/**
	 * Start.
	 */
	public static function init() {
		add_action( 'admin_post_amk_setup_run', array( __CLASS__, 'handle_run' ) );
		add_action( 'admin_post_amk_setup_delete_samples', array( __CLASS__, 'handle_delete_samples' ) );
		add_action( 'admin_post_amk_checklist_tick', array( __CLASS__, 'handle_tick' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/**
	 * Has the setup run?
	 *
	 * @return bool
	 */
	public static function is_done() {
		return (bool) get_option( 'amk_setup_done' );
	}

	/**
	 * "Run the setup" notice after activation.
	 */
	public static function notice() {
		if ( self::is_done() || ! current_user_can( 'manage_amk_settings' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && false !== strpos( (string) $screen->id, 'amk-setup' ) ) {
			return;
		}
		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'AMK English Tutoring Platform is active.', 'amk-platform' ) . '</strong> ' . esc_html__( 'Build the whole website (pages, menus, courses, shop and settings) in one click.', 'amk-platform' ) . ' <a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=amk-setup' ) ) . '">' . esc_html__( 'Open Full website setup', 'amk-platform' ) . '</a></p></div>';
	}

	/**
	 * Add a log line.
	 *
	 * @param string $msg  Message.
	 * @param string $type ok|skip|warn.
	 */
	private static function log( $msg, $type = 'ok' ) {
		self::$log[] = array( $type, $msg );
	}

	/* ---------------------------------------------------------------------
	 * Screen
	 * ------------------------------------------------------------------- */

	/**
	 * Required / recommended plugins.
	 *
	 * @return array
	 */
	public static function plugin_status() {
		$theme = wp_get_theme();
		return array(
			array( 'Elementor', did_action( 'elementor/loaded' ) > 0, 'elementor', true ),
			array( 'Hello Elementor (theme)', 'hello-elementor' === $theme->get_template(), 'hello elementor', false ),
			array( 'WooCommerce', class_exists( 'WooCommerce' ), 'woocommerce', true ),
			array( 'WooCommerce Stripe Payment Gateway', class_exists( 'WC_Stripe' ) || defined( 'WC_STRIPE_VERSION' ), 'woocommerce stripe gateway', false ),
			array( 'WooCommerce PayPal Payments', defined( 'PAYPAL_INTEGRATION_DATE' ) || class_exists( '\WooCommerce\PayPalCommerce\PPCP' ), 'woocommerce paypal payments', false ),
			array( 'Subscriptions for WooCommerce (WP Swings)', AMK_Subscriptions::driver()->is_available() || defined( 'SUBSCRIPTIONS_FOR_WOOCOMMERCE_VERSION' ), 'subscriptions for woocommerce wp swings', false ),
		);
	}

	/**
	 * Setup screen.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_amk_settings' ) ) {
			return;
		}
		echo '<div class="wrap amk-admin"><h1>' . esc_html__( 'Full website setup', 'amk-platform' ) . '</h1>';
		$last = get_option( 'amk_setup_log', array() );
		if ( isset( $_GET['ran'] ) && $last ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success"><p><strong>' . esc_html__( 'Done! Your website is built.', 'amk-platform' ) . '</strong> <a href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View the website', 'amk-platform' ) . '</a></p></div>';
		}
		if ( isset( $_GET['deleted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$n = absint( $_GET['deleted'] ); // phpcs:ignore WordPress.Security.NonceVerification
			/* translators: %d items */
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( _n( '%d sample item moved to the bin.', '%d sample items moved to the bin.', $n, 'amk-platform' ), $n ) ) . '</p></div>';
		}

		echo '<div class="amk-callout"><h2>' . esc_html__( '1. Plugins', 'amk-platform' ) . '</h2><p>' . esc_html__( 'All free. Elementor and WooCommerce are needed for the setup; the others are needed for payments and the monthly membership.', 'amk-platform' ) . '</p><table class="widefat striped" style="max-width:760px"><tbody>';
		foreach ( self::plugin_status() as $p ) {
			echo '<tr><th>' . esc_html( $p[0] ) . ( $p[3] ? ' <em>(' . esc_html__( 'required', 'amk-platform' ) . ')</em>' : '' ) . '</th><td>' . ( $p[1] ? '<span class="amk-ok">✓ ' . esc_html__( 'Active', 'amk-platform' ) . '</span>' : '<span class="amk-no">✗ ' . esc_html__( 'Not active', 'amk-platform' ) . '</span> · <a href="' . esc_url( admin_url( 'plugin-install.php?tab=search&type=term&s=' . rawurlencode( $p[2] ) ) ) . '">' . esc_html__( 'Install', 'amk-platform' ) . '</a>' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';

		echo '<div class="amk-callout amk-callout--gold"><h2>' . esc_html__( '2. Build the website', 'amk-platform' ) . '</h2><p>' . esc_html__( 'Creates (or completes) everything below. Safe to run again: it only adds what is missing and never changes pages or posts you have edited.', 'amk-platform' ) . '</p><ul class="amk-list">';
		$items = array(
			__( 'Settings: business details, UK time zone, "Post name" links, British date format', 'amk-platform' ),
			__( 'Photos imported into the Media Library', 'amk-platform' ),
			__( 'Pages built with Elementor: Home, About, Classes & timetable, Courses, Resources, Testimonials, Contact, Log in, My dashboard, Privacy Policy, Cookie Policy, Terms & Conditions', 'amk-platform' ),
			__( 'Home page, header and footer menus', 'amk-platform' ),
			__( 'WooCommerce: UK, pounds (£), guest checkout, Stripe and PayPal only, protected downloads, branded emails', 'amk-platform' ),
			__( 'AMK Student Membership (£49.00 / month) — termly and annual versions as drafts', 'amk-platform' ),
			__( '6 courses with 40 lessons (3 free, 3 for students)', 'amk-platform' ),
			__( '8 resources (4 free, 4 premium) as drafts, ready for your files', 'amk-platform' ),
			__( '3 class groups, 3 masterclasses (bookable), 11 FAQs, 3 testimonial slots (drafts)', 'amk-platform' ),
		);
		foreach ( $items as $i ) {
			echo '<li>' . esc_html( $i ) . '</li>';
		}
		echo '</ul><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'amk_setup_run', 'amk_nonce' );
		echo '<input type="hidden" name="action" value="amk_setup_run">';
		$ready = did_action( 'elementor/loaded' ) && class_exists( 'WooCommerce' );
		if ( ! $ready ) {
			echo '<p class="amk-warn">' . esc_html__( 'Please activate Elementor and WooCommerce first.', 'amk-platform' ) . '</p>';
		}
		submit_button( self::is_done() ? __( 'Run the setup again (adds anything missing)', 'amk-platform' ) : __( 'Build my website', 'amk-platform' ), 'primary hero', 'submit', false, $ready ? array() : array( 'disabled' => 'disabled' ) );
		echo '</form></div>';

		if ( $last ) {
			echo '<details class="amk-callout" ' . ( isset( $_GET['ran'] ) ? 'open' : '' ) . '><summary><strong>' . esc_html__( 'What the last run did', 'amk-platform' ) . '</strong></summary><ul class="amk-log">'; // phpcs:ignore WordPress.Security.NonceVerification
			foreach ( $last as $l ) {
				echo '<li class="amk-log--' . esc_attr( $l[0] ) . '">' . esc_html( $l[1] ) . '</li>';
			}
			echo '</ul></details>';
		}

		if ( self::is_done() ) {
			self::render_checklist();
			$count = count( self::sample_ids() );
			echo '<div class="amk-callout"><h2>' . esc_html__( 'Sample content', 'amk-platform' ) . '</h2><p>' . esc_html__( 'Courses, lessons, resources, class groups, masterclasses, FAQs and testimonial slots made by the setup are marked as samples. Once you have added your own, you can move the samples you never edited to the bin in one go (pages and the membership are kept).', 'amk-platform' ) . '</p>';
			/* translators: %d items */
			echo '<p>' . esc_html( sprintf( _n( '%d unedited sample item.', '%d unedited sample items.', $count, 'amk-platform' ), $count ) ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-amk-confirm="' . esc_attr__( 'Move all unedited sample content to the bin?', 'amk-platform' ) . '">';
			wp_nonce_field( 'amk_setup_delete_samples', 'amk_nonce' );
			echo '<input type="hidden" name="action" value="amk_setup_delete_samples"><label><input type="checkbox" name="include_edited" value="1"> ' . esc_html__( 'Also remove sample items I have edited', 'amk-platform' ) . '</label><br><br>';
			submit_button( __( 'Delete sample content', 'amk-platform' ), 'delete', 'submit', false, $count ? array() : array( 'disabled' => 'disabled' ) );
			echo '</form></div>';
			echo '<div class="amk-callout"><h2>' . esc_html__( 'Elementor templates', 'amk-platform' ) . '</h2><p>' . esc_html__( 'Every page is also included as an Elementor template file in the plugin folder (elementor-templates/). Import one under Templates → Saved Templates → Import to rebuild a page by hand.', 'amk-platform' ) . '</p></div>';
		}
		echo '</div>';
	}

	/**
	 * Run handler.
	 */
	public static function handle_run() {
		if ( ! current_user_can( 'manage_amk_settings' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		check_admin_referer( 'amk_setup_run', 'amk_nonce' );
		self::run();
		wp_safe_redirect( admin_url( 'admin.php?page=amk-setup&ran=1' ) );
		exit;
	}

	/**
	 * Run every step.
	 *
	 * @return array Log.
	 */
	public static function run() {
		self::$log = array();
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		wp_raise_memory_limit( 'admin' );
		self::step_settings();
		self::step_theme();
		self::step_media();
		self::step_class_groups();
		self::step_faqs();
		self::step_testimonials();
		self::step_courses();
		if ( class_exists( 'WooCommerce' ) ) {
			self::step_woo();
			self::step_membership();
			self::step_resources();
		} else {
			self::log( __( 'WooCommerce is not active: shop, membership and masterclass bookings were skipped. Activate it and run the setup again.', 'amk-platform' ), 'warn' );
		}
		self::step_masterclasses();
		self::step_pages();
		self::step_menus();
		self::step_elementor();
		update_option( 'amk_flush_rewrite', 1 );
		flush_rewrite_rules( false );
		update_option( 'amk_setup_done', time() );
		update_option( 'amk_setup_log', self::$log, false );
		AMK_Content_Updates::mark_current();
		return self::$log;
	}

	/* ---------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------- */

	/**
	 * Find a post created by the setup by its key.
	 *
	 * @param string $pt  Post type.
	 * @param string $key Setup key.
	 * @return int
	 */
	private static function find( $pt, $key ) {
		$ids = get_posts(
			array(
				'post_type'      => $pt,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_amk_setup_key', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Was this key created before (even if the owner deleted it since)?
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	private static function was_made( $key ) {
		$made = (array) get_option( 'amk_setup_made', array() );
		return isset( $made[ $key ] );
	}

	/**
	 * Remember a key.
	 *
	 * @param string $key Key.
	 */
	private static function made( $key ) {
		$made         = (array) get_option( 'amk_setup_made', array() );
		$made[ $key ] = 1;
		update_option( 'amk_setup_made', $made, false );
	}

	/**
	 * Create a post once.
	 *
	 * @param string $key    Setup key.
	 * @param array  $post   wp_insert_post args.
	 * @param array  $meta   Meta.
	 * @param bool   $sample Mark as sample content.
	 * @return int Post id (0 when skipped because the owner deleted it).
	 */
	private static function create( $key, $post, $meta = array(), $sample = true ) {
		$id = self::find( $post['post_type'], $key );
		if ( $id ) {
			return $id;
		}
		if ( self::was_made( $key ) ) {
			return 0; // The owner deleted it: do not bring it back.
		}
		$id = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $id ) || ! $id ) {
			self::log( sprintf( /* translators: %s title */ __( 'Could not create "%s".', 'amk-platform' ), $post['post_title'] ), 'warn' );
			return 0;
		}
		update_post_meta( $id, '_amk_setup_key', $key );
		if ( $sample ) {
			update_post_meta( $id, '_amk_sample', 1 );
			update_post_meta( $id, '_amk_sample_hash', self::post_hash( $id ) );
		}
		foreach ( $meta as $k => $v ) {
			update_post_meta( $id, $k, $v );
		}
		self::made( $key );
		return (int) $id;
	}

	/**
	 * Hash of a post's editable parts (to tell whether the owner edited it).
	 *
	 * @param int $id Post.
	 * @return string
	 */
	private static function post_hash( $id ) {
		$p = get_post( $id );
		return $p ? md5( $p->post_title . '|' . $p->post_content . '|' . $p->post_excerpt ) : '';
	}

	/**
	 * Attachment id of a bundled photo.
	 *
	 * @param string $file File name.
	 * @return int
	 */
	public static function media_id( $file ) {
		$map = (array) get_option( 'amk_media', array() );
		return ( isset( $map[ $file ] ) && wp_attachment_is_image( (int) $map[ $file ] ) ) ? (int) $map[ $file ] : 0;
	}

	/* ---------------------------------------------------------------------
	 * Steps
	 * ------------------------------------------------------------------- */

	/**
	 * Site settings.
	 */
	private static function step_settings() {
		// Save the defaults once so they show in AMK Settings → Settings (existing values win).
		$saved = get_option( AMK_Settings::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		update_option( AMK_Settings::OPTION, array_merge( AMK_Settings::defaults(), $saved ) );
		AMK_Settings::flush_cache();

		if ( ! get_option( 'amk_setup_done' ) ) {
			if ( in_array( get_option( 'blogname' ), array( '', 'My WordPress Website', 'My Blog', 'WordPress' ), true ) || ! get_option( 'amk_setup_site_named' ) ) {
				update_option( 'blogname', amk_setting( 'business_name' ) );
				update_option( 'blogdescription', __( 'Live online GCSE English classes', 'amk-platform' ) );
				update_option( 'amk_setup_site_named', 1 );
			}
			update_option( 'timezone_string', 'Europe/London' );
			update_option( 'gmt_offset', '' );
			update_option( 'date_format', 'j F Y' );
			update_option( 'time_format', 'g:i a' );
			update_option( 'start_of_week', 1 );
		}
		if ( '/%postname%/' !== get_option( 'permalink_structure' ) ) {
			global $wp_rewrite;
			$wp_rewrite->set_permalink_structure( '/%postname%/' );
			self::log( __( 'Links set to "Post name" (e.g. /classes/).', 'amk-platform' ) );
		}
		update_option( 'default_comment_status', 'closed' );
		update_option( 'default_ping_status', 'closed' );
		self::log( __( 'Settings saved (business details, UK time zone, date format).', 'amk-platform' ) );
	}

	/**
	 * Switch to the free Hello Elementor theme when it is installed.
	 */
	private static function step_theme() {
		$theme = wp_get_theme();
		if ( 'hello-elementor' === $theme->get_template() ) {
			return;
		}
		$hello = wp_get_theme( 'hello-elementor' );
		if ( $hello->exists() && ! get_option( 'amk_setup_theme_done' ) ) {
			switch_theme( 'hello-elementor' );
			update_option( 'amk_setup_theme_done', 1 );
			/* translators: %s previous theme */
			self::log( sprintf( __( 'Theme switched from "%s" to Hello Elementor (you can switch back in Appearance → Themes).', 'amk-platform' ), $theme->get( 'Name' ) ) );
		} elseif ( ! $hello->exists() ) {
			self::log( __( 'Tip: install the free "Hello Elementor" theme (Appearance → Themes → Add New). The website also works with other themes.', 'amk-platform' ), 'warn' );
		}
	}

	/**
	 * Import bundled photos.
	 */
	private static function step_media() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$alts  = array(
			'book-tabs.jpg'          => __( 'Books with coloured page markers', 'amk-platform' ),
			'books-stack.jpg'        => __( 'A stack of English literature books', 'amk-platform' ),
			'desk-flatlay.jpg'       => __( 'Notebook, pen and books on a desk', 'amk-platform' ),
			'kid-video-class.jpg'    => __( 'Student joining a live online class', 'amk-platform' ),
			'parent-teen-laptop.jpg' => __( 'Parent and teenager looking at a laptop together', 'amk-platform' ),
			'student-writing.jpg'    => __( 'Student studying at home', 'amk-platform' ),
			'teacher-video-call.jpg' => __( 'Teaching a live online lesson', 'amk-platform' ),
		);
		$map   = (array) get_option( 'amk_media', array() );
		$added = 0;
		foreach ( $alts as $file => $alt ) {
			if ( ! empty( $map[ $file ] ) && get_post( (int) $map[ $file ] ) ) {
				continue;
			}
			$src = AMK_DIR . 'assets/images/' . $file;
			if ( ! file_exists( $src ) ) {
				continue;
			}
			$tmp = wp_tempnam( $file );
			copy( $src, $tmp );
			$id = media_handle_sideload(
				array(
					'name'     => 'amk-' . $file,
					'tmp_name' => $tmp,
				),
				0,
				$alt
			);
			if ( is_wp_error( $id ) ) {
				wp_delete_file( $tmp );
				self::log( sprintf( /* translators: 1: file, 2: error */ __( 'Photo %1$s could not be imported: %2$s', 'amk-platform' ), $file, $id->get_error_message() ), 'warn' );
				continue;
			}
			update_post_meta( $id, '_wp_attachment_image_alt', $alt );
			update_post_meta( $id, '_amk_stock_photo', 1 );
			$map[ $file ] = (int) $id;
			++$added;
		}
		update_option( 'amk_media', $map );
		/* translators: %d photos */
		self::log( $added ? sprintf( _n( '%d photo imported into the Media Library.', '%d photos imported into the Media Library.', $added, 'amk-platform' ), $added ) : __( 'Photos already in the Media Library.', 'amk-platform' ), $added ? 'ok' : 'skip' );
	}

	/**
	 * Class groups.
	 */
	private static function step_class_groups() {
		$groups = array(
			'group-lang-11' => array( __( 'GCSE English Language — Year 11', 'amk-platform' ), 'language', 'year-11', 'monday', 'open' ),
			'group-lit-11'  => array( __( 'GCSE English Literature — Year 11', 'amk-platform' ), 'literature', 'year-11', 'wednesday', 'auto' ),
			'group-lang-10' => array( __( 'GCSE English Language — Year 10', 'amk-platform' ), 'language', 'year-10', 'thursday', 'auto' ),
		);
		$i = 0;
		foreach ( $groups as $key => $g ) {
			++$i;
			self::create(
				$key,
				array(
					'post_type'   => 'amk_class_group',
					'post_status' => 'publish',
					'post_title'  => $g[0],
					'menu_order'  => $i,
				),
				array(
					'_amk_subject'      => $g[1],
					'_amk_year'         => $g[2],
					'_amk_day'          => $g[3],
					'_amk_start'        => '17:00',
					'_amk_end'          => '18:00',
					'_amk_places_total' => 10,
					'_amk_places_taken' => '',
					'_amk_status'       => $g[4],
					'_amk_meeting_url'  => '',
				)
			);
		}
		self::log( __( 'Class groups: Language Y11 (Monday), Literature Y11 (Wednesday), Language Y10 (Thursday), 5–6pm, 10 places.', 'amk-platform' ) );
	}

	/**
	 * Masterclasses (+ bookable products).
	 */
	private static function step_masterclasses() {
		$list = array(
			'mc-p1q5'    => array( __( 'Language Paper 1 Question 5: Creative Writing', 'amk-platform' ), '2027-01-17', __( 'Plan and write a top-band description or story in 45 minutes.', 'amk-platform' ) ),
			'mc-macbeth' => array( __( 'Macbeth: Writing a Grade 9 Essay', 'amk-platform' ), '2027-02-14', __( 'Build a confident, well-evidenced Macbeth essay, from the extract to the whole play.', 'amk-platform' ) ),
			'mc-unseen'  => array( __( 'Unseen Poetry Made Simple', 'amk-platform' ), '2027-03-14', __( 'A clear method for reading, analysing and comparing poems you have never seen before.', 'amk-platform' ) ),
		);
		foreach ( $list as $key => $m ) {
			$id = self::create(
				$key,
				array(
					'post_type'    => 'amk_masterclass',
					'post_status'  => 'publish',
					'post_title'   => $m[0],
					'post_excerpt' => $m[2],
				),
				array(
					'_amk_date'     => $m[1],
					'_amk_start'    => '10:00',
					'_amk_end'      => '11:30',
					'_amk_price'    => '25.00',
					'_amk_capacity' => 10,
				)
			);
			if ( $id && class_exists( 'WooCommerce' ) && ! get_post_meta( $id, '_amk_product_id', true ) ) {
				AMK_Woo::sync_masterclass_product( $id, get_post( $id ) );
			}
		}
		self::log( class_exists( 'WooCommerce' ) ? __( 'Masterclasses: 3 Saturday sessions (90 minutes, £25, 10 places) with booking products.', 'amk-platform' ) : __( 'Masterclasses added (booking products need WooCommerce).', 'amk-platform' ) );
	}

	/**
	 * FAQs (order matters: the home page shows the first five).
	 */
	private static function step_faqs() {
		$faqs = array(
			array( 'faq-size', 'classes', __( 'How big are the groups?', 'amk-platform' ), __( 'Classes are capped at 8–10 students, so everyone is heard, questioned and supported, with near one-to-one attention at a group price.', 'amk-platform' ) ),
			array( 'faq-where', 'classes', __( 'Where do the classes take place?', 'amk-platform' ), __( 'Online and live, on Google Meet. Your child joins from home on a laptop or tablet; the class link appears on their dashboard shortly before each lesson.', 'amk-platform' ) ),
			array( 'faq-free', 'general', __( 'What\'s free and what\'s paid?', 'amk-platform' ), __( 'Anyone can create a free account to watch the free courses and download the free resources. Enrolled students ({price}) get live weekly classes, every paid course and their own private folder. Premium resources and masterclasses can be bought by anyone.', 'amk-platform' ) ),
			array( 'faq-folder', 'general', __( 'What is the private folder?', 'amk-platform' ), __( 'Every enrolled student has a private folder on their dashboard for their work. Only the student, their parent and {tutor} can see it, and marked work comes back with written feedback.', 'amk-platform' ) ),
			array( 'faq-call', 'general', __( 'Can we talk before booking?', 'amk-platform' ), __( 'Of course. Book a free 15-minute discovery call by phone or video to talk through your child\'s goals and find the right class. There\'s no obligation.', 'amk-platform' ) ),
			array( 'faq-length', 'classes', __( 'How long is each lesson?', 'amk-platform' ), __( 'Each class lasts {session}, once a week during term time.', 'amk-platform' ) ),
			array( 'faq-updates', 'general', __( 'How will I know how my child is doing?', 'amk-platform' ), __( 'You\'ll get a short progress update every half term, plus written feedback on marked work in your child\'s private folder.', 'amk-platform' ) ),
			array( 'faq-texts', 'classes', __( 'Which exam board and set texts do you teach?', 'amk-platform' ), __( 'AQA GCSE English Language and English Literature. The Literature class covers Macbeth, A Christmas Carol, An Inspector Calls and the Power and Conflict poetry anthology, plus unseen poetry.', 'amk-platform' ) ),
			array( 'faq-pay', 'payments', __( 'How do I pay?', 'amk-platform' ), __( 'The student membership is a monthly subscription paid by card, Apple Pay, Google Pay or PayPal. One-off purchases, such as masterclasses and premium resources, can also be paid with Klarna.', 'amk-platform' ) ),
			array( 'faq-cancel', 'payments', __( 'Can I cancel the membership?', 'amk-platform' ), __( '[Your cancellation terms, e.g. "You can cancel at any time before the next payment date from My account → Subscriptions."]', 'amk-platform' ) ),
			array( 'faq-account', 'courses', __( 'Do I need an account to watch the free courses?', 'amk-platform' ), __( 'Yes, a free account. It takes a minute and gives you instant access to every free course and resource.', 'amk-platform' ) ),
		);
		foreach ( $faqs as $i => $f ) {
			self::create(
				$f[0],
				array(
					'post_type'    => 'amk_faq',
					'post_status'  => 'publish',
					'post_title'   => $f[2],
					'post_content' => $f[3],
					'menu_order'   => $i + 1,
				),
				array( '_amk_group' => $f[1] )
			);
		}
		self::log( __( '11 FAQs added (the first five appear on the home page). The cancellation answer stays hidden until you write it.', 'amk-platform' ) );
	}

	/**
	 * Testimonial slots — drafts, never shown until replaced with real words and published.
	 */
	private static function step_testimonials() {
		$slots = array(
			array( 'testimonial-1', __( 'Parent of a Year 11 student', 'amk-platform' ), __( '[Featured testimonial: the difference the classes made, in the parent\'s own words.]', 'amk-platform' ), '1' ),
			array( 'testimonial-2', __( 'GCSE student', 'amk-platform' ), __( '[Student testimonial goes here, in the student\'s own words.]', 'amk-platform' ), '' ),
			array( 'testimonial-3', __( 'Parent', 'amk-platform' ), __( '[Parent testimonial goes here. Mention the masterclass or resources they used.]', 'amk-platform' ), '' ),
		);
		foreach ( $slots as $s ) {
			self::create(
				$s[0],
				array(
					'post_type'    => 'amk_testimonial',
					'post_status'  => 'draft',
					'post_title'   => '[Name]',
					'post_content' => $s[2],
				),
				array(
					'_amk_role'     => $s[1],
					'_amk_rating'   => '0',
					'_amk_featured' => $s[3],
				)
			);
		}
		self::log( __( '3 testimonial slots saved as drafts. Testimonial sections stay hidden until you publish a real one.', 'amk-platform' ) );
	}

	/**
	 * Course and lesson definitions.
	 *
	 * @return array
	 */
	public static function course_defs() {
		return array(
			'course-paper1'   => array(
				'title'   => __( 'Language Paper 1: Getting Started', 'amk-platform' ),
				'subject' => 'language',
				'access'  => 'free_account',
				'img'     => 'desk-flatlay.jpg',
				'edit'    => false,
				'lessons' => array( __( 'How Paper 1 works', 'amk-platform' ), __( 'Question 1: Finding information', 'amk-platform' ), __( 'Question 2: Language analysis', 'amk-platform' ), __( 'Question 3: Structure', 'amk-platform' ), __( 'Question 4: Evaluation', 'amk-platform' ), __( 'Question 5: Creative writing', 'amk-platform' ) ),
			),
			'course-poetry'   => array(
				'title'   => __( 'Poetry Anthology Overview', 'amk-platform' ),
				'subject' => 'literature',
				'access'  => 'free_account',
				'img'     => 'book-tabs.jpg',
				'edit'    => true,
				'lessons' => array( __( 'Introducing the Power and Conflict anthology', 'amk-platform' ), __( 'Poems about the power of nature', 'amk-platform' ), __( 'Poems about war and conflict', 'amk-platform' ), __( 'Poems about identity and memory', 'amk-platform' ), __( 'How to compare two poems', 'amk-platform' ) ),
			),
			'course-exam'     => array(
				'title'   => __( 'Exam Technique Essentials', 'amk-platform' ),
				'subject' => 'both',
				'access'  => 'free_account',
				'img'     => 'student-writing.jpg',
				'edit'    => true,
				'lessons' => array( __( 'Planning your time in the exam', 'amk-platform' ), __( 'Reading the question carefully', 'amk-platform' ), __( 'Writing clear, well-evidenced paragraphs', 'amk-platform' ), __( 'Checking and proofreading', 'amk-platform' ) ),
			),
			'course-creative' => array(
				'title'   => __( 'Creative Writing Masterclass', 'amk-platform' ),
				'subject' => 'language',
				'access'  => 'students',
				'img'     => 'kid-video-class.jpg',
				'edit'    => true,
				'lessons' => array( __( 'Planning a description', 'amk-platform' ), __( 'Planning a story', 'amk-platform' ), __( 'Openings that hook the reader', 'amk-platform' ), __( 'Structure and shifts in focus', 'amk-platform' ), __( 'Choosing vocabulary for effect', 'amk-platform' ), __( 'Sentence variety and punctuation', 'amk-platform' ), __( 'Endings that stay with the reader', 'amk-platform' ), __( 'Editing your own writing', 'amk-platform' ) ),
			),
			'course-settext'  => array(
				'title'   => __( 'Set Text Essay Mastery', 'amk-platform' ),
				'subject' => 'literature',
				'access'  => 'students',
				'img'     => 'books-stack.jpg',
				'edit'    => true,
				'lessons' => array( __( 'How set-text questions are marked', 'amk-platform' ), __( 'Macbeth: themes and characters', 'amk-platform' ), __( 'Macbeth: writing about an extract', 'amk-platform' ), __( 'A Christmas Carol: themes and characters', 'amk-platform' ), __( 'A Christmas Carol: writing about an extract', 'amk-platform' ), __( 'An Inspector Calls: themes and characters', 'amk-platform' ), __( 'An Inspector Calls: writing a whole-text answer', 'amk-platform' ), __( 'Choosing and using quotations', 'amk-platform' ), __( 'Using context to earn marks', 'amk-platform' ), __( 'Planning a Grade 9 essay', 'amk-platform' ) ),
			),
			'course-paper2'   => array(
				'title'   => __( 'Paper 2: Viewpoints & Perspectives', 'amk-platform' ),
				'subject' => 'language',
				'access'  => 'students',
				'img'     => 'parent-teen-laptop.jpg',
				'edit'    => true,
				'lessons' => array( __( 'How Paper 2 works', 'amk-platform' ), __( 'Question 1: True or false statements', 'amk-platform' ), __( 'Question 2: Summarising two sources', 'amk-platform' ), __( 'Question 3: Language analysis', 'amk-platform' ), __( 'Question 4: Comparing viewpoints', 'amk-platform' ), __( 'Question 5: Writing to present a viewpoint', 'amk-platform' ), __( 'Timed practice paper', 'amk-platform' ) ),
			),
		);
	}

	/**
	 * Courses and lessons.
	 */
	private static function step_courses() {
		$n  = 0;
		$co = 0;
		foreach ( self::course_defs() as $key => $c ) {
			++$co;
			$cid = self::create(
				$key,
				array(
					'post_type'    => 'amk_course',
					'post_status'  => 'publish',
					'post_title'   => $c['title'],
					'post_excerpt' => '[Add a short summary]',
					'menu_order'   => $co,
				),
				array(
					'_amk_subject'  => $c['subject'],
					'_amk_access'   => $c['access'],
					'_amk_featured' => 'course-paper1' === $key ? '1' : '',
				)
			);
			if ( ! $cid ) {
				continue;
			}
			if ( ! has_post_thumbnail( $cid ) && self::media_id( $c['img'] ) ) {
				set_post_thumbnail( $cid, self::media_id( $c['img'] ) );
			}
			foreach ( $c['lessons'] as $i => $title ) {
				$lid = self::create(
					$key . '-l' . ( $i + 1 ),
					array(
						'post_type'    => 'amk_lesson',
						'post_status'  => 'publish',
						'post_title'   => $title,
						'post_content' => '[Lesson summary: what this lesson covers and what students should be able to do afterwards.]',
						'menu_order'   => $i + 1,
					),
					array(
						'_amk_course_id'      => $cid,
						'_amk_access'         => '',
						'_amk_edit_me'        => $c['edit'] ? '1' : '',
						'_amk_video_provider' => 'drive',
					)
				);
				if ( $lid ) {
					++$n;
				}
			}
		}
		/* translators: %d lessons */
		self::log( sprintf( __( '6 courses with %d lessons. Lessons show "Video coming soon" until you paste their Drive links in AMK Learning → Video links. Invented titles are marked "Edit me".', 'amk-platform' ), $n ) );
	}

	/**
	 * WooCommerce configuration.
	 */
	private static function step_woo() {
		if ( ! get_option( 'amk_setup_woo_done' ) ) {
			$opts = array(
				'woocommerce_default_country'                    => 'GB',
				'woocommerce_currency'                           => 'GBP',
				'woocommerce_currency_pos'                       => 'left',
				'woocommerce_price_thousand_sep'                 => ',',
				'woocommerce_price_decimal_sep'                  => '.',
				'woocommerce_price_num_decimals'                 => '2',
				'woocommerce_calc_taxes'                         => '1' === (string) amk_setting( 'vat_registered' ) ? 'yes' : 'no',
				'woocommerce_prices_include_tax'                 => 'yes',
				'woocommerce_ship_to_countries'                  => 'disabled',
				'woocommerce_enable_guest_checkout'              => 'yes',
				'woocommerce_enable_checkout_login_reminder'     => 'yes',
				'woocommerce_enable_signup_and_login_from_checkout' => 'yes',
				'woocommerce_enable_myaccount_registration'      => 'no',
				'woocommerce_registration_generate_username'     => 'yes',
				'woocommerce_registration_generate_password'     => 'no',
				'woocommerce_file_download_method'               => 'force',
				'woocommerce_downloads_require_login'            => 'no',
				'woocommerce_downloads_grant_access_after_payment' => 'yes',
				'woocommerce_downloads_redirect_fallback_allowed' => 'no',
				'woocommerce_downloads_add_hash_to_filename'     => 'yes',
				'woocommerce_coming_soon'                        => 'no',
				'woocommerce_store_pages_only'                   => 'no',
				'woocommerce_email_from_name'                    => amk_setting( 'from_name', amk_setting( 'business_name' ) ),
				'woocommerce_email_base_color'                   => '#12233F',
				'woocommerce_email_background_color'             => '#F5F6FA',
				'woocommerce_email_body_background_color'        => '#FFFFFF',
				'woocommerce_email_text_color'                   => '#3F4A5E',
				'woocommerce_email_footer_text'                  => '{site_title}',
				'woocommerce_cart_redirect_after_add'            => 'no',
				'woocommerce_enable_ajax_add_to_cart'            => 'yes',
				'woocommerce_enable_reviews'                     => 'no',
				'woocommerce_manage_stock'                       => 'yes',
				'woocommerce_hold_stock_minutes'                 => '30',
				'woocommerce_allow_tracking'                     => 'no',
			);
			foreach ( $opts as $k => $v ) {
				update_option( $k, $v );
			}
			$profile                         = (array) get_option( 'woocommerce_onboarding_profile', array() );
			$profile['skipped']              = true;
			update_option( 'woocommerce_onboarding_profile', $profile );
			update_option( 'amk_setup_woo_done', 1 );
		}
		// Only Stripe and PayPal at checkout: switch off the offline methods.
		foreach ( array( 'bacs', 'cheque', 'cod' ) as $g ) {
			$s            = (array) get_option( 'woocommerce_' . $g . '_settings', array() );
			$s['enabled'] = 'no';
			update_option( 'woocommerce_' . $g . '_settings', $s );
		}
		// WP Swings subscriptions on.
		if ( false === get_option( 'wps_sfw_enable_plugin', false ) || 'on' !== get_option( 'wps_sfw_enable_plugin' ) ) {
			update_option( 'wps_sfw_enable_plugin', 'on' );
		}

		// Shop pages (classic cart/checkout — needed by the subscription plugin and the email-only free checkout).
		if ( class_exists( 'WC_Install' ) ) {
			WC_Install::create_pages();
		}
		$classic = array(
			'cart'     => '[woocommerce_cart]',
			'checkout' => '[woocommerce_checkout]',
		);
		foreach ( $classic as $page => $code ) {
			$id = (int) wc_get_page_id( $page );
			if ( $id > 0 && ! get_post_meta( $id, '_amk_classic', true ) ) {
				$content = (string) get_post_field( 'post_content', $id );
				if ( false !== strpos( $content, 'wp:woocommerce/' . $page ) || '' === trim( $content ) ) {
					wp_update_post(
						array(
							'ID'           => $id,
							'post_content' => '<!-- wp:shortcode -->' . $code . '<!-- /wp:shortcode -->',
						)
					);
				}
				update_post_meta( $id, '_amk_classic', 1 );
			}
		}
		foreach ( array( 'resources', 'masterclasses', 'membership' ) as $slug ) {
			if ( ! term_exists( $slug, 'product_cat' ) ) {
				wp_insert_term( ucfirst( $slug ), 'product_cat', array( 'slug' => $slug ) );
			}
		}
		foreach ( array( 'free' => __( 'Free', 'amk-platform' ), 'premium' => __( 'Premium', 'amk-platform' ), 'language' => __( 'Language', 'amk-platform' ), 'literature' => __( 'Literature', 'amk-platform' ) ) as $slug => $name ) {
			if ( ! term_exists( $slug, 'product_tag' ) ) {
				wp_insert_term( $name, 'product_tag', array( 'slug' => $slug ) );
			}
		}
		self::log( __( 'WooCommerce set up: United Kingdom, pounds (£), guest checkout, account creation at checkout, protected downloads, branded emails, only Stripe and PayPal at checkout.', 'amk-platform' ) );
	}

	/**
	 * Create a WooCommerce product once.
	 *
	 * @param string $key     Setup key.
	 * @param array  $d       name, price, status, cat, tags, meta, img, downloadable, visibility, sample.
	 * @return int
	 */
	private static function product( $key, $d ) {
		$id = self::find( 'product', $key );
		if ( $id || self::was_made( $key ) ) {
			return $id;
		}
		$p = new WC_Product_Simple();
		$p->set_name( $d['name'] );
		$p->set_status( isset( $d['status'] ) ? $d['status'] : 'draft' );
		$p->set_virtual( true );
		$p->set_downloadable( ! empty( $d['downloadable'] ) );
		if ( '' !== $d['price'] ) {
			$p->set_regular_price( $d['price'] );
		}
		$p->set_catalog_visibility( isset( $d['visibility'] ) ? $d['visibility'] : 'visible' );
		$p->set_reviews_allowed( false );
		if ( ! empty( $d['short'] ) ) {
			$p->set_short_description( $d['short'] );
		}
		if ( ! empty( $d['sold_individually'] ) ) {
			$p->set_sold_individually( true );
		}
		$cat = isset( $d['cat'] ) ? get_term_by( 'slug', $d['cat'], 'product_cat' ) : null;
		if ( $cat ) {
			$p->set_category_ids( array( (int) $cat->term_id ) );
		}
		$tags = array();
		foreach ( isset( $d['tags'] ) ? $d['tags'] : array() as $t ) {
			$term = get_term_by( 'slug', $t, 'product_tag' );
			if ( $term ) {
				$tags[] = (int) $term->term_id;
			}
		}
		if ( $tags ) {
			$p->set_tag_ids( $tags );
		}
		if ( ! empty( $d['img'] ) && self::media_id( $d['img'] ) ) {
			$p->set_image_id( self::media_id( $d['img'] ) );
		}
		foreach ( isset( $d['meta'] ) ? $d['meta'] : array() as $k => $v ) {
			$p->update_meta_data( $k, $v );
		}
		$p->update_meta_data( '_amk_setup_key', $key );
		if ( ! empty( $d['sample'] ) ) {
			$p->update_meta_data( '_amk_sample', 1 );
		}
		$id = $p->save();
		if ( $id && ! empty( $d['sample'] ) ) {
			update_post_meta( $id, '_amk_sample_hash', self::post_hash( $id ) );
		}
		self::made( $key );
		return (int) $id;
	}

	/**
	 * Student membership product (+ termly/annual drafts).
	 */
	private static function step_membership() {
		$wps = array(
			'_wps_sfw_product'                          => 'yes',
			'wps_sfw_subscription_number'               => '1',
			'wps_sfw_subscription_interval'             => 'month',
			'wps_sfw_subscription_expiry_number'        => '',
			'wps_sfw_subscription_expiry_interval'      => '',
			'wps_sfw_subscription_initial_signup_price' => '',
			'wps_sfw_subscription_free_trial_number'    => '',
			'wps_sfw_subscription_free_trial_interval'  => '',
			'_amk_grants_access'                        => 'yes',
		);
		$id  = self::product(
			'membership-monthly',
			array(
				'name'              => __( 'AMK Student Membership', 'amk-platform' ),
				'price'             => '49.00',
				'status'            => 'publish',
				'cat'               => 'membership',
				'visibility'        => 'hidden',
				'sold_individually' => true,
				'short'             => __( 'Live weekly GCSE English class ({session}), every paid course and a private folder for marked work. Monthly, cancel any time.', 'amk-platform' ),
				'meta'              => $wps,
			)
		);
		if ( $id && ! get_option( 'amk_membership_product' ) ) {
			update_option( 'amk_membership_product', $id );
		}
		$term = $wps;
		$term['wps_sfw_subscription_number'] = '3';
		self::product(
			'membership-termly',
			array(
				'name'              => __( 'AMK Student Membership — Termly', 'amk-platform' ),
				'price'             => '',
				'status'            => 'draft',
				'cat'               => 'membership',
				'visibility'        => 'hidden',
				'sold_individually' => true,
				'short'             => __( '[Optional: a termly price. Set the price, check the billing period (every 3 months) and publish if you want to offer it.]', 'amk-platform' ),
				'meta'              => $term,
			)
		);
		$year = $wps;
		$year['wps_sfw_subscription_interval'] = 'year';
		self::product(
			'membership-annual',
			array(
				'name'              => __( 'AMK Student Membership — Annual', 'amk-platform' ),
				'price'             => '',
				'status'            => 'draft',
				'cat'               => 'membership',
				'visibility'        => 'hidden',
				'sold_individually' => true,
				'short'             => __( '[Optional: an annual price. Set the price and publish if you want to offer it.]', 'amk-platform' ),
				'meta'              => $year,
			)
		);
		self::log( __( 'Membership: "AMK Student Membership" £49.00 / month (no sign-up fee), grants student access. Termly and annual versions saved as drafts.', 'amk-platform' ) );
	}

	/**
	 * Resource definitions.
	 *
	 * @return array
	 */
	public static function resource_defs() {
		return array(
			'res-reading'    => array( __( 'Reading Question Starter Pack', 'amk-platform' ), '0', 'language', 'PDF · Paper 1', 'desk-flatlay.jpg' ),
			'res-poetry'     => array( __( 'Poetry Comparison Planner', 'amk-platform' ), '0', 'literature', 'PDF · Anthology', 'book-tabs.jpg' ),
			'res-quotes'     => array( __( 'Key Quotations Cards', 'amk-platform' ), '0', 'literature', 'PDF · Set texts', 'books-stack.jpg' ),
			'res-timing'     => array( __( 'Exam Timing Checklist', 'amk-platform' ), '0', 'language', 'PDF · Both papers', 'student-writing.jpg' ),
			'res-creative'   => array( __( 'Grade 9 Creative Writing Pack', 'amk-platform' ), '4.99', 'language', 'PDF · Paper 1 Q5', 'kid-video-class.jpg' ),
			'res-settext'    => array( __( 'Complete Set Text Revision Guide', 'amk-platform' ), '9.99', 'literature', 'PDF · Set texts', 'books-stack.jpg' ),
			'res-paper2'     => array( __( 'Paper 2 Model Answer Bundle', 'amk-platform' ), '9.99', 'language', 'PDF · Paper 2', 'parent-teen-laptop.jpg' ),
			'res-unseen'     => array( __( 'Unseen Poetry Workbook', 'amk-platform' ), '4.99', 'literature', 'PDF · Unseen poetry', 'book-tabs.jpg' ),
		);
	}

	/**
	 * Resources (draft downloadable products).
	 */
	private static function step_resources() {
		foreach ( self::resource_defs() as $key => $r ) {
			self::product(
				$key,
				array(
					'name'         => $r[0],
					'price'        => $r[1],
					'status'       => 'draft',
					'cat'          => 'resources',
					'tags'         => array( '0' === $r[1] ? 'free' : 'premium', $r[2] ),
					'downloadable' => true,
					'img'          => $r[4],
					'short'        => '[Add a short description of what is inside.]',
					'meta'         => array( '_amk_resource_meta' => $r[3] ),
					'sample'       => true,
				)
			);
		}
		self::log( __( '8 resources saved as drafts (4 free, 4 premium at £4.99 / £9.99). Add the PDF to each and click Publish — the shop shows only published resources.', 'amk-platform' ) );
	}

	/* ---------------------------------------------------------------------
	 * Pages
	 * ------------------------------------------------------------------- */

	/**
	 * Page definitions: key => [title, slug, widgets].
	 *
	 * @return array
	 */
	public static function page_defs() {
		$header = array( 'amk-header', array() );
		$footer = array( 'amk-footer', array( 'col3_mode' => 'newsletter' ) );
		return array(
			'home'         => array(
				__( 'Home', 'amk-platform' ),
				'home',
				array(
					$header,
					array( 'amk-hero', array() ),
					array( 'amk-feature-strip', array() ),
					array( 'amk-class-cards', array() ),
					array( 'amk-student-hub', array() ),
					array( 'amk-resources', array( 'mode' => 'compact', 'count' => 4 ) ),
					array( 'amk-tutor-intro', array() ),
					array(
						'amk-timetable',
						array(
							'title'         => __( 'This term\'s classes', 'amk-platform' ),
							'link_label'    => __( 'Full timetable & term dates →', 'amk-platform' ),
							'link'          => 'amk:page:classes#timetable',
							'show_year'     => '',
							'masterclasses' => 'yes',
							'bg'            => 'white',
						),
					),
					array( 'amk-testimonials-showcase', array() ),
					array( 'amk-faq-contact', array() ),
					array( 'amk-cta-photo', array() ),
					$footer,
				),
			),
			'about'        => array(
				__( 'About', 'amk-platform' ),
				'about',
				array(
					$header,
					array(
						'amk-page-hero',
						array(
							'crumb'     => __( 'About', 'amk-platform' ),
							'btn1'      => __( 'Book a free discovery call', 'amk-platform' ),
							'btn1_link' => 'amk:cta',
							'btn2'      => __( 'See my classes', 'amk-platform' ),
							'btn2_link' => 'amk:page:classes',
							'side'      => 'image',
						),
					),
					array( 'amk-story', array() ),
					array( 'amk-stat-cards', array() ),
					array( 'amk-numbered-cards', array() ),
					array( 'amk-image-text', array() ),
					$footer,
				),
			),
			'classes'      => array(
				__( 'Classes & timetable', 'amk-platform' ),
				'classes',
				array(
					$header,
					array(
						'amk-page-hero',
						array(
							'crumb'   => __( 'Classes', 'amk-platform' ),
							'eyebrow' => __( 'Classes & timetable', 'amk-platform' ),
							'title'   => __( 'Live online GCSE English *classes*', 'amk-platform' ),
							'text'    => __( 'Small groups of 8–10 students, taught live by an AQA examiner. Here\'s everything you need to know about how classes work.', 'amk-platform' ),
							'chips'   => "{session} per lesson\n8–10 students\nLive online\nYear 10 & Year 11",
						),
					),
					array( 'amk-class-details', array() ),
					array(
						'amk-numbered-cards',
						array(
							'eyebrow' => __( 'What to expect', 'amk-platform' ),
							'title'   => __( 'From first call to exam day', 'amk-platform' ),
							'style'   => 'badge',
							'bg'      => 'white',
							'cards'   => array(
								array( 'title' => __( 'Free discovery call', 'amk-platform' ), 'text' => __( '15 minutes to talk through your child\'s goals and the right class.', 'amk-platform' ) ),
								array( 'title' => __( 'Student account', 'amk-platform' ), 'text' => __( 'Login details, course access and a private folder for their work.', 'amk-platform' ) ),
								array( 'title' => __( 'Live weekly lessons', 'amk-platform' ), 'text' => __( 'Interactive classes working on shared live documents.', 'amk-platform' ) ),
								array( 'title' => __( 'Parent updates', 'amk-platform' ), 'text' => __( 'A progress update every half term, with strengths and next steps.', 'amk-platform' ) ),
							),
						),
					),
					array( 'amk-timetable', array() ),
					array( 'amk-masterclasses', array() ),
					array( 'amk-cta-banner', array() ),
					$footer,
				),
			),
			'courses'      => array(
				__( 'Courses', 'amk-platform' ),
				'courses',
				array(
					$header,
					array(
						'amk-page-hero',
						array(
							'crumb'   => __( 'Courses', 'amk-platform' ),
							'eyebrow' => __( 'Online courses', 'amk-platform' ),
							'title'   => __( 'Learn at your *own pace*', 'amk-platform' ),
							'text'    => __( 'Video lessons you can watch any time. Free courses are open to every account; enrolled students unlock the full library.', 'amk-platform' ),
							'style'   => 'navy',
							'side'    => 'plan',
						),
					),
					array( 'amk-course-library', array() ),
					array( 'amk-feature-band', array() ),
					$footer,
				),
			),
			'resources'    => array(
				__( 'Resources', 'amk-platform' ),
				'resources',
				array(
					$header,
					array(
						'amk-page-hero',
						array(
							'crumb'   => __( 'Resources', 'amk-platform' ),
							'eyebrow' => __( 'Resources shop', 'amk-platform' ),
							'title'   => __( 'Downloadable *learning materials*', 'amk-platform' ),
							'text'    => __( 'Free resources for everyone. Premium resources can be bought by anyone, so you don\'t need to be one of my students.', 'amk-platform' ),
							'side'    => 'search',
						),
					),
					array( 'amk-resources', array( 'mode' => 'full', 'count' => 8 ) ),
					array(
						'amk-feature-band',
						array(
							'colour' => 'navy',
							'btn'    => '',
							'items'  => array(
								array( 'title' => __( 'Instant download', 'amk-platform' ), 'text' => __( 'Get your files straight after checkout, and by email.', 'amk-platform' ) ),
								array( 'title' => __( 'Secure checkout', 'amk-platform' ), 'text' => __( 'Card, Apple Pay, Google Pay, PayPal or Klarna.', 'amk-platform' ) ),
								array( 'title' => __( 'Examiner-written', 'amk-platform' ), 'text' => __( 'Every resource is made by an AQA examiner.', 'amk-platform' ) ),
							),
						),
					),
					$footer,
				),
			),
			'testimonials' => array(
				__( 'Testimonials', 'amk-platform' ),
				'testimonials',
				array(
					$header,
					array(
						'amk-page-hero',
						array(
							'crumb'   => __( 'Testimonials', 'amk-platform' ),
							'eyebrow' => __( 'Testimonials', 'amk-platform' ),
							'title'   => __( 'What parents & *students say*', 'amk-platform' ),
							'text'    => __( 'Real feedback from families who have joined AMK English Tutoring classes.', 'amk-platform' ),
							'align'   => 'center',
						),
					),
					array( 'amk-featured-testimonial', array() ),
					array( 'amk-testimonials-grid', array() ),
					array( 'amk-review', array() ),
					$footer,
				),
			),
			'contact'      => array(
				__( 'Contact', 'amk-platform' ),
				'contact',
				array(
					$header,
					array(
						'amk-page-hero',
						array(
							'crumb'   => __( 'Contact', 'amk-platform' ),
							'eyebrow' => __( 'Get in touch', 'amk-platform' ),
							'title'   => __( 'Let\'s talk about your *child\'s English*', 'amk-platform' ),
							'text'    => __( 'Ask a question, request a place, or book a free 15-minute discovery call. I\'ll reply personally.', 'amk-platform' ),
							'style'   => 'navy',
							'overlap' => 'yes',
						),
					),
					array( 'amk-enquiry', array() ),
					array( 'amk-help-tabs', array() ),
					$footer,
				),
			),
			'login'        => array(
				__( 'Log in', 'amk-platform' ),
				'login',
				array( array( 'amk-auth', array() ) ),
			),
			'dashboard'    => array(
				__( 'My dashboard', 'amk-platform' ),
				'dashboard',
				array( array( 'amk-dashboard', array() ) ),
			),
			'privacy'      => array(
				__( 'Privacy Policy', 'amk-platform' ),
				'privacy-policy',
				array( $header, array( 'amk-legal', array( 'preset' => 'privacy' ) ), $footer ),
			),
			'cookies'      => array(
				__( 'Cookie Policy', 'amk-platform' ),
				'cookie-policy',
				array( $header, array( 'amk-legal', array( 'preset' => 'cookies', 'register' => 'yes' ) ), $footer ),
			),
			'terms'        => array(
				__( 'Terms & Conditions', 'amk-platform' ),
				'terms-and-conditions',
				array( $header, array( 'amk-legal', array( 'preset' => 'terms' ) ), $footer ),
			),
		);
	}

	/**
	 * Use flexbox containers (Elementor's default for new sites) or classic sections?
	 *
	 * @return bool
	 */
	public static function use_containers() {
		if ( ! class_exists( '\Elementor\Plugin' ) || empty( \Elementor\Plugin::$instance->experiments ) ) {
			return false;
		}
		return (bool) \Elementor\Plugin::$instance->experiments->is_feature_active( 'container' );
	}

	/**
	 * Random Elementor element id.
	 *
	 * @return string
	 */
	private static function eid() {
		return substr( md5( wp_generate_uuid4() ), 0, 7 );
	}

	/**
	 * Add Elementor ids to repeater rows.
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	private static function with_ids( $settings ) {
		foreach ( $settings as $k => $v ) {
			if ( is_array( $v ) && isset( $v[0] ) && is_array( $v[0] ) ) {
				foreach ( $v as $i => $row ) {
					if ( empty( $row['_id'] ) ) {
						$settings[ $k ][ $i ]['_id'] = self::eid();
					}
				}
			}
		}
		return $settings;
	}

	/**
	 * Elementor data for a list of widgets (one section per widget, full width, no gaps).
	 *
	 * @param array     $widgets    [ [type, settings], … ].
	 * @param bool|null $containers Force containers (true) / sections (false).
	 * @return array
	 */
	public static function elementor_data( $widgets, $containers = null ) {
		$containers = null === $containers ? self::use_containers() : $containers;
		$zero       = array( 'unit' => 'px', 'top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0', 'isLinked' => true );
		$out        = array();
		foreach ( $widgets as $w ) {
			$widget = array(
				'id'         => self::eid(),
				'elType'     => 'widget',
				'widgetType' => $w[0],
				'settings'   => self::with_ids( $w[1] ),
				'elements'   => array(),
			);
			if ( $containers ) {
				$out[] = array(
					'id'       => self::eid(),
					'elType'   => 'container',
					'settings' => array(
						'content_width' => 'full',
						'flex_gap'      => array( 'size' => 0, 'column' => '0', 'row' => '0', 'unit' => 'px', 'isLinked' => true ),
						'padding'       => $zero,
					),
					'elements' => array( $widget ),
					'isInner'  => false,
				);
			} else {
				$out[] = array(
					'id'       => self::eid(),
					'elType'   => 'section',
					'settings' => array(
						'layout'  => 'full_width',
						'gap'     => 'no',
						'padding' => $zero,
					),
					'elements' => array(
						array(
							'id'       => self::eid(),
							'elType'   => 'column',
							'settings' => array( '_column_size' => 100, '_inline_size' => null ),
							'elements' => array( $widget ),
							'isInner'  => false,
						),
					),
					'isInner'  => false,
				);
			}
		}
		return $out;
	}

	/**
	 * Save Elementor data on a page.
	 *
	 * @param int   $id   Page.
	 * @param array $data Data.
	 */
	public static function save_elementor( $id, $data ) {
		update_post_meta( $id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $id, '_elementor_template_type', 'wp-page' );
		update_post_meta( $id, '_elementor_version', defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '3.18.0' );
		update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
		update_post_meta( $id, '_wp_page_template', 'elementor_canvas' );
		delete_post_meta( $id, '_elementor_css' );
		delete_post_meta( $id, '_elementor_element_cache' );
	}

	/**
	 * Create the pages.
	 */
	private static function step_pages() {
		$pages   = (array) get_option( 'amk_pages', array() );
		$created = array();
		foreach ( self::page_defs() as $key => $def ) {
			$id = isset( $pages[ $key ] ) ? (int) $pages[ $key ] : 0;
			if ( $id && get_post( $id ) && 'trash' !== get_post_status( $id ) ) {
				continue;
			}
			$id       = 0;
			$existing = get_page_by_path( $def[1] );
			if ( $existing && 'trash' !== $existing->post_status ) {
				$ours        = get_post_meta( $existing->ID, '_amk_page', true );
				$wp_privacy  = 'privacy' === $key && (int) get_option( 'wp_page_for_privacy_policy' ) === (int) $existing->ID && 'draft' === $existing->post_status;
				$wp_sample   = 'sample-page' === $existing->post_name;
				if ( $ours || $wp_privacy || ( ! $wp_sample && '' === trim( $existing->post_content ) ) ) {
					$id = (int) $existing->ID;
					wp_update_post(
						array(
							'ID'           => $id,
							'post_title'   => $def[0],
							'post_status'  => 'publish',
							'post_content' => '',
						)
					);
				}
			}
			if ( ! $id ) {
				$id = wp_insert_post(
					array(
						'post_type'      => 'page',
						'post_status'    => 'publish',
						'post_title'     => $def[0],
						'post_name'      => $def[1],
						'comment_status' => 'closed',
						'ping_status'    => 'closed',
					),
					true
				);
				if ( is_wp_error( $id ) ) {
					self::log( sprintf( /* translators: %s page */ __( 'Page "%s" could not be created.', 'amk-platform' ), $def[0] ), 'warn' );
					continue;
				}
			}
			update_post_meta( $id, '_amk_page', $key );
			self::save_elementor( $id, self::elementor_data( $def[2] ) );
			$pages[ $key ] = (int) $id;
			$created[]     = $def[0];
		}
		update_option( 'amk_pages', $pages );

		// Front page, privacy page, WooCommerce terms page.
		if ( ! empty( $pages['home'] ) && ( 'page' !== get_option( 'show_on_front' ) || ! get_option( 'page_on_front' ) || ! get_post( (int) get_option( 'page_on_front' ) ) ) ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', (int) $pages['home'] );
		}
		if ( ! empty( $pages['privacy'] ) ) {
			update_option( 'wp_page_for_privacy_policy', (int) $pages['privacy'] );
		}
		if ( ! empty( $pages['terms'] ) && ! get_option( 'woocommerce_terms_page_id' ) ) {
			update_option( 'woocommerce_terms_page_id', (int) $pages['terms'] );
		}
		// Hide the default "Sample Page" and "Hello world!" from a fresh install.
		$sample = get_page_by_path( 'sample-page' );
		if ( $sample && 'publish' === $sample->post_status && ! get_option( 'amk_setup_sample_hidden' ) ) {
			wp_update_post( array( 'ID' => $sample->ID, 'post_status' => 'draft' ) );
		}
		$hello = get_posts( array( 'name' => 'hello-world', 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 1 ) );
		if ( $hello && ! get_option( 'amk_setup_sample_hidden' ) ) {
			wp_update_post( array( 'ID' => $hello[0]->ID, 'post_status' => 'draft' ) );
		}
		update_option( 'amk_setup_sample_hidden', 1 );

		if ( $created ) {
			/* translators: %s list of pages */
			self::log( sprintf( __( 'Pages built with Elementor: %s.', 'amk-platform' ), implode( ', ', $created ) ) );
		} else {
			self::log( __( 'All pages already exist — left as they are.', 'amk-platform' ), 'skip' );
		}
	}

	/**
	 * Menus.
	 */
	private static function step_menus() {
		$pages     = (array) get_option( 'amk_pages', array() );
		$locations = (array) get_theme_mod( 'nav_menu_locations', array() );
		$menus     = array(
			'amk_header'   => array( __( 'AMK header menu', 'amk-platform' ), array( 'home', 'about', 'classes', 'courses', 'resources', 'testimonials', 'contact' ) ),
			'amk_footer_1' => array( __( 'AMK footer — Explore', 'amk-platform' ), array( 'about', 'classes', 'resources', 'testimonials' ) ),
			'amk_footer_2' => array(
				__( 'AMK footer — Students', 'amk-platform' ),
				array(
					array( __( 'Log in', 'amk-platform' ), amk_page_url( 'login' ) ),
					array( __( 'Create free account', 'amk-platform' ), amk_page_url( 'login', '', array( 'tab' => 'signup' ) ) ),
					'dashboard',
					array( __( 'FAQs & Terms', 'amk-platform' ), amk_page_url( 'contact', 'help' ) ),
					'privacy',
				),
			),
		);
		$labels    = array(
			'home'         => __( 'Home', 'amk-platform' ),
			'about'        => __( 'About', 'amk-platform' ),
			'classes'      => __( 'Classes & timetable', 'amk-platform' ),
			'courses'      => __( 'Courses', 'amk-platform' ),
			'resources'    => __( 'Resources', 'amk-platform' ),
			'testimonials' => __( 'Testimonials', 'amk-platform' ),
			'contact'      => __( 'Contact', 'amk-platform' ),
			'dashboard'    => __( 'My dashboard', 'amk-platform' ),
			'privacy'      => __( 'Privacy policy', 'amk-platform' ),
		);
		$labels['classes'] = __( 'Classes', 'amk-platform' );
		$made = 0;
		foreach ( $menus as $loc => $m ) {
			if ( ! empty( $locations[ $loc ] ) && wp_get_nav_menu_object( $locations[ $loc ] ) ) {
				continue;
			}
			$obj     = wp_get_nav_menu_object( $m[0] );
			$menu_id = $obj ? (int) $obj->term_id : wp_create_nav_menu( $m[0] );
			if ( is_wp_error( $menu_id ) ) {
				continue;
			}
			if ( ! $obj ) {
				$pos = 0;
				foreach ( $m[1] as $item ) {
					++$pos;
					if ( is_array( $item ) ) {
						wp_update_nav_menu_item(
							$menu_id,
							0,
							array(
								'menu-item-title'    => $item[0],
								'menu-item-url'      => $item[1],
								'menu-item-type'     => 'custom',
								'menu-item-status'   => 'publish',
								'menu-item-position' => $pos,
							)
						);
					} elseif ( ! empty( $pages[ $item ] ) ) {
						$label = ( 'amk_footer_1' === $loc && 'classes' === $item ) ? __( 'Classes & timetable', 'amk-platform' ) : $labels[ $item ];
						wp_update_nav_menu_item(
							$menu_id,
							0,
							array(
								'menu-item-title'     => $label,
								'menu-item-object'    => 'page',
								'menu-item-object-id' => (int) $pages[ $item ],
								'menu-item-type'      => 'post_type',
								'menu-item-status'    => 'publish',
								'menu-item-position'  => $pos,
							)
						);
					}
				}
			}
			$locations[ $loc ] = $menu_id;
			++$made;
		}
		set_theme_mod( 'nav_menu_locations', $locations );
		self::log( $made ? __( 'Menus created: header, footer "Explore" and footer "Students" (Appearance → Menus).', 'amk-platform' ) : __( 'Menus already set — left as they are.', 'amk-platform' ), $made ? 'ok' : 'skip' );
	}

	/**
	 * Elementor options that keep the AMK look intact.
	 */
	private static function step_elementor() {
		if ( ! get_option( 'amk_setup_elementor_done' ) ) {
			update_option( 'elementor_disable_color_schemes', 'yes' );
			update_option( 'elementor_disable_typography_schemes', 'yes' );
			update_option( 'elementor_onboarded', 1 );
			update_option( 'amk_setup_elementor_done', 1 );
		}
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
		self::log( __( 'Elementor: default colours and fonts switched off so the AMK design shows as intended; CSS refreshed.', 'amk-platform' ) );
	}

	/* ---------------------------------------------------------------------
	 * Sample content
	 * ------------------------------------------------------------------- */

	/**
	 * Ids of sample posts (unedited only unless $all).
	 *
	 * @param bool $all Include edited.
	 * @return int[]
	 */
	public static function sample_ids( $all = false ) {
		$ids = get_posts(
			array(
				'post_type'      => array( 'amk_course', 'amk_lesson', 'amk_class_group', 'amk_masterclass', 'amk_faq', 'amk_testimonial', 'product' ),
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_amk_sample', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => 1, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		if ( $all ) {
			return array_map( 'intval', $ids );
		}
		$out = array();
		foreach ( $ids as $id ) {
			$hash = get_post_meta( $id, '_amk_sample_hash', true );
			if ( ! $hash || self::post_hash( $id ) === $hash ) {
				$out[] = (int) $id;
			}
		}
		return $out;
	}

	/**
	 * Delete samples.
	 */
	public static function handle_delete_samples() {
		if ( ! current_user_can( 'manage_amk_settings' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		check_admin_referer( 'amk_setup_delete_samples', 'amk_nonce' );
		$n = self::delete_samples( ! empty( $_POST['include_edited'] ) );
		wp_safe_redirect( admin_url( 'admin.php?page=amk-setup&deleted=' . $n ) );
		exit;
	}

	/**
	 * Move sample content to the bin.
	 *
	 * @param bool $all Include edited items.
	 * @return int
	 */
	public static function delete_samples( $all = false ) {
		$n = 0;
		foreach ( self::sample_ids( $all ) as $id ) {
			if ( 'amk_masterclass' === get_post_type( $id ) ) {
				$pid = (int) get_post_meta( $id, '_amk_product_id', true );
				if ( $pid ) {
					wp_trash_post( $pid );
				}
			}
			if ( wp_trash_post( $id ) ) {
				++$n;
			}
		}
		return $n;
	}

	/* ---------------------------------------------------------------------
	 * "What's left to do"
	 * ------------------------------------------------------------------- */

	/**
	 * Is Stripe connected and on?
	 *
	 * @return bool
	 */
	public static function stripe_ready() {
		$s = (array) get_option( 'woocommerce_stripe_settings', array() );
		if ( empty( $s['enabled'] ) || 'yes' !== $s['enabled'] ) {
			return false;
		}
		$test = ! empty( $s['testmode'] ) && 'yes' === $s['testmode'];
		return $test ? ( ! empty( $s['test_publishable_key'] ) && ! empty( $s['test_secret_key'] ) ) : ( ! empty( $s['publishable_key'] ) && ! empty( $s['secret_key'] ) );
	}

	/**
	 * Is PayPal connected?
	 *
	 * @return bool
	 */
	public static function paypal_ready() {
		$common = get_option( 'woocommerce-ppcp-data-common', array() );
		if ( is_array( $common ) && ! empty( $common['merchant_connected'] ) ) {
			return true;
		}
		$legacy = get_option( 'woocommerce-ppcp-settings', array() );
		if ( is_array( $legacy ) && ! empty( $legacy['merchant_id'] ) && ! empty( $legacy['client_id'] ) ) {
			return true;
		}
		$wps = (array) get_option( 'woocommerce_wps_paypal_settings', array() );
		return ! empty( $wps['enabled'] ) && 'yes' === $wps['enabled'] && ( ! empty( $wps['client_id'] ) || ! empty( $wps['sandbox_client_id'] ) );
	}

	/**
	 * Default details the owner must confirm.
	 *
	 * @return array
	 */
	public static function placeholder_details() {
		$price = AMK_Subscriptions::price_text();
		return array(
			__( 'Email address', 'amk-platform' )         => amk_setting( 'email' ) . ( preg_match( '/@gmail\.co\.uk$/i', (string) amk_setting( 'email' ) ) ? ' — ' . __( 'please check: Gmail addresses normally end in @gmail.com', 'amk-platform' ) : '' ),
			__( 'Membership', 'amk-platform' )            => 'AMK Student Membership, ' . ( $price ? $price : '£49.00 / month' ) . ', ' . __( 'no sign-up fee', 'amk-platform' ),
			__( 'Lesson length', 'amk-platform' )         => amk_setting( 'session_length' ) . ', ' . __( 'weekly', 'amk-platform' ),
			__( 'Year groups', 'amk-platform' )           => __( 'Year 10 & Year 11', 'amk-platform' ),
			__( 'Term', 'amk-platform' )                  => amk_setting( 'term_name' ) . ' (' . amk_setting( 'term_start' ) . ' – ' . amk_setting( 'term_end' ) . ')',
			__( 'Class groups', 'amk-platform' )          => __( 'Language Y11 Monday 5–6pm (Open) · Literature Y11 Wednesday 5–6pm · Language Y10 Thursday 5–6pm · 10 places each', 'amk-platform' ),
			__( 'Masterclasses', 'amk-platform' )         => __( '90 minutes, £25, 10 places: Sat 17 Jan, 14 Feb and 14 Mar 2027, 10:00–11:30', 'amk-platform' ),
			__( 'Premium resources', 'amk-platform' )     => __( '£4.99 single, £9.99 bundles/guides', 'amk-platform' ),
			__( 'Parent updates', 'amk-platform' )        => __( 'Every half term, plus written feedback on marked work', 'amk-platform' ),
			__( 'Reply time', 'amk-platform' )            => amk_setting( 'reply_time' ),
			__( 'Discovery call', 'amk-platform' )        => __( 'Free, 15 minutes, phone or video', 'amk-platform' ),
			__( 'Class links', 'amk-platform' )           => __( 'Google Meet', 'amk-platform' ),
			__( 'Set texts', 'amk-platform' )             => __( 'Macbeth, A Christmas Carol, An Inspector Calls, Power and Conflict poetry', 'amk-platform' ),
		);
	}

	/**
	 * Checklist items.
	 *
	 * @return array key => [label, done, link, detail, manual]
	 */
	public static function checklist() {
		$ticks             = (array) get_option( 'amk_checklist', array() );
		list( $with, $tot ) = AMK_Admin::video_counts();
		$res_total         = 0;
		$res_ready         = 0;
		if ( class_exists( 'WooCommerce' ) ) {
			foreach ( array_keys( self::resource_defs() ) as $key ) {
				$id = self::find( 'product', $key );
				if ( ! $id ) {
					continue;
				}
				++$res_total;
				$p = wc_get_product( $id );
				if ( $p && 'publish' === $p->get_status() && $p->get_downloads() ) {
					++$res_ready;
				}
			}
		}
		$groups  = AMK_LMS::class_groups();
		$no_link = 0;
		foreach ( $groups as $g ) {
			if ( ! get_post_meta( $g->ID, '_amk_meeting_url', true ) ) {
				++$no_link;
			}
		}
		$smtp = false;
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( array( 'wp-mail-smtp/wp_mail_smtp.php', 'fluent-smtp/fluent-smtp.php', 'post-smtp/postman-smtp.php', 'easy-wp-smtp/easy-wp-smtp.php', 'smtp-mailer/main.php' ) as $plugin ) {
			if ( is_plugin_active( $plugin ) ) {
				$smtp = true;
			}
		}
		$smtp = $smtp || (bool) get_option( 'amk_test_email_ok' );
		$tick = function ( $k ) use ( $ticks ) {
			return ! empty( $ticks[ $k ] );
		};
		$wc   = admin_url( 'admin.php?page=wc-settings&tab=checkout' );
		return array(
			'stripe'   => array( __( 'Connect Stripe (card, Apple Pay, Google Pay, Klarna)', 'amk-platform' ), self::stripe_ready(), $wc . '&section=stripe', __( 'WooCommerce → Settings → Payments → Stripe → Connect. See docs/SETUP-PAYMENTS.md.', 'amk-platform' ), false ),
			'paypal'   => array( __( 'Connect PayPal', 'amk-platform' ), self::paypal_ready(), $wc . '&section=ppcp-gateway', __( 'WooCommerce → Settings → Payments → PayPal → Connect. For the monthly membership also set up "WP Swings PayPal" (see docs/SETUP-PAYMENTS.md).', 'amk-platform' ), false ),
			'details'  => array( __( 'Check placeholder details', 'amk-platform' ), $tick( 'details' ), admin_url( 'admin.php?page=amk-settings' ), '', true ),
			'videos'   => array( sprintf( /* translators: 1: with video, 2: total */ __( 'Add lesson videos — %1$d of %2$d lessons have a video', 'amk-platform' ), $with, $tot ), $tot > 0 && $with === $tot, admin_url( 'admin.php?page=amk-video-links' ), __( 'Paste the Google Drive links in AMK Learning → Video links.', 'amk-platform' ), false ),
			'files'    => array( sprintf( /* translators: 1: ready, 2: total */ __( 'Add resource files — %1$d of %2$d resources published with a file', 'amk-platform' ), $res_ready, $res_total ), $res_total > 0 && $res_ready === $res_total, admin_url( 'edit.php?post_type=product&product_cat=resources' ), __( 'Open each resource, add the PDF under Downloadable files and click Publish (or delete the ones you do not need).', 'amk-platform' ), false ),
			'meet'     => array( sprintf( /* translators: %d groups */ _n( 'Add the Google Meet link to %d class group', 'Add the Google Meet links to %d class groups', max( 1, $no_link ), 'amk-platform' ), $no_link ), count( $groups ) > 0 && 0 === $no_link, admin_url( 'edit.php?post_type=amk_class_group' ), __( 'Only students of that group see the link, shortly before class.', 'amk-platform' ), false ),
			'text'     => array( __( 'Replace the [bracket] reminders on the pages with your own words', 'amk-platform' ), $tick( 'text' ), admin_url( 'edit.php?post_type=page' ), __( 'Your story, the tutor introduction, the badge "[X]+ years" and stat cards stay hidden from visitors until filled in.', 'amk-platform' ), true ),
			'photos'   => array( __( 'Add your own photos (especially a photo of you)', 'amk-platform' ), $tick( 'photos' ), admin_url( 'upload.php' ), __( 'The setup uses stock photos. Replace them in each widget with Elementor.', 'amk-platform' ), true ),
			'legal'    => array( __( 'Have the legal pages checked and approved', 'amk-platform' ), $tick( 'legal' ), admin_url( 'edit.php?post_type=page' ), __( 'Privacy Policy, Cookie Policy and Terms & Conditions are starter text.', 'amk-platform' ), true ),
			'smtp'     => array( __( 'Make sure emails arrive (SMTP)', 'amk-platform' ), $smtp, admin_url( 'admin.php?page=amk-email' ), __( 'Install a free SMTP plugin such as WP Mail SMTP, then send a test email from AMK Settings → Email delivery.', 'amk-platform' ), false ),
			'booking'  => array( __( 'Optional: add a booking link for discovery calls (Calendly, Microsoft Bookings…)', 'amk-platform' ), '' !== (string) amk_setting( 'booking_url' ) || $tick( 'booking' ), admin_url( 'admin.php?page=amk-settings' ), __( 'Without one, the discovery-call buttons open the contact form with the right topic chosen.', 'amk-platform' ), true ),
		);
	}

	/**
	 * Render the checklist.
	 */
	public static function render_checklist() {
		$items = self::checklist();
		$done  = count( array_filter( wp_list_pluck( $items, 1 ) ) );
		/* translators: 1: done, 2: total */
		echo '<div class="amk-callout amk-checklist"><h2>' . esc_html__( 'What\'s left to do', 'amk-platform' ) . ' <span class="amk-count">' . esc_html( sprintf( __( '%1$d of %2$d done', 'amk-platform' ), $done, count( $items ) ) ) . '</span></h2><ul>';
		foreach ( $items as $key => $it ) {
			echo '<li class="' . ( $it[1] ? 'is-done' : '' ) . '"><span class="amk-check" aria-hidden="true">' . ( $it[1] ? '✓' : '' ) . '</span><div><a href="' . esc_url( $it[2] ) . '"><strong>' . esc_html( $it[0] ) . '</strong></a>' . ( $it[1] ? ' <span class="screen-reader-text">' . esc_html__( '(done)', 'amk-platform' ) . '</span>' : '' );
			if ( $it[3] ) {
				echo '<br><span class="description">' . esc_html( $it[3] ) . '</span>';
			}
			if ( 'details' === $key ) {
				echo '<details><summary>' . esc_html__( 'Show the details the setup filled in', 'amk-platform' ) . '</summary><table class="widefat striped"><tbody>';
				foreach ( self::placeholder_details() as $k => $v ) {
					echo '<tr><th>' . esc_html( $k ) . '</th><td>' . esc_html( $v ) . '</td></tr>';
				}
				echo '</tbody></table></details>';
			}
			if ( $it[4] ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="amk-tick-form">';
				wp_nonce_field( 'amk_checklist_tick', 'amk_nonce' );
				echo '<input type="hidden" name="action" value="amk_checklist_tick"><input type="hidden" name="item" value="' . esc_attr( $key ) . '"><input type="hidden" name="done" value="' . ( $it[1] ? '0' : '1' ) . '"><button type="submit" class="button button-small">' . ( $it[1] ? esc_html__( 'Mark as not done', 'amk-platform' ) : esc_html__( 'Mark as done', 'amk-platform' ) ) . '</button></form>';
			}
			echo '</div></li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Manual tick handler.
	 */
	public static function handle_tick() {
		if ( ! current_user_can( 'manage_amk_settings' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		check_admin_referer( 'amk_checklist_tick', 'amk_nonce' );
		$item  = isset( $_POST['item'] ) ? sanitize_key( wp_unslash( $_POST['item'] ) ) : '';
		$ticks = (array) get_option( 'amk_checklist', array() );
		if ( in_array( $item, array( 'details', 'text', 'photos', 'legal', 'booking' ), true ) ) {
			$ticks[ $item ] = ! empty( $_POST['done'] ) ? 1 : 0;
			update_option( 'amk_checklist', $ticks, false );
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'admin.php?page=amk' ) );
		exit;
	}
}
