<?php
/**
 * WooCommerce: resources shop (real products, AJAX grid), free downloads,
 * masterclass booking products, Stripe/PayPal-only checkout rules and styling.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce integration.
 */
class AMK_Woo {

	const PER_PAGE = 8;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_amk_resources', array( __CLASS__, 'ajax_resources' ) );
		add_action( 'wp_ajax_nopriv_amk_resources', array( __CLASS__, 'ajax_resources' ) );
		add_action( 'amk_meta_saved', array( __CLASS__, 'sync_masterclass_product' ), 10, 2 );
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		add_filter( 'woocommerce_available_payment_gateways', array( __CLASS__, 'filter_gateways' ), 50 );
		add_filter( 'woocommerce_gateway_title', array( __CLASS__, 'gateway_title' ), 20, 2 );
		add_filter( 'wc_stripe_upe_params', array( __CLASS__, 'stripe_params' ), 20 );
		add_filter( 'wc_stripe_force_save_payment_method', array( __CLASS__, 'stripe_force_save' ), 20, 2 );
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'checkout_fields' ), 50 );
		add_action( 'woocommerce_review_order_before_submit', array( __CLASS__, 'newsletter_optin' ) );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'save_newsletter_optin' ), 10, 3 );
		add_action( 'template_redirect', array( __CLASS__, 'free_download' ), 2 );
		add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'product_fields' ), 5 );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save_product_fields' ) );
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'cart_validation' ), 10, 2 );
		add_filter( 'woocommerce_is_purchasable', array( __CLASS__, 'masterclass_purchasable' ), 20, 2 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'woocommerce_order_button_text', array( __CLASS__, 'order_button_text' ) );
		add_filter( 'woocommerce_return_to_shop_redirect', array( __CLASS__, 'shop_url' ) );
		add_filter( 'woocommerce_return_to_shop_text', array( __CLASS__, 'shop_text' ) );
	}

	/* ---------------------------------------------------------------------
	 * Checkout rules: Stripe + PayPal only
	 * ------------------------------------------------------------------- */

	/**
	 * Keep exactly: Stripe (card / Apple Pay / Google Pay / Klarna) and one PayPal.
	 *
	 * Subscription baskets: Klarna removed; PayPal = WP Swings PayPal (supports renewals).
	 * One-off baskets: PayPal = WooCommerce PayPal Payments (falls back to WP Swings PayPal).
	 *
	 * @param array $gateways Gateways.
	 * @return array
	 */
	public static function filter_gateways( $gateways ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $gateways;
		}
		return self::apply_gateway_rules( $gateways, AMK_Subscriptions::cart_has_subscription() );
	}

	/**
	 * Pure rule function (tested directly).
	 *
	 * @param array $gateways id => gateway.
	 * @param bool  $has_sub  Basket has a subscription.
	 * @return array
	 */
	public static function apply_gateway_rules( $gateways, $has_sub ) {
		$extra = (array) apply_filters( 'amk_extra_allowed_gateways', array() );
		$out   = array();
		foreach ( $gateways as $id => $gw ) {
			$id = (string) $id;
			if ( 0 === strpos( $id, 'stripe' ) || 'ppcp-gateway' === $id || 'wps_paypal' === $id || in_array( $id, $extra, true ) ) {
				$out[ $id ] = $gw;
			}
		}
		if ( $has_sub ) {
			unset( $out['stripe_klarna'], $out['ppcp-gateway'] );
			foreach ( array_keys( $out ) as $id ) {
				if ( 0 === strpos( $id, 'stripe_' ) && ! in_array( $id, array( 'stripe_sepa' ), true ) ) {
					// Only the card/wallet gateway can save a card for renewals.
					unset( $out[ $id ] );
				}
			}
		} elseif ( isset( $out['ppcp-gateway'] ) ) {
			unset( $out['wps_paypal'] );
		}
		return $out;
	}

	/**
	 * Gateway titles as in the design.
	 *
	 * @param string $title Title.
	 * @param string $id    Gateway id.
	 * @return string
	 */
	public static function gateway_title( $title, $id ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $title;
		}
		if ( 'stripe' === $id ) {
			return AMK_Subscriptions::cart_has_subscription() ? __( 'Card, Apple Pay or Google Pay (Stripe)', 'amk-platform' ) : __( 'Card, Apple Pay, Google Pay or Klarna (Stripe)', 'amk-platform' );
		}
		if ( 'ppcp-gateway' === $id || 'wps_paypal' === $id ) {
			return __( 'PayPal', 'amk-platform' );
		}
		return $title;
	}

	/**
	 * Remove Klarna from Stripe's payment element when the basket has a subscription.
	 *
	 * @param array $params Params.
	 * @return array
	 */
	public static function stripe_params( $params ) {
		if ( AMK_Subscriptions::cart_has_subscription() && isset( $params['paymentMethodsConfig'] ) && is_array( $params['paymentMethodsConfig'] ) ) {
			unset( $params['paymentMethodsConfig']['klarna'] );
		}
		return $params;
	}

	/**
	 * Stripe must save the card for subscription renewals.
	 *
	 * @param bool $force    Force.
	 * @param int  $order_id Order.
	 * @return bool
	 */
	public static function stripe_force_save( $force, $order_id = 0 ) {
		if ( AMK_Subscriptions::cart_has_subscription() ) {
			return true;
		}
		if ( $order_id && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				foreach ( $order->get_items() as $item ) {
					if ( 'yes' === get_post_meta( $item->get_product_id(), '_wps_sfw_product', true ) ) {
						return true;
					}
				}
			}
		}
		return $force;
	}

	/**
	 * Only-virtual baskets: name and email only. Guests welcome.
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	public static function checkout_fields( $fields ) {
		if ( ! WC()->cart || WC()->cart->needs_shipping() ) {
			return $fields;
		}
		// Since 2.5.0 the card form collects country and postcode itself (Stripe's card element) when a gateway needs them.
		$keep = (array) apply_filters( 'amk_checkout_virtual_fields', array( 'billing_first_name', 'billing_last_name', 'billing_email' ) );
		foreach ( array_keys( $fields['billing'] ) as $key ) {
			if ( ! in_array( $key, $keep, true ) ) {
				unset( $fields['billing'][ $key ] );
			}
		}
		if ( isset( $fields['billing']['billing_email'] ) ) {
			$fields['billing']['billing_email']['priority'] = 5;
		}
		unset( $fields['order']['order_comments'] );
		return $fields;
	}

	/**
	 * Place order button.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function order_button_text( $text ) {
		if ( WC()->cart && 0.0 === (float) WC()->cart->get_total( 'edit' ) ) {
			return __( 'Get my free download', 'amk-platform' );
		}
		return $text;
	}

	/**
	 * Optional newsletter consent at checkout.
	 */
	public static function newsletter_optin() {
		echo '<p class="form-row amk-optin"><label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox"><input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" name="amk_newsletter" value="1"> <span>' . esc_html__( 'Email me when new resources and masterclasses go live (optional).', 'amk-platform' ) . '</span></label></p>';
	}

	/**
	 * Save the opt-in.
	 *
	 * @param int      $order_id Order.
	 * @param array    $data     Data.
	 * @param WC_Order $order    Order.
	 */
	public static function save_newsletter_optin( $order_id, $data, $order ) {
		if ( ! empty( $_POST['amk_newsletter'] ) && $order ) { // phpcs:ignore WordPress.Security.NonceVerification -- WooCommerce verified the checkout nonce.
			AMK_Submissions::add_subscriber( $order->get_billing_email(), wc_get_checkout_url(), __( 'Email me when new resources and masterclasses go live (checkout).', 'amk-platform' ), 'checkout' );
		}
	}

	/**
	 * Body class used to scope styles.
	 *
	 * @param array $classes Classes.
	 * @return array
	 */
	public static function body_class( $classes ) {
		$classes[] = 'amk-site';
		return $classes;
	}

	/**
	 * A membership is bought on its own (keeps the right gateways visible).
	 *
	 * @param bool $ok         Valid.
	 * @param int  $product_id Product.
	 * @return bool
	 */
	public static function cart_validation( $ok, $product_id ) {
		if ( ! $ok || ! WC()->cart ) {
			return $ok;
		}
		$is_sub = 'yes' === get_post_meta( $product_id, '_wps_sfw_product', true );
		if ( $is_sub && ! WC()->cart->is_empty() && ! AMK_Subscriptions::cart_has_subscription() ) {
			WC()->cart->empty_cart();
			wc_add_notice( __( 'Your basket was emptied: the student membership is bought on its own. You can buy resources afterwards.', 'amk-platform' ), 'notice' );
		} elseif ( ! $is_sub && AMK_Subscriptions::cart_has_subscription() ) {
			wc_add_notice( __( 'Please finish buying the student membership first, then add resources in a separate order.', 'amk-platform' ), 'error' );
			return false;
		}
		return $ok;
	}

	/* ---------------------------------------------------------------------
	 * Resources
	 * ------------------------------------------------------------------- */

	/**
	 * Resource product fields.
	 */
	public static function product_fields() {
		if ( ! function_exists( 'woocommerce_wp_text_input' ) ) {
			return;
		}
		echo '<div class="options_group">';
		woocommerce_wp_text_input(
			array(
				'id'          => '_amk_resource_meta',
				'label'       => __( 'Resource card details', 'amk-platform' ),
				'placeholder' => 'PDF · Paper 1',
				'desc_tip'    => true,
				'description' => __( 'The small line shown above the title on the Resources page, e.g. "PDF · Paper 1".', 'amk-platform' ),
			)
		);
		echo '</div>';
	}

	/**
	 * Save fields.
	 *
	 * @param int $post_id Product.
	 */
	public static function save_product_fields( $post_id ) {
		if ( isset( $_POST['_amk_resource_meta'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			update_post_meta( $post_id, '_amk_resource_meta', sanitize_text_field( wp_unslash( $_POST['_amk_resource_meta'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
	}

	/**
	 * Query resource products.
	 *
	 * @param array $args type (all|free|paid), subject (all|language|literature), s, page, per_page.
	 * @return array products (WC_Product[]), total, pages
	 */
	public static function query_resources( $args ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return array( 'products' => array(), 'total' => 0, 'pages' => 0 );
		}
		$args = wp_parse_args(
			$args,
			array(
				'type'     => 'all',
				'subject'  => 'all',
				's'        => '',
				'page'     => 1,
				'per_page' => self::PER_PAGE,
			)
		);
		$q    = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => max( 1, min( 48, (int) $args['per_page'] ) ),
			'paged'          => max( 1, (int) $args['page'] ),
			'orderby'        => array(
				'menu_order' => 'ASC',
				'date'       => 'DESC',
			),
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => 'product_cat',
					'field'    => 'slug',
					'terms'    => array( 'resources' ),
				),
			),
		);
		if ( in_array( $args['subject'], array( 'language', 'literature' ), true ) ) {
			$q['tax_query'][] = array(
				'taxonomy' => 'product_tag',
				'field'    => 'slug',
				'terms'    => array( $args['subject'] ),
			);
		}
		if ( 'free' === $args['type'] ) {
			$q['meta_query'] = array( array( 'key' => '_price', 'value' => 0, 'compare' => '=', 'type' => 'DECIMAL' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		} elseif ( 'paid' === $args['type'] ) {
			$q['meta_query'] = array( array( 'key' => '_price', 'value' => 0, 'compare' => '>', 'type' => 'DECIMAL' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$s = trim( (string) $args['s'] );
		if ( '' !== $s ) {
			$q['s'] = mb_substr( $s, 0, 80 );
		}
		$wq       = new WP_Query( $q );
		$products = array();
		foreach ( $wq->posts as $p ) {
			$prod = wc_get_product( $p );
			if ( $prod ) {
				$products[] = $prod;
			}
		}
		return array(
			'products' => $products,
			'total'    => (int) $wq->found_posts,
			'pages'    => (int) $wq->max_num_pages,
		);
	}

	/**
	 * Is a product free?
	 *
	 * @param WC_Product $p Product.
	 * @return bool
	 */
	public static function is_free( $p ) {
		return 0.0 === (float) $p->get_price();
	}

	/**
	 * Call-to-action for a resource.
	 *
	 * @param WC_Product $p Product.
	 * @return array url, label
	 */
	public static function resource_cta( $p ) {
		$id = $p->get_id();
		if ( self::is_free( $p ) ) {
			if ( 'direct' === amk_setting( 'free_resource_mode' ) && is_user_logged_in() && $p->is_downloadable() ) {
				return array(
					'url'   => wp_nonce_url( add_query_arg( 'amk_free_download', $id, home_url( '/' ) ), 'amk_free_download_' . $id ),
					'label' => __( 'Download', 'amk-platform' ),
				);
			}
			return array(
				'url'   => add_query_arg( 'add-to-cart', $id, wc_get_checkout_url() ),
				'label' => __( 'Download', 'amk-platform' ),
			);
		}
		return array(
			'url'   => add_query_arg( 'add-to-cart', $id, wc_get_cart_url() ),
			'label' => __( 'Add to basket', 'amk-platform' ),
		);
	}

	/**
	 * One resource card (shared by the widget and the AJAX endpoint).
	 *
	 * @param WC_Product $p    Product.
	 * @param string     $cta_paid Paid CTA label override.
	 * @return string
	 */
	public static function card( $p, $cta_paid = '' ) {
		$free  = self::is_free( $p );
		$cta   = self::resource_cta( $p );
		$label = ( ! $free && $cta_paid ) ? $cta_paid : $cta['label'];
		$img   = $p->get_image_id() ? wp_get_attachment_image( $p->get_image_id(), 'medium_large', false, array( 'class' => 'amk-card__img', 'loading' => 'lazy', 'alt' => $p->get_name() ) ) : '<span class="amk-card__img amk-card__img--blank" aria-hidden="true"></span>';
		$meta  = get_post_meta( $p->get_id(), '_amk_resource_meta', true );
		return '<article class="amk-card amk-res-card amk-lift amk-zoom">'
			. '<div class="amk-card__media amk-card__media--43">' . $img . '<span class="amk-tag ' . ( $free ? 'amk-tag--free' : 'amk-tag--premium' ) . '">' . ( $free ? esc_html__( 'FREE', 'amk-platform' ) : esc_html__( 'PREMIUM', 'amk-platform' ) ) . '</span></div>'
			. '<div class="amk-card__body">'
			. ( $meta ? '<span class="amk-card__meta">' . esc_html( $meta ) . '</span>' : '' )
			. '<h3 class="amk-card__title amk-card__title--sans">' . esc_html( $p->get_name() ) . '</h3>'
			. '<div class="amk-card__foot"><strong class="amk-price">' . esc_html( $free ? __( 'Free', 'amk-platform' ) : amk_money( $p->get_price() ) ) . '</strong>'
			. '<a class="amk-btn amk-btn--sm ' . ( $free ? 'amk-btn--teal' : 'amk-btn--navy' ) . '" href="' . esc_url( $cta['url'] ) . '" rel="nofollow" aria-label="' . esc_attr( $label . ': ' . $p->get_name() ) . '">' . esc_html( $label ) . '</a></div>'
			. '</div></article>';
	}

	/**
	 * AJAX filtered grid.
	 */
	public static function ajax_resources() {
		// Public read-only listing: no nonce needed (no state change).
		$args = array(
			'type'     => isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'all', // phpcs:ignore WordPress.Security.NonceVerification
			'subject'  => isset( $_GET['subject'] ) ? sanitize_key( wp_unslash( $_GET['subject'] ) ) : 'all', // phpcs:ignore WordPress.Security.NonceVerification
			's'        => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification
			'page'     => isset( $_GET['page'] ) ? absint( $_GET['page'] ) : 1, // phpcs:ignore WordPress.Security.NonceVerification
			'per_page' => isset( $_GET['per_page'] ) ? absint( $_GET['per_page'] ) : self::PER_PAGE, // phpcs:ignore WordPress.Security.NonceVerification
		);
		$cta  = isset( $_GET['cta'] ) ? sanitize_text_field( wp_unslash( $_GET['cta'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$res  = self::query_resources( $args );
		$html = '';
		foreach ( $res['products'] as $p ) {
			$html .= self::card( $p, $cta );
		}
		wp_send_json_success(
			array(
				'html'  => $html,
				'total' => $res['total'],
				'pages' => $res['pages'],
				'page'  => $args['page'],
				/* translators: %d count */
				'label' => sprintf( _n( '%d resource', '%d resources', $res['total'], 'amk-platform' ), $res['total'] ),
			)
		);
	}

	/**
	 * Direct download of a free resource for logged-in accounts (setting).
	 */
	public static function free_download() {
		if ( empty( $_GET['amk_free_download'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$id    = absint( $_GET['amk_free_download'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		$p     = $id ? wc_get_product( $id ) : null;
		if ( ! $p || ! is_user_logged_in() || ! wp_verify_nonce( $nonce, 'amk_free_download_' . $id ) || ! self::is_free( $p ) || 'direct' !== amk_setting( 'free_resource_mode' ) || 'publish' !== $p->get_status() ) {
			status_header( 403 );
			wp_die( esc_html__( 'Sorry, this download is not available.', 'amk-platform' ), '', 403 );
		}
		$downloads = $p->get_downloads();
		if ( ! $downloads ) {
			wp_die( esc_html__( 'The file for this resource has not been uploaded yet.', 'amk-platform' ), '', 404 );
		}
		$file = reset( $downloads );
		// Listed in Hub → My resources so it can be downloaded again.
		$mine = array_map( 'intval', (array) get_user_meta( get_current_user_id(), 'amk_free_downloads', true ) );
		if ( ! in_array( $id, $mine, true ) ) {
			$mine[] = $id;
			update_user_meta( get_current_user_id(), 'amk_free_downloads', array_slice( $mine, -200 ) );
		}
		WC_Download_Handler::download( $file->get_file(), $id );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Masterclasses
	 * ------------------------------------------------------------------- */

	/**
	 * Create / update the booking product of a masterclass.
	 *
	 * @param int     $post_id Post.
	 * @param WP_Post $post    Post.
	 * @return int Product id.
	 */
	public static function sync_masterclass_product( $post_id, $post ) {
		if ( 'amk_masterclass' !== $post->post_type || ! class_exists( 'WC_Product_Simple' ) ) {
			return 0;
		}
		$price    = (float) str_replace( array( '£', ',' ), '', (string) get_post_meta( $post_id, '_amk_price', true ) );
		$capacity = (int) get_post_meta( $post_id, '_amk_capacity', true );
		$pid      = (int) get_post_meta( $post_id, '_amk_product_id', true );
		$product  = $pid ? wc_get_product( $pid ) : null;
		if ( ! $product ) {
			$product = new WC_Product_Simple();
			$product->set_virtual( true );
			$product->set_sold_individually( true );
			$product->set_manage_stock( $capacity > 0 );
			if ( $capacity > 0 ) {
				$product->set_stock_quantity( $capacity );
			}
			$product->set_catalog_visibility( 'hidden' );
			$cat = get_term_by( 'slug', 'masterclasses', 'product_cat' );
			if ( ! $cat ) {
				$t   = wp_insert_term( __( 'Masterclasses', 'amk-platform' ), 'product_cat', array( 'slug' => 'masterclasses' ) );
				$cat = is_wp_error( $t ) ? null : get_term( $t['term_id'], 'product_cat' );
			}
			if ( $cat ) {
				$product->set_category_ids( array( $cat->term_id ) );
			}
		} else {
			$old_cap = (int) $product->get_meta( '_amk_capacity' );
			if ( $capacity <= 0 ) {
				// No capacity set: unlimited places.
				$product->set_manage_stock( false );
				$product->set_stock_status( 'instock' );
			} elseif ( $old_cap <= 0 ) {
				// A capacity is set for the first time: count the places already booked.
				$product->set_manage_stock( true );
				$product->set_stock_quantity( max( 0, $capacity - (int) $product->get_total_sales() ) );
			} elseif ( $old_cap !== $capacity ) {
				$product->set_stock_quantity( max( 0, (int) $product->get_stock_quantity() + ( $capacity - $old_cap ) ) );
			}
		}
		/* translators: 1 title 2 date */
		$product->set_name( sprintf( __( 'Masterclass: %1$s (%2$s)', 'amk-platform' ), $post->post_title, self::masterclass_short_date( $post_id ) ) );
		$product->set_regular_price( (string) $price );
		$product->set_short_description( (string) $post->post_excerpt );
		$product->set_status( 'publish' === $post->post_status ? 'publish' : 'draft' );
		$product->update_meta_data( '_amk_capacity', $capacity );
		$product->update_meta_data( '_amk_masterclass_id', $post_id );
		$pid = $product->save();
		update_post_meta( $post_id, '_amk_product_id', $pid );
		return (int) $pid;
	}

	/**
	 * A masterclass can only be booked before it starts.
	 *
	 * @param bool       $purchasable Purchasable.
	 * @param WC_Product $product     Product.
	 * @return bool
	 */
	public static function masterclass_purchasable( $purchasable, $product ) {
		if ( ! $purchasable || ! $product ) {
			return $purchasable;
		}
		$mc = (int) $product->get_meta( '_amk_masterclass_id' );
		if ( $mc && ! AMK_LMS::masterclass_bookable( $mc ) ) {
			return false;
		}
		return $purchasable;
	}

	/**
	 * Short date.
	 *
	 * @param int $id Masterclass.
	 * @return string
	 */
	private static function masterclass_short_date( $id ) {
		$t = AMK_LMS::masterclass_times( $id );
		return $t['start'] ? wp_date( 'j M Y', $t['start']->getTimestamp() ) : '';
	}

	/**
	 * Places left (null when no product).
	 *
	 * @param int $id Masterclass.
	 * @return int|null
	 */
	public static function masterclass_places_left( $id ) {
		$pid = (int) get_post_meta( $id, '_amk_product_id', true );
		if ( ! $pid || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}
		$p = wc_get_product( $pid );
		if ( ! $p ) {
			return null;
		}
		return $p->managing_stock() ? max( 0, (int) $p->get_stock_quantity() ) : ( $p->is_in_stock() ? 99 : 0 );
	}

	/**
	 * Booking link for a masterclass (basket → checkout), or the enquiry form.
	 *
	 * @param int $id Masterclass.
	 * @return string
	 */
	public static function masterclass_url( $id ) {
		$pid = (int) get_post_meta( $id, '_amk_product_id', true );
		if ( $pid && function_exists( 'wc_get_checkout_url' ) && 'publish' === get_post_status( $pid ) ) {
			return add_query_arg( 'add-to-cart', $pid, wc_get_checkout_url() );
		}
		return amk_contact_url( 'masterclass-' . $id );
	}

	/**
	 * Price of a masterclass.
	 *
	 * @param int $id Masterclass.
	 * @return string
	 */
	public static function masterclass_price( $id ) {
		$price = (float) str_replace( array( '£', ',' ), '', (string) get_post_meta( $id, '_amk_price', true ) );
		return amk_money( $price );
	}

	/**
	 * There is no shop page: "Return to shop" goes to the resources page.
	 *
	 * @return string
	 */
	public static function shop_url() {
		return amk_page_url( 'resources' );
	}

	/**
	 * Button label for the empty basket.
	 *
	 * @return string
	 */
	public static function shop_text() {
		return __( 'Browse resources', 'amk-platform' );
	}
}
