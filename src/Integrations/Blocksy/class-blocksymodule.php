<?php
/**
 * Blocksy theme compatibility.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Blocksy;

use ShapeTranslate\Contracts\ModuleInterface;
use ShapeTranslate\Routing\LanguageUrlManager;
use ShapeTranslate\StringTranslation\OptionStringTranslator;
use ShapeTranslate\StringTranslation\RegisteredStringValidator;
use ShapeTranslate\StringTranslation\StringManager;

defined( 'ABSPATH' ) || exit;

/**
 * Translates what Blocksy keeps in its Customizer settings.
 *
 * Blocksy hands every text of its header and footer builder to the
 * `wpml_translate_single_string` filter while a page renders, in the `Blocksy`
 * domain and under a key that names the row, the element and the setting. The
 * texts are strings in the theme's group on the Strings screen:
 *
 * - header text, button texts and aria label, search label and placeholder,
 *   menu trigger label, the logo's site title and tagline, the footer copyright;
 * - read more texts of the archives and custom hero titles, descriptions and
 *   meta labels;
 * - anything Blocksy add-ons list through Blocksy's translation keys.
 *
 * Only texts the site owner saved are strings: when an element keeps Blocksy's
 * default, the theme's language files translate it. Button links that name a
 * page of the site lead to that page's translation.
 *
 * Other Customizer texts Blocksy reads straight from its theme mods (load more
 * and related posts labels, share box titles, breadcrumb home text, cookie
 * consent texts and social network addresses) are translated through the
 * option translator, in the same group. The page and term options Blocksy keeps
 * in post and term meta are copied by the theme's own wpml-config.xml.
 *
 * Blocksy's WooCommerce texts (single product texts, the shop's load more label,
 * free shipping and reserved stock messages) are translated only when
 * `shapetranslate_blocksy_woocommerce_texts` says so, which ShapeTranslate Pro's
 * WooCommerce integration does.
 */
final class BlocksyModule implements ModuleInterface {

	/**
	 * Domain Blocksy translates its builder texts in.
	 *
	 * @var string
	 */
	const DOMAIN = 'Blocksy';

	/**
	 * Option that keeps the builder texts last registered, keyed by translation key.
	 *
	 * Blocksy describes its builder elements only on administration screens and
	 * in the Customizer, so a page reads the saved texts from here.
	 *
	 * @var string
	 */
	const STRINGS_OPTION = 'shapetranslate_blocksy_strings';

	/**
	 * Theme mods Blocksy reads straight from its settings.
	 *
	 * The list Blocksy itself registers for Polylang.
	 *
	 * @var array<int, string>
	 */
	const THEME_MOD_TEXTS = array(
		'blog_load_more_label',
		'single_blog_post_related_label',
		'trending_block_label',
		'cookie_consent_content',
		'cookie_consent_button_text',
		'cookie_consent_decline_button_text',
		'forms_cookie_consent_content',
		'breadcrumb_home_text',
		// Social network addresses, so a language can link its own profile.
		'facebook',
		'twitter',
		'instagram',
		'pinterest',
		'dribbble',
		'behance',
		'unsplash',
		'five-hundred-px',
		'linkedin',
		'wordpress',
		'parler',
		'mastodon',
		'medium',
		'slack',
		'codepen',
		'reddit',
		'twitch',
		'tiktok',
		'snapchat',
		'spotify',
		'soundcloud',
		'apple_podcast',
		'patreon',
		'alignable',
		'skype',
		'github',
		'gitlab',
		'youtube',
		'vimeo',
		'dtube',
		'facebook_group',
		'discord',
		'tripadvisor',
		'foursquare',
		'yelp',
		'vk',
		'ok',
		'rss',
		'xing',
		'whatsapp',
		'viber',
		'telegram',
		'line',
		'weibo',
		'tumblr',
		'qq',
		'wechat',
		'strava',
		'flickr',
		'phone',
		'email',
	);

	/**
	 * WooCommerce theme mods Blocksy reads straight from its settings.
	 *
	 * @var array<int, string>
	 */
	const WOOCOMMERCE_THEME_MOD_TEXTS = array(
		'woo_load_more_label',
		'free_not_enought_message',
		'free_enought_message',
		'woo_reserved_timer_message',
	);

	/**
	 * Translation key prefix of Blocksy's single product texts.
	 *
	 * @var string
	 */
	const WOOCOMMERCE_KEY_PREFIX = 'single_product:';

	/**
	 * Theme mods and builder settings that hold markup.
	 *
	 * @var array<int, string>
	 */
	const HTML_SETTINGS = array( 'header_text', 'copyright_text', 'cookie_consent_content', 'forms_cookie_consent_content' );

	/**
	 * Keys Blocksy renders under another name than it lists them.
	 *
	 * The button's aria label is listed as `button_aria_label` and rendered as
	 * `header_button_aria_label`.
	 *
	 * @var array<string, string>
	 */
	const RENDERED_KEY_ALIASES = array( ':header_button_aria_label' => ':button_aria_label' );

	/**
	 * Option translator.
	 *
	 * @var OptionStringTranslator
	 */
	private $options;

	/**
	 * Language URL service.
	 *
	 * @var LanguageUrlManager
	 */
	private $url_manager;

	/**
	 * String manager.
	 *
	 * @var StringManager
	 */
	private $strings;

	/**
	 * Saved builder texts keyed by Blocksy's translation key, once read.
	 *
	 * @var array<string, string>|null
	 */
	private $originals = null;

	/**
	 * Constructor.
	 *
	 * @param OptionStringTranslator $options     Shared option translator.
	 * @param LanguageUrlManager     $url_manager Language URL service.
	 * @param StringManager          $strings     String manager.
	 */
	public function __construct( OptionStringTranslator $options, LanguageUrlManager $url_manager, StringManager $strings ) {
		$this->options     = $options;
		$this->url_manager = $url_manager;
		$this->strings     = $strings;
	}

	/**
	 * Reports whether Blocksy is the active theme, or the parent of it.
	 *
	 * @return bool
	 */
	public static function is_active() {
		/**
		 * Filters whether the Blocksy integration runs.
		 *
		 * @param bool $active Whether Blocksy is the active (parent) theme.
		 */
		return (bool) apply_filters( 'shapetranslate_blocksy_active', 'blocksy' === get_template() );
	}

	/**
	 * Reports whether Blocksy's WooCommerce texts are translated.
	 *
	 * @return bool
	 */
	public static function translates_woocommerce() {
		/**
		 * Filters whether Blocksy's WooCommerce texts are translated.
		 *
		 * ShapeTranslate Pro's WooCommerce integration turns it on.
		 *
		 * @param bool $translate Whether the WooCommerce texts are translated.
		 */
		return (bool) apply_filters( 'shapetranslate_blocksy_woocommerce_texts', false );
	}

	/**
	 * Returns the option Blocksy's theme mods are stored in.
	 *
	 * @return string
	 */
	public static function option_name() {
		return 'theme_mods_' . get_stylesheet();
	}

	/**
	 * Returns the string group of Blocksy's texts.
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
		add_filter( 'wpml_translate_single_string', array( $this, 'translate_builder_text' ), 10, 3 );

		$this->options->register( array( self::group() => array( self::option_name() => $this->declarations() ) ) );

		// Blocksy keeps the theme mods it first read; read them again in the visitor's language.
		add_action( 'wp', array( $this, 'wipe_theme_mod_cache' ), 0 );

		add_action( 'customize_save_after', array( $this, 'register_builder_strings' ), 20 );
		add_action( 'admin_init', array( $this, 'register_builder_strings' ) );
	}

	/**
	 * Stores Blocksy's markup settings as HTML strings.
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

		$key = (string) $key;

		if ( '_hero_custom_description' === substr( $key, -24 ) ) {
			return RegisteredStringValidator::FORMAT_HTML;
		}

		foreach ( self::HTML_SETTINGS as $setting ) {
			$length = strlen( $setting ) + 1;

			if ( in_array( substr( $key, -$length ), array( ':' . $setting, '.' . $setting ), true ) ) {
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
	 * Empties Blocksy's copy of its theme mods.
	 *
	 * @return void
	 */
	public function wipe_theme_mod_cache() {
		if ( function_exists( 'blocksy_manager' ) && isset( blocksy_manager()->db ) && is_object( blocksy_manager()->db ) && method_exists( blocksy_manager()->db, 'wipe_cache' ) ) {
			blocksy_manager()->db->wipe_cache();
		}
	}

	/**
	 * Returns one Blocksy builder text in the reader's language.
	 *
	 * @param mixed $text   Text Blocksy renders.
	 * @param mixed $domain Translation domain.
	 * @param mixed $name   Translation key.
	 * @return mixed
	 */
	public function translate_builder_text( $text, $domain = '', $name = '' ) {
		if ( self::DOMAIN !== $domain || ! is_string( $text ) || '' === $text || ! is_string( $name ) || '' === $name || is_customize_preview() ) {
			return $text;
		}

		foreach ( self::RENDERED_KEY_ALIASES as $rendered => $listed ) {
			if ( substr( $name, -strlen( $rendered ) ) === $rendered ) {
				$name = substr( $name, 0, -strlen( $rendered ) ) . $listed;
			}
		}

		$originals  = $this->get_originals();
		$is_link    = ':header_button_link' === substr( $name, -19 );
		$translated = null;

		// Not saved by the site owner: a default the theme's language files translate.
		if ( isset( $originals[ $name ] ) && $originals[ $name ] === $text ) {
			$translated = $this->resolve( $name, $text );
		}

		if ( ! $this->renders_for_visitor() ) {
			return $text;
		}

		if ( is_string( $translated ) && '' !== $translated && $translated !== $text ) {
			return $translated;
		}

		// A link no translator changed leads to the page's translation.
		return $is_link ? $this->localize_link( $text ) : $text;
	}

	/**
	 * Registers every saved builder text, so it is on the Strings screen before
	 * a page shows it.
	 *
	 * Runs after a Customizer save and on administration screens when the texts
	 * changed since they were last registered.
	 *
	 * @return void
	 */
	public function register_builder_strings() {
		$originals = $this->read_translation_keys();
		$stored    = get_option( self::STRINGS_OPTION, array() );
		$saving    = 'customize_save_after' === current_action();

		if ( ! $saving && $stored === $originals ) {
			return;
		}

		// A request where Blocksy did not describe its elements lists nothing;
		// only a Customizer save may empty the list.
		if ( ! $saving && empty( $originals ) && ! empty( $stored ) ) {
			return;
		}

		foreach ( $originals as $key => $value ) {
			$this->resolve( $key, $value );
		}

		update_option( self::STRINGS_OPTION, $originals, true );

		$this->originals = null;
	}

	/**
	 * Registers one builder text and returns its translation.
	 *
	 * @param string $key   Blocksy's translation key.
	 * @param string $value Saved text.
	 * @return string|null Translation, or null when the text is not a string.
	 */
	private function resolve( $key, $value ) {
		$original = trim( $value );

		if ( '' === $original || is_numeric( $original ) ) {
			return null;
		}

		// A value the string format would change is not stored as a string.
		if ( $this->strings->normalize_value( $value, StringManager::get_format( self::group(), $key ) ) !== $original ) {
			return null;
		}

		return $this->strings->get_string( self::group(), $key, $value );
	}

	/**
	 * Returns the texts the site owner saved, keyed by translation key.
	 *
	 * The builder texts registered last, with whatever Blocksy can list while a
	 * page renders (read more texts and custom hero texts), which is read fresh.
	 *
	 * @return array<string, string>
	 */
	private function get_originals() {
		if ( null === $this->originals ) {
			$stored          = get_option( self::STRINGS_OPTION, array() );
			$this->originals = $this->without_woocommerce( array_merge( is_array( $stored ) ? $stored : array(), $this->read_translation_keys() ) );
		}

		return $this->originals;
	}

	/**
	 * Drops Blocksy's WooCommerce texts unless they are translated.
	 *
	 * @param array<string, string> $texts Texts keyed by translation key.
	 * @return array<string, string>
	 */
	private function without_woocommerce( array $texts ) {
		if ( self::translates_woocommerce() ) {
			return $texts;
		}

		foreach ( array_keys( $texts ) as $key ) {
			if ( 0 === strpos( (string) $key, self::WOOCOMMERCE_KEY_PREFIX ) ) {
				unset( $texts[ $key ] );
			}
		}

		return $texts;
	}

	/**
	 * Returns the texts Blocksy lists for translation, keyed by translation key.
	 *
	 * @return array<string, string>
	 */
	private function read_translation_keys() {
		$texts = array();

		if ( ! class_exists( 'Blocksy_Translations_Manager' ) || ! function_exists( 'blocksy_manager' ) ) {
			return $texts;
		}

		$manager = new \Blocksy_Translations_Manager();

		if ( ! method_exists( $manager, 'get_all_translation_keys' ) ) {
			return $texts;
		}

		foreach ( (array) $manager->get_all_translation_keys() as $entry ) {
			if ( is_array( $entry ) && isset( $entry['key'], $entry['value'] ) && is_string( $entry['key'] ) && is_string( $entry['value'] ) ) {
				$texts[ $entry['key'] ] = $entry['value'];
			}
		}

		$texts = $this->without_woocommerce( $texts );

		ksort( $texts );

		return $texts;
	}

	/**
	 * Returns the translatable keys of Blocksy's theme mods.
	 *
	 * @return array<string, mixed>
	 */
	private function declarations() {
		$keys = array();

		$settings = self::translates_woocommerce() ? array_merge( self::THEME_MOD_TEXTS, self::WOOCOMMERCE_THEME_MOD_TEXTS ) : self::THEME_MOD_TEXTS;

		foreach ( $settings as $setting ) {
			$keys[ $setting ] = array();
		}

		// Related posts labels and share box titles of every post type.
		$keys['*_related_label']   = array();
		$keys['*_share_box_title'] = array();

		/**
		 * Filters the Blocksy theme mods that are translatable.
		 *
		 * @param array<string, mixed> $keys Theme mod declarations.
		 */
		return (array) apply_filters( 'shapetranslate_blocksy_translatable_settings', $keys );
	}

	/**
	 * Points a button link at the reader's language.
	 *
	 * @param string $url Link address.
	 * @return string
	 */
	private function localize_link( $url ) {
		$language = $this->url_manager->get_current_language();
		$default  = $this->url_manager->get_default_language();

		if ( ! is_array( $language ) || empty( $language['id'] ) || ( is_array( $default ) && isset( $default['id'] ) && $default['id'] === $language['id'] ) ) {
			return $url;
		}

		return $this->localize_url( $url, $language );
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
