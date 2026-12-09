<?php
/**
 * Brizy data helpers.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Brizy;

defined( 'ABSPATH' ) || exit;

/**
 * Knows where Brizy keeps its designs and how its display rules name posts and terms.
 *
 * Brizy stores a design in post meta whose keys start with `brizy`: the
 * editor data and compiled HTML under `brizy`, the compiled sections, the
 * editor and compiler versions, and the `brizy_post_uid` that global blocks
 * are looked up by. Templates, popups and global blocks also carry display
 * rules under `brizy-rules`.
 */
final class BrizyData {

	/**
	 * Meta key holding the identifier Brizy finds an entity by.
	 *
	 * @var string
	 */
	const UID_META_KEY = 'brizy_post_uid';

	/**
	 * Meta key listing the global blocks an entity places.
	 *
	 * @var string
	 */
	const DEPENDENCIES_META_KEY = 'brizy_dependencies';

	/**
	 * Meta key holding the Brizy version a post was compiled with.
	 *
	 * @var string
	 */
	const COMPILER_VERSION_META_KEY = 'brizy-post-compiler-version';

	/**
	 * Post type of global blocks.
	 *
	 * @var string
	 */
	const GLOBAL_BLOCK_POST_TYPE = 'brizy-global-block';

	/**
	 * Post type of popups.
	 *
	 * @var string
	 */
	const POPUP_POST_TYPE = 'editor-popup';

	/**
	 * Post type of theme templates.
	 *
	 * @var string
	 */
	const TEMPLATE_POST_TYPE = 'editor-template';

	/**
	 * Meta keys holding display rules; the second is the pre-migration name.
	 *
	 * @var string[]
	 */
	const RULE_META_KEYS = array( 'brizy-rules', 'brizy-template-rules' );

	/**
	 * Rule target: specific posts or posts in a term.
	 *
	 * @var int
	 */
	const APPLIES_TO_POSTS = 1;

	/**
	 * Rule target: term archives.
	 *
	 * @var int
	 */
	const APPLIES_TO_TERMS = 2;

	/**
	 * Brizy meta keys a translation never takes from its source.
	 *
	 * The signature marks who holds the editing lock, and cloud sync data
	 * belongs to the one post that was synchronized.
	 *
	 * @var string[]
	 */
	const UNCOPIED_META_KEYS = array( 'brizy-post-signature', 'brizy-cloud-synchronised-with' );

	/**
	 * Whether Brizy is running.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return defined( 'BRIZY_VERSION' );
	}

	/**
	 * Returns the post types of Brizy content that are translated.
	 *
	 * Saved blocks, layouts, fonts and form entries are a library shared by
	 * every language, so they are left out.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		return array( self::GLOBAL_BLOCK_POST_TYPE, self::POPUP_POST_TYPE, self::TEMPLATE_POST_TYPE );
	}

	/**
	 * Whether a meta key belongs to Brizy's design data.
	 *
	 * @param mixed $meta_key Meta key.
	 * @return bool
	 */
	public static function is_design_meta_key( $meta_key ) {
		return is_string( $meta_key ) && 0 === strpos( $meta_key, 'brizy' );
	}

	/**
	 * Returns the Brizy meta keys a new translation copies from a post.
	 *
	 * @param int $post_id Source post identifier.
	 * @return string[]
	 */
	public static function copied_meta_keys( $post_id ) {
		$keys = array();

		foreach ( (array) get_post_custom_keys( absint( $post_id ) ) as $meta_key ) {
			if ( self::is_design_meta_key( $meta_key ) && ! in_array( $meta_key, self::UNCOPIED_META_KEYS, true ) ) {
				$keys[] = $meta_key;
			}
		}

		return $keys;
	}

	/**
	 * Whether a post is designed with Brizy.
	 *
	 * @param int $post_id Post identifier.
	 * @return bool
	 */
	public static function uses_brizy( $post_id ) {
		$post_id = absint( $post_id );

		return 0 < $post_id && (
			(bool) get_post_meta( $post_id, 'brizy_enabled', true )
			|| in_array( get_post_type( $post_id ), self::post_types(), true )
		);
	}

	/**
	 * Returns a fresh entity identifier, made the way Brizy makes one.
	 *
	 * @param int $post_id Post the identifier is for.
	 * @return string
	 */
	public static function new_uid( $post_id ) {
		return md5( absint( $post_id ) . wp_generate_password( 12, false ) . microtime() );
	}

	/**
	 * Returns the identifiers of the global blocks a post places.
	 *
	 * A placed block shows up three ways: as `{"type":"GlobalBlock","value":
	 * {"_id":"…"}}` in the editor data, as a `{{ brizy_dc_global_block uid="…" }}`
	 * placeholder in the compiled sections, and in the `brizy_dependencies`
	 * list. All three are read, so a post saved by an older Brizy is covered.
	 *
	 * @param int $post_id Post identifier.
	 * @return string[]
	 */
	public static function placed_block_uids( $post_id ) {
		$entity = self::load_entity( $post_id );

		if ( null === $entity ) {
			return array();
		}

		$uids = array();

		foreach ( (array) get_post_meta( absint( $post_id ), self::DEPENDENCIES_META_KEY, true ) as $uid ) {
			$uids[] = $uid;
		}

		$editor_data = json_decode( (string) $entity->getEditorData( true ), true );
		$uids        = array_merge( $uids, self::block_ids_in_tree( $editor_data ) );

		if ( preg_match_all( '/brizy_dc_global_block\s+uid=\\\\?"([A-Za-z0-9_-]+)/', (string) $entity->getCompiledSections(), $matches ) ) {
			$uids = array_merge( $uids, $matches[1] );
		}

		return array_values( array_unique( array_filter( $uids, array( __CLASS__, 'is_uid' ) ) ) );
	}

	/**
	 * Points a post's placed global blocks at other blocks.
	 *
	 * The editor data, the compiled sections and the dependency list are
	 * rewritten through Brizy's own entity, which knows how each is encoded.
	 *
	 * @param int                   $post_id Post identifier.
	 * @param array<string, string> $map     Old identifier => new identifier.
	 * @return bool Whether anything changed.
	 */
	public static function replace_placed_blocks( $post_id, array $map ) {
		$post_id = absint( $post_id );
		$map     = array_filter( $map, array( __CLASS__, 'is_uid' ) );
		$entity  = self::load_entity( $post_id );

		if ( empty( $map ) || null === $entity ) {
			return false;
		}

		$changed     = false;
		$editor_data = (string) $entity->getEditorData( true );
		$replaced    = strtr( $editor_data, $map );

		if ( $replaced !== $editor_data ) {
			$entity->setEditorData( $replaced );
			$entity->saveStorage();
			$changed = true;
		}

		$compiled = (string) $entity->getCompiledSections();
		$replaced = strtr( $compiled, $map );

		if ( $replaced !== $compiled ) {
			$entity->setCompiledSections( $replaced );
			$changed = true;
		}

		$dependencies = get_post_meta( $post_id, self::DEPENDENCIES_META_KEY, true );

		if ( is_array( $dependencies ) && ! empty( $dependencies ) ) {
			$replaced = array();

			foreach ( $dependencies as $key => $uid ) {
				$replaced[ $key ] = is_string( $uid ) && isset( $map[ $uid ] ) ? $map[ $uid ] : $uid;
			}

			if ( $replaced !== $dependencies ) {
				update_post_meta( $post_id, self::DEPENDENCIES_META_KEY, $replaced );
				$changed = true;
			}
		}

		return $changed;
	}

	/**
	 * Returns a post's Brizy editor data, decoded.
	 *
	 * @param int $post_id Post identifier.
	 * @return array<string, mixed>|null Null when the post has no Brizy design.
	 */
	public static function editor_tree( $post_id ) {
		$entity = self::load_entity( $post_id );

		if ( null === $entity ) {
			return null;
		}

		$tree = json_decode( (string) $entity->getEditorData( true ), true );

		return is_array( $tree ) ? $tree : null;
	}

	/**
	 * Stores editor data as a post's Brizy design and has it compiled again.
	 *
	 * The compiled sections are what a visitor sees; they are made from the
	 * editor data, so they are marked stale and Brizy rebuilds them the next
	 * time the post is shown.
	 *
	 * @param int                  $post_id Post identifier.
	 * @param array<string, mixed> $tree    Editor data.
	 * @return bool Whether the design was stored.
	 */
	public static function save_editor_tree( $post_id, array $tree ) {
		$post_id = absint( $post_id );
		$entity  = self::load_entity( $post_id );
		$json    = wp_json_encode( $tree, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		if ( null === $entity || ! is_string( $json ) ) {
			return false;
		}

		$entity->setEditorData( $json );
		$entity->saveStorage();

		if ( ! get_post_meta( $post_id, 'brizy_enabled', true ) && ! in_array( get_post_type( $post_id ), self::post_types(), true ) ) {
			update_post_meta( $post_id, 'brizy_enabled', 1 );
		}

		self::mark_for_compile( $post_id );

		return true;
	}

	/**
	 * Has Brizy compile a post again the next time it is shown.
	 *
	 * Brizy compiles a post on display when its compiler version is older
	 * than the one it needs; this is how Brizy itself asks for a rebuild of
	 * every post. Global blocks are compiled along with a page that shows
	 * them, so a page that shows a changed block is marked too.
	 *
	 * @param int $post_id Post identifier.
	 * @return void
	 */
	public static function mark_for_compile( $post_id ) {
		update_post_meta( absint( $post_id ), self::COMPILER_VERSION_META_KEY, '0.0.0' );
		clean_post_cache( absint( $post_id ) );
	}

	/**
	 * Points the Menu elements of editor data at other menus.
	 *
	 * Brizy's Menu element names its menu by the `brizy_uid` term meta of the
	 * menu and is compiled with that menu's items, so a German page needs its
	 * Menu elements to name the German menu.
	 *
	 * @param mixed    $node   Decoded editor data.
	 * @param callable $mapper Receives a menu uid, returns the uid to use (or the same one).
	 * @param bool     $changed Set when a menu changed.
	 * @return mixed
	 */
	public static function replace_menus( $node, callable $mapper, &$changed = false ) {
		if ( ! is_array( $node ) ) {
			return $node;
		}

		if ( isset( $node['type'], $node['value'] ) && 'Menu' === $node['type'] && is_array( $node['value'] ) ) {
			$uid = isset( $node['value']['menuSelected'] ) && is_string( $node['value']['menuSelected'] ) ? $node['value']['menuSelected'] : '';

			if ( '' !== $uid ) {
				$mapped = (string) call_user_func( $mapper, $uid );

				if ( '' !== $mapped && $mapped !== $uid ) {
					$node['value']['menuSelected'] = $mapped;
					$changed                       = true;
				}
			}

			return $node;
		}

		foreach ( $node as $key => $child ) {
			if ( is_array( $child ) ) {
				$node[ $key ] = self::replace_menus( $child, $mapper, $changed );
			}
		}

		return $node;
	}

	/**
	 * Returns the uid Brizy's Menu element names a menu by, creating it like Brizy does.
	 *
	 * @param int $menu_id Navigation menu term identifier.
	 * @return string
	 */
	public static function menu_uid( $menu_id ) {
		$menu_id = absint( $menu_id );
		$uid     = get_term_meta( $menu_id, 'brizy_uid', true );

		if ( is_string( $uid ) && '' !== $uid ) {
			return $uid;
		}

		$uid = md5( $menu_id . time() );
		update_term_meta( $menu_id, 'brizy_uid', $uid );

		return $uid;
	}

	/**
	 * Returns the menu a Brizy menu uid names.
	 *
	 * @param string $uid Menu uid.
	 * @return int Term identifier, or zero.
	 */
	public static function menu_by_uid( $uid ) {
		// A site has a handful of menus; Brizy reads them all the same way.
		foreach ( wp_get_nav_menus() as $menu ) {
			if ( (string) $uid === (string) get_term_meta( $menu->term_id, 'brizy_uid', true ) ) {
				return absint( $menu->term_id );
			}
		}

		return 0;
	}

	/**
	 * Loads a fresh Brizy entity for a post.
	 *
	 * Brizy caches its entities per request; a fresh one reads what the
	 * translation copy has just stored.
	 *
	 * @param int $post_id Post identifier.
	 * @return \Brizy_Editor_Post|null
	 */
	private static function load_entity( $post_id ) {
		$post_id = absint( $post_id );

		if ( 1 > $post_id || ! class_exists( '\Brizy_Editor_Post' ) ) {
			return null;
		}

		$post_type = get_post_type( $post_id );

		try {
			if ( self::GLOBAL_BLOCK_POST_TYPE === $post_type && class_exists( '\Brizy_Editor_Block' ) ) {
				return new \Brizy_Editor_Block( $post_id );
			}

			if ( self::POPUP_POST_TYPE === $post_type && class_exists( '\Brizy_Editor_Popup' ) ) {
				return new \Brizy_Editor_Popup( $post_id );
			}

			return new \Brizy_Editor_Post( $post_id );
		} catch ( \Exception $exception ) {
			return null;
		}
	}

	/**
	 * Returns the identifiers of the GlobalBlock items in editor data.
	 *
	 * @param mixed $node Decoded editor data.
	 * @return string[]
	 */
	private static function block_ids_in_tree( $node ) {
		if ( ! is_array( $node ) ) {
			return array();
		}

		$uids = array();

		if ( isset( $node['type'], $node['value']['_id'] ) && 'GlobalBlock' === $node['type'] && is_string( $node['value']['_id'] ) ) {
			$uids[] = $node['value']['_id'];
		}

		foreach ( $node as $child ) {
			if ( is_array( $child ) ) {
				$uids = array_merge( $uids, self::block_ids_in_tree( $child ) );
			}
		}

		return $uids;
	}

	/**
	 * Whether a value looks like a Brizy entity identifier.
	 *
	 * Short values are refused so a replacement can never hit ordinary text.
	 *
	 * @param mixed $value Candidate.
	 * @return bool
	 */
	public static function is_uid( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^[A-Za-z0-9_-]{10,64}$/', $value );
	}

	/**
	 * Returns the published global blocks whose display rules show them on a post.
	 *
	 * Brizy's "Make it Global" turns a section into a block shown by rules
	 * ("this page", "all pages", "pages in a category") rather than one placed
	 * in the page, so these are found by asking Brizy's rule sets.
	 *
	 * @param int $post_id Post identifier.
	 * @return int[]
	 */
	public static function rule_matched_blocks( $post_id ) {
		$post_id   = absint( $post_id );
		$post_type = get_post_type( $post_id );

		if ( 1 > $post_id || ! is_string( $post_type ) || ! class_exists( '\Brizy_Admin_Rules_Manager' ) || ! class_exists( '\Brizy_Admin_Rule' ) ) {
			return array();
		}

		$block_ids = get_posts(
			array(
				'post_type'                           => self::GLOBAL_BLOCK_POST_TYPE,
				'post_status'                         => 'publish',
				'numberposts'                         => -1,
				'fields'                              => 'ids',
				'no_found_rows'                       => true,
				'shapetranslate_skip_language_filter' => true,
				BrizyModule::INTERNAL_QUERY_VAR       => true,
			)
		);

		$manager = new \Brizy_Admin_Rules_Manager();
		$matched = array();

		foreach ( (array) $block_ids as $block_id ) {
			try {
				if ( $manager->getRuleSet( absint( $block_id ) )->isMatching( \Brizy_Admin_Rule::POSTS, $post_type, array( $post_id ) ) ) {
					$matched[] = absint( $block_id );
				}
			} catch ( \Exception $exception ) {
				continue;
			}
		}

		return $matched;
	}

	/**
	 * Points the posts and terms display rules name at their translations.
	 *
	 * A translated block keeps its source's rules; "show on About" must become
	 * "show on Über uns", or the German page's editor would not show the
	 * German block. Entries with no translation are kept as they are.
	 *
	 * @param mixed    $rules       Stored rules value.
	 * @param callable $post_mapper Receives a post ID, returns its translation or 0.
	 * @param callable $term_mapper Receives a term ID and taxonomy, returns its translation or 0.
	 * @return mixed
	 */
	public static function localize_rules( $rules, callable $post_mapper, callable $term_mapper ) {
		if ( ! is_array( $rules ) ) {
			return $rules;
		}

		foreach ( $rules as $index => $rule ) {
			if ( ! is_array( $rule ) || empty( $rule['entityValues'] ) || ! is_array( $rule['entityValues'] ) ) {
				continue;
			}

			$applies_to = isset( $rule['appliedFor'] ) ? (int) $rule['appliedFor'] : 0;
			$taxonomy   = isset( $rule['entityType'] ) && is_string( $rule['entityType'] ) ? $rule['entityType'] : '';

			foreach ( $rule['entityValues'] as $key => $value ) {
				if ( is_numeric( $value ) && 0 < absint( $value ) ) {
					$mapped = 0;

					if ( self::APPLIES_TO_POSTS === $applies_to ) {
						$mapped = absint( call_user_func( $post_mapper, absint( $value ) ) );
					} elseif ( self::APPLIES_TO_TERMS === $applies_to && '' !== $taxonomy ) {
						$mapped = absint( call_user_func( $term_mapper, absint( $value ), $taxonomy ) );
					}

					if ( 0 < $mapped ) {
						$rules[ $index ]['entityValues'][ $key ] = is_string( $value ) ? (string) $mapped : $mapped;
					}

					continue;
				}

				$parts = is_string( $value ) ? explode( '|', $value ) : array();

				if ( self::APPLIES_TO_POSTS === $applies_to && 3 === count( $parts ) && is_numeric( $parts[2] ) && '' !== $parts[1] ) {
					$mapped = absint( call_user_func( $term_mapper, absint( $parts[2] ), $parts[1] ) );

					if ( 0 < $mapped ) {
						$rules[ $index ]['entityValues'][ $key ] = $parts[0] . '|' . $parts[1] . '|' . $mapped;
					}
				}
			}

			// Two source pages can map to one translation: name it once.
			$rules[ $index ]['entityValues'] = array_values( array_unique( $rules[ $index ]['entityValues'], SORT_REGULAR ) );
		}

		return $rules;
	}

	/**
	 * Widens stored display rules so a rule naming a post or term also names its translations.
	 *
	 * Rules are kept as `{type, appliedFor, entityType, entityValues}`. A
	 * value is a post or term ID, or `in|{taxonomy}|{term ID}` / `child|…` for
	 * "post is in term". Brizy matches a page when its ID is among the values,
	 * so adding the translations makes the rule hold in every language.
	 *
	 * @param mixed    $rules       Stored rules value.
	 * @param callable $post_mapper Receives a post ID, returns related post IDs.
	 * @param callable $term_mapper Receives a term ID and taxonomy, returns related term IDs.
	 * @return mixed
	 */
	public static function widen_rules( $rules, callable $post_mapper, callable $term_mapper ) {
		if ( ! is_array( $rules ) ) {
			return $rules;
		}

		foreach ( $rules as $index => $rule ) {
			if ( ! is_array( $rule ) || empty( $rule['entityValues'] ) || ! is_array( $rule['entityValues'] ) ) {
				continue;
			}

			$applies_to = isset( $rule['appliedFor'] ) ? (int) $rule['appliedFor'] : 0;
			$taxonomy   = isset( $rule['entityType'] ) && is_string( $rule['entityType'] ) ? $rule['entityType'] : '';
			$values     = $rule['entityValues'];

			foreach ( $rule['entityValues'] as $value ) {
				if ( is_numeric( $value ) && 0 < absint( $value ) ) {
					if ( self::APPLIES_TO_POSTS === $applies_to ) {
						$related = (array) call_user_func( $post_mapper, absint( $value ) );
					} elseif ( self::APPLIES_TO_TERMS === $applies_to && '' !== $taxonomy ) {
						$related = (array) call_user_func( $term_mapper, absint( $value ), $taxonomy );
					} else {
						continue;
					}

					foreach ( $related as $related_id ) {
						$values[] = is_string( $value ) ? (string) absint( $related_id ) : absint( $related_id );
					}

					continue;
				}

				// "in|category|5" and "child|category|5": the post is in a term.
				$parts = is_string( $value ) ? explode( '|', $value ) : array();

				if ( self::APPLIES_TO_POSTS === $applies_to && 3 === count( $parts ) && is_numeric( $parts[2] ) && '' !== $parts[1] ) {
					foreach ( (array) call_user_func( $term_mapper, absint( $parts[2] ), $parts[1] ) as $related_id ) {
						$values[] = $parts[0] . '|' . $parts[1] . '|' . absint( $related_id );
					}
				}
			}

			$rules[ $index ]['entityValues'] = array_values( array_unique( $values, SORT_REGULAR ) );
		}

		return $rules;
	}
}
