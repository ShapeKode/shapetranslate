<?php
/**
 * ThinkRank SEO field locations.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Seo;

defined( 'ABSPATH' ) || exit;

/**
 * Names the ThinkRank post meta, term meta and options that belong to one language.
 *
 * ThinkRank keeps a term's fields as term meta under the same keys as a post's.
 * Its title and description templates are in one option, with a row per post
 * type and per taxonomy. ThinkRankModule handles the rest.
 */
final class ThinkRankProvider extends SeoProvider {

	/**
	 * Fields written for a reader in one language, of posts and terms.
	 *
	 * @var array<int, string>
	 */
	const TEXT_KEYS = array(
		'_thinkrank_seo_title',
		'_thinkrank_meta_description',
		'_thinkrank_focus_keyword',
		'_thinkrank_og_title',
		'_thinkrank_og_description',
		'_thinkrank_twitter_title',
		'_thinkrank_twitter_description',
	);

	/**
	 * Fields carried across unchanged, of posts and terms.
	 *
	 * `_thinkrank_canonical_url` is deliberately absent: it names one address,
	 * and a translation has its own.
	 *
	 * @var array<int, string>
	 */
	const COPIED_KEYS = array(
		'_thinkrank_og_image',
		'_thinkrank_twitter_image',
		'_thinkrank_robots_meta_enabled',
		'_thinkrank_robots_meta',
		'_thinkrank_advanced_robots_meta',
	);

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return 'thinkrank';
	}

	/**
	 * {@inheritdoc}
	 */
	protected function get_constants() {
		return array( 'THINKRANK_VERSION' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_translatable_meta_keys() {
		return self::TEXT_KEYS;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_copied_meta_keys() {
		return array_merge( self::COPIED_KEYS, array( '_thinkrank_pillar_content' ) );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_option_declarations() {
		return array(
			'ThinkRank' => array(
				'thinkrank_global_seo_settings' => array(
					'*' => array(
						'title'               => true,
						'description'         => true,
						'archive_title'       => true,
						'archive_description' => true,
					),
				),
			),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_term_translatable_fields() {
		return self::TEXT_KEYS;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_term_copied_fields() {
		return self::COPIED_KEYS;
	}
}
