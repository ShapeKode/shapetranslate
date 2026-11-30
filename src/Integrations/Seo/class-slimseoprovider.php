<?php
/**
 * Slim SEO field locations.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Seo;

defined( 'ABSPATH' ) || exit;

/**
 * Names the Slim SEO post meta, term meta and options that belong to one language.
 *
 * Slim SEO keeps every field of a post in one array under the unprefixed key
 * `slim_seo`: title, description, social images, canonical and noindex. The
 * key is a public custom field, so without this declaration the generic
 * synchronization would overwrite a translated title on the next edit of the
 * source. Declared translatable, it is copied once into a new translation and
 * then left to it. SlimSeoModule takes the canonical out of that copy, because
 * it names the source's address.
 *
 * A term keeps the same array as term meta. Its fields are named here one by
 * one and read from and written into that array, so a term's translation gets
 * the title, description, images and noindex, and never the canonical.
 */
final class SlimSeoProvider extends SeoProvider {

	/**
	 * Meta key holding every Slim SEO field of a post or term.
	 *
	 * @var string
	 */
	const META_KEY = 'slim_seo';

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return 'slim-seo';
	}

	/**
	 * {@inheritdoc}
	 */
	protected function get_constants() {
		return array( 'SLIM_SEO_VER' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_translatable_meta_keys() {
		return array( self::META_KEY );
	}

	/**
	 * {@inheritdoc}
	 *
	 * The `slim_seo` option keeps one entry per page kind: `home`, each post
	 * type, each `<post type>_archive`, each taxonomy and `author`. Each entry
	 * holds a title and a description template, which are what a page without
	 * its own fields falls back to.
	 */
	public function get_option_declarations() {
		return array(
			'Slim SEO' => array(
				'slim_seo' => array(
					'*' => array(
						'title'       => true,
						'description' => true,
					),
				),
			),
		);
	}

	/**
	 * Returns the term fields written for a reader in one language.
	 *
	 * @return array<int, string>
	 */
	public function get_term_translatable_fields() {
		return array( 'title', 'description' );
	}

	/**
	 * Returns the term fields copied as they are.
	 *
	 * `canonical` is deliberately absent: it names one address.
	 *
	 * @return array<int, string>
	 */
	public function get_term_copied_fields() {
		return array( 'facebook_image', 'twitter_image', 'noindex' );
	}

	/**
	 * Returns one SEO field of a term.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 * @param string $field    Field name.
	 * @return mixed
	 */
	public function get_term_field( $term_id, $taxonomy, $field ) {
		$data = get_term_meta( absint( $term_id ), self::META_KEY, true );

		return is_array( $data ) && isset( $data[ $field ] ) ? $data[ $field ] : '';
	}

	/**
	 * Writes SEO fields of a term.
	 *
	 * Merged into the term's array, so fields not named here stay as they are.
	 *
	 * @param int                  $term_id  Term ID.
	 * @param string               $taxonomy Taxonomy.
	 * @param array<string, mixed> $values   Field values.
	 * @return void
	 */
	public function update_term_fields( $term_id, $taxonomy, array $values ) {
		$term_id = absint( $term_id );
		$data    = get_term_meta( $term_id, self::META_KEY, true );
		$data    = is_array( $data ) ? $data : array();

		foreach ( $values as $field => $value ) {
			$field = (string) $field;

			if ( in_array( $field, $this->get_term_translatable_fields(), true ) ) {
				$data[ $field ] = sanitize_text_field( (string) $value );
			} elseif ( in_array( $field, $this->get_term_copied_fields(), true ) ) {
				$data[ $field ] = $value;
			}
		}

		$data = array_filter( $data );

		if ( empty( $data ) ) {
			delete_term_meta( $term_id, self::META_KEY );

			return;
		}

		update_term_meta( $term_id, self::META_KEY, wp_slash( $data ) );
	}
}
