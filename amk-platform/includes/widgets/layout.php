<?php
/**
 * Widgets: Header, Footer.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Header.
 */
class AMK_Widget_Header extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-header';
	}

	public function get_title() {
		return __( 'AMK — Header', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-header';
	}

	public function group() {
		return 'layout';
	}

	protected function schema() {
		return array(
			'topbar' => array(
				__( 'Top bar', 'amk-platform' ),
				array(
					'note1'        => array( 'type' => 'note', 'label' => __( 'Phone, email and the default top-bar text come from AMK Settings → Settings. Change them there once and every page updates.', 'amk-platform' ) ),
					'topbar'       => array( 'type' => 'switcher', 'label' => __( 'Show top bar', 'amk-platform' ), 'default' => 'yes' ),
					'show_phone'   => array( 'type' => 'switcher', 'label' => __( 'Show phone', 'amk-platform' ), 'default' => 'yes' ),
					'show_email'   => array( 'type' => 'switcher', 'label' => __( 'Show email', 'amk-platform' ), 'default' => 'yes' ),
					'topbar_label' => array( 'type' => 'text', 'label' => __( 'Announcement label (empty = Settings)', 'amk-platform' ) ),
					'topbar_text'  => array( 'type' => 'text', 'label' => __( 'Announcement text (empty = Settings)', 'amk-platform' ) ),
					'topbar_link'  => array( 'type' => 'link', 'label' => __( 'Announcement link (empty = Settings)', 'amk-platform' ) ),
				),
			),
			'menu'   => array(
				__( 'Logo and menu', 'amk-platform' ),
				array(
					'line1'        => array( 'type' => 'text', 'label' => __( 'Logo text — line 1', 'amk-platform' ), 'default' => 'AMK English' ),
					'line2'        => array( 'type' => 'text', 'label' => __( 'Logo text — line 2', 'amk-platform' ), 'default' => 'Tutoring' ),
					'note2'        => array( 'type' => 'note', 'label' => __( 'To use an image logo, choose it in AMK Settings → Settings → Header and footer. The menu uses Appearance → Menus → "AMK header menu" when set; otherwise the links below.', 'amk-platform' ) ),
					'links'        => array(
						'type'    => 'repeater',
						'label'   => __( 'Menu links (used when no WordPress menu is set)', 'amk-platform' ),
						'fields'  => array(
							'label' => array( 'type' => 'text', 'label' => __( 'Label', 'amk-platform' ), 'default' => __( 'Link', 'amk-platform' ) ),
							'link'  => array( 'type' => 'link', 'label' => __( 'Link', 'amk-platform' ) ),
						),
						'default' => AMK_Layout::default_header_links(),
					),
					'login_label'  => array( 'type' => 'text', 'label' => __( 'Log in label', 'amk-platform' ), 'default' => __( 'Student log in', 'amk-platform' ) ),
					'signup_label' => array( 'type' => 'text', 'label' => __( 'Sign-up button', 'amk-platform' ), 'default' => __( 'Sign up free', 'amk-platform' ) ),
					'sticky'       => array( 'type' => 'switcher', 'label' => __( 'Stick to the top when scrolling', 'amk-platform' ), 'default' => '' ),
				),
			),
		);
	}

	protected function html( $s ) {
		$o = array(
			'topbar'       => $this->on( $s, 'topbar' ) ? 'yes' : '',
			'show_phone'   => $this->on( $s, 'show_phone' ) ? 'yes' : '',
			'show_email'   => $this->on( $s, 'show_email' ) ? 'yes' : '',
			'line1'        => $this->v( $s, 'line1' ),
			'line2'        => $this->v( $s, 'line2' ),
			'login_label'  => $this->v( $s, 'login_label', __( 'Student log in', 'amk-platform' ) ),
			'signup_label' => $this->v( $s, 'signup_label', __( 'Sign up free', 'amk-platform' ) ),
			'sticky'       => $this->on( $s, 'sticky' ) ? 'yes' : '',
		);
		foreach ( array( 'topbar_label', 'topbar_text', 'topbar_link' ) as $k ) {
			if ( '' !== $this->v( $s, $k ) ) {
				$o[ $k ] = $s[ $k ];
			}
		}
		$locations = get_nav_menu_locations();
		if ( empty( $locations['amk_header'] ) && ! empty( $s['links'] ) ) {
			$o['links'] = $s['links'];
		}
		return AMK_Layout::header_html( $o );
	}
}

/**
 * Footer.
 */
class AMK_Widget_Footer extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-footer';
	}

	public function get_title() {
		return __( 'AMK — Footer', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-footer';
	}

	public function group() {
		return 'layout';
	}

	protected function schema() {
		$d   = AMK_Layout::default_footer_links();
		$rep = array(
			'label' => array( 'type' => 'text', 'label' => __( 'Label', 'amk-platform' ), 'default' => __( 'Link', 'amk-platform' ) ),
			'link'  => array( 'type' => 'link', 'label' => __( 'Link', 'amk-platform' ) ),
		);
		return array(
			'about' => array(
				__( 'About column', 'amk-platform' ),
				array(
					'about'       => array( 'type' => 'textarea', 'label' => __( 'Short description (empty = Settings)', 'amk-platform' ) ),
					'show_social' => array( 'type' => 'switcher', 'label' => __( 'Show social icons (only those filled in Settings)', 'amk-platform' ), 'default' => 'yes' ),
				),
			),
			'cols'  => array(
				__( 'Link columns', 'amk-platform' ),
				array(
					'col1_title' => array( 'type' => 'text', 'label' => __( 'Column 1 title', 'amk-platform' ), 'default' => __( 'Explore', 'amk-platform' ) ),
					'col1_links' => array( 'type' => 'repeater', 'label' => __( 'Column 1 links (used when no menu "AMK footer — Explore" is set)', 'amk-platform' ), 'fields' => $rep, 'default' => $d['explore'] ),
					'col2_title' => array( 'type' => 'text', 'label' => __( 'Column 2 title', 'amk-platform' ), 'default' => __( 'Students', 'amk-platform' ) ),
					'col2_links' => array( 'type' => 'repeater', 'label' => __( 'Column 2 links (used when no menu "AMK footer — Students" is set)', 'amk-platform' ), 'fields' => $rep, 'default' => $d['students'] ),
				),
			),
			'last'  => array(
				__( 'Last column and bottom line', 'amk-platform' ),
				array(
					'col3_mode'     => array( 'type' => 'select', 'label' => __( 'Last column shows', 'amk-platform' ), 'options' => array( 'contact' => __( 'Contact details', 'amk-platform' ), 'newsletter' => __( 'Newsletter sign-up', 'amk-platform' ) ), 'default' => 'contact' ),
					'col3_title'    => array( 'type' => 'text', 'label' => __( 'Contact column title', 'amk-platform' ), 'default' => __( 'Contact', 'amk-platform' ), 'condition' => array( 'col3_mode' => 'contact' ) ),
					'enquiry_label' => array( 'type' => 'text', 'label' => __( 'Enquiry link label', 'amk-platform' ), 'default' => __( 'Send an enquiry →', 'amk-platform' ), 'condition' => array( 'col3_mode' => 'contact' ) ),
					'nl_title'      => array( 'type' => 'text', 'label' => __( 'Newsletter title', 'amk-platform' ), 'default' => __( 'Get new resources first', 'amk-platform' ), 'condition' => array( 'col3_mode' => 'newsletter' ) ),
					'nl_text'       => array( 'type' => 'textarea', 'label' => __( 'Newsletter text', 'amk-platform' ), 'default' => __( 'Occasional emails when new resources and masterclasses go live.', 'amk-platform' ), 'condition' => array( 'col3_mode' => 'newsletter' ) ),
					'copyright'     => array( 'type' => 'text', 'label' => __( 'Copyright text (the year is added automatically; empty = Settings)', 'amk-platform' ) ),
					'show_credit'   => array( 'type' => 'switcher', 'label' => __( 'Show "Designed & developed by OROGO ADVERTISING"', 'amk-platform' ), 'default' => 'yes' ),
				),
			),
		);
	}

	protected function html( $s ) {
		$o = array(
			'show_social'   => $this->on( $s, 'show_social' ) ? 'yes' : '',
			'col1_title'    => $this->v( $s, 'col1_title', __( 'Explore', 'amk-platform' ) ),
			'col2_title'    => $this->v( $s, 'col2_title', __( 'Students', 'amk-platform' ) ),
			'col3_title'    => $this->v( $s, 'col3_title', __( 'Contact', 'amk-platform' ) ),
			'enquiry_label' => $this->v( $s, 'enquiry_label' ),
			'show_credit'   => $this->on( $s, 'show_credit' ) ? 'yes' : '',
		);
		if ( '' !== $this->v( $s, 'about' ) ) {
			$o['about'] = $s['about'];
		}
		if ( '' !== $this->v( $s, 'copyright' ) ) {
			$o['copyright'] = $s['copyright'];
		}
		$loc = get_nav_menu_locations();
		if ( empty( $loc['amk_footer_1'] ) && ! empty( $s['col1_links'] ) ) {
			$o['col1_links'] = $s['col1_links'];
		}
		if ( empty( $loc['amk_footer_2'] ) && ! empty( $s['col2_links'] ) ) {
			$o['col2_links'] = $s['col2_links'];
		}
		if ( 'newsletter' === $this->v( $s, 'col3_mode' ) ) {
			$o['col3_html'] = '<div class="amk-footer__col amk-footer__col--nl"><strong class="amk-footer__title">' . esc_html( $this->v( $s, 'nl_title' ) ) . '</strong>' . AMK_UI::text( $this->v( $s, 'nl_text' ), 'p' ) . AMK_UI::newsletter_form( array( 'dark' => true ) ) . '</div>';
		}
		return AMK_Layout::footer_html( $o );
	}
}
