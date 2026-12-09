<?php
/**
 * Protected file storage (private folders, lesson files). Files are stored with random
 * names and no extension in a deny-all directory, and only served through PHP after an
 * access check.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Storage.
 */
class AMK_Storage {

	/**
	 * Allowed extensions and the MIME types accepted for each (checked by file content).
	 *
	 * @return array
	 */
	public static function mime_map() {
		return array(
			'pdf'  => array( 'application/pdf' ),
			'docx' => array( 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream' ),
			'doc'  => array( 'application/msword', 'application/CDFV2', 'application/x-ole-storage', 'application/vnd.ms-office' ),
			'pptx' => array( 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream' ),
			'jpg'  => array( 'image/jpeg' ),
			'jpeg' => array( 'image/jpeg' ),
			'png'  => array( 'image/png' ),
			'txt'  => array( 'text/plain' ),
		);
	}

	/**
	 * MIME type used when serving.
	 *
	 * @param string $ext Extension.
	 * @return string
	 */
	public static function serve_mime( $ext ) {
		$map = array(
			'pdf'  => 'application/pdf',
			'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'doc'  => 'application/msword',
			'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'png'  => 'image/png',
			'txt'  => 'text/plain',
		);
		return isset( $map[ $ext ] ) ? $map[ $ext ] : 'application/octet-stream';
	}

	/**
	 * Base directory (outside the web root when configured and writable).
	 *
	 * @return string
	 */
	public static function base_dir() {
		$outside = trim( (string) amk_setting( 'folder_path_outside' ) );
		if ( $outside && path_is_absolute( $outside ) ) {
			if ( ( is_dir( $outside ) || wp_mkdir_p( $outside ) ) && wp_is_writable( $outside ) ) {
				return trailingslashit( $outside );
			}
		}
		$up = wp_upload_dir( null, false );
		return trailingslashit( $up['basedir'] ) . 'amk-private/';
	}

	/**
	 * Create the base dir and its protection files.
	 *
	 * @return string Base dir.
	 */
	public static function ensure_base_dir() {
		$dir = self::base_dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		self::protect( $dir );
		return $dir;
	}

	/**
	 * Write deny-all files into a directory.
	 *
	 * @param string $dir Dir.
	 */
	public static function protect( $dir ) {
		$dir = trailingslashit( $dir );
		if ( ! file_exists( $dir . '.htaccess' ) ) {
			file_put_contents( $dir . '.htaccess', "# AMK private files: never served directly.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\nOptions -Indexes\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		if ( ! file_exists( $dir . 'index.php' ) ) {
			file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\nhttp_response_code( 403 );\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		if ( ! file_exists( $dir . 'web.config' ) ) {
			file_put_contents( $dir . 'web.config', '<?xml version="1.0" encoding="UTF-8"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	/**
	 * Are the protection files in place?
	 *
	 * @return bool
	 */
	public static function is_protected() {
		$dir = self::base_dir();
		return file_exists( $dir . '.htaccess' ) && file_exists( $dir . 'index.php' );
	}

	/**
	 * A random-named sub directory, created on demand.
	 *
	 * @param string $sub Relative sub path (e.g. "students/ab12...").
	 * @return string
	 */
	public static function dir( $sub ) {
		$base = self::ensure_base_dir();
		$dir  = $base . trim( $sub, '/' ) . '/';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! file_exists( $dir . 'index.php' ) ) {
			file_put_contents( $dir . 'index.php', "<?php\nhttp_response_code( 403 );\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return $dir;
	}

	/**
	 * Private folder directory for a student.
	 *
	 * @param int $user_id User id.
	 * @return string
	 */
	public static function student_dir( $user_id ) {
		$hash = get_user_meta( $user_id, 'amk_folder_hash', true );
		if ( ! $hash || ! preg_match( '/^[a-f0-9]{32}$/', $hash ) ) {
			$hash = bin2hex( random_bytes( 16 ) );
			update_user_meta( $user_id, 'amk_folder_hash', $hash );
		}
		return self::dir( 'students/' . $hash );
	}

	/**
	 * Lesson files directory.
	 *
	 * @param int $lesson_id Lesson id.
	 * @return string
	 */
	public static function lesson_dir( $lesson_id ) {
		$hash = get_post_meta( $lesson_id, '_amk_files_hash', true );
		if ( ! $hash || ! preg_match( '/^[a-f0-9]{32}$/', $hash ) ) {
			$hash = bin2hex( random_bytes( 16 ) );
			update_post_meta( $lesson_id, '_amk_files_hash', $hash );
		}
		return self::dir( 'lessons/' . $hash );
	}

	/**
	 * Validate an uploaded file by size, extension and real content.
	 *
	 * @param string $tmp     Temp path.
	 * @param string $name    Original name.
	 * @param int    $size    Size in bytes.
	 * @param array  $allowed Allowed extensions.
	 * @param int    $max     Max bytes.
	 * @return array|WP_Error ext, mime
	 */
	public static function validate( $tmp, $name, $size, $allowed, $max ) {
		$name = (string) $name;
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( ! $tmp || ! file_exists( $tmp ) ) {
			return new WP_Error( 'missing', __( 'The upload did not arrive. Please try again.', 'amk-platform' ) );
		}
		$size = $size ? (int) $size : (int) filesize( $tmp );
		if ( $size <= 0 ) {
			return new WP_Error( 'empty', __( 'This file is empty.', 'amk-platform' ) );
		}
		if ( $size > $max ) {
			/* translators: %d megabytes */
			return new WP_Error( 'too_large', sprintf( __( 'This file is too large. The maximum is %d MB.', 'amk-platform' ), (int) round( $max / MB_IN_BYTES ) ) );
		}
		$map = self::mime_map();
		if ( ! in_array( $ext, (array) $allowed, true ) || ! isset( $map[ $ext ] ) ) {
			/* translators: %s list of file types */
			return new WP_Error( 'bad_type', sprintf( __( 'This type of file is not allowed. Allowed: %s.', 'amk-platform' ), strtoupper( implode( ', ', (array) $allowed ) ) ) );
		}
		// Reject double extensions that hide scripts (e.g. essay.php.pdf).
		$parts = explode( '.', strtolower( $name ) );
		array_pop( $parts );
		foreach ( $parts as $p ) {
			if ( preg_match( '/^(php\d?|phtml|phar|pht|cgi|pl|py|sh|exe|js|html?|svg|asp|aspx|jsp)$/', $p ) ) {
				return new WP_Error( 'bad_type', __( 'This file name is not allowed.', 'amk-platform' ) );
			}
		}
		$head = (string) file_get_contents( $tmp, false, null, 0, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( preg_match( '/<\?(php|=)|<script\b/i', $head ) ) {
			return new WP_Error( 'bad_content', __( 'This file does not look like a real document or image.', 'amk-platform' ) );
		}
		$mime = '';
		if ( function_exists( 'finfo_open' ) ) {
			$fi   = finfo_open( FILEINFO_MIME_TYPE );
			$mime = (string) finfo_file( $fi, $tmp );
			finfo_close( $fi );
		}
		$ok = in_array( $mime, $map[ $ext ], true );
		// Office Open XML must really be a zip with the expected part.
		if ( in_array( $ext, array( 'docx', 'pptx' ), true ) ) {
			$ok = $ok && 0 === strpos( $head, "PK\x03\x04" );
			if ( $ok && class_exists( 'ZipArchive' ) ) {
				$zip = new ZipArchive();
				if ( true === $zip->open( $tmp ) ) {
					$ok = false !== $zip->locateName( 'docx' === $ext ? 'word/document.xml' : 'ppt/presentation.xml' );
					$zip->close();
				} else {
					$ok = false;
				}
			}
		}
		if ( 'pdf' === $ext ) {
			$ok = $ok && 0 === strpos( $head, '%PDF' );
		}
		if ( 'png' === $ext ) {
			$ok = $ok && 0 === strpos( $head, "\x89PNG" );
		}
		if ( in_array( $ext, array( 'jpg', 'jpeg' ), true ) ) {
			$ok = $ok && 0 === strpos( $head, "\xFF\xD8\xFF" );
		}
		if ( ! $ok ) {
			return new WP_Error( 'bad_content', __( 'This file does not match its type. Please upload a real Word, PDF or image file.', 'amk-platform' ) );
		}
		return array(
			'ext'  => $ext,
			'mime' => self::serve_mime( $ext ),
			'size' => $size,
		);
	}

	/**
	 * Move a validated file into a protected dir with a random name.
	 *
	 * @param string $tmp Temp path.
	 * @param string $dir Target dir.
	 * @return string|WP_Error Stored name.
	 */
	public static function store( $tmp, $dir ) {
		$name = bin2hex( random_bytes( 20 ) );
		$dest = trailingslashit( $dir ) . $name;
		$ok   = is_uploaded_file( $tmp ) ? move_uploaded_file( $tmp, $dest ) : ( @rename( $tmp, $dest ) || @copy( $tmp, $dest ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $ok ) {
			return new WP_Error( 'store_failed', __( 'The file could not be saved. Please try again.', 'amk-platform' ) );
		}
		@chmod( $dest, 0640 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return $name;
	}

	/**
	 * Safe download file name.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function download_name( $name ) {
		$name = sanitize_file_name( $name );
		return $name ? $name : 'file';
	}

	/**
	 * Stream a stored file and exit.
	 *
	 * @param string $path   Absolute path.
	 * @param string $mime   MIME type.
	 * @param string $name   Download name.
	 * @param bool   $inline Show in the browser (view only) instead of downloading.
	 */
	public static function serve( $path, $mime, $name, $inline = false ) {
		if ( ! $path || ! is_file( $path ) ) {
			status_header( 404 );
			wp_die( esc_html__( 'File not found.', 'amk-platform' ), '', 404 );
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( "Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox" );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . self::download_name( $name ) . '"' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/**
	 * Delete a stored file.
	 *
	 * @param string $path Path.
	 */
	public static function delete( $path ) {
		if ( $path && is_file( $path ) && 0 === strpos( wp_normalize_path( $path ), wp_normalize_path( self::base_dir() ) ) ) {
			wp_delete_file( $path );
		}
	}
}
