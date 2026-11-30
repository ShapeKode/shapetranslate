<?php
/**
 * Oxygen 6 integration module.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Oxygen;

use ShapeTranslate\Content\PostTranslationManager;
use ShapeTranslate\Contracts\ModuleInterface;
use ShapeTranslate\Routing\LanguageUrlManager;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Makes Oxygen 6 pages, templates, headers, footers, popups and global blocks multilingual.
 *
 * A translation is a copy of the Oxygen design that the editor then
 * translates in Oxygen itself, exactly like an Elementor page. Oxygen picks
 * the template, header and footer for each request from every published one,
 * so the candidates are narrowed to one per translation group, in the
 * visitor's language where it exists.
 */
final class OxygenModule implements ModuleInterface {

	/**
	 * Condition slugs whose values are post IDs.
	 *
	 * `post-dropdown-{type}` ("Page is …") and `has-parent-{type}` are prefixes:
	 * Oxygen registers one per post type.
	 *
	 * @var string[]
	 */
	const POST_RULE_PREFIXES = array( 'post-dropdown-', 'has-parent-' );

	/**
	 * Post translation service.
	 *
	 * @var PostTranslationManager
	 */
	private $post_translations;

	/**
	 * Language URL manager.
	 *
	 * @var LanguageUrlManager
	 */
	private $url_manager;

	/**
	 * Resolved block identifiers for the current request.
	 *
	 * @var array<int, int>
	 */
	private $resolved_blocks = array();

	/**
	 * Constructor.
	 *
	 * @param PostTranslationManager $post_translations Post translation service.
	 * @param LanguageUrlManager     $url_manager       Language URL manager.
	 */
	public function __construct( PostTranslationManager $post_translations, LanguageUrlManager $url_manager ) {
		$this->post_translations = $post_translations;
		$this->url_manager       = $url_manager;
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		if ( ! OxygenData::is_available() ) {
			return;
		}

		add_filter( 'shapetranslate_non_public_post_types', array( $this, 'declare_post_types' ) );
		add_filter( 'shapetranslate_supported_post_types', array( $this, 'declare_post_types' ) );
		add_filter( 'shapetranslate_settings', array( $this, 'enable_translation' ) );
		add_filter( 'shapetranslate_filter_secondary_query_by_language', array( $this, 'skip_template_query' ), 10, 2 );

		add_filter( 'shapetranslate_copy_post_meta_keys', array( $this, 'add_design_meta_keys' ), 10, 3 );
		add_filter( 'shapetranslate_translate_post_meta_value', array( $this, 'translate_design' ), 10, 3 );

		// Just before Oxygen chooses (priority 1000000) and renders the template.
		add_filter( 'template_include', array( $this, 'narrow_templates' ), 999999 );
		add_filter( 'breakdance_themeless_request_does_rule_apply', array( $this, 'match_translated_rule' ), 10, 3 );
		add_filter( 'breakdance_before_render_node', array( $this, 'translate_node_references' ) );

		$this->register_elements();
	}

	/**
	 * Declares Oxygen's content types as translatable.
	 *
	 * They are not public post types, so ShapeTranslate would not offer them
	 * on its own; the same answer serves both filters.
	 *
	 * @param mixed $post_types Post type names.
	 * @return mixed
	 */
	public function declare_post_types( $post_types ) {
		if ( ! is_array( $post_types ) ) {
			return $post_types;
		}

		return array_values( array_unique( array_merge( $post_types, OxygenData::post_types() ) ) );
	}

	/**
	 * Turns translation on for Oxygen's templates, headers, footers, popups and blocks.
	 *
	 * Until they are translatable they carry no language, so there would be no
	 * German header to choose. A site that keeps one set for every language
	 * says so through the filter below.
	 *
	 * @param mixed $settings Normalized ShapeTranslate configuration.
	 * @return mixed
	 */
	public function enable_translation( $settings ) {
		if ( ! is_array( $settings ) ) {
			return $settings;
		}

		/**
		 * Filters whether Oxygen templates, headers, footers, popups and global blocks are translated.
		 *
		 * @param bool $translate Whether they are translatable.
		 */
		if ( ! apply_filters( 'shapetranslate_oxygen_translate_templates', true ) ) {
			return $settings;
		}

		$content    = isset( $settings['content'] ) && is_array( $settings['content'] ) ? $settings['content'] : array();
		$post_types = isset( $content['post_types'] ) && is_array( $content['post_types'] ) ? $content['post_types'] : array();
		$missing    = array_diff( OxygenData::post_types(), $post_types );

		if ( empty( $missing ) ) {
			return $settings;
		}

		$content['post_types'] = array_values( array_merge( $post_types, $missing ) );
		$settings['content']   = $content;

		return $settings;
	}

	/**
	 * Keeps every language's Oxygen templates among the candidates.
	 *
	 * A secondary query for a translatable type is normally narrowed to the
	 * language being read, which would leave a language nobody translated the
	 * header into with no header at all. Oxygen loads them all; the choice by
	 * language happens in narrow_templates().
	 *
	 * @param mixed $filter Whether the query is narrowed to one language.
	 * @param mixed $query  Query about to run.
	 * @return mixed
	 */
	public function skip_template_query( $filter, $query ) {
		if ( ! $query instanceof WP_Query ) {
			return $filter;
		}

		$post_types = array_values( array_unique( array_filter( (array) $query->get( 'post_type' ), 'is_string' ) ) );

		if ( empty( $post_types ) ) {
			return $filter;
		}

		return array() === array_diff( $post_types, OxygenData::post_types() ) ? false : $filter;
	}

	/**
	 * Adds the Oxygen design to what a new translation copies.
	 *
	 * Only for the one-time copy: after that each language has its own design,
	 * translated in Oxygen.
	 *
	 * @param mixed $keys      Meta keys the engine will write.
	 * @param bool  $sync      True for synchronization, false for the one-time copy.
	 * @param int   $source_id Source post identifier.
	 * @return mixed
	 */
	public function add_design_meta_keys( $keys, $sync, $source_id ) {
		$source_id = absint( $source_id );

		if ( ! is_array( $keys ) || $sync || 1 > $source_id ) {
			return $keys;
		}

		foreach ( OxygenData::copied_meta_keys() as $meta_key ) {
			if ( metadata_exists( 'post', $source_id, $meta_key ) ) {
				$keys[] = $meta_key;
			}
		}

		return array_values( array_unique( $keys ) );
	}

	/**
	 * Points the global blocks a copied design uses at the target language.
	 *
	 * A block without a translation yet stays the source block; the visitor
	 * still sees the right language once it is translated, through
	 * translate_node_references().
	 *
	 * @param mixed  $value       Stored meta value.
	 * @param string $meta_key    Meta key.
	 * @param string $language_id Target language identifier.
	 * @return mixed
	 */
	public function translate_design( $value, $meta_key, $language_id = '' ) {
		$language_id = (string) $language_id;

		if ( OxygenData::DATA_META_KEY !== $meta_key || '' === $language_id ) {
			return $value;
		}

		return OxygenData::map_stored_design(
			$value,
			function ( $block_id ) use ( $language_id ) {
				return $this->post_translations->get_translation( $block_id, $language_id );
			}
		);
	}

	/**
	 * Leaves one template, header, footer and popup per translation group.
	 *
	 * Oxygen weighs every published template against the request. A German
	 * header and the English one it was copied from share their conditions,
	 * so both would match; only the one in the visitor's language stays, or
	 * the default language's while nobody has translated it.
	 *
	 * @param mixed $template Template file WordPress is about to load.
	 * @return mixed
	 */
	public function narrow_templates( $template ) {
		if ( ! $this->resolving_for_visitor() || ! class_exists( '\Breakdance\Themeless\ThemelessController' ) ) {
			return $template;
		}

		$language_id = $this->current_language_id();

		if ( '' === $language_id ) {
			return $template;
		}

		$controller = \Breakdance\Themeless\ThemelessController::getInstance();

		foreach ( array( 'templates', 'headers', 'footers', 'popups' ) as $property ) {
			if ( isset( $controller->$property ) && is_array( $controller->$property ) ) {
				$controller->$property = $this->one_per_group( $controller->$property, $language_id );
			}
		}

		return $template;
	}

	/**
	 * Lets "Page is …", "Parent is …" and "Post ID is …" match every translation.
	 *
	 * A copied template keeps conditions that name the source language's
	 * pages. Rather than rewrite them, the rule is checked again with those
	 * pages replaced by their translations in the visitor's language.
	 *
	 * @param mixed $passes    Whether Oxygen found the rule to apply.
	 * @param mixed $condition Registered condition (slug, callback, …).
	 * @param mixed $rule      Stored rule (ruleSlug, operand, value, …).
	 * @return mixed
	 */
	public function match_translated_rule( $passes, $condition, $rule ) {
		if (
			! $this->resolving_for_visitor()
			|| ! is_array( $condition ) || ! isset( $condition['callback'] ) || ! is_callable( $condition['callback'] )
			|| ! is_array( $rule ) || ! isset( $rule['ruleSlug'], $rule['value'] ) || ! $this->is_post_rule( (string) $rule['ruleSlug'] )
		) {
			return $passes;
		}

		$language_id = $this->current_language_id();

		if ( '' === $language_id ) {
			return $passes;
		}

		$values  = $this->clean_rule_value( $rule['value'] );
		$mapped  = $values;
		$changed = false;

		foreach ( (array) $values as $index => $value ) {
			if ( ! is_numeric( $value ) || 1 > absint( $value ) ) {
				continue;
			}

			$translation = $this->post_translations->get_translation( absint( $value ), $language_id );

			if ( 0 < $translation && $translation !== absint( $value ) ) {
				if ( is_array( $mapped ) ) {
					$mapped[ $index ] = (string) $translation;
				} else {
					$mapped = (string) $translation;
				}

				$changed = true;
			}
		}

		if ( ! $changed ) {
			return $passes;
		}

		return (bool) call_user_func(
			$condition['callback'],
			isset( $rule['operand'] ) ? (string) $rule['operand'] : '',
			$mapped,
			isset( $rule['ruleDynamic'] ) ? $rule['ruleDynamic'] : '',
			'templating'
		);
	}

	/**
	 * Renders the visitor's language of every global block a node uses.
	 *
	 * Covers designs shared by every language — a header nobody translated
	 * still shows the German version of a block that was translated.
	 *
	 * @param mixed $node Tree node about to be rendered.
	 * @return mixed
	 */
	public function translate_node_references( $node ) {
		if ( ! is_array( $node ) || ! isset( $node['data']['properties'] ) || ! is_array( $node['data']['properties'] ) || ! $this->resolving_for_visitor() ) {
			return $node;
		}

		$language_id = $this->current_language_id();

		if ( '' === $language_id ) {
			return $node;
		}

		$node['data']['properties'] = OxygenData::map_references(
			$node['data']['properties'],
			function ( $block_id ) use ( $language_id ) {
				return $this->resolve_block( $block_id, $language_id );
			}
		);

		return $node;
	}

	/**
	 * Adds the Language Switcher element to the Oxygen builder.
	 *
	 * Oxygen lists every loaded class that extends its Element class, so
	 * loading ours is all it takes. ShapeTranslate starts after Oxygen on
	 * `plugins_loaded`, so Oxygen's own elements are usually in already.
	 *
	 * @return void
	 */
	private function register_elements() {
		$load = static function () {
			if ( class_exists( '\Breakdance\Elements\Element' ) ) {
				class_exists( LanguageSwitcherElement::class );
			}
		};

		if ( did_action( 'breakdance_loaded' ) ) {
			$load();

			return;
		}

		add_action( 'breakdance_loaded', $load, 20 );
	}

	/**
	 * Keeps one entry per translation group, in the requested language where possible.
	 *
	 * @param array<int|string, mixed> $entries     Oxygen template entries (`id`, `settings`).
	 * @param string                   $language_id Visitor's language identifier.
	 * @return array<int, mixed>
	 */
	private function one_per_group( array $entries, $language_id ) {
		$default  = $this->url_manager->get_default_language();
		$default  = is_array( $default ) && isset( $default['id'] ) ? (string) $default['id'] : '';
		$chosen   = array();
		$ranks    = array();
		$position = array();

		foreach ( array_values( $entries ) as $index => $entry ) {
			$post_id = is_array( $entry ) && isset( $entry['id'] ) ? absint( $entry['id'] ) : 0;
			$group   = 0 < $post_id ? (string) $this->post_translations->get_group_id( $post_id ) : '';
			$key     = '' === $group ? 'entry:' . $index : 'group:' . $group;

			// 3 = visitor's language, 2 = default language, 1 = the group's source, 0 = any other.
			$own  = 0 < $post_id ? $this->post_translations->get_post_language_id( $post_id ) : '';
			$rank = 0;

			if ( '' !== $own && $own === $language_id ) {
				$rank = 3;
			} elseif ( '' !== $own && $own === $default ) {
				$rank = 2;
			} elseif ( 0 < $post_id && absint( $this->post_translations->get_source_post_id( $post_id ) ) === $post_id ) {
				$rank = 1;
			}

			if ( ! isset( $ranks[ $key ] ) ) {
				$position[ $key ] = $index;
			}

			if ( ! isset( $ranks[ $key ] ) || $rank > $ranks[ $key ] ) {
				$ranks[ $key ]  = $rank;
				$chosen[ $key ] = $entry;
			}
		}

		// Oxygen breaks priority ties by order, so keep the order it loaded them in.
		asort( $position );
		$kept = array();

		foreach ( array_keys( $position ) as $key ) {
			$kept[] = $chosen[ $key ];
		}

		return $kept;
	}

	/**
	 * Returns the global block to render for a visitor.
	 *
	 * @param int    $block_id    Referenced block identifier.
	 * @param string $language_id Visitor's language identifier.
	 * @return int The block in the visitor's language when it is published, else the referenced one.
	 */
	private function resolve_block( $block_id, $language_id ) {
		$block_id = absint( $block_id );

		if ( isset( $this->resolved_blocks[ $block_id ] ) ) {
			return $this->resolved_blocks[ $block_id ];
		}

		$resolved = $block_id;

		if ( OxygenData::BLOCK_POST_TYPE === get_post_type( $block_id ) ) {
			$translation = $this->post_translations->get_translation( $block_id, $language_id );

			if ( 0 < $translation && 'publish' === get_post_status( $translation ) ) {
				$resolved = $translation;
			} elseif ( 'publish' !== get_post_status( $block_id ) ) {
				// A copied design may name a block translation that is still a draft.
				$source = absint( $this->post_translations->get_source_post_id( $block_id ) );

				if ( 0 < $source && 'publish' === get_post_status( $source ) ) {
					$resolved = $source;
				}
			}
		}

		/**
		 * Filters the global block Oxygen renders for a visitor.
		 *
		 * @param int    $resolved    Block identifier that will be rendered.
		 * @param int    $block_id    Block identifier stored in the design.
		 * @param string $language_id Visitor's language identifier.
		 */
		$filtered = absint( apply_filters( 'shapetranslate_oxygen_block_id', $resolved, $block_id, $language_id ) );

		$this->resolved_blocks[ $block_id ] = 0 < $filtered ? $filtered : $resolved;

		return $this->resolved_blocks[ $block_id ];
	}

	/**
	 * Whether a condition compares the visited post with stored post IDs.
	 *
	 * @param string $slug Condition slug.
	 * @return bool
	 */
	private function is_post_rule( $slug ) {
		if ( 'post-id' === $slug ) {
			return true;
		}

		foreach ( self::POST_RULE_PREFIXES as $prefix ) {
			if ( 0 === strpos( $slug, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Reduces a stored rule value to what the condition callback receives.
	 *
	 * Mirrors Oxygen's getCleanValueFromRuleValue(): multiselect items are
	 * `{value, text}` objects, everything else is passed as stored.
	 *
	 * @param mixed $value Stored rule value.
	 * @return mixed
	 */
	private function clean_rule_value( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		return array_map(
			static function ( $item ) {
				if ( is_array( $item ) ) {
					return isset( $item['value'] ) ? $item['value'] : '';
				}

				return $item;
			},
			$value
		);
	}

	/**
	 * Whether the current request builds a page for a visitor.
	 *
	 * The administration and the builder must see exactly what is stored.
	 *
	 * @return bool
	 */
	private function resolving_for_visitor() {
		return ! is_admin() && ! wp_doing_ajax() && ! wp_doing_cron();
	}

	/**
	 * Returns the language identifier of the current request.
	 *
	 * @return string
	 */
	private function current_language_id() {
		$language = $this->url_manager->get_current_language();

		return is_array( $language ) && isset( $language['id'] ) ? (string) $language['id'] : '';
	}
}
