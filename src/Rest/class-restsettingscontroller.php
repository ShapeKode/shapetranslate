<?php
/**
 * Settings REST API.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Rest;

use ShapeTranslate\Admin\AdminModule;
use ShapeTranslate\Content\PostTypeSupport;
use ShapeTranslate\Contracts\ModuleInterface;
use ShapeTranslate\Language\LanguageManager;
use ShapeTranslate\Routing\LanguageHostResolver;
use ShapeTranslate\Settings\PluginSettings;
use ShapeTranslate\Settings\WorkflowSettings;
use ShapeTranslate\Taxonomy\TaxonomySupport;
use ShapeTranslate\Taxonomy\TermTranslationManager;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and changes the ShapeTranslate settings over the REST API.
 *
 * Routes, under shapetranslate/v1:
 *
 * - GET   /settings  Read every section.
 * - PATCH /settings  Change some settings (POST and PUT as well).
 *
 * A change sends only what it changes: any subset of the sections url,
 * content, switcher, seo, advanced and workflow, and within a section any
 * subset of its fields. Everything is checked against the schema before
 * anything is stored, so an unknown field or a value the Settings screen would
 * not offer refuses the whole request instead of being quietly dropped.
 *
 * The default and switched-on languages belong to the Languages API, and the
 * menu-to-language assignments stay on the Settings screen, because they
 * change the theme's menu locations rather than ShapeTranslate's own settings.
 */
final class RestSettingsController implements ModuleInterface {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	const NAMESPACE = 'shapetranslate/v1';

	/**
	 * Route base.
	 *
	 * @var string
	 */
	const ROUTE = 'settings';

	/**
	 * Sections stored in PluginSettings.
	 *
	 * @var array<int, string>
	 */
	const PLUGIN_SECTIONS = array( 'url', 'content', 'switcher', 'seo', 'advanced' );

	/**
	 * Central plugin settings.
	 *
	 * @var PluginSettings
	 */
	private $settings;

	/**
	 * Translation workflow settings.
	 *
	 * @var WorkflowSettings
	 */
	private $workflow_settings;

	/**
	 * Language manager.
	 *
	 * @var LanguageManager
	 */
	private $language_manager;

	/**
	 * Post type policy.
	 *
	 * @var PostTypeSupport
	 */
	private $post_type_support;

	/**
	 * Taxonomy policy.
	 *
	 * @var TaxonomySupport
	 */
	private $taxonomy_support;

	/**
	 * Term translation manager.
	 *
	 * @var TermTranslationManager
	 */
	private $term_translations;

	/**
	 * Constructor.
	 *
	 * @param PluginSettings         $settings          Central settings.
	 * @param WorkflowSettings       $workflow_settings Translation workflow settings.
	 * @param LanguageManager        $language_manager  Language manager.
	 * @param PostTypeSupport        $post_type_support Post type policy.
	 * @param TaxonomySupport        $taxonomy_support  Taxonomy policy.
	 * @param TermTranslationManager $term_translations Term translation manager.
	 */
	public function __construct(
		PluginSettings $settings,
		WorkflowSettings $workflow_settings,
		LanguageManager $language_manager,
		PostTypeSupport $post_type_support,
		TaxonomySupport $taxonomy_support,
		TermTranslationManager $term_translations
	) {
		$this->settings          = $settings;
		$this->workflow_settings = $workflow_settings;
		$this->language_manager  = $language_manager;
		$this->post_type_support = $post_type_support;
		$this->taxonomy_support  = $taxonomy_support;
		$this->term_translations = $term_translations;
	}

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the route.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/' . self::ROUTE,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => $this->write_args(),
				),
				'schema' => array( $this, 'get_item_schema' ),
			)
		);
	}

	/**
	 * Lets in a user who may use the Settings screen.
	 *
	 * @return true|WP_Error
	 */
	public function can_manage() {
		if ( current_user_can( AdminModule::capability() ) ) {
			return true;
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to manage ShapeTranslate settings.', 'shapetranslate' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Reads every section.
	 *
	 * @return WP_REST_Response
	 */
	public function get_item() {
		return rest_ensure_response( $this->prepare_settings() );
	}

	/**
	 * Changes the settings that were sent.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( $request ) {
		$unknown = $this->unknown_sections( $request );

		if ( ! empty( $unknown ) ) {
			return new WP_Error(
				'rest_invalid_param',
				sprintf(
					/* translators: %s: comma-separated section names. */
					__( 'Unknown settings section: %s.', 'shapetranslate' ),
					implode( ', ', $unknown )
				),
				array( 'status' => 400 )
			);
		}

		$sections = array();

		foreach ( array_merge( self::PLUGIN_SECTIONS, array( 'workflow' ) ) as $section ) {
			$value = $request[ $section ];

			if ( is_array( $value ) && ! empty( $value ) ) {
				$sections[ $section ] = $value;
			}
		}

		if ( empty( $sections ) ) {
			return new WP_Error(
				'shapetranslate_nothing_to_change',
				__( 'Send at least one setting to change.', 'shapetranslate' ),
				array( 'status' => 400 )
			);
		}

		// Everything is checked before anything is stored.
		if ( isset( $sections['content'] ) ) {
			$content = $this->content_changes( $sections['content'] );

			if ( is_wp_error( $content ) ) {
				return $content;
			}

			$sections['content'] = $content;
		}

		if ( isset( $sections['switcher']['floater'] ) ) {
			/*
			 * PluginSettings merges a section key by key, so a floater sent with
			 * only the field that changes would otherwise replace the stored
			 * floater and send its other fields back to their defaults.
			 */
			$stored                          = $this->settings->get_portable();
			$floater                         = isset( $stored['switcher']['floater'] ) && is_array( $stored['switcher']['floater'] )
				? $stored['switcher']['floater']
				: array();
			$sections['switcher']['floater'] = array_merge( $floater, $sections['switcher']['floater'] );
		}

		$plugin_sections = array_intersect_key( $sections, array_flip( self::PLUGIN_SECTIONS ) );

		if ( ! empty( $plugin_sections ) ) {
			$this->settings->update_sections( $plugin_sections );
		}

		if ( isset( $sections['workflow'] ) ) {
			$this->workflow_settings->update( array_merge( $this->workflow_settings->get(), $sections['workflow'] ) );
		}

		/**
		 * Fires after settings have been changed over the REST API.
		 *
		 * @param array<string, mixed> $sections Changed sections, as sent.
		 * @param WP_REST_Request      $request  Request.
		 */
		do_action( 'shapetranslate_rest_settings_updated', $sections, $request );

		return rest_ensure_response( $this->prepare_settings() );
	}

	/* ------------------------------------------------------------------ */
	/* Schema                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Schema of the settings document.
	 *
	 * Enums are read from the site, so a post type or taxonomy that is not
	 * available for translation here is refused like it is on the Settings screen.
	 * What is already stored stays accepted, though: a type whose plugin is
	 * switched off is still in the stored list, and a client that reads the
	 * settings, changes one field and sends the section back must not be refused
	 * for a value it never touched.
	 *
	 * @return array<string, mixed>
	 */
	public function get_item_schema() {
		$layouts    = array( 'dropdown', 'horizontal', 'vertical' );
		$content    = $this->settings->get_section( 'content' );
		$post_types = $this->name_enum(
			$this->post_type_support->get_available_post_types(),
			isset( $content['post_types'] ) ? $content['post_types'] : array()
		);
		$taxonomies = $this->name_enum(
			$this->taxonomy_support->get_available_taxonomies(),
			isset( $content['taxonomies'] ) ? $content['taxonomies'] : array()
		);

		$workflow = array();

		foreach ( array_keys( WorkflowSettings::defaults() ) as $key ) {
			$workflow[ $key ] = array( 'type' => 'boolean' );
		}

		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'shapetranslate-settings',
			'type'       => 'object',
			'properties' => array(
				'url'      => $this->section(
					__( 'How language URLs are built.', 'shapetranslate' ),
					array(
						'mode'           => array(
							'type' => 'string',
							'enum' => LanguageHostResolver::modes(),
						),
						'prefix_default' => array( 'type' => 'boolean' ),
						'detect_browser' => array( 'type' => 'boolean' ),
					)
				),
				'content'  => $this->section(
					__( 'Which content can be translated.', 'shapetranslate' ),
					array(
						'post_types_mode' => array(
							'type' => 'string',
							'enum' => array( 'all', 'selected' ),
						),
						'post_types'      => array(
							'type'        => 'array',
							'items'       => $post_types,
							'uniqueItems' => true,
						),
						'taxonomies_mode' => array(
							'type' => 'string',
							'enum' => array( 'all', 'selected' ),
						),
						'taxonomies'      => array(
							'type'        => 'array',
							'items'       => $taxonomies,
							'uniqueItems' => true,
						),
						'media_support'   => array( 'type' => 'boolean' ),
						'front_fallback'  => array( 'type' => 'boolean' ),
						'default_terms'   => array(
							'description'          => __( 'Default term per taxonomy and language: { taxonomy: { language: term_id } }. Sent whole; it replaces the stored map. A language may be given by id, URL slug, code or locale; term_id 0 leaves that language on the site default.', 'shapetranslate' ),
							'type'                 => 'object',
							'additionalProperties' => array(
								'type'                 => 'object',
								'additionalProperties' => array(
									'type'    => 'integer',
									'minimum' => 0,
								),
							),
						),
					)
				),
				'switcher' => $this->section(
					__( 'How language switchers look and behave.', 'shapetranslate' ),
					array(
						'display'              => array(
							'type' => 'string',
							'enum' => array( 'name', 'native_name', 'language_code', 'flag' ),
						),
						'layout'               => array(
							'type' => 'string',
							'enum' => $layouts,
						),
						'hide_current'         => array( 'type' => 'boolean' ),
						'hide_missing'         => array( 'type' => 'boolean' ),
						'unavailable_behavior' => array(
							'type' => 'string',
							'enum' => array( 'disabled', 'hide', 'home', 'current' ),
						),
						'show_flags'           => array( 'type' => 'boolean' ),
						'show_disabled'        => array( 'type' => 'boolean' ),
						'floater'              => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'properties'           => array(
								'enabled'    => array( 'type' => 'boolean' ),
								'position'   => array(
									'type' => 'string',
									'enum' => PluginSettings::floater_positions(),
								),
								'layout'     => array(
									'type' => 'string',
									'enum' => $layouts,
								),
								'show_flags' => array( 'type' => 'boolean' ),
							),
						),
					)
				),
				'seo'      => $this->section(
					__( 'Search engine output.', 'shapetranslate' ),
					array(
						'hreflang_enabled'  => array( 'type' => 'boolean' ),
						'x_default_enabled' => array( 'type' => 'boolean' ),
						'split_sitemaps'    => array( 'type' => 'boolean' ),
					)
				),
				'advanced' => $this->section(
					__( 'Uninstall behavior.', 'shapetranslate' ),
					array(
						'delete_data_on_uninstall' => array( 'type' => 'boolean' ),
					)
				),
				'workflow' => $this->section(
					__( 'What is copied into a new translation and kept in sync afterwards.', 'shapetranslate' ),
					$workflow
				),
			),
		);
	}

	/**
	 * Item schema of a post type or taxonomy list.
	 *
	 * @param array<int, string> $available Names available on this site.
	 * @param mixed              $stored    Names already stored.
	 * @return array<string, mixed>
	 */
	private function name_enum( array $available, $stored ) {
		$names = array_values( array_unique( array_merge( $available, is_array( $stored ) ? array_map( 'strval', $stored ) : array() ) ) );
		$items = array( 'type' => 'string' );

		if ( ! empty( $names ) ) {
			$items['enum'] = $names;
		}

		return $items;
	}

	/**
	 * One section of the schema.
	 *
	 * @param string                              $description Section description.
	 * @param array<string, array<string, mixed>> $properties  Section fields.
	 * @return array<string, mixed>
	 */
	private function section( $description, array $properties ) {
		return array(
			'description'          => $description,
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => $properties,
		);
	}

	/**
	 * Body arguments of an update: one optional argument per section.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function write_args() {
		$schema = $this->get_item_schema();
		$args   = array();

		foreach ( $schema['properties'] as $section => $section_schema ) {
			$args[ $section ] = $section_schema;
		}

		return $args;
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * The settings document as the API returns it.
	 *
	 * @return array<string, mixed>
	 */
	private function prepare_settings() {
		$data = array();

		foreach ( self::PLUGIN_SECTIONS as $section ) {
			$data[ $section ] = $this->settings->get_section( $section );
		}

		// An empty map is an empty JSON object, not an empty list.
		$data['content']['default_terms'] = (object) ( isset( $data['content']['default_terms'] ) ? $data['content']['default_terms'] : array() );
		$data['workflow']                 = $this->workflow_settings->get();

		/**
		 * Filters the settings document the REST API returns.
		 *
		 * @param array<string, mixed> $data Settings document.
		 */
		$filtered = apply_filters( 'shapetranslate_rest_prepare_settings', $data );

		return is_array( $filtered ) ? $filtered : $data;
	}

	/**
	 * Top-level body keys that are not settings sections.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<int, string>
	 */
	private function unknown_sections( $request ) {
		$body    = $request->get_json_params();
		$body    = is_array( $body ) ? $body : $request->get_body_params();
		$allowed = array_merge( self::PLUGIN_SECTIONS, array( 'workflow', 'lang' ) );
		$unknown = array();

		foreach ( array_keys( is_array( $body ) ? $body : array() ) as $key ) {
			$key = (string) $key;

			// Underscored keys are WordPress's own envelope parameters, such as _method.
			if ( '_' !== substr( $key, 0, 1 ) && ! in_array( $key, $allowed, true ) ) {
				$unknown[] = sanitize_key( $key );
			}
		}

		return $unknown;
	}

	/**
	 * Checks content changes against the site, as the Settings screen does.
	 *
	 * @param array<string, mixed> $content Content changes, already schema-checked.
	 * @return array<string, mixed>|WP_Error
	 */
	private function content_changes( array $content ) {
		if ( ! isset( $content['default_terms'] ) ) {
			return $content;
		}

		$current    = $this->settings->get_section( 'content' );
		$mode       = isset( $content['taxonomies_mode'] ) ? $content['taxonomies_mode'] : $current['taxonomies_mode'];
		$taxonomies = isset( $content['taxonomies'] ) ? $content['taxonomies'] : $current['taxonomies'];
		$map        = array();

		foreach ( (array) $content['default_terms'] as $taxonomy => $languages ) {
			$taxonomy = (string) $taxonomy;

			if ( ! $this->accepts_default_term( $taxonomy, $mode, (array) $taxonomies ) ) {
				return new WP_Error(
					'shapetranslate_invalid_default_term_taxonomy',
					sprintf(
						/* translators: %s: taxonomy name. */
						__( 'The taxonomy "%s" is not translatable or has no default term.', 'shapetranslate' ),
						$taxonomy
					),
					array( 'status' => 400 )
				);
			}

			foreach ( (array) $languages as $reference => $term_id ) {
				$term_id = absint( $term_id );

				// Zero leaves this language on the site default.
				if ( 1 > $term_id ) {
					continue;
				}

				$language = $this->find_language( (string) $reference );
				$term     = get_term( $term_id, $taxonomy );

				if ( null === $language || ! $term instanceof WP_Term ) {
					return new WP_Error(
						'shapetranslate_invalid_default_term',
						__( 'A chosen default term or its language is not available.', 'shapetranslate' ),
						array( 'status' => 400 )
					);
				}

				if ( $this->term_translations->get_term_language_id( $term_id, $taxonomy ) !== $language['id'] ) {
					return new WP_Error(
						'shapetranslate_invalid_default_term_language',
						__( 'A default term must belong to the language it is chosen for.', 'shapetranslate' ),
						array( 'status' => 400 )
					);
				}

				$map[ $taxonomy ][ (string) $language['id'] ] = $term_id;
			}
		}

		$content['default_terms'] = $map;

		return $content;
	}

	/**
	 * Whether a taxonomy may carry per-language default terms after this change.
	 *
	 * @param string             $taxonomy   Taxonomy name.
	 * @param string             $mode       Taxonomy policy mode.
	 * @param array<int, string> $taxonomies Translatable taxonomies in the selected mode.
	 * @return bool
	 */
	private function accepts_default_term( $taxonomy, $mode, array $taxonomies ) {
		if ( '' === $taxonomy || ! in_array( $taxonomy, $this->taxonomy_support->get_available_taxonomies(), true ) ) {
			return false;
		}

		if ( 'selected' === $mode && ! in_array( $taxonomy, $taxonomies, true ) ) {
			return false;
		}

		$object = get_taxonomy( $taxonomy );

		return 'category' === $taxonomy || ( $object && ! empty( $object->default_term ) );
	}

	/**
	 * Finds a language by id, URL slug, language code or locale.
	 *
	 * @param string $reference Language reference.
	 * @return array<string, mixed>|null
	 */
	private function find_language( $reference ) {
		$languages = $this->language_manager->get_languages();

		foreach ( array( 'id', 'url_slug', 'language_code', 'locale' ) as $field ) {
			foreach ( $languages as $language ) {
				if ( '' !== $reference && 0 === strcasecmp( (string) $language[ $field ], $reference ) ) {
					return $language;
				}
			}
		}

		return null;
	}
}
