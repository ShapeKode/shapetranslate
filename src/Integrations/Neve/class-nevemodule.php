<?php
/**
 * Neve theme compatibility.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Neve;

use ShapeTranslate\Contracts\ModuleInterface;
use ShapeTranslate\Routing\LanguageUrlManager;
use ShapeTranslate\StringTranslation\OptionStringTranslator;
use ShapeTranslate\StringTranslation\RegisteredStringValidator;

defined( 'ABSPATH' ) || exit;

/**
 * Translates what Neve keeps in its Customizer settings.
 *
 * Neve's wpml-config.xml names a few blog and comment texts under the parent
 * theme's theme mods and leaves its header and footer builder to WPML's own
 * discovery of Customizer texts. Every text is declared here for the active
 * (child) theme, in the group the theme's wpml-config.xml is read into:
 *
 * - the button text and link, the custom HTML content and the footer copyright,
 *   which keep their markup, of every builder element Neve and Neve Pro add;
 * - the menu icon label, search placeholders and the palette switch label;
 * - read more text, metadata separators and the comment section texts.
 *
 * Button links that name a page of the site lead to that page's translation,
 * unless a translator gave the link a different address. Neve keeps the theme
 * mods it read once, so the copy is emptied when the reader's language is known.
 *
 * Neve's WooCommerce texts are translated only when
 * `shapetranslate_neve_woocommerce_texts` says so, which ShapeTranslate Pro's
 * WooCommerce integration does.
 */
final class NeveModule implements ModuleInterface {

	/**
	 * Theme mods that hold text.
	 *
	 * A `*` stands for the number Neve Pro adds to a second element of a kind.
	 *
	 * @var array<int, string>
	 */
	const TEXT_SETTINGS = array(
		// Header and footer builder.
		'button_base*_text_setting',
		'button_base*_link_setting',
		'custom_html*_content',
		'footer_copyright_content',
		'neve_footer_text',
		'nav-icon_menu_label',
		'header_search*_placeholder',
		'header_search_button_text',
		'header_palette_switch_placeholder',
		// Blog and comments.
		'neve_read_more_text',
		'neve_metadata_separator',
		'neve_single_post_metadata_separator',
		'neve_post_comment_section_title',
		'neve_post_comment_form_title',
		'neve_post_comment_form_button_text',
	);

	/**
	 * WooCommerce theme mods that hold text.
	 *
	 * @var array<int, string>
	 */
	const WOOCOMMERCE_TEXT_SETTINGS = array( 'neve_exclusive_products_title', 'neve_sale_tag_text' );

	/**
	 * Theme mods that hold markup, as patterns.
	 *
	 * @var array<int, string>
	 */
	const HTML_PATTERNS = array( '/^custom_html.*_content$/', '/^footer_copyright_content$/', '/^neve_footer_text$/' );

	/**
	 * Theme mods that hold a button link, as a pattern.
	 *
	 * @var string
	 */
	const LINK_PATTERN = '/^button_base.*_link_setting$/';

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
	 * Stored addresses of the button links, before any translation.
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
	 * Constructor.
	 *
	 * @param OptionStringTranslator $options     Shared option translator.
	 * @param LanguageUrlManager     $url_manager Language URL service.
	 */
	public function __construct( OptionStringTranslator $options, LanguageUrlManager $url_manager ) {
		$this->options     = $options;
		$this->url_manager = $url_manager;
	}

	/**
	 * Reports whether Neve is the active theme, or the parent of it.
	 *
	 * @return bool
	 */
	public static function is_active() {
		/**
		 * Filters whether the Neve integration runs.
		 *
		 * @param bool $active Whether Neve is the active (parent) theme.
		 */
		return (bool) apply_filters( 'shapetranslate_neve_active', 'neve' === get_template() );
	}

	/**
	 * Reports whether Neve's WooCommerce texts are translated.
	 *
	 * @return bool
	 */
	public static function translates_woocommerce() {
		/**
		 * Filters whether Neve's WooCommerce texts are translated.
		 *
		 * ShapeTranslate Pro's WooCommerce integration turns it on.
		 *
		 * @param bool $translate Whether the WooCommerce texts are translated.
		 */
		return (bool) apply_filters( 'shapetranslate_neve_woocommerce_texts', false );
	}

	/**
	 * Returns the option Neve's theme mods are stored in.
	 *
	 * @return string
	 */
	public static function option_name() {
		return 'theme_mods_' . get_stylesheet();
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

		$this->options->register( array( 'themes/' . get_template() => array( self::option_name() => $this->declarations() ) ) );

		// Around the option translator, which runs at the default priority.
		add_filter( 'option_' . self::option_name(), array( $this, 'remember_links' ), 9 );
		add_filter( 'option_' . self::option_name(), array( $this, 'localize_links' ), 11 );

		// Neve keeps the theme mods it first read; read them again in the visitor's language.
		add_action( 'wp', array( $this, 'wipe_theme_mod_cache' ), 0 );
	}

	/**
	 * Stores Neve's markup settings as HTML strings.
	 *
	 * @param mixed  $format Format.
	 * @param string $group  String group.
	 * @param string $key    String key.
	 * @return mixed
	 */
	public function declare_html_strings( $format, $group = '', $key = '' ) {
		$parts = explode( '.', (string) $key );

		if ( 2 !== count( $parts ) || 0 !== strpos( $parts[0], 'theme_mods_' ) ) {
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
	 * Records the stored address of every button link.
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
	 * Points button links at the reader's language.
	 *
	 * @param mixed $value Translated theme mods.
	 * @return mixed
	 */
	public function localize_links( $value ) {
		if ( ! is_array( $value ) || ! $this->renders_for_visitor() ) {
			return $value;
		}

		$language = $this->url_manager->get_current_language();
		$default  = $this->url_manager->get_default_language();

		if ( ! is_array( $language ) || empty( $language['id'] ) || ( is_array( $default ) && isset( $default['id'] ) && $default['id'] === $language['id'] ) ) {
			return $value;
		}

		foreach ( $this->stored_links as $setting => $stored ) {
			// A translator gave this language its own address.
			if ( ! isset( $value[ $setting ] ) || '' === $stored || $value[ $setting ] !== $stored ) {
				continue;
			}

			$cache_key = $language['id'] . '|' . $stored;

			if ( ! isset( $this->localized[ $cache_key ] ) ) {
				$this->localized[ $cache_key ] = $this->localize_url( $stored, $language );
			}

			$value[ $setting ] = $this->localized[ $cache_key ];
		}

		return $value;
	}

	/**
	 * Empties Neve's copy of its theme mods.
	 *
	 * @return void
	 */
	public function wipe_theme_mod_cache() {
		if ( ! class_exists( 'Neve\Core\Settings\Mods' ) || ! property_exists( 'Neve\Core\Settings\Mods', '_cached' ) ) {
			return;
		}

		$wipe = \Closure::bind(
			static function () {
				self::$_cached = array();
			},
			null,
			'Neve\Core\Settings\Mods'
		);

		$wipe();
	}

	/**
	 * Returns the translatable keys of Neve's theme mods.
	 *
	 * @return array<string, mixed>
	 */
	private function declarations() {
		$settings = self::translates_woocommerce() ? array_merge( self::TEXT_SETTINGS, self::WOOCOMMERCE_TEXT_SETTINGS ) : self::TEXT_SETTINGS;
		$keys     = array();

		foreach ( $settings as $setting ) {
			$keys[ $setting ] = array();
		}

		/**
		 * Filters the Neve theme mods that are translatable.
		 *
		 * @param array<string, mixed> $keys Theme mod declarations.
		 */
		return (array) apply_filters( 'shapetranslate_neve_translatable_settings', $keys );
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
