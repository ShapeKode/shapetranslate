<?php
/**
 * Hestia theme compatibility.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Hestia;

use ShapeTranslate\Contracts\ModuleInterface;
use ShapeTranslate\Routing\LanguageUrlManager;
use ShapeTranslate\StringTranslation\RegisteredStringValidator;
use ShapeTranslate\StringTranslation\StringManager;

defined( 'ABSPATH' ) || exit;

/**
 * Translates what Hestia keeps in its Customizer settings.
 *
 * Hestia ships no wpml-config.xml, so nothing about it is translatable until it
 * is declared here, for the active (child) theme, in the group `themes/hestia`
 * (or `themes/hestia-pro` for the Pro edition, which uses the same settings):
 *
 * - the front page sections: the big title, every section title and subtitle,
 *   the ribbon, the contact area and form shortcode, and the pricing tables;
 * - the footer credits, the blog "Read more" text and the scroll to top label;
 * - the repeaters behind the slider, features, team, testimonials and clients
 *   bar. Each is one JSON string, so the module decodes it and registers every
 *   text of every item as its own string, keyed by the item's id: reordering
 *   the items in the Customizer keeps their translations.
 *
 * The about section shows the front page's own content, which is translated
 * with the page. Links that name a page of the site lead to that page's
 * translation, unless a translator gave the link a different address. The
 * Customizer keeps showing the stored values.
 *
 * The texts are resolved here rather than through the shared option
 * translator. That translator files every key of an option under the group of
 * whoever declared the option first, and plugins such as BetterDocs declare
 * `theme_mods_*` in their wpml-config.xml. Hestia's texts would then be listed
 * under that plugin and, since a string's id is built from its group, lose
 * their translations the day that plugin is switched off.
 */
final class HestiaModule implements ModuleInterface {

	/**
	 * Theme mods that hold text.
	 *
	 * @var array<int, string>
	 */
	const TEXT_SETTINGS = array(
		// Big title section.
		'hestia_big_title_title',
		'hestia_big_title_text',
		'hestia_big_title_button_text',
		'hestia_big_title_button_link',
		// Section titles and subtitles.
		'hestia_features_title',
		'hestia_features_subtitle',
		'hestia_portfolio_title',
		'hestia_portfolio_subtitle',
		'hestia_team_title',
		'hestia_team_subtitle',
		'hestia_pricing_title',
		'hestia_pricing_subtitle',
		'hestia_testimonials_title',
		'hestia_testimonials_subtitle',
		'hestia_subscribe_title',
		'hestia_subscribe_subtitle',
		'hestia_blog_title',
		'hestia_blog_subtitle',
		'hestia_contact_title',
		'hestia_contact_subtitle',
		// Ribbon section.
		'hestia_ribbon_text',
		'hestia_ribbon_button_text',
		'hestia_ribbon_button_url',
		// Contact section.
		'hestia_contact_area_title',
		'hestia_contact_content_new',
		'hestia_contact_form_shortcode',
		// Pricing tables.
		'hestia_pricing_table_*_title',
		'hestia_pricing_table_*_price',
		'hestia_pricing_table_*_features',
		'hestia_pricing_table_*_text',
		'hestia_pricing_table_*_link',
		// Footer and blog.
		'hestia_general_credits',
		'hestia_blog_read_more',
		'hestia_scroll_to_top_label',
	);

	/**
	 * Theme mods that hold markup, as patterns.
	 *
	 * Hestia saves these through wp_kses_post() and prints them the same way, so
	 * a plain-text string would strip the markup they are allowed to keep.
	 *
	 * @var array<int, string>
	 */
	const HTML_PATTERNS = array(
		'/^hestia_[a-z_]+_(title|subtitle)$/',
		'/^hestia_big_title_text$/',
		'/^hestia_ribbon_text$/',
		'/^hestia_contact_content_new$/',
		'/^hestia_pricing_table_[a-z]+_(price|features)$/',
		'/^hestia_general_credits$/',
	);

	/**
	 * Theme mods that hold a link, as a pattern.
	 *
	 * @var string
	 */
	const LINK_PATTERN = '/^(hestia_big_title_button_link|hestia_ribbon_button_url|hestia_pricing_table_[a-z]+_link)$/';

	/**
	 * Repeater theme mods, each a JSON list of items.
	 *
	 * @var array<int, string>
	 */
	const REPEATERS = array(
		'hestia_slider_content',
		'hestia_features_content',
		'hestia_team_content',
		'hestia_testimonials_content',
		'hestia_clients_bar_content',
	);

	/**
	 * Item fields of a repeater that hold text.
	 *
	 * @var array<int, string>
	 */
	const REPEATER_TEXT_FIELDS = array( 'title', 'subtitle', 'text', 'text2', 'shortcode' );

	/**
	 * Item fields of a repeater that hold a link.
	 *
	 * @var array<int, string>
	 */
	const REPEATER_LINK_FIELDS = array( 'link', 'link2' );

	/**
	 * Longest string key the string repository accepts.
	 *
	 * @var int
	 */
	const MAX_KEY_LENGTH = 191;

	/**
	 * Language URL service.
	 *
	 * @var LanguageUrlManager
	 */
	private $url_manager;

	/**
	 * Registered string service.
	 *
	 * @var StringManager
	 */
	private $strings;

	/**
	 * Stored addresses of the links, before any translation.
	 *
	 * @var array<string, string>
	 */
	private $stored_links = array();

	/**
	 * Localized addresses, keyed by language and stored address.
	 *
	 * Every read of a theme mod reads the whole option, so each address is
	 * looked up once a request.
	 *
	 * @var array<string, string>
	 */
	private $localized = array();

	/**
	 * Translated values, keyed by language, theme mod and stored value.
	 *
	 * Every get_theme_mod() call reads the whole option, so each value is
	 * resolved once a request.
	 *
	 * @var array<string, string>
	 */
	private $resolved = array();

	/**
	 * Patterns of the translatable theme mods, once worked out.
	 *
	 * @var array<int, string>|null
	 */
	private $patterns = null;

	/**
	 * Values shown in place of the stored ones this request, by theme mod.
	 *
	 * @var array<string, array{stored: string, shown: string}>
	 */
	private $shown = array();

	/**
	 * Whether texts are being translated, so a read of the option it causes is left alone.
	 *
	 * @var bool
	 */
	private $translating = false;

	/**
	 * Constructor.
	 *
	 * @param LanguageUrlManager $url_manager Language URL service.
	 * @param StringManager      $strings     Registered string service.
	 */
	public function __construct( LanguageUrlManager $url_manager, StringManager $strings ) {
		$this->url_manager = $url_manager;
		$this->strings     = $strings;
	}

	/**
	 * Reports whether Hestia (or Hestia Pro) is the active theme, or the parent of it.
	 *
	 * @return bool
	 */
	public static function is_active() {
		/**
		 * Filters whether the Hestia integration runs.
		 *
		 * @param bool $active Whether Hestia is the active (parent) theme.
		 */
		return (bool) apply_filters( 'shapetranslate_hestia_active', in_array( get_template(), array( 'hestia', 'hestia-pro' ), true ) );
	}

	/**
	 * Returns the option Hestia's theme mods are stored in.
	 *
	 * @return string
	 */
	public static function option_name() {
		return 'theme_mods_' . get_stylesheet();
	}

	/**
	 * Returns the string group of Hestia's texts.
	 *
	 * @return string
	 */
	public static function group() {
		return 'themes/' . get_template();
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		if ( ! self::is_active() ) {
			return;
		}

		add_filter( 'shapetranslate_string_format', array( $this, 'declare_html_strings' ), 10, 3 );
		add_filter( 'shapetranslate_translate_option', array( $this, 'keep_customizer_values' ), 20, 2 );

		add_filter( 'option_' . self::option_name(), array( $this, 'remember_links' ), 9 );
		add_filter( 'option_' . self::option_name(), array( $this, 'translate_texts' ), 10 );
		add_filter( 'option_' . self::option_name(), array( $this, 'localize_links' ), 11 );

		// set_theme_mod() saves every theme mod it read, translations included.
		add_filter( 'pre_update_option_' . self::option_name(), array( $this, 'keep_stored_texts' ), 5 );
	}

	/**
	 * Stores Hestia's markup settings and repeater texts as HTML strings.
	 *
	 * @param mixed  $format Format.
	 * @param string $group  String group.
	 * @param string $key    String key.
	 * @return mixed
	 */
	public function declare_html_strings( $format, $group = '', $key = '' ) {
		if ( self::group() !== $group ) {
			return $format;
		}

		$parts = explode( '.', (string) $key );

		if ( 2 > count( $parts ) || self::option_name() !== $parts[0] ) {
			return $format;
		}

		// A repeater item's text: theme_mods_x.<repeater>.<item>.<field>.
		if ( in_array( $parts[1], self::REPEATERS, true ) ) {
			return 4 === count( $parts ) && in_array( $parts[3], self::REPEATER_TEXT_FIELDS, true ) ? RegisteredStringValidator::FORMAT_HTML : $format;
		}

		if ( 2 !== count( $parts ) ) {
			return $format;
		}

		foreach ( self::HTML_PATTERNS as $pattern ) {
			if ( 1 === preg_match( $pattern, $parts[1] ) ) {
				return RegisteredStringValidator::FORMAT_HTML;
			}
		}

		return $format;
	}

	/**
	 * Shows the stored settings in the Customizer.
	 *
	 * @param bool   $translate Whether the option is translated.
	 * @param string $option    Option name.
	 * @return bool
	 */
	public function keep_customizer_values( $translate, $option = '' ) {
		return self::option_name() === $option && is_customize_preview() ? false : $translate;
	}

	/**
	 * Records the stored address of every link.
	 *
	 * @param mixed $value Stored theme mods.
	 * @return mixed
	 */
	public function remember_links( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		foreach ( $value as $setting => $link ) {
			if ( is_string( $link ) && 1 === preg_match( self::LINK_PATTERN, (string) $setting ) ) {
				$this->stored_links[ $setting ] = $link;
			}
		}

		return $value;
	}

	/**
	 * Registers and translates Hestia's texts.
	 *
	 * Every declared setting is one string. A repeater is decoded, its item
	 * texts are resolved one by one and the list is encoded again the way Hestia
	 * saves it; item links are translatable too, and one a translator did not
	 * change leads to the page's translation. A repeater that does not decode is
	 * left as it is.
	 *
	 * @param mixed $value Stored theme mods.
	 * @return mixed
	 */
	public function translate_texts( $value ) {
		if ( ! is_array( $value ) || $this->translating ) {
			return $value;
		}

		$this->translating = true;

		try {
			$substitute = $this->substitutes();
			$language   = $substitute ? $this->url_manager->get_current_language() : null;
			$language   = is_array( $language ) && ! empty( $language['id'] ) ? $language : null;
			$prefix     = ( $substitute ? '1' : '0' ) . '|' . ( null === $language ? '' : $language['id'] ) . '|';
			$patterns   = $this->setting_patterns();

			foreach ( $value as $setting => $stored ) {
				$setting = (string) $setting;

				if ( ! is_string( $stored ) || in_array( $setting, self::REPEATERS, true ) || ! $this->is_declared( $setting, $patterns ) ) {
					continue;
				}

				$cache_key = $prefix . $setting . '|' . md5( $stored );

				if ( ! isset( $this->resolved[ $cache_key ] ) ) {
					$this->resolved[ $cache_key ] = $this->resolve( array( self::option_name(), $setting ), $stored, $substitute );
				}

				$this->remember_shown( $setting, $value[ $setting ], $this->resolved[ $cache_key ] );
				$value[ $setting ] = $this->resolved[ $cache_key ];
			}

			foreach ( self::REPEATERS as $setting ) {
				if ( ! isset( $value[ $setting ] ) || ! is_string( $value[ $setting ] ) || '' === trim( $value[ $setting ] ) ) {
					continue;
				}

				$cache_key = $prefix . $setting . '|' . md5( $value[ $setting ] );

				if ( ! isset( $this->resolved[ $cache_key ] ) ) {
					$this->resolved[ $cache_key ] = $this->translate_repeater( $setting, $value[ $setting ], $substitute, $language );
				}

				$this->remember_shown( $setting, $value[ $setting ], $this->resolved[ $cache_key ] );
				$value[ $setting ] = $this->resolved[ $cache_key ];
			}
		} finally {
			$this->translating = false;
		}

		return $value;
	}

	/**
	 * Points links at the reader's language.
	 *
	 * @param mixed $value Translated theme mods.
	 * @return mixed
	 */
	public function localize_links( $value ) {
		if ( ! is_array( $value ) || ! $this->renders_for_visitor() ) {
			return $value;
		}

		$language = $this->visitor_language();

		if ( null === $language ) {
			return $value;
		}

		foreach ( $this->stored_links as $setting => $stored ) {
			// A translator gave this language its own address.
			if ( ! isset( $value[ $setting ] ) || '' === $stored || $value[ $setting ] !== $stored ) {
				continue;
			}

			$value[ $setting ] = $this->localized_url( $stored, $language );
			$this->remember_shown( $setting, $stored, $value[ $setting ] );
		}

		return $value;
	}

	/**
	 * Puts the stored values back when the theme mods are saved during a translated request.
	 *
	 * set_theme_mod() reads every theme mod, changes one and saves them all.
	 * Hestia does that on the front end itself (it fills in the contact form
	 * shortcode the first time the contact section is shown), and so may any
	 * other plugin. Without this, a visitor reading the site in another language
	 * at that moment would make the translations the new originals. A value that
	 * is still exactly what this request showed is put back as it was stored;
	 * one that was really changed is saved as it is.
	 *
	 * @param mixed $value Theme mods about to be saved.
	 * @return mixed
	 */
	public function keep_stored_texts( $value ) {
		if ( ! is_array( $value ) || empty( $this->shown ) ) {
			return $value;
		}

		foreach ( $this->shown as $setting => $pair ) {
			if ( isset( $value[ $setting ] ) && $value[ $setting ] === $pair['shown'] ) {
				$value[ $setting ] = $pair['stored'];
			}
		}

		return $value;
	}

	/**
	 * Records a value shown in place of the stored one.
	 *
	 * @param string $setting Theme mod name.
	 * @param mixed  $stored  Stored value.
	 * @param mixed  $shown   Value shown instead.
	 * @return void
	 */
	private function remember_shown( $setting, $stored, $shown ) {
		if ( ! is_string( $stored ) || ! is_string( $shown ) || $stored === $shown ) {
			return;
		}

		// A link first translated, then localized, still goes back to what is stored.
		$this->shown[ $setting ] = array(
			'stored' => isset( $this->shown[ $setting ] ) ? $this->shown[ $setting ]['stored'] : $stored,
			'shown'  => $shown,
		);
	}

	/**
	 * Returns the translatable Hestia theme mods as patterns, worked out once a request.
	 *
	 * @return array<int, string>
	 */
	private function setting_patterns() {
		if ( null !== $this->patterns ) {
			return $this->patterns;
		}

		$settings = self::TEXT_SETTINGS;

		/**
		 * Filters the Hestia theme mods that are translatable.
		 *
		 * A `*` in a name stands for any run of lowercase letters, digits and underscores.
		 *
		 * @param array<int, string> $settings Theme mod names.
		 */
		$filtered = apply_filters( 'shapetranslate_hestia_translatable_settings', $settings );
		$settings = is_array( $filtered ) ? $filtered : $settings;

		$this->patterns = array();

		foreach ( $settings as $setting ) {
			if ( is_string( $setting ) && '' !== $setting ) {
				$this->patterns[] = '/^' . str_replace( '\*', '[a-z0-9_]*', preg_quote( $setting, '/' ) ) . '$/';
			}
		}

		return $this->patterns;
	}

	/**
	 * Reports whether a theme mod is one of the translatable ones.
	 *
	 * @param string             $setting  Theme mod name.
	 * @param array<int, string> $patterns Patterns from setting_patterns().
	 * @return bool
	 */
	private function is_declared( $setting, array $patterns ) {
		foreach ( $patterns as $pattern ) {
			if ( 1 === preg_match( $pattern, $setting ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Translates one repeater.
	 *
	 * @param string                    $setting    Theme mod name.
	 * @param string                    $json       Stored JSON.
	 * @param bool                      $substitute Whether translations replace the stored texts.
	 * @param array<string, mixed>|null $language   Reader's language, when known.
	 * @return string
	 */
	private function translate_repeater( $setting, $json, $substitute, $language ) {
		$items = json_decode( $json, true );

		if ( ! is_array( $items ) || empty( $items ) ) {
			return $json;
		}

		$localize = $substitute && null !== $language && ! $this->is_default_language( $language ) && $this->renders_for_visitor();
		$changed  = false;

		foreach ( $items as $index => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$item_key = $this->item_key( $item, $index );

			foreach ( array_merge( self::REPEATER_TEXT_FIELDS, self::REPEATER_LINK_FIELDS ) as $field ) {
				if ( ! isset( $item[ $field ] ) || ! is_string( $item[ $field ] ) ) {
					continue;
				}

				$stored     = $item[ $field ];
				$translated = $this->resolve( array( self::option_name(), $setting, $item_key, $field ), $stored, $substitute );

				// A link the translator left alone leads to the page's translation.
				if ( $localize && $translated === $stored && in_array( $field, self::REPEATER_LINK_FIELDS, true ) && '' !== trim( $stored ) ) {
					$translated = $this->localized_url( $stored, $language );
				}

				if ( $translated !== $stored ) {
					$items[ $index ][ $field ] = $translated;
					$changed                   = true;
				}
			}
		}

		if ( ! $changed ) {
			return $json;
		}

		// Encoded the way Hestia saves a repeater (json_encode with its default flags).
		$encoded = wp_json_encode( $items );

		return is_string( $encoded ) ? $encoded : $json;
	}

	/**
	 * Registers one repeater text and returns the value to show.
	 *
	 * A value the string store would alter is left as it is, as the option
	 * translator does: storing it would lose part of it.
	 *
	 * @param array<int, string> $path       Key path.
	 * @param string             $value      Stored value.
	 * @param bool               $substitute Whether the translation replaces it.
	 * @return string
	 */
	private function resolve( array $path, $value, $substitute ) {
		$original = trim( $value );

		if ( '' === $original || is_numeric( $original ) || strlen( $value ) > 10000 ) {
			return $value;
		}

		$group  = self::group();
		$key    = $this->string_key( $path );
		$format = StringManager::get_format( $group, $key );

		if ( $this->strings->normalize_value( $value, $format ) !== $original ) {
			return $value;
		}

		$translated = $this->strings->get_string( $group, $key, $value );

		if ( ! $substitute || ! is_string( $translated ) || '' === $translated || $translated === $original ) {
			return $value;
		}

		return $translated;
	}

	/**
	 * The stable key of a repeater item.
	 *
	 * Hestia gives every item an id such as `customizer_repeater_56d7ea7f40b96`;
	 * an item without one falls back to its position.
	 *
	 * @param array<string, mixed> $item  Item.
	 * @param int|string           $index Position.
	 * @return string
	 */
	private function item_key( array $item, $index ) {
		if ( isset( $item['id'] ) && is_string( $item['id'] ) && 1 === preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $item['id'] ) ) {
			return $item['id'];
		}

		return 'item-' . absint( $index );
	}

	/**
	 * Builds the string key of a path, shortened around a digest when too long.
	 *
	 * @param array<int, string> $path Key path.
	 * @return string
	 */
	private function string_key( array $path ) {
		$key = implode( '.', $path );

		return strlen( $key ) <= self::MAX_KEY_LENGTH ? $key : substr( $key, 0, self::MAX_KEY_LENGTH - 33 ) . '.' . md5( $key );
	}

	/**
	 * Reports whether translated values may be shown for this request.
	 *
	 * Asks the same filter the option translator does, so the Customizer and
	 * admin screens keep the stored values for repeaters too.
	 *
	 * @return bool
	 */
	private function substitutes() {
		/** This filter is documented in src/StringTranslation/class-optionstringtranslator.php */
		return (bool) apply_filters( 'shapetranslate_translate_option', ! is_admin() || wp_doing_ajax(), self::option_name() );
	}

	/**
	 * Returns the reader's language when it is not the default one.
	 *
	 * @return array<string, mixed>|null
	 */
	private function visitor_language() {
		$language = $this->url_manager->get_current_language();

		if ( ! is_array( $language ) || empty( $language['id'] ) || $this->is_default_language( $language ) ) {
			return null;
		}

		return $language;
	}

	/**
	 * Reports whether a language is the site's default one.
	 *
	 * @param array<string, mixed> $language Language record.
	 * @return bool
	 */
	private function is_default_language( array $language ) {
		$default = $this->url_manager->get_default_language();

		return is_array( $default ) && isset( $default['id'] ) && $default['id'] === $language['id'];
	}

	/**
	 * Returns one address in a language, looked up once a request.
	 *
	 * @param string               $url      Address.
	 * @param array<string, mixed> $language Language record.
	 * @return string
	 */
	private function localized_url( $url, array $language ) {
		$cache_key = $language['id'] . '|' . $url;

		if ( ! isset( $this->localized[ $cache_key ] ) ) {
			$this->localized[ $cache_key ] = $this->localize_url( $url, $language );
		}

		return $this->localized[ $cache_key ];
	}

	/**
	 * Returns one address of the site in a language.
	 *
	 * A page or post the address names leads to its translation, keeping any
	 * query string and fragment. One without a published translation keeps its
	 * address. Any other address of the site gets the language added.
	 *
	 * @param string               $url      Address.
	 * @param array<string, mixed> $language Language record.
	 * @return string
	 */
	private function localize_url( $url, array $language ) {
		$prefixed = $this->url_manager->prefix_url( $url, $language['id'] );

		// Not an address of this site, or one that has no language form.
		if ( ! is_string( $prefixed ) || '' === $prefixed || $prefixed === $url ) {
			return $url;
		}

		$post_id = url_to_postid( $url );

		if ( 0 < $post_id ) {
			$translated = $this->url_manager->get_translation_url( $post_id, $language['id'] );

			if ( '' === $translated ) {
				return $url;
			}

			$query    = wp_parse_url( $url, PHP_URL_QUERY );
			$fragment = wp_parse_url( $url, PHP_URL_FRAGMENT );
			$args     = array();

			if ( is_string( $query ) && '' !== $query ) {
				wp_parse_str( $query, $args );
			}

			// Arguments that named the post belong to the old address, not to the new one.
			$args = array_diff_key( $args, array_flip( array( 'p', 'page_id', 'name', 'pagename', 'post_type', 'attachment_id' ) ) );

			if ( ! empty( $args ) ) {
				$translated = add_query_arg( rawurlencode_deep( $args ), $translated );
			}

			if ( is_string( $fragment ) && '' !== $fragment ) {
				$translated .= '#' . $fragment;
			}

			return $translated;
		}

		return $prefixed;
	}

	/**
	 * Reports whether a page is being rendered for someone reading the site.
	 *
	 * @return bool
	 */
	private function renders_for_visitor() {
		if ( is_customize_preview() || wp_doing_cron() ) {
			return false;
		}

		return ! is_admin() || wp_doing_ajax();
	}
}
