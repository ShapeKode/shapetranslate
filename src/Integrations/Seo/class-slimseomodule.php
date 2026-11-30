<?php
/**
 * Slim SEO post field handling.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Seo;

use ShapeTranslate\Contracts\ModuleInterface;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the parts of Slim SEO's `slim_seo` array a key list cannot express.
 *
 * SlimSeoProvider makes the array travel into a new translation once. The
 * array also carries a canonical URL, which names the source's own address,
 * so it is taken out of the copy; a translation left without one gets its own
 * address as canonical, as every other page does.
 *
 * Machine translation reads only string fields, and this one is an array, so
 * its title and description are handed to the translator as items of their
 * own and written back into the translation's array afterwards. These hooks
 * fire only where machine translation exists.
 */
final class SlimSeoModule implements ModuleInterface {

	/**
	 * Prefix of the machine translation items this module adds.
	 *
	 * @var string
	 */
	const ITEM_PREFIX = 'slimseo:';

	/**
	 * Fields of the array written for a reader in one language.
	 *
	 * @var array<int, string>
	 */
	const TEXT_FIELDS = array( 'title', 'description' );

	/**
	 * Fields of the array that name one address and never travel.
	 *
	 * @var array<int, string>
	 */
	const ADDRESS_FIELDS = array( 'canonical' );

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		if ( ! defined( 'SLIM_SEO_VER' ) ) {
			return;
		}

		add_filter( 'shapetranslate_translate_post_meta_value', array( $this, 'filter_copied_value' ), 10, 2 );
		add_filter( 'shapetranslate_ai_post_items', array( $this, 'add_ai_items' ), 10, 2 );
		add_action( 'shapetranslate_ai_write_post_items', array( $this, 'write_ai_items' ), 10, 3 );
	}

	/**
	 * Removes the canonical from a `slim_seo` array copied into a translation.
	 *
	 * @param mixed  $value    Stored meta value.
	 * @param string $meta_key Meta key.
	 * @return mixed
	 */
	public function filter_copied_value( $value, $meta_key ) {
		if ( SlimSeoProvider::META_KEY !== $meta_key || ! is_array( $value ) ) {
			return $value;
		}

		return self::without_addresses( $value );
	}

	/**
	 * Adds the post's Slim SEO title and description to a machine translation.
	 *
	 * @param mixed   $items  Items integrations add.
	 * @param WP_Post $source Source post.
	 * @return mixed
	 */
	public function add_ai_items( $items, $source ) {
		if ( ! is_array( $items ) || ! $source instanceof WP_Post ) {
			return $items;
		}

		$data = get_post_meta( $source->ID, SlimSeoProvider::META_KEY, true );

		if ( ! is_array( $data ) ) {
			return $items;
		}

		foreach ( self::TEXT_FIELDS as $field ) {
			if ( isset( $data[ $field ] ) && self::is_prose( $data[ $field ] ) ) {
				$items[ self::ITEM_PREFIX . $field ] = array(
					'text'   => (string) $data[ $field ],
					'format' => 'text',
				);
			}
		}

		return $items;
	}

	/**
	 * Writes the translated title and description into the translation's array.
	 *
	 * The translation's own array is the base, so an image or noindex somebody
	 * set on it stays. A translation without one starts from the source's,
	 * canonical removed, as a copy would have.
	 *
	 * @param mixed $translated Every translated item, keyed as sent.
	 * @param int   $source_id  Source post.
	 * @param int   $target_id  Translated post.
	 * @return void
	 */
	public function write_ai_items( $translated, $source_id, $target_id ) {
		if ( ! is_array( $translated ) ) {
			return;
		}

		$texts = array();

		foreach ( self::TEXT_FIELDS as $field ) {
			$key = self::ITEM_PREFIX . $field;

			if ( isset( $translated[ $key ] ) && is_string( $translated[ $key ] ) && '' !== trim( $translated[ $key ] ) ) {
				$texts[ $field ] = sanitize_text_field( $translated[ $key ] );
			}
		}

		if ( empty( $texts ) ) {
			return;
		}

		$data = get_post_meta( absint( $target_id ), SlimSeoProvider::META_KEY, true );

		if ( ! is_array( $data ) || empty( $data ) ) {
			$source = get_post_meta( absint( $source_id ), SlimSeoProvider::META_KEY, true );
			$data   = is_array( $source ) ? self::without_addresses( $source ) : array();
		}

		update_post_meta( absint( $target_id ), SlimSeoProvider::META_KEY, wp_slash( array_merge( $data, $texts ) ) );
	}

	/**
	 * Returns a Slim SEO array without the fields that name one address.
	 *
	 * @param array<string, mixed> $data Slim SEO fields.
	 * @return array<string, mixed>
	 */
	public static function without_addresses( array $data ) {
		foreach ( self::ADDRESS_FIELDS as $field ) {
			unset( $data[ $field ] );
		}

		return $data;
	}

	/**
	 * Reports whether a field holds words to translate.
	 *
	 * A template made of Slim SEO variables only, such as
	 * `{{ post.title }} {{ sep }} {{ site.title }}`, renders in the page's
	 * language already and is left as it is.
	 *
	 * @param mixed $text Field value.
	 * @return bool
	 */
	public static function is_prose( $text ) {
		if ( ! is_string( $text ) || '' === trim( $text ) ) {
			return false;
		}

		$words = (string) preg_replace( '/\{\{.*?\}\}/s', '', $text );

		return 1 === preg_match( '/\p{L}/u', $words );
	}
}
