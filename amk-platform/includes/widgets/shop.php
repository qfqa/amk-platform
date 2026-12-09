<?php
/**
 * Shop widget: Resources grid (real WooCommerce products).
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resources grid.
 */
class AMK_Widget_Resources extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-resources';
	}

	public function get_title() {
		return __( 'Resources grid', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-products';
	}

	public function group() {
		return 'shop';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				array(
					'note'       => array( 'type' => 'note', 'label' => __( 'Shows published WooCommerce products in the "Resources" category. Free = price £0. Tag products "Language" or "Literature" for the subject filter.', 'amk-platform' ) ),
					'mode'       => array( 'type' => 'select', 'label' => __( 'Layout', 'amk-platform' ), 'options' => array( 'compact' => __( 'Compact (home page)', 'amk-platform' ), 'full' => __( 'Full shop with filters and search', 'amk-platform' ) ), 'default' => 'full' ),
				) + self::heading_controls( __( 'Resources', 'amk-platform' ), __( 'Downloadable learning materials', 'amk-platform' ), __( 'Free resources for everyone. Premium resources can be bought by anyone, so you don\'t need to be one of my students.', 'amk-platform' ) ) + array(
					'count'      => array( 'type' => 'number', 'label' => __( 'How many to show at first', 'amk-platform' ), 'default' => 8, 'max' => 48 ),
					'paid_cta'   => array( 'type' => 'text', 'label' => __( 'Paid button label', 'amk-platform' ), 'default' => __( 'Add to basket', 'amk-platform' ) ),
					'btn'        => array( 'type' => 'text', 'label' => __( 'Button under the grid (compact)', 'amk-platform' ), 'default' => __( 'Browse all resources', 'amk-platform' ) ),
					'btn_link'   => array( 'type' => 'link', 'label' => __( 'Button link', 'amk-platform' ), 'default' => 'amk:page:resources' ),
					'more_label' => array( 'type' => 'text', 'label' => __( '"Show more" label (full)', 'amk-platform' ), 'default' => __( 'Show more', 'amk-platform' ) ),
				),
			),
		);
	}

	protected function html( $s ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return AMK_UI::editor_empty( __( 'Resources grid: WooCommerce is not active.', 'amk-platform' ) );
		}
		$full = 'compact' !== $this->v( $s, 'mode' );
		$per  = max( 1, (int) $this->v( $s, 'count', $full ? 8 : 4 ) );
		// phpcs:disable WordPress.Security.NonceVerification
		$q    = $full && isset( $_GET['rs'] ) ? sanitize_text_field( wp_unslash( $_GET['rs'] ) ) : '';
		$type = $full && isset( $_GET['rtype'] ) ? sanitize_key( wp_unslash( $_GET['rtype'] ) ) : 'all';
		$subj = $full && isset( $_GET['rsubj'] ) ? sanitize_key( wp_unslash( $_GET['rsubj'] ) ) : 'all';
		$page = $full && isset( $_GET['rpage'] ) ? max( 1, absint( $_GET['rpage'] ) ) : 1;
		// phpcs:enable
		$res  = AMK_Woo::query_resources( array( 'type' => $type, 'subject' => $subj, 's' => $q, 'page' => 1, 'per_page' => $per * $page ) );
		$cta  = $this->v( $s, 'paid_cta' );
		$grid = '';
		foreach ( $res['products'] as $p ) {
			$grid .= AMK_Woo::card( $p, $cta );
		}
		if ( ! $grid ) {
			$grid = '<p class="amk-empty">' . esc_html( $q ? __( 'No resources match your search. Try another word or clear the filters.', 'amk-platform' ) : __( 'New resources are coming soon.', 'amk-platform' ) ) . '</p>';
		}
		$kind = array( 'all' => __( 'All', 'amk-platform' ), 'free' => __( 'Free', 'amk-platform' ), 'paid' => __( 'Premium', 'amk-platform' ) );
		$seg  = '<div class="amk-seg" role="group" aria-label="' . esc_attr__( 'Price', 'amk-platform' ) . '">';
		foreach ( $kind as $k => $l ) {
			$seg .= '<a class="amk-seg__btn' . ( $k === $type ? ' is-active' : '' ) . '" href="' . esc_url( add_query_arg( 'rtype', $k ) ) . '" data-type="' . esc_attr( $k ) . '" aria-pressed="' . ( $k === $type ? 'true' : 'false' ) . '" role="button">' . esc_html( $l ) . '</a>';
		}
		$seg .= '</div>';
		$data = ' data-amk-resources data-per="' . (int) $per . '" data-cta="' . esc_attr( $cta ) . '" data-type="' . esc_attr( $type ) . '" data-subject="' . esc_attr( $subj ) . '" data-s="' . esc_attr( $q ) . '" data-page="' . (int) $page . '" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '"';
		if ( ! $full ) {
			$head = '<div class="amk-head-row">' . $this->head( $s ) . $seg . '</div>';
			$body = '<div class="amk-grid amk-grid--res" data-amk-grid aria-live="polite">' . $grid . '</div><div class="amk-center">' . AMK_UI::btn( $this->v( $s, 'btn' ), $this->v( $s, 'btn_link' ), 'outline', array( 'size' => 'lg' ) ) . '</div>';
			return $this->section( '<div class="amk-res"' . $data . '>' . $head . $body . '</div>', 'amk-sec--res' );
		}
		$chips = '<div class="amk-chipgroup" role="group" aria-label="' . esc_attr__( 'Subject', 'amk-platform' ) . '">';
		foreach ( array( 'all' => __( 'All subjects', 'amk-platform' ), 'language' => __( 'Language', 'amk-platform' ), 'literature' => __( 'Literature', 'amk-platform' ) ) as $k => $l ) {
			$chips .= '<a class="amk-chipbtn' . ( $k === $subj ? ' is-active' : '' ) . '" href="' . esc_url( add_query_arg( 'rsubj', $k ) ) . '" data-subject="' . esc_attr( $k ) . '" aria-pressed="' . ( $k === $subj ? 'true' : 'false' ) . '" role="button">' . esc_html( $l ) . '</a>';
		}
		$chips .= '</div>';
		/* translators: %d count */
		$count = sprintf( _n( '%d resource', '%d resources', $res['total'], 'amk-platform' ), $res['total'] );
		$bar   = '<div class="amk-toolbar"><div class="amk-toolbar__filters">' . $seg . $chips . '</div><span class="amk-toolbar__count" data-amk-count aria-live="polite">' . esc_html( $count ) . '</span></div>';
		$more  = ( $res['total'] > count( $res['products'] ) ) ? '<div class="amk-center"><a class="amk-btn amk-btn--outline" data-amk-more href="' . esc_url( add_query_arg( 'rpage', $page + 1 ) ) . '">' . esc_html( $this->v( $s, 'more_label', __( 'Show more', 'amk-platform' ) ) ) . '</a></div>' : '';
		return $this->section( '<div class="amk-res amk-res--full"' . $data . '>' . $bar . '<div class="amk-grid amk-grid--res" data-amk-grid aria-live="polite">' . $grid . '</div>' . $more . '</div>', 'amk-sec--res amk-sec--res-full' );
	}
}
