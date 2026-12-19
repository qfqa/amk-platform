<?php
/**
 * Lesson video providers: Google Drive, YouTube (unlisted), Vimeo, Bunny Stream.
 * The embed URL is only ever built after an access check.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Video.
 */
class AMK_Video {

	/**
	 * Providers.
	 *
	 * @return array
	 */
	public static function providers() {
		return array(
			'drive'   => __( 'Google Drive', 'amk-platform' ),
			'youtube' => __( 'YouTube', 'amk-platform' ),
			'vimeo'   => __( 'Vimeo', 'amk-platform' ),
			'bunny'   => __( 'Bunny Stream', 'amk-platform' ),
		);
	}

	/**
	 * What the admin pasted, as a link: a full embed code (<iframe src="…">) becomes its src address, so
	 * a pasted Vimeo, YouTube or Bunny embed code works like the plain link. Run this BEFORE any text
	 * sanitising, which would strip the <iframe> tag and its address with it.
	 *
	 * @param string $input Raw input.
	 * @return string
	 */
	public static function clean_input( $input ) {
		$input = trim( (string) $input );
		if ( false !== stripos( $input, '<iframe' ) && preg_match( '#<iframe\b[^>]*?\ssrc\s*=\s*(["\'])(.*?)\1#is', $input, $m ) ) {
			$input = trim( html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' ) );
		} elseif ( false !== stripos( $input, '<' ) ) {
			// Other markup (for example a <div> wrapper Vimeo adds around its iframe): keep the first address.
			if ( preg_match( '#https?://[^\s"\'<>]+#i', $input, $m ) ) {
				$input = html_entity_decode( $m[0], ENT_QUOTES, 'UTF-8' );
			}
		}
		if ( 0 === strpos( $input, '//' ) ) {
			$input = 'https:' . $input;
		}
		return $input;
	}

	/**
	 * Which provider a pasted link belongs to, from its address. '' for a bare id or an unknown link
	 * (then the provider chosen in the dropdown is used).
	 *
	 * @param string $input Link.
	 * @return string drive|youtube|vimeo|bunny|''
	 */
	public static function detect( $input ) {
		$input = self::clean_input( $input );
		if ( '' === $input ) {
			return '';
		}
		$url  = preg_match( '#^[a-z][a-z0-9+.-]*://#i', $input ) ? $input : 'https://' . $input;
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( ! $host || false === strpos( $host, '.' ) ) {
			return '';
		}
		$host = preg_replace( '/^(www\.|m\.)/', '', $host );
		if ( preg_match( '/(^|\.)(drive|docs)\.google\.com$/', $host ) ) {
			return 'drive';
		}
		if ( preg_match( '/^(youtu\.be|(music\.)?youtube\.com|youtube-nocookie\.com)$/', $host ) ) {
			return 'youtube';
		}
		if ( preg_match( '/(^|\.)vimeo\.com$/', $host ) ) {
			return 'vimeo';
		}
		if ( preg_match( '/(^|\.)mediadelivery\.net$/', $host ) ) {
			return 'bunny';
		}
		return '';
	}

	/**
	 * Extract a Google Drive file id from any link format (or a bare id).
	 *
	 * @param string $input Link or id.
	 * @return array id or error (folder|not_drive|empty)
	 */
	public static function parse_drive( $input ) {
		$input = trim( (string) $input );
		if ( '' === $input ) {
			return array( 'error' => 'empty' );
		}
		if ( preg_match( '#^[A-Za-z0-9_-]{20,}$#', $input ) ) {
			return array( 'id' => $input );
		}
		$host = strtolower( (string) wp_parse_url( $input, PHP_URL_HOST ) );
		if ( ! $host || ! preg_match( '/(^|\.)(drive|docs)\.google\.com$/', $host ) ) {
			return array( 'error' => 'not_drive' );
		}
		if ( preg_match( '#/(drive/)?(u/\d+/)?folders/#', $input ) || false !== strpos( $input, 'folderview' ) ) {
			return array( 'error' => 'folder' );
		}
		if ( preg_match( '#/file/d/([A-Za-z0-9_-]{10,})#', $input, $m ) ) {
			return array( 'id' => $m[1] );
		}
		$query = (string) wp_parse_url( $input, PHP_URL_QUERY );
		parse_str( $query, $q );
		if ( ! empty( $q['id'] ) && preg_match( '#^[A-Za-z0-9_-]{10,}$#', $q['id'] ) ) {
			return array( 'id' => $q['id'] );
		}
		return array( 'error' => 'not_drive' );
	}

	/**
	 * The resource key of an older Drive share link (…?resourcekey=0-…), or ''.
	 *
	 * @param string $input Link.
	 * @return string
	 */
	public static function parse_drive_rkey( $input ) {
		if ( preg_match( '#[?&]resourcekey=([A-Za-z0-9_-]{4,100})#i', (string) $input, $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * Human error for a Drive parse error.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function drive_error( $code ) {
		switch ( $code ) {
			case 'folder':
				return __( 'This is a link to a Drive folder. Open the video file itself in Drive, choose Share → Copy link, and paste that link.', 'amk-platform' );
			case 'not_drive':
				return __( 'This is not a Google Drive file link. It should look like https://drive.google.com/file/d/…/view', 'amk-platform' );
		}
		return '';
	}

	/**
	 * YouTube id.
	 *
	 * @param string $input Input.
	 * @return string
	 */
	public static function parse_youtube( $input ) {
		$input = trim( (string) $input );
		if ( preg_match( '#^[A-Za-z0-9_-]{11}$#', $input ) ) {
			return $input;
		}
		// watch?v=, youtu.be/, shorts/, embed/, live/, v/, e/ — on www., m., music. or youtube-nocookie.com.
		if ( preg_match( '#(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:watch/?\?(?:.*&)?v=|watch/|embed/|shorts/|live/|v/|e/))([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])#i', $input, $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * Vimeo video id + private hash (unlisted videos) from any Vimeo link, an embed code or "ID" / "ID/HASH":
	 * vimeo.com/ID, vimeo.com/ID/HASH, player.vimeo.com/video/ID?h=HASH, vimeo.com/channels/…/ID,
	 * vimeo.com/groups/…/videos/ID, vimeo.com/showcase/…/video/ID, vimeo.com/manage/videos/ID/HASH.
	 *
	 * @param string $input Input.
	 * @return array id, hash
	 */
	public static function parse_vimeo( $input ) {
		$input = self::clean_input( $input );
		$none  = array( 'id' => '', 'hash' => '' );
		if ( preg_match( '#^(\d{4,12})(?:[/:]([a-f0-9]{6,40}))?$#i', $input, $m ) ) {
			return array( 'id' => $m[1], 'hash' => isset( $m[2] ) ? strtolower( $m[2] ) : '' );
		}
		$url  = preg_match( '#^[a-z][a-z0-9+.-]*://#i', $input ) ? $input : 'https://' . $input;
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( ! $host || ! preg_match( '/(^|\.)vimeo\.com$/', $host ) ) {
			return $none;
		}
		$parts = array_values( array_filter( explode( '/', (string) wp_parse_url( $url, PHP_URL_PATH ) ), 'strlen' ) );
		$id    = '';
		$hash  = '';
		// The number right after "video" / "videos" (showcase/123/video/ID, groups/x/videos/ID), else the first.
		$at = -1;
		foreach ( $parts as $i => $part ) {
			if ( in_array( strtolower( $part ), array( 'video', 'videos' ), true ) && isset( $parts[ $i + 1 ] ) && preg_match( '#^\d{4,12}$#', $parts[ $i + 1 ] ) ) {
				$at = $i + 1;
				break;
			}
		}
		foreach ( $parts as $i => $part ) {
			if ( ( $at < 0 || $i === $at ) && preg_match( '#^\d{4,12}$#', $part ) ) {
				$id = $part;
				if ( isset( $parts[ $i + 1 ] ) && preg_match( '#^[a-f0-9]{6,40}$#i', $parts[ $i + 1 ] ) ) {
					$hash = strtolower( $parts[ $i + 1 ] );
				}
				break;
			}
		}
		if ( '' === $id ) {
			return $none;
		}
		if ( '' === $hash ) {
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
			if ( ! empty( $q['h'] ) && is_string( $q['h'] ) && preg_match( '#^[a-f0-9]{6,40}$#i', $q['h'] ) ) {
				$hash = strtolower( $q['h'] );
			}
		}
		return array( 'id' => $id, 'hash' => $hash );
	}

	/**
	 * The Vimeo id and hash saved for a lesson. Callers MUST check access before sending them anywhere.
	 *
	 * @param int $lesson_id Lesson.
	 * @return array id, hash
	 */
	public static function vimeo_parts( $lesson_id ) {
		$value = (string) get_post_meta( $lesson_id, '_amk_video', true );
		list( $id, $hash ) = array_pad( explode( '/', $value, 2 ), 2, '' );
		return array(
			'id'   => preg_match( '#^\d{4,12}$#', $id ) ? $id : '',
			'hash' => preg_match( '#^[a-f0-9]{6,40}$#i', $hash ) ? strtolower( $hash ) : '',
		);
	}

	/**
	 * Bunny Stream library + video id.
	 *
	 * @param string $input Input ("library/videoId", embed URL or video id).
	 * @return array library, id
	 */
	public static function parse_bunny( $input ) {
		$input = trim( (string) $input );
		if ( preg_match( '#(?:iframe\.mediadelivery\.net|player\.mediadelivery\.net)/(?:embed|play)/(\d+)/([a-f0-9-]{36})#i', $input, $m ) ) {
			return array( 'library' => $m[1], 'id' => strtolower( $m[2] ) );
		}
		if ( preg_match( '#^(\d+)/([a-f0-9-]{36})$#i', $input, $m ) ) {
			return array( 'library' => $m[1], 'id' => strtolower( $m[2] ) );
		}
		if ( preg_match( '#^[a-f0-9-]{36}$#i', $input ) ) {
			return array( 'library' => (string) amk_setting( 'bunny_library_id' ), 'id' => strtolower( $input ) );
		}
		return array( 'library' => '', 'id' => '' );
	}

	/**
	 * Validate + normalise the stored value for a provider.
	 *
	 * @param string $provider Provider.
	 * @param string $input    Raw.
	 * @return array value, error
	 */
	public static function normalise( $provider, $input ) {
		$input = self::clean_input( $input );
		if ( '' === $input ) {
			return array( 'value' => '', 'error' => '' );
		}
		switch ( $provider ) {
			case 'drive':
				$r = self::parse_drive( $input );
				return isset( $r['id'] ) ? array( 'value' => $r['id'], 'error' => '' ) : array( 'value' => '', 'error' => self::drive_error( $r['error'] ) );
			case 'youtube':
				$id = self::parse_youtube( $input );
				return $id ? array( 'value' => $id, 'error' => '' ) : array( 'value' => '', 'error' => __( 'This is not a YouTube video link.', 'amk-platform' ) );
			case 'vimeo':
				$r = self::parse_vimeo( $input );
				return $r['id'] ? array( 'value' => $r['id'] . ( $r['hash'] ? '/' . $r['hash'] : '' ), 'error' => '' ) : array( 'value' => '', 'error' => __( 'This is not a Vimeo video link.', 'amk-platform' ) );
			case 'bunny':
				$r = self::parse_bunny( $input );
				return ( $r['id'] && $r['library'] ) ? array( 'value' => $r['library'] . '/' . $r['id'], 'error' => '' ) : array( 'value' => '', 'error' => __( 'Paste the Bunny embed link (iframe.mediadelivery.net/embed/LIBRARY/VIDEO) or LIBRARY/VIDEO.', 'amk-platform' ) );
		}
		return array( 'value' => '', 'error' => __( 'Choose a video provider.', 'amk-platform' ) );
	}

	/**
	 * Save a lesson's video (provider + raw input).
	 *
	 * @param int    $lesson_id Lesson.
	 * @param string $provider  Provider.
	 * @param string $input     Raw link.
	 * @return string Error ('' when saved).
	 */
	public static function save( $lesson_id, $provider, $input ) {
		$provider = array_key_exists( $provider, self::providers() ) ? $provider : 'drive';
		$input    = self::clean_input( $input );
		// A full link decides the provider by itself (a YouTube link saved under "Google Drive" just works).
		$detected = self::detect( $input );
		if ( $detected ) {
			$provider = $detected;
		}
		$r = self::normalise( $provider, $input );
		if ( $r['error'] ) {
			return $r['error'];
		}
		update_post_meta( $lesson_id, '_amk_video_provider', $provider );
		update_post_meta( $lesson_id, '_amk_video', $r['value'] );
		$rkey = 'drive' === $provider ? self::parse_drive_rkey( $input ) : '';
		if ( $rkey ) {
			update_post_meta( $lesson_id, '_amk_video_rkey', $rkey );
		} else {
			delete_post_meta( $lesson_id, '_amk_video_rkey' );
		}
		// A new link needs a new check for the AMK player (Video links screen).
		delete_post_meta( $lesson_id, '_amk_drive_check' );
		delete_post_meta( $lesson_id, '_amk_vimeo_check' );
		delete_post_meta( $lesson_id, '_amk_vimeo_meta' );
		update_post_meta( $lesson_id, '_amk_video_input', esc_url_raw( $input ) ? esc_url_raw( $input ) : sanitize_text_field( $input ) );
		// 1.2.0: a new video needs its own length (a length typed by hand is kept).
		$was = (string) get_post_meta( $lesson_id, '_amk_video_was', true );
		if ( $was !== $provider . ':' . $r['value'] ) {
			update_post_meta( $lesson_id, '_amk_video_was', $provider . ':' . $r['value'] );
			if ( 'manual' !== AMK_Watch::duration_source( $lesson_id ) ) {
				AMK_Watch::set_duration( $lesson_id, 0, '' );
			}
			delete_post_meta( $lesson_id, '_amk_duration_tried' );
			AMK_Watch::fetch_duration( $lesson_id, true );
		}
		return '';
	}

	/**
	 * Does a lesson have a video?
	 *
	 * @param int $lesson_id Lesson.
	 * @return bool
	 */
	public static function has_video( $lesson_id ) {
		return '' !== (string) get_post_meta( $lesson_id, '_amk_video', true );
	}

	/**
	 * Provider name of a lesson, for screens.
	 *
	 * @param int $lesson_id Lesson.
	 * @return string
	 */
	public static function provider_label( $lesson_id ) {
		$all = self::providers();
		$p   = self::provider( $lesson_id );
		return isset( $all[ $p ] ) ? $all[ $p ] : $p;
	}

	/**
	 * Provider of a lesson.
	 *
	 * @param int $lesson_id Lesson.
	 * @return string
	 */
	public static function provider( $lesson_id ) {
		$p = get_post_meta( $lesson_id, '_amk_video_provider', true );
		return $p ? $p : 'drive';
	}

	/**
	 * Build the embed URL. Callers MUST check amk_user_has_access() first.
	 *
	 * @param int $lesson_id Lesson.
	 * @return string
	 */
	public static function embed_url( $lesson_id ) {
		$value = (string) get_post_meta( $lesson_id, '_amk_video', true );
		if ( '' === $value ) {
			return '';
		}
		switch ( self::provider( $lesson_id ) ) {
			case 'drive':
				$rkey = (string) get_post_meta( $lesson_id, '_amk_video_rkey', true );
				return 'https://drive.google.com/file/d/' . rawurlencode( $value ) . '/preview' . ( $rkey ? '?resourcekey=' . rawurlencode( $rkey ) : '' );
			case 'youtube':
				// playsinline=1: plays inside the page on iPhone instead of jumping to full screen.
				return 'https://www.youtube-nocookie.com/embed/' . rawurlencode( $value ) . '?rel=0&modestbranding=1&playsinline=1';
			case 'vimeo':
				$parts = explode( '/', $value );
				$url   = 'https://player.vimeo.com/video/' . rawurlencode( $parts[0] ) . '?dnt=1&title=0&byline=0&portrait=0';
				if ( ! empty( $parts[1] ) ) {
					$url .= '&h=' . rawurlencode( $parts[1] );
				}
				return $url;
			case 'bunny':
				list( $lib, $vid ) = array_pad( explode( '/', $value ), 2, '' );
				$url                = 'https://iframe.mediadelivery.net/embed/' . rawurlencode( $lib ) . '/' . rawurlencode( $vid );
				$key                = (string) amk_setting( 'bunny_token_key' );
				if ( $key ) {
					$expires = time() + 4 * HOUR_IN_SECONDS;
					$token   = hash( 'sha256', $key . $vid . $expires );
					$url     = add_query_arg(
						array(
							'token'   => $token,
							'expires' => $expires,
						),
						$url
					);
				}
				return $url;
		}
		return '';
	}

	/**
	 * Admin note per provider.
	 *
	 * @param string $provider Provider.
	 * @return string
	 */
	public static function provider_note( $provider ) {
		switch ( $provider ) {
			case 'drive':
				return __( 'In Google Drive set this video to "Anyone with the link – Viewer" and turn off downloading for viewers (Share → ⚙ → untick "Viewers and commenters can see the option to download"). Note: anyone who gets a Drive link can share it, so Drive is best for free courses; paid lessons are safest on Bunny Stream or a paid Vimeo plan.', 'amk-platform' );
			case 'youtube':
				return __( 'Upload as "Unlisted". Unlisted links can still be shared, so use YouTube for free courses only.', 'amk-platform' );
			case 'vimeo':
				return __( 'Paste the Vimeo link or the whole embed code (unlisted links with their private part work too). Vimeo lessons always play in the AMK player. In Vimeo: Privacy → "Embed only" or "Unlisted" (paid plans), embedding on your website only ("Specific domains", Core and higher), downloads off. Full steps: AMK Settings → Video → Vimeo.', 'amk-platform' );
			case 'bunny':
				return __( 'In Bunny Stream add amkenglishtutoring.co.uk to "Allowed domains" and switch on "Embed view token authentication" (paste the key in AMK Settings → Video).', 'amk-platform' );
		}
		return '';
	}
}
