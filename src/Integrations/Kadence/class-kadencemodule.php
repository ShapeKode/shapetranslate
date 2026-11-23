<?php
/**
 * Kadence theme compatibility.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Kadence;

use ShapeTranslate\Contracts\ModuleInterface;
use ShapeTranslate\Routing\LanguageUrlManager;
use ShapeTranslate\StringTranslation\OptionStringTranslator;
use ShapeTranslate\StringTranslation\RegisteredStringValidator;
use ShapeTranslate\StringTranslation\StringManager;

defined( 'ABSPATH' ) || exit;

/**
 * Translates what Kadence keeps in its Customizer settings.
 *
 * Kadence's header and footer builder, its social links, post meta labels and
 * WooCommerce product extras are written in the Customizer and stored as theme
 * mods, so translating a page never reaches them. Every text the site owner can
 * type there is a string in the theme's group on the Strings screen, read in the
 * visitor's language while a page renders:
 *
 * - the header, mobile and footer HTML elements, which keep their markup;
 * - the header and mobile button texts, cart and search labels, the mobile menu
 *   label, the footer social title and social icon labels;
 * - the addresses of the social networks, so a language can link its own page;
 * - post meta labels (author, date, updated date, categories) of every post type
 *   and the related posts title;
 * - the WooCommerce product extras, when `shapetranslate_kadence_woocommerce_texts`
 *   says so, which ShapeTranslate Pro's WooCommerce integration does.
 *
 * The group is the one Kadence's own wpml-config.xml is read into, so strings
 * registered from that file keep their translations. Theme mods are stored under
 * the active (child) theme, which the declarations follow. Header and mobile
 * button links that name a page of the site lead to that page's translation,
 * unless a translator gave the link a different address. A social icon label is
 * keyed by its network rather than its place in the list, so reordering the
 * icons keeps their translations. Menus in Kadence's menu
 * locations and widgets in its widget areas are already handled by the menu and
 * widget language modules.
 */
final class KadenceModule implements ModuleInterface {

	/**
	 * Theme mods that hold markup.
	 *
	 * @var array<int, string>
	 */
	const HTML_SETTINGS = array( 'header_html_content', 'mobile_html_content', 'footer_html_content' );

	/**
	 * Theme mods that hold a link to a page.
	 *
	 * @var array<int, string>
	 */
	const LINK_SETTINGS = array( 'header_button_link', 'mobile_button_link' );

	/**
	 * Theme mods that hold a list of social icons.
	 *
	 * @var array<int, string>
	 */
	const SOCIAL_SETTINGS = array( 'header_social_items', 'header_mobile_social_items', 'footer_social_items' );

	/**
	 * Social networks Kadence keeps an address for, as `<network>_link`.
	 *
	 * Listed by name: other theme mods ending in `_link` hold link colors.
	 *
	 * @var array<int, string>
	 */
	const SOCIAL_NETWORKS = array(
		'facebook', 'facebook_group', 'twitter', 'instagram', 'threads', 'youtube', 'vimeo', 'pinterest', 'linkedin',
		'dribbble', 'behance', 'patreon', 'reddit', 'medium', 'wordpress', 'github', 'vk', 'xing', 'rss',
		'google_reviews', 'yelp', 'trip_advisor', 'imdb', 'whatsapp', 'telegram', 'soundcloud', 'tumblr', 'tiktok',
		'discord', 'spotify', 'apple_podcasts', 'flickr', '500px', 'bandcamp', 'amazon', 'anchor', 'bluesky',
		'bookbub', 'flipboard', 'fstoppers', 'goodreads', 'imgur', 'line', 'mastodon', 'mewe', 'parler', 'quora',
		'ravelry', 'rumble', 'snapchat', 'steam', 'strava', 'twitch', 'vero', 'email', 'phone', 'custom1',
		'custom2', 'custom3',
	);

	/**
	 * Option translator.
	 *
	 * @var OptionStringTranslator
	 */
	private $options;

	/**
	 * String manager.
	 *
	 * @var StringManager
	 */
	private $strings;

	/**
	 * Whether social labels are being translated, so a nested read of the theme
	 * mods returns them as stored.
	 *
	 * @var bool
	 */
	private $translating_social = false;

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
	 * Reports whether Kadence is the active theme, or the parent of it.
	 *
	 * @return bool
	 */
	public static function is_active() {
		/**
		 * Filters whether the Kadence integration runs.
		 *
		 * @param bool $active Whether Kadence is the active (parent) theme.
		 */
		return (bool) apply_filters( 'shapetranslate_kadence_active', 'kadence' === get_template() );
	}

	/**
	 * Reports whether Kadence's WooCommerce texts are translated.
	 *
	 * @return bool
	 */
	public static function translates_woocommerce() {
		/**
		 * Filters whether Kadence's WooCommerce product extras are translated.
		 *
		 * ShapeTranslate Pro's WooCommerce integration turns it on.
		 *
		 * @param bool $translate Whether the WooCommerce texts are translated.
		 */
		return (bool) apply_filters( 'shapetranslate_kadence_woocommerce_texts', false );
	}

	/**
	 * Returns the option Kadence's theme mods are stored in.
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

		// Before the option translator, which runs at the default priority.
		add_filter( 'option_' . self::option_name(), array( $this, 'remember_links' ), 9 );
		add_filter( 'option_' . self::option_name(), array( $this, 'translate_social_labels' ), 10 );

		foreach ( self::LINK_SETTINGS as $setting ) {
			add_filter( 'theme_mod_' . $setting, array( $this, 'localize_link' ), 10 );
		}
	}

	/**
	 * Stores Kadence's markup settings as HTML strings.
	 *
	 * @param mixed  $format Format.
	 * @param string $group  String group.
	 * @param string $key    String key.
	 * @return mixed
	 */
	public function declare_html_strings( $format, $group = '', $key = '' ) {
		$parts = explode( '.', (string) $key );

		if ( 2 !== count( $parts ) || 0 !== strpos( $parts[0], 'theme_mods_' ) || ! in_array( $parts[1], self::HTML_SETTINGS, true ) ) {
			return $format;
		}

		return RegisteredStringValidator::FORMAT_HTML;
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
		return self::option_name() === $option && is_customize_preview() ? false : $translate;
	}

	/**
	 * Records the stored address of every link setting.
	 *
	 * @param mixed $value Stored theme mods.
	 * @return mixed
	 */
	public function remember_links( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		foreach ( self::LINK_SETTINGS as $setting ) {
			if ( isset( $value[ $setting ] ) && is_string( $value[ $setting ] ) ) {
				$this->stored_links[ $setting ] = $value[ $setting ];
			}
		}

		return $value;
	}

	/**
	 * Translates the label of every social icon, keyed by its network.
	 *
	 * The icons are a list the Customizer can reorder, so a key built from an
	 * icon's place would hand its translation to another icon. The labels are
	 * registered everywhere, as the option translator does, and replaced only
	 * while a page renders for a visitor.
	 *
	 * @param mixed $value Stored theme mods.
	 * @return mixed
	 */
	public function translate_social_labels( $value ) {
		if ( $this->translating_social || ! is_array( $value ) || is_customize_preview() ) {
			return $value;
		}

		$this->translating_social = true;

		try {
			$group      = 'themes/' . get_template();
			$substitute = $this->renders_for_visitor();

			foreach ( self::SOCIAL_SETTINGS as $setting ) {
				if ( empty( $value[ $setting ]['items'] ) || ! is_array( $value[ $setting ]['items'] ) ) {
					continue;
				}

				foreach ( $value[ $setting ]['items'] as $index => $item ) {
					if ( ! is_array( $item ) || empty( $item['id'] ) || ! is_string( $item['id'] ) || ! isset( $item['label'] ) || ! is_string( $item['label'] ) ) {
						continue;
					}

					$label = $item['label'];
					$key   = self::option_name() . '.' . $setting . '.items.' . sanitize_key( $item['id'] ) . '.label';

					if ( '' === trim( $label ) || $this->strings->normalize_value( $label, StringManager::get_format( $group, $key ) ) !== trim( $label ) ) {
						continue;
					}

					$translated = $this->strings->get_string( $group, $key, $label );

					if ( $substitute && is_string( $translated ) && '' !== $translated ) {
						$value[ $setting ]['items'][ $index ]['label'] = $translated;
					}
				}
			}
		} finally {
			$this->translating_social = false;
		}

		return $value;
	}

	/**
	 * Points a header or mobile button link at the reader's language.
	 *
	 * @param mixed $value Link address.
	 * @return mixed
	 */
	public function localize_link( $value ) {
		if ( ! is_string( $value ) || '' === $value || ! $this->renders_for_visitor() ) {
			return $value;
		}

		$setting = substr( current_filter(), strlen( 'theme_mod_' ) );

		// A translator gave this language its own address.
		if ( isset( $this->stored_links[ $setting ] ) && $this->stored_links[ $setting ] !== $value ) {
			return $value;
		}

		$language = $this->url_manager->get_current_language();
		$default  = $this->url_manager->get_default_language();

		if ( ! is_array( $language ) || empty( $language['id'] ) || ( is_array( $default ) && isset( $default['id'] ) && $default['id'] === $language['id'] ) ) {
			return $value;
		}

		return $this->localize_url( $value, $language );
	}

	/**
	 * Returns the translatable keys of Kadence's theme mods.
	 *
	 * @return array<string, mixed>
	 */
	private function declarations() {
		$keys = array();

		$texts = array(
			// Header and footer builder.
			'header_html_content',
			'mobile_html_content',
			'footer_html_content',
			'header_button_label',
			'header_button_link',
			'mobile_button_label',
			'mobile_button_link',
			'header_cart_label',
			'header_mobile_cart_label',
			'header_search_label',
			'mobile_trigger_label',
			'footer_social_title',
			// Posts.
			'post_related_title',
		);

		// Social network addresses, so a language can link its own profile.
		foreach ( self::SOCIAL_NETWORKS as $network ) {
			$texts[] = $network . '_link';
		}

		foreach ( $texts as $setting ) {
			$keys[ $setting ] = array();
		}

		// Social icon labels are translated by translate_social_labels(), keyed by network.

		// Meta labels of every post type's title and archive.
		$keys['*_element_meta'] = array(
			'authorLabel'      => array(),
			'dateLabel'        => array(),
			'dateUpdatedLabel' => array(),
			'categoriesLabel'  => array(),
		);

		// WooCommerce single product extras.
		if ( self::translates_woocommerce() ) {
			$keys['product_content_element_price']    = array( 'shipping_statement' => array() );
			$keys['product_content_element_payments'] = array( 'title' => array() );
			// Listed by number: `feature_<n>_icon` holds an icon name.
			$keys['product_content_element_extras'] = array(
				'title'     => array(),
				'feature_1' => array(),
				'feature_2' => array(),
				'feature_3' => array(),
				'feature_4' => array(),
				'feature_5' => array(),
			);
		}

		/**
		 * Filters the Kadence theme mods that are translatable.
		 *
		 * Use it to add the settings of Kadence add-ons.
		 *
		 * @param array<string, mixed> $keys Theme mod declarations.
		 */
		return (array) apply_filters( 'shapetranslate_kadence_translatable_settings', $keys );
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
