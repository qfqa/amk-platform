<?php
/**
 * Watch-time tracking (1.2.0): which parts of each lesson video a student really watched.
 *
 * Players with an API (the AMK player for YouTube, Vimeo and Google Drive, and Bunny Stream's player)
 * report the parts played as ranges of seconds. The server merges them into one list of watched ranges per
 * student and lesson, so seeking forward never counts and watching again is never counted twice, and it
 * works out the percentage itself from those ranges and the lesson's length: a percentage sent by a browser
 * is never used. A heartbeat may not claim more video than could have been played in the real time since
 * the previous one (at up to 2× speed), and a heartbeat sent again is ignored.
 *
 * Google Drive's own player (and YouTube's, when the AMK player is off) tells the page nothing, so for those
 * lessons only the time the lesson page was open and visible is counted, and it is always labelled
 * "Estimated".
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Watch tracking.
 */
class AMK_Watch {

	const TABLE       = 'amk_watch';
	const MAX_RATE    = 2;      // Playback up to 2× counts as watched.
	const SLACK       = 5;      // Seconds of leeway per heartbeat (timers are not exact).
	const MAX_ELAPSED = 1800;   // Real time one heartbeat may cover (30 minutes).
	const MAX_LENGTH  = 21600;  // Longest video counted when the length is not known (6 hours).
	const MAX_RANGES  = 400;    // Ranges kept per student and lesson (merged, so normally a handful).
	const SESSION_TTL = 21600;  // A page session ends after 6 hours without a heartbeat.
	const RATE_MAX    = 900;    // Heartbeats per user per hour.

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_amk_watch', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_amk_watch', array( __CLASS__, 'ajax' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'cleanup_post' ) );
		add_action( 'deleted_user', array( __CLASS__, 'cleanup_user' ) );
		add_action( 'amk_meta_saved', array( __CLASS__, 'meta_saved' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
	}

	/* ---------------------------------------------------------------------
	 * Lesson length
	 * ------------------------------------------------------------------- */

	/**
	 * Seconds in a typed length: "1:02:03", "12:30", "45", "1h 2m 3s", "12 min". 0 when not a length.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function parse_duration( $text ) {
		$text = strtolower( trim( (string) $text ) );
		if ( '' === $text ) {
			return 0;
		}
		if ( preg_match( '/^(\d{1,3}):([0-5]?\d):([0-5]\d)$/', $text, $m ) ) {
			return (int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3];
		}
		if ( preg_match( '/^(\d{1,4}):([0-5]\d)$/', $text, $m ) ) {
			return (int) $m[1] * 60 + (int) $m[2];
		}
		if ( preg_match( '/^\d{1,5}$/', $text ) ) {
			return (int) $text;
		}
		if ( preg_match( '/^(?:(\d+)\s*h(?:ours?|rs?)?)?\s*(?:(\d+)\s*m(?:in(?:ute)?s?)?)?\s*(?:(\d+)\s*s(?:ec(?:ond)?s?)?)?$/', $text, $m ) && '' !== trim( $text ) ) {
			$s = ( isset( $m[1] ) ? (int) $m[1] : 0 ) * 3600 + ( isset( $m[2] ) ? (int) $m[2] : 0 ) * 60 + ( isset( $m[3] ) ? (int) $m[3] : 0 );
			return $s;
		}
		return 0;
	}

	/**
	 * "1:02:03" or "12:30".
	 *
	 * @param int $s Seconds.
	 * @return string
	 */
	public static function clock( $s ) {
		$s = max( 0, (int) $s );
		$h = (int) floor( $s / 3600 );
		$m = (int) floor( ( $s % 3600 ) / 60 );
		$r = $s % 60;
		return $h ? sprintf( '%d:%02d:%02d', $h, $m, $r ) : sprintf( '%d:%02d', $m, $r );
	}

	/**
	 * "1 h 20 min" (course totals).
	 *
	 * @param int $s Seconds.
	 * @return string
	 */
	public static function words( $s ) {
		$m = (int) round( max( 0, (int) $s ) / 60 );
		if ( $m < 60 ) {
			/* translators: %d minutes */
			return sprintf( __( '%d min', 'amk-platform' ), max( 1, $m ) );
		}
		if ( $m % 60 ) {
			/* translators: 1 hours 2 minutes */
			return sprintf( __( '%1$d h %2$d min', 'amk-platform' ), floor( $m / 60 ), $m % 60 );
		}
		/* translators: %d hours */
		return sprintf( __( '%d h', 'amk-platform' ), floor( $m / 60 ) );
	}

	/**
	 * A lesson's length in seconds (0 = not known).
	 *
	 * @param int $lesson Lesson.
	 * @return int
	 */
	public static function duration( $lesson ) {
		$s = get_post_meta( $lesson, '_amk_duration_s', true );
		if ( '' !== $s && null !== $s ) {
			return max( 0, (int) $s );
		}
		$text = (string) get_post_meta( $lesson, '_amk_duration', true );
		return amk_has_placeholder( $text ) ? 0 : self::parse_duration( $text );
	}

	/**
	 * Where the length came from: manual, vimeo, youtube, bunny, player or ''.
	 *
	 * @param int $lesson Lesson.
	 * @return string
	 */
	public static function duration_source( $lesson ) {
		$src = (string) get_post_meta( $lesson, '_amk_duration_src', true );
		if ( '' === $src && self::duration( $lesson ) ) {
			return 'manual';
		}
		return $src;
	}

	/**
	 * Save a lesson's length.
	 *
	 * @param int    $lesson  Lesson.
	 * @param int    $seconds Seconds (0 clears it).
	 * @param string $src     manual|vimeo|youtube|bunny|player.
	 */
	public static function set_duration( $lesson, $seconds, $src ) {
		$seconds = max( 0, min( (int) $seconds, 24 * 3600 - 1 ) );
		if ( ! $seconds ) {
			delete_post_meta( $lesson, '_amk_duration_s' );
			delete_post_meta( $lesson, '_amk_duration_src' );
			update_post_meta( $lesson, '_amk_duration', '' );
			return;
		}
		update_post_meta( $lesson, '_amk_duration_s', $seconds );
		update_post_meta( $lesson, '_amk_duration_src', sanitize_key( $src ) );
		update_post_meta( $lesson, '_amk_duration', self::clock( $seconds ) );
		delete_post_meta( $lesson, '_amk_duration_reported' );
	}

	/**
	 * After the Details box is saved: the "Video playback time" fields (hours, minutes, seconds).
	 *
	 * @param int     $post_id Post.
	 * @param WP_Post $post    Post.
	 */
	public static function meta_saved( $post_id, $post ) {
		if ( 'amk_lesson' !== $post->post_type ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification -- AMK_CPTs::save checked the nonce and capability.
		if ( ! isset( $_POST['_amk_dur_h'], $_POST['_amk_dur_m'], $_POST['_amk_dur_s'] ) ) {
			return;
		}
		$r = self::parse_hms( wp_unslash( $_POST['_amk_dur_h'] ), wp_unslash( $_POST['_amk_dur_m'] ), wp_unslash( $_POST['_amk_dur_s'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- numbers checked in parse_hms().
		// phpcs:enable
		if ( is_wp_error( $r ) ) {
			set_transient( 'amk_duration_error_' . get_current_user_id(), $r->get_error_message(), 120 );
			return;
		}
		if ( $r === self::duration( $post_id ) ) {
			// Unchanged (also a length fetched from the provider, shown in the fields): keep it as it is.
			if ( ! $r ) {
				self::fetch_duration( $post_id );
			}
			return;
		}
		self::set_duration( $post_id, $r, 'manual' );
		if ( ! $r ) {
			// Emptied: fetch it from the provider where possible.
			delete_post_meta( $post_id, '_amk_duration_tried' );
			self::fetch_duration( $post_id );
		}
	}

	/**
	 * The "Video playback time" fields on the lesson screen: hours, minutes, seconds.
	 *
	 * @param int    $lesson Lesson.
	 * @param string $id     Id of the first field (its label points to it).
	 * @return string HTML
	 */
	public static function duration_fields( $lesson, $id ) {
		$s    = self::duration( $lesson );
		$vals = $s ? array( (int) floor( $s / 3600 ), (int) floor( ( $s % 3600 ) / 60 ), $s % 60 ) : array( '', '', '' );
		$html = '<span class="amk-hms" role="group" aria-label="' . esc_attr__( 'Video playback time', 'amk-platform' ) . '">';
		foreach ( array( 'h' => __( 'HH', 'amk-platform' ), 'm' => __( 'MM', 'amk-platform' ), 's' => __( 'SS', 'amk-platform' ) ) as $k => $ph ) {
			$i     = array_search( $k, array( 'h', 'm', 's' ), true );
			$names = array(
				'h' => __( 'Hours', 'amk-platform' ),
				'm' => __( 'Minutes', 'amk-platform' ),
				's' => __( 'Seconds', 'amk-platform' ),
			);
			$val   = '' === $vals[ $i ] ? '' : ( 'h' === $k ? (string) $vals[ $i ] : sprintf( '%02d', $vals[ $i ] ) );
			$html .= ( $i ? '<span aria-hidden="true">:</span>' : '' ) . '<input type="text" inputmode="numeric" pattern="[0-9]{1,2}" maxlength="2" size="2" class="small-text" ' . ( 0 === $i ? 'id="' . esc_attr( $id ) . '" ' : '' ) . 'name="_amk_dur_' . esc_attr( $k ) . '" value="' . esc_attr( $val ) . '" placeholder="' . esc_attr( $ph ) . '" aria-label="' . esc_attr( $names[ $k ] ) . '">';
		}
		$html .= '</span>';
		$src   = self::duration_source( $lesson );
		$from  = array(
			'vimeo'   => __( 'read from Vimeo', 'amk-platform' ),
			'youtube' => __( 'read from YouTube', 'amk-platform' ),
			'bunny'   => __( 'read from Bunny Stream', 'amk-platform' ),
			'player'  => __( 'reported by the video player', 'amk-platform' ),
		);
		/* translators: %s where the length came from */
		$auto  = __( 'Filled in automatically (%s). Type a different time to replace it.', 'amk-platform' );
		$note  = isset( $from[ $src ] ) && $s
			? sprintf( $auto, $from[ $src ] )
			: __( 'HH:MM:SS, for example 00:19:30. Needed for watch tracking with Google Drive; Vimeo, YouTube and Bunny lengths are filled in automatically where possible (leave empty).', 'amk-platform' );
		return $html . '<p class="description">' . esc_html( $note ) . '</p>';
	}

	/**
	 * A "Video playback time" that could not be saved.
	 */
	public static function admin_notice() {
		$key = 'amk_duration_error_' . get_current_user_id();
		$msg = get_transient( $key );
		if ( $msg ) {
			delete_transient( $key );
			echo '<div class="notice notice-error"><p>' . esc_html( $msg ) . '</p></div>';
		}
	}

	/**
	 * Hours, minutes and seconds from the three fields. 0 when all are empty.
	 *
	 * @param mixed $h Hours.
	 * @param mixed $m Minutes.
	 * @param mixed $s Seconds.
	 * @return int|WP_Error
	 */
	public static function parse_hms( $h, $m, $s ) {
		$parts = array( trim( (string) $h ), trim( (string) $m ), trim( (string) $s ) );
		if ( '' === implode( '', $parts ) ) {
			return 0;
		}
		foreach ( $parts as $p ) {
			if ( '' !== $p && ! preg_match( '/^\d{1,2}$/', $p ) ) {
				return new WP_Error( 'amk_duration', __( 'Video playback time: use whole numbers only (hours, minutes, seconds).', 'amk-platform' ) );
			}
		}
		list( $hh, $mm, $ss ) = array_map( 'intval', $parts );
		if ( $hh > 23 || $mm > 59 || $ss > 59 ) {
			return new WP_Error( 'amk_duration', __( 'Video playback time: minutes and seconds go up to 59, hours up to 23.', 'amk-platform' ) );
		}
		$total = $hh * 3600 + $mm * 60 + $ss;
		if ( ! $total ) {
			return 0;
		}
		return $total;
	}

	/**
	 * Fetch a lesson's length from its provider (Vimeo: oEmbed; YouTube: the YouTube Data API with the
	 * Google API key; Bunny Stream: its video API with the Bunny API key). A length typed by hand is kept.
	 * Google Drive lengths are typed by hand.
	 *
	 * @param int  $lesson Lesson.
	 * @param bool $force  Ask again even after a recent failure.
	 * @return int Seconds (0 = not found).
	 */
	public static function fetch_duration( $lesson, $force = false ) {
		if ( 'manual' === self::duration_source( $lesson ) && self::duration( $lesson ) ) {
			return self::duration( $lesson );
		}
		if ( ! AMK_Video::has_video( $lesson ) ) {
			return 0;
		}
		$provider = AMK_Video::provider( $lesson );
		$tried    = (int) get_post_meta( $lesson, '_amk_duration_tried', true );
		if ( ! $force && $tried > time() - HOUR_IN_SECONDS ) {
			return self::duration( $lesson );
		}
		$s = 0;
		switch ( $provider ) {
			case 'vimeo':
				$meta = AMK_Player::vimeo_meta( $lesson, $force );
				$s    = ! empty( $meta['duration'] ) ? (int) $meta['duration'] : 0;
				break;
			case 'youtube':
				$s = self::youtube_duration( (string) get_post_meta( $lesson, '_amk_video', true ) );
				break;
			case 'bunny':
				list( $lib, $vid ) = array_pad( explode( '/', (string) get_post_meta( $lesson, '_amk_video', true ) ), 2, '' );
				$s                 = self::bunny_duration( $lib, $vid );
				break;
		}
		update_post_meta( $lesson, '_amk_duration_tried', time() );
		if ( $s > 0 ) {
			self::set_duration( $lesson, $s, $provider );
			return $s;
		}
		return self::duration( $lesson );
	}

	/**
	 * "PT1H2M3S" → 3723.
	 *
	 * @param string $iso ISO 8601 duration.
	 * @return int
	 */
	public static function iso_seconds( $iso ) {
		if ( ! preg_match( '/^P(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/', (string) $iso, $m ) ) {
			return 0;
		}
		return ( isset( $m[1] ) ? (int) $m[1] : 0 ) * 86400 + ( isset( $m[2] ) ? (int) $m[2] : 0 ) * 3600 + ( isset( $m[3] ) ? (int) $m[3] : 0 ) * 60 + ( isset( $m[4] ) ? (int) $m[4] : 0 );
	}

	/**
	 * A YouTube video's length through the YouTube Data API (needs the Google API key from AMK Settings →
	 * Video, with "YouTube Data API v3" switched on for it). 0 without a key or on any error.
	 *
	 * @param string $id Video id.
	 * @return int
	 */
	public static function youtube_duration( $id ) {
		$key = AMK_Player::key();
		if ( '' === $key || ! preg_match( '/^[A-Za-z0-9_-]{11}$/', (string) $id ) ) {
			return 0;
		}
		$res = wp_remote_get(
			'https://www.googleapis.com/youtube/v3/videos?part=contentDetails&id=' . rawurlencode( $id ) . '&key=' . rawurlencode( $key ),
			array(
				'timeout'             => 5,
				'limit_response_size' => 65536,
				'headers'             => array( 'Referer' => home_url( '/' ) ),
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return 0;
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$iso  = isset( $body['items'][0]['contentDetails']['duration'] ) ? (string) $body['items'][0]['contentDetails']['duration'] : '';
		return self::iso_seconds( $iso );
	}

	/**
	 * A Bunny Stream video's length (needs the Bunny Stream API key from AMK Settings → Video).
	 *
	 * @param string $library Library id.
	 * @param string $video   Video id.
	 * @return int
	 */
	public static function bunny_duration( $library, $video ) {
		$key = trim( (string) amk_setting( 'bunny_api_key' ) );
		if ( '' === $key || ! preg_match( '/^\d+$/', (string) $library ) || ! preg_match( '/^[a-f0-9-]{36}$/i', (string) $video ) ) {
			return 0;
		}
		$res = wp_remote_get(
			'https://video.bunnycdn.com/library/' . rawurlencode( $library ) . '/videos/' . rawurlencode( strtolower( $video ) ),
			array(
				'timeout'             => 5,
				'limit_response_size' => 131072,
				'headers'             => array(
					'AccessKey' => $key,
					'Accept'    => 'application/json',
				),
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return 0;
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		return isset( $body['length'] ) ? max( 0, (int) round( (float) $body['length'] ) ) : 0;
	}

	/**
	 * A length reported by a player (YouTube, Bunny, Vimeo when oEmbed had none). It is only saved when
	 * someone who can edit the lesson reports it, or when two different students' players report the same
	 * length (within 2 seconds): one student's browser alone cannot change how long a lesson is.
	 *
	 * @param int   $uid    User.
	 * @param int   $lesson Lesson.
	 * @param float $secs   Reported length.
	 * @return bool Saved.
	 */
	public static function report_duration( $uid, $lesson, $secs ) {
		$secs = (int) round( (float) $secs );
		if ( $secs < 1 || $secs > 24 * 3600 - 1 || self::duration( $lesson ) || 'drive' === AMK_Video::provider( $lesson ) ) {
			return false;
		}
		if ( user_can( $uid, 'edit_post', $lesson ) ) {
			self::set_duration( $lesson, $secs, 'player' );
			return true;
		}
		$seen = get_post_meta( $lesson, '_amk_duration_reported', true );
		$seen = is_array( $seen ) ? $seen : array();
		foreach ( $seen as $other => $s ) {
			if ( (int) $other !== (int) $uid && abs( (int) $s - $secs ) <= 2 ) {
				self::set_duration( $lesson, (int) round( ( (int) $s + $secs ) / 2 ), 'player' );
				return true;
			}
		}
		$seen[ (int) $uid ] = $secs;
		update_post_meta( $lesson, '_amk_duration_reported', array_slice( $seen, -20, null, true ) );
		return false;
	}

	/**
	 * Video links screen: the lesson's length, or what to do when it is missing.
	 *
	 * @param int $lesson Lesson.
	 * @return string HTML
	 */
	public static function length_html( $lesson ) {
		if ( ! AMK_Video::has_video( $lesson ) ) {
			return '';
		}
		$len = self::duration( $lesson );
		if ( $len ) {
			$src  = self::duration_source( $lesson );
			$from = array(
				'manual'  => __( 'typed on the lesson', 'amk-platform' ),
				'vimeo'   => __( 'from Vimeo', 'amk-platform' ),
				'youtube' => __( 'from YouTube', 'amk-platform' ),
				'bunny'   => __( 'from Bunny Stream', 'amk-platform' ),
				'player'  => __( 'from the video player', 'amk-platform' ),
			);
			/* translators: 1 length 2 where it came from */
			return '<div class="amk-length">' . esc_html( sprintf( __( 'Length %1$s (%2$s)', 'amk-platform' ), self::clock( $len ), isset( $from[ $src ] ) ? $from[ $src ] : $src ) ) . '</div>';
		}
		$edit = get_edit_post_link( $lesson );
		switch ( AMK_Video::provider( $lesson ) ) {
			case 'drive':
				$text = __( 'No length: type the "Video playback time" on the lesson. Watch tracking needs it to work out the percentage.', 'amk-platform' );
				break;
			case 'youtube':
				$text = __( 'Length not known yet: it is filled in when you play the lesson once (or two students do), or straight away with the Google API key and "YouTube Data API v3" switched on. You can also type it on the lesson.', 'amk-platform' );
				break;
			case 'bunny':
				$text = __( 'Length not known yet: add the Bunny Stream API key (AMK Settings → Video), play the lesson once, or type it on the lesson.', 'amk-platform' );
				break;
			default:
				$text = __( 'Length not known yet: Vimeo did not give it. Type it on the lesson.', 'amk-platform' );
		}
		return '<div class="amk-length amk-length--missing" data-amk-length-missing>⚠️ ' . esc_html( $text ) . ( $edit ? ' <a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit lesson', 'amk-platform' ) . '</a>' : '' ) . '</div>';
	}

	/**
	 * Lessons with a Google Drive video and no length.
	 *
	 * @return int
	 */
	public static function drive_without_length() {
		$n   = 0;
		$ids = get_posts(
			array(
				'post_type'      => 'amk_lesson',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_amk_video_provider', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => 'drive', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $ids as $id ) {
			if ( AMK_Video::has_video( $id ) && ! self::duration( $id ) ) {
				$n++;
			}
		}
		return $n;
	}

	/**
	 * Can this lesson's player report what was played (an API)? Bunny Stream's player does (Player.js);
	 * Google Drive's and YouTube's own players do not (only the AMK player does).
	 *
	 * @param int $lesson Lesson.
	 * @return string 'api', 'estimate' or '' (no video).
	 */
	public static function kind( $lesson ) {
		if ( ! AMK_Video::has_video( $lesson ) ) {
			return '';
		}
		$provider = AMK_Video::provider( $lesson );
		if ( 'bunny' === $provider || '' !== AMK_Player::mode( $lesson, $provider ) ) {
			return 'api';
		}
		return 'estimate';
	}

	/* ---------------------------------------------------------------------
	 * Rules (AMK Settings → Learning, per course override)
	 * ------------------------------------------------------------------- */

	/**
	 * Completion rules for a course.
	 *
	 * @param int $course Course (0 = site rules).
	 * @return array min, lock_complete, lock_next, no_skip, muted, drive_manual
	 */
	public static function rules( $course = 0 ) {
		$min   = (int) amk_setting( 'watch_min_pct', 90 );
		$rules = array(
			'min'           => $min >= 1 && $min <= 100 ? $min : 90,
			'lock_complete' => '1' === (string) amk_setting( 'watch_lock_complete', '1' ),
			'lock_next'     => '1' === (string) amk_setting( 'watch_lock_next', '0' ),
			'no_skip'       => '1' === (string) amk_setting( 'watch_no_skip', '0' ),
			'muted'         => '1' === (string) amk_setting( 'watch_muted', '0' ),
			'drive_manual'  => '1' === (string) amk_setting( 'watch_drive_manual', '0' ),
		);
		if ( $course ) {
			$cmin = trim( (string) get_post_meta( $course, '_amk_watch_min', true ) );
			if ( '' !== $cmin && (int) $cmin >= 1 && (int) $cmin <= 100 ) {
				$rules['min'] = (int) $cmin;
			}
			foreach ( array( 'lock_complete', 'lock_next', 'no_skip' ) as $k ) {
				$v = (string) get_post_meta( $course, '_amk_watch_' . $k, true );
				if ( 'on' === $v || 'off' === $v ) {
					$rules[ $k ] = 'on' === $v;
				}
			}
		}
		return $rules;
	}

	/**
	 * Options of the per-course rule selects.
	 *
	 * @return array
	 */
	public static function override_options() {
		return array(
			''    => __( 'Use AMK Settings → Learning', 'amk-platform' ),
			'on'  => __( 'On for this course', 'amk-platform' ),
			'off' => __( 'Off for this course', 'amk-platform' ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Ranges
	 * ------------------------------------------------------------------- */

	/**
	 * Sort and merge ranges ([start, end] in whole seconds). Touching ranges become one.
	 *
	 * @param array $ranges Ranges.
	 * @return array
	 */
	public static function merge( $ranges ) {
		$list = array();
		foreach ( (array) $ranges as $r ) {
			if ( is_array( $r ) && 2 === count( $r ) && is_numeric( $r[0] ) && is_numeric( $r[1] ) ) {
				$a = (int) $r[0];
				$b = (int) $r[1];
				if ( $b > $a && $a >= 0 ) {
					$list[] = array( $a, $b );
				}
			}
		}
		usort(
			$list,
			function ( $x, $y ) {
				return $x[0] === $y[0] ? $x[1] - $y[1] : $x[0] - $y[0];
			}
		);
		$out = array();
		foreach ( $list as $r ) {
			$n = count( $out );
			if ( $n && $r[0] <= $out[ $n - 1 ][1] ) {
				$out[ $n - 1 ][1] = max( $out[ $n - 1 ][1], $r[1] );
			} else {
				$out[] = $r;
			}
		}
		return $out;
	}

	/**
	 * Seconds covered by merged ranges.
	 *
	 * @param array $ranges Merged ranges.
	 * @return int
	 */
	public static function total( $ranges ) {
		$t = 0;
		foreach ( (array) $ranges as $r ) {
			$t += max( 0, (int) $r[1] - (int) $r[0] );
		}
		return $t;
	}

	/**
	 * The furthest point watched.
	 *
	 * @param array $ranges Merged ranges.
	 * @return int
	 */
	public static function furthest( $ranges ) {
		$f = 0;
		foreach ( (array) $ranges as $r ) {
			$f = max( $f, (int) $r[1] );
		}
		return $f;
	}

	/**
	 * Ranges sent by a browser: numbers only, rounded to whole seconds (start down, end up only when it is
	 * within 0.5 s, so nothing grows), inside 0 … length. At most 200.
	 *
	 * @param mixed $raw    Decoded JSON.
	 * @param int   $length Lesson length (0 = not known).
	 * @return array Unmerged, in the order sent.
	 */
	public static function clean_ranges( $raw, $length ) {
		$max = $length ? $length : self::MAX_LENGTH;
		$out = array();
		foreach ( array_slice( is_array( $raw ) ? $raw : array(), 0, 200 ) as $r ) {
			if ( ! is_array( $r ) || count( $r ) < 2 || ! is_numeric( $r[0] ) || ! is_numeric( $r[1] ) ) {
				continue;
			}
			$a = max( 0, (int) round( (float) $r[0] ) );
			$b = min( $max, (int) round( (float) $r[1] ) );
			if ( $b > $a ) {
				$out[] = array( $a, $b );
			}
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Stored rows
	 * ------------------------------------------------------------------- */

	/**
	 * A student's row for a lesson (defaults when there is none).
	 *
	 * @param int $uid    User.
	 * @param int $lesson Lesson.
	 * @return array
	 */
	public static function get( $uid, $lesson ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}amk_watch WHERE user_id = %d AND lesson_id = %d", $uid, $lesson ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return self::row( $row, $uid, $lesson );
	}

	/**
	 * A student's rows for a course (or every course), by lesson id.
	 *
	 * @param int $uid    User.
	 * @param int $course Course (0 = all).
	 * @return array
	 */
	public static function rows_for( $uid, $course = 0 ) {
		global $wpdb;
		$t = $wpdb->prefix . self::TABLE;
		if ( $course ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE user_id = %d AND course_id = %d", $uid, $course ), ARRAY_A ); // phpcs:ignore WordPress.DB
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE user_id = %d", $uid ), ARRAY_A ); // phpcs:ignore WordPress.DB
		}
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['lesson_id'] ] = self::row( $r );
		}
		return $out;
	}

	/**
	 * A database row as an array with decoded ranges.
	 *
	 * @param array|null $row    Row.
	 * @param int        $uid    User.
	 * @param int        $lesson Lesson.
	 * @return array
	 */
	public static function row( $row, $uid = 0, $lesson = 0 ) {
		$out = array(
			'exists'            => (bool) $row,
			'user_id'           => $row ? (int) $row['user_id'] : (int) $uid,
			'lesson_id'         => $row ? (int) $row['lesson_id'] : (int) $lesson,
			'course_id'         => $row ? (int) $row['course_id'] : (int) AMK_LMS::course_of( $lesson ),
			'ranges'            => array(),
			'watched_seconds'   => $row ? (int) $row['watched_seconds'] : 0,
			'est_seconds'       => $row ? (int) $row['est_seconds'] : 0,
			'percent'           => $row ? (int) $row['percent'] : 0,
			'last_position'     => $row ? (int) $row['last_position'] : 0,
			'duration'          => $row ? (int) $row['duration'] : 0,
			'estimated'         => $row ? (bool) $row['estimated'] : false,
			'sessions'          => array(),
			'first_watched'     => $row ? $row['first_watched'] : null,
			'last_watched'      => $row ? $row['last_watched'] : null,
			'completed_at'      => $row ? $row['completed_at'] : null,
			'completion_method' => $row ? (string) $row['completion_method'] : '',
		);
		if ( $row ) {
			$r             = json_decode( (string) $row['watched_ranges'], true );
			$out['ranges'] = self::merge( is_array( $r ) ? $r : array() );
			$s             = json_decode( (string) $row['sessions'], true );
			$out['sessions'] = is_array( $s ) ? $s : array();
		}
		return $out;
	}

	/**
	 * Save a row.
	 *
	 * @param array $w Row (as from get()).
	 */
	public static function put( $w ) {
		global $wpdb;
		$data = array(
			'user_id'           => (int) $w['user_id'],
			'lesson_id'         => (int) $w['lesson_id'],
			'course_id'         => (int) $w['course_id'],
			'watched_ranges'    => wp_json_encode( array_slice( $w['ranges'], 0, self::MAX_RANGES ) ),
			'watched_seconds'   => (int) $w['watched_seconds'],
			'est_seconds'       => (int) $w['est_seconds'],
			'percent'           => (int) $w['percent'],
			'last_position'     => (int) $w['last_position'],
			'duration'          => (int) $w['duration'],
			'estimated'         => $w['estimated'] ? 1 : 0,
			'sessions'          => wp_json_encode( $w['sessions'] ),
			'first_watched'     => $w['first_watched'],
			'last_watched'      => $w['last_watched'],
			'completed_at'      => $w['completed_at'],
			'completion_method' => (string) $w['completion_method'],
		);
		if ( $w['exists'] ) {
			$wpdb->update( $wpdb->prefix . self::TABLE, $data, array( 'user_id' => $data['user_id'], 'lesson_id' => $data['lesson_id'] ) ); // phpcs:ignore WordPress.DB
		} else {
			$wpdb->insert( $wpdb->prefix . self::TABLE, $data ); // phpcs:ignore WordPress.DB
		}
	}

	/**
	 * Work out watched seconds and the percentage again (from the ranges, never from a browser's number).
	 *
	 * @param array $w      Row.
	 * @param int   $length Lesson length.
	 * @return array
	 */
	public static function recount( $w, $length ) {
		$w['duration']        = (int) $length;
		$seconds              = self::total( $w['ranges'] ) + (int) $w['est_seconds'];
		$w['watched_seconds'] = $length ? min( $seconds, $length ) : min( $seconds, self::MAX_LENGTH );
		$w['estimated']       = $w['est_seconds'] > 0;
		$w['percent']         = $length ? (int) min( 100, floor( $w['watched_seconds'] * 100 / $length ) ) : 0;
		if ( $length && $w['watched_seconds'] >= $length - 1 ) {
			$w['percent'] = 100;
		}
		return $w;
	}

	/**
	 * Earlier Vimeo progress (1.1.0, kept in user meta in hundredths of the video) becomes ranges.
	 *
	 * @param int $uid    User.
	 * @param int $lesson Lesson.
	 * @param int $length Lesson length.
	 * @return array|null Ranges and position, or null.
	 */
	private static function from_vimeo( $uid, $lesson, $length ) {
		$p = AMK_Player::vimeo_progress( $uid, $lesson );
		$d = $length ? $length : ( $p ? (int) $p['dur'] : 0 );
		if ( ! $p || ! $d ) {
			return null;
		}
		$ranges = array();
		for ( $k = 0; $k < 100; $k++ ) {
			if ( '1' === $p['seen'][ $k ] ) {
				$ranges[] = array( (int) floor( $k * $d / 100 ), (int) floor( ( $k + 1 ) * $d / 100 ) );
			}
		}
		return array(
			'ranges' => self::merge( $ranges ),
			'pos'    => (int) $p['pos'],
		);
	}

	/* ---------------------------------------------------------------------
	 * Heartbeats
	 * ------------------------------------------------------------------- */

	/**
	 * Start a page session: returns a session id the page sends with each heartbeat.
	 *
	 * @param int      $uid    User.
	 * @param int      $lesson Lesson.
	 * @param int|null $now    Time (tests).
	 * @return array State (with 'sid').
	 */
	public static function start( $uid, $lesson, $now = null ) {
		$now    = null === $now ? time() : (int) $now;
		$length = self::duration( $lesson );
		$w      = self::get( $uid, $lesson );
		if ( ! $w['exists'] && 'vimeo' === AMK_Video::provider( $lesson ) ) {
			$old = self::from_vimeo( $uid, $lesson, $length );
			if ( $old ) {
				$w['ranges']        = $old['ranges'];
				$w['last_position'] = $old['pos'];
				$w['first_watched'] = gmdate( 'Y-m-d H:i:s', $now );
				$w['last_watched']  = gmdate( 'Y-m-d H:i:s', $now );
			}
		}
		// Sessions older than 6 hours end; at most 5 open pages (tabs) are kept.
		$sessions = array();
		foreach ( $w['sessions'] as $sid => $s ) {
			if ( is_array( $s ) && isset( $s[1] ) && (int) $s[1] > $now - self::SESSION_TTL ) {
				$sessions[ $sid ] = $s;
			}
		}
		uasort(
			$sessions,
			function ( $a, $b ) {
				return (int) $b[1] - (int) $a[1];
			}
		);
		$sessions         = array_slice( $sessions, 0, 4, true );
		$sid              = bin2hex( random_bytes( 8 ) );
		$sessions[ $sid ] = array( 0, $now );
		$w['sessions']    = $sessions;
		$w                = self::recount( $w, $length );
		if ( ! $w['completed_at'] && in_array( (int) $lesson, AMK_LMS::completed( $uid, AMK_LMS::course_of( $lesson ) ), true ) ) {
			// Completed before watch tracking (1.2.0).
			$w['completed_at']      = gmdate( 'Y-m-d H:i:s', $now );
			$w['completion_method'] = 'legacy';
		}
		self::put( $w );
		$w['exists'] = true;
		$state        = self::state( $uid, $lesson, $w );
		$state['sid'] = $sid;
		$state['ranges'] = $w['ranges'];
		return $state;
	}

	/**
	 * One heartbeat. Ranges count at most once (merged); they may not add up to more video than could be
	 * played since this page's previous heartbeat at up to 2× speed (plus 5 s), and a heartbeat sent again
	 * (same or lower number) changes nothing. Estimated time (Drive's own player) may not be more than the
	 * real time since the previous heartbeat.
	 *
	 * @param int      $uid    User.
	 * @param int      $lesson Lesson.
	 * @param array    $args   sid, seq, ranges (array), pos, est (seconds), dur (reported length).
	 * @param int|null $now    Time (tests).
	 * @return array|WP_Error State.
	 */
	public static function beat( $uid, $lesson, $args, $now = null ) {
		$now    = null === $now ? time() : (int) $now;
		$sid    = isset( $args['sid'] ) ? preg_replace( '/[^a-f0-9]/', '', (string) $args['sid'] ) : '';
		$seq    = isset( $args['seq'] ) ? (int) $args['seq'] : 0;
		$w      = self::get( $uid, $lesson );
		if ( ! $w['exists'] || '' === $sid || ! isset( $w['sessions'][ $sid ] ) ) {
			return new WP_Error( 'session', 'session' );
		}
		$sess = $w['sessions'][ $sid ];
		if ( $seq <= (int) $sess[0] ) {
			// Sent again (or out of order): nothing changes.
			$state            = self::state( $uid, $lesson, $w );
			$state['ignored'] = 'replay';
			return $state;
		}
		if ( ! empty( $args['dur'] ) ) {
			self::report_duration( $uid, $lesson, (float) $args['dur'] );
		}
		$length  = self::duration( $lesson );
		$elapsed = max( 0, min( self::MAX_ELAPSED, $now - (int) $sess[1] ) );
		$clipped = false;
		$added   = 0;

		// Played ranges (players with an API).
		$budget = $elapsed * self::MAX_RATE + self::SLACK;
		$ranges = self::clean_ranges( isset( $args['ranges'] ) ? $args['ranges'] : array(), $length );
		$accept = array();
		foreach ( $ranges as $r ) {
			$len = $r[1] - $r[0];
			if ( $len > $budget ) {
				$clipped = true;
				if ( $budget >= 1 ) {
					$accept[] = array( $r[0], $r[0] + (int) floor( $budget ) );
				}
				break;
			}
			$budget  -= $len;
			$accept[] = $r;
		}
		if ( $accept ) {
			$before      = self::total( $w['ranges'] );
			$w['ranges'] = self::merge( array_merge( $w['ranges'], $accept ) );
			if ( count( $w['ranges'] ) > self::MAX_RANGES ) {
				$w['ranges'] = array_slice( $w['ranges'], 0, self::MAX_RANGES );
			}
			$added += self::total( $w['ranges'] ) - $before;
		}

		// Estimated time (Drive's own player): the page was open and visible.
		$est = isset( $args['est'] ) ? (int) $args['est'] : 0;
		if ( $est > 0 && in_array( AMK_Video::provider( $lesson ), array( 'drive', 'youtube' ), true ) ) {
			$allow = $elapsed + self::SLACK;
			if ( $est > $allow ) {
				$clipped = true;
				$est     = $allow;
			}
			$cap               = $length ? $length : self::MAX_LENGTH;
			$est               = max( 0, min( $est, $cap - (int) $w['est_seconds'] ) );
			$w['est_seconds'] += $est;
			$added            += $est;
		}

		if ( isset( $args['pos'] ) && is_numeric( $args['pos'] ) ) {
			$w['last_position'] = max( 0, min( (int) round( (float) $args['pos'] ), $length ? $length : self::MAX_LENGTH ) );
		}
		if ( $added > 0 ) {
			if ( ! $w['first_watched'] ) {
				$w['first_watched'] = gmdate( 'Y-m-d H:i:s', $now );
			}
			$w['last_watched'] = gmdate( 'Y-m-d H:i:s', $now );
		}
		$w['sessions'][ $sid ] = array( $seq, $now );
		$w                     = self::recount( $w, $length );
		self::put( $w );
		if ( $added > 0 ) {
			self::add_day( $uid, $lesson, $added, $est > 0, $now );
		}
		$state = self::state( $uid, $lesson, $w );
		if ( $clipped ) {
			$state['ignored'] = 'too-fast';
		}
		return $state;
	}

	/**
	 * What the page shows: watched time, percentage, whether "Mark complete" may be used, the message.
	 *
	 * @param int        $uid    User.
	 * @param int        $lesson Lesson.
	 * @param array|null $w      Row (default: the saved one).
	 * @return array
	 */
	public static function state( $uid, $lesson, $w = null ) {
		$w      = $w ? $w : self::get( $uid, $lesson );
		$length = self::duration( $lesson );
		if ( (int) $w['duration'] !== $length ) {
			$w = self::recount( $w, $length );
		}
		$course = AMK_LMS::course_of( $lesson );
		$rules  = self::rules( $course );
		$done   = in_array( (int) $lesson, AMK_LMS::completed( $uid, $course ), true );
		$kind   = self::kind( $lesson );
		return array(
			'watched'   => (int) $w['watched_seconds'],
			'duration'  => $length,
			'percent'   => (int) $w['percent'],
			'min'       => $rules['min'],
			'position'  => (int) $w['last_position'],
			'furthest'  => self::furthest( $w['ranges'] ),
			'estimated' => 'estimate' === $kind || (bool) $w['estimated'],
			'kind'      => $kind,
			'completed' => $done,
			'can'       => self::can_complete( $uid, $lesson, $w ),
			'no_skip'   => $rules['no_skip'] && 'api' === $kind,
			'muted'     => $rules['muted'],
			'lock_next' => $rules['lock_next'],
			'message'   => self::message( $w, $length, $rules, $done, $kind, AMK_Quiz::blocks( $uid, $lesson ) ),
			'quiz'      => AMK_Quiz::blocks( $uid, $lesson ),
		);
	}

	/**
	 * May the student mark the lesson complete?
	 *
	 * @param int        $uid    User.
	 * @param int        $lesson Lesson.
	 * @param array|null $w      Row.
	 * @return bool
	 */
	public static function can_complete( $uid, $lesson, $w = null ) {
		// 2.2.0: "Must pass to complete" — the quiz has to be passed as well as the watch rule.
		if ( AMK_Quiz::blocks( $uid, $lesson ) ) {
			return false;
		}
		return self::can_complete_watch( $uid, $lesson, $w );
	}

	/**
	 * Is the watch rule met (the quiz left aside)?
	 *
	 * @param int        $uid    User.
	 * @param int        $lesson Lesson.
	 * @param array|null $w      Row.
	 * @return bool
	 */
	public static function can_complete_watch( $uid, $lesson, $w = null ) {
		$rules = self::rules( AMK_LMS::course_of( $lesson ) );
		if ( ! $rules['lock_complete'] ) {
			return true;
		}
		$length = self::duration( $lesson );
		if ( ! $length || '' === self::kind( $lesson ) ) {
			// No video, or its length is not known: there is nothing to measure against.
			return true;
		}
		// "Allow manual completion for Drive lessons": Drive's own player reports nothing, and the AMK player
		// can fall back to it at any time, so this opens every Drive lesson.
		if ( $rules['drive_manual'] && ( 'estimate' === self::kind( $lesson ) || 'drive' === AMK_Video::provider( $lesson ) ) ) {
			return true;
		}
		$w = $w ? $w : self::get( $uid, $lesson );
		if ( (int) $w['duration'] !== $length ) {
			$w = self::recount( $w, $length );
		}
		return (int) $w['percent'] >= $rules['min'];
	}

	/**
	 * The friendly line under the video.
	 *
	 * @param array  $w      Row.
	 * @param int    $length Length.
	 * @param array  $rules  Rules.
	 * @param bool   $done   Completed.
	 * @param string $kind   api|estimate.
	 * @param bool   $quiz   The quiz still has to be passed ("Must pass to complete").
	 * @return string
	 */
	public static function message( $w, $length, $rules, $done, $kind, $quiz = false ) {
		$watched = (int) $w['watched_seconds'];
		$est     = 'estimate' === $kind || ! empty( $w['estimated'] );
		$locked  = $rules['lock_complete'] && ! ( $rules['drive_manual'] && ( $est || ( ! empty( $w['lesson_id'] ) && 'drive' === AMK_Video::provider( $w['lesson_id'] ) ) ) );
		if ( ! $watched && ! $done ) {
			$start = __( 'Press play: your progress is saved as you watch.', 'amk-platform' );
			if ( $length && $locked ) {
				/* translators: %d percent */
				$need_est = __( 'Keep this video open for at least %d%% of its length to complete this lesson.', 'amk-platform' );
				/* translators: %d percent */
				$need_api = __( 'Watch at least %d%% to complete this lesson.', 'amk-platform' );
				$start   .= ' ' . sprintf( $est ? $need_est : $need_api, $rules['min'] );
			}
			return $start;
		}
		if ( ! $length ) {
			if ( ! $watched ) {
				return '';
			}
			/* translators: %s time watched */
			$fmt_est = __( 'Time on this video (estimated): %s.', 'amk-platform' );
			/* translators: %s time watched */
			$fmt_api = __( 'Watched %s.', 'amk-platform' );
			return sprintf( $est ? $fmt_est : $fmt_api, self::clock( $watched ) );
		}
		/* translators: 1 time watched 2 length 3 percent */
		$fmt_est = __( 'Time on this video (estimated): %1$s of %2$s (%3$d%%).', 'amk-platform' );
		/* translators: 1 time watched 2 length 3 percent */
		$fmt_api = __( 'Watched %1$s of %2$s (%3$d%%).', 'amk-platform' );
		$line    = sprintf( $est ? $fmt_est : $fmt_api, self::clock( $watched ), self::clock( $length ), (int) $w['percent'] );
		if ( $done ) {
			return $line . ' ' . __( 'Lesson complete.', 'amk-platform' );
		}
		if ( (int) $w['percent'] >= $rules['min'] ) {
			return $line . ' ' . ( $quiz ? __( 'Now pass the quiz below to complete this lesson.', 'amk-platform' ) : __( 'You can mark this lesson complete.', 'amk-platform' ) );
		}
		if ( ! $locked ) {
			return $line;
		}
		/* translators: %d percent */
		return $line . ' ' . sprintf( $est ? __( 'Keep this video open for at least %d%% of its length to complete this lesson.', 'amk-platform' ) : __( 'Watch at least %d%% to complete this lesson.', 'amk-platform' ), $rules['min'] );
	}

	/**
	 * The box under the video: a bar and the friendly line ("Watched 14:20 of 19:30 (73%). …").
	 * amk.js keeps it up to date while the video plays.
	 *
	 * @param int $uid    User.
	 * @param int $lesson Lesson.
	 * @return string HTML
	 */
	public static function panel( $uid, $lesson ) {
		$st   = self::state( $uid, $lesson );
		$pct  = (int) $st['percent'];
		$html = '<div class="amk-watch' . ( $st['estimated'] ? ' amk-watch--estimated' : '' ) . ( $st['can'] ? ' is-ready' : '' ) . '" data-amk-watch data-amk-lesson="' . (int) $lesson . '" data-amk-nonce="' . esc_attr( wp_create_nonce( 'amk_watch' ) ) . '" data-amk-kind="' . esc_attr( $st['kind'] ) . '" data-amk-state="' . esc_attr( wp_json_encode( self::page_state( $st ) ) ) . '">';
		$html .= '<div class="amk-watch__head"><span class="amk-watch__title">' . esc_html__( 'Your progress on this video', 'amk-platform' ) . '</span>';
		if ( $st['estimated'] ) {
			$html .= '<span class="amk-watch__tag" title="' . esc_attr__( 'Google Drive\'s player does not tell the website what was played: this is the time the lesson page was open and on screen.', 'amk-platform' ) . '">' . esc_html__( 'Estimated (Drive)', 'amk-platform' ) . '</span>';
		}
		$html .= '</div>';
		if ( $st['duration'] ) {
			$html .= '<div class="amk-watch__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $pct . '" aria-label="' . esc_attr__( 'Watched', 'amk-platform' ) . '"><span data-amk-watch-bar style="width:' . $pct . '%"></span><i class="amk-watch__min" style="left:' . (int) $st['min'] . '%" aria-hidden="true"></i></div>';
		}
		$msg   = '' !== $st['message'] ? $st['message'] : __( 'Press play: your progress is saved as you watch.', 'amk-platform' );
		$html .= '<p class="amk-watch__msg" id="amk-watch-msg-' . (int) $lesson . '" role="status" aria-live="polite" data-amk-watch-msg>' . esc_html( $msg ) . '</p>';
		return $html . '</div>';
	}

	/**
	 * The part of the state the page needs before the first heartbeat (resume, skipping, the mute rule).
	 *
	 * @param array $st State.
	 * @return array
	 */
	public static function page_state( $st ) {
		return array(
			'position'  => (int) $st['position'],
			'furthest'  => (int) $st['furthest'],
			'duration'  => (int) $st['duration'],
			'percent'   => (int) $st['percent'],
			'min'       => (int) $st['min'],
			'can'       => (bool) $st['can'],
			'completed' => (bool) $st['completed'],
			'no_skip'   => (bool) $st['no_skip'],
			'muted'     => (bool) $st['muted'],
			'lock_next' => (bool) $st['lock_next'],
			'estimated' => (bool) $st['estimated'],
			'quiz'      => ! empty( $st['quiz'] ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Completion
	 * ------------------------------------------------------------------- */

	/**
	 * Mark a lesson complete (or not) and record how.
	 *
	 * @param int    $uid    User.
	 * @param int    $lesson Lesson.
	 * @param bool   $done   Complete.
	 * @param string $method student|admin.
	 */
	public static function set_complete( $uid, $lesson, $done, $method = 'student' ) {
		AMK_LMS::set_complete( $uid, $lesson, $done );
		$w = self::get( $uid, $lesson );
		if ( $done ) {
			$w['completed_at']      = current_time( 'mysql', true );
			$w['completion_method'] = sanitize_key( $method );
		} else {
			$w['completed_at']      = null;
			$w['completion_method'] = '';
		}
		$w = self::recount( $w, self::duration( $lesson ) );
		self::put( $w );
	}

	/**
	 * Forget a student's progress on a lesson (watched parts, position, completion).
	 *
	 * @param int $uid    User.
	 * @param int $lesson Lesson.
	 */
	public static function reset( $uid, $lesson ) {
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . self::TABLE, array( 'user_id' => (int) $uid, 'lesson_id' => (int) $lesson ), array( '%d', '%d' ) ); // phpcs:ignore WordPress.DB
		$wpdb->delete( $wpdb->prefix . 'amk_watch_day', array( 'user_id' => (int) $uid, 'lesson_id' => (int) $lesson ), array( '%d', '%d' ) ); // phpcs:ignore WordPress.DB
		AMK_LMS::set_complete( $uid, $lesson, false );
		$all = get_user_meta( (int) $uid, AMK_Player::VIMEO_PROG, true );
		if ( is_array( $all ) && isset( $all[ (int) $lesson ] ) ) {
			unset( $all[ (int) $lesson ] );
			update_user_meta( (int) $uid, AMK_Player::VIMEO_PROG, $all );
		}
	}

	/**
	 * With "Lock Next lesson" on: the earlier lesson of the course this student must complete first.
	 * Staff and editors are never held back. 0 = nothing in the way.
	 *
	 * @param int $uid    User.
	 * @param int $lesson Lesson.
	 * @return int
	 */
	public static function blocked_by( $uid, $lesson ) {
		$course = AMK_LMS::course_of( $lesson );
		if ( ! $uid || ! $course || user_can( $uid, 'edit_post', $lesson ) || AMK_Caps::is_staff( $uid ) ) {
			return 0;
		}
		$rules = self::rules( $course );
		if ( ! $rules['lock_next'] ) {
			return 0;
		}
		$ids  = AMK_LMS::lesson_ids( $course );
		$pos  = array_search( (int) $lesson, $ids, true );
		$done = AMK_LMS::completed( $uid, $course );
		if ( false === $pos ) {
			return 0;
		}
		for ( $i = 0; $i < $pos; $i++ ) {
			if ( ! in_array( $ids[ $i ], $done, true ) && amk_user_has_access( $uid, $ids[ $i ] ) ) {
				return $ids[ $i ];
			}
		}
		return 0;
	}

	/* ---------------------------------------------------------------------
	 * AJAX
	 * ------------------------------------------------------------------- */

	/**
	 * AJAX heartbeat (logged-in students only; nonce, rate limit, access check).
	 */
	public static function ajax() {
		nocache_headers();
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'code' => 'login' ), 403 );
		}
		if ( ! check_ajax_referer( 'amk_watch', 'nonce', false ) ) {
			wp_send_json_error( array( 'code' => 'nonce' ), 403 );
		}
		$uid = get_current_user_id();
		if ( ! AMK_Security::rate_ok( 'watch', self::RATE_MAX, HOUR_IN_SECONDS, (string) $uid ) ) {
			wp_send_json_error( array( 'code' => 'rate' ), 429 );
		}
		$lesson = isset( $_POST['lesson'] ) ? absint( $_POST['lesson'] ) : 0;
		if ( ! $lesson || 'amk_lesson' !== get_post_type( $lesson ) || ! AMK_Video::has_video( $lesson ) ) {
			wp_send_json_error( array( 'code' => 'invalid' ), 400 );
		}
		if ( ! amk_user_has_access( $uid, $lesson ) || self::blocked_by( $uid, $lesson ) ) {
			wp_send_json_error( array( 'code' => 'access' ), 403 );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : 'beat';
		if ( 'start' === $op ) {
			if ( ! self::duration( $lesson ) ) {
				self::fetch_duration( $lesson );
			}
			if ( ! empty( $_POST['dur'] ) ) {
				self::report_duration( $uid, $lesson, (float) $_POST['dur'] );
			}
			wp_send_json_success( self::start( $uid, $lesson ) );
		}
		$ranges = isset( $_POST['ranges'] ) ? json_decode( sanitize_text_field( wp_unslash( $_POST['ranges'] ) ), true ) : array();
		$state  = self::beat(
			$uid,
			$lesson,
			array(
				'sid'    => isset( $_POST['sid'] ) ? sanitize_key( wp_unslash( $_POST['sid'] ) ) : '',
				'seq'    => isset( $_POST['seq'] ) ? absint( $_POST['seq'] ) : 0,
				'ranges' => is_array( $ranges ) ? $ranges : array(),
				'pos'    => isset( $_POST['pos'] ) ? (float) $_POST['pos'] : null,
				'est'    => isset( $_POST['est'] ) ? absint( $_POST['est'] ) : 0,
				'dur'    => isset( $_POST['dur'] ) ? (float) $_POST['dur'] : 0,
			)
		);
		if ( is_wp_error( $state ) ) {
			wp_send_json_error( array( 'code' => $state->get_error_code() ), 409 );
		}
		wp_send_json_success( $state );
	}

	/* ---------------------------------------------------------------------
	 * Clean-up
	 * ------------------------------------------------------------------- */

	/**
	 * A lesson is deleted.
	 *
	 * @param int $post_id Post.
	 */
	public static function cleanup_post( $post_id ) {
		global $wpdb;
		if ( 'amk_lesson' === get_post_type( $post_id ) ) {
			$wpdb->delete( $wpdb->prefix . self::TABLE, array( 'lesson_id' => (int) $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
			$wpdb->delete( $wpdb->prefix . 'amk_watch_day', array( 'lesson_id' => (int) $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
		}
	}

	/**
	 * A user is deleted.
	 *
	 * @param int $user_id User.
	 */
	public static function cleanup_user( $user_id ) {
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . self::TABLE, array( 'user_id' => (int) $user_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
		$wpdb->delete( $wpdb->prefix . 'amk_watch_day', array( 'user_id' => (int) $user_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Add newly watched seconds to today's total (site time zone).
	 *
	 * @param int  $uid       User.
	 * @param int  $lesson    Lesson.
	 * @param int  $seconds   Seconds added.
	 * @param bool $estimated Time from the Drive estimate.
	 * @param int  $now       Timestamp.
	 */
	public static function add_day( $uid, $lesson, $seconds, $estimated = false, $now = null ) {
		global $wpdb;
		$day = wp_date( 'Y-m-d', null === $now ? time() : (int) $now );
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}amk_watch_day (user_id, lesson_id, day, seconds, estimated) VALUES (%d, %d, %s, %d, %d) ON DUPLICATE KEY UPDATE seconds = seconds + VALUES(seconds), estimated = GREATEST(estimated, VALUES(estimated))", (int) $uid, (int) $lesson, $day, (int) $seconds, $estimated ? 1 : 0 ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Seconds watched in the last 7 days (today and the 6 days before).
	 *
	 * @param int $uid User.
	 * @return array seconds, estimated (bool: some of it is a Drive estimate)
	 */
	public static function week( $uid ) {
		global $wpdb;
		$from = wp_date( 'Y-m-d', time() - 6 * DAY_IN_SECONDS );
		$row  = $wpdb->get_row( $wpdb->prepare( "SELECT COALESCE(SUM(seconds),0) AS s, COALESCE(MAX(estimated),0) AS e FROM {$wpdb->prefix}amk_watch_day WHERE user_id = %d AND day >= %s", (int) $uid, $from ) ); // phpcs:ignore WordPress.DB
		return array(
			'seconds'   => $row ? (int) $row->s : 0,
			'estimated' => $row ? (bool) $row->e : false,
		);
	}
}
