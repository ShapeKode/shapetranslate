<?php
/**
 * Brizy placeholders answered by ShapeTranslate.
 *
 * Loaded only by BrizyModule, after Brizy: the parent class is Brizy's.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Brizy;

defined( 'ABSPATH' ) || exit;

/**
 * Fills the placeholders Brizy's language elements leave in a compiled page.
 *
 * Brizy's Translation element compiles to `{{translation_switcher}}` and
 * its WordPress menu element to `{{editor_navigation menuId="…"}}`; both are
 * filled in when the page is shown. This provider comes before Brizy's own,
 * so the switcher lists the site's languages and the menu is the one of the
 * visitor's language.
 */
class BrizyPlaceholderProvider extends \Brizy_Content_Providers_AbstractProvider {

	/**
	 * Constructor.
	 *
	 * @param callable $switcher Receives the placeholder attributes, returns the switcher markup.
	 * @param callable $menu     Receives the placeholder attributes, returns the menu markup.
	 */
	public function __construct( callable $switcher, callable $menu ) {
		$this->registerPlaceholderName(
			'translation_switcher',
			static function ( $name ) use ( $switcher ) {
				return new \Brizy_Content_Placeholders_Simple(
					'',
					$name,
					static function ( $context, $placeholder ) use ( $switcher ) {
						return (string) call_user_func( $switcher, (array) $placeholder->getAttributes() );
					}
				);
			}
		);

		$this->registerPlaceholderName(
			'editor_navigation',
			static function ( $name ) use ( $menu ) {
				return new \Brizy_Content_Placeholders_Simple(
					'',
					$name,
					static function ( $context, $placeholder ) use ( $menu ) {
						return (string) call_user_func( $menu, (array) $placeholder->getAttributes() );
					}
				);
			}
		);
	}
}
