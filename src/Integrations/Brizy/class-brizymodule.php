<?php
/**
 * Brizy integration module.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Brizy;

use ShapeTranslate\Content\PostTranslationManager;
use ShapeTranslate\Contracts\ModuleInterface;
use ShapeTranslate\Navigation\MenuLanguageManager;
use ShapeTranslate\Routing\LanguageUrlManager;
use ShapeTranslate\Switcher\LanguageSwitcher;
use ShapeTranslate\Taxonomy\TermTranslationManager;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Makes Brizy pages, global blocks, popups and templates multilingual.
 *
 * A translation starts as a copy of the Brizy design, which the editor then
 * translates in Brizy itself. Each language keeps its own design from then
 * on: Brizy's data is never synchronized between translations.
 *
 * Brizy loads every published template, popup and global block and picks
 * the ones whose rules match the page, and finds a global block placed in a
 * page by its `brizy_post_uid`. Both lookups are answered in the visitor's
 * language: one entry per translation group is left among the candidates,
 * and a placed block is swapped for its published translation.
 *
 * Brizy's own language element, Translation, is offered in the editor and
 * lists the site's languages, and its menus follow the page's language: a
 * new translation's Menu elements name the menu of its language, and the
 * WordPress menu element shows the visitor's menu.
 */
final class BrizyModule implements ModuleInterface {

	/**
	 * Query variable marking the module's own lookups.
	 *
	 * @var string
	 */
	const INTERNAL_QUERY_VAR = 'shapetranslate_brizy_internal';

	/**
	 * Post translation service.
	 *
	 * @var PostTranslationManager
	 */
	private $post_translations;

	/**
	 * Term translation service.
	 *
	 * @var TermTranslationManager
	 */
	private $term_translations;

	/**
	 * Language URL manager.
	 *
	 * @var LanguageUrlManager
	 */
	private $url_manager;

	/**
	 * Post IDs left out of Brizy's candidates, per post type, language and status set, for this request.
	 *
	 * @var array<string, int[]>
	 */
	private $excluded = array();

	/**
	 * Resolved global block identifiers for this request.
	 *
	 * @var array<string, string>
	 */
	private $resolved_uids = array();

	/**
	 * Whether stored rules are being read without widening.
	 *
	 * @var bool
	 */
	private $reading_rules = false;

	/**
	 * Source posts whose placed blocks are being translated, keyed by ID.
	 *
	 * @var array<int, bool>
	 */
	private $localizing = array();

	/**
	 * Posts whose design changed in this request and must be compiled again, keyed by ID.
	 *
	 * @var array<int, bool>
	 */
	private $recompiled = array();

	/**
	 * Navigation menu languages.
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
	 * Constructor.
	 *
	 * @param PostTranslationManager   $post_translations Post translation service.
	 * @param TermTranslationManager   $term_translations Term translation service.
	 * @param LanguageUrlManager       $url_manager       Language URL manager.
	 * @param MenuLanguageManager|null $menus             Navigation menu languages.
	 * @param LanguageSwitcher|null    $switcher          Language switcher.
	 */
	public function __construct(
		PostTranslationManager $post_translations,
		TermTranslationManager $term_translations,
		LanguageUrlManager $url_manager,
		?MenuLanguageManager $menus = null,
		?LanguageSwitcher $switcher = null
	) {
		$this->post_translations = $post_translations;
		$this->term_translations = $term_translations;
		$this->url_manager       = $url_manager;
		$this->menus             = $menus;
		$this->switcher          = $switcher;
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		if ( ! BrizyData::is_available() ) {
			return;
		}

		add_filter( 'shapetranslate_non_public_post_types', array( $this, 'declare_post_types' ) );
		add_filter( 'shapetranslate_supported_post_types', array( $this, 'declare_post_types' ) );
		add_filter( 'shapetranslate_settings', array( $this, 'enable_translation' ) );
		add_filter( 'shapetranslate_filter_secondary_query_by_language', array( $this, 'keep_all_languages' ), 10, 2 );
		add_filter( 'shapetranslate_scope_suppressed_queries', array( $this, 'keep_all_languages' ), 10, 2 );

		// After the generic list is built, so Brizy's own keys are decided here alone.
		add_filter( 'shapetranslate_copy_post_meta_keys', array( $this, 'filter_meta_keys' ), 20, 3 );
		add_filter( 'shapetranslate_translate_post_meta_value', array( $this, 'translate_meta_value' ), 10, 5 );
		// After the meta copy (priority 20), so the copied design is there to rewrite.
		add_action( 'shapetranslate_translation_created', array( $this, 'localize_global_blocks' ), 30, 3 );
		// A design written by machine translation or from a translation file is the source's, with its texts translated.
		add_action( 'shapetranslate_ai_post_translated', array( $this, 'localize_written_design' ), 10, 3 );
		add_action( 'shapetranslate_post_translation_imported', array( $this, 'localize_written_design' ), 10, 3 );
		// After Brizy adds the blocks (priority 10).
		add_filter( 'brizy_editor_config', array( $this, 'editor_blocks_in_page_language' ), 20, 2 );
		add_filter( 'brizy_editor_config', array( $this, 'offer_language_element' ), 20, 2 );
		add_filter( 'brizy_providers', array( $this, 'add_placeholder_provider' ) );

		add_action( 'pre_get_posts', array( $this, 'answer_in_visitor_language' ), 20 );
		add_filter( 'get_post_metadata', array( $this, 'widen_rules' ), 10, 4 );
	}

	/**
	 * Puts Brizy's Translation element among the editor's elements and fills its language list.
	 *
	 * Brizy ships the element, a language dropdown styled in the editor like
	 * any other, but offers it only where it has languages of its own to list.
	 * Here it is offered next to the WordPress elements, and the editor
	 * previews it with the site's languages; the page shows ShapeTranslate's.
	 *
	 * @param mixed $config  Brizy editor configuration.
	 * @param mixed $context Configuration context.
	 * @return mixed
	 */
	public function offer_language_element( $config, $context ) {
		if ( ! is_array( $config ) || ! class_exists( '\Brizy_Editor_Editor_Editor' ) || \Brizy_Editor_Editor_Editor::EDITOR_CONTEXT !== $context ) {
			return $config;
		}

		/**
		 * Filters whether the Brizy editor offers the language switcher element.
		 *
		 * @param bool $offer Whether the Translation element is offered.
		 */
		if ( ! apply_filters( 'shapetranslate_brizy_language_element', true ) ) {
			return $config;
		}

		$languages = array();

		foreach ( null === $this->switcher ? array() : $this->switcher->get_items( array( 'show_disabled' => false ) ) as $item ) {
			$language = isset( $item['language'] ) && is_array( $item['language'] ) ? $item['language'] : array();
			$code     = $this->language_code( $language );

			if ( '' !== $code ) {
				$languages[] = array(
					'name' => $this->language_name( $language, $item ),
					'code' => $code,
				);
			}
		}

		$config['availableTranslations'] = $languages;

		if ( ! isset( $config['ui']['leftSidebar']['topTabsOrder'] ) || ! is_array( $config['ui']['leftSidebar']['topTabsOrder'] ) ) {
			return $config;
		}

		foreach ( $config['ui']['leftSidebar']['topTabsOrder'] as $tab_index => $tab ) {
			if ( ! is_array( $tab ) || ! isset( $tab['id'], $tab['elements'] ) || 'addElements' !== $tab['id'] || ! is_array( $tab['elements'] ) || empty( $tab['elements'] ) ) {
				continue;
			}

			$target = null;

			foreach ( $tab['elements'] as $group_index => $group ) {
				$names = is_array( $group ) && isset( $group['moduleNames'] ) && is_array( $group['moduleNames'] ) ? $group['moduleNames'] : array();

				if ( in_array( 'Translation', $names, true ) ) {
					return $config;
				}

				// The WordPress group holds the shortcode element; the language element belongs with it.
				if ( in_array( 'WPCustomShortcode', $names, true ) ) {
					$target = $group_index;
				}
			}

			if ( null === $target ) {
				$keys   = array_keys( $tab['elements'] );
				$target = end( $keys );
			}

			$config['ui']['leftSidebar']['topTabsOrder'][ $tab_index ]['elements'][ $target ]['moduleNames'][] = 'Translation';
		}

		return $config;
	}

	/**
	 * Answers the placeholders of Brizy's language elements before Brizy's own provider.
	 *
	 * @param mixed $providers Brizy placeholder providers.
	 * @return mixed
	 */
	public function add_placeholder_provider( $providers ) {
		if ( ! is_array( $providers ) || ! class_exists( '\Brizy_Content_Providers_AbstractProvider' ) || ! class_exists( '\Brizy_Content_Placeholders_Simple' ) ) {
			return $providers;
		}

		array_unshift(
			$providers,
			new BrizyPlaceholderProvider( array( $this, 'render_switcher' ), array( $this, 'render_menu' ) )
		);

		return $providers;
	}

	/**
	 * Renders Brizy's Translation element with the site's languages.
	 *
	 * Brizy's script turns the select into the element's dropdown, with each
	 * option's flag and link; the options are the switcher's own items, so the
	 * links lead to this page's translations and follow the switcher settings.
	 *
	 * @param array<string, mixed> $attributes Placeholder attributes: `namedisplay` is `full` or `code`.
	 * @return string
	 */
	public function render_switcher( array $attributes ) {
		if ( null === $this->switcher || ! $this->switcher->is_available() ) {
			return '';
		}

		$show_code = isset( $attributes['namedisplay'] ) && 'code' === $attributes['namedisplay'];
		$options   = '';
		// Brizy's element shows or hides the flags itself, so each option carries one.
		$items = $this->switcher->get_items(
			array(
				'hide_current' => false,
				'show_flags'   => true,
			)
		);

		foreach ( $items as $item ) {
			$language = isset( $item['language'] ) && is_array( $item['language'] ) ? $item['language'] : array();
			$url      = isset( $item['url'] ) ? (string) $item['url'] : '';
			$code     = $this->language_code( $language );

			if ( '' === $code || ( '' === $url && empty( $item['current'] ) ) ) {
				continue;
			}

			$options .= sprintf(
				'<option value="%1$s" data-href="%2$s" data-flag="%3$s"%4$s>%5$s</option>',
				esc_attr( $code ),
				esc_url( $url ),
				esc_url( isset( $item['flag_url'] ) ? (string) $item['flag_url'] : '' ),
				empty( $item['current'] ) ? '' : ' selected',
				esc_html( $show_code ? strtoupper( $code ) : $this->language_name( $language, $item ) )
			);
		}

		if ( '' === $options ) {
			return '';
		}

		$args = $this->switcher->normalize_args();

		return '<select class="brz-select" aria-label="' . esc_attr( (string) $args['aria_label'] ) . '">' . $options . '</select>';
	}

	/**
	 * Returns the short code a language is shown by: its URL slug, else its language code.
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
	 * Returns the name a language is listed by: its own name, else the switcher label.
	 *
	 * @param array<string, mixed> $language Language record.
	 * @param array<string, mixed> $item     Switcher item.
	 * @return string
	 */
	private function language_name( array $language, array $item ) {
		if ( isset( $language['native_name'] ) && is_scalar( $language['native_name'] ) && '' !== (string) $language['native_name'] ) {
			return (string) $language['native_name'];
		}

		return isset( $item['label'] ) && is_scalar( $item['label'] ) ? (string) $item['label'] : $this->language_code( $language );
	}

	/**
	 * Renders Brizy's WordPress menu element with the visitor's menu.
	 *
	 * The element names a menu by its slug; the menu shown is that menu's
	 * translation into the visitor's language when there is one.
	 *
	 * @param array<string, mixed> $attributes Placeholder attributes: `menuId` names the menu.
	 * @return string
	 */
	public function render_menu( array $attributes ) {
		$menu = isset( $attributes['menuId'] ) && is_scalar( $attributes['menuId'] ) ? (string) $attributes['menuId'] : '';

		if ( '' === $menu ) {
			return '';
		}

		$object = wp_get_nav_menu_object( $menu );

		if ( $object && $this->resolving_for_visitor() ) {
			$translation = $this->menu_translation( absint( $object->term_id ), $this->current_language_id() );

			if ( 0 < $translation ) {
				$menu = $translation;
			}
		}

		$html = wp_nav_menu(
			array(
				'menu' => $menu,
				'echo' => false,
			)
		);

		return is_string( $html ) ? $html : '';
	}

	/**
	 * Prepares a design written by machine translation or from a translation file.
	 *
	 * Such a design is the source's with translated texts, so it names the
	 * source's placed global blocks and menus again; they are pointed at the
	 * translation's language, and the post is compiled again so the page
	 * shows the translated texts.
	 *
	 * @param int   $target_id Translated post identifier.
	 * @param int   $source_id Source post identifier.
	 * @param mixed $language  Target language record.
	 * @return void
	 */
	public function localize_written_design( $target_id, $source_id, $language ) {
		$target_id   = absint( $target_id );
		$language_id = is_array( $language ) && isset( $language['id'] ) ? (string) $language['id'] : '';

		if ( '' === $language_id || ! BrizyData::uses_brizy( $target_id ) || ! BrizyData::uses_brizy( absint( $source_id ) ) ) {
			return;
		}

		$this->localize_placed_blocks( $target_id, $language_id );
		$this->localize_menus( $target_id, $language_id );

		BrizyData::mark_for_compile( $target_id );
	}

	/**
	 * Points a post's Menu elements at the menus of its language.
	 *
	 * @param int    $post_id     Post identifier.
	 * @param string $language_id Language of the post.
	 * @return bool Whether a menu changed.
	 */
	private function localize_menus( $post_id, $language_id ) {
		/**
		 * Filters whether a translation's Brizy Menu elements are pointed at the menus of its language.
		 *
		 * @param bool   $localize    Whether menus are localized.
		 * @param int    $post_id     Translated post identifier.
		 * @param string $language_id Language of the translation.
		 */
		if ( null === $this->menus || ! apply_filters( 'shapetranslate_brizy_localize_menus', true, $post_id, $language_id ) ) {
			return false;
		}

		$tree = BrizyData::editor_tree( $post_id );

		if ( null === $tree ) {
			return false;
		}

		$changed = false;
		$tree    = BrizyData::replace_menus(
			$tree,
			function ( $uid ) use ( $language_id ) {
				$menu_id     = BrizyData::menu_by_uid( $uid );
				$translation = 0 < $menu_id ? $this->menu_translation( $menu_id, $language_id ) : 0;

				return 0 < $translation ? BrizyData::menu_uid( $translation ) : $uid;
			},
			$changed
		);

		if ( ! $changed ) {
			return false;
		}

		BrizyData::save_editor_tree( $post_id, $tree );
		$this->recompiled[ $post_id ] = true;

		return true;
	}

	/**
	 * Returns a menu's counterpart in a language, or zero.
	 *
	 * The menu translated from it when menus have translations; otherwise the
	 * menu given the same theme location in that language.
	 *
	 * @param int    $menu_id     Navigation menu term identifier.
	 * @param string $language_id Language identifier.
	 * @return int
	 */
	private function menu_translation( $menu_id, $language_id ) {
		if ( null === $this->menus || '' === $language_id ) {
			return 0;
		}

		$own     = $this->menus->get_menu_language_id( $menu_id );
		$default = $this->url_manager->get_default_language();
		$default = is_array( $default ) && isset( $default['id'] ) ? (string) $default['id'] : '';
		$own     = '' === $own ? $default : $own;

		if ( $own === $language_id ) {
			return 0;
		}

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
	 * Declares Brizy's global blocks, popups and templates as translatable.
	 *
	 * @param mixed $post_types Post type names.
	 * @return mixed
	 */
	public function declare_post_types( $post_types ) {
		if ( ! is_array( $post_types ) ) {
			return $post_types;
		}

		return array_values( array_unique( array_merge( $post_types, BrizyData::post_types() ) ) );
	}

	/**
	 * Turns translation on for Brizy's global blocks, popups and templates.
	 *
	 * Until they are translatable they carry no language, so there would be no
	 * German popup to choose. A site that keeps one set for every language
	 * says so through the filter below.
	 *
	 * @param mixed $settings Normalized ShapeTranslate configuration.
	 * @return mixed
	 */
	public function enable_translation( $settings ) {
		if ( ! is_array( $settings ) ) {
			return $settings;
		}

		/**
		 * Filters whether Brizy global blocks, popups and templates are translated.
		 *
		 * @param bool $translate Whether they are translatable.
		 */
		if ( ! apply_filters( 'shapetranslate_brizy_translate_templates', true ) ) {
			return $settings;
		}

		$content    = isset( $settings['content'] ) && is_array( $settings['content'] ) ? $settings['content'] : array();
		$post_types = isset( $content['post_types'] ) && is_array( $content['post_types'] ) ? $content['post_types'] : array();
		$missing    = array_diff( BrizyData::post_types(), $post_types );

		if ( empty( $missing ) ) {
			return $settings;
		}

		$content['post_types'] = array_values( array_merge( $post_types, $missing ) );
		$settings['content']   = $content;

		return $settings;
	}

	/**
	 * Keeps every language's Brizy entities among the candidates.
	 *
	 * Narrowed to the visitor's language, a page in a language nobody
	 * translated the popup into would get no popup, and a global block placed
	 * by the source page's identifier would vanish. The choice by language is
	 * made in answer_in_visitor_language() instead.
	 *
	 * @param mixed $filter Whether the query is narrowed to one language.
	 * @param mixed $query  Query about to run.
	 * @return mixed
	 */
	public function keep_all_languages( $filter, $query ) {
		return $query instanceof WP_Query && $this->reads_only_brizy_types( $query ) ? false : $filter;
	}

	/**
	 * Copies the Brizy design into a new translation and never synchronizes it.
	 *
	 * Brizy's keys do not start with an underscore, so the generic custom
	 * field copy would otherwise pick them up, and synchronization would write
	 * the source language's design over every translation.
	 *
	 * @param mixed $keys      Meta keys the engine will write.
	 * @param bool  $sync      True for synchronization, false for the one-time copy.
	 * @param int   $source_id Source post identifier.
	 * @return mixed
	 */
	public function filter_meta_keys( $keys, $sync, $source_id ) {
		if ( ! is_array( $keys ) ) {
			return $keys;
		}

		$keys = array_values(
			array_filter(
				$keys,
				static function ( $meta_key ) {
					return ! BrizyData::is_design_meta_key( $meta_key );
				}
			)
		);

		$source_id = absint( $source_id );

		if ( $sync || ! BrizyData::uses_brizy( $source_id ) ) {
			return $keys;
		}

		$keys = array_merge( $keys, BrizyData::copied_meta_keys( $source_id ) );

		// Brizy pages run on its own page template; without it the copy renders in the theme's.
		if ( metadata_exists( 'post', $source_id, '_wp_page_template' ) ) {
			$keys[] = '_wp_page_template';
		}

		return array_values( array_unique( $keys ) );
	}

	/**
	 * Gives the copy its own Brizy identifier.
	 *
	 * Brizy finds global blocks, and the assets of every entity, by this
	 * identifier; two posts sharing one would be one block to Brizy.
	 *
	 * @param mixed  $value       Stored meta value.
	 * @param string $meta_key    Meta key.
	 * @param string $language_id Target language identifier.
	 * @param int    $source_id   Source post identifier.
	 * @param int    $target_id   Target post identifier.
	 * @return mixed
	 */
	public function translate_meta_value( $value, $meta_key, $language_id = '', $source_id = 0, $target_id = 0 ) {
		if ( in_array( $meta_key, BrizyData::RULE_META_KEYS, true ) && is_string( $language_id ) && '' !== $language_id ) {
			return BrizyData::localize_rules(
				$value,
				function ( $post_id ) use ( $language_id ) {
					return absint( $this->post_translations->get_translation( $post_id, $language_id ) );
				},
				function ( $term_id, $taxonomy ) use ( $language_id ) {
					return taxonomy_exists( $taxonomy ) ? absint( $this->term_translations->get_translation( $term_id, $taxonomy, $language_id ) ) : 0;
				}
			);
		}

		if ( BrizyData::UID_META_KEY !== $meta_key || 1 > absint( $target_id ) ) {
			return $value;
		}

		return BrizyData::new_uid( absint( $target_id ) );
	}

	/**
	 * Gives a new translation its own copies of the global blocks it shows.
	 *
	 * Brizy shows a global block on a page in two ways: by display rules
	 * ("Make it Global" in the editor) or placed by its identifier. Either way
	 * the German page's editor would show, and save into, the English block.
	 * Each such block gets a translation in the new language (an existing one
	 * is reused); its copied rules then name the German page, and a placed
	 * block's identifier is pointed at it. A new block translation takes the
	 * source block's status, so the German page shows it right away, just as
	 * the copied design shows the English block until it is translated.
	 *
	 * @param int   $new_post_id Translated post identifier.
	 * @param int   $source_id   Source post identifier.
	 * @param mixed $language    Target language record.
	 * @return void
	 */
	public function localize_global_blocks( $new_post_id, $source_id, $language ) {
		$new_post_id = absint( $new_post_id );
		$source_id   = absint( $source_id );
		$language_id = is_array( $language ) && isset( $language['id'] ) ? (string) $language['id'] : '';

		if ( '' === $language_id || ! BrizyData::uses_brizy( $new_post_id ) ) {
			return;
		}

		$blocks = array();

		if (
			! isset( $this->localizing[ $source_id ] )
			/**
			 * Filters whether a new translation gets its own copies of the global blocks it places.
			 *
			 * @param bool $localize    Whether placed blocks are translated along with the post.
			 * @param int  $new_post_id Translated post identifier.
			 * @param int  $source_id   Source post identifier.
			 */
			&& apply_filters( 'shapetranslate_brizy_localize_global_blocks', true, $new_post_id, $source_id )
		) {
			// A block placing itself, directly or through another block, must not loop.
			$this->localizing[ $source_id ] = true;

			try {
				// Rule-shown blocks: only pages and posts are matched, not other blocks or templates.
				if ( ! in_array( get_post_type( $source_id ), BrizyData::post_types(), true ) ) {
					foreach ( $this->source_language_blocks( BrizyData::rule_matched_blocks( $source_id ), $source_id ) as $block_id ) {
						$blocks[] = $this->block_translation( $block_id, $language_id );
					}
				}

				$blocks = array_merge( $blocks, $this->localize_placed_blocks( $new_post_id, $language_id ) );
			} finally {
				unset( $this->localizing[ $source_id ] );
			}
		}

		$changed = $this->localize_menus( $new_post_id, $language_id );

		// Brizy compiles a global block along with a page that shows it.
		foreach ( $blocks as $block_id ) {
			$changed = $changed || isset( $this->recompiled[ $block_id ] );
		}

		if ( $changed ) {
			BrizyData::mark_for_compile( $new_post_id );
		}
	}

	/**
	 * Points the global blocks a post places at their translations in its language.
	 *
	 * A missing translation is created, as for blocks shown by rules.
	 *
	 * @param int    $post_id     Post identifier.
	 * @param string $language_id Language of the post.
	 * @return int[] Block translations the post now places.
	 */
	private function localize_placed_blocks( $post_id, $language_id ) {
		$map    = array();
		$blocks = array();

		foreach ( BrizyData::placed_block_uids( $post_id ) as $uid ) {
			$translation = $this->block_translation( $this->find_by_uid( $uid ), $language_id );
			$new_uid     = 0 < $translation ? get_post_meta( $translation, BrizyData::UID_META_KEY, true ) : '';

			if ( is_string( $new_uid ) && '' !== $new_uid && $new_uid !== $uid ) {
				$map[ $uid ] = $new_uid;
				$blocks[]    = $translation;
			}
		}

		if ( ! empty( $map ) ) {
			BrizyData::replace_placed_blocks( $post_id, $map );
		}

		return $blocks;
	}

	/**
	 * Whether a translation is being created or set up right now.
	 *
	 * The post is inserted inside the translation manager's own flag, but its
	 * meta is copied and its global blocks localized afterwards, on
	 * `shapetranslate_translation_created`. Rules read then must be the stored
	 * ones, or the copy would store widened rules.
	 *
	 * @return bool
	 */
	private function creating_translation() {
		return $this->post_translations->is_creating_translation()
			|| doing_action( 'shapetranslate_translation_created' );
	}

	/**
	 * Keeps one block per translation group: the version in the source post's language.
	 *
	 * An "all pages" block matches in every language, so the matched list holds
	 * the English header and its German and Bengali translations alike. A new
	 * translation of an English page must be copied from the English header,
	 * not from whichever translation was listed first. A group with no version
	 * in that language falls back to its source block.
	 *
	 * @param int[] $block_ids Matched global blocks.
	 * @param int   $source_id Post the translation is made from.
	 * @return int[]
	 */
	private function source_language_blocks( array $block_ids, $source_id ) {
		$source_language = $this->post_translations->get_post_language_id( absint( $source_id ) );
		$chosen          = array();

		foreach ( $block_ids as $block_id ) {
			$block_id = absint( $block_id );
			$group    = (string) $this->post_translations->get_group_id( $block_id );
			$key      = '' === $group ? 'post-' . $block_id : $group;

			if ( isset( $chosen[ $key ] ) ) {
				continue;
			}

			$pick = '' === $source_language ? 0 : absint( $this->post_translations->get_translation( $block_id, $source_language ) );

			if ( 1 > $pick ) {
				$pick = absint( $this->post_translations->get_source_post_id( $block_id ) );
			}

			$chosen[ $key ] = 0 < $pick ? $pick : $block_id;
		}

		return array_values( array_unique( $chosen ) );
	}

	/**
	 * Returns a global block's translation, creating it when missing.
	 *
	 * @param int    $block_id    Global block identifier.
	 * @param string $language_id Target language identifier.
	 * @return int Translation identifier, or zero when the block is already in that language or cannot be translated.
	 */
	private function block_translation( $block_id, $language_id ) {
		$block_id = absint( $block_id );

		if ( 1 > $block_id || $this->post_translations->get_post_language_id( $block_id ) === $language_id ) {
			return 0;
		}

		$translation = absint( $this->post_translations->get_translation( $block_id, $language_id ) );

		if ( 0 < $translation ) {
			return $translation;
		}

		$created = $this->post_translations->create_translation( $block_id, $language_id );

		if ( is_wp_error( $created ) || 1 > absint( $created ) ) {
			return 0;
		}

		$translation = absint( $created );
		$status      = get_post_status( $block_id );

		if ( in_array( $status, array( 'publish', 'private' ), true ) ) {
			wp_update_post(
				array(
					'ID'          => $translation,
					'post_status' => $status,
				)
			);
		}

		return $translation;
	}

	/**
	 * Lists in the Brizy editor only the global blocks of the edited page's language.
	 *
	 * The editor shows every block whose rules match the page. An "all pages"
	 * header and its German translation would both match, and the German page
	 * would show two headers. Per translation group only the best entry for the
	 * page's language is kept, the same choice a visitor gets.
	 *
	 * @param mixed $config  Brizy editor configuration.
	 * @param mixed $context Configuration context.
	 * @return mixed
	 */
	public function editor_blocks_in_page_language( $config, $context ) {
		if (
			! is_array( $config )
			|| empty( $config['globalBlocks'] )
			|| ! is_array( $config['globalBlocks'] )
			|| ! class_exists( '\Brizy_Editor_Editor_Editor' )
			|| \Brizy_Editor_Editor_Editor::EDITOR_CONTEXT !== $context
			|| ! isset( $config['wp']['page'] )
		) {
			return $config;
		}

		$language_id = $this->post_translations->get_post_language_id( absint( $config['wp']['page'] ) );

		if ( '' === $language_id ) {
			return $config;
		}

		$excluded = $this->excluded_ids( BrizyData::GLOBAL_BLOCK_POST_TYPE, $language_id, true );

		if ( empty( $excluded ) ) {
			return $config;
		}

		$blocks = array();

		foreach ( $config['globalBlocks'] as $block ) {
			$block_id = is_array( $block ) && isset( $block['id'] ) ? absint( $block['id'] ) : 0;

			if ( 0 === $block_id && is_array( $block ) && isset( $block['uid'] ) && is_string( $block['uid'] ) ) {
				$block_id = $this->find_by_uid( $block['uid'] );
			}

			if ( ! in_array( $block_id, $excluded, true ) ) {
				$blocks[] = $block;
			}
		}

		$config['globalBlocks'] = $blocks;

		return $config;
	}

	/**
	 * Answers Brizy's entity lookups in the visitor's language.
	 *
	 * A lookup by `brizy_post_uid` is pointed at the published translation of
	 * that global block. A listing of templates, popups or global blocks
	 * loses every entry whose translation group already has a better one: the
	 * visitor's language first, then the default language, then the source.
	 *
	 * @param mixed $query Query about to run.
	 * @return void
	 */
	public function answer_in_visitor_language( $query ) {
		if (
			! $query instanceof WP_Query
			|| $query->get( self::INTERNAL_QUERY_VAR )
			|| $this->creating_translation()
			|| ! $this->resolving_for_visitor()
			|| ! $this->reads_only_brizy_types( $query )
		) {
			return;
		}

		$language_id = $this->current_language_id();

		if ( '' === $language_id ) {
			return;
		}

		$meta_value = $query->get( 'meta_value' );

		if ( BrizyData::UID_META_KEY === $query->get( 'meta_key' ) ) {
			if ( is_string( $meta_value ) && '' !== $meta_value ) {
				$query->set( 'meta_value', $this->resolve_uid( $meta_value, $language_id ) );
			}

			return;
		}

		$excluded = array();

		foreach ( $this->query_post_types( $query ) as $post_type ) {
			$excluded = array_merge( $excluded, $this->excluded_ids( $post_type, $language_id ) );
		}

		if ( empty( $excluded ) ) {
			return;
		}

		$not_in = array_map( 'absint', (array) $query->get( 'post__not_in' ) );
		$query->set( 'post__not_in', array_values( array_unique( array_merge( $not_in, $excluded ) ) ) );
	}

	/**
	 * Lets a rule naming a page, post or term match its translations too.
	 *
	 * A copied popup keeps "show on About" pointing at the English page; read
	 * for a visitor, the rule also names "Über uns". Stored rules are left as
	 * they are.
	 *
	 * @param mixed  $value     Short-circuit value, null to read normally.
	 * @param int    $object_id Post identifier.
	 * @param string $meta_key  Meta key.
	 * @param bool   $single    Whether one value is requested.
	 * @return mixed
	 */
	public function widen_rules( $value, $object_id, $meta_key, $single ) {
		if (
			null !== $value
			|| $this->reading_rules
			|| ! in_array( $meta_key, BrizyData::RULE_META_KEYS, true )
			// Only while a page is built: a copy made now must store the rules as they are.
			|| ! did_action( 'wp' )
			|| $this->creating_translation()
			|| ! $this->resolving_for_visitor()
		) {
			return $value;
		}

		$this->reading_rules = true;

		try {
			$stored = get_post_meta( absint( $object_id ), $meta_key, false );
		} finally {
			$this->reading_rules = false;
		}

		if ( ! is_array( $stored ) || empty( $stored ) ) {
			return $value;
		}

		$post_mapper = function ( $post_id ) {
			return array_values( array_map( 'absint', $this->post_translations->get_translations( $post_id ) ) );
		};
		$term_mapper = function ( $term_id, $taxonomy ) {
			return taxonomy_exists( $taxonomy )
				? array_values( array_map( 'absint', $this->term_translations->get_translations( $term_id, $taxonomy ) ) )
				: array();
		};

		$widened = array();

		foreach ( $stored as $rules ) {
			$widened[] = BrizyData::widen_rules( $rules, $post_mapper, $term_mapper );
		}

		// WordPress hands back the first element when one value was asked for.
		return $single ? array( $widened[0] ) : $widened;
	}

	/**
	 * Returns the identifier of the global block to render for a visitor.
	 *
	 * @param string $uid         Identifier stored in the page.
	 * @param string $language_id Visitor's language identifier.
	 * @return string
	 */
	private function resolve_uid( $uid, $language_id ) {
		if ( isset( $this->resolved_uids[ $uid ] ) ) {
			return $this->resolved_uids[ $uid ];
		}

		$resolved = $uid;
		$block_id = $this->find_by_uid( $uid );

		if ( 0 < $block_id ) {
			$translation = $this->post_translations->get_translation( $block_id, $language_id );

			if ( 0 < $translation && $translation !== $block_id && 'publish' === get_post_status( $translation ) ) {
				$translated_uid = get_post_meta( $translation, BrizyData::UID_META_KEY, true );

				if ( is_string( $translated_uid ) && '' !== $translated_uid ) {
					$resolved = $translated_uid;
				}
			}
		}

		/**
		 * Filters the global block Brizy renders for a visitor.
		 *
		 * @param string $resolved    Identifier of the block that will be rendered.
		 * @param string $uid         Identifier stored in the page.
		 * @param string $language_id Visitor's language identifier.
		 */
		$filtered = apply_filters( 'shapetranslate_brizy_block_uid', $resolved, $uid, $language_id );

		$this->resolved_uids[ $uid ] = is_string( $filtered ) && '' !== $filtered ? $filtered : $resolved;

		return $this->resolved_uids[ $uid ];
	}

	/**
	 * Finds the global block that carries an identifier.
	 *
	 * The newest block wins. Identifiers are compared here rather than in the
	 * query, as the meta table has no index on its values; the blocks' meta is
	 * read in one go, and the language choice and Brizy need it anyway.
	 *
	 * @param string $uid Brizy identifier.
	 * @return int Post ID, or zero.
	 */
	private function find_by_uid( $uid ) {
		$ids = get_posts(
			array(
				'post_type'                           => BrizyData::GLOBAL_BLOCK_POST_TYPE,
				'post_status'                         => 'any',
				'numberposts'                         => -1,
				'orderby'                             => 'ID',
				'order'                               => 'DESC',
				'fields'                              => 'ids',
				'no_found_rows'                       => true,
				'shapetranslate_skip_language_filter' => true,
				self::INTERNAL_QUERY_VAR              => true,
			)
		);

		$ids = array_map( 'absint', $ids );

		update_postmeta_cache( $ids );

		foreach ( $ids as $post_id ) {
			if ( in_array( (string) $uid, get_post_meta( $post_id, BrizyData::UID_META_KEY, false ), true ) ) {
				return $post_id;
			}
		}

		return 0;
	}

	/**
	 * Returns the entries of one post type that lose to another entry of their group.
	 *
	 * Visitors see only published entries. The editor also lists drafts, so
	 * there a draft in another language must lose to the page's language too.
	 *
	 * @param string $post_type   Brizy post type.
	 * @param string $language_id Visitor's language identifier.
	 * @param bool   $with_drafts Whether unpublished entries take part as well.
	 * @return int[]
	 */
	private function excluded_ids( $post_type, $language_id, $with_drafts = false ) {
		$cache_key = $post_type . '|' . $language_id . '|' . ( $with_drafts ? 'all' : 'publish' );

		if ( isset( $this->excluded[ $cache_key ] ) ) {
			return $this->excluded[ $cache_key ];
		}

		$ids = get_posts(
			array(
				'post_type'                           => $post_type,
				'post_status'                         => $with_drafts ? array( 'publish', 'future', 'draft', 'pending', 'private' ) : 'publish',
				'numberposts'                         => -1,
				'orderby'                             => 'ID',
				'order'                               => 'ASC',
				'fields'                              => 'ids',
				'no_found_rows'                       => true,
				'shapetranslate_skip_language_filter' => true,
				self::INTERNAL_QUERY_VAR              => true,
			)
		);

		$default = $this->url_manager->get_default_language();
		$default = is_array( $default ) && isset( $default['id'] ) ? (string) $default['id'] : '';
		$best    = array();
		$ranks   = array();
		$all     = array();

		foreach ( (array) $ids as $post_id ) {
			$post_id = absint( $post_id );
			$group   = (string) $this->post_translations->get_group_id( $post_id );

			if ( '' === $group ) {
				continue;
			}

			// 3 = visitor's language, 2 = default language, 1 = the group's source, 0 = any other.
			$own  = $this->post_translations->get_post_language_id( $post_id );
			$rank = 0;

			if ( '' !== $own && $own === $language_id ) {
				$rank = 3;
			} elseif ( '' !== $own && $own === $default ) {
				$rank = 2;
			} elseif ( absint( $this->post_translations->get_source_post_id( $post_id ) ) === $post_id ) {
				$rank = 1;
			}

			$all[ $group ][] = $post_id;

			if ( ! isset( $ranks[ $group ] ) || $rank > $ranks[ $group ] ) {
				$ranks[ $group ] = $rank;
				$best[ $group ]  = $post_id;
			}
		}

		$excluded = array();

		foreach ( $all as $group => $members ) {
			foreach ( $members as $post_id ) {
				if ( $post_id !== $best[ $group ] ) {
					$excluded[] = $post_id;
				}
			}
		}

		$this->excluded[ $cache_key ] = $excluded;

		return $excluded;
	}

	/**
	 * Whether a query reads Brizy's translated post types and nothing else.
	 *
	 * @param WP_Query $query Query object.
	 * @return bool
	 */
	private function reads_only_brizy_types( WP_Query $query ) {
		$post_types = $this->query_post_types( $query );

		return ! empty( $post_types ) && array() === array_diff( $post_types, BrizyData::post_types() );
	}

	/**
	 * Returns the post types a query names.
	 *
	 * @param WP_Query $query Query object.
	 * @return string[]
	 */
	private function query_post_types( WP_Query $query ) {
		return array_values( array_unique( array_filter( (array) $query->get( 'post_type' ), 'is_string' ) ) );
	}

	/**
	 * Whether the current request builds a page for a visitor.
	 *
	 * The administration, the Brizy editor and its compiler must see exactly
	 * what is stored.
	 *
	 * @return bool
	 */
	private function resolving_for_visitor() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}

		return ! ( class_exists( '\Brizy_Public_Main' ) && \Brizy_Public_Main::is_editing() );
	}

	/**
	 * Returns the language identifier of the current request.
	 *
	 * @return string
	 */
	private function current_language_id() {
		$language = $this->url_manager->get_current_language();

		return is_array( $language ) && isset( $language['id'] ) ? (string) $language['id'] : '';
	}
}
