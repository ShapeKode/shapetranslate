<?php
/**
 * OceanWP theme compatibility.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\OceanWP;

use ShapeTranslate\Content\PostTranslationManager;
use ShapeTranslate\Contracts\ModuleInterface;
use ShapeTranslate\Routing\LanguageUrlManager;
use ShapeTranslate\StringTranslation\OptionStringTranslator;
use ShapeTranslate\StringTranslation\RegisteredStringValidator;

defined( 'ABSPATH' ) || exit;

/**
 * Translates what OceanWP keeps in its Customizer settings.
 *
 * OceanWP's own wpml-config.xml names most of its texts, but only under the
 * parent theme's theme mods, so a child theme lost them, and it leaves out the
 * breadcrumb texts, the header search label and the social profiles. Every text
 * is declared here for the active (child) theme, in the group the theme's
 * wpml-config.xml is read into:
 *
 * - top bar content, after header content and the footer copyright, which keep
 *   their markup;
 * - mobile menu texts, blog infinite scroll texts, breadcrumb home, search and
 *   404 texts, the header search form label;
 * - the top bar and menu social profile addresses and the Facebook page address,
 *   so a language can link its own pages;
 * - the texts of the OceanWP extensions the theme's file lists.
 *
 * The header, footer, top bar, navigation, social and 404 templates chosen in
 * the Customizer show their translation in the reader's language, as OceanWP
 * does with Polylang, when one is published.
 *
 * OceanWP's WooCommerce texts are translated only when
 * `shapetranslate_oceanwp_woocommerce_texts` says so, which ShapeTranslate
 * Pro's WooCommerce integration does.
 */
final class OceanWPModule implements ModuleInterface {

	/**
	 * Theme mods that hold text.
	 *
	 * @var array<int, string>
	 */
	const TEXT_SETTINGS = array(
		'ocean_footer_copyright_text',
		'ocean_top_bar_content',
		'ocean_after_header_content',
		'ocean_mobile_menu_text',
		'ocean_mobile_menu_close_text',
		'ocean_mobile_menu_close_btn_text',
		'ocean_blog_infinite_scroll_last_text',
		'ocean_blog_infinite_scroll_error_text',
		'ocean_breadcrumb_translation_home',
		'ocean_breadcrumb_translation_search',
		'ocean_breadcrumb_translation_error',
		'ocean_custom_header_search_form_label',
		'ocean_facebook_page_url',
		'ocean_edd_menu_icon_custom_link',
		// Social profile addresses, keyed by network.
		'ocean_top_bar_social_profiles',
		'ocean_menu_social_profiles',
		// OceanWP extensions: Social Sharing, Cookie Notice, Footer Callout,
		// Popup Login, Side Panel and Sticky Footer.
		'oss_social_share_heading',
		'ocn_content',
		'ocn_button_text',
		'ofc_callout_text',
		'ofc_callout_button_url',
		'ofc_callout_button_txt',
		'opl_popup_login_logged_in_custom',
		'opl_popup_login_text',
		'opl_popup_logout_text',
		'opl_popup_logout_url',
		'opl_popup_login_text_title',
		'opl_popup_login_text_content',
		'opl_popup_register_text_title',
		'opl_popup_register_text_content',
		'opl_popup_lost_password_text_title',
		'opl_popup_lost_password_text_content',
		'osp_side_panel_open_btn_text',
		'osp_close_button_text',
		'osf_text',
	);

	/**
	 * WooCommerce theme mods that hold text.
	 *
	 * @var array<int, string>
	 */
	const WOOCOMMERCE_TEXT_SETTINGS = array(
		'ocean_woo_menu_icon_custom_link',
		'ocean_woo_off_canvas_filter_text',
		'ocean_woo_infinite_scroll_last_text',
		'ocean_woo_infinite_scroll_error_text',
		'ocean_woo_pagination_load_more_text',
		'ocean_woo_pagination_load_more_no_more_posts_text',
		'ocean_shop_msg_text',
		'ocean_woo_single_cond_msg_text',
		// Ocean Product Sharing popup.
		'owp_popup_title_text',
		'owp_popup_content',
		'owp_popup_continue_btn_text',
		'owp_popup_cart_btn_text',
		'owp_popup_bottom_text',
	);

	/**
	 * Theme mods that hold markup.
	 *
	 * @var array<int, string>
	 */
	const HTML_SETTINGS = array( 'ocean_footer_copyright_text', 'ocean_top_bar_content', 'ocean_after_header_content', 'ocn_content', 'ofc_callout_text' );

	/**
	 * Theme mods that name a template post.
	 *
	 * @var array<int, string>
	 */
	const TEMPLATE_SETTINGS = array(
		'ocean_header_template',
		'ocean_custom_nav_template',
		'ocean_vertical_header_template',
		'ocean_vertical_header_bottom_template',
		'ocean_menu_social_template',
		'ocean_top_bar_template',
		'ocean_top_bar_social_alt_template',
		'ocean_footer_widgets_template',
		'ocean_error_page_template',
	);

	/**
	 * Option translator.
	 *
	 * @var OptionStringTranslator
	 */
	private $options;

	/**
	 * Post translation relationships.
	 *
	 * @var PostTranslationManager
	 */
	private $posts;

	/**
	 * Language URL service.
	 *
	 * @var LanguageUrlManager
	 */
	private $url_manager;

	/**
	 * Constructor.
	 *
	 * @param OptionStringTranslator $options     Shared option translator.
	 * @param PostTranslationManager $posts       Post translation relationships.
	 * @param LanguageUrlManager     $url_manager Language URL service.
	 */
	public function __construct( OptionStringTranslator $options, PostTranslationManager $posts, LanguageUrlManager $url_manager ) {
		$this->options     = $options;
		$this->posts       = $posts;
		$this->url_manager = $url_manager;
	}

	/**
	 * Reports whether OceanWP is the active theme, or the parent of it.
	 *
	 * @return bool
	 */
	public static function is_active() {
		/**
		 * Filters whether the OceanWP integration runs.
		 *
		 * @param bool $active Whether OceanWP is the active (parent) theme.
		 */
		return (bool) apply_filters( 'shapetranslate_oceanwp_active', 'oceanwp' === get_template() );
	}

	/**
	 * Reports whether OceanWP's WooCommerce texts are translated.
	 *
	 * @return bool
	 */
	public static function translates_woocommerce() {
		/**
		 * Filters whether OceanWP's WooCommerce texts are translated.
		 *
		 * ShapeTranslate Pro's WooCommerce integration turns it on.
		 *
		 * @param bool $translate Whether the WooCommerce texts are translated.
		 */
		return (bool) apply_filters( 'shapetranslate_oceanwp_woocommerce_texts', false );
	}

	/**
	 * Returns the option OceanWP's theme mods are stored in.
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

		foreach ( self::TEMPLATE_SETTINGS as $setting ) {
			add_filter( 'theme_mod_' . $setting, array( $this, 'localize_template' ) );
		}
	}

	/**
	 * Stores OceanWP's markup settings as HTML strings.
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
	 * @param bool   $translate Whether the option is translated.
	 * @param string $option    Option name.
	 * @return bool
	 */
	public function keep_customizer_values( $translate, $option = '' ) {
		return self::option_name() === $option && is_customize_preview() ? false : $translate;
	}

	/**
	 * Returns the translation of a template chosen in the Customizer.
	 *
	 * A template without a published translation in the reader's language is
	 * shown as it is.
	 *
	 * @param mixed $value Template post ID.
	 * @return mixed
	 */
	public function localize_template( $value ) {
		$template_id = is_numeric( $value ) ? absint( $value ) : 0;

		if ( 1 > $template_id || ! $this->renders_for_visitor() ) {
			return $value;
		}

		$language = $this->url_manager->get_current_language();

		if ( ! is_array( $language ) || empty( $language['id'] ) ) {
			return $value;
		}

		$translation_id = absint( $this->posts->get_translation( $template_id, (string) $language['id'] ) );

		if ( 1 > $translation_id || $translation_id === $template_id || 'publish' !== get_post_status( $translation_id ) ) {
			return $value;
		}

		return is_string( $value ) ? (string) $translation_id : $translation_id;
	}

	/**
	 * Returns the translatable keys of OceanWP's theme mods.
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
		 * Filters the OceanWP theme mods that are translatable.
		 *
		 * Use it to add the settings of OceanWP extensions.
		 *
		 * @param array<string, mixed> $keys Theme mod declarations.
		 */
		return (array) apply_filters( 'shapetranslate_oceanwp_translatable_settings', $keys );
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
