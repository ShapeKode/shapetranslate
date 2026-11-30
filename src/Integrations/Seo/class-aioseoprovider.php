<?php
/**
 * All in One SEO field locations.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Seo;

defined( 'ABSPATH' ) || exit;

/**
 * Names the All in One SEO meta and options that belong to one language.
 *
 * The fields All in One SEO prints are in a table of its own, which
 * AioseoModule copies. The meta keys here are the copies it keeps for
 * multilingual plugins. Its settings marked translatable are kept, flat, in
 * two options beside the settings themselves.
 */
final class AioseoProvider extends SeoProvider {

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return 'all-in-one-seo';
	}

	/**
	 * {@inheritdoc}
	 */
	protected function get_constants() {
		return array( 'AIOSEO_VERSION' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_translatable_meta_keys() {
		return array(
			'_aioseo_title',
			'_aioseo_description',
			'_aioseo_keywords',
			'_aioseo_og_title',
			'_aioseo_og_description',
			'_aioseo_og_article_section',
			'_aioseo_og_article_tags',
			'_aioseo_twitter_title',
			'_aioseo_twitter_description',
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_option_declarations() {
		return array(
			'All in One SEO' => array(
				'aioseo_options_localized'         => array( '*' => true ),
				'aioseo_options_dynamic_localized' => array( '*' => true ),
			),
		);
	}
}
