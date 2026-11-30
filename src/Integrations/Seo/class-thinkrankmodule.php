<?php
/**
 * ThinkRank SEO settings and field handling.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Seo;

use ShapeTranslate\Contracts\ModuleInterface;
use ShapeTranslate\StringTranslation\StringManager;
use ShapeTranslate\Taxonomy\TermTranslationManager;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the parts of ThinkRank a list of field names cannot express.
 *
 * Its Site Identity settings are rows of a table of its own, handed to the
 * front end through one filter, where they are translated. Its settings
 * screens read the table directly, so they always load the originals.
 */
final class ThinkRankModule implements ModuleInterface {

	/**
	 * String group of the Site Identity texts.
	 *
	 * @var string
	 */
	const STRING_GROUP = 'ThinkRank';

	/**
	 * Meta key of a post's focus keywords, a list.
	 *
	 * @var string
	 */
	const KEYWORDS_KEY = '_thinkrank_focus_keywords';

	/**
	 * Meta key of a post's primary term, in whichever taxonomy its type uses.
	 *
	 * @var string
	 */
	const PRIMARY_TERM_KEY = '_thinkrank_primary_category';

	/**
	 * Site Identity settings a visitor or a search engine reads.
	 *
	 * @var array<int, string>
	 */
	const IDENTITY_KEYS = array(
		'site_name',
		'site_description',
		'tagline',
		'alternate_name',
		'homepage_title',
		'homepage_description',
		'post_title',
		'page_title',
		'category_title',
		'tag_title',
		'author_title',
		'search_title',
		'archive_title',
		'default_meta_description',
		'breadcrumb_home_text',
		'breadcrumb_prefix',
		'hero_title',
		'hero_subtitle',
		'hero_cta_text',
	);

	/**
	 * Registered string service.
	 *
	 * @var StringManager
	 */
	private $strings;

	/**
	 * Term translation manager.
	 *
	 * @var TermTranslationManager
	 */
	private $term_translations;

	/**
	 * Constructor.
	 *
	 * @param StringManager          $strings           Registered string service.
	 * @param TermTranslationManager $term_translations Term translation manager.
	 */
	public function __construct( StringManager $strings, TermTranslationManager $term_translations ) {
		$this->strings           = $strings;
		$this->term_translations = $term_translations;
	}

	/**
	 * Reports whether ThinkRank is loaded.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return defined( 'THINKRANK_VERSION' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		if ( ! self::is_active() ) {
			return;
		}

		// After ThinkRank's own wpml-config.xml, which leaves both keys out.
		add_filter( 'shapetranslate_copy_post_meta_keys', array( $this, 'add_meta_keys' ), 20, 2 );
		add_filter( 'shapetranslate_translate_post_meta_value', array( $this, 'translate_primary_term' ), 20, 3 );
		add_filter( 'thinkrank_site_identity_settings', array( $this, 'translate_identity' ), 5 );

		// After REST requests have been answered: a settings form must load the originals.
		add_action( 'parse_request', array( $this, 'reload_settings' ), 100 );
	}

	/**
	 * Adds the keys copied into a new translation.
	 *
	 * @param mixed $keys Meta keys.
	 * @param bool  $sync True during synchronization.
	 * @return mixed
	 */
	public function add_meta_keys( $keys, $sync = false ) {
		if ( ! is_array( $keys ) || $sync ) {
			return $keys;
		}

		return array_values( array_unique( array_merge( $keys, array( self::KEYWORDS_KEY, self::PRIMARY_TERM_KEY ) ) ) );
	}

	/**
	 * Points a copied primary term at its translation.
	 *
	 * @param mixed  $value       Stored meta value.
	 * @param string $meta_key    Meta key.
	 * @param string $language_id Target language.
	 * @return mixed
	 */
	public function translate_primary_term( $value, $meta_key, $language_id = '' ) {
		if ( self::PRIMARY_TERM_KEY !== $meta_key || ! is_scalar( $value ) || 0 === absint( $value ) ) {
			return $value;
		}

		$term = get_term( absint( $value ) );

		if ( ! $term instanceof WP_Term || ! $this->term_translations->supports_taxonomy( $term->taxonomy ) ) {
			return $value;
		}

		$translated = absint( $this->term_translations->get_translation( $term->term_id, $term->taxonomy, (string) $language_id ) );

		// An untranslated term keeps the identifier it had.
		return 0 < $translated ? $translated : $value;
	}

	/**
	 * Translates the Site Identity texts on their way to the front end.
	 *
	 * A text equal to the site's own title or tagline is left alone: WordPress
	 * already answers those in the page's language, and ThinkRank fills unset
	 * settings with them. This runs before ThinkRank's own use of a Polylang
	 * API, which then finds the translated text and leaves it.
	 *
	 * @param mixed $settings Site Identity settings.
	 * @return mixed
	 */
	public function translate_identity( $settings ) {
		if ( ! is_array( $settings ) || is_admin() ) {
			return $settings;
		}

		$site = array( (string) get_bloginfo( 'name' ), (string) get_bloginfo( 'description' ) );

		foreach ( self::IDENTITY_KEYS as $key ) {
			if ( isset( $settings[ $key ] ) && self::is_prose( $settings[ $key ] ) && ! in_array( $settings[ $key ], $site, true ) ) {
				$settings[ $key ] = $this->strings->get_string( self::STRING_GROUP, 'site_identity.' . $key, $settings[ $key ] );
			}
		}

		return $settings;
	}

	/**
	 * Makes ThinkRank read its title templates again, translated this time.
	 *
	 * @return void
	 */
	public function reload_settings() {
		$settings = array( '\ThinkRank\SEO\Content_Type_Settings', 'flush_cache' );

		if ( ! is_admin() && is_callable( $settings ) ) {
			call_user_func( $settings );
		}
	}

	/**
	 * Reports whether a text holds words besides variables such as `%title%`.
	 *
	 * @param mixed $text Text.
	 * @return bool
	 */
	public static function is_prose( $text ) {
		return is_string( $text ) && 1 === preg_match( '/\p{L}/u', (string) preg_replace( '/%%?[A-Za-z0-9_-]+(?:\([^)%]*\))?%%?/', '', $text ) );
	}
}
