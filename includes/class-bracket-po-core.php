<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Bracket_PO_Core {

	/**
	 * Get plugin settings.
	 *
	 * @return array
	 */
	public static function get_settings() {
		return wp_parse_args( get_option( 'bracket_po_settings', [] ), [
			'post_types' => [],
			'taxonomies' => [],
			'term_order' => [],
		] );
	}

	/**
	 * Get enabled post type slugs.
	 *
	 * @return array
	 */
	public static function get_enabled_post_types() {
		$settings = self::get_settings();
		return ! empty( $settings['post_types'] ) ? (array) $settings['post_types'] : [];
	}

	/**
	 * Get enabled taxonomies for per-term post ordering.
	 *
	 * @return array
	 */
	public static function get_enabled_taxonomies() {
		$settings = self::get_settings();
		return ! empty( $settings['taxonomies'] ) ? (array) $settings['taxonomies'] : [];
	}

	/**
	 * Get enabled taxonomies for term reordering.
	 *
	 * @return array
	 */
	public static function get_enabled_term_order_taxonomies() {
		$settings = self::get_settings();
		return ! empty( $settings['term_order'] ) ? (array) $settings['term_order'] : [];
	}

	/**
	 * Whether the current user may change the order of a post type.
	 *
	 * Reordering changes every author's posts, so it needs the capability to
	 * edit other people's posts of that type.
	 *
	 * @param string $post_type Post type slug.
	 * @return bool
	 */
	public static function current_user_can_reorder( $post_type ) {
		$post_type_obj = get_post_type_object( $post_type );
		return $post_type_obj && current_user_can( $post_type_obj->cap->edit_others_posts );
	}

	/**
	 * Put reordered items back into the full list they were taken from.
	 *
	 * The list tables only send the rows on screen (one page, a search...).
	 * Those rows swap places among themselves; everything else stays put.
	 *
	 * @param array $all_ids       Every ID, in the current order.
	 * @param array $reordered_ids The visible IDs, in their new order.
	 * @return array
	 */
	public static function merge_reordered_ids( $all_ids, $reordered_ids ) {
		$reordered_ids = array_values( array_unique( $reordered_ids ) );
		$is_reordered  = array_flip( $reordered_ids );
		$missing       = array_diff( $reordered_ids, $all_ids );
		$merged        = [];
		$next          = 0;

		foreach ( array_merge( $all_ids, $missing ) as $id ) {
			$merged[] = isset( $is_reordered[ $id ] ) ? $reordered_ids[ $next++ ] : $id;
		}

		return $merged;
	}

	/**
	 * Get saved per-term post order.
	 *
	 * @param int $term_id
	 * @return array Array of post IDs in order.
	 */
	public static function get_term_order( $term_id ) {
		$order = get_term_meta( $term_id, '_bracket_po_order', true );
		if ( ! is_array( $order ) || empty( $order ) ) {
			return [];
		}
		return array_map( 'absint', $order );
	}

	/**
	 * Refresh menu_order for a post type, so positions are unique and have no gaps.
	 *
	 * Posts that were never ordered are sorted by title (pages) or newest first.
	 * Only writes the posts whose position changes.
	 *
	 * @param string $post_type     Post type slug.
	 * @param int[]  $reordered_ids Posts the user just reordered, if any.
	 */
	public static function refresh_post_type_order( $post_type, $reordered_ids = [] ) {
		global $wpdb;

		$statuses_arr  = array( 'publish', 'pending', 'draft', 'private', 'future' );
		$placeholders  = implode( ', ', array_fill( 0, count( $statuses_arr ), '%s' ) );

		// Sort by current menu_order, then by date/title as tiebreaker.
		// ID ASC ensures deterministic sort when menu_order and date/title tie.
		$order_col = esc_sql(
			( $post_type === 'page' )
				? 'menu_order ASC, post_title ASC, ID ASC'
				: 'menu_order ASC, post_date DESC, ID ASC'
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only runs after a post or the order changed.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, menu_order FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ({$placeholders}) ORDER BY {$order_col}",
				array_merge( array( $post_type ), $statuses_arr )
			)
		);

		$current_orders = array_map( 'intval', wp_list_pluck( $rows, 'menu_order', 'ID' ) );

		/**
		 * Filter the global order of a post type before it's saved.
		 *
		 * @param int[]  $post_ids      Every post ID of the type, in order.
		 * @param string $post_type     The post type.
		 * @param int[]  $reordered_ids Posts the user just reordered, if any.
		 */
		$post_ids = apply_filters( 'bracket_po_global_post_order', array_keys( $current_orders ), $post_type, $reordered_ids );

		foreach ( array_values( $post_ids ) as $position => $post_id ) {
			if ( isset( $current_orders[ $post_id ] ) && $current_orders[ $post_id ] === $position ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bulk refresh; cache cleared after.
			$wpdb->update(
				$wpdb->posts,
				[ 'menu_order' => $position ],
				[ 'ID' => (int) $post_id ],
				[ '%d' ],
				[ '%d' ]
			);
			clean_post_cache( (int) $post_id );
		}
	}

	/**
	 * Check if a taxonomy filter is active on the current admin screen.
	 *
	 * @return array|false [ 'taxonomy' => slug, 'term_id' => int, 'term_name' => string ] or false.
	 */
	public static function is_taxonomy_filter_active() {
		foreach ( self::get_enabled_taxonomies() as $taxonomy ) {
			$term = self::get_filtered_term( $taxonomy );
			if ( $term ) {
				return [
					'taxonomy'  => $taxonomy,
					'term_id'   => $term->term_id,
					'term_name' => $term->name,
				];
			}
		}

		return false;
	}

	/**
	 * Get the term the admin list is filtered by, for one taxonomy.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @return WP_Term|false
	 */
	private static function get_filtered_term( $taxonomy ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reading admin list table filter, no form submission.

		// The core categories dropdown filters by ID, with its own parameter.
		if ( 'category' === $taxonomy && ! empty( $_GET['cat'] ) && is_scalar( $_GET['cat'] ) ) {
			$term = get_term( absint( $_GET['cat'] ), $taxonomy );
			return $term instanceof WP_Term ? $term : false;
		}

		// The parameter is the query var, which can differ from the taxonomy
		// name: "category_name" for categories, "tag" for tags.
		$tax_obj = get_taxonomy( $taxonomy );
		$param   = $tax_obj && $tax_obj->query_var ? $tax_obj->query_var : $taxonomy;

		if ( empty( $_GET[ $param ] ) || ! is_string( $_GET[ $param ] ) ) {
			return false;
		}

		$slug = sanitize_text_field( wp_unslash( $_GET[ $param ] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return get_term_by( 'slug', $slug, $taxonomy );
	}

}
