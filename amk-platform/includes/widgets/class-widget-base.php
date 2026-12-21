<?php
/**
 * Base class for all AMK Elementor widgets.
 *
 * Controls are declared as a light array (schema) and built with plain
 * Elementor controls only — no database queries while the editor loads.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Repeater;
use Elementor\Widget_Base;

/**
 * AMK widget base.
 */
abstract class AMK_Widget_Base extends Widget_Base {

	/**
	 * Widget group (Troubleshooting switches).
	 *
	 * @return string
	 */
	abstract public function group();

	/**
	 * Controls schema: section key => [ label, controls[] ].
	 *
	 * @return array
	 */
	abstract protected function schema();

	/**
	 * Markup.
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	abstract protected function html( $s );

	/**
	 * Short slug used in CSS classes.
	 *
	 * @return string
	 */
	public function slug() {
		return substr( $this->get_name(), 4 );
	}

	/**
	 * Categories.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( 'amk-english-tutoring' );
	}

	/**
	 * Keywords.
	 *
	 * @return array
	 */
	public function get_keywords() {
		return array( 'amk', 'english', 'tutoring' );
	}

	/**
	 * Icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-apps';
	}

	/**
	 * Styles.
	 *
	 * @return array
	 */
	public function get_style_depends() {
		return array( 'amk-front' );
	}

	/**
	 * Scripts.
	 *
	 * @return array
	 */
	public function get_script_depends() {
		return array( 'amk-front' );
	}

	/**
	 * Output depends on the visitor (forms, access, progress): never cache.
	 *
	 * @return bool
	 */
	protected function is_dynamic_content(): bool {
		return true;
	}

	/**
	 * Help link in the editor panel.
	 *
	 * @return string
	 */
	public function get_custom_help_url() {
		return admin_url( 'admin.php?page=amk-help' );
	}

	/**
	 * Link help text.
	 *
	 * @return string
	 */
	protected static function link_help() {
		return __( 'A page address (https://…) or a shortcut: amk:cta (discovery call), amk:join (membership checkout), amk:page:classes, amk:contact:discovery-call. Leave empty to hide.', 'amk-platform' );
	}

	/**
	 * Build controls from the schema + shared style controls.
	 */
	protected function register_controls() {
		$this->studio_controls();
		foreach ( $this->schema() as $key => $section ) {
			$this->start_controls_section(
				'sec_' . $key,
				array(
					'label' => $section[0],
					'tab'   => isset( $section[2] ) ? $section[2] : Controls_Manager::TAB_CONTENT,
				)
			);
			foreach ( $section[1] as $id => $def ) {
				$this->add_amk_control( $this, $id, $def );
			}
			$this->end_controls_section();
		}
		$this->shared_style_controls();
	}

	/**
	 * "Use the text from AMK Studio" for widgets whose text Studio edits (Website content).
	 */
	protected function studio_controls() {
		$pages = class_exists( 'AMK_Studio_Site' ) ? AMK_Studio_Site::studio_widgets() : array();
		if ( ! array_key_exists( $this->get_name(), $pages ) ) {
			return;
		}
		$where = array(
			''      => __( 'On every page, the "Last updated" date comes from AMK Studio → Website content → Legal pages when it is set there. The text of the document is the same everywhere.', 'amk-platform' ),
			'home'  => __( 'On the Home page this section shows the text and photos from AMK Studio → Website content. The settings below are used for anything not changed in Studio, and everywhere when this is off. On other pages this switch does nothing.', 'amk-platform' ),
			'about' => __( 'On the About page this section shows the text and photos from AMK Studio → Website content. The settings below are used for anything not changed in Studio, and everywhere when this is off. On other pages this switch does nothing.', 'amk-platform' ),
		);
		$this->start_controls_section(
			'sec_amk_studio',
			array(
				'label' => __( 'AMK Studio', 'amk-platform' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);
		$this->add_control(
			'amk_studio',
			array(
				'label'        => __( 'Use the text from AMK Studio', 'amk-platform' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);
		$this->add_control(
			'amk_studio_note',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html( $where[ $pages[ $this->get_name() ] ] ),
				'content_classes' => 'elementor-descriptor',
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Default values of the content controls (for AMK Studio, which shows what a widget shows).
	 *
	 * @return array
	 */
	public function amk_defaults() {
		$out = array();
		foreach ( $this->schema() as $section ) {
			foreach ( $section[1] as $id => $def ) {
				if ( isset( $def['type'] ) && 'media' === $def['type'] ) {
					$out[ $id ] = array(
						'url' => AMK_URL . 'assets/images/' . ( isset( $def['file'] ) ? $def['file'] : 'student-writing.jpg' ),
						'id'  => '',
					);
				} elseif ( isset( $def['type'] ) && 'switcher' === $def['type'] ) {
					$out[ $id ] = isset( $def['default'] ) ? $def['default'] : '';
				} elseif ( array_key_exists( 'default', $def ) ) {
					$out[ $id ] = $def['default'];
				}
			}
		}
		return $out;
	}

	/**
	 * Add one control.
	 *
	 * @param object $target Widget or Repeater.
	 * @param string $id     Control id.
	 * @param array  $def    Definition: type, label, default, options, help, condition, fields, title_field.
	 */
	protected function add_amk_control( $target, $id, $def ) {
		$type = $def['type'];
		$args = array( 'label' => isset( $def['label'] ) ? $def['label'] : '' );
		if ( isset( $def['default'] ) ) {
			$args['default'] = $def['default'];
		}
		if ( ! empty( $def['help'] ) ) {
			$args['description'] = $def['help'];
		}
		if ( ! empty( $def['condition'] ) ) {
			$args['condition'] = $def['condition'];
		}
		switch ( $type ) {
			case 'text':
				$args['type']        = Controls_Manager::TEXT;
				$args['label_block'] = true;
				break;
			case 'link':
				$args['type']        = Controls_Manager::TEXT;
				$args['label_block'] = true;
				$args['placeholder'] = 'https://';
				if ( empty( $args['description'] ) ) {
					$args['description'] = self::link_help();
				}
				break;
			case 'textarea':
				$args['type'] = Controls_Manager::TEXTAREA;
				$args['rows'] = isset( $def['rows'] ) ? $def['rows'] : 3;
				break;
			case 'switcher':
				$args['type']         = Controls_Manager::SWITCHER;
				$args['label_on']     = __( 'On', 'amk-platform' );
				$args['label_off']    = __( 'Off', 'amk-platform' );
				$args['return_value'] = 'yes';
				break;
			case 'select':
				$args['type']    = Controls_Manager::SELECT;
				$args['options'] = $def['options'];
				break;
			case 'number':
				$args['type'] = Controls_Manager::NUMBER;
				$args['min']  = isset( $def['min'] ) ? $def['min'] : 0;
				$args['max']  = isset( $def['max'] ) ? $def['max'] : 100;
				break;
			case 'media':
				$args['type']    = Controls_Manager::MEDIA;
				$args['default'] = array( 'url' => AMK_URL . 'assets/images/' . ( isset( $def['file'] ) ? $def['file'] : 'student-writing.jpg' ) );
				break;
			case 'note':
				$args['type']            = Controls_Manager::RAW_HTML;
				$args['raw']             = esc_html( $def['label'] );
				$args['content_classes'] = 'elementor-descriptor';
				unset( $args['label'] );
				break;
			case 'repeater':
				$rep = new Repeater();
				foreach ( $def['fields'] as $fid => $fdef ) {
					$this->add_amk_control( $rep, $fid, $fdef );
				}
				$args['type']        = Controls_Manager::REPEATER;
				$args['fields']      = $rep->get_controls();
				$args['title_field'] = isset( $def['title_field'] ) ? $def['title_field'] : '{{{ ' . array_key_first( $def['fields'] ) . ' }}}';
				break;
		}
		$target->add_control( $id, $args );
	}

	/**
	 * Shared Style tab: colours (CSS variables), heading typography,
	 * section padding (responsive) and the animation switch.
	 */
	protected function shared_style_controls() {
		$this->start_controls_section(
			'amk_style',
			array(
				'label' => __( 'Colours and spacing', 'amk-platform' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$colours = array(
			'amk_c_bg'      => array( __( 'Section background', 'amk-platform' ), '--amk-sec-bg' ),
			'amk_c_navy'    => array( __( 'Main colour (navy)', 'amk-platform' ), '--amk-navy' ),
			'amk_c_gold'    => array( __( 'Accent colour (gold)', 'amk-platform' ), '--amk-gold' ),
			'amk_c_heading' => array( __( 'Heading colour', 'amk-platform' ), '--amk-heading' ),
			'amk_c_text'    => array( __( 'Text colour', 'amk-platform' ), '--amk-text' ),
		);
		foreach ( $colours as $id => $c ) {
			$this->add_control(
				$id,
				array(
					'label'     => $c[0],
					'type'      => Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .amk-w' => $c[1] . ': {{VALUE}};' ),
				)
			);
		}
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'amk_heading_typo',
				'label'    => __( 'Heading typography', 'amk-platform' ),
				'selector' => '{{WRAPPER}} .amk-h',
			)
		);
		$this->add_responsive_control(
			'amk_pad',
			array(
				'label'       => __( 'Section padding', 'amk-platform' ),
				'type'        => Controls_Manager::DIMENSIONS,
				'size_units'  => array( 'px', 'em', 'vh' ),
				'description' => __( 'Leave empty to use the design spacing (smaller on tablet and mobile automatically).', 'amk-platform' ),
				'selectors'   => array( '{{WRAPPER}} .amk-sec' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_control(
			'amk_anim',
			array(
				'label'        => __( 'Animations', 'amk-platform' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'description'  => __( 'Rise-in, hover and scroll effects. Always off for visitors who ask their device for reduced motion.', 'amk-platform' ),
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Render.
	 */
	protected function render() {
		if ( AMK_Settings::group_disabled( $this->group() ) ) {
			return;
		}
		$s = $this->get_settings_for_display();
		if ( class_exists( 'AMK_Studio_Site' ) ) {
			$s = AMK_Studio_Site::apply( $this->get_name(), $s );
		}
		$html = $this->html( $s );
		if ( '' === $html ) {
			return;
		}
		$cls = 'amk amk-w amk-w--' . $this->slug() . ( ( isset( $s['amk_anim'] ) && 'yes' !== $s['amk_anim'] ) ? ' amk-noanim' : '' );
		echo '<div class="' . esc_attr( $cls ) . '">' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- every widget escapes its own output.
	}

	/**
	 * No live JS template: the editor uses the server render.
	 */
	protected function content_template() {}

	/* ---------------------------------------------------------------------
	 * Small helpers for widgets
	 * ------------------------------------------------------------------- */

	/**
	 * Setting value.
	 *
	 * @param array  $s   Settings.
	 * @param string $key Key.
	 * @param mixed  $def Default.
	 * @return mixed
	 */
	protected function v( $s, $key, $def = '' ) {
		return isset( $s[ $key ] ) && '' !== $s[ $key ] ? $s[ $key ] : $def;
	}

	/**
	 * Switch on?
	 *
	 * @param array  $s   Settings.
	 * @param string $key Key.
	 * @return bool
	 */
	protected function on( $s, $key ) {
		return isset( $s[ $key ] ) && 'yes' === $s[ $key ];
	}

	/**
	 * Section wrapper.
	 *
	 * @param string $inner   Inner HTML.
	 * @param string $variant Variant classes.
	 * @param string $id      Anchor id.
	 * @return string
	 */
	protected function section( $inner, $variant = '', $id = '' ) {
		return '<section class="amk-sec ' . esc_attr( $variant ) . '"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '><div class="amk-container">' . $inner . '</div></section>';
	}

	/**
	 * Heading block from standard keys.
	 *
	 * @param array  $s     Settings.
	 * @param string $tag   Tag.
	 * @param string $class Class.
	 * @return string
	 */
	protected function head( $s, $tag = 'h2', $class = '' ) {
		return AMK_UI::heading(
			array(
				'eyebrow' => $this->v( $s, 'eyebrow' ),
				'title'   => $this->v( $s, 'title' ),
				'text'    => $this->v( $s, 'text' ),
				'tag'     => $tag,
				'class'   => $class,
			)
		);
	}

	/**
	 * Standard heading controls.
	 *
	 * @param string $eyebrow Eyebrow.
	 * @param string $title   Title.
	 * @param string $text    Text.
	 * @return array
	 */
	protected static function heading_controls( $eyebrow, $title, $text = '' ) {
		return array(
			'eyebrow' => array( 'type' => 'text', 'label' => __( 'Small label above', 'amk-platform' ), 'default' => $eyebrow ),
			'title'   => array( 'type' => 'textarea', 'label' => __( 'Heading', 'amk-platform' ), 'default' => $title, 'rows' => 2, 'help' => __( 'Wrap words in *stars* to give them the gold highlight.', 'amk-platform' ) ),
			'text'    => array( 'type' => 'textarea', 'label' => __( 'Text', 'amk-platform' ), 'default' => $text ),
		);
	}
}
