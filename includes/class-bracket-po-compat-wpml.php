<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WPML compatibility for Bracket Post Order.
 *
 * Maps term IDs and filters post IDs to the current language
 * so per-term ordering works correctly in multilingual sites.
 */
class Bracket_PO_Compat_WPML {

	public static function init() {
		add_filter( 'bracket_po_get_term_post_order', [ __CLASS__, 'filter_term_post_order' ], 10, 2 );
		add_filter( 'bracket_po_global_post_order', [ __CLASS__, 'sync_global_order' ], 10, 3 );
	}

	/**
	 * Give every language the same global order.
	 *
	 * Translations are placed next to each other, so each language shows them in
	 * the same order. Follows WPML's own "Synchronize page order for
	 * translations" setting, which WPML only applies when a post is saved.
	 *
	 * @param int[]  $post_ids      Every post ID of the type, in order.
	 * @param string $post_type     The post type.
	 * @param int[]  $reordered_ids Posts the user just reordered, if any.
	 * @return int[]
	 */
	public static function sync_global_order( $post_ids, $post_type, $reordered_ids ) {
		if ( ! $post_ids || ! apply_filters( 'wpml_setting', false, 'sync_page_ordering' ) ) {
			return $post_ids;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The WPML API only reads one post at a time.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT element_id, trid, language_code FROM {$wpdb->prefix}icl_translations WHERE element_type = %s AND element_id IS NOT NULL",
				'post_' . $post_type
			)
		);

		$translation_groups = wp_list_pluck( $rows, 'trid', 'element_id' );
		$languages          = wp_list_pluck( $rows, 'language_code', 'element_id' );
		$leading_language   = self::get_leading_language( $languages, $reordered_ids );

		$groups         = [];
		$leading_groups = [];
		foreach ( $post_ids as $post_id ) {
			// A post WPML doesn't know is a group of its own.
			$group              = isset( $translation_groups[ $post_id ] ) ? 'trid-' . $translation_groups[ $post_id ] : 'post-' . $post_id;
			$groups[ $group ][] = $post_id;

			if ( isset( $languages[ $post_id ] ) && $languages[ $post_id ] === $leading_language ) {
				$leading_groups[] = $group;
			}
		}

		// Posts with no translation in the leading language keep their place.
		$synced_ids = [];
		foreach ( Bracket_PO_Core::merge_reordered_ids( array_keys( $groups ), $leading_groups ) as $group ) {
			$synced_ids[] = $groups[ $group ];
		}

		return array_merge( ...$synced_ids );
	}

	/**
	 * Get the language whose order the others follow.
	 *
	 * The one the user just reordered, or the default when nobody did.
	 *
	 * @param string[] $languages     Language codes, keyed by post ID.
	 * @param int[]    $reordered_ids Posts the user just reordered, if any.
	 * @return string
	 */
	private static function get_leading_language( $languages, $reordered_ids ) {
		$default   = apply_filters( 'wpml_default_language', null );
		$reordered = array_unique( array_intersect_key( $languages, array_flip( $reordered_ids ) ) );

		// With "All languages" selected the list mixes them: use the default.
		if ( $reordered ) {
			return in_array( $default, $reordered, true ) ? $default : reset( $reordered );
		}

		// A reset sorts the language on screen.
		$current = wp_doing_ajax() ? apply_filters( 'wpml_current_language', null ) : null;

		return in_array( $current, $languages, true ) ? $current : $default;
	}

	/**
	 * Filter per-term post order for WPML compatibility.
	 *
	 * Maps the term ID to the default language term to retrieve the saved order,
	 * then filters post IDs to only include those in the current language.
	 *
	 * @param array $ordered_ids Array of post IDs in order.
	 * @param int   $term_id     The term ID.
	 * @return array Filtered array of post IDs.
	 */
	public static function filter_term_post_order( $ordered_ids, $term_id ) {
		if ( ! function_exists( 'wpml_object_id_filter' ) ) {
			return $ordered_ids;
		}

		$current_language = apply_filters( 'wpml_current_language', null );
		$default_language = apply_filters( 'wpml_default_language', null );

		// If we're on the default language, just filter post IDs.
		if ( $current_language === $default_language ) {
			return self::filter_posts_by_language( $ordered_ids, $current_language );
		}

		// Map term to default language to get the canonical saved order.
		$term_obj = get_term( $term_id );
		$term_taxonomy = $term_obj && ! is_wp_error( $term_obj ) ? $term_obj->taxonomy : 'category';
		$default_term_id = apply_filters( 'wpml_object_id', $term_id, $term_taxonomy, true, $default_language );

		if ( $default_term_id && $default_term_id !== $term_id ) {
			// Get order from the default language term.
			$default_order = Bracket_PO_Core::get_term_order( $default_term_id );
			if ( ! empty( $default_order ) && empty( $ordered_ids ) ) {
				$ordered_ids = $default_order;
			}
		}

		// Map post IDs to current language equivalents.
		$mapped_ids = [];
		foreach ( $ordered_ids as $post_id ) {
			$post_type = get_post_type( $post_id );
			if ( ! $post_type ) {
				continue;
			}
			$translated_id = apply_filters( 'wpml_object_id', $post_id, $post_type, false, $current_language );
			if ( $translated_id ) {
				$mapped_ids[] = (int) $translated_id;
			}
		}

		return $mapped_ids;
	}

	/**
	 * Filter post IDs to only include those in the specified language.
	 *
	 * @param array  $post_ids Array of post IDs.
	 * @param string $language Language code.
	 * @return array Filtered post IDs.
	 */
	private static function filter_posts_by_language( $post_ids, $language ) {
		if ( empty( $post_ids ) || ! $language ) {
			return $post_ids;
		}

		$filtered = [];
		foreach ( $post_ids as $post_id ) {
			$post_language = apply_filters( 'wpml_post_language_details', null, $post_id );
			if ( is_array( $post_language ) && isset( $post_language['language_code'] ) && $post_language['language_code'] === $language ) {
				$filtered[] = $post_id;
			}
		}

		return $filtered;
	}
}
