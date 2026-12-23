<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Bracket_PO_Ajax {

	public static function init() {
		add_action( 'wp_ajax_bracket_po_save_global_order', [ __CLASS__, 'save_global_order' ] );
		add_action( 'wp_ajax_bracket_po_save_term_post_order', [ __CLASS__, 'save_term_post_order' ] );
		add_action( 'wp_ajax_bracket_po_save_term_order', [ __CLASS__, 'save_term_order' ] );
		add_action( 'wp_ajax_bracket_po_reset_order', [ __CLASS__, 'reset_order' ] );
	}

	/**
	 * Stop the request unless the post type is enabled and the user may reorder it.
	 *
	 * @param string|false $post_type Post type slug.
	 * @return string The validated post type.
	 */
	private static function validate_post_type( $post_type ) {
		if ( ! $post_type || ! in_array( $post_type, Bracket_PO_Core::get_enabled_post_types(), true ) ) {
			wp_send_json_error( __( 'Post type not enabled.', 'bracket-post-order' ) );
		}

		if ( ! Bracket_PO_Core::current_user_can_reorder( $post_type ) ) {
			wp_send_json_error( __( 'Permission denied.', 'bracket-post-order' ) );
		}

		return $post_type;
	}

	/**
	 * Get the current menu_order of posts of one type.
	 *
	 * @param int[]  $post_ids  Post IDs.
	 * @param string $post_type Post type slug.
	 * @return int[] Positions, keyed by post ID.
	 */
	private static function get_menu_orders( $post_ids, $post_type ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Immediate write follows.
		$rows = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic placeholder count for IN clause.
			$wpdb->prepare(
				"SELECT ID, menu_order FROM {$wpdb->posts} WHERE post_type = %s AND ID IN (" . implode( ',', array_fill( 0, count( $post_ids ), '%d' ) ) . ')',
				array_merge( [ $post_type ], $post_ids )
			)
		);

		return array_map( 'intval', wp_list_pluck( $rows, 'menu_order', 'ID' ) );
	}

	/**
	 * Save global post order (menu_order).
	 */
	public static function save_global_order() {
		check_ajax_referer( 'bracket_po_nonce', 'nonce' );

		if ( empty( $_POST['order'] ) ) {
			wp_send_json_error( __( 'No order data received.', 'bracket-post-order' ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parsed then sanitized with absint below.
		parse_str( wp_unslash( $_POST['order'] ), $data );

		if ( empty( $data['post'] ) || ! is_array( $data['post'] ) ) {
			wp_send_json_error( __( 'Invalid order data.', 'bracket-post-order' ) );
		}

		$post_ids  = array_values( array_unique( array_map( 'absint', $data['post'] ) ) );
		$post_type = self::validate_post_type( get_post_type( $post_ids[0] ) );

		$current_orders = self::get_menu_orders( $post_ids, $post_type );

		// Swapping equal positions would save nothing: make them unique first.
		if ( count( $current_orders ) !== count( array_unique( $current_orders ) ) ) {
			Bracket_PO_Core::refresh_post_type_order( $post_type );
			$current_orders = self::get_menu_orders( $post_ids, $post_type );
		}

		// Ignore IDs that don't exist or belong to another post type.
		$post_ids     = array_values( array_intersect( $post_ids, array_keys( $current_orders ) ) );
		$order_values = array_values( $current_orders );
		sort( $order_values, SORT_NUMERIC );

		// Posts with a custom status are not part of the refresh above.
		if ( count( $order_values ) !== count( array_unique( $order_values ) ) ) {
			$order_values = range( $order_values[0], $order_values[0] + count( $order_values ) - 1 );
		}

		global $wpdb;

		// Reassign sorted values in the new drag order.
		foreach ( $post_ids as $i => $post_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bulk reorder; clean_post_cache() called after.
			$wpdb->update(
				$wpdb->posts,
				[ 'menu_order' => $order_values[ $i ] ],
				[ 'ID' => $post_id ],
				[ '%d' ],
				[ '%d' ]
			);
			clean_post_cache( $post_id );
		}

		// Close any gaps and let translations follow.
		Bracket_PO_Core::refresh_post_type_order( $post_type, $post_ids );

		do_action( 'bracket_po_global_order_updated', $post_ids );

		wp_send_json_success();
	}

	/**
	 * Save per-term post order.
	 */
	public static function save_term_post_order() {
		check_ajax_referer( 'bracket_po_nonce', 'nonce' );

		if ( empty( $_POST['order'] ) || empty( $_POST['term_id'] ) ) {
			wp_send_json_error( __( 'Missing order data or term ID.', 'bracket-post-order' ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parsed then sanitized with absint below.
		parse_str( wp_unslash( $_POST['order'] ), $data );

		if ( empty( $data['post'] ) || ! is_array( $data['post'] ) ) {
			wp_send_json_error( __( 'Invalid order data.', 'bracket-post-order' ) );
		}

		$term_id  = absint( $_POST['term_id'] );
		$post_ids = array_map( 'absint', $data['post'] );

		// Validate term belongs to an enabled taxonomy.
		$term = get_term( $term_id );
		if ( ! $term || is_wp_error( $term ) ) {
			wp_send_json_error( __( 'Invalid term.', 'bracket-post-order' ) );
		}

		$enabled_taxonomies = Bracket_PO_Core::get_enabled_taxonomies();
		if ( ! in_array( $term->taxonomy, $enabled_taxonomies, true ) ) {
			wp_send_json_error( __( 'Taxonomy not enabled.', 'bracket-post-order' ) );
		}

		$post_type = self::validate_post_type( get_post_type( $post_ids[0] ) );

		// The whole term in its current order: saved posts first, then the ones
		// that were never ordered, exactly as the list table shows them.
		$term_post_ids = get_posts( [
			'post_type'        => $post_type,
			'post_status'      => 'any',
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'orderby'          => 'menu_order',
			'order'            => 'ASC',
			'suppress_filters' => false,
			'tax_query'        => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Runs once per save.
				[
					'taxonomy' => $term->taxonomy,
					'field'    => 'term_id',
					'terms'    => $term_id,
				],
			],
		] );

		$existing_order = Bracket_PO_Core::get_term_order( $term_id );
		$all_ids        = array_values( array_unique( array_merge( $existing_order, $term_post_ids ) ) );
		$post_ids       = Bracket_PO_Core::merge_reordered_ids( $all_ids, $post_ids );

		update_term_meta( $term_id, '_bracket_po_order', $post_ids );

		do_action( 'bracket_po_term_post_order_updated', $term_id, $post_ids );

		wp_send_json_success();
	}

	/**
	 * Save taxonomy term order.
	 */
	public static function save_term_order() {
		check_ajax_referer( 'bracket_po_nonce', 'nonce' );

		if ( empty( $_POST['order'] ) ) {
			wp_send_json_error( __( 'No order data received.', 'bracket-post-order' ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parsed then sanitized with absint below.
		parse_str( wp_unslash( $_POST['order'] ), $data );

		if ( empty( $data['tag'] ) || ! is_array( $data['tag'] ) ) {
			wp_send_json_error( __( 'Invalid order data.', 'bracket-post-order' ) );
		}

		$term_ids = array_map( 'absint', $data['tag'] );

		// Validate that the terms belong to an enabled taxonomy.
		$first_term = get_term( $term_ids[0] );
		if ( ! $first_term || is_wp_error( $first_term ) ) {
			wp_send_json_error( __( 'Invalid term.', 'bracket-post-order' ) );
		}
		if ( ! in_array( $first_term->taxonomy, Bracket_PO_Core::get_enabled_term_order_taxonomies(), true ) ) {
			wp_send_json_error( __( 'Taxonomy not enabled.', 'bracket-post-order' ) );
		}

		$taxonomy     = $first_term->taxonomy;
		$taxonomy_obj = get_taxonomy( $taxonomy );
		if ( ! $taxonomy_obj || ! current_user_can( $taxonomy_obj->cap->manage_terms ) ) {
			wp_send_json_error( __( 'Permission denied.', 'bracket-post-order' ) );
		}

		global $wpdb;

		// Every term of the taxonomy, in the order the list table shows them.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Immediate write follows; caching would be stale.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.term_id, t.term_order FROM {$wpdb->terms} AS t INNER JOIN {$wpdb->term_taxonomy} AS tt ON t.term_id = tt.term_id WHERE tt.taxonomy = %s ORDER BY t.term_order ASC, t.name ASC",
				$taxonomy
			)
		);

		$current_orders = wp_list_pluck( $rows, 'term_order', 'term_id' );
		$all_ids        = array_keys( $current_orders );

		// Ignore IDs that don't exist or belong to another taxonomy.
		$term_ids = array_values( array_intersect( $term_ids, $all_ids ) );

		// Number the whole taxonomy, not just the visible page: new terms start
		// at 0, so those on other pages would jump above the ones just ordered.
		$changed_ids = [];
		foreach ( Bracket_PO_Core::merge_reordered_ids( $all_ids, $term_ids ) as $position => $term_id ) {
			if ( null !== $current_orders[ $term_id ] && (int) $current_orders[ $term_id ] === $position ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bulk reorder requires direct updates; clean_term_cache() called after.
			$wpdb->update(
				$wpdb->terms,
				[ 'term_order' => $position ],
				[ 'term_id' => $term_id ],
				[ '%d' ],
				[ '%d' ]
			);
			$changed_ids[] = $term_id;
		}

		if ( $changed_ids ) {
			clean_term_cache( $changed_ids, $taxonomy );
		}

		do_action( 'bracket_po_term_order_updated', $term_ids );

		wp_send_json_success();
	}

	/**
	 * Reset post order (global or per-term).
	 */
	public static function reset_order() {
		check_ajax_referer( 'bracket_po_nonce', 'nonce' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below.
		$reset_type = isset( $_POST['reset_type'] ) ? sanitize_key( $_POST['reset_type'] ) : '';
		$sort_by    = isset( $_POST['sort_by'] ) ? sanitize_key( $_POST['sort_by'] ) : 'date_desc';

		if ( $reset_type === 'term' ) {
			$term_id = isset( $_POST['term_id'] ) ? absint( $_POST['term_id'] ) : 0;
			if ( ! $term_id ) {
				wp_send_json_error( __( 'Invalid term ID.', 'bracket-post-order' ) );
			}

			$term = get_term( $term_id );
			if ( ! $term || is_wp_error( $term ) ) {
				wp_send_json_error( __( 'Invalid term.', 'bracket-post-order' ) );
			}
			if ( ! in_array( $term->taxonomy, Bracket_PO_Core::get_enabled_taxonomies(), true ) ) {
				wp_send_json_error( __( 'Taxonomy not enabled.', 'bracket-post-order' ) );
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
			$post_type = self::validate_post_type( isset( $_POST['post_type'] ) ? sanitize_key( $_POST['post_type'] ) : '' );
			if ( ! is_object_in_taxonomy( $post_type, $term->taxonomy ) ) {
				wp_send_json_error( __( 'Invalid post type.', 'bracket-post-order' ) );
			}

			delete_term_meta( $term_id, '_bracket_po_order' );

			/**
			 * Fires after per-term post order is reset.
			 *
			 * @param int $term_id The term ID.
			 */
			do_action( 'bracket_po_term_post_order_reset', $term_id );

			wp_send_json_success();
		}

		if ( $reset_type === 'global' ) {
			$post_type = isset( $_POST['post_type'] ) ? sanitize_key( $_POST['post_type'] ) : '';
			if ( empty( $post_type ) ) {
				wp_send_json_error( __( 'Invalid post type.', 'bracket-post-order' ) );
			}

			self::validate_post_type( $post_type );

			global $wpdb;

			$statuses_arr = array( 'publish', 'pending', 'draft', 'private', 'future' );
			$placeholders = implode( ', ', array_fill( 0, count( $statuses_arr ), '%s' ) );

			switch ( $sort_by ) {
				case 'date_asc':
					$order_col = 'post_date ASC';
					break;
				case 'title_asc':
					$order_col = 'post_title ASC';
					break;
				case 'title_desc':
					$order_col = 'post_title DESC';
					break;
				case 'date_desc':
				default:
					$order_col = 'post_date DESC';
					break;
			}

			$order_col = esc_sql( $order_col );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reset requires fresh data.
			$all_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ({$placeholders}) ORDER BY {$order_col}, ID ASC",
					array_merge( array( $post_type ), $statuses_arr )
				)
			);

			foreach ( $all_ids as $i => $pid ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bulk reset; cache cleared after.
				$wpdb->update(
					$wpdb->posts,
					[ 'menu_order' => $i ],
					[ 'ID' => (int) $pid ],
					[ '%d' ],
					[ '%d' ]
				);
				clean_post_cache( (int) $pid );
			}

			// Let translations follow.
			Bracket_PO_Core::refresh_post_type_order( $post_type );

			// Also clear per-term post order for taxonomies linked to this post type.
			$enabled_taxonomies   = Bracket_PO_Core::get_enabled_taxonomies();
			$post_type_taxonomies = get_object_taxonomies( $post_type );
			$taxonomies_to_clear  = array_intersect( $enabled_taxonomies, $post_type_taxonomies );

			if ( ! empty( $taxonomies_to_clear ) ) {
				foreach ( $taxonomies_to_clear as $taxonomy ) {
					$terms = get_terms( [
						'taxonomy'   => $taxonomy,
						'hide_empty' => false,
						'fields'     => 'ids',
					] );

					if ( ! is_wp_error( $terms ) ) {
						foreach ( $terms as $tid ) {
							delete_term_meta( $tid, '_bracket_po_order' );
						}
					}
				}
			}

			/**
			 * Fires after global post order is reset.
			 *
			 * @param string $post_type The post type.
			 * @param string $sort_by   The sort method used.
			 */
			do_action( 'bracket_po_global_order_reset', $post_type, $sort_by );

			wp_send_json_success();
		}

		wp_send_json_error( __( 'Invalid reset type.', 'bracket-post-order' ) );
	}
}
