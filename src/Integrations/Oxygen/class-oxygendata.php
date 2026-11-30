<?php
/**
 * Oxygen data helpers.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Oxygen;

defined( 'ABSPATH' ) || exit;

/**
 * Knows where Oxygen 6 keeps its designs and which values point at other posts.
 *
 * Oxygen 6 runs on the Breakdance engine in "oxygen" mode: every design is a
 * node tree stored as JSON inside JSON under `_oxygen_data`, and the theme is
 * replaced by Oxygen's own templates, headers, footers and global blocks.
 */
final class OxygenData {

	/**
	 * Meta key holding a design: `{"tree_json_string":"<tree JSON>"}`.
	 *
	 * @var string
	 */
	const DATA_META_KEY = '_oxygen_data';

	/**
	 * Meta key holding a template's type and display conditions.
	 *
	 * @var string
	 */
	const SETTINGS_META_KEY = '_oxygen_template_settings';

	/**
	 * Post type of global blocks (Oxygen components).
	 *
	 * @var string
	 */
	const BLOCK_POST_TYPE = 'oxygen_block';

	/**
	 * Post types Oxygen chooses per request: templates, headers, footers and popups.
	 *
	 * Popups keep their Breakdance name in Oxygen mode.
	 *
	 * @var string[]
	 */
	const TEMPLATE_POST_TYPES = array( 'oxygen_template', 'oxygen_header', 'oxygen_footer', 'breakdance_popup' );

	/**
	 * Tree properties that hold the identifier of a global block.
	 *
	 * The Component element keeps it in `content.content.block.componentId`;
	 * the loop elements keep the repeated block and their alternates in
	 * `global_block`, and the block shown for an empty loop in `when_empty`.
	 *
	 * @var string[]
	 */
	const REFERENCE_KEYS = array( 'componentId', 'global_block', 'when_empty' );

	/**
	 * Whether Oxygen 6 is running.
	 *
	 * Breakdance shares the engine but stores everything under other names, so
	 * only the Oxygen mode counts.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return defined( 'BREAKDANCE_MODE' ) && 'oxygen' === BREAKDANCE_MODE;
	}

	/**
	 * Returns every post type of Oxygen content that is translated.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		return array_merge( self::TEMPLATE_POST_TYPES, array( self::BLOCK_POST_TYPE ) );
	}

	/**
	 * Returns the meta keys a new translation copies from its source.
	 *
	 * The generated CSS cache (`_oxygen_css_file_paths_cache`,
	 * `_oxygen_dependency_cache`) is left out on purpose: its class names carry
	 * the post ID, and Oxygen builds a fresh cache for the translation the
	 * first time it is shown.
	 *
	 * @return string[]
	 */
	public static function copied_meta_keys() {
		return array( self::DATA_META_KEY, self::SETTINGS_META_KEY, '_oxygen_futurelayer_meta' );
	}

	/**
	 * Points every global block a stored design uses at another post.
	 *
	 * @param mixed    $value  Stored `_oxygen_data` value, as returned by get_post_meta().
	 * @param callable $mapper Receives a block ID and returns the ID to use instead.
	 * @return mixed The value with mapped references, or the value unchanged.
	 */
	public static function map_stored_design( $value, callable $mapper ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}

		$wrapper = json_decode( $value, true );

		if ( ! is_array( $wrapper ) || ! isset( $wrapper['tree_json_string'] ) || ! is_string( $wrapper['tree_json_string'] ) ) {
			return $value;
		}

		$tree = json_decode( $wrapper['tree_json_string'], true );

		if ( ! is_array( $tree ) ) {
			return $value;
		}

		$changed = false;
		$mapped  = self::map_references( $tree, $mapper, $changed );

		// Untouched designs stay byte for byte what Oxygen wrote.
		if ( ! $changed ) {
			return $value;
		}

		$tree_json = wp_json_encode( $mapped, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		if ( false === $tree_json ) {
			return $value;
		}

		$wrapper['tree_json_string'] = $tree_json;
		$encoded                     = wp_json_encode( $wrapper, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		return false === $encoded ? $value : $encoded;
	}

	/**
	 * Points global block identifiers inside part of a tree at other posts.
	 *
	 * @param array<mixed> $data    A tree, a node or a node's properties.
	 * @param callable     $mapper  Receives a block ID and returns the ID to use instead.
	 * @param bool         $changed Set to true when a reference changed.
	 * @param int          $depth   Current nesting depth.
	 * @return array<mixed>
	 */
	public static function map_references( array $data, callable $mapper, &$changed = false, $depth = 0 ) {
		// Designs are nested deeply but never this deep; stop runaway input.
		if ( 64 < $depth ) {
			return $data;
		}

		foreach ( $data as $key => $item ) {
			if ( is_array( $item ) ) {
				$data[ $key ] = self::map_references( $item, $mapper, $changed, $depth + 1 );
				continue;
			}

			if ( ! is_string( $key ) || ! in_array( $key, self::REFERENCE_KEYS, true ) || ! is_numeric( $item ) ) {
				continue;
			}

			$block_id = absint( $item );

			if ( 1 > $block_id ) {
				continue;
			}

			$mapped = absint( call_user_func( $mapper, $block_id ) );

			if ( 0 < $mapped && $mapped !== $block_id ) {
				// Keep the stored type: Oxygen compares some of these strictly.
				$data[ $key ] = is_string( $item ) ? (string) $mapped : $mapped;
				$changed      = true;
			}
		}

		return $data;
	}
}
