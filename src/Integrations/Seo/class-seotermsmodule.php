<?php
/**
 * SEO plugin term field handling.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Seo;

use ShapeTranslate\Contracts\ModuleInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Copies a category's or tag's SEO fields into its new translation.
 *
 * Like a post's, they are copied once so the translator starts from the
 * source's text, and then belong to the translation.
 */
final class SeoTermsModule implements ModuleInterface {

	/**
	 * Providers that describe term fields.
	 *
	 * @var array<int, SeoProvider>
	 */
	private $providers;

	/**
	 * Constructor.
	 *
	 * @param array<int, SeoProvider> $providers Providers that describe term fields.
	 */
	public function __construct( array $providers ) {
		$this->providers = $providers;
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		add_action( 'shapetranslate_term_translation_created', array( $this, 'copy_term_fields' ), 10, 3 );
	}

	/**
	 * Copies the fields of a source term into its translation.
	 *
	 * @param int    $term_id   New translated term.
	 * @param int    $source_id Source term.
	 * @param string $taxonomy  Taxonomy.
	 * @return void
	 */
	public function copy_term_fields( $term_id, $source_id, $taxonomy ) {
		foreach ( $this->providers as $provider ) {
			if ( ! $provider->is_active() ) {
				continue;
			}

			$values = array();

			foreach ( array_merge( $provider->get_term_translatable_fields(), $provider->get_term_copied_fields() ) as $field ) {
				$value = $provider->get_term_field( (int) $source_id, (string) $taxonomy, $field );

				if ( '' !== $value && null !== $value && array() !== $value ) {
					$values[ $field ] = $value;
				}
			}

			if ( ! empty( $values ) ) {
				$provider->update_term_fields( (int) $term_id, (string) $taxonomy, $values );
			}
		}
	}
}
