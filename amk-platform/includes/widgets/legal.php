<?php
/**
 * Legal document widget.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Legal document.
 */
class AMK_Widget_Legal extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-legal';
	}

	public function get_title() {
		return __( 'Legal document', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-document-file';
	}

	public function group() {
		return 'legal';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Document', 'amk-platform' ),
				array(
					'note'      => array( 'type' => 'note', 'label' => __( 'STARTER TEXT — have it checked before launch. Text in [square brackets] is a note for you; visitors never see it.', 'amk-platform' ) ),
					'preset'    => array( 'type' => 'select', 'label' => __( 'Starter text', 'amk-platform' ), 'options' => array( 'terms' => __( 'Terms & Conditions', 'amk-platform' ), 'privacy' => __( 'Privacy Policy', 'amk-platform' ), 'cookies' => __( 'Cookie Policy', 'amk-platform' ), 'none' => __( 'None — my own sections only', 'amk-platform' ) ), 'default' => 'terms' ),
					'title'     => array( 'type' => 'text', 'label' => __( 'Page heading (empty = starter text title)', 'amk-platform' ), 'default' => '' ),
					'updated'   => array( 'type' => 'text', 'label' => __( 'Last updated', 'amk-platform' ), 'default' => '[Date of your final check]' ),
					'sections'  => array(
						'type'    => 'repeater',
						'label'   => __( 'Own sections (added after / instead of the starter text)', 'amk-platform' ),
						'fields'  => array(
							'q' => array( 'type' => 'text', 'label' => __( 'Title', 'amk-platform' ), 'default' => '' ),
							'a' => array( 'type' => 'textarea', 'label' => __( 'Text', 'amk-platform' ), 'default' => '', 'rows' => 8 ),
						),
						'default' => array(),
						'title_field' => '{{{ q }}}',
					),
					'toc'       => array( 'type' => 'switcher', 'label' => __( 'Show contents list', 'amk-platform' ), 'default' => 'yes' ),
					'doc_tabs'  => array( 'type' => 'switcher', 'label' => __( 'Show links between legal pages (tabs)', 'amk-platform' ), 'default' => 'yes' ),
					'register'  => array( 'type' => 'switcher', 'label' => __( 'Show cookie table', 'amk-platform' ), 'default' => '' ),
					'cookies'   => array(
						'type'      => 'repeater',
						'label'     => __( 'Cookies', 'amk-platform' ),
						'fields'    => array(
							'name'     => array( 'type' => 'text', 'label' => __( 'Cookie', 'amk-platform' ), 'default' => '' ),
							'provider' => array( 'type' => 'text', 'label' => __( 'Set by', 'amk-platform' ), 'default' => '' ),
							'purpose'  => array( 'type' => 'text', 'label' => __( 'Purpose', 'amk-platform' ), 'default' => '' ),
							'duration' => array( 'type' => 'text', 'label' => __( 'How long', 'amk-platform' ), 'default' => '' ),
						),
						'default'   => AMK_Legal::cookie_register(),
						'condition' => array( 'register' => 'yes' ),
						'title_field' => '{{{ name }}}',
					),
				),
			),
		);
	}

	protected function html( $s ) {
		$presets = AMK_Legal::presets();
		$key     = $this->v( $s, 'preset', 'terms' );
		$secs    = isset( $presets[ $key ] ) ? $presets[ $key ]['sections'] : array();
		foreach ( (array) $this->v( $s, 'sections', array() ) as $own ) {
			if ( '' !== trim( (string) $own['q'] ) ) {
				$secs[] = array( $own['q'], $own['a'] );
			}
		}
		$title = $this->v( $s, 'title', isset( $presets[ $key ] ) ? $presets[ $key ]['title'] : '' );
		$html  = '';
		if ( $this->on( $s, 'doc_tabs' ) ) {
			$nav = '';
			foreach ( array( 'terms' => $presets['terms']['title'], 'privacy' => $presets['privacy']['title'], 'cookies' => $presets['cookies']['title'] ) as $k => $l ) {
				if ( amk_page_id( $k ) && 'publish' === get_post_status( amk_page_id( $k ) ) ) {
					$cur  = $k === $key;
					$nav .= '<a class="amk-seg__btn' . ( $cur ? ' is-active' : '' ) . '" href="' . esc_url( amk_page_url( $k ) ) . '"' . ( $cur ? ' aria-current="page"' : '' ) . '>' . esc_html( $l ) . '</a>';
				}
			}
			$html .= $nav ? '<nav class="amk-seg amk-legal__tabs" aria-label="' . esc_attr__( 'Legal pages', 'amk-platform' ) . '">' . $nav . '</nav>' : '';
		}
		$html .= '<h1 class="amk-h amk-h1 amk-h--md">' . esc_html( $title ) . '</h1>';
		if ( AMK_UI::visible( $this->v( $s, 'updated' ) ) ) {
			/* translators: %s date */
			$html .= '<p class="amk-muted' . ( amk_has_placeholder( $s['updated'] ) ? ' amk-placeholder' : '' ) . '">' . esc_html( sprintf( __( 'Last updated: %s', 'amk-platform' ), $s['updated'] ) ) . '</p>';
		}
		if ( AMK_UI::can_see_notes() ) {
			$html .= '<div class="amk-editor-note" role="note">' . esc_html__( 'Starter text: please have this checked (e.g. by a solicitor or a template service) before launch. Highlighted [notes] are only visible to you.', 'amk-platform' ) . '</div>';
		}
		$toc  = '';
		$body = '';
		foreach ( $secs as $i => $sec ) {
			$id    = 'section-' . ( $i + 1 );
			$toc  .= '' === $sec[0] ? '' : '<li><a href="#' . esc_attr( $id ) . '">' . esc_html( $sec[0] ) . '</a></li>';
			$body .= '<section class="amk-legal__sec" id="' . esc_attr( $id ) . '">' . ( '' === $sec[0] ? '' : '<h2>' . esc_html( $sec[0] ) . '</h2>' ) . AMK_Legal::body( $sec[1] ) . '</section>';
		}
		if ( $this->on( $s, 'register' ) ) {
			$rows = '';
			foreach ( (array) $this->v( $s, 'cookies', array() ) as $c ) {
				$rows .= '<tr><th scope="row">' . esc_html( $c['name'] ) . '</th><td data-label="' . esc_attr__( 'Set by', 'amk-platform' ) . '">' . esc_html( $c['provider'] ) . '</td><td data-label="' . esc_attr__( 'Purpose', 'amk-platform' ) . '">' . esc_html( $c['purpose'] ) . '</td><td data-label="' . esc_attr__( 'How long', 'amk-platform' ) . '">' . esc_html( $c['duration'] ) . '</td></tr>';
			}
			if ( $rows ) {
				$toc  .= '<li><a href="#cookie-list">' . esc_html__( 'Cookies we use', 'amk-platform' ) . '</a></li>';
				$body .= '<section class="amk-legal__sec" id="cookie-list"><h2>' . esc_html__( 'Cookies we use', 'amk-platform' ) . '</h2><div class="amk-table-wrap"><table class="amk-table"><thead><tr><th scope="col">' . esc_html__( 'Cookie', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Set by', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Purpose', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'How long', 'amk-platform' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div></section>';
			}
		}
		if ( $this->on( $s, 'toc' ) && $toc ) {
			$html .= '<nav class="amk-legal__toc" aria-label="' . esc_attr__( 'Contents', 'amk-platform' ) . '"><strong>' . esc_html__( 'Contents', 'amk-platform' ) . '</strong><ol>' . $toc . '</ol></nav>';
		}
		return $this->section( '<article class="amk-legal">' . $html . $body . '</article>', 'amk-sec--legal amk-sec--narrow' );
	}
}
