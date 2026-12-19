<?php
/**
 * AMK Studio REST API: Messages (enquiries with reply, reviews to approve, newsletter subscribers).
 *
 * Every route uses AMK_Studio_API::perm(): logged in, REST nonce, capability, rate limit on changes.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Messages for AMK Studio.
 */
class AMK_Studio_Inbox {

	const PER_PAGE = 20;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public static function routes() {
		$id    = '(?P<id>\d+)';
		$r     = WP_REST_Server::READABLE;
		$w     = WP_REST_Server::CREATABLE;
		$d     = WP_REST_Server::DELETABLE;
		$inbox = 'manage_amk_inbox';
		$cont  = 'manage_amk_content';
		$map   = array(
			array( '/enquiries', $r, 'enquiries', $inbox, '' ),
			array( '/enquiries/' . $id, $r, 'enquiry', $inbox, '' ),
			array( '/enquiries/' . $id, $w, 'update_enquiry', $inbox, 'write' ),
			array( '/enquiries/' . $id, $d, 'delete_enquiry', $inbox, 'write' ),
			array( '/enquiries/' . $id . '/restore', $w, 'restore_enquiry', $inbox, 'write' ),
			array( '/enquiries/' . $id . '/reply', $w, 'reply', $inbox, 'write' ),
			array( '/reviews', $r, 'reviews', $cont, '' ),
			array( '/reviews/' . $id, $w, 'update_review', $cont, 'write' ),
			array( '/subscribers', $r, 'subscribers', $inbox, '' ),
			array( '/subscribers/export', $r, 'export_subscribers', $inbox, '' ),
			array( '/subscribers/' . $id, $d, 'delete_subscriber', $inbox, 'write' ),
			array( '/subscribers/' . $id . '/restore', $w, 'restore_subscriber', $inbox, 'write' ),
		);
		foreach ( $map as $m ) {
			register_rest_route(
				AMK_Studio_API::NS,
				$m[0],
				array(
					'methods'             => $m[1],
					'callback'            => array( __CLASS__, $m[2] ),
					'permission_callback' => AMK_Studio_API::perm( $m[3], $m[4] ),
				)
			);
		}
	}

	/**
	 * A post of a type, not in the bin (unless $trashed), or an error.
	 *
	 * @param int    $id      Post.
	 * @param string $pt      Post type.
	 * @param bool   $trashed Only a post in the bin (for restore).
	 * @return WP_Post|WP_Error
	 */
	private static function item( $id, $pt, $trashed = false ) {
		$p = get_post( (int) $id );
		if ( ! $p || $pt !== $p->post_type || ( 'trash' === $p->post_status ) !== $trashed ) {
			return new WP_Error( 'amk_missing', __( 'That message could not be found. It may have been deleted.', 'amk-platform' ), array( 'status' => 404 ) );
		}
		return $p;
	}

	/**
	 * A post date for the screen.
	 *
	 * @param WP_Post $p Post.
	 * @return string
	 */
	private static function date_of( $p ) {
		// Posts waiting for approval have no GMT date yet: use the local date, converted.
		$gmt = '0000-00-00 00:00:00' === $p->post_date_gmt ? get_gmt_from_date( $p->post_date ) : $p->post_date_gmt;
		return AMK_Progress::when( $gmt );
	}

	/**
	 * Move to the bin, then back with the same status.
	 *
	 * @param int $id Post.
	 */
	private static function bin( $id ) {
		wp_trash_post( $id );
	}

	/* ---------------------------------------------------------------------
	 * Enquiries
	 * ------------------------------------------------------------------- */

	/**
	 * Status words for the screen.
	 *
	 * @return array
	 */
	private static function statuses() {
		return array(
			'new'     => __( 'Needs a reply', 'amk-platform' ),
			'replied' => __( 'Replied', 'amk-platform' ),
			'closed'  => __( 'Done', 'amk-platform' ),
		);
	}

	/**
	 * A row of the enquiries list.
	 *
	 * @param WP_Post $p Enquiry.
	 * @return array
	 */
	private static function enquiry_row( $p ) {
		$fields  = (array) get_post_meta( $p->ID, '_amk_fields', true );
		$message = '';
		foreach ( $fields as $label => $value ) {
			if ( __( 'Message', 'amk-platform' ) === $label || 'Message' === $label ) {
				$message = (string) $value;
			}
		}
		$status = AMK_Submissions::status_of( $p->ID );
		return array(
			'id'          => $p->ID,
			'name'        => (string) get_post_meta( $p->ID, '_amk_name', true ),
			'email'       => (string) get_post_meta( $p->ID, '_amk_email', true ),
			'topic'       => (string) get_post_meta( $p->ID, '_amk_topic_label', true ),
			'status'      => $status,
			'statusLabel' => self::statuses()[ $status ],
			'unread'      => ! get_post_meta( $p->ID, '_amk_read', true ),
			'date'        => self::date_of( $p ),
			'excerpt'     => wp_html_excerpt( $message, 110, '…' ),
		);
	}

	/**
	 * IDs of private items whose title or chosen details contain the words (email, name, message).
	 *
	 * @param string   $type   Post type.
	 * @param string   $search Words.
	 * @param string[] $keys   Meta keys to look in.
	 * @return int[] At least one ID (0 when nothing matches, so the list is empty).
	 */
	private static function search_ids( $type, $search, $keys ) {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( $search ) . '%';
		$in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key IN ({$in}) WHERE p.post_type = %s AND p.post_status = 'private' AND ( p.post_title LIKE %s OR m.meta_value LIKE %s ) LIMIT 2000", array_merge( $keys, array( $type, $like, $like ) ) ) ); // phpcs:ignore WordPress.DB
		$ids  = array_map( 'intval', (array) $ids );
		return $ids ? $ids : array( 0 );
	}

	/**
	 * GET /enquiries?view=open|replied|done|all&search=&page=.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function enquiries( $req ) {
		$view  = sanitize_key( (string) $req->get_param( 'view' ) );
		$view  = in_array( $view, array( 'open', 'replied', 'done', 'all' ), true ) ? $view : 'open';
		$map   = array(
			'open'    => 'new',
			'replied' => 'replied',
			'done'    => 'closed',
		);
		$args  = array(
			'post_type'      => 'amk_enquiry',
			'post_status'    => 'private',
			'posts_per_page' => self::PER_PAGE,
			'paged'          => max( 1, (int) $req->get_param( 'page' ) ),
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		$search = mb_substr( sanitize_text_field( (string) $req->get_param( 'search' ) ), 0, 80 );
		if ( '' !== $search ) {
			$args['post__in'] = self::search_ids( 'amk_enquiry', $search, array( '_amk_email', '_amk_name', '_amk_topic_label', '_amk_fields' ) );
		}
		if ( isset( $map[ $view ] ) ) {
			if ( 'new' === $map[ $view ] ) {
				// Enquiries saved before statuses existed count as new.
				$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation' => 'OR',
					array(
						'key'   => '_amk_status',
						'value' => 'new',
					),
					array(
						'key'     => '_amk_status',
						'compare' => 'NOT EXISTS',
					),
				);
			} else {
				$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'   => '_amk_status',
						'value' => $map[ $view ],
					),
				);
			}
		}
		$q      = new WP_Query( $args );
		$counts = array();
		foreach ( $map as $k => $s ) {
			$counts[ $k ] = 'new' === $s ? (int) AMK_Admin::inbox_counts( true )['enquiries'] : count(
				get_posts(
					array(
						'post_type'      => 'amk_enquiry',
						'post_status'    => 'private',
						'posts_per_page' => 500,
						'fields'         => 'ids',
						'meta_key'       => '_amk_status', // phpcs:ignore WordPress.DB.SlowDBQuery
						'meta_value'     => $s, // phpcs:ignore WordPress.DB.SlowDBQuery
						'no_found_rows'  => true,
					)
				)
			);
		}
		return rest_ensure_response(
			array(
				'rows'   => array_map( array( __CLASS__, 'enquiry_row' ), $q->posts ),
				'total'  => (int) $q->found_posts,
				'page'   => max( 1, (int) $req->get_param( 'page' ) ),
				'pages'  => max( 1, (int) $q->max_num_pages ),
				'counts' => $counts,
				'view'   => $view,
			)
		);
	}

	/**
	 * Everything about one enquiry.
	 *
	 * @param WP_Post $p Enquiry.
	 * @return array
	 */
	private static function enquiry_data( $p ) {
		$fields = array();
		foreach ( (array) get_post_meta( $p->ID, '_amk_fields', true ) as $label => $value ) {
			if ( '' !== trim( (string) $value ) ) {
				$fields[] = array( (string) $label, (string) $value );
			}
		}
		$replies = array();
		foreach ( (array) get_post_meta( $p->ID, '_amk_replies', true ) as $r ) {
			if ( is_array( $r ) && isset( $r['message'] ) ) {
				$replies[] = array(
					'date'    => AMK_Progress::when( isset( $r['date'] ) ? $r['date'] : '' ),
					'subject' => isset( $r['subject'] ) ? (string) $r['subject'] : '',
					'message' => (string) $r['message'],
					'by'      => isset( $r['by'] ) ? (string) $r['by'] : '',
				);
			}
		}
		$topic = (string) get_post_meta( $p->ID, '_amk_topic_label', true );
		return self::enquiry_row( $p ) + array(
			'fields'      => $fields,
			'replies'     => $replies,
			'emailFailed' => 'failed' === get_post_meta( $p->ID, '_amk_email_status', true ),
			/* translators: %s: enquiry topic */
			'subject'     => $topic ? sprintf( __( 'Re: your enquiry about %s', 'amk-platform' ), $topic ) : __( 'Re: your enquiry', 'amk-platform' ),
			'replyFrom'   => implode( ', ', AMK_Emails::default_recipients() ),
		);
	}

	/**
	 * GET /enquiries/{id}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function enquiry( $req ) {
		$p = self::item( $req['id'], 'amk_enquiry' );
		return is_wp_error( $p ) ? $p : rest_ensure_response( self::enquiry_data( $p ) );
	}

	/**
	 * POST /enquiries/{id} {status, read}: answers the old values for Undo.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_enquiry( $req ) {
		$p = self::item( $req['id'], 'amk_enquiry' );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$before = array();
		$status = $req->get_param( 'status' );
		if ( null !== $status ) {
			$status = sanitize_key( (string) $status );
			if ( ! isset( self::statuses()[ $status ] ) ) {
				return AMK_Studio_API::invalid( 'status', __( 'Choose a status from the list.', 'amk-platform' ) );
			}
			$before['status'] = AMK_Submissions::status_of( $p->ID );
			update_post_meta( $p->ID, '_amk_status', $status );
		}
		$read = $req->get_param( 'read' );
		if ( null !== $read ) {
			$before['read'] = (bool) get_post_meta( $p->ID, '_amk_read', true );
			if ( rest_sanitize_boolean( $read ) ) {
				update_post_meta( $p->ID, '_amk_read', '1' );
			} else {
				delete_post_meta( $p->ID, '_amk_read' );
			}
		}
		return rest_ensure_response(
			array(
				'enquiry' => self::enquiry_data( get_post( $p->ID ) ),
				'before'  => $before,
			)
		);
	}

	/**
	 * POST /enquiries/{id}/reply {subject, message}: emailed through the site, Reply-To the enquiry address.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function reply( $req ) {
		$p = self::item( $req['id'], 'amk_enquiry' );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$to = sanitize_email( (string) get_post_meta( $p->ID, '_amk_email', true ) );
		if ( ! is_email( $to ) ) {
			return AMK_Studio_API::invalid( 'message', __( 'This enquiry has no email address to reply to.', 'amk-platform' ) );
		}
		$subject = trim( sanitize_text_field( (string) $req->get_param( 'subject' ) ) );
		$message = trim( sanitize_textarea_field( (string) $req->get_param( 'message' ) ) );
		if ( '' === $subject || mb_strlen( $subject ) > 150 ) {
			return AMK_Studio_API::invalid( 'subject', __( 'Give the email a subject (up to 150 characters).', 'amk-platform' ) );
		}
		if ( mb_strlen( $message ) < 2 ) {
			return AMK_Studio_API::invalid( 'message', __( 'Write your reply before sending it.', 'amk-platform' ) );
		}
		if ( mb_strlen( $message ) > 10000 ) {
			return AMK_Studio_API::invalid( 'message', __( 'A reply can be up to 10,000 characters.', 'amk-platform' ) );
		}
		$reply_to = AMK_Emails::default_recipients();
		$args     = array();
		if ( $reply_to ) {
			$args['reply_to']      = $reply_to[0];
			$args['reply_to_name'] = amk_setting( 'business_name' );
		}
		$fields = (array) get_post_meta( $p->ID, '_amk_fields', true );
		$theirs = '';
		foreach ( $fields as $label => $value ) {
			if ( __( 'Message', 'amk-platform' ) === $label || 'Message' === $label ) {
				$theirs = (string) $value;
			}
		}
		$body = '<p>' . nl2br( esc_html( $message ) ) . '</p>'
			. ( '' !== $theirs ? '<p style="margin-top:24px;color:#5A6478;font-size:13px">' . esc_html__( 'Your message:', 'amk-platform' ) . '</p><blockquote style="margin:8px 0;padding:10px 14px;border-left:3px solid #CBD2E0;color:#5A6478">' . nl2br( esc_html( $theirs ) ) . '</blockquote>' : '' );
		$res  = AMK_Emails::send( $to, $subject, $body, $args );
		if ( empty( $res['ok'] ) ) {
			return new WP_Error( 'amk_mail', __( 'The reply could not be sent. Check AMK Settings → Email delivery and send a test email, then try again. Your text is still in the box.', 'amk-platform' ), array( 'status' => 502 ) );
		}
		$list   = (array) get_post_meta( $p->ID, '_amk_replies', true );
		$list   = array_values( array_filter( $list, 'is_array' ) );
		$list[] = array(
			'date'    => current_time( 'mysql', true ),
			'subject' => $subject,
			'message' => $message,
			'by'      => wp_get_current_user()->display_name,
		);
		update_post_meta( $p->ID, '_amk_replies', $list );
		update_post_meta( $p->ID, '_amk_status', 'replied' );
		update_post_meta( $p->ID, '_amk_read', '1' );
		return rest_ensure_response(
			array(
				'enquiry' => self::enquiry_data( get_post( $p->ID ) ),
				/* translators: %s: email address */
				'message' => sprintf( __( 'Reply sent to %s.', 'amk-platform' ), $to ),
			)
		);
	}

	/**
	 * DELETE /enquiries/{id}: to the bin (Undo: restore).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_enquiry( $req ) {
		$p = self::item( $req['id'], 'amk_enquiry' );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		self::bin( $p->ID );
		return rest_ensure_response( array( 'deleted' => $p->ID ) );
	}

	/**
	 * POST /enquiries/{id}/restore.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function restore_enquiry( $req ) {
		$p = self::item( $req['id'], 'amk_enquiry', true );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		AMK_Studio_API::untrash( $p->ID );
		return rest_ensure_response( self::enquiry_data( get_post( $p->ID ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Reviews
	 * ------------------------------------------------------------------- */

	/**
	 * A review for the screen.
	 *
	 * @param WP_Post $p Testimonial.
	 * @return array
	 */
	private static function review_data( $p ) {
		$labels = array(
			'pending' => __( 'Waiting for approval', 'amk-platform' ),
			'publish' => __( 'On the website', 'amk-platform' ),
			'draft'   => __( 'Hidden', 'amk-platform' ),
		);
		$rating = (int) get_post_meta( $p->ID, '_amk_rating', true );
		return array(
			'id'          => $p->ID,
			'name'        => $p->post_title,
			'role'        => (string) get_post_meta( $p->ID, '_amk_role', true ),
			'text'        => wp_strip_all_tags( $p->post_content ),
			'rating'      => $rating >= 1 && $rating <= 5 ? $rating : 0,
			'status'      => isset( $labels[ $p->post_status ] ) ? $p->post_status : 'draft',
			'statusLabel' => isset( $labels[ $p->post_status ] ) ? $labels[ $p->post_status ] : $labels['draft'],
			'fromSite'    => 'website' === get_post_meta( $p->ID, '_amk_source', true ),
			'date'        => self::date_of( $p ),
		);
	}

	/**
	 * GET /reviews?status=pending|publish|draft&page=.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function reviews( $req ) {
		$status = sanitize_key( (string) $req->get_param( 'status' ) );
		$status = in_array( $status, array( 'pending', 'publish', 'draft' ), true ) ? $status : 'pending';
		$q      = new WP_Query(
			array(
				'post_type'      => 'amk_testimonial',
				'post_status'    => $status,
				'posts_per_page' => self::PER_PAGE,
				'paged'          => max( 1, (int) $req->get_param( 'page' ) ),
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$c      = wp_count_posts( 'amk_testimonial' );
		return rest_ensure_response(
			array(
				'rows'       => array_map( array( __CLASS__, 'review_data' ), $q->posts ),
				'total'      => (int) $q->found_posts,
				'page'       => max( 1, (int) $req->get_param( 'page' ) ),
				'pages'      => max( 1, (int) $q->max_num_pages ),
				'counts'     => array(
					'pending' => isset( $c->pending ) ? (int) $c->pending : 0,
					'publish' => isset( $c->publish ) ? (int) $c->publish : 0,
					'draft'   => isset( $c->draft ) ? (int) $c->draft : 0,
				),
				'status'     => $status,
				'canApprove' => current_user_can( 'amk_approve_testimonials' ),
			)
		);
	}

	/**
	 * POST /reviews/{id} {name, role, text} (fix typos) and/or {status: publish|draft|pending}.
	 * Showing or hiding a review needs the "approve reviews" permission.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_review( $req ) {
		$p = self::item( $req['id'], 'amk_testimonial' );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$before = array();
		$post   = array( 'ID' => $p->ID );
		$name   = $req->get_param( 'name' );
		if ( null !== $name ) {
			$name = trim( sanitize_text_field( (string) $name ) );
			if ( '' === $name || mb_strlen( $name ) > 80 ) {
				return AMK_Studio_API::invalid( 'name', __( 'Type the reviewer\'s name (up to 80 characters).', 'amk-platform' ) );
			}
			$before['name']     = $p->post_title;
			$post['post_title'] = $name;
		}
		$text = $req->get_param( 'text' );
		if ( null !== $text ) {
			$text = trim( sanitize_textarea_field( (string) $text ) );
			if ( mb_strlen( $text ) < 2 || mb_strlen( $text ) > 3000 ) {
				return AMK_Studio_API::invalid( 'text', __( 'The review needs some text (up to 3,000 characters).', 'amk-platform' ) );
			}
			$before['text']       = wp_strip_all_tags( $p->post_content );
			$post['post_content'] = $text;
		}
		$role = $req->get_param( 'role' );
		if ( null !== $role ) {
			$role = trim( sanitize_text_field( (string) $role ) );
			if ( mb_strlen( $role ) > 80 ) {
				return AMK_Studio_API::invalid( 'role', __( 'Keep this under 80 characters.', 'amk-platform' ) );
			}
			$before['role'] = (string) get_post_meta( $p->ID, '_amk_role', true );
		}
		$status = $req->get_param( 'status' );
		if ( null !== $status ) {
			$status = sanitize_key( (string) $status );
			if ( ! in_array( $status, array( 'publish', 'draft', 'pending' ), true ) ) {
				return AMK_Studio_API::invalid( 'status', __( 'Sorry, that did not work. Please try again.', 'amk-platform' ) );
			}
			if ( ! current_user_can( 'amk_approve_testimonials' ) ) {
				return new WP_Error( 'amk_cap', __( 'Your account cannot show or hide reviews. An administrator can allow it in AMK Settings → Site Manager.', 'amk-platform' ), array( 'status' => 403 ) );
			}
			$before['status']    = $p->post_status;
			$post['post_status'] = $status;
		}
		if ( count( $post ) > 1 ) {
			$res = wp_update_post( wp_slash( $post ), true );
			if ( is_wp_error( $res ) ) {
				return new WP_Error( 'amk_save', __( 'The review could not be saved. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
			}
		}
		if ( null !== $role ) {
			update_post_meta( $p->ID, '_amk_role', $role );
		}
		return rest_ensure_response(
			array(
				'review' => self::review_data( get_post( $p->ID ) ),
				'before' => $before,
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Subscribers
	 * ------------------------------------------------------------------- */

	/**
	 * A subscriber for the screen.
	 *
	 * @param WP_Post $p Subscriber.
	 * @return array
	 */
	private static function subscriber_data( $p ) {
		$source = (string) get_post_meta( $p->ID, '_amk_source', true );
		return array(
			'id'     => $p->ID,
			'email'  => (string) get_post_meta( $p->ID, '_amk_email', true ),
			'date'   => self::date_of( $p ),
			'source' => 'checkout' === $source ? __( 'At checkout', 'amk-platform' ) : __( 'Website form', 'amk-platform' ),
		);
	}

	/**
	 * GET /subscribers?search=&page=.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function subscribers( $req ) {
		$args   = array(
			'post_type'      => 'amk_subscriber',
			'post_status'    => 'private',
			'posts_per_page' => self::PER_PAGE,
			'paged'          => max( 1, (int) $req->get_param( 'page' ) ),
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		$search = mb_substr( sanitize_text_field( (string) $req->get_param( 'search' ) ), 0, 80 );
		if ( '' !== $search ) {
			$args['post__in'] = self::search_ids( 'amk_subscriber', $search, array( '_amk_email' ) );
		}
		$q = new WP_Query( $args );
		update_user_meta( get_current_user_id(), 'amk_subscribers_seen', time() );
		return rest_ensure_response(
			array(
				'rows'  => array_map( array( __CLASS__, 'subscriber_data' ), $q->posts ),
				'total' => (int) $q->found_posts,
				'page'  => max( 1, (int) $req->get_param( 'page' ) ),
				'pages' => max( 1, (int) $q->max_num_pages ),
			)
		);
	}

	/**
	 * GET /subscribers/export: CSV text (cells guarded against spreadsheet formulas).
	 *
	 * @return WP_REST_Response
	 */
	public static function export_subscribers() {
		$rows = AMK_Submissions::subscriber_rows();
		return rest_ensure_response(
			array(
				'filename' => 'amk-subscribers-' . gmdate( 'Y-m-d' ) . '.csv',
				'csv'      => amk_build_csv( array( 'Email', 'Subscribed', 'Page', 'Consent' ), $rows ),
				'count'    => count( $rows ),
			)
		);
	}

	/**
	 * DELETE /subscribers/{id}: to the bin (Undo: restore). WordPress empties the bin after 30 days.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_subscriber( $req ) {
		$p = self::item( $req['id'], 'amk_subscriber' );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		self::bin( $p->ID );
		return rest_ensure_response( array( 'deleted' => $p->ID ) );
	}

	/**
	 * POST /subscribers/{id}/restore.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function restore_subscriber( $req ) {
		$p = self::item( $req['id'], 'amk_subscriber', true );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		if ( AMK_Submissions::find_subscriber( (string) get_post_meta( $p->ID, '_amk_email', true ) ) ) {
			return new WP_Error( 'amk_exists', __( 'This email address has subscribed again since, so it is already on the list.', 'amk-platform' ), array( 'status' => 409 ) );
		}
		AMK_Studio_API::untrash( $p->ID );
		return rest_ensure_response( self::subscriber_data( get_post( $p->ID ) ) );
	}
}
