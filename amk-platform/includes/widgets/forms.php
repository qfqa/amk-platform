<?php
/**
 * Form widgets: Enquiry form, Review form, Newsletter, Help tabs.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Enquiry form.
 */
class AMK_Widget_Enquiry extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-enquiry';
	}

	public function get_title() {
		return __( 'Enquiry form', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-form-horizontal';
	}

	public function group() {
		return 'forms';
	}

	protected function schema() {
		return array(
			'form'  => array(
				__( 'Form', 'amk-platform' ),
				array(
					'note'          => array( 'type' => 'note', 'label' => __( 'Enquiries are saved in AMK → Enquiries and emailed to the address in AMK → Email delivery. A link like /contact/?enquiry=discovery-call pre-selects the topic.', 'amk-platform' ) ),
					'title'         => array( 'type' => 'text', 'label' => __( 'Form title', 'amk-platform' ), 'default' => __( 'Send an enquiry', 'amk-platform' ) ),
					'name_label'    => array( 'type' => 'text', 'label' => __( 'Name label', 'amk-platform' ), 'default' => __( 'Parent / guardian name', 'amk-platform' ) ),
					'year_label'    => array( 'type' => 'text', 'label' => __( 'Year group label', 'amk-platform' ), 'default' => __( 'Child\'s year group', 'amk-platform' ) ),
					'topic_label'   => array( 'type' => 'text', 'label' => __( 'Topic label', 'amk-platform' ), 'default' => __( 'I\'m enquiring about', 'amk-platform' ) ),
					'consent'       => array( 'type' => 'text', 'label' => __( 'Consent text ({terms} and {privacy} become links)', 'amk-platform' ), 'default' => __( 'I agree to the {terms} and {privacy}.', 'amk-platform' ) ),
					'button'        => array( 'type' => 'text', 'label' => __( 'Button', 'amk-platform' ), 'default' => __( 'Send enquiry', 'amk-platform' ) ),
					'recipients'    => array( 'type' => 'text', 'label' => __( 'Send to (optional, comma-separated; empty = Email delivery settings)', 'amk-platform' ), 'default' => '' ),
				),
			),
			'aside' => array(
				__( 'Side boxes', 'amk-platform' ),
				array(
					'aside_on'   => array( 'type' => 'switcher', 'label' => __( 'Show side boxes', 'amk-platform' ), 'default' => 'yes' ),
					'box_title'  => array( 'type' => 'text', 'label' => __( 'Contact box title', 'amk-platform' ), 'default' => __( 'Contact details', 'amk-platform' ) ),
					'call_title' => array( 'type' => 'text', 'label' => __( 'Discovery call box title', 'amk-platform' ), 'default' => __( 'Free discovery call', 'amk-platform' ) ),
					'call_text'  => array( 'type' => 'textarea', 'label' => __( 'Discovery call box text', 'amk-platform' ), 'default' => __( '15 minutes to talk through your child\'s needs and the right class. No obligation.', 'amk-platform' ) ),
					'call_btn'   => array( 'type' => 'text', 'label' => __( 'Discovery call button', 'amk-platform' ), 'default' => __( 'Pick a time', 'amk-platform' ) ),
				),
			),
		);
	}

	protected function html( $s ) {
		$rcpt = '';
		if ( $this->v( $s, 'recipients' ) ) {
			$rcpt = implode( ',', array_filter( array_map( 'sanitize_email', array_map( 'trim', explode( ',', $s['recipients'] ) ) ) ) );
		}
		$form = AMK_UI::enquiry_form(
			array(
				'title'       => $this->v( $s, 'title' ),
				'name_label'  => $this->v( $s, 'name_label', __( 'Parent / guardian name', 'amk-platform' ) ),
				'year_label'  => $this->v( $s, 'year_label', __( 'Child\'s year group', 'amk-platform' ) ),
				'topic_label' => $this->v( $s, 'topic_label', __( 'I\'m enquiring about', 'amk-platform' ) ),
				'consent'     => $this->v( $s, 'consent', __( 'I agree to the {terms} and {privacy}.', 'amk-platform' ) ),
				'button'      => $this->v( $s, 'button', __( 'Send enquiry', 'amk-platform' ) ),
				'recipients'  => $rcpt,
			)
		);
		$aside = '';
		if ( $this->on( $s, 'aside_on' ) ) {
			$booking = amk_normalize_url( amk_setting( 'booking_url' ) );
			$btn     = $booking ? AMK_UI::btn( $this->v( $s, 'call_btn' ), $booking, 'gold' ) : '<a class="amk-btn amk-btn--gold" href="' . esc_url( amk_contact_url( 'discovery-call' ) ) . '" data-amk-topic="discovery-call">' . esc_html( $this->v( $s, 'call_btn' ) ) . '</a>';
			$aside   = '<aside class="amk-enq__aside">' . AMK_UI::contact_box( array( 'title' => $this->v( $s, 'box_title' ) ) ) . '<div class="amk-callbox"><strong>' . esc_html( $this->v( $s, 'call_title' ) ) . '</strong>' . AMK_UI::text( $this->v( $s, 'call_text' ), 'p' ) . $btn . '</div></aside>';
		}
		return $this->section( '<div class="amk-enq amk-rise amk-d3">' . $form . $aside . '</div>', 'amk-sec--enquiry', 'enquiry-form' );
	}
}

/**
 * Review form.
 */
class AMK_Widget_Review extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-review';
	}

	public function get_title() {
		return __( 'Review form', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-review';
	}

	public function group() {
		return 'forms';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				self::heading_controls( __( 'Share your experience', 'amk-platform' ), __( 'Leave a review', 'amk-platform' ), __( 'Your feedback helps other families decide. Reviews are checked before they appear.', 'amk-platform' ) ) + array(
					'google_label' => array( 'type' => 'text', 'label' => __( 'Google review button (shown only when a Google review link is set in Settings)', 'amk-platform' ), 'default' => __( 'Review us on Google', 'amk-platform' ) ),
					'button'       => array( 'type' => 'text', 'label' => __( 'Submit button', 'amk-platform' ), 'default' => __( 'Submit review', 'amk-platform' ) ),
				),
			),
		);
	}

	protected function html( $s ) {
		$g    = amk_normalize_url( amk_setting( 'google_review_url' ) );
		$left = '<div class="amk-review__text">' . $this->head( $s ) . ( $g ? AMK_UI::btn( $this->v( $s, 'google_label' ), $g, 'outline' ) : '' ) . '</div>';
		$form = AMK_UI::review_form( array( 'button' => $this->v( $s, 'button', __( 'Submit review', 'amk-platform' ) ) ) );
		return $this->section( '<div class="amk-review amk-reveal">' . $left . $form . '</div>', 'amk-sec--review', 'leave-review' );
	}
}

/**
 * Newsletter.
 */
class AMK_Widget_Newsletter extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-newsletter';
	}

	public function get_title() {
		return __( 'Newsletter', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-mail';
	}

	public function group() {
		return 'forms';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				array(
					'title'   => array( 'type' => 'textarea', 'label' => __( 'Heading', 'amk-platform' ), 'default' => __( 'Get new resources first', 'amk-platform' ) ),
					'text'    => array( 'type' => 'textarea', 'label' => __( 'Text', 'amk-platform' ), 'default' => __( 'Occasional emails when new resources and masterclasses go live.', 'amk-platform' ) ),
					'consent' => array( 'type' => 'textarea', 'label' => __( 'Consent wording (saved with each sign-up)', 'amk-platform' ), 'default' => __( 'Occasional emails when new resources and masterclasses go live. Unsubscribe any time.', 'amk-platform' ) ),
					'button'  => array( 'type' => 'text', 'label' => __( 'Button', 'amk-platform' ), 'default' => __( 'Join', 'amk-platform' ) ),
					'colour'  => array( 'type' => 'select', 'label' => __( 'Colour', 'amk-platform' ), 'options' => array( 'navy' => __( 'Navy', 'amk-platform' ), 'light' => __( 'Light', 'amk-platform' ) ), 'default' => 'navy' ),
				),
			),
		);
	}

	protected function html( $s ) {
		$navy = 'light' !== $this->v( $s, 'colour' );
		$form = AMK_UI::newsletter_form( array( 'button' => $this->v( $s, 'button', __( 'Join', 'amk-platform' ) ), 'consent' => $this->v( $s, 'consent' ), 'dark' => $navy ) );
		$in   = '<div class="amk-nl amk-nl--' . ( $navy ? 'navy' : 'light' ) . ' amk-reveal"><div>' . AMK_UI::text( $this->v( $s, 'title' ), 'h2', 'amk-h amk-h2 amk-h--sm', true ) . AMK_UI::text( $this->v( $s, 'text' ), 'p' ) . '</div>' . $form . '</div>';
		return $this->section( $in, 'amk-sec--nl' );
	}
}

/**
 * Help tabs (FAQs / Terms).
 */
class AMK_Widget_Help_Tabs extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-help-tabs';
	}

	public function get_title() {
		return __( 'Help tabs', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-tabs';
	}

	public function group() {
		return 'forms';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				array(
					'title'      => array( 'type' => 'textarea', 'label' => __( 'Heading', 'amk-platform' ), 'default' => __( 'Help & information', 'amk-platform' ) ),
					'faq_tab'    => array( 'type' => 'text', 'label' => __( 'FAQ tab label', 'amk-platform' ), 'default' => __( 'FAQs', 'amk-platform' ) ),
					'group'      => array( 'type' => 'select', 'label' => __( 'FAQ group', 'amk-platform' ), 'options' => array( 'all' => __( 'All', 'amk-platform' ) ) + AMK_CPTs::options( 'faq_group' ), 'default' => 'all' ),
					'faq_note'   => array( 'type' => 'text', 'label' => __( 'Note under the FAQs', 'amk-platform' ), 'default' => __( 'Still have a question? Use the enquiry form above.', 'amk-platform' ) ),
					'terms_tab'  => array( 'type' => 'text', 'label' => __( 'Terms tab label (empty = no terms tab)', 'amk-platform' ), 'default' => __( 'Terms & Conditions', 'amk-platform' ) ),
					'terms_src'  => array( 'type' => 'select', 'label' => __( 'Terms come from', 'amk-platform' ), 'options' => array( 'preset' => __( 'The Terms & Conditions starter text', 'amk-platform' ), 'own' => __( 'My own sections below', 'amk-platform' ) ), 'default' => 'preset' ),
					'sections'   => array(
						'type'      => 'repeater',
						'label'     => __( 'Own terms sections', 'amk-platform' ),
						'fields'    => array(
							'q' => array( 'type' => 'text', 'label' => __( 'Title', 'amk-platform' ), 'default' => '' ),
							'a' => array( 'type' => 'textarea', 'label' => __( 'Text ([notes] are hidden from visitors)', 'amk-platform' ), 'default' => '', 'rows' => 6 ),
						),
						'default'   => array(),
						'condition' => array( 'terms_src' => 'own' ),
					),
					'terms_note' => array( 'type' => 'text', 'label' => __( 'Note under the terms', 'amk-platform' ), 'default' => __( 'Full terms: see the Terms & Conditions page.', 'amk-platform' ) ),
				),
			),
		);
	}

	protected function html( $s ) {
		$faq   = AMK_UI::accordion( AMK_UI::faq_items( $this->v( $s, 'group', 'all' ), 50 ), array( 'id' => 'amk-help-faq' ) );
		$items = 'own' === $this->v( $s, 'terms_src' ) ? (array) $this->v( $s, 'sections', array() ) : AMK_Legal::as_items( 'terms' );
		$terms = $this->v( $s, 'terms_tab' ) ? AMK_UI::accordion( $items, array( 'id' => 'amk-help-terms', 'legal' => true ) ) : '';
		$tabs  = array();
		if ( $faq ) {
			$tabs['faq'] = array( $this->v( $s, 'faq_tab' ), $faq, $this->v( $s, 'faq_note' ) );
		}
		if ( $terms ) {
			$note = $this->v( $s, 'terms_note' );
			if ( $note && amk_page_id( 'terms' ) ) {
				$note = '<a href="' . esc_url( amk_page_url( 'terms' ) ) . '">' . esc_html( $note ) . '</a>';
			} else {
				$note = esc_html( $note );
			}
			$tabs['terms'] = array( $this->v( $s, 'terms_tab' ), $terms, $note, true );
		}
		if ( ! $tabs ) {
			return AMK_UI::editor_empty( __( 'Help tabs: no FAQs published yet.', 'amk-platform' ) );
		}
		$head = '<div class="amk-head-row amk-reveal">' . AMK_UI::text( $this->v( $s, 'title' ), 'h2', 'amk-h amk-h2', true );
		$list = '';
		$pan  = '';
		$i    = 0;
		foreach ( $tabs as $k => $t ) {
			$on    = 0 === $i;
			$list .= '<button type="button" role="tab" class="amk-seg__btn' . ( $on ? ' is-active' : '' ) . '" id="amk-help-tab-' . esc_attr( $k ) . '" aria-controls="amk-help-' . esc_attr( $k ) . '" aria-selected="' . ( $on ? 'true' : 'false' ) . '" data-tab="' . esc_attr( $k ) . '"' . ( $on ? '' : ' tabindex="-1"' ) . '>' . esc_html( $t[0] ) . '</button>';
			$pan  .= '<div class="amk-tabs__panel" role="tabpanel" id="amk-help-' . esc_attr( $k ) . '" aria-labelledby="amk-help-tab-' . esc_attr( $k ) . '"' . ( $on ? '' : ' hidden' ) . ' data-nojs-show>' . $t[1] . ( $t[2] ? '<p class="amk-muted amk-small">' . ( ! empty( $t[3] ) ? $t[2] : esc_html( $t[2] ) ) . '</p>' : '' ) . '</div>';
			++$i;
		}
		$head .= count( $tabs ) > 1 ? '<div class="amk-seg" role="tablist" aria-label="' . esc_attr( wp_strip_all_tags( $this->v( $s, 'title' ) ) ) . '">' . $list . '</div>' : '';
		$head .= '</div>';
		return $this->section( '<div class="amk-help" data-amk-tabs><span id="faqs"></span>' . $head . $pan . '</div>', 'amk-sec--help amk-sec--narrow', 'help' );
	}
}
