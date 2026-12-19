<?php
/**
 * The AMK lesson player.
 *
 * Google Drive videos play in an HTML5 <video> fed by the Google Drive API (with the site's API key),
 * YouTube videos through YouTube's own player API, both inside Plyr (MIT, bundled in assets/vendor/plyr,
 * nothing loaded from a CDN). When the AMK player cannot play a video (Google refuses the request, the
 * file is not a video the browser can play, the request limit is reached, nothing starts within
 * 8 seconds…) amk.js swaps in the provider's own iframe player and reports the reason here; the reasons
 * are listed in AMK → Troubleshooting.
 *
 * The video address (and the API key inside it) is only printed for people who may watch the lesson:
 * AMK_Hub::video_area() checks access before it calls AMK_Player::box().
 *
 * Vimeo (1.1.0) always plays in the AMK player, with Vimeo's own player hidden behind it ("chromeless"):
 * the page holds no Vimeo id or private hash at all. amk.js asks for them with an AJAX call (nonce,
 * rate limit, access check) and only then builds the player. Progress (where the student stopped and
 * which parts were watched) is saved for logged-in students.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Player.
 */
class AMK_Player {

	const PLYR_VERSION = '3.8.5';
	const LOG_OPTION   = 'amk_player_log';
	const LOG_MAX      = 100;
	const CHECK_META   = '_amk_drive_check';
	const CHECK_TTL    = 43200; // 12 hours.
	const API          = 'https://www.googleapis.com/drive/v3/files/';
	const VIMEO_META   = '_amk_vimeo_meta';
	const VIMEO_CHECK  = '_amk_vimeo_check';
	const VIMEO_PROG   = 'amk_vimeo_progress';
	const VIMEO_API    = 'https://api.vimeo.com/';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 25 );
		add_action( 'wp_ajax_amk_player_log', array( __CLASS__, 'ajax_log' ) );
		add_action( 'wp_ajax_nopriv_amk_player_log', array( __CLASS__, 'ajax_log' ) );
		add_action( 'wp_ajax_amk_drive_test', array( __CLASS__, 'ajax_test' ) );
		add_action( 'wp_ajax_amk_drive_check', array( __CLASS__, 'ajax_check' ) );
		add_action( 'admin_post_amk_player_log_clear', array( __CLASS__, 'clear_log' ) );
		add_action( 'wp_ajax_amk_vimeo_source', array( __CLASS__, 'ajax_vimeo_source' ) );
		add_action( 'wp_ajax_nopriv_amk_vimeo_source', array( __CLASS__, 'ajax_vimeo_source' ) );
		add_action( 'wp_ajax_amk_vimeo_progress', array( __CLASS__, 'ajax_vimeo_progress' ) );
		add_action( 'wp_ajax_amk_vimeo_test', array( __CLASS__, 'ajax_vimeo_test' ) );
	}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------- */

	/**
	 * The saved Google Drive API key.
	 *
	 * @return string
	 */
	public static function key() {
		return trim( (string) amk_setting( 'drive_api_key' ) );
	}

	/**
	 * Is the AMK player switched on (AMK Settings → Video)?
	 *
	 * @return bool
	 */
	public static function enabled() {
		return 'off' !== amk_setting( 'custom_player', 'on' );
	}

	/**
	 * Which player a lesson gets: 'drive', 'youtube' or 'vimeo' (the AMK player) or '' (the provider's iframe).
	 * Uses only saved information: no request to Google while a page is built. Vimeo always gets the AMK
	 * player (whatever the "AMK video player" setting says), so its id never appears in the page.
	 *
	 * @param int    $lesson   Lesson.
	 * @param string $provider Provider.
	 * @return string
	 */
	public static function mode( $lesson, $provider = '' ) {
		$provider = $provider ? $provider : AMK_Video::provider( $lesson );
		if ( ! AMK_Video::has_video( $lesson ) ) {
			return '';
		}
		if ( 'vimeo' === $provider ) {
			return 'vimeo';
		}
		if ( ! self::enabled() ) {
			return '';
		}
		if ( 'youtube' === $provider ) {
			return 'youtube';
		}
		if ( 'drive' !== $provider || '' === self::key() ) {
			return '';
		}
		// A recent check that found a lasting problem with this file or key: go straight to Drive's player.
		$check = self::cached_check( $lesson );
		if ( $check && 'fallback' === $check['status'] && ! in_array( $check['code'], self::transient_codes(), true ) ) {
			return '';
		}
		return 'drive';
	}

	/**
	 * Problems that may be gone on the next try (the AMK player is still tried).
	 *
	 * @return array
	 */
	public static function transient_codes() {
		return array( 'network', 'quota', 'quota_file', 'google_error' );
	}

	/* ---------------------------------------------------------------------
	 * Addresses
	 * ------------------------------------------------------------------- */

	/**
	 * The Drive file id and resource key of a lesson.
	 *
	 * @param int $lesson Lesson.
	 * @return array id, rkey
	 */
	public static function drive_file( $lesson ) {
		return array(
			'id'   => (string) get_post_meta( $lesson, '_amk_video', true ),
			'rkey' => (string) get_post_meta( $lesson, '_amk_video_rkey', true ),
		);
	}

	/**
	 * The video address for the <video> element. Callers MUST check access first.
	 *
	 * @param int    $lesson Lesson.
	 * @param string $key    API key (default: the saved key).
	 * @return string
	 */
	public static function media_url( $lesson, $key = null ) {
		$f   = self::drive_file( $lesson );
		$key = null === $key ? self::key() : $key;
		if ( '' === $f['id'] || '' === $key ) {
			return '';
		}
		$url = self::API . rawurlencode( $f['id'] ) . '?alt=media&key=' . rawurlencode( $key ) . '&supportsAllDrives=true';
		if ( $f['rkey'] ) {
			$url .= '&resourceKey=' . rawurlencode( $f['rkey'] );
		}
		return $url;
	}

	/**
	 * Drive's own thumbnail of the video (used as the poster).
	 *
	 * @param int $lesson Lesson.
	 * @return string
	 */
	public static function poster_url( $lesson ) {
		$f = self::drive_file( $lesson );
		if ( '' === $f['id'] ) {
			return '';
		}
		return 'https://drive.google.com/thumbnail?id=' . rawurlencode( $f['id'] ) . '&sz=w1280' . ( $f['rkey'] ? '&resourcekey=' . rawurlencode( $f['rkey'] ) : '' );
	}

	/* ---------------------------------------------------------------------
	 * Front end
	 * ------------------------------------------------------------------- */

	/**
	 * Whether Drive lessons use the mobile theatre (setting "Mobile theatre mode for Drive", default on).
	 *
	 * @return bool
	 */
	public static function theatre() {
		return 'off' !== amk_setting( 'drive_theatre', 'on' );
	}

	/**
	 * The theatre poster for a Drive lesson: a picture with a play button. It is a button, not a link, and
	 * stays hidden until amk.js decides that this screen gets the theatre (a touch screen up to 1024 px wide),
	 * so computers and browsers without JavaScript keep the Drive player on the page. The picture's address
	 * is only given to it by amk.js, so a computer never downloads it. Google refuses thumbnail requests
	 * that name another website as the referrer, so none is sent.
	 *
	 * @param int $lesson Lesson.
	 * @param int $course Course (for the fallback picture).
	 * @return string HTML
	 */
	public static function poster( $lesson, $course = 0 ) {
		$course = $course ? (int) $course : (int) AMK_LMS::course_of( $lesson );
		$title  = get_the_title( $lesson );
		$dur    = trim( (string) get_post_meta( $lesson, '_amk_duration', true ) );
		$dur    = '' !== $dur && ! amk_has_placeholder( $dur ) ? $dur : '';
		/* translators: %s lesson title */
		$label = sprintf( __( 'Play video: %s', 'amk-platform' ), $title );
		$html  = '<button type="button" class="amk-theatre-poster" data-amk-theatre data-amk-title="' . esc_attr( $title ) . '" aria-label="' . esc_attr( $label ) . '" hidden>';
		$html .= '<img class="amk-theatre-poster__img skip-lazy no-lazyload" data-amk-src="' . esc_url( self::poster_url( $lesson ) ) . '" data-amk-alt-src="' . esc_url( AMK_Hub::course_img_url( $course ? $course : $lesson ) ) . '" alt="" decoding="async" referrerpolicy="no-referrer" data-no-lazy="1" data-skip-lazy="1">';
		$html .= '<span class="amk-theatre-poster__shade" aria-hidden="true"></span>';
		$html .= '<span class="amk-theatre-poster__play" aria-hidden="true"><svg viewBox="0 0 24 24" width="34" height="34" focusable="false"><path d="M8 5.14v13.72a1 1 0 0 0 1.52.85l10.6-6.86a1 1 0 0 0 0-1.7L9.52 4.29A1 1 0 0 0 8 5.14z" fill="currentColor"/></svg></span>';
		$html .= '<span class="amk-theatre-poster__label"><strong>' . esc_html__( 'Tap to watch', 'amk-platform' ) . '</strong>' . ( '' !== $dur ? '<span class="amk-theatre-poster__dur">' . esc_html( $dur ) . '</span>' : '' ) . '</span>';
		return $html . '</button>';
	}

	/**
	 * Register Plyr; load it on lesson pages when the AMK player is on.
	 */
	public static function assets() {
		self::register();
		if ( self::enabled() && is_singular( 'amk_lesson' ) ) {
			self::enqueue();
		}
	}

	/**
	 * Register the bundled Plyr files (once).
	 */
	private static function register() {
		if ( wp_script_is( 'amk-plyr', 'registered' ) ) {
			return;
		}
		$base = AMK_URL . 'assets/vendor/plyr/';
		wp_register_style( 'amk-plyr', $base . 'plyr.css', array(), self::PLYR_VERSION );
		wp_register_script( 'amk-plyr', $base . 'plyr.min.js', array(), self::PLYR_VERSION, true );
	}

	/**
	 * Load Plyr and its settings (also called late, from the player itself, for pages built elsewhere).
	 */
	public static function enqueue() {
		self::register();
		wp_enqueue_style( 'amk-plyr' );
		wp_enqueue_script( 'amk-plyr' );
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		$cfg  = array(
			'icons' => AMK_URL . 'assets/vendor/plyr/plyr.svg',
			'blank' => AMK_URL . 'assets/vendor/plyr/blank.mp4',
			'wait'  => 8000,
			'i18n'  => array(
				'play'            => __( 'Play', 'amk-platform' ),
				'pause'           => __( 'Pause', 'amk-platform' ),
				'played'          => __( 'Played', 'amk-platform' ),
				'buffered'        => __( 'Loaded', 'amk-platform' ),
				'currentTime'     => __( 'Current time', 'amk-platform' ),
				'duration'        => __( 'Length', 'amk-platform' ),
				'volume'          => __( 'Volume', 'amk-platform' ),
				'mute'            => __( 'Mute', 'amk-platform' ),
				'unmute'          => __( 'Unmute', 'amk-platform' ),
				'enterFullscreen' => __( 'Full screen', 'amk-platform' ),
				'exitFullscreen'  => __( 'Exit full screen', 'amk-platform' ),
				'settings'        => __( 'Settings', 'amk-platform' ),
				'menuBack'        => __( 'Back', 'amk-platform' ),
				'speed'           => __( 'Speed', 'amk-platform' ),
				'normal'          => __( 'Normal', 'amk-platform' ),
				'seek'            => __( 'Seek', 'amk-platform' ),
				/* translators: Plyr placeholders, keep {currentTime} and {duration} */
				'seekLabel'       => __( '{currentTime} of {duration}', 'amk-platform' ),
				/* translators: Plyr placeholder, keep {title} */
				'frameTitle'      => __( 'Player for {title}', 'amk-platform' ),
				/* translators: Plyr placeholder, keep {seektime} */
				'rewind'          => __( 'Back {seektime} seconds', 'amk-platform' ),
				/* translators: Plyr placeholder, keep {seektime} */
				'fastForward'     => __( 'Forward {seektime} seconds', 'amk-platform' ),
				'captions'        => __( 'Captions', 'amk-platform' ),
				'enableCaptions'  => __( 'Captions on', 'amk-platform' ),
				'disableCaptions' => __( 'Captions off', 'amk-platform' ),
				'disabled'        => __( 'Off', 'amk-platform' ),
				'enabled'         => __( 'On', 'amk-platform' ),
			),
			'vm'    => array(
				'loading' => __( 'Loading the video…', 'amk-platform' ),
				'error'   => __( 'Sorry, this video cannot play right now. Please refresh the page, or try again later.', 'amk-platform' ),
				'privacy' => __( 'This video cannot play on this website because of its Vimeo privacy settings. Please let us know.', 'amk-platform' ),
				'access'  => __( 'Please refresh the page (or log in again) to watch this video.', 'amk-platform' ),
				'nudge'   => __( 'You have watched most of this lesson. Mark it complete when you are ready.', 'amk-platform' ),
				/* translators: %s time, e.g. 3:25 */
				'resumed' => __( 'Carrying on from %s', 'amk-platform' ),
			),
		);
		wp_add_inline_script( 'amk-front', 'window.AMK_PLAYER=' . wp_json_encode( $cfg ) . ';', 'before' );
	}

	/**
	 * The whole player box for a lesson. Callers MUST check access first.
	 *
	 * @param int $lesson Lesson.
	 * @param int $course Course (optional; for the theatre poster's fallback picture).
	 * @return string
	 */
	public static function box( $lesson, $course = 0 ) {
		$provider = AMK_Video::provider( $lesson );
		if ( 'vimeo' === $provider ) {
			return self::vimeo_box( $lesson );
		}
		$src      = AMK_Video::embed_url( $lesson );
		$shield   = 'drive' === $provider ? (string) amk_setting( 'drive_popout' ) : 'off';
		$shield   = in_array( $shield, array( 'desktop', 'all', 'off' ), true ) ? $shield : 'desktop';
		$mode     = self::mode( $lesson, $provider );
		$title    = get_the_title( $lesson );
		// The sizing is also written on the elements themselves, so a theme or a speed plugin that removes,
		// delays or overrides "unused" CSS cannot shrink the video to the browser's 300 × 150 default.
		$box  = 'position:relative;display:block;width:100%;height:auto;aspect-ratio:16/9;overflow:hidden;background:#000';
		$fill = 'position:absolute;inset:0;top:0;left:0;width:100%;height:100%;border:0;margin:0;padding:0';
		// The lesson's main player is never lazy-loaded: these attributes and classes tell LiteSpeed Cache,
		// WP Rocket, Jetpack, Autoptimize and hosting optimisers to leave it alone.
		$attrs = ' class="amk-player__frame skip-lazy no-lazyload" title="' . esc_attr( $title ) . '" allow="autoplay; fullscreen; picture-in-picture; encrypted-media" allowfullscreen referrerpolicy="strict-origin-when-cross-origin" data-no-lazy="1" data-skip-lazy="1" style="' . $fill . '"';
		$class = 'amk-player amk-player--' . $provider . ( 'off' !== $shield ? ' amk-player--shield-' . $shield : '' );
		// Covers only Drive's pop-out button (top right, 56 × 56 px), fully transparent. Hidden by the
		// stylesheet where it is not wanted; if the stylesheet is missing it stays hidden.
		$cover = 'off' !== $shield ? '<span class="amk-player__shield" aria-hidden="true" style="display:none"></span>' : '';
		if ( 'drive' === $provider ) {
			// Drive builds its player at the size its frame has when it loads, and does not always build it
			// again. So the address is only given to the frame by amk.js once the box has its real width.
			$frame = '<iframe data-src="' . esc_url( $src ) . '"' . $attrs . ' data-amk-frame></iframe>';
		} else {
			$frame = '<iframe src="' . esc_url( $src ) . '"' . $attrs . '></iframe>';
		}
		$noscript = '<noscript><iframe src="' . esc_url( $src ) . '"' . $attrs . '></iframe></noscript>';
		// Mobile theatre (1.0.8): on phones and tablets amk.js shows this poster instead of the Drive frame.
		$poster = 'drive' === $provider && self::theatre() ? self::poster( $lesson, $course ) : '';

		if ( '' === $mode ) {
			return '<div class="' . esc_attr( $class ) . '" data-amk-player data-amk-title="' . esc_attr( $title ) . '" style="' . $box . '">' . $frame . ( 'drive' === $provider ? $noscript : '' ) . $cover . $poster . '</div>';
		}

		self::enqueue();
		$html = '<div class="' . esc_attr( $class . ' amk-player--custom' ) . '" data-amk-player data-amk-custom="' . esc_attr( $mode ) . '" data-amk-lesson="' . (int) $lesson . '" data-amk-nonce="' . esc_attr( wp_create_nonce( 'amk_player' ) ) . '" data-amk-title="' . esc_attr( $title ) . '" style="' . $box . '">';
		if ( 'drive' === $mode ) {
			$html .= '<video class="amk-player__video" src="' . esc_url( self::media_url( $lesson ) ) . '" poster="' . esc_url( self::poster_url( $lesson ) ) . '" preload="metadata" playsinline webkit-playsinline controls controlslist="nodownload" title="' . esc_attr( $title ) . '" style="position:absolute;inset:0;top:0;left:0;width:100%;height:100%;background:#000"></video>';
		} else {
			$html .= '<div class="amk-player__yt" data-plyr-provider="youtube" data-plyr-embed-id="' . esc_attr( (string) get_post_meta( $lesson, '_amk_video', true ) ) . '" style="position:absolute;inset:0;top:0;left:0;width:100%;height:100%"></div>';
		}
		// The provider's own player, put in place by amk.js if the AMK player cannot play the video.
		$html .= '<template data-amk-fallback>' . $frame . $cover . $poster . '</template>';
		$html .= $noscript . '</div>';
		return $html;
	}

	/* ---------------------------------------------------------------------
	 * Vimeo (1.1.0)
	 * ------------------------------------------------------------------- */

	/**
	 * The Vimeo player box. Holds no Vimeo id, hash or address: amk.js asks for them (ajax_vimeo_source),
	 * which checks access again. Callers MUST check access first.
	 *
	 * @param int $lesson Lesson.
	 * @return string
	 */
	public static function vimeo_box( $lesson ) {
		self::enqueue();
		$title = get_the_title( $lesson );
		$box   = 'position:relative;display:block;width:100%;height:auto;aspect-ratio:16/9;overflow:hidden;background:#0E2240';
		$html  = '<div class="amk-player amk-player--vimeo amk-player--custom" data-amk-player data-amk-custom="vimeo" data-amk-lesson="' . (int) $lesson . '" data-amk-nonce="' . esc_attr( wp_create_nonce( 'amk_player' ) ) . '" data-amk-title="' . esc_attr( $title ) . '" style="' . $box . '">';
		$html .= '<div class="amk-player__vm" style="position:absolute;inset:0;top:0;left:0;width:100%;height:100%"></div>';
		$html .= '<div class="amk-player__loading" data-amk-vm-loading><span class="amk-player__spinner" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html__( 'Loading the video…', 'amk-platform' ) . '</span></div>';
		$html .= '<div class="amk-player__msg" data-amk-vm-msg role="alert" hidden></div>';
		$html .= '<noscript><div class="amk-player__msg">' . esc_html__( 'Please turn on JavaScript in your browser to watch this video.', 'amk-platform' ) . '</div></noscript>';
		return $html . '</div>';
	}

	/**
	 * Is this a lesson with a Vimeo video? (Shared by the AJAX calls.)
	 *
	 * @param int $lesson Lesson.
	 * @return bool
	 */
	private static function vimeo_lesson_ok( $lesson ) {
		return $lesson && 'amk_lesson' === get_post_type( $lesson ) && 'vimeo' === AMK_Video::provider( $lesson ) && AMK_Video::has_video( $lesson );
	}

	/**
	 * AJAX: the Vimeo id and hash for the player, only for visitors who may watch the lesson (the same
	 * access rule as the lesson page: guests only for lessons open to everyone). Also returns the poster
	 * picture and, for logged-in students, where they stopped and what they have watched.
	 */
	public static function ajax_vimeo_source() {
		nocache_headers();
		if ( ! check_ajax_referer( 'amk_player', 'nonce', false ) ) {
			wp_send_json_error( array( 'code' => 'nonce' ), 403 );
		}
		$uid = get_current_user_id();
		if ( ! AMK_Security::rate_ok( 'vimeo_source', $uid ? 240 : 120, HOUR_IN_SECONDS, (string) $uid ) ) {
			wp_send_json_error( array( 'code' => 'rate' ), 429 );
		}
		$lesson = isset( $_POST['lesson'] ) ? absint( $_POST['lesson'] ) : 0;
		if ( ! self::vimeo_lesson_ok( $lesson ) ) {
			wp_send_json_error( array( 'code' => 'invalid' ), 400 );
		}
		if ( ! amk_user_has_access( $uid, $lesson ) || AMK_Watch::blocked_by( $uid, $lesson ) ) {
			wp_send_json_error( array( 'code' => 'access' ), 403 );
		}
		$v = AMK_Video::vimeo_parts( $lesson );
		if ( '' === $v['id'] ) {
			wp_send_json_error( array( 'code' => 'invalid' ), 400 );
		}
		$meta = self::vimeo_meta( $lesson );
		$prog = $uid ? self::vimeo_progress( $uid, $lesson ) : null;
		wp_send_json_success(
			array(
				'id'      => $v['id'],
				'hash'    => $v['hash'],
				'poster'  => ! empty( $meta['thumb'] ) ? esc_url_raw( $meta['thumb'] ) : '',
				'resume'  => $prog ? (float) $prog['pos'] : 0,
				'watched' => $prog ? substr_count( $prog['seen'], '1' ) : 0,
				'seen'    => $prog ? $prog['seen'] : '',
				'save'    => $uid > 0,
			)
		);
	}

	/**
	 * A student's saved progress on a Vimeo lesson: position (seconds), length, and which hundredths of
	 * the video were played ("seen": 100 characters, 0 or 1).
	 *
	 * @param int $uid    User.
	 * @param int $lesson Lesson.
	 * @return array|null
	 */
	public static function vimeo_progress( $uid, $lesson ) {
		$all = get_user_meta( (int) $uid, self::VIMEO_PROG, true );
		if ( ! is_array( $all ) || empty( $all[ (int) $lesson ] ) || ! is_array( $all[ (int) $lesson ] ) ) {
			return null;
		}
		$p = $all[ (int) $lesson ];
		return array(
			'pos'  => isset( $p['pos'] ) ? (float) $p['pos'] : 0,
			'dur'  => isset( $p['dur'] ) ? (float) $p['dur'] : 0,
			'seen' => self::seen_string( isset( $p['seen'] ) ? $p['seen'] : '' ),
			't'    => isset( $p['t'] ) ? (int) $p['t'] : 0,
		);
	}

	/**
	 * A clean "seen" string: exactly 100 characters, each 0 or 1.
	 *
	 * @param string $seen Raw.
	 * @return string
	 */
	public static function seen_string( $seen ) {
		$seen = preg_replace( '/[^01]/', '', (string) $seen );
		return str_pad( substr( $seen, 0, 100 ), 100, '0' );
	}

	/**
	 * Save a student's progress. The parts played are added to the ones saved before (never removed).
	 *
	 * @param int    $uid    User.
	 * @param int    $lesson Lesson.
	 * @param float  $pos    Position in seconds.
	 * @param float  $dur    Length in seconds.
	 * @param string $seen   Parts played (100 characters, 0/1).
	 * @return array The saved progress.
	 */
	public static function save_vimeo_progress( $uid, $lesson, $pos, $dur, $seen ) {
		$all  = get_user_meta( (int) $uid, self::VIMEO_PROG, true );
		$all  = is_array( $all ) ? $all : array();
		$old  = self::vimeo_progress( $uid, $lesson );
		$seen = self::seen_string( $seen );
		if ( $old ) {
			$merged = '';
			for ( $i = 0; $i < 100; $i++ ) {
				$merged .= ( '1' === $seen[ $i ] || '1' === $old['seen'][ $i ] ) ? '1' : '0';
			}
			$seen = $merged;
		}
		$dur                  = max( 0, min( (float) $dur, 86400 ) );
		$pos                  = max( 0, min( (float) $pos, $dur ? $dur : 86400 ) );
		$all[ (int) $lesson ] = array(
			'pos'  => round( $pos, 1 ),
			'dur'  => round( $dur, 1 ),
			'seen' => $seen,
			't'    => time(),
		);
		// Keep the 300 most recent lessons.
		if ( count( $all ) > 300 ) {
			uasort(
				$all,
				function ( $a, $b ) {
					return ( isset( $b['t'] ) ? (int) $b['t'] : 0 ) - ( isset( $a['t'] ) ? (int) $a['t'] : 0 );
				}
			);
			$all = array_slice( $all, 0, 300, true );
		}
		update_user_meta( (int) $uid, self::VIMEO_PROG, $all );
		return self::vimeo_progress( $uid, $lesson );
	}

	/**
	 * AJAX: save a logged-in student's progress on a Vimeo lesson (nonce, rate limit, access check).
	 */
	public static function ajax_vimeo_progress() {
		if ( ! is_user_logged_in() || ! check_ajax_referer( 'amk_player', 'nonce', false ) ) {
			wp_send_json_error( array( 'code' => 'nonce' ), 403 );
		}
		$uid = get_current_user_id();
		if ( ! AMK_Security::rate_ok( 'vimeo_progress', 600, HOUR_IN_SECONDS, (string) $uid ) ) {
			wp_send_json_error( array( 'code' => 'rate' ), 429 );
		}
		$lesson = isset( $_POST['lesson'] ) ? absint( $_POST['lesson'] ) : 0;
		if ( ! self::vimeo_lesson_ok( $lesson ) ) {
			wp_send_json_error( array( 'code' => 'invalid' ), 400 );
		}
		if ( ! amk_user_has_access( $uid, $lesson ) ) {
			wp_send_json_error( array( 'code' => 'access' ), 403 );
		}
		$pos  = isset( $_POST['pos'] ) ? (float) $_POST['pos'] : 0;
		$dur  = isset( $_POST['dur'] ) ? (float) $_POST['dur'] : 0;
		$seen = isset( $_POST['seen'] ) ? sanitize_text_field( wp_unslash( $_POST['seen'] ) ) : '';
		$p    = self::save_vimeo_progress( $uid, $lesson, $pos, $dur, $seen );
		wp_send_json_success( array( 'watched' => substr_count( $p['seen'], '1' ) ) );
	}

	/**
	 * The saved Vimeo access token (AMK Settings → Video; optional, only used by "Check video").
	 *
	 * @return string
	 */
	public static function vimeo_token() {
		return trim( (string) amk_setting( 'vimeo_token' ) );
	}

	/**
	 * The video's page on vimeo.com (asked for by oEmbed; never shown to students).
	 *
	 * @param array $v id, hash.
	 * @return string
	 */
	private static function vimeo_page( $v ) {
		return 'https://vimeo.com/' . rawurlencode( $v['id'] ) . ( $v['hash'] ? '/' . rawurlencode( $v['hash'] ) : '' );
	}

	/**
	 * Ask Vimeo's public oEmbed service about a lesson's video (no token needed): whether it may play on
	 * this website, its title, length, thumbnail and the owner's account type.
	 *
	 * @param int $lesson Lesson.
	 * @return array code (ok|not_found|domain|network|error), title, thumb, duration, account, time
	 */
	public static function vimeo_oembed( $lesson ) {
		$v   = AMK_Video::vimeo_parts( $lesson );
		$out = array(
			'code'     => 'error',
			'title'    => '',
			'thumb'    => '',
			'duration' => 0,
			'account'  => '',
			'time'     => time(),
		);
		if ( '' === $v['id'] ) {
			$out['code'] = 'not_found';
			return $out;
		}
		$res = wp_remote_get(
			'https://vimeo.com/api/oembed.json?' . http_build_query(
				array(
					'url'   => self::vimeo_page( $v ),
					'width' => 1280,
				),
				'',
				'&',
				PHP_QUERY_RFC3986
			),
			array(
				'timeout'             => 5,
				'redirection'         => 2,
				'limit_response_size' => 131072,
				// For videos that may only be embedded on some websites, Vimeo answers by the Referer.
				'headers'             => array( 'Referer' => home_url( '/' ) ),
			)
		);
		if ( is_wp_error( $res ) ) {
			$out['code'] = 'network';
			return $out;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 404 === $code ) {
			$out['code'] = 'not_found';
			return $out;
		}
		if ( 403 === $code ) {
			$out['code'] = 'domain';
			return $out;
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $body ) ) {
			return $out;
		}
		$thumb           = isset( $body['thumbnail_url'] ) ? esc_url_raw( (string) $body['thumbnail_url'] ) : '';
		$out['code']     = 'ok';
		$out['title']    = isset( $body['title'] ) ? sanitize_text_field( (string) $body['title'] ) : '';
		$out['thumb']    = 0 === strpos( $thumb, 'https://i.vimeocdn.com/' ) ? $thumb : '';
		$out['duration'] = isset( $body['duration'] ) ? (int) $body['duration'] : 0;
		$out['account']  = isset( $body['account_type'] ) ? sanitize_key( (string) $body['account_type'] ) : '';
		return $out;
	}

	/**
	 * oEmbed details of a lesson's video, saved for 7 days (1 hour after a failure).
	 *
	 * @param int  $lesson Lesson.
	 * @param bool $fresh  Ask Vimeo again.
	 * @return array
	 */
	public static function vimeo_meta( $lesson, $fresh = false ) {
		$m = get_post_meta( $lesson, self::VIMEO_META, true );
		if ( ! $fresh && is_array( $m ) && ! empty( $m['time'] ) && isset( $m['code'] ) && (int) $m['time'] > time() - ( 'ok' === $m['code'] ? WEEK_IN_SECONDS : HOUR_IN_SECONDS ) ) {
			return $m;
		}
		$m = self::vimeo_oembed( $lesson );
		update_post_meta( $lesson, self::VIMEO_META, $m );
		return $m;
	}

	/**
	 * What a Vimeo plan can hide (Vimeo help pages, November 2026): Vimeo's own player controls
	 * (controls=0) need a paid plan; hiding the Vimeo logo needs Professional, Studio or Enterprise
	 * (older names: PRO, Business, Premium, Advanced). oEmbed reports the account type as one word;
	 * "basic" or "free" is the Free plan.
	 *
	 * @param string $account oEmbed account_type.
	 * @return array free (bool), logo (bool: the logo can be hidden)
	 */
	public static function vimeo_plan( $account ) {
		$account = strtolower( (string) $account );
		return array(
			'free' => in_array( $account, array( 'basic', 'free', '' ), true ),
			'logo' => in_array( $account, array( 'pro', 'professional', 'business', 'premium', 'studio', 'advanced', 'enterprise', 'pro_unlimited', 'producer' ), true ) || 0 === strpos( $account, 'live' ),
		);
	}

	/**
	 * Ask the Vimeo API (needs the access token).
	 *
	 * @param string $path  Path after api.vimeo.com/.
	 * @param string $token Token.
	 * @return array|WP_Error
	 */
	private static function vimeo_api( $path, $token ) {
		return wp_remote_get(
			self::VIMEO_API . $path,
			array(
				'timeout'             => 8,
				'redirection'         => 2,
				'limit_response_size' => 262144,
				'headers'             => array(
					'Authorization' => 'bearer ' . $token,
					'Accept'        => 'application/vnd.vimeo.*+json;version=3.4',
				),
			)
		);
	}

	/**
	 * "Check video": what Vimeo says about a lesson's video, as findings for the admin. Without a token
	 * only the public oEmbed answer is used; with one, also the privacy and embed settings (downloads,
	 * who may watch and embed it, Vimeo's own buttons and logo).
	 *
	 * @param int         $lesson Lesson.
	 * @param string|null $token  Token (default: the saved one).
	 * @param bool        $store  Save the result for the Video links screen.
	 * @return array status (ok|warn|fail), plan, items: list of array( level, text ), token, time
	 */
	public static function vimeo_check( $lesson, $token = null, $store = true ) {
		$token = null === $token ? self::vimeo_token() : trim( (string) $token );
		$host  = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$items = array();
		$add   = function ( $level, $text ) use ( &$items ) {
			$items[] = array( $level, $text );
		};
		$v     = AMK_Video::vimeo_parts( $lesson );
		$meta  = self::vimeo_meta( $lesson, true );
		$plan  = self::vimeo_plan( $meta['account'] );
		switch ( $meta['code'] ) {
			case 'ok':
				/* translators: 1: video title, 2: Vimeo account type */
				$add( 'ok', sprintf( __( 'Vimeo found "%1$s" and allows it on this website (account type: %2$s).', 'amk-platform' ), $meta['title'], $meta['account'] ? $meta['account'] : '?' ) );
				if ( $plan['free'] ) {
					$add( 'warn', __( 'Free Vimeo plan: Vimeo does not let a free video hide its own controls, its Like, Watch later and Share buttons or its logo (only paid plans can). The AMK player still covers and crops Vimeo\'s player, so students cannot tap any of them, but parts of Vimeo\'s player can show for a moment while the video loads. Creator and higher plans hide Vimeo\'s controls and buttons; the logo needs Professional or higher.', 'amk-platform' ) );
				} elseif ( ! $plan['logo'] ) {
					$add( 'warn', __( 'This Vimeo plan can hide Vimeo\'s controls but not its logo (that needs Professional, Studio or Enterprise). The AMK player covers the logo so it cannot be tapped.', 'amk-platform' ) );
				}
				break;
			case 'domain':
				/* translators: %s website host */
				$add( 'fail', sprintf( __( 'Vimeo does not allow this video to play on this website. In Vimeo open the video → Share / Embed → "Where can this video be embedded?" and choose "Anywhere", or "Specific domains" with %s added.', 'amk-platform' ), $host ) );
				break;
			case 'not_found':
				$add( 'fail', __( 'Vimeo cannot find this video, or it is private. Check the link (for an unlisted video paste the whole link, including the part after the number). Videos set to "Private" cannot play on a website: choose "Embed only" or "Unlisted" (paid plans) or "Public".', 'amk-platform' ) );
				break;
			case 'network':
				$add( 'warn', __( 'Could not reach Vimeo from this website just now. Try again in a minute.', 'amk-platform' ) );
				break;
			default:
				$add( 'warn', __( 'Vimeo gave an unexpected answer. Try again in a minute.', 'amk-platform' ) );
		}
		$add( 'ok', __( 'The video\'s title and the owner\'s name and picture are hidden on every plan (title=0, byline=0, portrait=0), and the AMK controls replace Vimeo\'s.', 'amk-platform' ) );
		if ( '' === $token ) {
			$add( 'info', __( 'Add a Vimeo access token (AMK Settings → Video) to also check downloads, privacy and Vimeo\'s embed buttons.', 'amk-platform' ) );
		} elseif ( '' !== $v['id'] ) {
			$res  = self::vimeo_api( 'videos/' . rawurlencode( $v['id'] ) . ( $v['hash'] ? ':' . rawurlencode( $v['hash'] ) : '' ) . '?fields=name,privacy,embed', $token );
			$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
			$body = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( 401 === $code ) {
				$add( 'fail', __( 'Vimeo says the access token is not valid. Create a new one (developer.vimeo.com → My apps → your app → Generate an access token, with the "Private" scope) and paste it again.', 'amk-platform' ) );
			} elseif ( 403 === $code || 404 === $code ) {
				$add( 'warn', __( 'The token cannot read this video\'s settings. It must come from the Vimeo account that owns the video and have the "Private" scope.', 'amk-platform' ) );
			} elseif ( 200 !== $code || ! is_array( $body ) ) {
				$add( 'warn', __( 'Could not read the video\'s settings from Vimeo just now. Try again in a minute.', 'amk-platform' ) );
			} else {
				self::vimeo_settings_items( $v, $body, $plan, $host, $token, $add );
			}
		}
		$levels = wp_list_pluck( $items, 0 );
		$out    = array(
			'status' => in_array( 'fail', $levels, true ) ? 'fail' : ( in_array( 'warn', $levels, true ) ? 'warn' : 'ok' ),
			'plan'   => $meta['account'],
			'items'  => $items,
			'token'  => '' !== $token,
			'time'   => time(),
		);
		if ( $store ) {
			update_post_meta( $lesson, self::VIMEO_CHECK, $out );
		}
		return $out;
	}

	/**
	 * Findings from the video's settings (Vimeo API answer).
	 *
	 * @param array    $v     id, hash.
	 * @param array    $body  API answer.
	 * @param array    $plan  vimeo_plan().
	 * @param string   $host  This website's host.
	 * @param string   $token Token.
	 * @param callable $add   Adds a finding.
	 */
	private static function vimeo_settings_items( $v, $body, $plan, $host, $token, $add ) {
		$priv = isset( $body['privacy'] ) && is_array( $body['privacy'] ) ? $body['privacy'] : array();
		$emb  = isset( $body['embed'] ) && is_array( $body['embed'] ) ? $body['embed'] : array();
		$view = isset( $priv['view'] ) ? (string) $priv['view'] : '';
		if ( ! empty( $priv['download'] ) ) {
			$add( 'warn', __( 'Downloads are on: people who find the video on Vimeo can download it. In Vimeo open the video → Settings → Privacy and turn downloads off.', 'amk-platform' ) );
		} else {
			$add( 'ok', __( 'Downloads are off.', 'amk-platform' ) );
		}
		if ( 'anybody' === $view ) {
			$add( 'warn', __( 'The video is public on vimeo.com: it is on your Vimeo profile, in search results and in Vimeo\'s "More videos" end screen, so anyone can find and watch it there. On a paid plan choose "Embed only" (best for course videos) or "Unlisted".', 'amk-platform' ) );
		} elseif ( 'disable' === $view ) {
			$add( 'ok', __( 'Privacy: "Embed only" (it plays only where it is embedded, not on vimeo.com).', 'amk-platform' ) );
		} elseif ( 'unlisted' === $view ) {
			$add( 'ok', __( 'Privacy: "Unlisted" (only people with the link can find it).', 'amk-platform' ) );
		} elseif ( 'password' === $view ) {
			$add( 'fail', __( 'The video has a password, so students would be asked for it. Choose "Embed only" or "Unlisted" instead.', 'amk-platform' ) );
		} elseif ( '' !== $view ) {
			$add( 'fail', __( 'The video is private, so it cannot play on a website for students. Choose "Embed only" or "Unlisted" (paid plans), or "Public".', 'amk-platform' ) );
		}
		$embed = isset( $priv['embed'] ) ? (string) $priv['embed'] : '';
		if ( 'private' === $embed ) {
			$add( 'fail', __( 'Embedding is switched off ("Nowhere"), so the video cannot play on this website. Choose "Anywhere" or "Specific domains".', 'amk-platform' ) );
		} elseif ( 'whitelist' === $embed ) {
			$dres    = self::vimeo_api( 'videos/' . rawurlencode( $v['id'] ) . '/privacy/domains?per_page=100', $token );
			$dbody   = is_wp_error( $dres ) ? null : json_decode( (string) wp_remote_retrieve_body( $dres ), true );
			$domains = array();
			if ( is_array( $dbody ) && ! empty( $dbody['data'] ) && is_array( $dbody['data'] ) ) {
				foreach ( $dbody['data'] as $d ) {
					if ( is_array( $d ) && ! empty( $d['domain'] ) ) {
						$domains[] = preg_replace( '/^www\./', '', strtolower( (string) $d['domain'] ) );
					}
				}
			}
			if ( $domains && ! in_array( $host, $domains, true ) ) {
				/* translators: %s website host */
				$add( 'fail', sprintf( __( 'Embedding is limited to specific domains, and %s is not on the list. Add it in Vimeo (video → Share / Embed → Specific domains).', 'amk-platform' ), $host ) );
			} else {
				$add( 'ok', __( 'Embedding: only on your own website (Specific domains), the safest setting.', 'amk-platform' ) );
			}
		} elseif ( 'public' === $embed ) {
			$add( 'info', __( 'Embedding: "Anywhere". On Core and higher plans, "Specific domains" with only your website is safer: other websites then cannot show the video.', 'amk-platform' ) );
		}
		$buttons = isset( $emb['buttons'] ) && is_array( $emb['buttons'] ) ? $emb['buttons'] : array();
		$on      = array();
		foreach ( array(
			'like'       => __( 'Like', 'amk-platform' ),
			'watchlater' => __( 'Watch later', 'amk-platform' ),
			'share'      => __( 'Share', 'amk-platform' ),
			'embed'      => __( 'Embed', 'amk-platform' ),
		) as $k => $label ) {
			if ( ! empty( $buttons[ $k ] ) ) {
				$on[] = $label;
			}
		}
		if ( $on ) {
			/* translators: %s list of buttons */
			$add( $plan['free'] ? 'info' : 'warn', sprintf( __( 'Vimeo\'s own buttons are switched on in the embed settings: %s. The AMK player covers them, but switch them off in Vimeo if your plan allows (video → Appearance → Embed), or use an embed preset (see the steps on this page).', 'amk-platform' ), implode( ', ', $on ) ) );
		}
		if ( ! empty( $emb['logos']['vimeo'] ) ) {
			if ( $plan['logo'] ) {
				$add( 'warn', __( 'The Vimeo logo is switched on: switch it off in Vimeo (video → Appearance → Embed → Branding).', 'amk-platform' ) );
			} else {
				$add( 'info', __( 'Vimeo shows its logo on this plan; the AMK player covers it.', 'amk-platform' ) );
			}
		}
	}

	/**
	 * A check's findings as HTML.
	 *
	 * @param array $check Check result.
	 * @return string
	 */
	public static function vimeo_items_html( $check ) {
		$icons = array(
			'ok'   => '✓',
			'info' => 'ℹ',
			'warn' => '⚠',
			'fail' => '✗',
		);
		$html  = '<ul class="amk-vimeo-check">';
		foreach ( (array) $check['items'] as $it ) {
			$level = isset( $icons[ $it[0] ] ) ? $it[0] : 'info';
			$html .= '<li class="amk-vimeo-check__' . esc_attr( $level ) . '"><span aria-hidden="true">' . esc_html( $icons[ $level ] ) . '</span> ' . esc_html( $it[1] ) . '</li>';
		}
		return $html . '</ul>';
	}

	/**
	 * AMK Settings → Video → Vimeo → "Check video".
	 */
	public static function ajax_vimeo_test() {
		check_ajax_referer( 'amk_vimeo_test', 'nonce' );
		if ( ! current_user_can( 'manage_amk_settings' ) ) {
			wp_send_json_error( array( 'html' => esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ) ), 403 );
		}
		$typed  = isset( $_POST['token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['token'] ) ) ) : '';
		$token  = ( '' !== $typed && current_user_can( 'manage_options' ) ) ? $typed : self::vimeo_token();
		$lesson = isset( $_POST['lesson'] ) ? absint( $_POST['lesson'] ) : 0;
		if ( ! self::vimeo_lesson_ok( $lesson ) ) {
			wp_send_json_error( array( 'html' => esc_html__( 'Choose a lesson that has a Vimeo video.', 'amk-platform' ) ) );
		}
		// Store the result only when it was made with the saved token.
		$r    = self::vimeo_check( $lesson, $token, $token === self::vimeo_token() );
		$head = array(
			'ok'   => __( 'This video is ready for the AMK player.', 'amk-platform' ),
			'warn' => __( 'This video plays in the AMK player. Please read the notes below.', 'amk-platform' ),
			'fail' => __( 'This video cannot play on the website yet.', 'amk-platform' ),
		);
		$html = '<p class="' . ( 'fail' === $r['status'] ? 'amk-no' : 'amk-ok' ) . '"><strong>' . esc_html( $head[ $r['status'] ] ) . '</strong></p>' . self::vimeo_items_html( $r );
		if ( $typed && $token !== self::vimeo_token() ) {
			$html .= '<p>' . esc_html__( 'Now save the settings so the website keeps this token.', 'amk-platform' ) . '</p>';
		}
		wp_send_json_success(
			array(
				'html'   => $html,
				'status' => $r['status'],
			)
		);
	}

	/**
	 * Lessons with a Vimeo video (for the "Check video" list).
	 *
	 * @return WP_Post[]
	 */
	public static function vimeo_lessons() {
		return get_posts(
			array(
				'post_type'      => 'amk_lesson',
				'post_status'    => array( 'publish', 'draft', 'private', 'pending', 'future' ),
				'posts_per_page' => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation' => 'AND',
					array(
						'key'   => '_amk_video_provider',
						'value' => 'vimeo',
					),
					array(
						'key'     => '_amk_video',
						'value'   => '',
						'compare' => '!=',
					),
				),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Fallback log (AMK → Troubleshooting)
	 * ------------------------------------------------------------------- */

	/**
	 * Why the AMK player handed over to the provider's player, in words.
	 *
	 * @param string $reason Reason code from amk.js.
	 * @return string
	 */
	public static function reason_text( $reason ) {
		$map = array(
			'error-1'      => __( 'The browser stopped loading the video.', 'amk-platform' ),
			'error-2'      => __( 'Network error while loading the video.', 'amk-platform' ),
			'error-3'      => __( 'The video could not be decoded (file format or a damaged file).', 'amk-platform' ),
			'error-4'      => __( 'The video could not be loaded: Google refused the request (API key, sharing, downloads switched off for viewers, or a request limit) or the browser cannot play this file type.', 'amk-platform' ),
			'error'        => __( 'The video reported an error.', 'amk-platform' ),
			'timeout-load' => __( 'The video did not load within 8 seconds.', 'amk-platform' ),
			'timeout-play' => __( 'The video did not start within 8 seconds of pressing play.', 'amk-platform' ),
			'no-plyr'      => __( 'The player script did not load (blocked by a browser extension or a speed/optimisation plugin).', 'amk-platform' ),
			'yt-timeout'   => __( 'The YouTube player was not ready within 8 seconds.', 'amk-platform' ),
			'yt-error-2'   => __( 'YouTube: the video link is not valid.', 'amk-platform' ),
			'yt-error-5'   => __( 'YouTube: the video cannot play in this browser.', 'amk-platform' ),
			'yt-error-100' => __( 'YouTube: the video was not found, or it is private.', 'amk-platform' ),
			'yt-error-101' => __( 'YouTube: the owner does not allow this video to be embedded.', 'amk-platform' ),
			'yt-error-150' => __( 'YouTube: the owner does not allow this video to be embedded.', 'amk-platform' ),
			'vm-source'    => __( 'Vimeo: the website could not give the player the video (the page may have been open too long, or the visitor was logged out).', 'amk-platform' ),
			'vm-timeout'   => __( 'Vimeo: the player was not ready within 10 seconds (Vimeo blocked, or a slow connection).', 'amk-platform' ),
			'vm-no-plyr'   => __( 'Vimeo: the player script did not load (blocked by a browser extension or a speed/optimisation plugin).', 'amk-platform' ),
			'vm-privacy'   => __( 'Vimeo: the video\'s privacy settings do not allow it on this website (check "Where can this video be embedded?").', 'amk-platform' ),
			'vm-password'  => __( 'Vimeo: the video has a password.', 'amk-platform' ),
			'vm-notfound'  => __( 'Vimeo: the video was not found (deleted, or a wrong link).', 'amk-platform' ),
			'vm-playback'  => __( 'Vimeo: the video could not be played on this device (Vimeo reported a playback error).', 'amk-platform' ),
			'vm-error'     => __( 'Vimeo: the player reported an error.', 'amk-platform' ),
		);
		if ( isset( $map[ $reason ] ) ) {
			return $map[ $reason ];
		}
		if ( 0 === strpos( $reason, 'yt-error' ) ) {
			return __( 'YouTube reported an error.', 'amk-platform' );
		}
		if ( 0 === strpos( $reason, 'vm-' ) ) {
			return __( 'Vimeo: the player reported an error.', 'amk-platform' );
		}
		return $reason;
	}

	/**
	 * Is this a reason code amk.js can send?
	 *
	 * @param string $reason Reason.
	 * @return bool
	 */
	public static function valid_reason( $reason ) {
		return (bool) preg_match( '/^(error(-[1-4])?|timeout-load|timeout-play|no-plyr|yt-timeout|yt-error-\d{1,3}|vm-(source|timeout|no-plyr|privacy|password|notfound|playback|error))$/', $reason );
	}

	/**
	 * Browser and device in two words, from the user agent (nothing else is kept).
	 *
	 * @param string $ua User agent.
	 * @return string
	 */
	public static function device( $ua ) {
		$ua = (string) $ua;
		$os = 'Other';
		foreach ( array( 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Macintosh' => 'Mac', 'CrOS' => 'Chromebook', 'Linux' => 'Linux' ) as $needle => $label ) {
			if ( false !== strpos( $ua, $needle ) ) {
				$os = $label;
				break;
			}
		}
		$br = 'browser';
		foreach ( array( 'Edg/' => 'Edge', 'SamsungBrowser' => 'Samsung Internet', 'Firefox/' => 'Firefox', 'FxiOS' => 'Firefox', 'CriOS' => 'Chrome', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari' ) as $needle => $label ) {
			if ( false !== strpos( $ua, $needle ) ) {
				$br = $label;
				break;
			}
		}
		return $os . ' · ' . $br;
	}

	/**
	 * Receive a fallback report from amk.js. Public (guests can watch public lessons): nonce, rate limit,
	 * lesson + access check, reason from a fixed list. Keeps no IP address and no user name.
	 */
	public static function ajax_log() {
		if ( ! check_ajax_referer( 'amk_player', 'nonce', false ) ) {
			wp_send_json_error( array( 'code' => 'nonce' ), 403 );
		}
		if ( ! AMK_Security::rate_ok( 'player_log', 20, HOUR_IN_SECONDS ) ) {
			wp_send_json_error( array( 'code' => 'rate' ), 429 );
		}
		$lesson = isset( $_POST['lesson'] ) ? absint( $_POST['lesson'] ) : 0;
		$kind   = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		$reason = isset( $_POST['reason'] ) ? sanitize_key( wp_unslash( $_POST['reason'] ) ) : '';
		if ( ! $lesson || 'amk_lesson' !== get_post_type( $lesson ) || ! in_array( $kind, array( 'drive', 'youtube', 'vimeo' ), true ) || ! self::valid_reason( $reason ) || ( 'vimeo' === $kind ) !== ( 0 === strpos( $reason, 'vm-' ) ) ) {
			wp_send_json_error( array( 'code' => 'invalid' ), 400 );
		}
		if ( ! amk_user_has_access( get_current_user_id(), $lesson ) ) {
			wp_send_json_error( array( 'code' => 'access' ), 403 );
		}
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		self::log( $lesson, $kind, $reason, self::device( $ua ) );
		wp_send_json_success();
	}

	/**
	 * Add one entry to the log (newest first, at most LOG_MAX).
	 *
	 * @param int    $lesson Lesson.
	 * @param string $kind   drive|youtube|vimeo.
	 * @param string $reason Reason code.
	 * @param string $device Device label.
	 */
	public static function log( $lesson, $kind, $reason, $device ) {
		$log = get_option( self::LOG_OPTION, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'time'   => time(),
				'lesson' => (int) $lesson,
				'kind'   => $kind,
				'reason' => $reason,
				'device' => $device,
			)
		);
		update_option( self::LOG_OPTION, array_slice( $log, 0, self::LOG_MAX ), false );
	}

	/**
	 * Clear the log (AMK → Troubleshooting).
	 */
	public static function clear_log() {
		if ( ! current_user_can( 'manage_amk_settings' ) || ! isset( $_POST['amk_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['amk_nonce'] ) ), 'amk_player_log_clear' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		delete_option( self::LOG_OPTION );
		wp_safe_redirect( admin_url( 'admin.php?page=amk-troubleshooting&player-log=cleared#amk-player-log' ) );
		exit;
	}

	/**
	 * The log box on the Troubleshooting screen.
	 */
	public static function render_log() {
		$log = get_option( self::LOG_OPTION, array() );
		$log = is_array( $log ) ? $log : array();
		echo '<h2 id="amk-player-log">' . esc_html__( 'Video player: switches to the Drive / YouTube player, and Vimeo errors', 'amk-platform' ) . '</h2>';
		echo '<p>' . esc_html__( 'When the AMK video player cannot play a lesson video, the lesson switches to the provider\'s own player by itself and the reason is listed here (newest first, last 100). Vimeo lessons have no such switch (Vimeo always plays in the AMK player): the student sees a message and the reason is listed here. No names or IP addresses are kept.', 'amk-platform' ) . '</p>';
		if ( isset( $_GET['player-log'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'The list was cleared.', 'amk-platform' ) . '</p></div>';
		}
		if ( ! $log ) {
			echo '<p><em>' . esc_html__( 'Nothing to show: no video has needed to switch.', 'amk-platform' ) . '</em></p>';
			return;
		}
		echo '<table class="widefat striped amk-player-log" style="max-width:1000px"><thead><tr><th>' . esc_html__( 'When', 'amk-platform' ) . '</th><th>' . esc_html__( 'Lesson', 'amk-platform' ) . '</th><th>' . esc_html__( 'Video', 'amk-platform' ) . '</th><th>' . esc_html__( 'Reason', 'amk-platform' ) . '</th><th>' . esc_html__( 'Device', 'amk-platform' ) . '</th></tr></thead><tbody>';
		foreach ( $log as $e ) {
			$lesson = isset( $e['lesson'] ) ? (int) $e['lesson'] : 0;
			$title  = $lesson ? get_the_title( $lesson ) : '';
			echo '<tr><td>' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $e['time'] ) ) . '</td>';
			echo '<td>' . ( $title ? '<a href="' . esc_url( admin_url( 'admin.php?page=amk-video-links#lesson-' . $lesson ) ) . '">' . esc_html( $title ) . '</a>' : '—' ) . '</td>';
			$kinds = array(
				'youtube' => 'YouTube',
				'vimeo'   => 'Vimeo',
			);
			echo '<td>' . esc_html( isset( $kinds[ $e['kind'] ] ) ? $kinds[ $e['kind'] ] : 'Google Drive' ) . '</td>';
			echo '<td>' . esc_html( self::reason_text( (string) $e['reason'] ) ) . ' <code>' . esc_html( (string) $e['reason'] ) . '</code></td>';
			echo '<td>' . esc_html( (string) $e['device'] ) . '</td></tr>';
		}
		echo '</tbody></table><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:10px">';
		wp_nonce_field( 'amk_player_log_clear', 'amk_nonce' );
		echo '<input type="hidden" name="action" value="amk_player_log_clear"><button type="submit" class="button">' . esc_html__( 'Clear the list', 'amk-platform' ) . '</button></form>';
	}

	/* ---------------------------------------------------------------------
	 * Checks with Google (Test key, Video links)
	 * ------------------------------------------------------------------- */

	/**
	 * Ask the Drive API. Sends this website as the Referer, as a browser on the site would, so a key
	 * restricted to the website works here too.
	 *
	 * @param string $url     Address.
	 * @param array  $headers Extra headers.
	 * @return array|WP_Error
	 */
	private static function google_get( $url, $headers = array() ) {
		$args = array(
			'timeout'             => 8,
			'redirection'         => 3,
			'limit_response_size' => 65536,
			'headers'             => array_merge( array( 'Referer' => home_url( '/' ) ), $headers ),
		);
		return wp_remote_get( $url, $args );
	}

	/**
	 * Turn a Google error answer into a code and a message for the admin.
	 *
	 * @param array|WP_Error $res Response.
	 * @return array code, message
	 */
	public static function google_error( $res ) {
		if ( is_wp_error( $res ) ) {
			/* translators: %s technical error */
			return array( 'network', sprintf( __( 'Could not reach Google from this website (%s). Try again in a minute.', 'amk-platform' ), $res->get_error_message() ) );
		}
		$code    = (int) wp_remote_retrieve_response_code( $res );
		$body    = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$err     = is_array( $body ) && isset( $body['error'] ) && is_array( $body['error'] ) ? $body['error'] : array();
		$reasons = array();
		foreach ( array( 'details', 'errors' ) as $k ) {
			if ( ! empty( $err[ $k ] ) && is_array( $err[ $k ] ) ) {
				foreach ( $err[ $k ] as $d ) {
					if ( is_array( $d ) && ! empty( $d['reason'] ) ) {
						$reasons[] = (string) $d['reason'];
					}
				}
			}
		}
		if ( ! empty( $err['status'] ) ) {
			$reasons[] = (string) $err['status'];
		}
		$msg  = isset( $err['message'] ) ? (string) $err['message'] : '';
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$host = preg_replace( '/^www\./', '', $host );
		$has  = function ( $list ) use ( $reasons ) {
			return (bool) array_intersect( $list, $reasons );
		};
		if ( $has( array( 'API_KEY_INVALID' ) ) || false !== stripos( $msg, 'API key not valid' ) ) {
			return array( 'key_invalid', __( 'Google says this API key is not valid. Copy the key again from Google Cloud Console → APIs & Services → Credentials and paste it in AMK Settings → Video.', 'amk-platform' ) );
		}
		if ( false !== stripos( $msg, 'missing a valid API key' ) ) {
			return array( 'key_missing', __( 'No API key was sent. Paste the key in AMK Settings → Video and save.', 'amk-platform' ) );
		}
		if ( $has( array( 'API_KEY_HTTP_REFERRER_BLOCKED' ) ) || false !== stripos( $msg, 'referer' ) ) {
			/* translators: 1: website address, 2: host */
			return array( 'referrer_blocked', sprintf( __( 'The key\'s website restriction does not allow this website (%1$s). In Google Cloud Console open the key, and under "Website restrictions" add %2$s/* and www.%2$s/*.', 'amk-platform' ), home_url( '/' ), $host ) );
		}
		if ( $has( array( 'API_KEY_SERVICE_BLOCKED' ) ) ) {
			return array( 'api_blocked', __( 'The key is limited to other APIs. In Google Cloud Console open the key, and under "API restrictions" tick "Google Drive API".', 'amk-platform' ) );
		}
		if ( $has( array( 'SERVICE_DISABLED', 'accessNotConfigured' ) ) ) {
			return array( 'api_disabled', __( 'The Google Drive API is not switched on for this Google Cloud project. Open APIs & Services → Library → "Google Drive API" → Enable, wait a few minutes and test again.', 'amk-platform' ) );
		}
		if ( $has( array( 'cannotDownloadFile' ) ) || ( 403 === $code && false !== stripos( $msg, 'download' ) && false === stripos( $msg, 'quota' ) ) ) {
			return array( 'no_download', self::no_download_text() );
		}
		if ( $has( array( 'downloadQuotaExceeded' ) ) ) {
			return array( 'quota_file', __( 'Google\'s download limit for this file has been reached (too many plays in a short time). The Drive player is used until the limit resets, usually within 24 hours.', 'amk-platform' ) );
		}
		if ( 429 === $code || $has( array( 'userRateLimitExceeded', 'rateLimitExceeded', 'quotaExceeded', 'dailyLimitExceeded', 'RATE_LIMIT_EXCEEDED', 'RESOURCE_EXHAUSTED' ) ) ) {
			return array( 'quota', __( 'Google\'s request limit for this API key has been reached. The Drive player is used until it resets.', 'amk-platform' ) );
		}
		if ( 404 === $code || $has( array( 'notFound' ) ) ) {
			return array( 'not_found', __( 'Google cannot find this file with this key. In Drive, open the file → Share → under "General access" choose "Anyone with the link" (files shared only with named people cannot use the AMK player).', 'amk-platform' ) );
		}
		/* translators: 1: HTTP status, 2: Google's message */
		return array( 'google_error', sprintf( __( 'Google answered with error %1$d: %2$s', 'amk-platform' ), $code, $msg ? $msg : __( 'no details', 'amk-platform' ) ) );
	}

	/**
	 * Explanation for files whose download option is switched off.
	 *
	 * @return string
	 */
	public static function no_download_text() {
		return __( 'Downloading is switched off for viewers of this file, so Google does not let the AMK player stream it: the Drive player is used instead. To use the AMK player, in Drive open Share → ⚙ and tick "Viewers and commenters can see the option to download, print and copy". Note that anyone with the link can then download the video.', 'amk-platform' );
	}

	/**
	 * Check one lesson's Drive video with Google: file details, then the first bytes of the video.
	 *
	 * @param int    $lesson Lesson.
	 * @param string $key    API key (default: the saved key).
	 * @param bool   $store  Save the result for the Video links screen and the player.
	 * @return array status (custom|fallback), code, message, mime, name, size, warn
	 */
	public static function check( $lesson, $key = null, $store = true ) {
		$key = null === $key ? self::key() : (string) $key;
		$f   = self::drive_file( $lesson );
		$out = array(
			'status'  => 'fallback',
			'code'    => '',
			'message' => '',
			'mime'    => '',
			'name'    => '',
			'size'    => 0,
			'warn'    => '',
			'time'    => time(),
			'key'     => substr( hash( 'sha256', $key ), 0, 12 ),
		);
		if ( '' === $key ) {
			$out['code']    = 'no_key';
			$out['message'] = __( 'No Google Drive API key is saved (AMK Settings → Video).', 'amk-platform' );
			return $out;
		}
		if ( 'drive' !== AMK_Video::provider( $lesson ) || '' === $f['id'] ) {
			$out['code']    = 'no_drive';
			$out['message'] = __( 'This lesson has no Google Drive video.', 'amk-platform' );
			return $out;
		}
		$headers = $f['rkey'] ? array( 'X-Goog-Drive-Resource-Keys' => $f['id'] . '/' . $f['rkey'] ) : array();
		$query   = http_build_query(
			array(
				'key'               => $key,
				'supportsAllDrives' => 'true',
				'fields'            => 'id,name,mimeType,size,copyRequiresWriterPermission,capabilities(canDownload)',
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
		$res = self::google_get( self::API . rawurlencode( $f['id'] ) . '?' . $query, $headers );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			list( $out['code'], $out['message'] ) = self::google_error( $res );
			return self::store( $lesson, $out, $store );
		}
		$meta         = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$meta         = is_array( $meta ) ? $meta : array();
		$out['mime']  = isset( $meta['mimeType'] ) ? sanitize_text_field( $meta['mimeType'] ) : '';
		$out['name']  = isset( $meta['name'] ) ? sanitize_text_field( $meta['name'] ) : '';
		$out['size']  = isset( $meta['size'] ) ? (int) $meta['size'] : 0;
		if ( 0 !== strpos( $out['mime'], 'video/' ) ) {
			$out['code'] = 'not_video';
			/* translators: %s file type, e.g. application/pdf */
			$out['message'] = sprintf( __( 'This Drive file is not a video (%s).', 'amk-platform' ), $out['mime'] ? $out['mime'] : '?' );
			return self::store( $lesson, $out, $store );
		}
		// The first bytes of the video: the only sure test that Google lets the player stream it.
		$probe = self::google_get( self::media_url( $lesson, $key ), array_merge( $headers, array( 'Range' => 'bytes=0-63' ) ) );
		$pcode = is_wp_error( $probe ) ? 0 : (int) wp_remote_retrieve_response_code( $probe );
		if ( 200 !== $pcode && 206 !== $pcode ) {
			list( $out['code'], $out['message'] ) = self::google_error( $probe );
			if ( 'google_error' === $out['code'] && ( ! empty( $meta['copyRequiresWriterPermission'] ) || ( isset( $meta['capabilities']['canDownload'] ) && false === $meta['capabilities']['canDownload'] ) ) ) {
				$out['code']    = 'no_download';
				$out['message'] = self::no_download_text();
			}
			return self::store( $lesson, $out, $store );
		}
		$out['status']  = 'custom';
		$out['code']    = 'ok';
		$out['message'] = __( 'The AMK player can stream this video.', 'amk-platform' );
		if ( 'video/mp4' !== $out['mime'] ) {
			$out['warn'] = 'not_mp4';
		}
		return self::store( $lesson, $out, $store );
	}

	/**
	 * Save a check result.
	 *
	 * @param int   $lesson Lesson.
	 * @param array $out    Result.
	 * @param bool  $store  Save?
	 * @return array
	 */
	private static function store( $lesson, $out, $store ) {
		if ( $store ) {
			update_post_meta( $lesson, self::CHECK_META, $out );
		}
		return $out;
	}

	/**
	 * A saved check that is still valid (same key, less than 12 hours old), or null.
	 *
	 * @param int $lesson Lesson.
	 * @return array|null
	 */
	public static function cached_check( $lesson ) {
		$c = get_post_meta( $lesson, self::CHECK_META, true );
		if ( ! is_array( $c ) || empty( $c['status'] ) || empty( $c['time'] ) ) {
			return null;
		}
		if ( ( isset( $c['key'] ) ? $c['key'] : '' ) !== substr( hash( 'sha256', self::key() ), 0, 12 ) || (int) $c['time'] < time() - self::CHECK_TTL ) {
			return null;
		}
		return wp_parse_args( $c, array( 'code' => '', 'message' => '', 'mime' => '', 'warn' => '' ) );
	}

	/**
	 * The player status of a lesson for the Video links screen.
	 *
	 * @param int        $lesson Lesson.
	 * @param array|null $check  Check result (default: the saved one).
	 * @return string HTML
	 */
	public static function status_html( $lesson, $check = null ) {
		if ( ! AMK_Video::has_video( $lesson ) ) {
			return '';
		}
		$provider = AMK_Video::provider( $lesson );
		if ( 'youtube' === $provider ) {
			return self::enabled() ? '<span class="amk-player-status amk-ok">' . esc_html__( 'YouTube – AMK player ✓', 'amk-platform' ) . '</span>' : '';
		}
		if ( 'vimeo' === $provider ) {
			return self::vimeo_status_html( $lesson, $check );
		}
		if ( 'drive' !== $provider ) {
			return '';
		}
		$fallback = '<span class="amk-player-status amk-no">' . esc_html__( 'Drive – fallback player', 'amk-platform' ) . '</span>';
		if ( ! self::enabled() ) {
			return $fallback . '<br><small>' . esc_html__( 'The AMK player is switched off (AMK Settings → Video).', 'amk-platform' ) . '</small>';
		}
		if ( '' === self::key() ) {
			return $fallback . '<br><small>' . esc_html__( 'No Google Drive API key yet (AMK Settings → Video).', 'amk-platform' ) . '</small>';
		}
		$check = null === $check ? self::cached_check( $lesson ) : $check;
		if ( ! $check ) {
			return '<span class="amk-player-status amk-muted" data-amk-drivecheck="' . (int) $lesson . '">' . esc_html__( 'Checking the AMK player…', 'amk-platform' ) . '</span>';
		}
		$again = ' <button type="button" class="button-link" data-amk-drivecheck-again="' . (int) $lesson . '">' . esc_html__( 'Check again', 'amk-platform' ) . '</button>';
		if ( 'custom' === $check['status'] ) {
			$html = '<span class="amk-player-status amk-ok">' . esc_html__( 'Drive – custom player ✓', 'amk-platform' ) . '</span>';
			if ( 'not_mp4' === $check['warn'] ) {
				/* translators: %s file type, e.g. video/quicktime */
				$html .= '<br><span class="amk-player-warn">⚠ ' . esc_html( sprintf( __( 'Not an MP4 file (%s): it may not play in every browser. Where it does not, the Drive player takes over by itself. For the best result upload an MP4 (H.264).', 'amk-platform' ), $check['mime'] ) ) . '</span>';
			}
			return $html . $again;
		}
		return $fallback . '<br><small>' . esc_html( $check['message'] ) . '</small>' . $again;
	}

	/**
	 * A saved Vimeo check that is less than 12 hours old, or null.
	 *
	 * @param int $lesson Lesson.
	 * @return array|null
	 */
	public static function cached_vimeo_check( $lesson ) {
		$c = get_post_meta( $lesson, self::VIMEO_CHECK, true );
		return is_array( $c ) && ! empty( $c['time'] ) && isset( $c['items'], $c['status'] ) && (int) $c['time'] > time() - self::CHECK_TTL ? $c : null;
	}

	/**
	 * Video links screen: a Vimeo lesson's status (from the saved "Check video", 12 hours).
	 *
	 * @param int        $lesson Lesson.
	 * @param array|null $check  Check result (default: the saved one).
	 * @return string HTML
	 */
	public static function vimeo_status_html( $lesson, $check = null ) {
		$check = null === $check ? self::cached_vimeo_check( $lesson ) : $check;
		if ( ! $check ) {
			return '<span class="amk-player-status amk-muted" data-amk-drivecheck="' . (int) $lesson . '">' . esc_html__( 'Checking the Vimeo video…', 'amk-platform' ) . '</span>';
		}
		$again = ' <button type="button" class="button-link" data-amk-drivecheck-again="' . (int) $lesson . '">' . esc_html__( 'Check video', 'amk-platform' ) . '</button>';
		if ( 'fail' === $check['status'] ) {
			$html = '<span class="amk-player-status amk-no">' . esc_html__( 'Vimeo – cannot play yet', 'amk-platform' ) . '</span>';
		} else {
			$html = '<span class="amk-player-status amk-ok">' . esc_html__( 'Vimeo – AMK player ✓', 'amk-platform' ) . '</span>';
		}
		$notes = array_filter(
			(array) $check['items'],
			function ( $it ) {
				return in_array( $it[0], array( 'warn', 'fail' ), true );
			}
		);
		if ( $notes ) {
			$html .= self::vimeo_items_html( array( 'items' => $notes ) );
		}
		return $html . $again;
	}

	/**
	 * Video links screen: check one lesson (cached for 12 hours unless "Check again").
	 */
	public static function ajax_check() {
		check_ajax_referer( 'amk_drive_check', 'nonce' );
		if ( ! current_user_can( 'manage_amk_learning' ) ) {
			wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to do that.', 'amk-platform' ) ), 403 );
		}
		$lesson = isset( $_POST['lesson'] ) ? absint( $_POST['lesson'] ) : 0;
		if ( ! $lesson || 'amk_lesson' !== get_post_type( $lesson ) || ! current_user_can( 'edit_post', $lesson ) ) {
			wp_send_json_error( array( 'message' => __( 'Lesson not found.', 'amk-platform' ) ), 400 );
		}
		if ( 'vimeo' === AMK_Video::provider( $lesson ) ) {
			$check = empty( $_POST['force'] ) ? self::cached_vimeo_check( $lesson ) : null;
			$check = $check ? $check : self::vimeo_check( $lesson );
			wp_send_json_success( array( 'html' => self::vimeo_status_html( $lesson, $check ) ) );
		}
		$check = empty( $_POST['force'] ) ? self::cached_check( $lesson ) : null;
		if ( ! $check && 'drive' === AMK_Video::provider( $lesson ) && self::key() ) {
			$check = self::check( $lesson );
		}
		wp_send_json_success( array( 'html' => self::status_html( $lesson, $check ) ) );
	}

	/**
	 * AMK Settings → Video → "Test key": checks one lesson's video with the typed (or the saved) key.
	 */
	public static function ajax_test() {
		check_ajax_referer( 'amk_drive_test', 'nonce' );
		if ( ! current_user_can( 'manage_amk_settings' ) ) {
			wp_send_json_error( array( 'html' => esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ) ), 403 );
		}
		$typed  = isset( $_POST['key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['key'] ) ) ) : '';
		$key    = ( '' !== $typed && current_user_can( 'manage_options' ) ) ? $typed : self::key();
		$lesson = isset( $_POST['lesson'] ) ? absint( $_POST['lesson'] ) : 0;
		if ( '' === $key ) {
			wp_send_json_error( array( 'html' => esc_html__( 'Paste the API key first (or save it), then test.', 'amk-platform' ) ) );
		}
		if ( ! $lesson || 'amk_lesson' !== get_post_type( $lesson ) || 'drive' !== AMK_Video::provider( $lesson ) || ! AMK_Video::has_video( $lesson ) ) {
			wp_send_json_error( array( 'html' => esc_html__( 'Choose a lesson that has a Google Drive video.', 'amk-platform' ) ) );
		}
		// Store the result only when it was made with the saved key.
		$r = self::check( $lesson, $key, $key === self::key() );
		if ( 'custom' === $r['status'] ) {
			$html = '<p class="amk-ok"><strong>✓ ' . esc_html__( 'The key works.', 'amk-platform' ) . '</strong> ' . esc_html(
				sprintf(
					/* translators: 1: file name, 2: file type */
					__( 'Google let the AMK player read "%1$s" (%2$s), so this lesson will use the AMK player.', 'amk-platform' ),
					$r['name'],
					$r['mime']
				)
			) . '</p>';
			if ( 'not_mp4' === $r['warn'] ) {
				$html .= '<p class="amk-player-warn">⚠ ' . esc_html__( 'This file is not an MP4: it may not play in every browser. Where it does not, the Drive player takes over by itself.', 'amk-platform' ) . '</p>';
			}
			if ( $typed && $key !== self::key() ) {
				$html .= '<p>' . esc_html__( 'Now save the settings so the website uses this key.', 'amk-platform' ) . '</p>';
			}
		} else {
			$key_level = in_array( $r['code'], array( 'key_invalid', 'key_missing', 'referrer_blocked', 'api_blocked', 'api_disabled' ), true );
			$html      = '<p class="amk-no"><strong>✗ ' . esc_html( $key_level ? __( 'The key does not work yet.', 'amk-platform' ) : __( 'The key works, but this video cannot use the AMK player.', 'amk-platform' ) ) . '</strong></p><p>' . esc_html( $r['message'] ) . '</p>';
			if ( ! $key_level ) {
				$html .= '<p>' . esc_html__( 'Visitors still see the video: the Drive player is used for it.', 'amk-platform' ) . '</p>';
			}
		}
		wp_send_json_success(
			array(
				'html'   => $html,
				'status' => $r['status'],
				'code'   => $r['code'],
			)
		);
	}

	/**
	 * Lessons with a Drive video (for the Test key list).
	 *
	 * @return WP_Post[]
	 */
	public static function drive_lessons() {
		return get_posts(
			array(
				'post_type'      => 'amk_lesson',
				'post_status'    => array( 'publish', 'draft', 'private', 'pending', 'future' ),
				'posts_per_page' => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation' => 'AND',
					array(
						'key'   => '_amk_video_provider',
						'value' => 'drive',
					),
					array(
						'key'     => '_amk_video',
						'value'   => '',
						'compare' => '!=',
					),
				),
			)
		);
	}
}
