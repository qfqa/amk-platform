<?php
/**
 * AMK Studio REST API: Resources (WooCommerce products) and Orders & payments
 * (orders, refunds, receipts, notes, subscriptions, payment reminders, membership
 * plans, discount codes and payment connections). 2.3.0.
 *
 * Every route uses AMK_Studio_API::perm(): logged in, REST nonce, manage_woocommerce,
 * rate limit on changes. Object-level checks (edit_post, edit_shop_orders) run in the handlers.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resources and Orders & payments for AMK Studio.
 */
class AMK_Studio_Shop {

	const CAP       = 'manage_woocommerce';
	const PER_PAGE  = 24;
	const FILE_MB   = 50;
	const IMAGE_MB  = 10;
	const MAX_PRICE = 999.99;
	const FILE_DIR  = 'woocommerce_uploads/amk-resources';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'forget_file' ) );
	}

	/**
	 * Subscriptions with a failed renewal, worked out once per request (see failed_renewals()).
	 *
	 * @var int[]|null
	 */
	private static $failed = null;

	/**
	 * Work the failed renewals out again (after a change in the same request, and in tests).
	 */
	public static function flush() {
		self::$failed = null;
	}

	/**
	 * When a resource is deleted for good (emptied from the bin), delete its stored PDF too.
	 * Only files in Studio's own folder are touched.
	 *
	 * @param int $post_id Post being deleted.
	 */
	public static function forget_file( $post_id ) {
		if ( 'product' !== get_post_type( $post_id ) || ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		$p = wc_get_product( $post_id );
		if ( ! $p ) {
			return;
		}
		foreach ( $p->get_downloads() as $dl ) {
			self::remove_file( self::path_of( $dl->get_file() ) );
		}
	}

	/**
	 * Register the routes (only when WooCommerce is active).
	 */
	public static function routes() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		$id  = '(?P<id>\d+)';
		$r   = WP_REST_Server::READABLE;
		$w   = WP_REST_Server::CREATABLE;
		$d   = WP_REST_Server::DELETABLE;
		$map = array(
			array( '/resources', $r, 'resources', '' ),
			array( '/resources', $w, 'create_resource', 'upload' ),
			array( '/resources/' . $id, $r, 'resource', '' ),
			array( '/resources/' . $id, $w, 'update_resource', 'write' ),
			array( '/resources/' . $id, $d, 'delete_resource', 'write' ),
			array( '/resources/' . $id . '/restore', $w, 'restore_resource', 'write' ),
			array( '/resources/' . $id . '/file', $w, 'replace_file', 'upload' ),
			array( '/resources/' . $id . '/image', $w, 'replace_image', 'upload' ),
			array( '/orders', $r, 'orders', '' ),
			array( '/orders/' . $id, $r, 'order', '' ),
			array( '/orders/' . $id . '/refund', $w, 'refund', 'write' ),
			array( '/orders/' . $id . '/receipt', $w, 'receipt', 'write' ),
			array( '/orders/' . $id . '/note', $w, 'note', 'write' ),
			array( '/subscriptions', $r, 'subscriptions', '' ),
			array( '/subscriptions/' . $id . '/remind', $w, 'remind', 'write' ),
			array( '/plans', $r, 'plans', '' ),
			array( '/plans', $w, 'create_plan', 'write' ),
			array( '/plans/' . $id, $w, 'update_plan', 'write' ),
			array( '/coupons', $r, 'coupons', '' ),
			array( '/coupons', $w, 'create_coupon', 'write' ),
			array( '/coupons/' . $id, $w, 'update_coupon', 'write' ),
			array( '/coupons/' . $id, $d, 'delete_coupon', 'write' ),
			array( '/coupons/' . $id . '/restore', $w, 'restore_coupon', 'write' ),
			array( '/payments', $r, 'payments', '' ),
		);
		foreach ( $map as $m ) {
			register_rest_route(
				AMK_Studio_API::NS,
				$m[0],
				array(
					'methods'             => $m[1],
					'callback'            => array( __CLASS__, $m[2] ),
					'permission_callback' => AMK_Studio_API::perm( self::CAP, $m[3] ),
				)
			);
		}
	}

	/* ---------------------------------------------------------------------
	 * Small helpers
	 * ------------------------------------------------------------------- */

	/**
	 * Money as plain text (£4.99, £10).
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function money( $amount ) {
		$amount = (float) $amount;
		return '£' . number_format( $amount, $amount === floor( $amount ) ? 0 : 2 );
	}

	/**
	 * A price typed by a person: "4.99", "£4.99", " 10 ". Null when it is not a price.
	 *
	 * @param mixed $v Value.
	 * @return float|null
	 */
	public static function parse_price( $v ) {
		$v = trim( str_replace( array( '£', ' ', "\xC2\xA0" ), '', (string) $v ) );
		if ( ! preg_match( '/^\d{1,4}(\.\d{1,2})?$/', $v ) ) {
			return null;
		}
		return round( (float) $v, 2 );
	}

	/**
	 * Date as "20 Dec 2026" (site time zone).
	 *
	 * @param int $ts Timestamp.
	 * @return string
	 */
	private static function day( $ts ) {
		return $ts ? wp_date( 'j M Y', (int) $ts ) : '';
	}

	/**
	 * Not found.
	 *
	 * @param string $what Message.
	 * @return WP_Error
	 */
	private static function missing( $what ) {
		return new WP_Error( 'amk_missing', $what, array( 'status' => 404 ) );
	}

	/**
	 * Not allowed.
	 *
	 * @return WP_Error
	 */
	private static function denied() {
		return new WP_Error( 'amk_cap', __( 'Sorry, your account is not allowed to do that.', 'amk-platform' ), array( 'status' => 403 ) );
	}

	/**
	 * A boolean from JSON or a form.
	 *
	 * @param mixed $v Value.
	 * @return bool
	 */
	private static function truthy( $v ) {
		return true === $v || 1 === $v || in_array( (string) $v, array( '1', 'true', 'yes', 'on' ), true );
	}

	/* ---------------------------------------------------------------------
	 * Resources: categories
	 * ------------------------------------------------------------------- */

	/**
	 * The four resource categories: key => [label, subject tag].
	 *
	 * @return array
	 */
	public static function categories() {
		return array(
			'language-paper-1'   => array( __( 'Language Paper 1', 'amk-platform' ), 'language' ),
			'language-paper-2'   => array( __( 'Language Paper 2', 'amk-platform' ), 'language' ),
			'literature-paper-1' => array( __( 'Literature Paper 1', 'amk-platform' ), 'literature' ),
			'literature-paper-2' => array( __( 'Literature Paper 2', 'amk-platform' ), 'literature' ),
		);
	}

	/**
	 * The "resources" product category (created when missing).
	 *
	 * @return int Term id (0 when it cannot be made).
	 */
	private static function resources_term() {
		$t = get_term_by( 'slug', 'resources', 'product_cat' );
		if ( $t ) {
			return (int) $t->term_id;
		}
		$n = wp_insert_term( __( 'Resources', 'amk-platform' ), 'product_cat', array( 'slug' => 'resources' ) );
		return is_wp_error( $n ) ? 0 : (int) $n['term_id'];
	}

	/**
	 * Term id of a resource category (child of "resources"; created when missing).
	 *
	 * @param string $key Category key.
	 * @return int
	 */
	private static function category_term( $key ) {
		$cats = self::categories();
		if ( ! isset( $cats[ $key ] ) ) {
			return 0;
		}
		$t = get_term_by( 'slug', $key, 'product_cat' );
		if ( $t ) {
			return (int) $t->term_id;
		}
		$n = wp_insert_term(
			$cats[ $key ][0],
			'product_cat',
			array(
				'slug'   => $key,
				'parent' => self::resources_term(),
			)
		);
		return is_wp_error( $n ) ? 0 : (int) $n['term_id'];
	}

	/**
	 * Tag id by slug (created when missing).
	 *
	 * @param string $slug  Slug.
	 * @param string $label Label.
	 * @return int
	 */
	private static function tag_term( $slug, $label ) {
		$t = get_term_by( 'slug', $slug, 'product_tag' );
		if ( $t ) {
			return (int) $t->term_id;
		}
		$n = wp_insert_term( $label, 'product_tag', array( 'slug' => $slug ) );
		return is_wp_error( $n ) ? 0 : (int) $n['term_id'];
	}

	/**
	 * Category key of a product ('' when none of the four).
	 *
	 * @param WC_Product $p Product.
	 * @return string
	 */
	public static function category_of( $p ) {
		$cats = self::categories();
		foreach ( (array) $p->get_category_ids() as $tid ) {
			$t = get_term( (int) $tid, 'product_cat' );
			if ( $t && ! is_wp_error( $t ) && isset( $cats[ $t->slug ] ) ) {
				return $t->slug;
			}
		}
		return '';
	}

	/**
	 * Is this product a resource (in the "resources" category or below it)?
	 *
	 * @param WC_Product|null $p Product.
	 * @return bool
	 */
	public static function is_resource( $p ) {
		if ( ! $p ) {
			return false;
		}
		$root = get_term_by( 'slug', 'resources', 'product_cat' );
		if ( ! $root ) {
			return false;
		}
		foreach ( (array) $p->get_category_ids() as $tid ) {
			if ( (int) $tid === (int) $root->term_id || term_is_ancestor_of( (int) $root->term_id, (int) $tid, 'product_cat' ) ) {
				return true;
			}
		}
		return false;
	}

	/* ---------------------------------------------------------------------
	 * Resources: shapes
	 * ------------------------------------------------------------------- */

	/**
	 * A resource for the grid and the editor.
	 *
	 * @param WC_Product $p Product.
	 * @return array
	 */
	public static function resource_row( $p ) {
		$cats  = self::categories();
		$cat   = self::category_of( $p );
		$free  = AMK_Woo::is_free( $p );
		$files = $p->get_downloads();
		$file  = $files ? reset( $files ) : null;
		$limit = (int) $p->get_download_limit();
		$exp   = (int) $p->get_download_expiry();
		$img   = (int) $p->get_image_id();
		return array(
			'id'             => $p->get_id(),
			'title'          => $p->get_name(),
			'short'          => trim( wp_strip_all_tags( (string) $p->get_short_description() ) ),
			'status'         => $p->get_status(),
			'published'      => 'publish' === $p->get_status(),
			'category'       => $cat,
			'categoryLabel'  => $cat ? $cats[ $cat ][0] : '',
			'free'           => $free,
			'price'          => $free ? '' : wc_format_decimal( $p->get_regular_price() ? $p->get_regular_price() : $p->get_price(), 2 ),
			'priceText'      => $free ? __( 'Free', 'amk-platform' ) : self::money( $p->get_price() ),
			'sales'          => (int) $p->get_total_sales(),
			'image'          => $img ? (string) wp_get_attachment_image_url( $img, 'medium' ) : '',
			'hasFile'        => (bool) $file,
			'fileName'       => $file ? wp_basename( (string) wp_parse_url( $file->get_file(), PHP_URL_PATH ) ) : '',
			'downloadLimit'  => $limit > 0 ? (string) $limit : '',
			'downloadExpiry' => $exp > 0 ? (string) $exp : '',
			'cardLine'       => (string) $p->get_meta( '_amk_resource_meta' ),
			'sample'         => (bool) $p->get_meta( '_amk_sample' ),
		);
	}

	/**
	 * A product that is a resource the user may edit, or an error.
	 *
	 * @param int  $id      Product.
	 * @param bool $trashed Look in the bin too.
	 * @return WC_Product|WP_Error
	 */
	private static function resource_of( $id, $trashed = false ) {
		$p = wc_get_product( (int) $id );
		if ( ! $p || ! self::is_resource( $p ) || ( ! $trashed && 'trash' === $p->get_status() ) ) {
			return self::missing( __( 'That resource could not be found. It may have been deleted.', 'amk-platform' ) );
		}
		if ( ! current_user_can( 'edit_post', $p->get_id() ) ) {
			return self::denied();
		}
		return $p;
	}

	/* ---------------------------------------------------------------------
	 * Resources: routes
	 * ------------------------------------------------------------------- */

	/**
	 * GET /resources?search=&category=&page=.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function resources( $req ) {
		$page   = max( 1, absint( $req->get_param( 'page' ) ) );
		$search = mb_substr( sanitize_text_field( (string) $req->get_param( 'search' ) ), 0, 80 );
		$cat    = sanitize_key( (string) $req->get_param( 'category' ) );
		$cats   = self::categories();
		$tax    = array(
			array(
				'taxonomy' => 'product_cat',
				'field'    => 'slug',
				'terms'    => array( isset( $cats[ $cat ] ) ? $cat : 'resources' ),
			),
		);
		$q      = array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => self::PER_PAGE,
			'paged'          => $page,
			'orderby'        => array(
				'menu_order' => 'ASC',
				'date'       => 'DESC',
			),
			'tax_query'      => $tax, // phpcs:ignore WordPress.DB.SlowDBQuery
		);
		if ( '' !== $search ) {
			$q['s'] = $search;
		}
		$wq   = new WP_Query( $q );
		$rows = array();
		foreach ( $wq->posts as $post ) {
			$p = wc_get_product( $post );
			if ( $p ) {
				$rows[] = self::resource_row( $p );
			}
		}
		$options = array();
		foreach ( $cats as $k => $c ) {
			$options[ $k ] = $c[0];
		}
		return rest_ensure_response(
			array(
				'resources'  => $rows,
				'total'      => (int) $wq->found_posts,
				'pages'      => (int) $wq->max_num_pages,
				'page'       => $page,
				'categories' => $options,
				'pageUrl'    => esc_url_raw( amk_page_url( 'resources' ) ),
				'maxFile'    => self::FILE_MB,
			)
		);
	}

	/**
	 * GET /resources/{id}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function resource( $req ) {
		$p = self::resource_of( $req['id'] );
		return is_wp_error( $p ) ? $p : rest_ensure_response( self::resource_row( $p ) );
	}

	/**
	 * Check the fields of a resource.
	 *
	 * @param array           $in      Input.
	 * @param WC_Product|null $current Product being edited (null = new).
	 * @param bool            $has_file A file is there (or arrives with this request).
	 * @return array|WP_Error Clean fields.
	 */
	public static function resource_fields( $in, $current, $has_file ) {
		$out   = array();
		$title = trim( sanitize_text_field( isset( $in['title'] ) ? (string) $in['title'] : ( $current ? $current->get_name() : '' ) ) );
		if ( '' === $title ) {
			return AMK_Studio_API::invalid( 'title', __( 'Give the resource a title, e.g. "Paper 2 Model Answer Bundle".', 'amk-platform' ) );
		}
		if ( mb_strlen( $title ) > 120 ) {
			return AMK_Studio_API::invalid( 'title', __( 'Keep the title under 120 characters.', 'amk-platform' ) );
		}
		$out['title'] = $title;
		$short        = isset( $in['short'] ) ? trim( sanitize_textarea_field( (string) $in['short'] ) ) : ( $current ? trim( wp_strip_all_tags( (string) $current->get_short_description() ) ) : '' );
		if ( mb_strlen( $short ) > 400 ) {
			return AMK_Studio_API::invalid( 'short', __( 'Keep the description under 400 characters.', 'amk-platform' ) );
		}
		$out['short'] = $short;
		$cat          = isset( $in['category'] ) ? sanitize_key( (string) $in['category'] ) : ( $current ? self::category_of( $current ) : '' );
		if ( ! isset( self::categories()[ $cat ] ) ) {
			return AMK_Studio_API::invalid( 'category', __( 'Choose the category: Language Paper 1 or 2, or Literature Paper 1 or 2.', 'amk-platform' ) );
		}
		$out['category'] = $cat;
		$free            = isset( $in['free'] ) ? self::truthy( $in['free'] ) : ( $current ? AMK_Woo::is_free( $current ) : true );
		$out['free']     = $free;
		$out['price']    = 0.0;
		if ( ! $free ) {
			$price = self::parse_price( isset( $in['price'] ) ? $in['price'] : ( $current ? $current->get_regular_price() : '' ) );
			if ( null === $price || $price <= 0 ) {
				return AMK_Studio_API::invalid( 'price', __( 'Type the price in pounds, e.g. 4.99.', 'amk-platform' ) );
			}
			if ( $price > self::MAX_PRICE ) {
				return AMK_Studio_API::invalid( 'price', __( 'The price must be £999.99 or less.', 'amk-platform' ) );
			}
			$out['price'] = $price;
		}
		foreach ( array( 'downloadLimit' => array( 1000, __( 'Downloads per buyer must be a whole number from 1 to 1000, or empty for no limit.', 'amk-platform' ) ), 'downloadExpiry' => array( 3650, __( 'Days the link works must be a whole number from 1 to 3650, or empty for no end.', 'amk-platform' ) ) ) as $k => $rule ) {
			$v = isset( $in[ $k ] ) ? trim( (string) $in[ $k ] ) : ( $current ? (string) ( 'downloadLimit' === $k ? max( 0, (int) $current->get_download_limit() ) : max( 0, (int) $current->get_download_expiry() ) ) : '' );
			if ( '0' === $v ) {
				$v = '';
			}
			if ( '' !== $v && ( ! preg_match( '/^\d{1,4}$/', $v ) || (int) $v < 1 || (int) $v > $rule[0] ) ) {
				return AMK_Studio_API::invalid( $k, $rule[1] );
			}
			$out[ $k ] = '' === $v ? -1 : (int) $v;
		}
		$line = isset( $in['cardLine'] ) ? trim( sanitize_text_field( (string) $in['cardLine'] ) ) : ( $current ? (string) $current->get_meta( '_amk_resource_meta' ) : '' );
		if ( mb_strlen( $line ) > 60 ) {
			return AMK_Studio_API::invalid( 'cardLine', __( 'Keep the card line under 60 characters.', 'amk-platform' ) );
		}
		$out['cardLine'] = $line;
		$publish         = isset( $in['published'] ) ? self::truthy( $in['published'] ) : ( $current ? 'publish' === $current->get_status() : false );
		if ( $publish && ! $has_file ) {
			return AMK_Studio_API::invalid( 'published', __( 'Add the PDF before you publish, so buyers get a file.', 'amk-platform' ) );
		}
		$out['published'] = $publish;
		return $out;
	}

	/**
	 * Write the fields onto a product (does not save).
	 *
	 * @param WC_Product $p Product.
	 * @param array      $f Clean fields.
	 */
	private static function apply_resource( $p, $f ) {
		$cats = self::categories();
		$p->set_name( $f['title'] );
		$p->set_short_description( $f['short'] );
		$p->set_virtual( true );
		$p->set_downloadable( true );
		$p->set_regular_price( $f['free'] ? '0' : wc_format_decimal( $f['price'], 2 ) );
		$p->set_sale_price( '' );
		$p->set_download_limit( $f['downloadLimit'] );
		$p->set_download_expiry( $f['downloadExpiry'] );
		$p->set_status( $f['published'] ? 'publish' : 'draft' );
		// Keep other product categories, swap the resource category.
		$keep = array();
		foreach ( (array) $p->get_category_ids() as $tid ) {
			$t = get_term( (int) $tid, 'product_cat' );
			if ( $t && ! is_wp_error( $t ) && ! isset( $cats[ $t->slug ] ) && 'uncategorized' !== $t->slug ) {
				$keep[] = (int) $tid;
			}
		}
		$keep[] = self::resources_term();
		$keep[] = self::category_term( $f['category'] );
		$p->set_category_ids( array_values( array_unique( array_filter( $keep ) ) ) );
		// The website filters read these tags.
		$drop = array( 'free', 'premium', 'language', 'literature' );
		$tags = array();
		foreach ( (array) $p->get_tag_ids() as $tid ) {
			$t = get_term( (int) $tid, 'product_tag' );
			if ( $t && ! is_wp_error( $t ) && ! in_array( $t->slug, $drop, true ) ) {
				$tags[] = (int) $tid;
			}
		}
		$tags[] = $f['free'] ? self::tag_term( 'free', __( 'Free', 'amk-platform' ) ) : self::tag_term( 'premium', __( 'Premium', 'amk-platform' ) );
		$subj   = $cats[ $f['category'] ][1];
		$tags[] = self::tag_term( $subj, 'language' === $subj ? __( 'English Language', 'amk-platform' ) : __( 'English Literature', 'amk-platform' ) );
		$p->set_tag_ids( array_values( array_unique( array_filter( $tags ) ) ) );
		/* translators: %s: category, e.g. "Language Paper 1" */
		$p->update_meta_data( '_amk_resource_meta', '' !== $f['cardLine'] ? $f['cardLine'] : sprintf( __( 'PDF · %s', 'amk-platform' ), $cats[ $f['category'] ][0] ) );
		$p->delete_meta_data( '_amk_sample' );
	}

	/**
	 * An uploaded file from the request, or an error.
	 *
	 * @param WP_REST_Request $req   Request.
	 * @param string          $field Field name.
	 * @return array|null|WP_Error Upload array; null when none was sent.
	 */
	private static function upload_of( $req, $field ) {
		$files = $req->get_file_params();
		if ( empty( $files[ $field ] ) || ! is_array( $files[ $field ] ) || UPLOAD_ERR_NO_FILE === (int) $files[ $field ]['error'] ) {
			return null;
		}
		$up = $files[ $field ];
		if ( UPLOAD_ERR_OK !== (int) $up['error'] || ! is_uploaded_file( $up['tmp_name'] ) ) {
			return AMK_Studio_API::invalid( $field, in_array( (int) $up['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ? __( 'This file is too large for the website. Try a smaller file.', 'amk-platform' ) : __( 'The upload did not arrive. Please try again.', 'amk-platform' ) );
		}
		return $up;
	}

	/**
	 * Check a PDF before it is stored.
	 *
	 * @param string $tmp  Temporary path.
	 * @param string $name Original name.
	 * @return true|WP_Error
	 */
	public static function check_pdf( $tmp, $name ) {
		$v = AMK_Storage::validate( $tmp, sanitize_file_name( (string) $name ), (int) @filesize( $tmp ), array( 'pdf' ), self::FILE_MB * MB_IN_BYTES ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( is_wp_error( $v ) ) {
			return AMK_Studio_API::invalid( 'file', 'bad_type' === $v->get_error_code() ? __( 'Choose a PDF file. Other types of file can\'t be sold here.', 'amk-platform' ) : $v->get_error_message() );
		}
		return true;
	}

	/**
	 * Check a cover image before it is stored.
	 *
	 * @param string $tmp  Temporary path.
	 * @param string $name Original name.
	 * @return true|WP_Error
	 */
	public static function check_image( $tmp, $name ) {
		$v = AMK_Storage::validate( $tmp, sanitize_file_name( (string) $name ), (int) @filesize( $tmp ), array( 'jpg', 'jpeg', 'png' ), self::IMAGE_MB * MB_IN_BYTES ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( is_wp_error( $v ) ) {
			return AMK_Studio_API::invalid( 'image', 'bad_type' === $v->get_error_code() ? __( 'Choose a JPG or PNG picture.', 'amk-platform' ) : $v->get_error_message() );
		}
		if ( ! @getimagesize( $tmp ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return AMK_Studio_API::invalid( 'image', __( 'This picture could not be read. Try saving it again as JPG or PNG.', 'amk-platform' ) );
		}
		return true;
	}

	/**
	 * Store a checked PDF in the protected WooCommerce uploads folder and make it the
	 * product's download. The download id is kept, so earlier buyers get the new file.
	 *
	 * @param WC_Product $p    Product (saved).
	 * @param string     $tmp  Checked temporary file.
	 * @param string     $name Original name.
	 * @return true|WP_Error
	 */
	public static function attach_file( $p, $tmp, $name ) {
		$up = wp_upload_dir();
		if ( ! empty( $up['error'] ) ) {
			return new WP_Error( 'amk_save', __( 'The file could not be saved. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		$base = trailingslashit( $up['basedir'] ) . self::FILE_DIR;
		$sub  = strtolower( wp_generate_password( 16, false ) );
		$dir  = $base . '/' . $sub;
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'amk_save', __( 'The file could not be saved. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		foreach ( array( $up['basedir'] . '/woocommerce_uploads', $base, $dir ) as $d ) {
			if ( ! file_exists( $d . '/index.html' ) ) {
				@file_put_contents( $d . '/index.html', '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			}
		}
		if ( ! file_exists( $base . '/.htaccess' ) ) {
			@file_put_contents( $base . '/.htaccess', "deny from all\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		}
		$clean = sanitize_file_name( (string) $name );
		$clean = preg_replace( '/\.pdf$/i', '', $clean );
		$clean = ( '' !== $clean ? mb_substr( $clean, 0, 80 ) : 'resource' ) . '.pdf';
		$dest  = $dir . '/' . $clean;
		$ok    = is_uploaded_file( $tmp ) ? move_uploaded_file( $tmp, $dest ) : @copy( $tmp, $dest ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $ok ) {
			return new WP_Error( 'amk_save', __( 'The file could not be saved. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		@chmod( $dest, 0644 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$url  = trailingslashit( $up['baseurl'] ) . self::FILE_DIR . '/' . $sub . '/' . rawurlencode( $clean );
		$old  = $p->get_downloads();
		$prev = $old ? reset( $old ) : null;
		$dl   = new WC_Product_Download();
		$dl->set_id( $prev ? $prev->get_id() : wp_generate_uuid4() );
		$dl->set_name( $p->get_name() );
		$dl->set_file( $url );
		try {
			$p->set_downloadable( true );
			$p->set_downloads( array( $dl ) );
			$p->save();
		} catch ( Exception $e ) {
			self::remove_file( $dest );
			return new WP_Error( 'amk_save', __( 'The file was uploaded but the shop refused it. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		if ( $prev ) {
			self::remove_file( self::path_of( $prev->get_file() ) );
		}
		return true;
	}

	/**
	 * Local path of a file in our folder ('' when it is anywhere else).
	 *
	 * @param string $url File URL.
	 * @return string
	 */
	public static function path_of( $url ) {
		$up   = wp_upload_dir();
		$base = trailingslashit( $up['baseurl'] ) . self::FILE_DIR . '/';
		if ( 0 !== strpos( (string) $url, $base ) ) {
			return '';
		}
		$rest = rawurldecode( substr( (string) $url, strlen( $base ) ) );
		if ( ! preg_match( '#^[a-z0-9]{16}/[^/]+\.pdf$#', $rest ) ) {
			return '';
		}
		return trailingslashit( $up['basedir'] ) . self::FILE_DIR . '/' . $rest;
	}

	/**
	 * Delete a stored PDF and its folder.
	 *
	 * @param string $path Path from path_of().
	 */
	private static function remove_file( $path ) {
		if ( '' === (string) $path || ! file_exists( $path ) ) {
			return;
		}
		wp_delete_file( $path );
		$dir = dirname( $path );
		wp_delete_file( $dir . '/index.html' );
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	}

	/**
	 * Store a checked picture in the media library as the product image.
	 *
	 * @param WC_Product $p    Product (saved).
	 * @param string     $tmp  Checked temporary file.
	 * @param string     $name Original name.
	 * @return true|WP_Error
	 */
	public static function attach_image( $p, $tmp, $name ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$copy = wp_tempnam( $name );
		if ( ! $copy || ! @copy( $tmp, $copy ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return new WP_Error( 'amk_save', __( 'The picture could not be saved. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		$file = array(
			'name'     => sanitize_file_name( (string) $name ),
			'tmp_name' => $copy,
		);
		$att  = media_handle_sideload( $file, $p->get_id(), $p->get_name() );
		if ( is_wp_error( $att ) ) {
			wp_delete_file( $copy );
			return new WP_Error( 'amk_save', __( 'The picture could not be saved. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		update_post_meta( (int) $att, '_wp_attachment_image_alt', $p->get_name() );
		$p->set_image_id( (int) $att );
		$p->save();
		return true;
	}

	/**
	 * POST /resources (multipart): every wizard step at once, so nothing half-made is left behind.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_resource( $req ) {
		if ( ! current_user_can( 'edit_products' ) || ! current_user_can( 'publish_products' ) ) {
			return self::denied();
		}
		$file = self::upload_of( $req, 'file' );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		$f = self::resource_fields( $req->get_params(), null, (bool) $file );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		if ( ! $file ) {
			return AMK_Studio_API::invalid( 'file', __( 'Choose the PDF that buyers will download.', 'amk-platform' ) );
		}
		$ok = self::check_pdf( $file['tmp_name'], $file['name'] );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$image = self::upload_of( $req, 'image' );
		if ( is_wp_error( $image ) ) {
			return $image;
		}
		if ( $image ) {
			$ok = self::check_image( $image['tmp_name'], $image['name'] );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
		}
		return self::make_resource( $f, $file['tmp_name'], $file['name'], $image ? $image['tmp_name'] : '', $image ? $image['name'] : '' );
	}

	/**
	 * Create the product from checked fields and files (also used by the server tests).
	 *
	 * @param array  $f          Clean fields.
	 * @param string $pdf        Checked PDF path.
	 * @param string $pdf_name   PDF name.
	 * @param string $image      Checked picture path ('' = none).
	 * @param string $image_name Picture name.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function make_resource( $f, $pdf, $pdf_name, $image = '', $image_name = '' ) {
		$publish        = $f['published'];
		$f['published'] = false;
		$p              = new WC_Product_Simple();
		self::apply_resource( $p, $f );
		$p->set_catalog_visibility( 'visible' );
		$p->set_reviews_allowed( false );
		$p->set_sold_individually( true );
		$p->update_meta_data( '_amk_studio_made', time() );
		$id = $p->save();
		if ( ! $id ) {
			return new WP_Error( 'amk_save', __( 'The resource could not be saved. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		$ok = self::attach_file( $p, $pdf, $pdf_name );
		if ( is_wp_error( $ok ) ) {
			$p->delete( true );
			return $ok;
		}
		if ( $image ) {
			$ok = self::attach_image( $p, $image, $image_name );
			if ( is_wp_error( $ok ) ) {
				$dls = $p->get_downloads();
				if ( $dls ) {
					self::remove_file( self::path_of( reset( $dls )->get_file() ) );
				}
				$p->delete( true );
				return $ok;
			}
		}
		if ( $publish ) {
			$p->set_status( 'publish' );
			$p->save();
		}
		return rest_ensure_response( self::resource_row( wc_get_product( $id ) ) );
	}

	/**
	 * POST /resources/{id} (JSON): change any field.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_resource( $req ) {
		$p = self::resource_of( $req['id'] );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$in = (array) $req->get_json_params();
		if ( ! empty( $in['published'] ) && self::truthy( $in['published'] ) && ! current_user_can( 'publish_products' ) ) {
			return self::denied();
		}
		$f = self::resource_fields( $in, $p, (bool) $p->get_downloads() );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		self::apply_resource( $p, $f );
		$p->save();
		$files = $p->get_downloads();
		if ( $files ) {
			// Keep the file's label in step with the title.
			$old = reset( $files );
			if ( $old->get_name() !== $p->get_name() ) {
				// A new object: WooCommerce only saves downloads it sees as changed.
				$dl = new WC_Product_Download();
				$dl->set_id( $old->get_id() );
				$dl->set_name( $p->get_name() );
				$dl->set_file( $old->get_file() );
				$p->set_downloads( array( $dl ) );
				$p->save();
			}
		}
		return rest_ensure_response( self::resource_row( wc_get_product( $p->get_id() ) ) );
	}

	/**
	 * POST /resources/{id}/file (multipart): replace the PDF.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function replace_file( $req ) {
		$p = self::resource_of( $req['id'] );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$file = self::upload_of( $req, 'file' );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		if ( ! $file ) {
			return AMK_Studio_API::invalid( 'file', __( 'Choose the PDF that buyers will download.', 'amk-platform' ) );
		}
		$ok = self::check_pdf( $file['tmp_name'], $file['name'] );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$ok = self::attach_file( $p, $file['tmp_name'], $file['name'] );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		return rest_ensure_response( self::resource_row( wc_get_product( $p->get_id() ) ) );
	}

	/**
	 * POST /resources/{id}/image (multipart): replace the cover picture.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function replace_image( $req ) {
		$p = self::resource_of( $req['id'] );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$image = self::upload_of( $req, 'image' );
		if ( is_wp_error( $image ) ) {
			return $image;
		}
		if ( ! $image ) {
			return AMK_Studio_API::invalid( 'image', __( 'Choose a JPG or PNG picture.', 'amk-platform' ) );
		}
		$ok = self::check_image( $image['tmp_name'], $image['name'] );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$ok = self::attach_image( $p, $image['tmp_name'], $image['name'] );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		return rest_ensure_response( self::resource_row( wc_get_product( $p->get_id() ) ) );
	}

	/**
	 * DELETE /resources/{id}: to the bin (Undo restores it). Buyers keep their downloads.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_resource( $req ) {
		$p = self::resource_of( $req['id'] );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		if ( ! current_user_can( 'delete_post', $p->get_id() ) ) {
			return self::denied();
		}
		wp_trash_post( $p->get_id() );
		return rest_ensure_response( array( 'deleted' => $p->get_id() ) );
	}

	/**
	 * POST /resources/{id}/restore.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function restore_resource( $req ) {
		$p = self::resource_of( $req['id'], true );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		if ( 'trash' === $p->get_status() ) {
			AMK_Studio_API::untrash( $p->get_id() );
		}
		return rest_ensure_response( self::resource_row( wc_get_product( $p->get_id() ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Orders
	 * ------------------------------------------------------------------- */

	/**
	 * Order filters: key => [label, WooCommerce statuses].
	 *
	 * @return array
	 */
	public static function order_filters() {
		return array(
			'all'       => array( __( 'All', 'amk-platform' ), array_keys( wc_get_order_statuses() ) ),
			'paid'      => array( __( 'Paid', 'amk-platform' ), array( 'wc-processing', 'wc-completed' ) ),
			'refunded'  => array( __( 'Refunded', 'amk-platform' ), array( 'wc-refunded' ) ),
			'failed'    => array( __( 'Failed', 'amk-platform' ), array( 'wc-failed' ) ),
			'cancelled' => array( __( 'Cancelled', 'amk-platform' ), array( 'wc-cancelled' ) ),
		);
	}

	/**
	 * Plain-English order status: [label, tone].
	 *
	 * @param WC_Order $o Order.
	 * @return array
	 */
	public static function order_status( $o ) {
		$s        = $o->get_status();
		$refunded = (float) $o->get_total_refunded();
		$map      = array(
			'processing' => array( __( 'Paid', 'amk-platform' ), 'teal' ),
			'completed'  => array( __( 'Paid', 'amk-platform' ), 'teal' ),
			'refunded'   => array( __( 'Refunded', 'amk-platform' ), 'grey' ),
			'failed'     => array( __( 'Payment failed', 'amk-platform' ), 'red' ),
			'cancelled'  => array( __( 'Cancelled', 'amk-platform' ), 'grey' ),
			'pending'    => array( __( 'Waiting for payment', 'amk-platform' ), 'gold' ),
			'on-hold'    => array( __( 'On hold', 'amk-platform' ), 'gold' ),
		);
		$out = isset( $map[ $s ] ) ? $map[ $s ] : array( wc_get_order_status_name( $s ), 'grey' );
		if ( $refunded > 0 && 'refunded' !== $s ) {
			$out = array( __( 'Part refunded', 'amk-platform' ), 'gold' );
		}
		return $out;
	}

	/**
	 * Customer name of an order.
	 *
	 * @param WC_Order $o Order.
	 * @return string
	 */
	private static function customer_name( $o ) {
		$name = trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() );
		if ( '' === $name && $o->get_user_id() ) {
			$u    = get_userdata( $o->get_user_id() );
			$name = $u ? $u->display_name : '';
		}
		return '' !== $name ? $name : __( 'Guest', 'amk-platform' );
	}

	/**
	 * An order for the list.
	 *
	 * @param WC_Order $o Order.
	 * @return array
	 */
	public static function order_row( $o ) {
		$names = array();
		foreach ( $o->get_items() as $it ) {
			$names[] = $it->get_quantity() > 1 ? $it->get_quantity() . ' × ' . $it->get_name() : $it->get_name();
		}
		$st      = self::order_status( $o );
		$created = $o->get_date_created();
		return array(
			'id'          => $o->get_id(),
			'number'      => (string) $o->get_order_number(),
			'date'        => $created ? self::day( $created->getTimestamp() ) : '',
			'customer'    => self::customer_name( $o ),
			'email'       => (string) $o->get_billing_email(),
			'items'       => implode( ', ', $names ),
			'total'       => self::money( $o->get_total() ),
			'refunded'    => (float) $o->get_total_refunded() > 0 ? self::money( $o->get_total_refunded() ) : '',
			'status'      => $o->get_status(),
			'statusLabel' => $st[0],
			'tone'        => $st[1],
			'renewal'     => 'yes' === $o->get_meta( 'wps_sfw_renewal_order' ),
		);
	}

	/**
	 * An order the user may manage, or an error.
	 *
	 * @param int $id Order.
	 * @return WC_Order|WP_Error
	 */
	private static function order_of( $id ) {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return self::denied();
		}
		$o = wc_get_order( (int) $id );
		if ( ! $o || ! is_a( $o, 'WC_Order' ) || is_a( $o, 'WC_Order_Refund' ) || 'shop_order' !== $o->get_type() || 'trash' === $o->get_status() ) {
			return self::missing( __( 'That order could not be found.', 'amk-platform' ) );
		}
		return $o;
	}

	/**
	 * GET /orders?filter=&search=&page=.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function orders( $req ) {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return self::denied();
		}
		$filters = self::order_filters();
		$filter  = sanitize_key( (string) $req->get_param( 'filter' ) );
		$filter  = isset( $filters[ $filter ] ) ? $filter : 'all';
		$page    = max( 1, absint( $req->get_param( 'page' ) ) );
		$search  = mb_substr( sanitize_text_field( (string) $req->get_param( 'search' ) ), 0, 80 );
		$args    = array(
			'type'     => 'shop_order',
			'status'   => $filters[ $filter ][1],
			'limit'    => self::PER_PAGE,
			'page'     => $page,
			'paginate' => true,
			'orderby'  => 'date',
			'order'    => 'DESC',
		);
		if ( '' !== $search ) {
			$args['s'] = ltrim( $search, '#' );
		}
		$res  = wc_get_orders( $args );
		$rows = array();
		foreach ( $res->orders as $o ) {
			$rows[] = self::order_row( $o );
		}
		$counts = array();
		foreach ( $filters as $k => $f ) {
			$c            = wc_get_orders(
				array(
					'type'     => 'shop_order',
					'status'   => $f[1],
					'limit'    => 1,
					'paginate' => true,
					'return'   => 'ids',
				)
			);
			$counts[ $k ] = (int) $c->total;
		}
		$labels = array();
		foreach ( $filters as $k => $f ) {
			$labels[ $k ] = $f[0];
		}
		return rest_ensure_response(
			array(
				'orders'  => $rows,
				'total'   => (int) $res->total,
				'pages'   => (int) $res->max_num_pages,
				'page'    => $page,
				'filter'  => $filter,
				'filters' => $labels,
				'counts'  => $counts,
				'failedRenewals' => count( self::failed_renewals() ),
			)
		);
	}

	/**
	 * Can the order's payment be sent back through the payment provider?
	 *
	 * @param WC_Order $o Order.
	 * @return bool
	 */
	public static function gateway_refunds( $o ) {
		$gw = wc_get_payment_gateway_by_order( $o );
		return $gw && $gw->supports( 'refunds' ) && method_exists( $gw, 'can_refund_order' ) && $gw->can_refund_order( $o );
	}

	/**
	 * The whole order for the detail panel.
	 *
	 * @param WC_Order $o Order.
	 * @return array
	 */
	public static function order_data( $o ) {
		$row   = self::order_row( $o );
		$items = array();
		$stock = false;
		foreach ( $o->get_items() as $it ) {
			$p       = $it->get_product();
			$stock   = $stock || ( $p && $p->managing_stock() );
			$items[] = array(
				'name'  => $it->get_name(),
				'qty'   => (int) $it->get_quantity(),
				'total' => self::money( (float) $it->get_total() + (float) $it->get_total_tax() ),
			);
		}
		$notes = array();
		foreach ( wc_get_order_notes( array( 'order_id' => $o->get_id() ) ) as $n ) {
			$notes[] = array(
				'text'     => trim( wp_strip_all_tags( (string) $n->content ) ),
				'when'     => $n->date_created ? self::day( $n->date_created->getTimestamp() ) . ' ' . wp_date( 'H:i', $n->date_created->getTimestamp() ) : '',
				'customer' => (bool) $n->customer_note,
				'by'       => 'system' === $n->added_by ? __( 'The shop', 'amk-platform' ) : (string) $n->added_by,
			);
		}
		$refunds = array();
		foreach ( $o->get_refunds() as $rf ) {
			$by        = $rf->get_refunded_by() ? get_userdata( $rf->get_refunded_by() ) : null;
			$refunds[] = array(
				'amount' => self::money( $rf->get_amount() ),
				'reason' => (string) $rf->get_reason(),
				'when'   => $rf->get_date_created() ? self::day( $rf->get_date_created()->getTimestamp() ) : '',
				'by'     => $by ? $by->display_name : '',
				'money'  => (bool) $rf->get_refunded_payment(),
			);
		}
		$remaining = max( 0, (float) wc_format_decimal( $o->get_remaining_refund_amount(), 2 ) );
		$uid       = (int) $o->get_user_id();
		$student   = '';
		if ( $uid && current_user_can( 'manage_amk_students' ) ) {
			$u = get_userdata( $uid );
			if ( $u && array_intersect( (array) $u->roles, array( 'amk_student', 'amk_free', 'amk_parent' ) ) ) {
				$student = 'students/' . $uid;
			}
		}
		$paid = $o->get_date_paid();
		$sub  = (int) $o->get_meta( 'wps_sfw_subscription' );
		return array_merge(
			$row,
			array(
				'lines'          => $items,
				'phone'          => (string) $o->get_billing_phone(),
				'studentRoute'   => $student,
				'paidOn'         => $paid ? self::day( $paid->getTimestamp() ) : '',
				'method'         => (string) $o->get_payment_method_title(),
				'remaining'      => $remaining,
				'remainingText'  => self::money( $remaining ),
				'canRefund'      => $remaining > 0 && in_array( $o->get_status(), array( 'processing', 'completed', 'on-hold' ), true ),
				'gatewayRefunds' => self::gateway_refunds( $o ),
				'hasStock'       => $stock,
				'notes'          => $notes,
				'refunds'        => $refunds,
				'subscription'   => $sub,
				'canReceipt'     => is_email( $o->get_billing_email() ) ? true : false,
			)
		);
	}

	/**
	 * GET /orders/{id}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function order( $req ) {
		$o = self::order_of( $req['id'] );
		return is_wp_error( $o ) ? $o : rest_ensure_response( self::order_data( $o ) );
	}

	/**
	 * POST /orders/{id}/refund {full, amount, reason, restock}.
	 * Through WooCommerce's refund API; the money goes back through the payment provider
	 * when it supports refunds, otherwise the refund is recorded only (and the answer says so).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function refund( $req ) {
		$o = self::order_of( $req['id'] );
		if ( is_wp_error( $o ) ) {
			return $o;
		}
		$in        = (array) $req->get_json_params();
		$remaining = max( 0, (float) wc_format_decimal( $o->get_remaining_refund_amount(), 2 ) );
		if ( $remaining <= 0 || ! in_array( $o->get_status(), array( 'processing', 'completed', 'on-hold' ), true ) ) {
			return new WP_Error( 'amk_refund', __( 'There is nothing left to refund on this order.', 'amk-platform' ), array( 'status' => 409 ) );
		}
		$full   = ! empty( $in['full'] ) && self::truthy( $in['full'] );
		$amount = $full ? $remaining : self::parse_price( isset( $in['amount'] ) ? $in['amount'] : '' );
		if ( null === $amount || $amount <= 0 ) {
			return AMK_Studio_API::invalid( 'amount', __( 'Type the amount to refund in pounds, e.g. 4.99.', 'amk-platform' ) );
		}
		if ( $amount > $remaining + 0.001 ) {
			/* translators: %s: amount, e.g. £9.99 */
			return AMK_Studio_API::invalid( 'amount', sprintf( __( 'You can refund up to %s on this order.', 'amk-platform' ), self::money( $remaining ) ) );
		}
		$reason = mb_substr( trim( sanitize_text_field( isset( $in['reason'] ) ? (string) $in['reason'] : '' ) ), 0, 200 );
		$args   = array(
			'order_id'       => $o->get_id(),
			'amount'         => wc_format_decimal( $amount, 2 ),
			'reason'         => $reason,
			'refund_payment' => self::gateway_refunds( $o ),
			'restock_items'  => false,
		);
		if ( abs( $amount - $remaining ) < 0.001 && 0 === count( $o->get_refunds() ) ) {
			// A full refund refunds each line, so places / stock can be put back.
			$lines = array();
			foreach ( $o->get_items() as $item_id => $it ) {
				$lines[ $item_id ] = array(
					'qty'          => $it->get_quantity(),
					'refund_total' => wc_format_decimal( $it->get_total() ),
					'refund_tax'   => array_map( 'wc_format_decimal', (array) $it->get_taxes()['total'] ),
				);
			}
			$args['line_items']    = $lines;
			$args['restock_items'] = ! empty( $in['restock'] ) && self::truthy( $in['restock'] );
		}
		$refund = wc_create_refund( $args );
		if ( is_wp_error( $refund ) ) {
			return new WP_Error(
				'amk_refund',
				/* translators: %s: message from the payment provider */
				sprintf( __( 'The refund did not go through: %s', 'amk-platform' ), wp_strip_all_tags( $refund->get_error_message() ) ),
				array( 'status' => 400 )
			);
		}
		$o = wc_get_order( $o->get_id() );
		$o->add_order_note(
			/* translators: 1: amount, 2: name of the person */
			sprintf( __( 'Refund of %1$s made in AMK Studio by %2$s.', 'amk-platform' ), self::money( $amount ), wp_get_current_user()->display_name ),
			0,
			false
		);
		$data           = self::order_data( wc_get_order( $o->get_id() ) );
		$data['viaApi'] = $args['refund_payment'];
		return rest_ensure_response( $data );
	}

	/**
	 * POST /orders/{id}/receipt: email the order details to the customer again.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function receipt( $req ) {
		$o = self::order_of( $req['id'] );
		if ( is_wp_error( $o ) ) {
			return $o;
		}
		if ( ! is_email( $o->get_billing_email() ) ) {
			return new WP_Error( 'amk_receipt', __( 'This order has no email address to send to.', 'amk-platform' ), array( 'status' => 409 ) );
		}
		$emails = WC()->mailer()->get_emails();
		if ( empty( $emails['WC_Email_Customer_Invoice'] ) ) {
			return new WP_Error( 'amk_receipt', __( 'The shop\'s order email is not available.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		$failed = '';
		$catch  = function ( $e ) use ( &$failed ) {
			$failed = is_wp_error( $e ) ? $e->get_error_message() : __( 'Unknown mail error', 'amk-platform' );
		};
		add_action( 'wp_mail_failed', $catch );
		$emails['WC_Email_Customer_Invoice']->trigger( $o->get_id(), $o );
		remove_action( 'wp_mail_failed', $catch );
		if ( '' !== $failed ) {
			return new WP_Error(
				'amk_receipt',
				/* translators: %s: error */
				sprintf( __( 'The email could not be sent: %s', 'amk-platform' ), $failed ),
				array( 'status' => 502 )
			);
		}
		/* translators: %s: name of the person */
		$o->add_order_note( sprintf( __( 'Order details emailed to the customer again from AMK Studio by %s.', 'amk-platform' ), wp_get_current_user()->display_name ), 0, false );
		return rest_ensure_response( self::order_data( wc_get_order( $o->get_id() ) ) );
	}

	/**
	 * POST /orders/{id}/note {note}: a private note (the customer does not see it).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function note( $req ) {
		$o = self::order_of( $req['id'] );
		if ( is_wp_error( $o ) ) {
			return $o;
		}
		$in   = (array) $req->get_json_params();
		$note = trim( sanitize_textarea_field( isset( $in['note'] ) ? (string) $in['note'] : '' ) );
		if ( '' === $note ) {
			return AMK_Studio_API::invalid( 'note', __( 'Write the note first.', 'amk-platform' ) );
		}
		if ( mb_strlen( $note ) > 1000 ) {
			return AMK_Studio_API::invalid( 'note', __( 'Keep the note under 1000 characters.', 'amk-platform' ) );
		}
		$o->add_order_note( $note, 0, true );
		return rest_ensure_response( self::order_data( wc_get_order( $o->get_id() ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Subscriptions (WP Swings driver)
	 * ------------------------------------------------------------------- */

	/**
	 * Is the WP Swings driver in use and installed?
	 *
	 * @return bool
	 */
	private static function wps() {
		$d = AMK_Subscriptions::driver();
		return 'wps' === $d->id() && $d->is_available() && function_exists( 'wps_sfw_get_meta_data' );
	}

	/**
	 * Subscription meta.
	 *
	 * @param int    $id  Subscription.
	 * @param string $key Key.
	 * @return mixed
	 */
	private static function sm( $id, $key ) {
		return wps_sfw_get_meta_data( (int) $id, $key, true );
	}

	/**
	 * The renewal order waiting for payment (failed or pending), or null.
	 *
	 * @param int $id Subscription.
	 * @return WC_Order|null
	 */
	public static function unpaid_renewal( $id ) {
		$oid = (int) self::sm( $id, 'wps_wsp_last_renewal_order_id' );
		if ( ! $oid ) {
			$oid = (int) self::sm( $id, 'wps_renewal_subscription_order' );
		}
		$o = $oid ? wc_get_order( $oid ) : null;
		return $o && in_array( $o->get_status(), array( 'failed', 'pending' ), true ) ? $o : null;
	}

	/**
	 * Subscriptions on hold because a renewal payment failed (ids).
	 *
	 * @return int[]
	 */
	public static function failed_renewals() {
		if ( null !== self::$failed ) {
			return self::$failed;
		}
		self::$failed = array();
		if ( ! class_exists( 'WooCommerce' ) || ! self::wps() ) {
			return self::$failed;
		}
		foreach ( AMK_Subscriptions::driver()->subscription_ids() as $sid ) {
			if ( 'on-hold' === (string) self::sm( $sid, 'wps_subscription_status' ) && self::unpaid_renewal( $sid ) ) {
				self::$failed[] = (int) $sid;
			}
		}
		return self::$failed;
	}

	/**
	 * Billing period words: [number, unit] → "month", "3 months", "year".
	 *
	 * @param int    $n    Number.
	 * @param string $unit day|week|month|year.
	 * @return string
	 */
	private static function period_text( $n, $unit ) {
		$n     = max( 1, (int) $n );
		$names = array(
			'day'   => array( __( 'day', 'amk-platform' ), __( 'days', 'amk-platform' ) ),
			'week'  => array( __( 'week', 'amk-platform' ), __( 'weeks', 'amk-platform' ) ),
			'month' => array( __( 'month', 'amk-platform' ), __( 'months', 'amk-platform' ) ),
			'year'  => array( __( 'year', 'amk-platform' ), __( 'years', 'amk-platform' ) ),
		);
		$unit  = isset( $names[ $unit ] ) ? $unit : 'month';
		return 1 === $n ? $names[ $unit ][0] : $n . ' ' . $names[ $unit ][1];
	}

	/**
	 * A subscription for the list.
	 *
	 * @param int $id Subscription.
	 * @return array
	 */
	public static function subscription_row( $id ) {
		$status = (string) self::sm( $id, 'wps_subscription_status' );
		$uid    = (int) self::sm( $id, 'wps_customer_id' );
		$u      = $uid ? get_userdata( $uid ) : null;
		$pid    = (int) self::sm( $id, 'product_id' );
		$plan   = (string) self::sm( $id, 'product_name' );
		if ( '' === $plan && $pid ) {
			$plan = get_the_title( $pid );
		}
		$amount = self::sm( $id, 'wps_recurring_total' );
		if ( '' === (string) $amount ) {
			$amount = self::sm( $id, 'line_total' );
		}
		$per     = self::period_text( (int) self::sm( $id, 'wps_sfw_subscription_number' ), (string) self::sm( $id, 'wps_sfw_subscription_interval' ) );
		$unpaid  = 'on-hold' === $status ? self::unpaid_renewal( $id ) : null;
		$labels  = array(
			'active'    => array( __( 'Active', 'amk-platform' ), 'teal' ),
			'on-hold'   => array( __( 'On hold', 'amk-platform' ), 'gold' ),
			'pending'   => array( __( 'Waiting for first payment', 'amk-platform' ), 'gold' ),
			'cancelled' => array( __( 'Cancelled', 'amk-platform' ), 'grey' ),
			'expired'   => array( __( 'Ended', 'amk-platform' ), 'grey' ),
		);
		$lab     = $unpaid ? array( __( 'Payment failed', 'amk-platform' ), 'red' ) : ( isset( $labels[ $status ] ) ? $labels[ $status ] : array( ucfirst( $status ), 'grey' ) );
		$next    = (int) self::sm( $id, 'wps_next_payment_date' );
		$start   = (int) self::sm( $id, 'wps_schedule_start' );
		$sent    = (int) self::sm( $id, '_amk_reminded' );
		$name    = $u ? $u->display_name : '';
		$email   = $u ? $u->user_email : '';
		$parent  = (int) self::sm( $id, 'wps_parent_order' );
		$po      = $parent ? wc_get_order( $parent ) : null;
		if ( $po ) {
			$name  = '' !== $name ? $name : self::customer_name( $po );
			$email = '' !== $email ? $email : (string) $po->get_billing_email();
		}
		$student = ( $uid && current_user_can( 'manage_amk_students' ) ) ? 'students/' . $uid : '';
		return array(
			'id'           => (int) $id,
			'customer'     => '' !== $name ? $name : __( 'Unknown customer', 'amk-platform' ),
			'email'        => $email,
			'studentRoute' => $student,
			'plan'         => $plan,
			'price'        => '' !== (string) $amount ? self::money( $amount ) . ' / ' . $per : '',
			'status'       => $unpaid ? 'failed' : $status,
			'statusLabel'  => $lab[0],
			'tone'         => $lab[1],
			'started'      => self::day( $start ),
			'next'         => in_array( $status, array( 'active', 'on-hold' ), true ) ? self::day( $next ) : '',
			'failedOrder'  => $unpaid ? array(
				'id'     => $unpaid->get_id(),
				'amount' => self::money( $unpaid->get_total() ),
				'date'   => $unpaid->get_date_created() ? self::day( $unpaid->get_date_created()->getTimestamp() ) : '',
			) : null,
			/* translators: %s: date */
			'reminded'     => $sent ? sprintf( __( 'Reminder sent %s', 'amk-platform' ), self::day( $sent ) . ' ' . wp_date( 'H:i', $sent ) ) : '',
		);
	}

	/**
	 * GET /subscriptions?filter=&page=.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function subscriptions( $req ) {
		$filters = array(
			'all'       => __( 'All', 'amk-platform' ),
			'active'    => __( 'Active', 'amk-platform' ),
			'on-hold'   => __( 'On hold', 'amk-platform' ),
			'failed'    => __( 'Failed renewal', 'amk-platform' ),
			'cancelled' => __( 'Cancelled', 'amk-platform' ),
		);
		$driver  = AMK_Subscriptions::driver();
		$base    = array(
			'driver'   => $driver->id(),
			'label'    => $driver->label(),
			'filters'  => $filters,
			'retry'    => __( 'Automatic retries are not switched on in the free subscriptions plugin, so a failed payment is not tried again by itself. The membership stays on hold (no access to members\' content) until it is paid. "Send payment reminder" emails the member a secure link to pay; access comes back as soon as it is paid.', 'amk-platform' ),
			'stripe'   => 'https://dashboard.stripe.com/subscriptions',
		);
		if ( ! self::wps() ) {
			return rest_ensure_response(
				array_merge(
					$base,
					array(
						'available' => false,
						'rows'      => array(),
						'counts'    => array(),
						'total'     => 0,
						'pages'     => 0,
						'page'      => 1,
						'filter'    => 'all',
					)
				)
			);
		}
		$filter = sanitize_key( (string) $req->get_param( 'filter' ) );
		$filter = isset( $filters[ $filter ] ) ? $filter : 'all';
		$page   = max( 1, absint( $req->get_param( 'page' ) ) );
		$ids    = $driver->subscription_ids();
		rsort( $ids );
		$all    = array();
		$counts = array_fill_keys( array_keys( $filters ), 0 );
		foreach ( $ids as $sid ) {
			$row = self::subscription_row( $sid );
			if ( '' === $row['status'] ) {
				continue;
			}
			$key = 'expired' === $row['status'] ? 'cancelled' : $row['status'];
			if ( isset( $counts[ $key ] ) ) {
				++$counts[ $key ];
			}
			if ( 'failed' === $key ) {
				++$counts['on-hold'];
			}
			++$counts['all'];
			$match = 'all' === $filter || $key === $filter || ( 'on-hold' === $filter && 'failed' === $key );
			if ( $match ) {
				$all[] = $row;
			}
		}
		$total = count( $all );
		return rest_ensure_response(
			array_merge(
				$base,
				array(
					'available' => true,
					'rows'      => array_slice( $all, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE ),
					'counts'    => $counts,
					'total'     => $total,
					'pages'     => (int) ceil( $total / self::PER_PAGE ),
					'page'      => $page,
					'filter'    => $filter,
				)
			)
		);
	}

	/**
	 * POST /subscriptions/{id}/remind: email the member a link to pay the failed renewal.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function remind( $req ) {
		if ( ! self::wps() || ! current_user_can( 'edit_shop_orders' ) ) {
			return self::denied();
		}
		$id = (int) $req['id'];
		if ( ! in_array( $id, AMK_Subscriptions::driver()->subscription_ids(), true ) ) {
			return self::missing( __( 'That membership could not be found.', 'amk-platform' ) );
		}
		$order = 'on-hold' === (string) self::sm( $id, 'wps_subscription_status' ) ? self::unpaid_renewal( $id ) : null;
		if ( ! $order ) {
			return new WP_Error( 'amk_remind', __( 'This membership has no failed payment to remind about.', 'amk-platform' ), array( 'status' => 409 ) );
		}
		$last = (int) self::sm( $id, '_amk_reminded' );
		if ( $last && time() - $last < 10 * MINUTE_IN_SECONDS ) {
			return new WP_Error( 'amk_remind', __( 'A reminder was sent a few minutes ago. Give the member a little time before sending another.', 'amk-platform' ), array( 'status' => 409 ) );
		}
		$row   = self::subscription_row( $id );
		$email = is_email( $order->get_billing_email() ) ? $order->get_billing_email() : $row['email'];
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'amk_remind', __( 'This member has no email address to send to.', 'amk-platform' ), array( 'status' => 409 ) );
		}
		$first = trim( (string) $order->get_billing_first_name() );
		$site  = amk_setting( 'business_name' );
		/* translators: %s: business name */
		$subject = sprintf( __( 'Your %s membership payment didn\'t go through', 'amk-platform' ), $site );
		$body    = '<p>' . esc_html(
			/* translators: %s: first name */
			'' !== $first ? sprintf( __( 'Hello %s,', 'amk-platform' ), $first ) : __( 'Hello,', 'amk-platform' )
		) . '</p>'
			. '<p>' . esc_html(
				sprintf(
					/* translators: 1: plan, 2: amount, 3: date */
					__( 'We couldn\'t take the payment for your %1$s (%2$s) on %3$s, so your membership is on hold for now.', 'amk-platform' ),
					$row['plan'],
					self::money( $order->get_total() ),
					$row['failedOrder']['date']
				)
			) . '</p>'
			. '<p>' . esc_html__( 'You can pay securely with the button below. Your access comes back as soon as the payment is made.', 'amk-platform' ) . '</p>'
			. AMK_Emails::button( $order->get_checkout_payment_url(), __( 'Pay now', 'amk-platform' ) )
			. '<p>' . esc_html__( 'If your card has changed or expired, you can use a different card or PayPal on the payment page. Just reply to this email if you need any help.', 'amk-platform' ) . '</p>';
		$reply   = AMK_Emails::default_recipients();
		$sent    = AMK_Emails::send( $email, $subject, $body, array( 'reply_to' => $reply ? $reply[0] : '' ) );
		if ( empty( $sent['ok'] ) ) {
			return new WP_Error(
				'amk_remind',
				/* translators: %s: error */
				sprintf( __( 'The reminder could not be sent: %s', 'amk-platform' ), $sent['error'] ),
				array( 'status' => 502 )
			);
		}
		wps_sfw_update_meta_data( $id, '_amk_reminded', time() );
		/* translators: %s: name of the person */
		$order->add_order_note( sprintf( __( 'Payment reminder emailed to the member from AMK Studio by %s.', 'amk-platform' ), wp_get_current_user()->display_name ), 0, false );
		return rest_ensure_response( self::subscription_row( $id ) );
	}

	/* ---------------------------------------------------------------------
	 * Membership plans
	 * ------------------------------------------------------------------- */

	/**
	 * Billing periods a plan can have: key => [number, unit, label].
	 *
	 * @return array
	 */
	public static function periods() {
		return array(
			'month' => array( 1, 'month', __( 'Every month', 'amk-platform' ) ),
			'term'  => array( 3, 'month', __( 'Every term (3 months)', 'amk-platform' ) ),
			'year'  => array( 1, 'year', __( 'Every year', 'amk-platform' ) ),
		);
	}

	/**
	 * Membership products (not in the bin).
	 *
	 * @return WC_Product[]
	 */
	private static function plan_products() {
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => 20,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation' => 'OR',
					array(
						'key'   => '_wps_sfw_product',
						'value' => 'yes',
					),
					array(
						'key'   => '_amk_grants_access',
						'value' => 'yes',
					),
				),
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( $p ) {
				$out[] = $p;
			}
		}
		return $out;
	}

	/**
	 * A membership plan product the user may edit, or an error.
	 *
	 * @param int $id Product.
	 * @return WC_Product|WP_Error
	 */
	private static function plan_of( $id ) {
		foreach ( self::plan_products() as $p ) {
			if ( (int) $p->get_id() === (int) $id ) {
				return current_user_can( 'edit_post', $p->get_id() ) ? $p : self::denied();
			}
		}
		return self::missing( __( 'That membership plan could not be found.', 'amk-platform' ) );
	}

	/**
	 * People paying for a plan now, and how many of them pay a different price.
	 *
	 * @param WC_Product $p Plan.
	 * @return array members, other_price
	 */
	private static function plan_members( $p ) {
		$out = array(
			'members'     => 0,
			'other_price' => 0,
		);
		if ( ! self::wps() ) {
			return $out;
		}
		$price = (float) $p->get_regular_price();
		foreach ( AMK_Subscriptions::driver()->subscription_ids() as $sid ) {
			if ( (int) self::sm( $sid, 'product_id' ) !== (int) $p->get_id() || ! in_array( (string) self::sm( $sid, 'wps_subscription_status' ), array( 'active', 'on-hold' ), true ) ) {
				continue;
			}
			++$out['members'];
			$amount = self::sm( $sid, 'wps_recurring_total' );
			if ( '' !== (string) $amount && abs( (float) $amount - $price ) > 0.001 ) {
				++$out['other_price'];
			}
		}
		return $out;
	}

	/**
	 * A plan for the list.
	 *
	 * @param WC_Product $p Plan.
	 * @return array
	 */
	public static function plan_row( $p ) {
		$n      = (int) get_post_meta( $p->get_id(), 'wps_sfw_subscription_number', true );
		$unit   = (string) get_post_meta( $p->get_id(), 'wps_sfw_subscription_interval', true );
		$period = 'year' === $unit ? 'year' : ( 'month' === $unit && 3 === $n ? 'term' : ( 'month' === $unit && $n <= 1 ? 'month' : '' ) );
		$m      = self::plan_members( $p );
		$price  = (float) $p->get_regular_price();
		return array(
			'id'          => $p->get_id(),
			'name'        => $p->get_name(),
			'price'       => $price > 0 ? wc_format_decimal( $price, 2 ) : '',
			'priceText'   => $price > 0 ? self::money( $price ) . ' / ' . self::period_text( $n, $unit ? $unit : 'month' ) : __( 'No price yet', 'amk-platform' ),
			'period'      => $period,
			'periodText'  => '' === $period ? self::period_text( $n, $unit ) : self::periods()[ $period ][2],
			'includes'    => trim( wp_strip_all_tags( (string) $p->get_short_description() ) ),
			'published'   => 'publish' === $p->get_status(),
			'main'        => (int) get_option( 'amk_membership_product' ) === (int) $p->get_id(),
			'members'     => $m['members'],
			'otherPrice'  => $m['other_price'],
		);
	}

	/**
	 * GET /plans.
	 *
	 * @return WP_REST_Response
	 */
	public static function plans() {
		$rows = array();
		foreach ( self::plan_products() as $p ) {
			$rows[] = self::plan_row( $p );
		}
		$periods = array();
		foreach ( self::periods() as $k => $v ) {
			$periods[ $k ] = $v[2];
		}
		$driver = AMK_Subscriptions::driver();
		return rest_ensure_response(
			array(
				'plans'   => $rows,
				'periods' => $periods,
				'driver'  => $driver->id(),
				'note'    => 'stripe_billing' === $driver->id() ? __( 'Your membership is billed by Stripe Billing: the price members pay is the Price set in your Stripe dashboard. Change it there; the price here is only shown on the website.', 'amk-platform' ) : '',
			)
		);
	}

	/**
	 * Check plan fields.
	 *
	 * @param array           $in      Input.
	 * @param WC_Product|null $current Plan.
	 * @return array|WP_Error
	 */
	public static function plan_fields( $in, $current ) {
		$name = trim( sanitize_text_field( isset( $in['name'] ) ? (string) $in['name'] : ( $current ? $current->get_name() : '' ) ) );
		if ( '' === $name ) {
			return AMK_Studio_API::invalid( 'name', __( 'Give the plan a name, e.g. "AMK Student Membership".', 'amk-platform' ) );
		}
		if ( mb_strlen( $name ) > 120 ) {
			return AMK_Studio_API::invalid( 'name', __( 'Keep the name under 120 characters.', 'amk-platform' ) );
		}
		$price = self::parse_price( isset( $in['price'] ) ? $in['price'] : ( $current ? $current->get_regular_price() : '' ) );
		if ( null === $price || $price <= 0 ) {
			return AMK_Studio_API::invalid( 'price', __( 'Type the price in pounds, e.g. 49.', 'amk-platform' ) );
		}
		if ( $price > self::MAX_PRICE ) {
			return AMK_Studio_API::invalid( 'price', __( 'The price must be £999.99 or less.', 'amk-platform' ) );
		}
		$period = isset( $in['period'] ) ? sanitize_key( (string) $in['period'] ) : ( $current ? self::plan_row( $current )['period'] : 'month' );
		if ( ! isset( self::periods()[ $period ] ) ) {
			return AMK_Studio_API::invalid( 'period', __( 'Choose how often members pay: every month, every term or every year.', 'amk-platform' ) );
		}
		$includes = isset( $in['includes'] ) ? trim( sanitize_textarea_field( (string) $in['includes'] ) ) : ( $current ? trim( wp_strip_all_tags( (string) $current->get_short_description() ) ) : '' );
		if ( mb_strlen( $includes ) > 600 ) {
			return AMK_Studio_API::invalid( 'includes', __( 'Keep "What it includes" under 600 characters.', 'amk-platform' ) );
		}
		$published = isset( $in['published'] ) ? self::truthy( $in['published'] ) : ( $current ? 'publish' === $current->get_status() : false );
		if ( ! $published && $current && (int) get_option( 'amk_membership_product' ) === (int) $current->get_id() ) {
			return AMK_Studio_API::invalid( 'published', __( 'This is the plan the website\'s "Join" buttons sell, so it can\'t be switched off.', 'amk-platform' ) );
		}
		return array(
			'name'      => $name,
			'price'     => $price,
			'period'    => $period,
			'includes'  => $includes,
			'published' => $published,
		);
	}

	/**
	 * Save plan fields onto a product.
	 *
	 * @param WC_Product $p Plan.
	 * @param array      $f Fields.
	 * @return int
	 */
	private static function apply_plan( $p, $f ) {
		$per = self::periods()[ $f['period'] ];
		$p->set_name( $f['name'] );
		$p->set_regular_price( wc_format_decimal( $f['price'], 2 ) );
		$p->set_sale_price( '' );
		$p->set_short_description( $f['includes'] );
		$p->set_status( $f['published'] ? 'publish' : 'draft' );
		$p->update_meta_data( '_wps_sfw_product', 'yes' );
		$p->update_meta_data( 'wps_sfw_subscription_number', (string) $per[0] );
		$p->update_meta_data( 'wps_sfw_subscription_interval', $per[1] );
		$p->update_meta_data( '_amk_grants_access', 'yes' );
		return (int) $p->save();
	}

	/**
	 * POST /plans: a new plan (e.g. a termly or annual one).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_plan( $req ) {
		if ( ! current_user_can( 'edit_products' ) || ! current_user_can( 'publish_products' ) ) {
			return self::denied();
		}
		$f = self::plan_fields( (array) $req->get_json_params(), null );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		$p = new WC_Product_Simple();
		$p->set_virtual( true );
		$p->set_sold_individually( true );
		$p->set_catalog_visibility( 'hidden' );
		$p->set_reviews_allowed( false );
		$cat = get_term_by( 'slug', 'membership', 'product_cat' );
		if ( ! $cat ) {
			$t   = wp_insert_term( __( 'Membership', 'amk-platform' ), 'product_cat', array( 'slug' => 'membership' ) );
			$cat = is_wp_error( $t ) ? null : get_term( $t['term_id'], 'product_cat' );
		}
		if ( $cat ) {
			$p->set_category_ids( array( (int) $cat->term_id ) );
		}
		foreach ( array( 'wps_sfw_subscription_expiry_number', 'wps_sfw_subscription_expiry_interval', 'wps_sfw_subscription_initial_signup_price', 'wps_sfw_subscription_free_trial_number', 'wps_sfw_subscription_free_trial_interval' ) as $k ) {
			$p->update_meta_data( $k, '' );
		}
		$id = self::apply_plan( $p, $f );
		if ( $f['published'] && ! AMK_Subscriptions::membership_product_id() ) {
			update_option( 'amk_membership_product', $id );
		}
		return rest_ensure_response( self::plan_row( wc_get_product( $id ) ) );
	}

	/**
	 * POST /plans/{id}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_plan( $req ) {
		$p = self::plan_of( $req['id'] );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$f = self::plan_fields( (array) $req->get_json_params(), $p );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		if ( $f['published'] && ! current_user_can( 'publish_products' ) ) {
			return self::denied();
		}
		self::apply_plan( $p, $f );
		return rest_ensure_response( self::plan_row( wc_get_product( $p->get_id() ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Discount codes
	 * ------------------------------------------------------------------- */

	/**
	 * Products a code can be limited to: resources, membership plans, masterclasses.
	 *
	 * @return array id => [name, group]
	 */
	public static function coupon_products() {
		$out = array();
		foreach ( self::plan_products() as $p ) {
			$out[ $p->get_id() ] = array( $p->get_name(), __( 'Membership plans', 'amk-platform' ) );
		}
		$groups = array(
			'resources'     => __( 'Resources', 'amk-platform' ),
			'masterclasses' => __( 'Masterclasses', 'amk-platform' ),
		);
		foreach ( $groups as $slug => $label ) {
			$ids = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => array( 'publish', 'draft' ),
					'posts_per_page' => 200,
					'fields'         => 'ids',
					'orderby'        => 'title',
					'order'          => 'ASC',
					'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
						array(
							'taxonomy' => 'product_cat',
							'field'    => 'slug',
							'terms'    => array( $slug ),
						),
					),
				)
			);
			foreach ( $ids as $id ) {
				if ( ! isset( $out[ $id ] ) ) {
					$out[ $id ] = array( get_the_title( $id ), $label );
				}
			}
		}
		return $out;
	}

	/**
	 * A discount code for the list.
	 *
	 * @param WC_Coupon $c Coupon.
	 * @return array
	 */
	public static function coupon_row( $c ) {
		$type    = 'percent' === $c->get_discount_type() ? 'percent' : 'fixed_cart';
		$amount  = (float) $c->get_amount();
		$exp     = $c->get_date_expires();
		$limit   = (int) $c->get_usage_limit();
		$used    = (int) $c->get_usage_count();
		$names   = array();
		$choices = self::coupon_products();
		foreach ( $c->get_product_ids() as $pid ) {
			$names[] = isset( $choices[ $pid ] ) ? $choices[ $pid ][0] : get_the_title( $pid );
		}
		$expired = $exp && $exp->getTimestamp() < time();
		$status  = $expired ? array( 'expired', __( 'Expired', 'amk-platform' ), 'grey' ) : ( $limit && $used >= $limit ? array( 'used', __( 'Used up', 'amk-platform' ), 'grey' ) : array( 'active', __( 'Active', 'amk-platform' ), 'teal' ) );
		if ( 'percent' === $type ) {
			/* translators: %s: a number, e.g. 20 (shown as "20% off") */
			$amount_text = sprintf( __( '%s%% off', 'amk-platform' ), wc_format_decimal( $amount, 2, true ) );
		} else {
			/* translators: %s: an amount of money, e.g. £5 */
			$amount_text = sprintf( __( '%s off', 'amk-platform' ), self::money( $amount ) );
		}
		return array(
			'id'          => $c->get_id(),
			'code'        => strtoupper( $c->get_code() ),
			'type'        => $type,
			'amount'      => wc_format_decimal( $amount, 2, true ),
			'amountText'  => $amount_text,
			'expires'     => $exp ? wp_date( 'Y-m-d', $exp->getTimestamp() ) : '',
			'expiresText' => $exp ? self::day( $exp->getTimestamp() ) : '',
			'usageLimit'  => $limit ? (string) $limit : '',
			'used'        => $used,
			'productIds'  => array_map( 'intval', $c->get_product_ids() ),
			'products'    => $names,
			'status'      => $status[0],
			'statusLabel' => $status[1],
			'tone'        => $status[2],
		);
	}

	/**
	 * A coupon the user may edit, or an error.
	 *
	 * @param int  $id      Coupon.
	 * @param bool $trashed Look in the bin too.
	 * @return WC_Coupon|WP_Error
	 */
	private static function coupon_of( $id, $trashed = false ) {
		$post = get_post( (int) $id );
		if ( ! $post || 'shop_coupon' !== $post->post_type || ( ! $trashed && 'trash' === $post->post_status ) ) {
			return self::missing( __( 'That discount code could not be found. It may have been deleted.', 'amk-platform' ) );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return self::denied();
		}
		return new WC_Coupon( $post->ID );
	}

	/**
	 * GET /coupons.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function coupons() {
		if ( ! current_user_can( 'edit_shop_coupons' ) ) {
			return self::denied();
		}
		$ids  = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => array( 'publish', 'draft', 'pending', 'future' ),
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$rows = array();
		foreach ( $ids as $id ) {
			$rows[] = self::coupon_row( new WC_Coupon( $id ) );
		}
		$products = array();
		foreach ( self::coupon_products() as $id => $p ) {
			$products[] = array(
				'id'    => (int) $id,
				'name'  => $p[0],
				'group' => $p[1],
			);
		}
		return rest_ensure_response(
			array(
				'coupons'  => $rows,
				'products' => $products,
				'today'    => wp_date( 'Y-m-d' ),
			)
		);
	}

	/**
	 * Check coupon fields.
	 *
	 * @param array          $in      Input.
	 * @param WC_Coupon|null $current Coupon.
	 * @return array|WP_Error
	 */
	public static function coupon_fields( $in, $current ) {
		$code = trim( (string) ( isset( $in['code'] ) ? $in['code'] : ( $current ? $current->get_code() : '' ) ) );
		if ( ! preg_match( '/^[A-Za-z0-9_-]{3,30}$/', $code ) ) {
			return AMK_Studio_API::invalid( 'code', __( 'Use 3 to 30 letters or numbers (dashes are fine), e.g. SPRING20.', 'amk-platform' ) );
		}
		$found = wc_get_coupon_id_by_code( $code, $current ? $current->get_id() : 0 );
		if ( $found ) {
			return AMK_Studio_API::invalid( 'code', __( 'There is already a code with this name. Choose another.', 'amk-platform' ) );
		}
		$type = isset( $in['type'] ) ? (string) $in['type'] : ( $current ? ( 'percent' === $current->get_discount_type() ? 'percent' : 'fixed_cart' ) : 'percent' );
		if ( ! in_array( $type, array( 'percent', 'fixed_cart' ), true ) ) {
			return AMK_Studio_API::invalid( 'type', __( 'Choose a percentage or a fixed amount off.', 'amk-platform' ) );
		}
		$amount = self::parse_price( isset( $in['amount'] ) ? $in['amount'] : ( $current ? $current->get_amount() : '' ) );
		if ( null === $amount || $amount <= 0 ) {
			return AMK_Studio_API::invalid( 'amount', 'percent' === $type ? __( 'Type the percentage off, from 1 to 100.', 'amk-platform' ) : __( 'Type the amount off in pounds, e.g. 5.', 'amk-platform' ) );
		}
		if ( 'percent' === $type && $amount > 100 ) {
			return AMK_Studio_API::invalid( 'amount', __( 'A percentage can\'t be more than 100.', 'amk-platform' ) );
		}
		if ( 'fixed_cart' === $type && $amount > self::MAX_PRICE ) {
			return AMK_Studio_API::invalid( 'amount', __( 'The amount must be £999.99 or less.', 'amk-platform' ) );
		}
		$exp = isset( $in['expires'] ) ? trim( (string) $in['expires'] ) : ( $current && $current->get_date_expires() ? wp_date( 'Y-m-d', $current->get_date_expires()->getTimestamp() ) : '' );
		if ( '' !== $exp ) {
			$d = DateTime::createFromFormat( '!Y-m-d', $exp, wp_timezone() );
			if ( ! $d || $d->format( 'Y-m-d' ) !== $exp ) {
				return AMK_Studio_API::invalid( 'expires', __( 'Choose the last day the code works, or leave it empty.', 'amk-platform' ) );
			}
			if ( $exp < wp_date( 'Y-m-d' ) && ( ! isset( $in['expires'] ) || ! $current || ! $current->get_date_expires() || wp_date( 'Y-m-d', $current->get_date_expires()->getTimestamp() ) !== $exp ) ) {
				return AMK_Studio_API::invalid( 'expires', __( 'The last day can\'t be in the past.', 'amk-platform' ) );
			}
		}
		$limit = isset( $in['usageLimit'] ) ? trim( (string) $in['usageLimit'] ) : ( $current && $current->get_usage_limit() ? (string) $current->get_usage_limit() : '' );
		if ( '' !== $limit && ( ! preg_match( '/^\d{1,5}$/', $limit ) || (int) $limit < 1 || (int) $limit > 10000 ) ) {
			return AMK_Studio_API::invalid( 'usageLimit', __( 'Uses must be a whole number from 1 to 10000, or empty for no limit.', 'amk-platform' ) );
		}
		$ids     = isset( $in['productIds'] ) ? array_values( array_unique( array_map( 'absint', (array) $in['productIds'] ) ) ) : ( $current ? array_map( 'intval', $current->get_product_ids() ) : array() );
		$choices = self::coupon_products();
		foreach ( $ids as $pid ) {
			if ( ! isset( $choices[ $pid ] ) ) {
				return AMK_Studio_API::invalid( 'productIds', __( 'One of the chosen products is no longer in the shop. Choose again.', 'amk-platform' ) );
			}
		}
		return array(
			'code'       => $code,
			'type'       => $type,
			'amount'     => $amount,
			'expires'    => $exp,
			'usageLimit' => '' === $limit ? 0 : (int) $limit,
			'productIds' => $ids,
		);
	}

	/**
	 * Save coupon fields.
	 *
	 * @param WC_Coupon $c Coupon.
	 * @param array     $f Fields.
	 * @return int
	 */
	private static function apply_coupon( $c, $f ) {
		$c->set_code( $f['code'] );
		$c->set_discount_type( $f['type'] );
		$c->set_amount( wc_format_decimal( $f['amount'], 2 ) );
		$c->set_date_expires( '' === $f['expires'] ? null : ( new DateTime( $f['expires'] . ' 23:59:59', wp_timezone() ) )->getTimestamp() );
		$c->set_usage_limit( $f['usageLimit'] );
		$c->set_product_ids( $f['productIds'] );
		$c->set_individual_use( true );
		$c->set_status( 'publish' );
		return (int) $c->save();
	}

	/**
	 * POST /coupons.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_coupon( $req ) {
		if ( ! current_user_can( 'edit_shop_coupons' ) || ! current_user_can( 'publish_shop_coupons' ) ) {
			return self::denied();
		}
		$f = self::coupon_fields( (array) $req->get_json_params(), null );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		$c  = new WC_Coupon();
		$id = self::apply_coupon( $c, $f );
		return rest_ensure_response( self::coupon_row( new WC_Coupon( $id ) ) );
	}

	/**
	 * POST /coupons/{id}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_coupon( $req ) {
		$c = self::coupon_of( $req['id'] );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$f = self::coupon_fields( (array) $req->get_json_params(), $c );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		self::apply_coupon( $c, $f );
		return rest_ensure_response( self::coupon_row( new WC_Coupon( $c->get_id() ) ) );
	}

	/**
	 * DELETE /coupons/{id}: to the bin (Undo restores it).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_coupon( $req ) {
		$c = self::coupon_of( $req['id'] );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		if ( ! current_user_can( 'delete_post', $c->get_id() ) ) {
			return self::denied();
		}
		wp_trash_post( $c->get_id() );
		return rest_ensure_response( array( 'deleted' => $c->get_id() ) );
	}

	/**
	 * POST /coupons/{id}/restore.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function restore_coupon( $req ) {
		$c = self::coupon_of( $req['id'], true );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		if ( 'trash' === get_post_status( $c->get_id() ) ) {
			AMK_Studio_API::untrash( $c->get_id() );
		}
		return rest_ensure_response( self::coupon_row( new WC_Coupon( $c->get_id() ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Payment connections
	 * ------------------------------------------------------------------- */

	/**
	 * GET /payments: Stripe and PayPal status, setup and dashboard links.
	 *
	 * @return WP_REST_Response
	 */
	public static function payments() {
		$admin  = current_user_can( 'manage_options' );
		$stripe = (array) get_option( 'woocommerce_stripe_settings', array() );
		$test   = ! empty( $stripe['testmode'] ) && 'yes' === $stripe['testmode'];
		$wc     = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' );
		$wps    = (array) get_option( 'woocommerce_wps_paypal_settings', array() );
		$driver = AMK_Subscriptions::driver();
		return rest_ensure_response(
			array(
				'admin'   => $admin,
				'stripe'  => array(
					'installed' => class_exists( 'WC_Stripe' ) || defined( 'WC_STRIPE_VERSION' ),
					'ready'     => AMK_Setup::stripe_ready(),
					'test'      => $test,
					'connect'   => $admin ? esc_url_raw( $wc . 'stripe' ) : '',
					'dashboard' => 'https://dashboard.stripe.com/' . ( $test ? 'test/' : '' ) . 'payments',
					'payouts'   => 'https://dashboard.stripe.com/' . ( $test ? 'test/' : '' ) . 'payouts',
				),
				'paypal'  => array(
					'installed' => defined( 'PAYPAL_INTEGRATION_DATE' ) || class_exists( '\WooCommerce\PayPalCommerce\PPCP' ),
					'ready'     => AMK_Setup::paypal_ready(),
					'connect'   => $admin ? esc_url_raw( $wc . 'ppcp-gateway' ) : '',
					'dashboard' => 'https://www.paypal.com/myaccount/transactions',
					'payouts'   => 'https://www.paypal.com/myaccount/summary',
				),
				'renewals' => array(
					'driver'      => $driver->id(),
					'label'       => $driver->label(),
					'available'   => $driver->is_available(),
					'missing'     => $driver->is_available() ? '' : $driver->missing_reason(),
					'paypalReady' => ! empty( $wps['enabled'] ) && 'yes' === $wps['enabled'] && ( ! empty( $wps['client_id'] ) || ! empty( $wps['sandbox_client_id'] ) ),
					'connect'     => $admin ? esc_url_raw( $wc . 'wps_paypal' ) : '',
				),
			)
		);
	}
}
