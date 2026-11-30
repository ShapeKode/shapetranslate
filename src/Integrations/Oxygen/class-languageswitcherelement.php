<?php
/**
 * Oxygen Language Switcher element.
 *
 * Loaded only after Oxygen, by OxygenModule: the parent class is Oxygen's.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Oxygen;

use ShapeTranslate\Assets;
use function Breakdance\Elements\c;

defined( 'ABSPATH' ) || exit;

/**
 * The ShapeTranslate language switcher as an Oxygen element.
 *
 * Rendered on the server through the `[shapetranslate_switcher]` shortcode,
 * so it shares its markup, styles and settings with every other switcher.
 * The class name is stored in each design that uses the element, so it must
 * never change.
 */
class LanguageSwitcherElement extends \Breakdance\Elements\Element {

	/**
	 * Builder icon.
	 *
	 * @return string
	 */
	public static function uiIcon() {
		return 'GlobeIcon';
	}

	/**
	 * Builders the element appears in.
	 *
	 * @return string[]
	 */
	public static function availableIn() {
		return array( 'oxygen' );
	}

	/**
	 * Wrapper tag.
	 *
	 * @return string
	 */
	public static function tag() {
		return 'div';
	}

	/**
	 * Selectable wrapper tags.
	 *
	 * @return string[]
	 */
	public static function tagOptions() {
		return array( 'div', 'nav', 'span' );
	}

	/**
	 * Control path of the tag option.
	 *
	 * @return false
	 */
	public static function tagControlPath() {
		return false;
	}

	/**
	 * Element name in the builder.
	 *
	 * @return string
	 */
	public static function name() {
		// Oxygen can ask while it indexes elements on plugins_loaded, before translations may load.
		return did_action( 'init' ) ? __( 'Language Switcher', 'shapetranslate' ) : 'Language Switcher';
	}

	/**
	 * Wrapper class name.
	 *
	 * @return string
	 */
	public static function className() {
		return 'shapetranslate-oxygen-switcher';
	}

	/**
	 * Builder category.
	 *
	 * @return string
	 */
	public static function category() {
		return 'dynamic';
	}

	/**
	 * Builder badge.
	 *
	 * @return false
	 */
	public static function badge() {
		return false;
	}

	/**
	 * Element slug, stored in every design that uses it.
	 *
	 * @return string
	 */
	public static function slug() {
		return __CLASS__;
	}

	/**
	 * Markup template: the whole switcher comes from ssr().
	 *
	 * @return string
	 */
	public static function template() {
		return '%%SSR%%';
	}

	/**
	 * Default CSS: the switcher brings its own stylesheet.
	 *
	 * @return string
	 */
	public static function defaultCss() {
		return '';
	}

	/**
	 * Default property values.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaultProperties() {
		return array(
			'content' => array(
				'switcher' => array(
					'layout'     => 'horizontal',
					'display'    => 'native_name',
					'show_flags' => true,
				),
			),
		);
	}

	/**
	 * Default children.
	 *
	 * @return false
	 */
	public static function defaultChildren() {
		return false;
	}

	/**
	 * CSS template.
	 *
	 * @return string
	 */
	public static function cssTemplate() {
		return '';
	}

	/**
	 * Content tab controls.
	 *
	 * @return array<int, mixed>
	 */
	public static function contentControls() {
		$dropdown = static function ( array $items ) {
			$options = array();

			foreach ( $items as $value => $text ) {
				$options[] = array(
					'text'  => $text,
					'value' => $value,
				);
			}

			return array(
				'type'   => 'dropdown',
				'layout' => 'inline',
				'items'  => $options,
			);
		};
		$toggle   = array(
			'type'   => 'toggle',
			'layout' => 'inline',
		);

		return array(
			c(
				'switcher',
				__( 'Switcher', 'shapetranslate' ),
				array(
					c(
						'layout',
						__( 'Layout', 'shapetranslate' ),
						array(),
						$dropdown(
							array(
								'horizontal' => __( 'Horizontal list', 'shapetranslate' ),
								'vertical'   => __( 'Vertical list', 'shapetranslate' ),
								'dropdown'   => __( 'Dropdown', 'shapetranslate' ),
							)
						),
						false,
						false,
						array()
					),
					c(
						'display',
						__( 'Show', 'shapetranslate' ),
						array(),
						$dropdown(
							array(
								'native_name'   => __( 'Native name', 'shapetranslate' ),
								'name'          => __( 'English name', 'shapetranslate' ),
								'language_code' => __( 'Language code', 'shapetranslate' ),
								'flag'          => __( 'Flag only', 'shapetranslate' ),
							)
						),
						false,
						false,
						array()
					),
					c( 'show_flags', __( 'Show flags', 'shapetranslate' ), array(), $toggle, false, false, array() ),
					c( 'hide_current', __( 'Hide the current language', 'shapetranslate' ), array(), $toggle, false, false, array() ),
					c( 'hide_missing', __( 'Hide languages without a translation', 'shapetranslate' ), array(), $toggle, false, false, array() ),
				),
				array(
					'type'   => 'section',
					'layout' => 'vertical',
				),
				false,
				false,
				array()
			),
		);
	}

	/**
	 * Design tab controls: styled through Oxygen's selectors and classes.
	 *
	 * @return array<int, mixed>
	 */
	public static function designControls() {
		return array();
	}

	/**
	 * Settings tab controls.
	 *
	 * @return array<int, mixed>
	 */
	public static function settingsControls() {
		return array();
	}

	/**
	 * Loads the switcher's stylesheet and script in the builder canvas.
	 *
	 * The builder draws the element from ssr() after the canvas has loaded,
	 * too late for the shortcode's own enqueue to reach the page. Visitors
	 * already get both from the shortcode.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function dependencies() {
		$asset = static function ( $path ) {
			return add_query_arg( 'ver', rawurlencode( Assets::version( $path ) ), SHAPETRANSLATE_URL . $path );
		};

		return array(
			array(
				'title'             => 'ShapeTranslate switcher',
				'styles'            => array( $asset( 'assets/css/switcher.css' ) ),
				'scripts'           => array( $asset( 'assets/js/switcher.js' ) ),
				'frontendCondition' => 'return false;',
			),
		);
	}

	/**
	 * Element settings.
	 *
	 * @return false
	 */
	public static function settings() {
		return false;
	}

	/**
	 * Panel rules.
	 *
	 * @return false
	 */
	public static function addPanelRules() {
		return false;
	}

	/**
	 * Builder actions.
	 *
	 * @return false
	 */
	public static function actions() {
		return false;
	}

	/**
	 * Nesting rule: the switcher takes no children.
	 *
	 * @return array<string, string>
	 */
	public static function nestingRule() {
		return array( 'type' => 'final' );
	}

	/**
	 * Spacing bars.
	 *
	 * @return false
	 */
	public static function spacingBars() {
		return false;
	}

	/**
	 * Attributes.
	 *
	 * @return false
	 */
	public static function attributes() {
		return false;
	}

	/**
	 * Experimental flag.
	 *
	 * @return false
	 */
	public static function experimental() {
		return false;
	}

	/**
	 * Order in its category.
	 *
	 * @return int
	 */
	public static function order() {
		return 100;
	}

	/**
	 * Dynamic property paths.
	 *
	 * @return false
	 */
	public static function dynamicPropertyPaths() {
		return false;
	}

	/**
	 * Additional classes.
	 *
	 * @return false
	 */
	public static function additionalClasses() {
		return false;
	}

	/**
	 * Project management flags.
	 *
	 * @return false
	 */
	public static function projectManagement() {
		return false;
	}

	/**
	 * Property paths kept in flat props.
	 *
	 * @return false
	 */
	public static function propertyPathsToWhitelistInFlatProps() {
		return false;
	}

	/**
	 * Re-render in the builder whenever a switcher setting changes.
	 *
	 * @return string[]
	 */
	public static function propertyPathsToSsrElementWhenValueChanges() {
		return array( 'content.switcher' );
	}

	/**
	 * Renders the switcher on the server.
	 *
	 * @param array<string, mixed> $properties_data        Element properties.
	 * @param array<string, mixed> $parent_properties_data Parent properties.
	 * @param bool                 $is_builder             Whether the builder asks.
	 * @param string|null          $repeater_item_node_id  Loop item node.
	 * @return string
	 */
	public static function ssr( $properties_data, $parent_properties_data = array(), $is_builder = false, $repeater_item_node_id = null ) {
		unset( $parent_properties_data, $is_builder, $repeater_item_node_id );

		$settings = isset( $properties_data['content']['switcher'] ) && is_array( $properties_data['content']['switcher'] )
			? $properties_data['content']['switcher']
			: array();
		$choice   = static function ( $key, array $allowed, $fallback ) use ( $settings ) {
			$value = isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] ) ? sanitize_key( (string) $settings[ $key ] ) : '';

			return in_array( $value, $allowed, true ) ? $value : $fallback;
		};
		$flag     = static function ( $key ) use ( $settings ) {
			return ! empty( $settings[ $key ] ) ? '1' : '0';
		};

		return do_shortcode(
			sprintf(
				'[shapetranslate_switcher layout="%1$s" display="%2$s" show_flags="%3$s" hide_current="%4$s" hide_missing="%5$s"]',
				$choice( 'layout', array( 'horizontal', 'vertical', 'dropdown' ), 'horizontal' ),
				$choice( 'display', array( 'native_name', 'name', 'language_code', 'flag' ), 'native_name' ),
				$flag( 'show_flags' ),
				$flag( 'hide_current' ),
				$flag( 'hide_missing' )
			)
		);
	}
}
