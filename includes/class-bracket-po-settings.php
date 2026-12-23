<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Bracket_PO_Settings {

	public static function init() {
		add_action( 'admin_menu', [ __CLASS__, 'add_menu_page' ] );
		add_action( 'admin_init', [ __CLASS__, 'register_settings' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_settings_assets' ] );
	}

	/**
	 * Add settings page under Settings menu.
	 */
	public static function add_menu_page() {
		add_options_page(
			__( 'Bracket Post Order', 'bracket-post-order' ),
			__( 'Bracket Post Order', 'bracket-post-order' ),
			'manage_options',
			'bracket-post-order',
			[ __CLASS__, 'render_page' ]
		);
	}

	/**
	 * Enqueue settings page CSS and JS.
	 *
	 * @param string $hook The current admin page hook.
	 */
	public static function enqueue_settings_assets( $hook ) {
		if ( $hook !== 'settings_page_bracket-post-order' ) {
			return;
		}

		wp_enqueue_style(
			'bracket-po-settings',
			BRACKET_PO_URL . 'assets/css/bracket-po-settings.css',
			[],
			BRACKET_PO_VERSION
		);

		wp_enqueue_script(
			'bracket-po-settings',
			BRACKET_PO_URL . 'assets/js/bracket-po-settings.js',
			[],
			BRACKET_PO_VERSION,
			true
		);
	}

	/**
	 * Register settings with the Settings API (for save/sanitize only).
	 */
	public static function register_settings() {
		register_setting( 'bracket_po_settings_group', 'bracket_po_settings', [
			'type'              => 'array',
			'sanitize_callback' => [ __CLASS__, 'sanitize_settings' ],
			'default'           => [
				'post_types'  => [],
				'taxonomies'  => [],
				'term_order'  => [],
			],
		] );
	}

	/**
	 * Sanitize settings input.
	 *
	 * @param array $input
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$sanitized = [
			'post_types'  => [],
			'taxonomies'  => [],
			'term_order'  => [],
		];

		if ( ! empty( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			$sanitized['post_types'] = array_map( 'sanitize_key', $input['post_types'] );
		}

		if ( ! empty( $input['taxonomies'] ) && is_array( $input['taxonomies'] ) ) {
			$sanitized['taxonomies'] = array_map( 'sanitize_key', $input['taxonomies'] );
		}

		if ( ! empty( $input['term_order'] ) && is_array( $input['term_order'] ) ) {
			$sanitized['term_order'] = array_map( 'sanitize_key', $input['term_order'] );
		}

		// Give the posts of newly enabled post types their positions.
		foreach ( array_diff( $sanitized['post_types'], Bracket_PO_Core::get_enabled_post_types() ) as $post_type ) {
			Bracket_PO_Core::refresh_post_type_order( $post_type );
		}

		return $sanitized;
	}

	/**
	 * Get post types available for ordering.
	 *
	 * @return array
	 */
	private static function get_available_post_types() {
		$post_types = get_post_types( [ 'show_ui' => true ], 'objects' );
		$excluded   = [ 'attachment', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_font_family', 'wp_font_face' ];

		return array_filter( $post_types, function( $pt ) use ( $excluded ) {
			return ! in_array( $pt->name, $excluded, true );
		} );
	}

	/**
	 * Get the taxonomies available for ordering.
	 *
	 * @return WP_Taxonomy[] Keyed by taxonomy name.
	 */
	private static function get_available_taxonomies() {
		$taxonomies = get_taxonomies( [ 'show_ui' => true ], 'objects' );
		$excluded   = [ 'post_format', 'wp_theme', 'wp_template_part_area' ];

		// Not site content: only listed when a site already orders them.
		$internal = array_diff( [ 'link_category', 'wp_pattern_category' ], Bracket_PO_Core::get_enabled_term_order_taxonomies() );

		return array_diff_key( $taxonomies, array_flip( array_merge( $excluded, $internal ) ) );
	}

	/**
	 * Render the settings page.
	 */
	public static function render_page() {
		$post_types = self::get_available_post_types();
		$taxonomies = self::get_available_taxonomies();
		?>
		<div class="wrap bracket-po-settings">
			<h1><?php esc_html_e( 'Bracket Post Order', 'bracket-post-order' ); ?></h1>
			<hr class="wp-header-end">
			<p class="bracket-po-intro"><?php esc_html_e( 'Choose what you want to put in order. Then open its list in WordPress and drag the rows: your site follows the same order.', 'bracket-post-order' ); ?></p>

			<form method="post" action="options.php" class="bracket-po-form">
				<?php
				settings_fields( 'bracket_po_settings_group' );
				self::render_unlisted_settings( array_keys( $post_types ), array_keys( $taxonomies ) );
				?>
				<div class="bracket-po-columns">
					<?php
					self::render_post_types( $post_types );
					self::render_taxonomies( $taxonomies, $post_types );
					?>
				</div>
				<div class="bracket-po-save-bar">
					<?php submit_button( __( 'Save Changes', 'bracket-post-order' ), 'primary', 'submit', false ); ?>
					<span class="bracket-po-unsaved"><?php esc_html_e( 'You have unsaved changes.', 'bracket-post-order' ); ?></span>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Keep the saved settings the page can't show, for example those of a post
	 * type whose plugin is deactivated for a while.
	 *
	 * @param string[] $post_types Listed post types.
	 * @param string[] $taxonomies Listed taxonomies.
	 */
	private static function render_unlisted_settings( $post_types, $taxonomies ) {
		$unlisted = [
			'post_types' => array_diff( Bracket_PO_Core::get_enabled_post_types(), $post_types ),
			'taxonomies' => array_diff( Bracket_PO_Core::get_enabled_taxonomies(), $taxonomies ),
			'term_order' => array_diff( Bracket_PO_Core::get_enabled_term_order_taxonomies(), $taxonomies ),
		];

		foreach ( $unlisted as $setting => $slugs ) {
			foreach ( $slugs as $slug ) {
				printf(
					'<input type="hidden" name="%s" value="%s">',
					esc_attr( "bracket_po_settings[{$setting}][]" ),
					esc_attr( $slug )
				);
			}
		}
	}

	/**
	 * Render the post types panel.
	 *
	 * @param WP_Post_Type[] $post_types Available post types.
	 */
	private static function render_post_types( $post_types ) {
		$enabled = Bracket_PO_Core::get_enabled_post_types();
		?>
		<section class="bracket-po-panel">
			<header class="bracket-po-panel__header">
				<h2><?php esc_html_e( 'Post types', 'bracket-post-order' ); ?></h2>
				<p><?php esc_html_e( 'One order for all the posts of a type.', 'bracket-post-order' ); ?></p>
			</header>
			<table class="bracket-po-table bracket-po-table--post-types">
				<thead class="screen-reader-text">
					<tr>
						<th scope="col"><?php esc_html_e( 'Post type', 'bracket-post-order' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Reorder', 'bracket-post-order' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $post_types as $post_type ) : ?>
						<?php $is_enabled = in_array( $post_type->name, $enabled, true ); ?>
						<tr>
							<th scope="row">
								<?php self::render_name( $post_type->label, $post_type->name ); ?>
								<?php if ( $is_enabled ) : ?>
									<a class="bracket-po-open" href="<?php echo esc_url( admin_url( 'post' === $post_type->name ? 'edit.php' : 'edit.php?post_type=' . $post_type->name ) ); ?>"><?php esc_html_e( 'Open list', 'bracket-post-order' ); ?></a>
								<?php endif; ?>
							</th>
							<td class="bracket-po-option">
								<?php
								/* translators: %s: post type label */
								self::render_switch( 'post_types', $post_type->name, $is_enabled, sprintf( __( 'Reorder %s', 'bracket-post-order' ), $post_type->label ) );
								?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</section>
		<?php
	}

	/**
	 * Render the taxonomies panel.
	 *
	 * @param WP_Taxonomy[]  $taxonomies Available taxonomies.
	 * @param WP_Post_Type[] $post_types Available post types.
	 */
	private static function render_taxonomies( $taxonomies, $post_types ) {
		$enabled_post_types = Bracket_PO_Core::get_enabled_post_types();
		$enabled_per_term   = Bracket_PO_Core::get_enabled_taxonomies();
		$enabled_terms      = Bracket_PO_Core::get_enabled_term_order_taxonomies();
		?>
		<section class="bracket-po-panel">
			<header class="bracket-po-panel__header bracket-po-panel__header--example">
				<div>
					<h2><?php esc_html_e( 'A separate post order in every category', 'bracket-post-order' ); ?></h2>
					<p><?php esc_html_e( 'The same posts can follow a different order in each category, tag or other term. Turn it on here, then open the list of terms and choose “Reorder posts” under any of them.', 'bracket-post-order' ); ?></p>
				</div>
				<?php self::render_per_term_example(); ?>
			</header>
			<table class="bracket-po-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Taxonomy', 'bracket-post-order' ); ?></th>
						<th scope="col" class="bracket-po-option"><?php esc_html_e( 'Separate post order in each term', 'bracket-post-order' ); ?></th>
						<th scope="col" class="bracket-po-option"><?php esc_html_e( 'Order of the terms themselves', 'bracket-post-order' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php
					foreach ( $taxonomies as $taxonomy ) :
						$used_by          = array_intersect_key( $post_types, array_flip( $taxonomy->object_type ) );
						$used_by_labels   = implode( ', ', wp_list_pluck( $used_by, 'label' ) );
						$is_available     = (bool) array_intersect( array_keys( $used_by ), $enabled_post_types );
						$is_terms_enabled = in_array( $taxonomy->name, $enabled_terms, true );
						$is_per_term      = in_array( $taxonomy->name, $enabled_per_term, true );
						?>
						<tr>
							<th scope="row">
								<?php self::render_name( $taxonomy->label, $taxonomy->name ); ?>
								<br>
								<?php if ( $used_by ) : ?>
									<span class="bracket-po-used-by">
										<?php
										/* translators: %s: comma-separated post type labels */
										echo esc_html( sprintf( __( 'Used by %s', 'bracket-post-order' ), $used_by_labels ) );
										?>
									</span>
								<?php endif; ?>
								<?php if ( $is_terms_enabled || ( $is_per_term && $is_available ) ) : ?>
									<a class="bracket-po-open" href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=' . $taxonomy->name . ( $used_by && ! isset( $used_by['post'] ) ? '&post_type=' . key( $used_by ) : '' ) ) ); ?>"><?php esc_html_e( 'Open terms', 'bracket-post-order' ); ?></a>
								<?php endif; ?>
							</th>
							<?php if ( $used_by ) : ?>
								<td class="bracket-po-option<?php echo $is_available ? '' : ' is-unavailable'; ?>" data-post-types="<?php echo esc_attr( implode( ',', array_keys( $used_by ) ) ); ?>">
									<?php
									/* translators: %s: taxonomy label */
									self::render_switch( 'taxonomies', $taxonomy->name, $is_per_term, sprintf( __( '%s: separate post order in each term', 'bracket-post-order' ), $taxonomy->label ) );
									?>
									<span class="bracket-po-requirement">
										<?php
										/* translators: %s: post type labels, any of which is enough */
										echo esc_html( sprintf( __( 'Turn on %s first', 'bracket-post-order' ), implode( ' / ', wp_list_pluck( $used_by, 'label' ) ) ) );
										?>
									</span>
								</td>
							<?php else : ?>
								<td class="bracket-po-option"></td>
							<?php endif; ?>
							<td class="bracket-po-option">
								<?php
								/* translators: %s: taxonomy label */
								self::render_switch( 'term_order', $taxonomy->name, $is_terms_enabled, sprintf( __( '%s: order of the terms themselves', 'bracket-post-order' ), $taxonomy->label ) );
								?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</section>
		<?php
	}

	/**
	 * Render an example of the same posts in a different order in two categories.
	 */
	private static function render_per_term_example() {
		$hat   = __( 'Hat', 'bracket-post-order' );
		$bag   = __( 'Bag', 'bracket-post-order' );
		$shoes = __( 'Shoes', 'bracket-post-order' );

		$examples = [
			__( 'Summer', 'bracket-post-order' )       => [ $hat, $bag, $shoes ],
			__( 'Best sellers', 'bracket-post-order' ) => [ $shoes, $hat, $bag ],
		];
		?>
		<div class="bracket-po-example" aria-hidden="true">
			<?php foreach ( $examples as $term => $posts ) : ?>
				<div>
					<strong><?php echo esc_html( $term ); ?></strong>
					<?php foreach ( $posts as $post ) : ?>
						<span<?php echo $post === $shoes ? ' class="is-moved"' : ''; ?>><?php echo esc_html( $post ); ?></span>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Render a label with its slug, which tells apart items with the same label.
	 *
	 * @param string $label Label.
	 * @param string $slug  Slug.
	 */
	private static function render_name( $label, $slug ) {
		printf(
			'<span class="bracket-po-name">%s</span> <span class="bracket-po-slug">%s</span>',
			esc_html( $label ),
			esc_html( $slug )
		);
	}

	/**
	 * Render an on/off switch.
	 *
	 * @param string $setting    Setting key: post_types, taxonomies or term_order.
	 * @param string $slug       Post type or taxonomy slug.
	 * @param bool   $is_enabled Whether it's on.
	 * @param string $label      Accessible label.
	 */
	private static function render_switch( $setting, $slug, $is_enabled, $label ) {
		printf(
			'<span class="bracket-po-switch"><input type="checkbox" role="switch" name="%s" value="%s" aria-label="%s"%s><span class="bracket-po-switch__track"></span></span>',
			esc_attr( "bracket_po_settings[{$setting}][]" ),
			esc_attr( $slug ),
			esc_attr( $label ),
			checked( $is_enabled, true, false )
		);
	}
}
