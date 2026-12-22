<?php
/**
 * Inline SVG icon set (no icon font, no external requests).
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Icons.
 */
class AMK_Icons {

	/**
	 * Path data for each icon (24x24 stroke icons).
	 *
	 * @return array
	 */
	public static function paths() {
		return array(
			'phone'     => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.5c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2Z"/>',
			'mail'      => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
			'user'      => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
			'arrow'     => '<path d="M5 12h14M13 6l6 6-6 6"/>',
			'checkbox'  => '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
			'users'     => '<circle cx="9" cy="7" r="4"/><path d="M3 21v-2a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v2M16 3.1a4 4 0 0 1 0 7.8M21 21v-2a4 4 0 0 0-3-3.9"/>',
			'monitor'   => '<rect x="2" y="4" width="20" height="13" rx="2"/><path d="M8 21h8M12 17v4"/>',
			'message'   => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2Z"/>',
			'award'     => '<circle cx="12" cy="8" r="6"/><path d="M15.5 13 17 22l-5-3-5 3 1.5-9"/>',
			'lock'      => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
			'check'     => '<path d="M20 6 9 17l-5-5"/>',
			'upload'    => '<path d="M12 16V4M6 10l6-6 6 6"/><path d="M4 20h16"/>',
			'download'  => '<path d="M12 4v12M6 10l6 6 6-6"/><path d="M4 20h16"/>',
			'play'      => '<path d="M7 4v16l13-8Z" fill="currentColor" stroke="none"/>',
			'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/>',
			'facebook'  => '<path d="M15 3h-2a4 4 0 0 0-4 4v3H7v4h2v7h4v-7h2.5l.5-4h-3V7a1 1 0 0 1 1-1h2Z"/>',
			'linkedin'  => '<rect x="3" y="9" width="4" height="12"/><circle cx="5" cy="4" r="2"/><path d="M11 21V9h4v2a4 4 0 0 1 6 3v7h-4v-6a2 2 0 0 0-4 0v6"/>',
			'menu'      => '<path d="M3 6h18M3 12h18M3 18h18"/>',
			'close'     => '<path d="M18 6 6 18M6 6l12 12"/>',
			'book'      => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5v14Z"/><path d="M4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5"/>',
			'video'     => '<rect x="2" y="5" width="15" height="14" rx="2"/><path d="m17 10 5-3v10l-5-3"/>',
			'file'      => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/>',
			'folder'    => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/>',
			'calendar'  => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
			'clock'     => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			'search'    => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
			'star'      => '<path d="m12 2 3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1Z"/>',
			'basket'    => '<path d="M6 6h15l-1.5 9h-12Z"/><path d="M6 6 5 3H2"/><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/>',
			'logout'    => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
			'home'      => '<path d="m3 11 9-8 9 8"/><path d="M5 10v10h14V10"/>',
			'link'      => '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
			'trash'     => '<path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14"/>',
			'info'      => '<circle cx="12" cy="12" r="9"/><path d="M12 8h.01M11 12h1v5h1"/>',
			'help'      => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .9-1 1.7M12 17h.01"/>',
			'alert'     => '<path d="M12 3 2 20h20Z"/><path d="M12 10v4M12 17h.01"/>',
			'card'      => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h3"/>',
			'chart'     => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
			'chevron-down' => '<path d="M6 9l6 6 6-6"/>',
		);
	}

	/**
	 * Get one icon as inline SVG.
	 *
	 * @param string $name   Icon key.
	 * @param int    $size   Pixel size.
	 * @param array  $args   class, stroke width, label.
	 * @return string
	 */
	public static function get( $name, $size = 20, $args = array() ) {
		$paths = self::paths();
		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}
		$args  = wp_parse_args(
			$args,
			array(
				'class'  => '',
				'stroke' => 2,
				'label'  => '',
			)
		);
		$aria  = $args['label'] ? 'role="img" aria-label="' . esc_attr( $args['label'] ) . '"' : 'aria-hidden="true" focusable="false"';
		$class = 'amk-icon amk-icon--' . $name . ( $args['class'] ? ' ' . $args['class'] : '' );
		return sprintf(
			'<svg class="%1$s" %2$s width="%3$d" height="%3$d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="%4$s" stroke-linecap="round" stroke-linejoin="round">%5$s</svg>',
			esc_attr( $class ),
			$aria,
			(int) $size,
			esc_attr( $args['stroke'] ),
			$paths[ $name ] // Static, trusted plugin markup.
		);
	}

	/**
	 * Options for an Elementor SELECT control.
	 *
	 * @return array
	 */
	public static function options() {
		$out = array( 'none' => __( 'No icon', 'amk-platform' ) );
		foreach ( array_keys( self::paths() ) as $k ) {
			$out[ $k ] = ucfirst( $k );
		}
		return $out;
	}
}
