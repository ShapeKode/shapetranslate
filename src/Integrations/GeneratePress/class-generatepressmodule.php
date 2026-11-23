<?php
/**
 * GeneratePress theme compatibility.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\GeneratePress;

use ShapeTranslate\Contracts\ModuleInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps GeneratePress's page layout settings on every translation.
 *
 * GeneratePress keeps a page's Layout settings (sidebar, footer widgets,
 * content width, disabled title and the elements GP Premium can disable) in
 * protected post meta. Protected meta is not copied to a translation, so a
 * translated page lost them and fell back to the Customizer defaults. They are
 * copied, and kept in sync, together with the page template, which is the
 * layout setting WordPress itself has.
 *
 * The theme's own texts (the mobile menu label, the copyright line, search
 * and comment texts) are written in the theme and translated through its
 * language files. Menus and widgets are handled by the menu and widget
 * language modules.
 */
final class GeneratePressModule implements ModuleInterface {

	/**
	 * Post meta GeneratePress keeps a page's layout in.
	 *
	 * The first four belong to the theme, the rest to GP Premium's Disable
	 * Elements module.
	 *
	 * @var array<int, string>
	 */
	const LAYOUT_META_KEYS = array(
		'_generate-sidebar-layout-meta',
		'_generate-footer-widget-meta',
		'_generate-full-width-content',
		'_generate-disable-headline',
		'_generate-disable-top-bar',
		'_generate-disable-header',
		'_generate-disable-mobile-header',
		'_generate-disable-nav',
		'_generate-disable-secondary-nav',
		'_generate-disable-post-image',
		'_generate-disable-footer',
	);

	/**
	 * Reports whether GeneratePress is the active theme, or the parent of it.
	 *
	 * @return bool
	 */
	public static function is_active() {
		/**
		 * Filters whether the GeneratePress integration runs.
		 *
		 * @param bool $active Whether GeneratePress is the active (parent) theme.
		 */
		return (bool) apply_filters( 'shapetranslate_generatepress_active', 'generatepress' === get_template() );
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		if ( ! self::is_active() ) {
			return;
		}

		add_filter( 'shapetranslate_copy_post_meta_keys', array( $this, 'add_layout_meta_keys' ), 10, 2 );
	}

	/**
	 * Copies the layout settings whenever the page template is copied.
	 *
	 * @param mixed $keys Meta keys copied into or synchronized with a translation.
	 * @param bool  $sync True for synchronization, false for the one-time copy.
	 * @return mixed
	 */
	public function add_layout_meta_keys( $keys, $sync = false ) {
		unset( $sync );

		if ( ! is_array( $keys ) || ! in_array( '_wp_page_template', $keys, true ) ) {
			return $keys;
		}

		/**
		 * Filters the GeneratePress layout meta keys copied to translations.
		 *
		 * @param array<int, string> $meta_keys Layout meta keys.
		 */
		$layout = (array) apply_filters( 'shapetranslate_generatepress_layout_meta_keys', self::LAYOUT_META_KEYS );

		return array_values( array_unique( array_merge( $keys, $layout ) ) );
	}
}
