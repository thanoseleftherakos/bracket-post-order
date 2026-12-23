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
		return get_option( 'bracket_po_settings', [
			'post_types'  => [],
			'taxonomies'  => [],
			'term_order'  => [],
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
	 * @param int[] $all_ids       Every ID, in the current order.
	 * @param int[] $reordered_ids The visible IDs, in their new order.
	 * @return int[]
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
	 * Initialize menu_order for all posts of a given post type.
	 *
	 * Pages are sorted alphabetically (title ASC), other post types by date DESC.
	 * Only runs if posts need initialization (all have menu_order 0).
	 *
	 * @param string $post_type Post type slug.
	 */
	public static function initialize_post_type_order( $post_type ) {
		global $wpdb;

		$statuses_arr  = array( 'publish', 'pending', 'draft', 'private', 'future' );
		$placeholders  = implode( ', ', array_fill( 0, count( $statuses_arr ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time initialization check.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ({$placeholders})",
				array_merge( array( $post_type ), $statuses_arr )
			)
		);

		if ( $total === 0 ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time initialization check.
		$max_order = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(menu_order) FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ({$placeholders})",
				array_merge( array( $post_type ), $statuses_arr )
			)
		);

		// If COUNT equals MAX+1 the menu_order is already sequential — skip.
		if ( $max_order > 0 && $total === $max_order + 1 ) {
			return;
		}

		// If MAX > 0 but not sequential, it still has some ordering — skip init.
		if ( $max_order > 0 ) {
			return;
		}

		// All posts have menu_order 0 — assign sequential values.
		$order_col = esc_sql( ( $post_type === 'page' ) ? 'post_title ASC' : 'post_date DESC' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk initialization.
		$all_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ({$placeholders}) ORDER BY {$order_col}",
				array_merge( array( $post_type ), $statuses_arr )
			)
		);

		foreach ( $all_ids as $i => $pid ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bulk initialization; cache cleared after.
			$wpdb->update(
				$wpdb->posts,
				[ 'menu_order' => $i ],
				[ 'ID' => (int) $pid ],
				[ '%d' ],
				[ '%d' ]
			);
			clean_post_cache( (int) $pid );
		}
	}

	/**
	 * Refresh menu_order for a post type if gaps or duplicates are detected.
	 *
	 * The order is sequential when there are as many distinct positions as
	 * posts and the last one is COUNT(*) - 1. If not, re-sequences.
	 *
	 * @param string $post_type Post type slug.
	 */
	public static function refresh_post_type_order( $post_type ) {
		global $wpdb;

		$statuses_arr  = array( 'publish', 'pending', 'draft', 'private', 'future' );
		$placeholders  = implode( ', ', array_fill( 0, count( $statuses_arr ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lightweight check on admin_init.
		$stats = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS total, COUNT(DISTINCT menu_order) AS positions, MAX(menu_order) AS max_order FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ({$placeholders})",
				array_merge( array( $post_type ), $statuses_arr )
			)
		);

		$total = $stats ? (int) $stats->total : 0;
		if ( $total === 0 ) {
			return;
		}

		// A gap can hide a duplicate (one post trashed, one added), so check both.
		if ( $total === (int) $stats->positions && $total === (int) $stats->max_order + 1 ) {
			return;
		}

		// Re-sequence by current menu_order, then by date/title as tiebreaker.
		// ID ASC ensures deterministic sort when menu_order and date/title tie.
		$order_col = esc_sql(
			( $post_type === 'page' )
				? 'menu_order ASC, post_title ASC, ID ASC'
				: 'menu_order ASC, post_date DESC, ID ASC'
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Refresh to fix gaps.
		$all_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ({$placeholders}) ORDER BY {$order_col}",
				array_merge( array( $post_type ), $statuses_arr )
			)
		);

		foreach ( $all_ids as $i => $pid ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bulk refresh; cache cleared after.
			$wpdb->update(
				$wpdb->posts,
				[ 'menu_order' => $i ],
				[ 'ID' => (int) $pid ],
				[ '%d' ],
				[ '%d' ]
			);
			clean_post_cache( (int) $pid );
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
