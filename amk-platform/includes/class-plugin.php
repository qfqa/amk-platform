<?php
/**
 * Plugin bootstrap: starts every module, registers assets and the
 * Elementor widgets.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
final class AMK_Plugin {

	/**
	 * Instance.
	 *
	 * @var AMK_Plugin
	 */
	private static $instance = null;

	/**
	 * Widget classes by file.
	 *
	 * @var array
	 */
	public static $widgets = array(
		'layout'   => array( 'AMK_Widget_Header', 'AMK_Widget_Footer' ),
		'home'     => array( 'AMK_Widget_Hero', 'AMK_Widget_Feature_Strip', 'AMK_Widget_Class_Cards', 'AMK_Widget_Student_Hub', 'AMK_Widget_Tutor_Intro', 'AMK_Widget_Testimonials_Showcase', 'AMK_Widget_Faq_Contact', 'AMK_Widget_Cta_Photo' ),
		'pages'    => array( 'AMK_Widget_Page_Hero', 'AMK_Widget_Story', 'AMK_Widget_Stat_Cards', 'AMK_Widget_Numbered_Cards', 'AMK_Widget_Image_Text', 'AMK_Widget_Cta_Banner', 'AMK_Widget_Feature_Band', 'AMK_Widget_Featured_Testimonial', 'AMK_Widget_Testimonials_Grid' ),
		'classes'  => array( 'AMK_Widget_Class_Details', 'AMK_Widget_Timetable', 'AMK_Widget_Masterclasses', 'AMK_Widget_Booking_Embed' ),
		'learning' => array( 'AMK_Widget_Course_Library', 'AMK_Widget_Lesson_Player', 'AMK_Widget_Dashboard', 'AMK_Widget_Auth' ),
		'shop'     => array( 'AMK_Widget_Resources' ),
		'forms'    => array( 'AMK_Widget_Enquiry', 'AMK_Widget_Review', 'AMK_Widget_Newsletter', 'AMK_Widget_Help_Tabs' ),
		'legal'    => array( 'AMK_Widget_Legal' ),
	);

	/**
	 * Get instance.
	 *
	 * @return AMK_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		// WooCommerce and Elementor load after this plugin (alphabetical order), so start modules later.
		add_action( 'plugins_loaded', array( $this, 'boot' ), 20 );
		add_action( 'init', array( $this, 'textdomain' ), 1 );
	}

	/**
	 * Start all modules.
	 */
	public function boot() {
		AMK_Install::maybe_upgrade();
		AMK_Caps::init();
		AMK_Features::init();
		AMK_Settings::init();
		AMK_Emails::init();
		AMK_Security::init();
		AMK_CPTs::init();
		AMK_Submissions::init();
		AMK_Forms::init();
		AMK_Access::init();
		AMK_Subscriptions::init();
		AMK_LMS::init();
		AMK_Watch::init();
		AMK_Quiz::init();
		AMK_Attendance::init();
		AMK_Announcements::init();
		AMK_Progress::init();
		AMK_Studio::init();
		AMK_Studio_API::init();
		AMK_Studio_People::init();
		AMK_Studio_Classes::init();
		AMK_Studio_Inbox::init();
		AMK_Studio_Shop::init();
		AMK_Studio_Site::init();
		AMK_Studio_Settings::init();
		AMK_Player::init();
		AMK_Auth::init();
		AMK_Folders::init();
		AMK_Woo::init();
		AMK_Layout::init();
		AMK_Hub::init();
		AMK_Account::init();
		AMK_Parent_Hub::init();
		AMK_Checkout::init();
		AMK_Content_Updates::init();
		AMK_Setup::init();
		AMK_Admin::init();
		AMK_Students::init();
		AMK_Legal::init();

		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ), 20 );
		add_action( 'elementor/elements/categories_registered', array( $this, 'category' ) );
		add_action( 'elementor/widgets/register', array( $this, 'widgets' ) );
		add_action( 'elementor/editor/after_enqueue_styles', array( $this, 'editor_styles' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
		do_action( 'amk_loaded' );
	}

	/**
	 * Translations.
	 */
	public function textdomain() {
		load_plugin_textdomain( 'amk-platform', false, dirname( plugin_basename( AMK_FILE ) ) . '/languages' );
	}

	/**
	 * Register (and enqueue) front-end assets.
	 */
	public function assets() {
		$ver  = AMK_VERSION . ( defined( 'WP_DEBUG' ) && WP_DEBUG ? '.' . filemtime( AMK_DIR . 'assets/css/amk.css' ) : '' );
		$deps = array();
		if ( amk_setting_on( 'google_fonts' ) ) {
			wp_register_style( 'amk-fonts', 'https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,500;0,9..144,600;0,9..144,700;1,9..144,500;1,9..144,600&family=Inter:wght@400;500;600;700&display=swap', array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceVersion
			$deps[] = 'amk-fonts';
		}
		wp_register_style( 'amk-front', AMK_URL . 'assets/css/amk.css', $deps, $ver );
		wp_register_script( 'amk-front', AMK_URL . 'assets/js/amk.js', array(), $ver, true );
		wp_localize_script(
			'amk-front',
			'AMK',
			array(
				'ajax' => admin_url( 'admin-ajax.php' ),
				'i18n' => array(
					'sending'   => __( 'Sending…', 'amk-platform' ),
					'error'     => __( 'Sorry, something went wrong. Please try again.', 'amk-platform' ),
					'offline'   => __( 'You seem to be offline. Please check your connection and try again.', 'amk-platform' ),
					'uploading' => __( 'Uploading…', 'amk-platform' ),
					'saving'    => __( 'Saving…', 'amk-platform' ),
					'saved'     => __( 'Saved', 'amk-platform' ),
					'required'  => __( 'Please fill in this field.', 'amk-platform' ),
					'email'     => __( 'Please enter a valid email address.', 'amk-platform' ),
					'pct'       => __( '%d%% complete', 'amk-platform' ),
					'loading'   => __( 'Loading…', 'amk-platform' ),
					'thClose'   => __( 'Close video', 'amk-platform' ),
					'thRotate'  => __( 'Rotate your phone for full screen', 'amk-platform' ),
					'thFull'    => __( 'Full screen', 'amk-platform' ),
					/* translators: %s lesson title */
					'thDialog'  => __( 'Video: %s', 'amk-platform' ),
					/* translators: %s time in the video */
					'wResumed'  => __( 'Carrying on from %s', 'amk-platform' ),
					'wNoSkip'   => __( 'Skipping ahead is switched off for this lesson: watch up to here first.', 'amk-platform' ),
					'wNext'     => __( 'Next lesson →', 'amk-platform' ),
					'wLocked'   => __( 'Complete this lesson to unlock the next one', 'amk-platform' ),
					'wEstimated'    => __( 'Estimated (Drive)', 'amk-platform' ),
					'wEstimatedTip' => __( 'Google Drive\'s player does not tell the website what was played: this is the time the lesson page was open and on screen.', 'amk-platform' ),
					/* translators: %s question numbers */
					'qMissing1'     => __( 'Please answer question %s.', 'amk-platform' ),
					/* translators: %s question numbers */
					'qMissingN'     => __( 'Please answer questions %s.', 'amk-platform' ),
					'qMarking'      => __( 'Checking your answers…', 'amk-platform' ),
					'qRight'        => __( 'Correct', 'amk-platform' ),
					'qWrong'        => __( 'Not quite', 'amk-platform' ),
					/* translators: %d tries left */
					'qLeft1'        => __( '%d try left', 'amk-platform' ),
					/* translators: %d tries left */
					'qLeftN'        => __( '%d tries left', 'amk-platform' ),
				),
			)
		);
		if ( amk_is_editor() && ! amk_setting_on( 'editor_css' ) ) {
			return;
		}
		wp_enqueue_style( 'amk-front' );
		wp_enqueue_script( 'amk-front' );
	}

	/**
	 * Editor panel styles (small).
	 */
	public function editor_styles() {
		wp_add_inline_style( 'elementor-editor', '.elementor-panel .elementor-element .icon .eicon-apps{color:#B7791F}' );
	}

	/**
	 * Elementor category.
	 *
	 * @param \Elementor\Elements_Manager $manager Manager.
	 */
	public function category( $manager ) {
		$manager->add_category(
			'amk-english-tutoring',
			array(
				'title' => __( 'AMK English Tutoring', 'amk-platform' ),
				'icon'  => 'eicon-apps',
			)
		);
	}

	/**
	 * Is Elementor recent enough?
	 *
	 * @return bool
	 */
	public static function elementor_ok() {
		return defined( 'ELEMENTOR_VERSION' ) && version_compare( ELEMENTOR_VERSION, AMK_MIN_ELEMENTOR, '>=' );
	}

	/**
	 * Register widgets (switched-off groups are skipped).
	 *
	 * @param \Elementor\Widgets_Manager $manager Manager.
	 */
	public function widgets( $manager ) {
		if ( ! self::elementor_ok() ) {
			return;
		}
		require_once AMK_DIR . 'includes/widgets/class-widget-base.php';
		foreach ( self::$widgets as $group => $classes ) {
			if ( AMK_Settings::group_disabled( $group ) ) {
				continue;
			}
			require_once AMK_DIR . 'includes/widgets/' . $group . '.php';
			foreach ( $classes as $class ) {
				if ( class_exists( $class ) ) {
					$manager->register( new $class() );
				}
			}
		}
	}

	/**
	 * Admin notices: missing / old plugins, http/https mismatch.
	 */
	public function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! did_action( 'elementor/loaded' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'AMK English Tutoring Platform: please install and activate the free Elementor plugin to edit the website pages.', 'amk-platform' ) . '</p></div>';
		} elseif ( ! self::elementor_ok() ) {
			/* translators: %s version */
			echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( __( 'AMK English Tutoring Platform needs Elementor %s or newer. Please update Elementor.', 'amk-platform' ), AMK_MIN_ELEMENTOR ) ) . '</p></div>';
		}
		if ( ! class_exists( 'WooCommerce' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'AMK English Tutoring Platform: please install and activate WooCommerce for resources, masterclass bookings and the student membership.', 'amk-platform' ) . '</p></div>';
		}
		$home = wp_parse_url( home_url(), PHP_URL_SCHEME );
		$site = wp_parse_url( site_url(), PHP_URL_SCHEME );
		if ( $home !== $site || ( is_ssl() && 'http' === $home ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'AMK: the WordPress Address and Site Address do not both use https (Settings → General). This can break logins, forms and payments — set both to https://.', 'amk-platform' ) . '</p></div>';
		}
	}
}
