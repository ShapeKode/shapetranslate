<?php
/**
 * SEOPress field handling.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Seo;

use ShapeTranslate\Contracts\ModuleInterface;
use ShapeTranslate\Taxonomy\TermTranslationManager;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the parts of SEOPress a list of field names cannot express.
 *
 * SEOPress's own wpml-config.xml asks for the canonical and the redirection of
 * a post to be carried into its translations. Both name one address, so a
 * translation would point search engines, or its visitors, at its source.
 */
final class SeoPressModule implements ModuleInterface {

	/**
	 * Meta key of the primary term SEOPress stores without a taxonomy name.
	 *
	 * @var string
	 */
	const PRIMARY_TERM_KEY = '_seopress_robots_primary_cat';

	/**
	 * Meta key of a post's canonical URL.
	 *
	 * @var string
	 */
	const CANONICAL_KEY = '_seopress_robots_canonical';

	/**
	 * Prefix of a post's redirection settings.
	 *
	 * @var string
	 */
	const REDIRECTION_PREFIX = '_seopress_redirections_';

	/**
	 * Term translation manager.
	 *
	 * @var TermTranslationManager
	 */
	private $term_translations;

	/**
	 * Constructor.
	 *
	 * @param TermTranslationManager $term_translations Term translation manager.
	 */
	public function __construct( TermTranslationManager $term_translations ) {
		$this->term_translations = $term_translations;
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		if ( ! defined( 'SEOPRESS_VERSION' ) && ! defined( 'SEOPRESS_PRO_VERSION' ) ) {
			return;
		}

		// After the keys of SEOPress's wpml-config.xml were added.
		add_filter( 'shapetranslate_copy_post_meta_keys', array( $this, 'remove_address_keys' ), 20 );
		add_filter( 'shapetranslate_translate_post_meta_value', array( $this, 'translate_primary_term' ), 20, 3 );
	}

	/**
	 * Keeps the fields that name one address with the post that owns them.
	 *
	 * @param mixed $keys Meta keys.
	 * @return mixed
	 */
	public function remove_address_keys( $keys ) {
		if ( ! is_array( $keys ) ) {
			return $keys;
		}

		$kept = array();

		foreach ( $keys as $key ) {
			if ( self::CANONICAL_KEY !== $key && 0 !== strpos( (string) $key, self::REDIRECTION_PREFIX ) ) {
				$kept[] = $key;
			}
		}

		return $kept;
	}

	/**
	 * Points a copied primary term of another taxonomy at its translation.
	 *
	 * SEOPress keeps a product's primary category under the key it uses for a
	 * post's, so the taxonomy is read from the term. Categories are already
	 * handled through the provider.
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

		if ( ! $term instanceof WP_Term || 'category' === $term->taxonomy || ! $this->term_translations->supports_taxonomy( $term->taxonomy ) ) {
			return $value;
		}

		$translated = absint( $this->term_translations->get_translation( $term->term_id, $term->taxonomy, (string) $language_id ) );

		// An untranslated term keeps the identifier it had.
		return 0 < $translated ? $translated : $value;
	}
}
