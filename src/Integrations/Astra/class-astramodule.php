<?php
/**
 * Astra theme compatibility.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Astra;

use ShapeTranslate\Contracts\ModuleInterface;
use ShapeTranslate\Routing\LanguageUrlManager;
use ShapeTranslate\StringTranslation\OptionStringTranslator;
use ShapeTranslate\StringTranslation\RegisteredStringValidator;

defined( 'ABSPATH' ) || exit;

/**
 * Translates what Astra keeps in its own settings.
 *
 * Astra's Header Footer Builder, its blog and archive titles and its store
 * labels are written in the Customizer and stored in one option,
 * `astra-settings`, so translating a page never reaches them. Every text the
 * site owner can type there is a string in the theme's group on the Strings
 * screen, read in the visitor's language while a page renders:
 *
 * - header and footer HTML elements, the copyright text and the old footer
 *   credits, which keep their markup;
 * - button texts, account texts, the mobile menu label and social icon labels;
 * - search, archive and single post titles and descriptions, the read more and
 *   related posts texts, and the WooCommerce and Easy Digital Downloads labels.
 *
 * The group is the one Astra's own wpml-config.xml is read into, so strings
 * registered from that file keep their translations. Button and account links
 * that name a page of the site lead to that page's translation, unless a
 * translator gave the link a different address. Menus in Astra's menu
 * locations and widgets in its widget areas are already handled by the menu
 * and widget language modules.
 */
final class AstraModule implements ModuleInterface {

	/**
	 * Option Astra keeps its settings in.
	 *
	 * @var string
	 */
	const OPTION = 'astra-settings';

	/**
	 * Highest number Astra gives a builder component of one kind.
	 *
	 * @var int
	 */
	const COMPONENT_LIMIT = 10;

	/**
	 * Settings that hold markup, as patterns over the setting name.
	 *
	 * @var array<int, string>
	 */
	const HTML_SETTINGS = array(
		'/^(header|footer)-html-\d+$/',
		'/^footer-copyright-editor$/',
		'/^footer-sml-section-\d+-credit$/',
		'/^header-main-rt-section-html$/',
		'/^(above|below)-header-section-\d+-html$/',
		'/-custom-description$/',
	);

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
	 * Stored addresses of the link settings, before any translation.
	 *
	 * @var array<string, string>
	 */
	private $stored_links = array();

	/**
	 * Language Astra's settings were last read in.
	 *
	 * @var string|null
	 */
	private $loaded_language = null;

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
	 * Reports whether Astra is the active theme, or the parent of it.
	 *
	 * @return bool
	 */
	public static function is_active() {
		/**
		 * Filters whether the Astra integration runs.
		 *
		 * @param bool $active Whether Astra is the active (parent) theme.
		 */
		return (bool) apply_filters( 'shapetranslate_astra_active', 'astra' === get_template() );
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

		// Astra reads its settings on `after_setup_theme`, so they are claimed now.
		$this->options->register( array( 'themes/' . get_template() => array( self::OPTION => $this->declarations() ) ) );

		// Before the option translator, which runs at the default priority.
		add_filter( 'option_' . self::OPTION, array( $this, 'remember_links' ), 9 );

		foreach ( $this->link_settings() as $setting ) {
			add_filter( 'astra_get_option_' . $setting, array( $this, 'localize_link' ), 10, 2 );
		}

		// Right after Astra_Theme_Options::refresh().
		add_action( 'after_setup_theme', array( $this, 'remember_language' ), 11 );
		add_action( 'wp', array( $this, 'refresh_when_language_changed' ), 0 );
		add_action( 'shapetranslate_request_language_changed', array( $this, 'refresh_when_language_changed' ), 30 );
	}

	/**
	 * Stores Astra's markup settings as HTML strings.
	 *
	 * @param mixed  $format Format.
	 * @param string $group  String group.
	 * @param string $key    String key.
	 * @return mixed
	 */
	public function declare_html_strings( $format, $group = '', $key = '' ) {
		$prefix = self::OPTION . '.';

		if ( 0 !== strpos( (string) $key, $prefix ) ) {
			return $format;
		}

		$setting = (string) strtok( substr( (string) $key, strlen( $prefix ) ), '.' );

		foreach ( self::HTML_SETTINGS as $pattern ) {
			if ( 1 === preg_match( $pattern, $setting ) ) {
				return RegisteredStringValidator::FORMAT_HTML;
			}
		}

		return $format;
	}

	/**
	 * Shows the stored settings in the Customizer.
	 *
	 * The Customizer edits the original texts, and its preview must show what
	 * is being edited rather than a translation of the saved value.
	 *
	 * @param bool   $translate Whether the option is translated.
	 * @param string $option    Option name.
	 * @return bool
	 */
	public function keep_customizer_values( $translate, $option = '' ) {
		return self::OPTION === $option && is_customize_preview() ? false : $translate;
	}

	/**
	 * Records the stored address of every link setting.
	 *
	 * @param mixed $value Stored settings.
	 * @return mixed
	 */
	public function remember_links( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		foreach ( $this->link_settings() as $setting ) {
			if ( isset( $value[ $setting ]['url'] ) && is_string( $value[ $setting ]['url'] ) ) {
				$this->stored_links[ $setting ] = $value[ $setting ]['url'];
			}
		}

		return $value;
	}

	/**
	 * Points a button or account link at the reader's language.
	 *
	 * @param mixed  $value   Link setting: url, new_tab, link_rel.
	 * @param string $setting Setting name.
	 * @return mixed
	 */
	public function localize_link( $value, $setting = '' ) {
		if ( ! is_array( $value ) || empty( $value['url'] ) || ! is_string( $value['url'] ) || ! $this->renders_for_visitor() ) {
			return $value;
		}

		// A translator gave this language its own address.
		if ( isset( $this->stored_links[ $setting ] ) && $this->stored_links[ $setting ] !== $value['url'] ) {
			return $value;
		}

		$language = $this->url_manager->get_current_language();
		$default  = $this->url_manager->get_default_language();

		if ( ! is_array( $language ) || empty( $language['id'] ) || ( is_array( $default ) && isset( $default['id'] ) && $default['id'] === $language['id'] ) ) {
			return $value;
		}

		$value['url'] = $this->localize_url( $value['url'], $language );

		return $value;
	}

	/**
	 * Records the language Astra read its settings in.
	 *
	 * @return void
	 */
	public function remember_language() {
		$this->loaded_language = $this->current_language_id();
	}

	/**
	 * Reads Astra's settings again once the request turns out to be in another language.
	 *
	 * Astra keeps its settings in memory from `after_setup_theme` on. A language
	 * only known once the request is parsed, such as one named by a query
	 * argument or a REST body, would otherwise leave them in the first one.
	 *
	 * @return void
	 */
	public function refresh_when_language_changed() {
		if ( null === $this->loaded_language || ! class_exists( '\Astra_Theme_Options' ) ) {
			return;
		}

		$language = $this->current_language_id();

		if ( $language === $this->loaded_language ) {
			return;
		}

		$this->loaded_language = $language;

		if ( property_exists( '\Astra_Theme_Options', 'astra_options' ) ) {
			// Astra keeps the raw option in a private static it only refills when empty.
			$forget = \Closure::bind(
				static function () {
					self::$astra_options = null;
				},
				null,
				\Astra_Theme_Options::class
			);

			if ( $forget instanceof \Closure ) {
				$forget();
			}
		}

		if ( is_callable( array( '\Astra_Theme_Options', 'refresh' ) ) ) {
			\Astra_Theme_Options::refresh();
		}
	}

	/**
	 * Returns the translatable keys of Astra's settings.
	 *
	 * @return array<string, mixed>
	 */
	private function declarations() {
		$url  = array( 'url' => array() );
		$keys = array();

		foreach ( array( 'header', 'footer' ) as $builder ) {
			for ( $index = 1; $index <= self::COMPONENT_LIMIT; $index++ ) {
				$keys[ $builder . '-html-' . $index ]                  = array();
				$keys[ $builder . '-button' . $index . '-text' ]       = array();
				$keys[ $builder . '-button' . $index . '-link-option' ] = $url;
				$keys[ $builder . '-social-icons-' . $index ]          = array( 'items' => array( '*' => array( 'label' => array() ) ) );
			}
		}

		$texts = array(
			// Header builder.
			'header-account-logged-in-text',
			'header-account-logged-out-text',
			'mobile-header-menu-label',
			'header-main-menu-label',
			'header-search-box-placeholder',
			// Footer builder.
			'footer-copyright-editor',
			// Header and footer before the builder.
			'header-main-rt-section-html',
			'header-main-rt-section-button-text',
			'above-header-section-1-html',
			'above-header-section-2-html',
			'below-header-section-1-html',
			'below-header-section-2-html',
			'footer-sml-section-1-credit',
			'footer-sml-section-2-credit',
			// Blog, archives and search.
			'blog-read-more-text',
			'blog-meta-author-avatar-prefix-label',
			'related-posts-title',
			'related-posts-author-prefix-label',
			'section-*-page-title-custom-title',
			'section-*-page-title-found-custom-description',
			'section-*-page-title-not-found-custom-description',
			'ast-dynamic-archive-*-custom-title',
			'ast-dynamic-archive-*-custom-description',
			'ast-dynamic-single-*-author-prefix-label',
			// Stores.
			'woo-cart-button-text',
			'woo-header-cart-label-display',
			'single-product-shipping-text',
			'single-product-payment-text',
			'edd-archive-add-to-cart-button-text',
			'edd-archive-variable-button-text',
		);

		foreach ( $texts as $setting ) {
			$keys[ $setting ] = array();
		}

		foreach ( array( 'header-account-login-link', 'header-account-logout-link', 'header-main-rt-section-button-link-option' ) as $setting ) {
			$keys[ $setting ] = $url;
		}

		// The payment icons under a WooCommerce product, each with a label.
		$keys['single-product-payment-list'] = array( 'items' => array( '*' => array( 'label' => array() ) ) );

		return $keys;
	}

	/**
	 * Returns the settings that hold a link.
	 *
	 * @return array<int, string>
	 */
	private function link_settings() {
		$settings = array( 'header-account-login-link', 'header-account-logout-link', 'header-main-rt-section-button-link-option' );

		foreach ( array( 'header', 'footer' ) as $builder ) {
			for ( $index = 1; $index <= self::COMPONENT_LIMIT; $index++ ) {
				$settings[] = $builder . '-button' . $index . '-link-option';
			}
		}

		return $settings;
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
	 * Returns the identifier of the language being read.
	 *
	 * @return string
	 */
	private function current_language_id() {
		$language = $this->url_manager->get_current_language();

		return is_array( $language ) && isset( $language['id'] ) ? (string) $language['id'] : '';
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
