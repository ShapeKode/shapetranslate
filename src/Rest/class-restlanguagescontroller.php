<?php
/**
 * Languages REST API.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Rest;

use ShapeTranslate\Admin\AdminModule;
use ShapeTranslate\Contracts\ModuleInterface;
use ShapeTranslate\Language\FlagRegistry;
use ShapeTranslate\Language\LanguageCatalog;
use ShapeTranslate\Language\LanguageManager;
use ShapeTranslate\Language\LanguagePackInstaller;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Lists, adds, changes, removes and orders languages over the REST API.
 *
 * Every write goes through the LanguageManager the Languages screen uses and
 * asks the capability that screen asks, so a REST client can never do more
 * than the user it authenticates as could do in the admin. Reading is open to
 * everyone for switched-on languages, which any visitor already sees in the
 * language switcher; switched-off languages are shown to managers only.
 *
 * Routes, all under shapetranslate/v1:
 *
 * - GET    /languages                List languages.
 * - POST   /languages                Add a language.
 * - GET    /languages/{language}     Read one language.
 * - PATCH  /languages/{language}     Change a language (PUT and POST as well).
 * - DELETE /languages/{language}     Remove a language.
 * - GET    /language-order           Read the display order.
 * - PUT    /language-order           Change the display order (POST as well).
 *
 * {language} is a language's URL slug, id, language code or locale.
 */
final class RestLanguagesController implements ModuleInterface {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	const NAMESPACE = 'shapetranslate/v1';

	/**
	 * Collection route base.
	 *
	 * @var string
	 */
	const ROUTE = 'languages';

	/**
	 * Order route base.
	 *
	 * Kept apart from /languages/{language} so that no language slug, such as a
	 * language whose slug happens to be "order", can ever shadow it.
	 *
	 * @var string
	 */
	const ORDER_ROUTE = 'language-order';

	/**
	 * Language manager.
	 *
	 * @var LanguageManager
	 */
	private $language_manager;

	/**
	 * WordPress language presets.
	 *
	 * @var LanguageCatalog
	 */
	private $catalog;

	/**
	 * Installs WordPress translation files for a new language.
	 *
	 * @var LanguagePackInstaller
	 */
	private $language_packs;

	/**
	 * Flag registry.
	 *
	 * @var FlagRegistry
	 */
	private $flags;

	/**
	 * Constructor.
	 *
	 * @param LanguageManager $language_manager Language manager.
	 */
	public function __construct( LanguageManager $language_manager ) {
		$this->language_manager = $language_manager;
		$this->catalog          = new LanguageCatalog();
		$this->language_packs   = new LanguagePackInstaller();
		$this->flags            = new FlagRegistry();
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
	 * Registers the routes.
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
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'can_read' ),
					'args'                => array(
						'enabled' => array(
							'description' => __( 'Limit the list to switched-on (true) or switched-off (false) languages. Switched-off languages are listed for users who manage languages only.', 'shapetranslate' ),
							'type'        => 'boolean',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => $this->write_args( true ),
				),
				'schema' => array( $this, 'get_item_schema' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/' . self::ROUTE . '/(?P<language>[A-Za-z0-9_-]+)',
			array(
				'args'   => array(
					'language' => array(
						'description' => __( 'URL slug, id, language code or locale of the language.', 'shapetranslate' ),
						'type'        => 'string',
					),
				),
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'can_read' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => $this->write_args( false ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				'schema' => array( $this, 'get_item_schema' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/' . self::ORDER_ROUTE,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_order' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => 'POST, PUT',
					'callback'            => array( $this, 'update_order' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'languages' => array(
							'description' => __( 'Every language, by URL slug, id, language code or locale, in the new order.', 'shapetranslate' ),
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'required'    => true,
						),
					),
				),
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Permissions                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Anyone may read; what they see is narrowed in the callbacks.
	 *
	 * @return bool
	 */
	public function can_read() {
		return true;
	}

	/**
	 * Lets in a user who may use the Languages screen.
	 *
	 * @return true|WP_Error
	 */
	public function can_manage() {
		if ( current_user_can( AdminModule::capability() ) ) {
			return true;
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to manage ShapeTranslate languages.', 'shapetranslate' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/* ------------------------------------------------------------------ */
	/* Languages                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Lists languages in display order.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_items( $request ) {
		$manager   = $this->is_manager();
		$enabled   = $request->get_param( 'enabled' );
		$languages = $this->language_manager->get_languages( ! $manager );
		$items     = array();

		foreach ( $languages as $language ) {
			if ( null !== $enabled && (bool) $enabled !== ! empty( $language['enabled'] ) ) {
				continue;
			}

			$items[] = $this->prepare_language( $language );
		}

		return rest_ensure_response( $items );
	}

	/**
	 * Reads one language.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( $request ) {
		$language = $this->resolve( $request['language'], ! $this->is_manager() );

		return is_wp_error( $language ) ? $language : rest_ensure_response( $this->prepare_language( $language ) );
	}

	/**
	 * Adds a language.
	 *
	 * Only the locale is needed for a locale WordPress knows: name, native name,
	 * language code, URL slug and text direction come from WordPress's own list
	 * of languages, as they do when the language is picked on the Languages
	 * screen, and any field sent replaces its preset.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( $request ) {
		$locale = trim( (string) $request['locale'] );
		$preset = $this->catalog_entry( $locale );
		$fields = $this->language_fields( $request );

		if ( null === $preset && ( empty( $fields['name'] ) || empty( $fields['language_code'] ) ) ) {
			return new WP_Error(
				'shapetranslate_unknown_locale',
				sprintf(
					/* translators: %s: locale. */
					__( 'WordPress does not know the locale "%s". Use a WordPress locale such as de_DE, or send name, native_name, code and slug as well.', 'shapetranslate' ),
					$locale
				),
				array( 'status' => 400 )
			);
		}

		$language = array_merge( is_array( $preset ) ? $preset : array( 'locale' => $locale ), $fields );

		if ( ! isset( $language['native_name'] ) && isset( $language['name'] ) ) {
			$language['native_name'] = $language['name'];
		}

		if ( ! isset( $language['url_slug'] ) && isset( $language['language_code'] ) ) {
			$language['url_slug'] = $language['language_code'];
		}

		$language['enabled'] = ! isset( $request['enabled'] ) || ! empty( $request['enabled'] );

		$created = $this->language_manager->create( $language );

		if ( is_wp_error( $created ) ) {
			return $this->with_status( $created );
		}

		if ( ! empty( $request['is_default'] ) ) {
			$result = $this->language_manager->set_default( (string) $created['id'] );

			if ( is_wp_error( $result ) ) {
				return $this->with_status( $result );
			}
		}

		// A failed download is reported but does not undo the language, as on the Languages screen.
		$pack     = $this->language_packs->install( (string) $created['locale'] );
		$response = rest_ensure_response( $this->prepare_language( $this->fresh( $created ) ) );
		$response->set_status( 201 );
		$response->header( 'Location', rest_url( self::NAMESPACE . '/' . self::ROUTE . '/' . rawurlencode( (string) $created['url_slug'] ) ) );
		$response->header( 'X-ShapeTranslate-Language-Pack', null === $pack ? 'not_needed' : ( $pack ? 'installed' : 'failed' ) );

		return $response;
	}

	/**
	 * Changes a language.
	 *
	 * Only the fields sent change. is_default true makes the language the
	 * default; false is refused for the current default, which stays the
	 * default until another language is made the default instead.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( $request ) {
		$language = $this->resolve( $request['language'] );

		if ( is_wp_error( $language ) ) {
			return $language;
		}

		$changes    = $this->language_fields( $request );
		$is_default = $this->language_manager->get_default_id() === $language['id'];

		if ( isset( $request['enabled'] ) ) {
			$changes['enabled'] = (bool) $request['enabled'];
		}

		if ( isset( $request['is_default'] ) && ! $request['is_default'] && $is_default ) {
			return new WP_Error(
				'shapetranslate_default_required',
				__( 'The site always has a default language. Make another language the default instead.', 'shapetranslate' ),
				array( 'status' => 409 )
			);
		}

		$make_default = ! empty( $request['is_default'] ) && ! $is_default;

		if ( empty( $changes ) && ! $make_default ) {
			return new WP_Error(
				'shapetranslate_nothing_to_change',
				__( 'Send at least one field to change.', 'shapetranslate' ),
				array( 'status' => 400 )
			);
		}

		if ( ! empty( $changes ) ) {
			$updated = $this->language_manager->update( (string) $language['id'], array_merge( $language, $changes ) );

			if ( is_wp_error( $updated ) ) {
				return $this->with_status( $updated );
			}
		}

		if ( $make_default ) {
			$result = $this->language_manager->set_default( (string) $language['id'] );

			if ( is_wp_error( $result ) ) {
				return $this->with_status( $result );
			}
		}

		return rest_ensure_response( $this->prepare_language( $this->fresh( $language ) ) );
	}

	/**
	 * Removes a language.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( $request ) {
		$language = $this->resolve( $request['language'] );

		if ( is_wp_error( $language ) ) {
			return $language;
		}

		$previous = $this->prepare_language( $language );
		$deleted  = $this->language_manager->delete( (string) $language['id'] );

		if ( is_wp_error( $deleted ) ) {
			return $this->with_status( $deleted );
		}

		return rest_ensure_response(
			array(
				'deleted'  => true,
				'previous' => $previous,
			)
		);
	}

	/**
	 * Reads the display order as URL slugs.
	 *
	 * @return WP_REST_Response
	 */
	public function get_order() {
		return rest_ensure_response( $this->order() );
	}

	/**
	 * Puts every language in the order given.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_order( $request ) {
		$ids = array();

		foreach ( (array) $request['languages'] as $reference ) {
			$language = $this->resolve( $reference );

			if ( is_wp_error( $language ) ) {
				return $language;
			}

			$ids[] = (string) $language['id'];
		}

		if ( count( $ids ) !== count( array_unique( $ids ) ) || count( $ids ) !== count( $this->language_manager->get_languages() ) ) {
			return new WP_Error(
				'shapetranslate_invalid_order',
				__( 'List every language exactly once.', 'shapetranslate' ),
				array( 'status' => 400 )
			);
		}

		$result = $this->language_manager->reorder( $ids );

		return is_wp_error( $result ) ? $this->with_status( $result ) : rest_ensure_response( $this->order() );
	}

	/* ------------------------------------------------------------------ */
	/* Schema                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Schema of one language.
	 *
	 * @return array<string, mixed>
	 */
	public function get_item_schema() {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'shapetranslate-language',
			'type'       => 'object',
			'properties' => array(
				'id'          => array(
					'description' => __( 'Unique identifier of the language.', 'shapetranslate' ),
					'type'        => 'string',
					'readonly'    => true,
				),
				'slug'        => array(
					'description' => __( 'URL slug, such as fr in example.com/fr/.', 'shapetranslate' ),
					'type'        => 'string',
				),
				'locale'      => array(
					'description' => __( 'WordPress locale, such as fr_FR.', 'shapetranslate' ),
					'type'        => 'string',
				),
				'code'        => array(
					'description' => __( 'Two or three letter language code, such as fr.', 'shapetranslate' ),
					'type'        => 'string',
				),
				'name'        => array(
					'description' => __( 'Language name, such as French.', 'shapetranslate' ),
					'type'        => 'string',
				),
				'native_name' => array(
					'description' => __( 'Language name in the language itself, such as Français.', 'shapetranslate' ),
					'type'        => 'string',
				),
				'is_rtl'      => array(
					'description' => __( 'Whether the language is written right to left.', 'shapetranslate' ),
					'type'        => 'boolean',
				),
				'enabled'     => array(
					'description' => __( 'Whether the language is switched on.', 'shapetranslate' ),
					'type'        => 'boolean',
				),
				'is_default'  => array(
					'description' => __( 'Whether this is the default language.', 'shapetranslate' ),
					'type'        => 'boolean',
				),
				'domain'      => array(
					'description' => __( 'Domain the language is served from in the domain URL mode.', 'shapetranslate' ),
					'type'        => 'string',
				),
				'order'       => array(
					'description' => __( 'Position in the display order, starting at 0.', 'shapetranslate' ),
					'type'        => 'integer',
					'readonly'    => true,
				),
				'flag_url'    => array(
					'description' => __( 'URL of the language flag, or an empty string.', 'shapetranslate' ),
					'type'        => 'string',
					'readonly'    => true,
				),
			),
		);
	}

	/**
	 * Body arguments of a create or update request.
	 *
	 * @param bool $creating Whether the request adds a language.
	 * @return array<string, array<string, mixed>>
	 */
	private function write_args( $creating ) {
		$schema = $this->get_item_schema();
		$args   = array();

		foreach ( array( 'locale', 'name', 'native_name', 'code', 'slug', 'is_rtl', 'enabled', 'is_default', 'domain' ) as $field ) {
			$args[ $field ] = array(
				'description' => $schema['properties'][ $field ]['description'],
				'type'        => $schema['properties'][ $field ]['type'],
			);
		}

		$args['locale']['required'] = $creating;

		return $args;
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Describes one language.
	 *
	 * @param array<string, mixed> $language Language record.
	 * @return array<string, mixed>
	 */
	private function prepare_language( array $language ) {
		$data = array(
			'id'          => (string) $language['id'],
			'slug'        => (string) $language['url_slug'],
			'locale'      => (string) $language['locale'],
			'code'        => (string) $language['language_code'],
			'name'        => (string) $language['name'],
			'native_name' => (string) $language['native_name'],
			'is_rtl'      => ! empty( $language['is_rtl'] ),
			'enabled'     => ! empty( $language['enabled'] ),
			'is_default'  => $this->language_manager->get_default_id() === $language['id'],
			'domain'      => isset( $language['domain'] ) ? (string) $language['domain'] : '',
			'order'       => isset( $language['order'] ) ? (int) $language['order'] : 0,
			'flag_url'    => (string) $this->flags->get_flag_url( $language ),
		);

		/**
		 * Filters one language as the REST API returns it.
		 *
		 * @param array<string, mixed> $data     Response data.
		 * @param array<string, mixed> $language Language record.
		 */
		$filtered = apply_filters( 'shapetranslate_rest_prepare_language', $data, $language );

		return is_array( $filtered ) ? $filtered : $data;
	}

	/**
	 * The display order as URL slugs.
	 *
	 * @return array<int, string>
	 */
	private function order() {
		return array_map(
			static function ( $language ) {
				return (string) $language['url_slug'];
			},
			$this->language_manager->get_languages()
		);
	}

	/**
	 * Finds a language by URL slug, id, language code or locale.
	 *
	 * The slug is tried first across every language, then the id, and so on, so
	 * a reference that is one language's slug and another's code finds the
	 * language it is the slug of.
	 *
	 * @param mixed $reference    Language reference.
	 * @param bool  $enabled_only Hide switched-off languages.
	 * @return array<string, mixed>|WP_Error
	 */
	private function resolve( $reference, $enabled_only = false ) {
		$reference = is_string( $reference ) ? trim( $reference ) : '';

		if ( '' !== $reference ) {
			$languages = $this->language_manager->get_languages( $enabled_only );

			foreach ( array( 'url_slug', 'id', 'language_code', 'locale' ) as $field ) {
				foreach ( $languages as $language ) {
					if ( 0 === strcasecmp( (string) $language[ $field ], $reference ) ) {
						return $language;
					}
				}
			}
		}

		return new WP_Error(
			'shapetranslate_language_not_found',
			sprintf(
				/* translators: %s: language reference sent by the client. */
				__( 'No language matches "%s".', 'shapetranslate' ),
				$reference
			),
			array( 'status' => 404 )
		);
	}

	/**
	 * The stored record of a language after a change.
	 *
	 * @param array<string, mixed> $language Language record.
	 * @return array<string, mixed>
	 */
	private function fresh( array $language ) {
		$stored = $this->language_manager->find( (string) $language['id'] );

		return is_array( $stored ) ? $stored : $language;
	}

	/**
	 * The WordPress preset for a locale.
	 *
	 * @param string $locale Locale.
	 * @return array<string, mixed>|null
	 */
	private function catalog_entry( $locale ) {
		if ( '' === $locale ) {
			return null;
		}

		foreach ( $this->catalog->get_languages() as $key => $entry ) {
			if ( 0 === strcasecmp( (string) $key, $locale ) ) {
				return $entry;
			}
		}

		return null;
	}

	/**
	 * Language fields the request sent, under the names the manager uses.
	 *
	 * An empty domain is kept, because that is how a domain is removed; any
	 * other empty field is ignored rather than wiping a required value.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private function language_fields( $request ) {
		$fields = array();
		$map    = array(
			'name'        => 'name',
			'native_name' => 'native_name',
			'locale'      => 'locale',
			'code'        => 'language_code',
			'slug'        => 'url_slug',
		);

		foreach ( $map as $from => $to ) {
			$value = $request[ $from ];

			if ( is_string( $value ) && '' !== trim( $value ) ) {
				$fields[ $to ] = trim( $value );
			}
		}

		if ( isset( $request['is_rtl'] ) ) {
			$fields['is_rtl'] = (bool) $request['is_rtl'];
		}

		if ( is_string( $request['domain'] ) ) {
			$fields['domain'] = trim( $request['domain'] );
		}

		return $fields;
	}

	/**
	 * Gives a manager error the HTTP status that fits it.
	 *
	 * @param WP_Error $error Manager error.
	 * @return WP_Error
	 */
	private function with_status( WP_Error $error ) {
		$data = $error->get_error_data();

		if ( is_array( $data ) && isset( $data['status'] ) ) {
			return $error;
		}

		$conflicts = array(
			'duplicate_locale',
			'duplicate_url_slug',
			'duplicate_domain',
			'cannot_disable_default',
			'default_language_locked',
			'default_must_be_enabled',
			'language_in_use',
		);
		$code      = (string) $error->get_error_code();
		$status    = 'language_not_found' === $code ? 404 : ( in_array( $code, $conflicts, true ) ? 409 : 400 );

		$error->add_data( array_merge( is_array( $data ) ? $data : array(), array( 'status' => $status ) ), $code );

		return $error;
	}

	/**
	 * Whether the current user may manage languages.
	 *
	 * @return bool
	 */
	private function is_manager() {
		return current_user_can( AdminModule::capability() );
	}
}
