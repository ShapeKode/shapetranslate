<?php
/**
 * All in One SEO settings and post fields.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Seo;

use ShapeTranslate\Contracts\ModuleInterface;
use ShapeTranslate\StringTranslation\StringManager;
use ShapeTranslate\Taxonomy\TermTranslationManager;

defined( 'ABSPATH' ) || exit;

/**
 * Handles what All in One SEO keeps outside post meta.
 *
 * - Its post fields are a row of its own table, which no meta copy reaches.
 *   The row's fields are copied once into a new translation, like any SEO
 *   plugin's, and then belong to it. The canonical URL and the results of
 *   analysing the source's text never travel.
 * - Its settings are read while plugins load, before their translations are
 *   attached. The translatable ones are read again once the request's language
 *   is known.
 */
final class AioseoModule implements ModuleInterface {

	/**
	 * String group of texts that are not in a translatable option.
	 *
	 * @var string
	 */
	const STRING_GROUP = 'All in One SEO';

	/**
	 * Columns of a post's row copied into a new translation.
	 *
	 * @var array<int, string>
	 */
	const COPIED_COLUMNS = array(
		'title',
		'description',
		'keywords',
		'keyphrases',
		'focus_keyword',
		'additional_keywords',
		'og_title',
		'og_description',
		'og_object_type',
		'og_image_type',
		'og_image_custom_url',
		'og_image_custom_fields',
		'og_image_url',
		'og_image_width',
		'og_image_height',
		'og_video',
		'og_article_section',
		'og_article_tags',
		'twitter_use_og',
		'twitter_card',
		'twitter_image_type',
		'twitter_image_custom_url',
		'twitter_image_custom_fields',
		'twitter_image_url',
		'twitter_title',
		'twitter_description',
		'pillar_content',
		'robots_default',
		'robots_noindex',
		'robots_noarchive',
		'robots_nosnippet',
		'robots_nofollow',
		'robots_noimageindex',
		'robots_noodp',
		'robots_notranslate',
		'robots_max_snippet',
		'robots_max_videopreview',
		'robots_max_imagepreview',
		'priority',
		'frequency',
		'limit_modified_date',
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
	 * Reports whether All in One SEO is loaded.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return defined( 'AIOSEO_VERSION' ) && function_exists( 'aioseo' );
	}

	/**
	 * Returns the row of a post, or null when its model is not available.
	 *
	 * @param int $post_id Post ID.
	 * @return object|null
	 */
	public static function get_row( $post_id ) {
		$model = '\AIOSEO\Plugin\Common\Models\Post';

		if ( ! self::is_active() || ! is_callable( array( $model, 'getPost' ) ) ) {
			return null;
		}

		$row = call_user_func( array( $model, 'getPost' ), absint( $post_id ) );

		return is_object( $row ) && is_callable( array( $row, 'exists' ) ) && is_callable( array( $row, 'save' ) ) ? $row : null;
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		if ( ! self::is_active() ) {
			return;
		}

		add_action( 'shapetranslate_translation_created', array( $this, 'copy_post_fields' ), 10, 3 );
		add_filter( 'aioseo_breadcrumbs_trail', array( $this, 'translate_home_label' ) );

		// After REST requests have been answered: a settings form must load the originals.
		add_action( 'parse_request', array( $this, 'reload_settings' ), 100 );
	}

	/**
	 * Copies the SEO fields of a post into its new translation.
	 *
	 * @param int                  $post_id   New translation.
	 * @param int                  $source_id Source post.
	 * @param array<string, mixed> $language  Target language record.
	 * @return void
	 */
	public function copy_post_fields( $post_id, $source_id, $language = array() ) {
		$source = self::get_row( $source_id );

		if ( null === $source || ! $source->exists() ) {
			return;
		}

		$target = self::get_row( $post_id );

		if ( null === $target ) {
			return;
		}

		/**
		 * Filters the All in One SEO columns copied into a new translation.
		 *
		 * @param array<int, string> $columns Columns of the aioseo_posts table.
		 */
		$columns = (array) apply_filters( 'shapetranslate_aioseo_copied_columns', self::COPIED_COLUMNS );

		foreach ( $columns as $column ) {
			if ( is_string( $column ) && property_exists( $source, $column ) ) {
				$target->$column = $source->$column;
			}
		}

		$target->post_id = absint( $post_id );

		if ( ! empty( $source->primary_term ) && is_array( $language ) && isset( $language['id'] ) ) {
			$target->primary_term = $this->translate_primary_terms( $source->primary_term, (string) $language['id'] );
		}

		$target->save();
	}

	/**
	 * Returns a primary term value pointing at translated terms.
	 *
	 * @param mixed  $value       Term IDs by taxonomy, decoded or as JSON.
	 * @param string $language_id Target language.
	 * @return mixed
	 */
	private function translate_primary_terms( $value, $language_id ) {
		$terms = json_decode( is_string( $value ) ? $value : (string) wp_json_encode( $value ), true );

		if ( ! is_array( $terms ) ) {
			return $value;
		}

		foreach ( $terms as $taxonomy => $term_id ) {
			if ( ! is_string( $taxonomy ) || ! is_scalar( $term_id ) || ! $this->term_translations->supports_taxonomy( $taxonomy ) ) {
				continue;
			}

			$translated = absint( $this->term_translations->get_translation( absint( $term_id ), $taxonomy, $language_id ) );

			// An untranslated term keeps the identifier it had.
			if ( 0 < $translated ) {
				$terms[ $taxonomy ] = $translated;
			}
		}

		$json = (string) wp_json_encode( $terms );

		return is_string( $value ) ? $json : json_decode( $json );
	}

	/**
	 * Makes All in One SEO read its translatable settings again.
	 *
	 * @return void
	 */
	public function reload_settings() {
		if ( is_admin() ) {
			return;
		}

		foreach ( array(
			'options'        => 'aioseo_options_localized',
			'dynamicOptions' => 'aioseo_options_dynamic_localized',
		) as $property => $option ) {
			$settings  = isset( aioseo()->$property ) ? aioseo()->$property : null;
			$localized = get_option( $option );

			if ( ! is_object( $settings ) || ! property_exists( $settings, 'localized' ) || ! is_array( $localized ) ) {
				continue;
			}

			$settings->localized = $localized;

			// The values held from here on are translations, which must not be saved as originals.
			add_filter( 'pre_update_option_' . $option, array( $this, 'keep_stored_settings' ), 10, 2 );
		}
	}

	/**
	 * Keeps a setting as it is stored, for the rest of a page request.
	 *
	 * @param mixed $value     New value.
	 * @param mixed $old_value Value as read on this request.
	 * @return mixed
	 */
	public function keep_stored_settings( $value, $old_value ) {
		return $old_value;
	}

	/**
	 * Translates the breadcrumb Home label, which is not a translatable option.
	 *
	 * @param mixed $trail Breadcrumbs.
	 * @return mixed
	 */
	public function translate_home_label( $trail ) {
		if ( ! is_array( $trail ) ) {
			return $trail;
		}

		foreach ( $trail as $index => $crumb ) {
			if ( is_array( $crumb ) && isset( $crumb['type'], $crumb['label'] ) && 'homePage' === $crumb['type'] && is_string( $crumb['label'] ) && $crumb['label'] === aioseo()->options->breadcrumbs->homepageLabel ) {
				$trail[ $index ]['label'] = $this->strings->get_string( self::STRING_GROUP, 'breadcrumbs.homepageLabel', $crumb['label'] );
			}
		}

		return $trail;
	}
}
