=== Bracket Post Order ===
Contributors: bracket
Tags: post order, custom order, drag and drop, taxonomy order, reorder
Requires at least: 6.2
Tested up to: 7.2
Stable tag: 1.5.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Drag-and-drop ordering for posts, pages, custom post types, and taxonomy terms — with per-category post ordering.

== Description ==

**Bracket Post Order** gives you complete control over how your content is sorted — directly from the native WordPress admin screens you already use. No new interfaces to learn, no separate reorder pages. Just drag and drop.

A key feature is **per-term post ordering**: the ability to define a different post order for each individual category, tag, or custom taxonomy term. Show your products in one order on "Summer Collection" and a completely different order on "Best Sellers" — each term maintains its own independent sort.

= Three Types of Ordering =

**1. Global Post Ordering**
Drag-and-drop to reorder posts, pages, and custom post types on the standard admin list table. The new order is saved to `menu_order` and automatically applied on the front end.

**2. Per-Term Post Ordering**
Filter your admin list by a category or taxonomy term, and the interface switches to per-term mode. Drag posts into the order you want for *that specific term*. Assign the same post to multiple categories — each one keeps its own sort. New posts added to a term appear after the ordered ones (newest first) until you drag them into place.

**3. Taxonomy Term Ordering**
Reorder categories, tags, and custom taxonomy terms themselves via drag-and-drop on the native `edit-tags.php` screen. The new term order is applied to `get_terms()` queries and navigation menus on the front end.

= Key Features =

* **Reset Order** — Reset post order by date or title with one click. Most requested feature across all ordering plugins.
* **Undo** — "Order saved. [Undo]" link appears for 8 seconds after every reorder. Click to revert instantly.
* **Mobile/Touch Support** — Full touch drag-and-drop on phones and tablets via jQuery UI Touch Punch.
* **Keyboard Accessibility** — Tab to a row, Enter to activate, Arrow keys to move, Enter to save, Escape to cancel. WCAG compliant.
* **WPML & Polylang Support** — Per-term ordering works correctly across languages. With WPML, the global order is shared by all translations.
* **Admin Bar Indicator** — Shows current ordering mode (Global or Per-Term) in the admin bar.
* **Settings Link** — Quick access from the Plugins page.

= How It Works =

1. Go to **Settings > Bracket Post Order**
2. Toggle on the post types you want to reorder
3. Toggle on taxonomies for per-term post ordering
4. Toggle on taxonomies for term reordering
5. Visit your admin list pages and start dragging

Changes save automatically via AJAX — no page refresh needed.

= Built for WordPress, Not Against It =

* Works directly inside native admin list tables (`edit.php` and `edit-tags.php`)
* Uses standard `menu_order` for global ordering — compatible with any theme
* Uses `term_order` for taxonomy terms — the same column WordPress defines
* Per-term order stored as term meta — clean, portable, conflict-free
* Front-end queries are modified transparently via `pre_get_posts` and `posts_clauses`
* Explicit `orderby` parameters (date, title, etc.) are never overridden

= Works With =

* Any public custom post type (portfolios, team members, testimonials, events, FAQs, services)
* WooCommerce products and product categories
* Any registered taxonomy with a UI
* Page builders that use standard `WP_Query` (Elementor, Divi, Beaver Builder)
* Themes that follow WordPress template hierarchy
* WPML and Polylang multilingual plugins

= For Developers =

Bracket Post Order provides hooks so you can extend or control its behavior:

`// Filter: skip per-term ordering for a specific query
add_filter( 'bracket_po_apply_term_post_order', function( $apply, $term_id, $query ) {
    // Return false to skip
    return $apply;
}, 10, 3 );`

`// Filter: modify the retrieved term post order
add_filter( 'bracket_po_get_term_post_order', function( $ordered_ids, $term_id ) {
    return $ordered_ids;
}, 10, 2 );`

`// Filter: modify the global order of a post type before it is saved
add_filter( 'bracket_po_global_post_order', function( $post_ids, $post_type, $reordered_ids ) {
    return $post_ids;
}, 10, 3 );`

`// Actions: fired after order is saved via drag-and-drop
do_action( 'bracket_po_global_order_updated', $post_ids );
do_action( 'bracket_po_term_post_order_updated', $term_id, $post_ids );
do_action( 'bracket_po_term_order_updated', $term_ids );`

`// Actions: fired after order is reset
do_action( 'bracket_po_global_order_reset', $post_type, $sort_by );
do_action( 'bracket_po_term_post_order_reset', $term_id );`

To apply per-term order in custom queries, set `orderby` to `menu_order` and include a `tax_query` with a single term:

`$query = new WP_Query( [
    'post_type' => 'product',
    'orderby'   => 'menu_order',
    'order'     => 'ASC',
    'tax_query' => [ [
        'taxonomy' => 'product-category',
        'field'    => 'term_id',
        'terms'    => 42,
    ] ],
] );`

The plugin will automatically apply the saved per-term order via `FIELD()` SQL — ordered posts appear first, new/unordered posts appear last (sorted by date, newest on top).

== Installation ==

= Automatic Installation =

1. In your WordPress admin, go to **Plugins > Add New**
2. Search for "Bracket Post Order"
3. Click **Install Now**, then **Activate**
4. Go to **Settings > Bracket Post Order** to configure

= Manual Installation =

1. Download the plugin ZIP file
2. Upload the `bracket-post-order` folder to `/wp-content/plugins/`
3. Activate the plugin through the **Plugins** menu
4. Go to **Settings > Bracket Post Order** to configure

= Configuration =

1. Navigate to **Settings > Bracket Post Order**
2. Under **Post types**, turn on each post type you want to reorder
3. Under **A separate post order in every category**, turn on **Separate post order in each term** for the taxonomies you want
4. Turn on **Order of the terms themselves** to reorder the terms
5. Click **Save Changes**

That's it. Visit any enabled post type list and start dragging rows.

== Frequently Asked Questions ==

= Does this work with custom post types? =

Yes. Any post type with `show_ui => true` appears in the settings. This includes WooCommerce products, portfolio items, team members, testimonials, events, and any custom post type registered by your theme or plugins.

= How does per-term ordering work? =

Open the list of categories (or any other taxonomy) and choose **Reorder posts** under a term, or filter the post list by that term. The plugin switches to per-term mode. An info notice appears confirming the mode. Drag posts into the order you want — that order is saved exclusively for that term.

The same post can belong to multiple terms, and each term maintains its own independent order.

= Does the custom order appear on the front end? =

Yes. The plugin hooks into `pre_get_posts` and `posts_clauses` to automatically apply the saved order to front-end queries. For global ordering, it sets `orderby => menu_order`. For per-term ordering, it modifies the SQL `ORDER BY` clause using `FIELD()` so your saved order is respected while keeping pagination and other query parameters intact.

= What if I set an explicit orderby in my query? =

The plugin never overrides explicit `orderby` parameters other than `menu_order`. If your query uses `orderby => date`, `title`, `meta_value`, or anything else, the plugin leaves it alone. This is by design — your code always takes priority.

= Does it work with WooCommerce? =

Yes. Enable the "Products" post type and relevant product taxonomies in the settings. The plugin works with WooCommerce product categories and tags for both global and per-term ordering.

= Who can reorder posts? =

Users who can edit other people's posts of that type: Editors and Administrators by default, and Shop Managers for WooCommerce products. Reordering terms needs the capability to manage that taxonomy.

= Can I reorder taxonomy terms (categories, tags)? =

Yes. Enable term ordering for any taxonomy in the settings. Then go to that taxonomy's admin page (e.g., Posts > Categories) and drag terms into your preferred order. The new order is applied to `get_terms()` queries on the front end.

= How do I reset the order? =

Click the "Reset Order" button above the post list table. Choose a sort method (Date newest/oldest, Title A-Z/Z-A) and confirm. For per-term mode, resetting removes the custom order for that term.

= Does it work on mobile/tablet? =

Yes. Version 1.1.0 includes full touch support. Drag-and-drop works on phones and tablets with properly sized touch targets.

= Is it accessible via keyboard? =

Yes. Tab to any row, press Enter or Space to activate reorder mode, use Arrow Up/Down to move the row, Enter to save, or Escape to cancel. Screen reader announcements are provided via ARIA live regions.

= Does it work with WPML or Polylang? =

Yes. The plugin automatically detects WPML and Polylang and maps per-term ordering to work correctly across languages.

With WPML, the global order is also shared: reorder posts in one language and their translations follow. This uses WPML's own setting, **WPML > Settings > Posts and pages synchronization > Synchronize page order for translations**, which is on by default. Turn it off to order each language separately.

= Does clicking a column header disable drag-and-drop? =

Yes. When you click a column header to sort by title, date, etc., the plugin detects the `orderby` URL parameter and disables drag-and-drop. Removing the sort (clicking the post type menu link again) re-enables it.

= Does it affect search results? =

No. The plugin only applies its ordering to queries for enabled post types that don't have an explicit `orderby` set. WordPress search queries use relevance-based sorting, which the plugin does not interfere with.

= Is it compatible with page builders? =

Yes. Elementor, Divi, Beaver Builder, and other page builders that use standard `WP_Query` will respect the custom order. If the builder lets you set `orderby` to `menu_order`, the per-term ordering also works automatically.

= What happens when I add a new post to a category that has a custom order? =

New posts that aren't part of the saved per-term order automatically appear last (sorted by date, newest on top). You can then go to the admin, filter by that term, and drag the new post into position.

= Is it compatible with Simple Custom Post Order (SCPO)? =

The plugin detects SCPO and displays an admin notice recommending deactivation. If both are active, Bracket Post Order dequeues SCPO's scripts on pages where it is active to prevent conflicts. For best results, deactivate SCPO before using this plugin.

= Does it support multisite? =

Yes. The plugin works on individual sites within a multisite network. Each site maintains its own settings and post order.

== Screenshots ==

1. Settings page — choose the post types and taxonomies to reorder
2. Global ordering — drag-and-drop rows on the standard post list table
3. Per-term ordering — filter by a category, then drag posts into a term-specific order
4. Term ordering — drag-and-drop taxonomy terms on the edit-tags screen
5. Reset order — sort dropdown and reset button above the post list
6. Undo — "Order saved. Undo" notice after every reorder

== Changelog ==

= 1.5.0 =
* New: "Reorder posts" link under every category, tag or other term. It opens the posts of that term, ready to drag into their own order
* New: Simpler settings page. Each taxonomy is listed once, with both of its options side by side, links to the lists you can reorder, and a save button that is always in reach
* Fixed: A drag is no longer lost when you leave the page right after it
* Fixed: Saving the settings while another plugin is deactivated no longer forgets the settings of its post types and taxonomies
* Fixed: Rows can be reordered with the keyboard after Quick Edit, and right after adding a term
* Fixed: Screen readers read the post and term lists as tables again
* Fixed: Uninstalling on multisite cleans up every site
* Updated: Translation template

= 1.4.0 =
* New: With WPML, reordering or resetting posts in one language gives their translations the same global order. Follows WPML's "Synchronize page order for translations" setting; turn it off to order each language separately
* New: A new translation takes the position of its original instead of appearing first
* Developer: New `bracket_po_global_post_order` filter

= 1.3.0 =
* Security: Saving or resetting the post order now requires the capability to edit other people's posts of that type. Contributors and Authors could change the order of the whole site
* Fixed: Filtering the post list by a built-in category or tag now switches to per-term ordering. It stayed in global mode, so dragging changed the global order instead
* Fixed: The same for custom taxonomies whose query var differs from their name
* Fixed: Reordering posts within a term on page 2 or later no longer moves that page above the first one
* Fixed: Reordering terms on one page no longer moves the terms of other pages above it
* Fixed: Reordering newly added terms was reported as saved but changed nothing
* Fixed: Terms can be sorted by the Name column again, and dragging is disabled while the term list is sorted by a column
* Fixed: Duplicate positions left behind after trashing one post and adding another are now repaired
* Fixed: Front-end searches limited to one post type are sorted by relevance again
* Fixed: Typing a space or Enter in Quick Edit no longer triggers the keyboard reorder mode
* Fixed: Undo after several quick drags reverts all of them, not just the last one
* Improved: Terms that were never ordered are sorted by name
* Improved: The save notice shows below the page header, and the admin bar indicator only shows to users who can open the settings

= 1.2.7 =
* Fixed: An explicit visitor-chosen sort (e.g. WooCommerce's ?orderby= catalog sorting) is no longer overridden by the curated order on frontend taxonomy archives

= 1.2.6 =
* Fixed: Column widths no longer break during drag-and-drop when columns are hidden via Screen Options (e.g., Yoast SEO columns)
* Fixed: Hidden table cells now retain display:none when the dragged row leaves the table context
* Fixed: Header width locking now skips hidden columns to prevent table-layout:fixed miscalculations

= 1.2.5 =
* Fixed: Uninstall now removes the bracket_po_db_version option to prevent schema migration being skipped on reinstall
* Fixed: Deleted or trashed posts are now cleaned from per-term order meta, preventing stale data accumulation
* Fixed: Global order save now validates that posts belong to an enabled post type
* Fixed: Term order save now validates that terms belong to an enabled taxonomy
* Fixed: Term order reset now validates the term's taxonomy is enabled before deleting order data
* Fixed: Strict comparison for term order deduplication zero-check
* Fixed: WPML compatibility no longer passes false to translation filter for deleted posts
* Improved: OR tax_query relation check now short-circuits before unnecessary term resolution

= 1.2.4 =
* Fixed: Fatal SQL error when term_order column is missing from wp_terms — now gracefully falls back
* Fixed: Global reset now also clears per-term ordering data to prevent stale order arrays
* Fixed: Per-term save no longer discards posts on other pages when list is paginated
* Fixed: SCPO conflict detection now dequeues the correct script handle (scporderjs)
* Fixed: sanitize_text_field before parse_str could corrupt serialized order data on some servers
* Fixed: Duplicate menu_order values now resolved to unique sequential values during save
* Fixed: New posts added to an ordered term now appear last (after ordered posts) instead of first
* Fixed: Refresh order no longer runs during AJAX requests, preventing mid-drag corruption
* Fixed: Autosaves and revisions no longer trigger unnecessary menu_order re-sequencing
* Fixed: Re-sequence sort is now deterministic with ID-based tiebreaker
* Fixed: WPML per-term ordering now uses actual taxonomy instead of hardcoded 'category'
* Fixed: PHP usort stable tiebreaker for term_order on PHP < 8.0
* Fixed: Keyboard Escape handler maintains focus after cancel
* Improved: term_order column auto-created on admin_init if missing (handles FTP installs)
* Improved: Admin notice shown if ALTER TABLE fails during activation
* Improved: REST API queries are no longer affected by the plugin's ordering hooks
* Improved: Per-term save validates that term belongs to an enabled taxonomy

= 1.2.3 =
* Fixed: New posts added to a term with per-term ordering now appear first instead of last

= 1.1.0 =
* New: Settings link on the Plugins page for quick access
* New: Admin bar indicator showing current ordering mode (Global or Per-Term)
* New: Order position "#" column on admin post list tables
* New: Reset Order button with sort options (Date DESC/ASC, Title A-Z/Z-A) for both global and per-term modes
* New: Undo last reorder — "Order saved. [Undo]" link with 8-second timeout
* New: Green highlight animation on rows after save
* New: Drag handle (vertical dots) visible on row hover
* New: Enhanced sortable placeholder and helper styles
* New: 800ms debounce on AJAX saves to prevent rapid drag spam
* New: Mobile/touch drag-and-drop support via jQuery UI Touch Punch
* New: Touch-friendly CSS — 48px min-height targets on coarse pointer devices
* New: Full keyboard accessibility — Enter/Space to activate, Arrow keys to move, Enter to save, Escape to cancel
* New: ARIA live region for screen reader announcements (WCAG compliance)
* New: WPML compatibility — per-term ordering works across languages
* New: Polylang compatibility — per-term ordering works across languages
* Performance: Optimized admin_init refresh — only recalculates menu_order when posts actually change (transient-based staleness detection)
* Improved: Sortable helper has larger shadow and subtle scale
* Improved: Focus ring styles for keyboard navigation
* Updated: uninstall.php cleans up transients
* Developer: New `bracket_po_global_order_reset` action
* Developer: New `bracket_po_term_post_order_reset` action

= 1.0.2 =
* Fixed table layout during drag-and-drop on some environments
* Improved first-time post ordering initialization
* Auto-detection and repair of menu_order gaps

= 1.0.1 =
* Improved WordPress coding standards compliance
* Settings page UX improvements
* Minor code quality and compatibility fixes

= 1.0.0 =
* Initial release
* Global post ordering via `menu_order` with drag-and-drop on admin list tables
* Per-taxonomy-term post ordering — independent sort order for each category/tag/term
* Taxonomy term ordering via drag-and-drop on `edit-tags.php`
* Modern settings page with card layout and toggle switches
* Dynamic taxonomy visibility — toggling a post type instantly shows its taxonomies
* Transparent `WP_Query` integration via `pre_get_posts` and `posts_clauses`
* Per-term ordering uses SQL `FIELD()` for native pagination support
* Automatic conflict detection and script dequeuing for Simple Custom Post Order
* Developer hooks: `bracket_po_apply_term_post_order`, `bracket_po_get_term_post_order`, `bracket_po_global_order_updated`, `bracket_po_term_post_order_updated`, `bracket_po_term_order_updated`
* Clean uninstall — removes options and term meta on plugin deletion
* Full internationalization support with `.pot` template

== Upgrade Notice ==

= 1.5.0 =
New "Reorder posts" link under every term and a simpler settings page, plus fixes for keyboard ordering, screen readers and drags lost when leaving the page. Your settings are kept.

= 1.4.0 =
WPML sites: the global post order is now shared by all translations, unless "Synchronize page order for translations" is off in the WPML settings.

= 1.3.0 =
Security and ordering fixes: only users who can edit others' posts can reorder, per-term ordering works for built-in categories and tags, and reordering on paginated lists no longer moves other pages.

= 1.2.7 =
Fixes frontend sorting dropdowns (e.g. WooCommerce catalog sorting) being ignored on taxonomy archives with a curated order.

= 1.2.6 =
Fixes column width distortion during drag-and-drop when Screen Options columns are hidden. Affects sites using plugins that add custom columns (Yoast SEO, ACF, etc.).

= 1.2.5 =
Security and data integrity fixes: AJAX handlers now validate post types and taxonomies are enabled, deleted posts are cleaned from per-term order data, and uninstall cleanup is complete.

= 1.2.4 =
Critical stability release fixing ordering corruption, SQL errors, and pagination data loss. Recommended update for all users.

= 1.1.0 =
Major feature update: reset order, undo, mobile/touch support, keyboard accessibility, WPML/Polylang compatibility, and performance optimizations. All free.

= 1.0.0 =
Initial release. If migrating from Simple Custom Post Order, your existing `menu_order` values are preserved — just enable the same post types in the Bracket Post Order settings.
