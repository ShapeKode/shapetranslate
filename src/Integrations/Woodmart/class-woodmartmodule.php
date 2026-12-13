<?php
/**
 * WoodMart theme integration.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Woodmart;

use ShapeTranslate\Content\PostTranslationManager;
use ShapeTranslate\Contracts\ModuleInterface;
use ShapeTranslate\Navigation\MenuLanguageManager;
use ShapeTranslate\Routing\LanguageUrlManager;
use ShapeTranslate\StringTranslation\OptionStringTranslator;
use ShapeTranslate\StringTranslation\RegisteredStringValidator;
use ShapeTranslate\Switcher\LanguageSwitcher;
use ShapeTranslate\Taxonomy\TermTranslationManager;
use WP_Query;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Makes the WoodMart theme follow the language being read.
 *
 * WoodMart ships a wpml-config.xml, which the WPML configuration module already
 * applies: its post types, the theme option texts and the per-language header
 * choice (`default_header`) are translatable from there. What the file cannot
 * express is the rest of WoodMart's multilingual support, which the theme
 * writes against WPML's API instead:
 *
 * - every HTML block (header, mega menus, footer, popups, product tabs...),
 *   every layout and every floating block or popup is looked up through
 *   `wpml_object_id`, so without an answer the original is shown in every
 *   language. This module answers it with the translation in the language
 *   being read, and keeps the original where none exists yet, as the other
 *   theme builder integrations do;
 * - the page options (portfolio, custom 404 and, with the WooCommerce
 *   integration, wishlist and compare) hold page IDs the theme links to
 *   without asking WPML, so they are localized through `woodmart_option`;
 * - popups, floating blocks and layouts are picked from lists WoodMart caches
 *   once for all languages; the lists are built from every language and read
 *   back with one version of each block, in the language being read or else
 *   in the default language;
 * - popups and floating blocks are registered without public URLs, so they
 *   are offered as translatable types here;
 * - the header builder's texts (text and HTML elements, titles, button
 *   labels, menu titles) live in one option per header, which WoodMart only
 *   declares to WPML at run time; they are declared as translatable strings
 *   here;
 * - header menu elements name their menu directly instead of through a
 *   location, so the menu is swapped for its translation;
 * - the mobile menu's language list asks WPML for the languages, so it is
 *   answered with the site's languages.
 *
 * Nothing runs unless WoodMart is the active theme, and the WPML answers are
 * left alone while WPML or Polylang is active, since each answers them itself.
 */
final class WoodmartModule implements ModuleInterface {

	/**
	 * Theme template slug.
	 */
	const TEMPLATE = 'woodmart';

	/**
	 * Non-public WoodMart post types holding editorial content.
	 */
	const POST_TYPES = array( 'wd_popup', 'wd_floating_block' );

	/**
	 * Non-public WooCommerce content types, translatable only with the
	 * WooCommerce integration.
	 */
	const WOOCOMMERCE_POST_TYPES = array( 'wd_product_tabs', 'woodmart_size_guide' );

	/**
	 * Theme options holding a page ID.
	 */
	const PAGE_OPTIONS = array( 'portfolio_page', 'custom_404_page' );

	/**
	 * WooCommerce theme options holding a page ID.
	 */
	const WOOCOMMERCE_PAGE_OPTIONS = array( 'wishlist_page', 'compare_page' );

	/**
	 * Transients WoodMart caches popup and floating block conditions in.
	 */
	const BLOCK_CONDITION_TRANSIENTS = array( 'wd_all_popup_conditions', 'wd_all_floating_block_conditions' );

	/**
	 * Option WoodMart caches layout conditions in.
	 */
	const LAYOUT_CONDITIONS_OPTION = 'wd_layouts_conditions';

	/**
	 * Layout condition types naming a post.
	 */
	const POST_CONDITION_TYPES = array( 'post_id', 'project_id' );

	/**
	 * Layout condition types naming a term.
	 */
	const TERM_CONDITION_TYPES = array( 'post_cat', 'post_tag', 'project_cat', 'blog_category', 'blog_tag', 'portfolio_category' );

	/**
	 * WooCommerce layout condition types naming a product.
	 */
	const WOOCOMMERCE_POST_CONDITION_TYPES = array( 'product' );

	/**
	 * WooCommerce layout condition types naming a term.
	 */
	const WOOCOMMERCE_TERM_CONDITION_TYPES = array( 'product_cat', 'product_tag', 'product_brand', 'product_attr_term', 'product_term', 'product_cat_children' );

	/**
	 * Header builder element settings holding text, as WoodMart declares them
	 * to WPML.
	 */
	const HEADER_TEXT_PARAMS = array( 'content', 'title', 'subtitle', 'btn_text', 'categories_title', 'primary_menu_title', 'secondary_menu_title' );

	/**
	 * Header builder element settings holding markup.
	 */
	const HEADER_HTML_PARAMS = array( 'content' );

	/**
	 * Prefix of WoodMart's header options.
	 */
	const HEADER_OPTION_PREFIX = 'whb_';

	/**
	 * String group of the theme's texts.
	 */
	const STRING_GROUP = 'themes/woodmart';

	/**
	 * Post translations.
	 *
	 * @var PostTranslationManager
	 */
	private $posts;

	/**
	 * Term translations.
	 *
	 * @var TermTranslationManager
	 */
	private $terms;

	/**
	 * Language URL service.
	 *
	 * @var LanguageUrlManager
	 */
	private $url_manager;

	/**
	 * Shared option translator.
	 *
	 * @var OptionStringTranslator
	 */
	private $options;

	/**
	 * Menu languages.
	 *
	 * @var MenuLanguageManager|null
	 */
	private $menus;

	/**
	 * Language switcher.
	 *
	 * @var LanguageSwitcher|null
	 */
	private $switcher;

	/**
	 * Resolved identifiers keyed by type, language and source ID.
	 *
	 * @var array<string, int>
	 */
	private $resolved = array();

	/**
	 * Constructor.
	 *
	 * @param PostTranslationManager   $posts       Post translations.
	 * @param TermTranslationManager   $terms       Term translations.
	 * @param LanguageUrlManager       $url_manager Language URL service.
	 * @param OptionStringTranslator   $options     Shared option translator.
	 * @param MenuLanguageManager|null $menus       Menu languages.
	 * @param LanguageSwitcher|null    $switcher    Language switcher.
	 */
	public function __construct(
		PostTranslationManager $posts,
		TermTranslationManager $terms,
		LanguageUrlManager $url_manager,
		OptionStringTranslator $options,
		?MenuLanguageManager $menus = null,
		?LanguageSwitcher $switcher = null
	) {
		$this->posts       = $posts;
		$this->terms       = $terms;
		$this->url_manager = $url_manager;
		$this->options     = $options;
		$this->menus       = $menus;
		$this->switcher    = $switcher;
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		if ( self::TEMPLATE !== get_template() ) {
			return;
		}

		// The first lists the types, the second lets them past the public check.
		add_filter( 'shapetranslate_supported_post_types', array( $this, 'add_post_types' ) );
		add_filter( 'shapetranslate_non_public_post_types', array( $this, 'add_post_types' ) );

		if ( $this->other_multilingual_plugin_active() ) {
			return;
		}

		// Behind anything that answers WPML's API itself, so the identifier
		// resolved there is the one translated here, and mapping it again to
		// the same language leaves it as it is.
		add_filter( 'wpml_object_id', array( $this, 'filter_object_id' ), 20, 4 );
		add_filter( 'woodmart_option', array( $this, 'localize_page_option' ), 10, 2 );

		// Popups, floating blocks and layouts are chosen from lists WoodMart
		// caches once for every language. The lists are built from every
		// language and narrowed to one version per translation when read.
		add_filter( 'shapetranslate_filter_secondary_query_by_language', array( $this, 'skip_block_list_query' ), 10, 2 );

		foreach ( self::BLOCK_CONDITION_TRANSIENTS as $transient ) {
			add_filter( 'transient_' . $transient, array( $this, 'localize_block_conditions' ) );
		}

		add_filter( 'option_' . self::LAYOUT_CONDITIONS_OPTION, array( $this, 'localize_layout_conditions' ) );
		add_action( 'wp', array( $this, 'prepare_block_conditions' ), 1000 );

		$header_declarations = $this->header_declarations();

		foreach ( array_keys( $header_declarations ) as $option ) {
			// Ahead of the option translator, which reads the texts at 10.
			add_filter( 'option_' . $option, array( $this, 'canonicalize_header_markup' ), 5 );
		}

		$this->options->register( array( self::STRING_GROUP => $header_declarations ) );
		add_filter( 'shapetranslate_string_format', array( $this, 'declare_html_strings' ), 10, 3 );
		add_filter( 'shapetranslate_translate_option', array( $this, 'keep_header_builder_originals' ), 10, 2 );

		add_filter( 'wp_nav_menu_args', array( $this, 'localize_menu_args' ) );
		add_filter( 'wpml_active_languages', array( $this, 'active_languages' ) );
		add_filter( 'wpml_default_language', array( $this, 'default_language' ) );
	}

	/**
	 * Declares the texts of every saved header as translatable.
	 *
	 * Each header keeps its rows, columns and elements as nested lists; every
	 * element's text settings sit at the same depth.
	 *
	 * @return array<string, mixed>
	 */
	private function header_declarations() {
		$headers = get_option( 'whb_saved_headers', array() );

		if ( ! is_array( $headers ) ) {
			return array();
		}

		$params = array();

		foreach ( self::HEADER_TEXT_PARAMS as $param ) {
			$params[ $param ] = array( 'value' => true );
		}

		$keys = array(
			'structure' => array(
				'content' => array(
					'*' => array(
						'content' => array(
							'*' => array(
								'content' => array(
									'*' => array( 'params' => $params ),
								),
							),
						),
					),
				),
			),
		);

		$declarations = array();

		foreach ( array_keys( $headers ) as $header_id ) {
			if ( is_string( $header_id ) && 1 === preg_match( '/^[A-Za-z0-9_\-]+$/', $header_id ) ) {
				$declarations[ self::HEADER_OPTION_PREFIX . $header_id ] = $keys;
			}
		}

		return $declarations;
	}

	/**
	 * Writes the header's markup the way the string store keeps it.
	 *
	 * WoodMart's text editor writes inline styles such as
	 * `style="color: #fff;"`, which the store keeps as `style="color: #fff"`.
	 * A value the store would change is never offered for translation, so a
	 * value whose only change is in its inline styles is handed on in the
	 * store's form, which renders the same. Any other change, such as removed
	 * markup, leaves the value as it is.
	 *
	 * @param mixed $header Header option value.
	 * @return mixed
	 */
	public function canonicalize_header_markup( $header ) {
		if ( ! is_array( $header ) || ! isset( $header['structure']['content'] ) || ! is_array( $header['structure']['content'] ) || is_admin() ) {
			return $header;
		}

		foreach ( $header['structure']['content'] as $row_key => $row ) {
			if ( ! isset( $row['content'] ) || ! is_array( $row['content'] ) ) {
				continue;
			}

			foreach ( $row['content'] as $column_key => $column ) {
				if ( ! isset( $column['content'] ) || ! is_array( $column['content'] ) ) {
					continue;
				}

				foreach ( $column['content'] as $element_key => $element ) {
					foreach ( self::HEADER_HTML_PARAMS as $param ) {
						if ( ! isset( $element['params'][ $param ]['value'] ) || ! is_string( $element['params'][ $param ]['value'] ) ) {
							continue;
						}

						$header['structure']['content'][ $row_key ]['content'][ $column_key ]['content'][ $element_key ]['params'][ $param ]['value'] = $this->canonical_markup( $element['params'][ $param ]['value'] );
					}
				}
			}
		}

		return $header;
	}

	/**
	 * Returns markup in the string store's form when only inline styles differ.
	 *
	 * @param string $markup Stored markup.
	 * @return string
	 */
	private function canonical_markup( $markup ) {
		if ( false === stripos( $markup, 'style=' ) ) {
			return $markup;
		}

		$stored = trim( wp_kses_post( $markup ) );

		if ( $stored === trim( $markup ) ) {
			return $markup;
		}

		$without_styles = '/\sstyle=("|\')[^"\']*\1/i';

		return preg_replace( $without_styles, '', $stored ) === preg_replace( $without_styles, '', trim( $markup ) ) ? $stored : $markup;
	}

	/**
	 * Keeps the markup of the header's text and HTML elements.
	 *
	 * @param mixed  $format Format: 'text' or 'html'.
	 * @param string $group  String group.
	 * @param string $key    String key.
	 * @return mixed
	 */
	public function declare_html_strings( $format, $group = '', $key = '' ) {
		if ( self::STRING_GROUP !== $group || 0 !== strpos( (string) $key, self::HEADER_OPTION_PREFIX ) ) {
			return $format;
		}

		foreach ( self::HEADER_HTML_PARAMS as $param ) {
			$suffix = '.params.' . $param . '.value';

			if ( substr( (string) $key, -strlen( $suffix ) ) === $suffix ) {
				return RegisteredStringValidator::FORMAT_HTML;
			}
		}

		return $format;
	}

	/**
	 * Shows the stored header texts in the header builder.
	 *
	 * The builder loads and saves headers over admin-ajax, which would
	 * otherwise read a translation and save it over the original.
	 *
	 * @param mixed  $translate Whether the option is translated.
	 * @param string $option    Option name.
	 * @return mixed
	 */
	public function keep_header_builder_originals( $translate, $option = '' ) {
		return is_admin() && 0 === strpos( (string) $option, self::HEADER_OPTION_PREFIX ) ? false : $translate;
	}

	/**
	 * Shows a menu named by a header element in the language being read.
	 *
	 * @param mixed $args `wp_nav_menu()` arguments.
	 * @return mixed
	 */
	public function localize_menu_args( $args ) {
		if ( ! is_array( $args ) || empty( $args['menu'] ) || ! empty( $args['theme_location'] ) || ! $this->resolving_for_visitor() ) {
			return $args;
		}

		$menu = wp_get_nav_menu_object( $args['menu'] );

		if ( ! $menu ) {
			return $args;
		}

		$translation = $this->menu_translation( absint( $menu->term_id ), $this->current_language_id() );

		if ( 0 < $translation ) {
			$args['menu'] = $translation;
		}

		return $args;
	}

	/**
	 * Lists the site's languages the way WPML does, for the mobile menu.
	 *
	 * @param mixed $languages Languages answered so far.
	 * @return mixed
	 */
	public function active_languages( $languages ) {
		if ( ! empty( $languages ) || null === $this->switcher || ! $this->resolving_for_visitor() ) {
			return $languages;
		}

		$listed = array();

		foreach ( $this->switcher->get_items( array( 'show_flags' => true ) ) as $item ) {
			if ( ! is_array( $item ) || empty( $item['language'] ) || ! is_array( $item['language'] ) ) {
				continue;
			}

			$language = $item['language'];
			$code     = $this->language_code( $language );

			if ( '' === $code ) {
				continue;
			}

			$name = isset( $language['native_name'] ) && is_scalar( $language['native_name'] ) && '' !== (string) $language['native_name']
				? (string) $language['native_name']
				: ( isset( $item['label'] ) && is_scalar( $item['label'] ) ? (string) $item['label'] : $code );

			$listed[ $code ] = array(
				'code'             => $code,
				'language_code'    => $code,
				'native_name'      => $name,
				'translated_name'  => $name,
				'active'           => empty( $item['current'] ) ? 0 : 1,
				'url'              => isset( $item['url'] ) && is_string( $item['url'] ) ? $item['url'] : '',
				'country_flag_url' => isset( $item['flag_url'] ) && is_string( $item['flag_url'] ) ? $item['flag_url'] : '',
				'missing'          => empty( $item['available'] ) ? 1 : 0,
			);
		}

		return $listed;
	}

	/**
	 * Names the default language, which WoodMart's wishlist, compare and stock
	 * notices store products under.
	 *
	 * @param mixed $language Language answered so far.
	 * @return mixed
	 */
	public function default_language( $language ) {
		if ( ! empty( $language ) || ! $this->translating_woocommerce_texts() ) {
			return $language;
		}

		$default = $this->url_manager->get_default_language();

		return null === $default ? $language : $this->language_code( $default );
	}

	/**
	 * Returns a menu's translation into one language.
	 *
	 * A menu's translations are the menus linked to it as translations, where
	 * menus can be linked, or else the menus assigned to the same location for
	 * the other languages.
	 *
	 * @param int    $menu_id     Menu term ID.
	 * @param string $language_id Target language.
	 * @return int Zero when the menu stays as it is.
	 */
	private function menu_translation( $menu_id, $language_id ) {
		if ( null === $this->menus || '' === $language_id ) {
			return 0;
		}

		$default = $this->url_manager->get_default_language();
		$default = null === $default ? '' : (string) $default['id'];
		$own     = (string) $this->menus->get_menu_language_id( $menu_id );
		$own     = '' === $own ? $default : $own;

		if ( $own === $language_id ) {
			return 0;
		}

		// Menus linked as translations of one another, where that is offered.
		if ( method_exists( $this->menus, 'get_menu_translation' ) ) {
			$translation = absint( $this->menus->get_menu_translation( $menu_id, $language_id ) );

			if ( 0 < $translation && $translation !== $menu_id ) {
				return $translation;
			}
		}

		$native = get_nav_menu_locations();

		foreach ( $this->menus->get_location_assignments() as $location => $assigned ) {
			$holds = isset( $assigned[ $own ] )
				? absint( $assigned[ $own ] ) === $menu_id
				: $own === $default && isset( $native[ $location ] ) && absint( $native[ $location ] ) === $menu_id;

			if ( $holds && ! empty( $assigned[ $language_id ] ) && absint( $assigned[ $language_id ] ) !== $menu_id ) {
				return absint( $assigned[ $language_id ] );
			}
		}

		return 0;
	}

	/**
	 * Returns the code a language is known by in URLs.
	 *
	 * @param array<string, mixed> $language Language record.
	 * @return string
	 */
	private function language_code( array $language ) {
		foreach ( array( 'url_slug', 'language_code' ) as $key ) {
			if ( isset( $language[ $key ] ) && is_scalar( $language[ $key ] ) && '' !== (string) $language[ $key ] ) {
				return (string) $language[ $key ];
			}
		}

		return '';
	}

	/**
	 * Lists popups and floating blocks of every language.
	 *
	 * WoodMart stores the list it reads its display conditions from in a
	 * transient shared by every language, so a list of one language's blocks
	 * would show that language's blocks everywhere.
	 *
	 * @param mixed    $filter Whether language filtering should run.
	 * @param WP_Query $query  Secondary frontend query.
	 * @return mixed
	 */
	public function skip_block_list_query( $filter, $query ) {
		if ( ! $query instanceof WP_Query ) {
			return $filter;
		}

		$post_types = array_values( array_filter( (array) $query->get( 'post_type' ), 'is_string' ) );
		$listed     = array_merge( self::POST_TYPES, array( 'woodmart_layout' ) );

		return 1 === count( $post_types ) && in_array( $post_types[0], $listed, true ) ? false : $filter;
	}

	/**
	 * Builds WoodMart's popup and floating block lists before they are read.
	 *
	 * The request that builds a list uses it as built, without reading it
	 * back, so it would show every language's version of a block. Building it
	 * here first lets the page read it back narrowed to its language.
	 *
	 * @return void
	 */
	public function prepare_block_conditions() {
		if ( ! $this->resolving_for_visitor() || ! class_exists( '\XTS\Modules\Floating_Blocks\Manager' ) ) {
			return;
		}

		foreach ( self::BLOCK_CONDITION_TRANSIENTS as $transient ) {
			if ( false === get_transient( $transient ) ) {
				$manager = \XTS\Modules\Floating_Blocks\Manager::get_instance();

				if ( is_object( $manager ) && method_exists( $manager, 'get_all_conditions' ) ) {
					$manager->get_all_conditions();
				}

				return;
			}
		}
	}

	/**
	 * Narrows a cached popup or floating block list to the language being read.
	 *
	 * @param mixed $conditions Display conditions keyed by block ID.
	 * @return mixed
	 */
	public function localize_block_conditions( $conditions ) {
		if ( ! is_array( $conditions ) || ! $this->resolving_for_visitor() ) {
			return $conditions;
		}

		return $this->localize_id_map( $conditions );
	}

	/**
	 * Narrows WoodMart's layout list to the language being read.
	 *
	 * The list holds every layout of every language, keyed by layout type, and
	 * the posts and terms each layout's conditions name are pointed at their
	 * translations, so a layout set for a post or a category also applies to
	 * its translation. Only a page being rendered reads the narrowed list:
	 * WoodMart writes the list back after editing it, which must keep every
	 * language, and it edits it only in the admin, over AJAX or REST, or from
	 * a copy read at load, before the page is resolved.
	 *
	 * @param mixed $layouts Layout conditions keyed by type, then layout ID.
	 * @return mixed
	 */
	public function localize_layout_conditions( $layouts ) {
		if ( ! is_array( $layouts ) || ! $this->rendering_page() ) {
			return $layouts;
		}

		foreach ( $layouts as $type => $layout_conditions ) {
			if ( ! is_array( $layout_conditions ) ) {
				continue;
			}

			$layout_conditions = $this->localize_id_map( $layout_conditions );

			foreach ( $layout_conditions as $layout_id => $conditions ) {
				if ( is_array( $conditions ) ) {
					$layout_conditions[ $layout_id ] = array_map( array( $this, 'localize_condition' ), $conditions );
				}
			}

			$layouts[ $type ] = $layout_conditions;
		}

		return $layouts;
	}

	/**
	 * Points one layout condition at the post or term in the language being read.
	 *
	 * @param mixed $condition Condition with `condition_type` and `condition_query`.
	 * @return mixed
	 */
	private function localize_condition( $condition ) {
		if ( ! is_array( $condition ) || ! isset( $condition['condition_type'], $condition['condition_query'] ) ) {
			return $condition;
		}

		if ( '' === $this->condition_object_type( $condition['condition_type'] ) || ! is_numeric( $condition['condition_query'] ) ) {
			return $condition;
		}

		$localized = $this->filter_object_id( $condition['condition_query'], $condition['condition_type'] );

		// WoodMart compares the value as a number and hands it to is_category().
		$condition['condition_query'] = is_string( $condition['condition_query'] ) ? (string) $localized : $localized;

		return $condition;
	}

	/**
	 * Names what a layout condition type points at.
	 *
	 * @param mixed $condition_type WoodMart condition type.
	 * @return string `post`, `term`, or empty when it names neither.
	 */
	private function condition_object_type( $condition_type ) {
		$posts = self::POST_CONDITION_TYPES;
		$terms = self::TERM_CONDITION_TYPES;

		if ( $this->translating_woocommerce_texts() ) {
			$posts = array_merge( $posts, self::WOOCOMMERCE_POST_CONDITION_TYPES );
			$terms = array_merge( $terms, self::WOOCOMMERCE_TERM_CONDITION_TYPES );
		}

		if ( in_array( $condition_type, $posts, true ) ) {
			return 'post';
		}

		return in_array( $condition_type, $terms, true ) ? 'term' : '';
	}

	/**
	 * Offers WoodMart's popups and floating blocks as translatable types.
	 *
	 * @param mixed $post_types Non-public post type names.
	 * @return mixed
	 */
	public function add_post_types( $post_types ) {
		if ( ! is_array( $post_types ) ) {
			return $post_types;
		}

		$added = self::POST_TYPES;

		if ( $this->translating_woocommerce_texts() ) {
			$added = array_merge( $added, self::WOOCOMMERCE_POST_TYPES );
		}

		return array_values( array_unique( array_merge( $post_types, $added ) ) );
	}

	/**
	 * Answers `wpml_object_id` with the translation in the requested language.
	 *
	 * WPML answers null for an untranslated object unless the caller asks for
	 * the original. WoodMart asks for its layouts and layout conditions
	 * without that flag, and an untranslated layout would then fall through
	 * to whatever `get_post( null )` finds; the original is kept instead, as
	 * for every other untranslated theme building block.
	 *
	 * @param mixed  $object_id                  Post or term ID.
	 * @param mixed  $element_type               Post type or taxonomy.
	 * @param mixed  $return_original_if_missing Unused: the original is always kept.
	 * @param mixed  $language                   Language code; the current one when empty.
	 * @return mixed
	 */
	public function filter_object_id( $object_id, $element_type = 'post', $return_original_if_missing = false, $language = null ) {
		unset( $return_original_if_missing );

		$source_id = is_numeric( $object_id ) ? absint( $object_id ) : 0;

		if ( 0 === $source_id || ! $this->resolving_for_visitor() ) {
			return $object_id;
		}

		$language_id = null === $language || '' === $language
			? $this->current_language_id()
			: $this->url_manager->resolve_language_id( $language );

		if ( '' === $language_id ) {
			return $object_id;
		}

		$type = is_string( $element_type ) && '' !== $element_type ? $element_type : 'post';

		// WoodMart's layouts pass their condition type, such as `post_cat`.
		$condition_object = $this->condition_object_type( $type );

		if ( '' !== $condition_object ) {
			$type = $condition_object;
		}

		$cache_key = $type . ':' . $language_id . ':' . $source_id;

		if ( ! isset( $this->resolved[ $cache_key ] ) ) {
			$this->resolved[ $cache_key ] = $this->resolve_id( $source_id, $type, $language_id );
		}

		return 0 < $this->resolved[ $cache_key ] ? $this->resolved[ $cache_key ] : $object_id;
	}

	/**
	 * Points WoodMart's page options at the page in the language being read.
	 *
	 * @param mixed  $value Option value.
	 * @param string $slug  Option name.
	 * @return mixed
	 */
	public function localize_page_option( $value, $slug = '' ) {
		$options = self::PAGE_OPTIONS;

		if ( $this->translating_woocommerce_texts() ) {
			$options = array_merge( $options, self::WOOCOMMERCE_PAGE_OPTIONS );
		}

		if ( ! in_array( $slug, $options, true ) || ! is_numeric( $value ) || 0 === absint( $value ) ) {
			return $value;
		}

		$localized = $this->filter_object_id( $value, 'page' );

		// The theme compares these to post IDs both as strings and as numbers.
		return is_string( $value ) ? (string) $localized : $localized;
	}

	/**
	 * Keeps one version of every translated block in a map keyed by post ID.
	 *
	 * The version is the one in the language being read, or else the one in
	 * the default language, as an untranslated block is shown everywhere else.
	 * A block written only in another language is left out. Each version
	 * keeps its own entry, so its own display conditions apply.
	 *
	 * @param array<int|string, mixed> $map Values keyed by post ID.
	 * @return array<int|string, mixed>
	 */
	private function localize_id_map( array $map ) {
		$language_id = $this->current_language_id();
		$default     = $this->url_manager->get_default_language();
		$default_id  = null === $default ? '' : (string) $default['id'];

		if ( '' === $language_id ) {
			return $map;
		}

		$localized = array();

		foreach ( $map as $key => $value ) {
			$post_id   = is_numeric( $key ) ? absint( $key ) : 0;
			$post_type = 0 < $post_id ? get_post_type( $post_id ) : false;

			// Entries that are not posts, such as WoodMart's legacy popup.
			if ( false === $post_type || ! $this->posts->supports_post_type( $post_type ) ) {
				$localized[ $key ] = $value;
				continue;
			}

			$translations = $this->posts->get_translations( $post_id );

			if ( empty( $translations ) ) {
				$localized[ $key ] = $value;
				continue;
			}

			if ( isset( $translations[ $language_id ] ) ) {
				$chosen = absint( $translations[ $language_id ] );
			} elseif ( '' !== $default_id && isset( $translations[ $default_id ] ) ) {
				$chosen = absint( $translations[ $default_id ] );
			} else {
				continue;
			}

			if ( 0 === $chosen || isset( $localized[ $chosen ] ) ) {
				continue;
			}

			$localized[ $chosen ] = isset( $map[ $chosen ] ) ? $map[ $chosen ] : $value;
		}

		return $localized;
	}

	/**
	 * Resolves one identifier.
	 *
	 * @param int    $source_id   Post or term ID.
	 * @param string $type        Post type, taxonomy, or `term` for a term of any taxonomy.
	 * @param string $language_id Target language.
	 * @return int Zero when the identifier stays as it is.
	 */
	private function resolve_id( $source_id, $type, $language_id ) {
		if ( 'term' === $type ) {
			$term = get_term( $source_id );
			$type = $term instanceof WP_Term ? $term->taxonomy : '';

			if ( '' === $type ) {
				return 0;
			}
		}

		if ( taxonomy_exists( $type ) ) {
			return absint( $this->terms->get_translation( $source_id, $type, $language_id ) );
		}

		$post_type = get_post_type( $source_id );

		// WPML's element type for any post is `post`; an unknown type names
		// something other than a post, such as a layout condition's scope.
		if ( false === $post_type || ( 'post' !== $type && 'any' !== $type && $type !== $post_type ) ) {
			return 0;
		}

		if ( ! $this->posts->supports_post_type( $post_type ) ) {
			return 0;
		}

		return absint( $this->posts->get_translation( $source_id, $language_id ) );
	}

	/**
	 * Reports whether WPML or Polylang answers WPML's API on this site.
	 *
	 * @return bool
	 */
	private function other_multilingual_plugin_active() {
		return defined( 'ICL_SITEPRESS_VERSION' ) || class_exists( 'SitePress', false ) || defined( 'POLYLANG_VERSION' );
	}

	/**
	 * Reports whether the request renders for a visitor.
	 *
	 * WoodMart loads mega menu dropdowns, quick views and search results over
	 * admin-ajax, where the language is the one of the page that asked.
	 *
	 * @return bool
	 */
	private function resolving_for_visitor() {
		return ( ! is_admin() || wp_doing_ajax() ) && ! wp_doing_cron();
	}

	/**
	 * Reports whether the request renders a page for a visitor, once the page
	 * it renders is known.
	 *
	 * @return bool
	 */
	private function rendering_page() {
		return ! is_admin() && did_action( 'wp' ) && ! wp_doing_cron()
			&& ! ( function_exists( 'wp_is_serving_rest_request' ) && wp_is_serving_rest_request() );
	}

	/**
	 * Returns the language identifier of the current request.
	 *
	 * @return string
	 */
	private function current_language_id() {
		$language = $this->url_manager->get_current_language();

		return null === $language ? '' : (string) $language['id'];
	}

	/**
	 * Reports whether WooCommerce content is translated, which the
	 * WooCommerce integration turns on.
	 *
	 * @return bool
	 */
	private function translating_woocommerce_texts() {
		/**
		 * Filters whether WoodMart's WooCommerce pages and content types follow
		 * the language.
		 *
		 * @param bool $translate Whether they do.
		 */
		return (bool) apply_filters( 'shapetranslate_woodmart_woocommerce_texts', false );
	}
}
