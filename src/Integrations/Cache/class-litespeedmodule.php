<?php
/**
 * LiteSpeed Cache integration.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Cache;

use ShapeTranslate\Content\PostTranslationManager;
use ShapeTranslate\Contracts\ModuleInterface;
use ShapeTranslate\Infrastructure\RelationshipTaxonomies;
use ShapeTranslate\Routing\LanguageUrlManager;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps LiteSpeed Cache and the site's languages in step.
 *
 * LiteSpeed purges the pages of the post that changed. Its translations link
 * to it from their language switchers and hreflang tags, and a string or a
 * language appears on every page, none of which LiteSpeed can know. Its ESI
 * blocks are requested from the site root, one address for every language.
 */
final class LiteSpeedModule implements ModuleInterface {

	/**
	 * Cache tag prefix of one post's pages.
	 *
	 * @var string
	 */
	const POST_TAG = 'Po.';

	/**
	 * Cache tag prefix of one term's archives.
	 *
	 * @var string
	 */
	const TERM_TAG = 'T.';

	/**
	 * Parts of the language cookie script: its file, and the data printed before it.
	 *
	 * @var array<int, string>
	 */
	const COOKIE_SCRIPTS = array( 'assets/js/language-cookie.js', 'shapeTranslateLanguageCookie' );

	/**
	 * Callback LiteSpeed purges everything with, on the actions its settings list.
	 *
	 * @var string
	 */
	const PURGE_ALL = 'LiteSpeed\\Purge::purge_all';

	/**
	 * Term actions of that list, by default.
	 *
	 * @var array<int, string>
	 */
	const TERM_ACTIONS = array( 'create_term', 'edit_terms', 'delete_term' );

	/**
	 * Actions after which any page of the site may read differently.
	 *
	 * @var array<int, string>
	 */
	const SITE_ACTIONS = array(
		'shapetranslate_language_registered',
		'shapetranslate_language_updated',
		'shapetranslate_language_deleted',
		'shapetranslate_language_order_changed',
		'shapetranslate_default_language_changed',
		'shapetranslate_settings_updated',
		'shapetranslate_settings_imported',
		'shapetranslate_menu_configuration_updated',
		'shapetranslate_ai_menu_translated',
		'shapetranslate_string_translation_saved',
		'shapetranslate_string_translation_deleted',
	);

	/**
	 * Post translation API.
	 *
	 * @var PostTranslationManager
	 */
	private $posts;

	/**
	 * Language URL API.
	 *
	 * @var LanguageUrlManager
	 */
	private $url_manager;

	/**
	 * Sites whose whole cache this request has already purged.
	 *
	 * @var array<int, bool>
	 */
	private $purged_sites = array();

	/**
	 * Term actions LiteSpeed's callback is currently taken off.
	 *
	 * @var array<string, bool>
	 */
	private $held_actions = array();

	/**
	 * Constructor.
	 *
	 * @param PostTranslationManager $posts       Post translation API.
	 * @param LanguageUrlManager     $url_manager Language URL API.
	 */
	public function __construct( PostTranslationManager $posts, LanguageUrlManager $url_manager ) {
		$this->posts       = $posts;
		$this->url_manager = $url_manager;
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		if ( ! defined( 'LSCWP_V' ) ) {
			return;
		}

		// What is cached.
		add_action( 'litespeed_api_purge_post', array( $this, 'purge_translations' ) );
		add_action( 'before_delete_post', array( $this, 'purge_deleted_post' ), 5 );
		add_action( 'shapetranslate_translation_items_synchronized', array( $this, 'purge_post' ) );
		add_action( 'shapetranslate_post_synchronized', array( $this, 'purge_post' ) );
		add_action( 'shapetranslate_ai_post_translated', array( $this, 'purge_post' ) );
		add_action( 'shapetranslate_post_language_changed', array( $this, 'purge_post' ) );
		add_action( 'shapetranslate_translations_linked', array( $this, 'purge_linked_posts' ), 10, 2 );
		add_action( 'shapetranslate_post_translation_unlinked', array( $this, 'purge_unlinked_posts' ) );
		add_action( 'shapetranslate_term_translations_linked', array( $this, 'purge_linked_terms' ), 10, 2 );
		add_action( 'shapetranslate_term_language_changed', array( $this, 'purge_term' ) );
		add_action( 'shapetranslate_term_translation_unlinked', array( $this, 'purge_site' ), 10, 0 );

		foreach ( self::SITE_ACTIONS as $action ) {
			add_action( $action, array( $this, 'purge_site' ), 10, 0 );
		}

		foreach ( self::TERM_ACTIONS as $action ) {
			add_action( $action, array( $this, 'hold_purge_all' ), 1, 3 );
			add_action( $action, array( $this, 'restore_purge_all' ), 100, 0 );
		}

		// ESI blocks.
		add_filter( 'shapetranslate_front_door_callers', array( $this, 'allow_esi_urls' ) );
		add_filter( 'shapetranslate_should_detect_language', array( $this, 'filter_detection' ) );
		add_filter( 'shapetranslate_exclude_detected_root_from_cache', array( $this, 'filter_detection' ) );
		add_filter( 'shapetranslate_vary_headers', array( $this, 'filter_vary_headers' ) );

		// The language cookie, and the languages' own domains.
		add_filter( 'shapetranslate_is_cache_active', array( $this, 'filter_cache_active' ), 5 );
		add_filter( 'litespeed_optm_js_defer_exc', array( $this, 'exclude_cookie_scripts' ), 20 );
		add_filter( 'litespeed_optm_gm_js_exc', array( $this, 'exclude_cookie_scripts' ), 20 );
		add_filter( 'litespeed_internal_domains', array( $this, 'add_language_domains' ) );
	}

	/**
	 * Purges the translations of a post LiteSpeed is purging.
	 *
	 * Only their own pages: the archives LiteSpeed drops for the post carry
	 * tags every language shares, or belong to the post's language.
	 *
	 * @param mixed $post_id Post identifier.
	 * @return void
	 */
	public function purge_translations( $post_id ) {
		$post_id = is_scalar( $post_id ) ? absint( $post_id ) : 0;

		if ( 0 === $post_id || ! $this->posts->supports_post_type( (string) get_post_type( $post_id ) ) ) {
			return;
		}

		$this->purge_tags( self::POST_TAG, array_diff( $this->posts->get_translations( $post_id ), array( $post_id ) ) );
	}

	/**
	 * Purges the translations of a post about to be deleted for good.
	 *
	 * LiteSpeed only asks once the relationships are gone. A trashed post had
	 * them purged when it was trashed.
	 *
	 * @param mixed $post_id Post identifier.
	 * @return void
	 */
	public function purge_deleted_post( $post_id ) {
		if ( is_scalar( $post_id ) && 'publish' === get_post_status( absint( $post_id ) ) ) {
			$this->purge_translations( $post_id );
		}
	}

	/**
	 * Purges a published post whose fields changed without it being saved.
	 *
	 * @param mixed $post_id Post identifier.
	 * @return void
	 */
	public function purge_post( $post_id ) {
		$post_id = is_scalar( $post_id ) ? absint( $post_id ) : 0;

		if ( 0 < $post_id && 'publish' === get_post_status( $post_id ) && is_callable( array( 'LiteSpeed\Purge', 'cls' ) ) ) {
			\LiteSpeed\Purge::cls()->purge_post( $post_id );
		}
	}

	/**
	 * Purges the members of a translation group that was just linked.
	 *
	 * @param mixed $group_id     Translation group.
	 * @param mixed $translations Post IDs by language.
	 * @return void
	 */
	public function purge_linked_posts( $group_id, $translations = array() ) {
		unset( $group_id );

		$this->purge_tags( self::POST_TAG, $translations );
	}

	/**
	 * Purges the site after a post left its translation group.
	 *
	 * The group it left is no longer known by then. A post being deleted had
	 * its translations purged by purge_deleted_post().
	 *
	 * @return void
	 */
	public function purge_unlinked_posts() {
		foreach ( array( 'before_delete_post', 'delete_attachment' ) as $action ) {
			if ( doing_action( $action ) ) {
				return;
			}
		}

		$this->purge_site();
	}

	/**
	 * Purges the archives of terms that were just linked.
	 *
	 * @param mixed $group_id     Translation group.
	 * @param mixed $translations Term IDs by language.
	 * @return void
	 */
	public function purge_linked_terms( $group_id, $translations = array() ) {
		unset( $group_id );

		$this->purge_tags( self::TERM_TAG, $translations );
	}

	/**
	 * Purges one term's archives.
	 *
	 * @param mixed $term_id Term identifier.
	 * @return void
	 */
	public function purge_term( $term_id ) {
		$this->purge_tags( self::TERM_TAG, array( $term_id ) );
	}

	/**
	 * Purges every cached page, once per request and site.
	 *
	 * Pages only: optimized CSS and JavaScript do not depend on a translation.
	 *
	 * @return void
	 */
	public function purge_site() {
		$site = get_current_blog_id();

		if ( ! isset( $this->purged_sites[ $site ] ) ) {
			$this->purged_sites[ $site ] = true;
			$this->send_purge( array( '*' ) );
		}
	}

	/**
	 * Keeps a translation relationship from purging everything.
	 *
	 * Relationships are stored as terms of hidden taxonomies, so each new post
	 * creates one, and LiteSpeed answers a new term by dropping every page,
	 * its optimized files, the object cache and OPcache.
	 *
	 * @param mixed $term_id  Term identifier.
	 * @param mixed $second   Term taxonomy identifier, or the taxonomy.
	 * @param mixed $taxonomy Taxonomy.
	 * @return void
	 */
	public function hold_purge_all( $term_id, $second = '', $taxonomy = '' ) {
		unset( $term_id );

		$action   = (string) current_filter();
		$taxonomy = 'edit_terms' === $action ? $second : $taxonomy;

		if ( in_array( $taxonomy, RelationshipTaxonomies::all(), true ) && remove_action( $action, self::PURGE_ALL ) ) {
			$this->held_actions[ $action ] = true;
		}
	}

	/**
	 * Gives LiteSpeed its callback back.
	 *
	 * @return void
	 */
	public function restore_purge_all() {
		$action = (string) current_filter();

		if ( isset( $this->held_actions[ $action ] ) ) {
			unset( $this->held_actions[ $action ] );
			add_action( $action, self::PURGE_ALL );
		}
	}

	/**
	 * Points ESI blocks at the language's own home.
	 *
	 * LiteSpeed builds their address on the site root, so a widget cached in
	 * one language was served in all of them, and the request could be
	 * redirected to a language instead of answered.
	 *
	 * @param mixed $callers Caller rules.
	 * @return mixed
	 */
	public function allow_esi_urls( $callers ) {
		if ( is_array( $callers ) && isset( $callers['allow'] ) && is_array( $callers['allow'] ) ) {
			// Both separators, because a Windows install can report either.
			$callers['allow'][] = array( 'file' => '/litespeed-cache/src/esi.cls.php' );
			$callers['allow'][] = array( 'file' => '\\litespeed-cache\\src\\esi.cls.php' );
		}

		return $callers;
	}

	/**
	 * Leaves ESI block requests out of visitor language detection.
	 *
	 * @param mixed $enabled Whether detection applies to the request.
	 * @return mixed
	 */
	public function filter_detection( $enabled ) {
		return $this->is_esi_request() ? false : $enabled;
	}

	/**
	 * Sends no Vary header with an ESI block.
	 *
	 * @param mixed $headers Header names.
	 * @return mixed
	 */
	public function filter_vary_headers( $headers ) {
		return $this->is_esi_request() ? array() : $headers;
	}

	/**
	 * Reports LiteSpeed as a page cache, whether or not it set WP_CACHE.
	 *
	 * @param mixed $active Whether a page cache was detected.
	 * @return mixed
	 */
	public function filter_cache_active( $active ) {
		return $this->is_caching() ? true : $active;
	}

	/**
	 * Keeps the language cookie script from being delayed until interaction.
	 *
	 * A visitor who leaves without touching the page would not be remembered.
	 *
	 * @param mixed $excluded Excluded script parts.
	 * @return mixed
	 */
	public function exclude_cookie_scripts( $excluded ) {
		return is_array( $excluded ) ? array_values( array_unique( array_merge( $excluded, self::COOKIE_SCRIPTS ) ) ) : $excluded;
	}

	/**
	 * Lists the languages' own domains and subdomains as this site's.
	 *
	 * Without it LiteSpeed treats files served from them as another site's,
	 * and leaves them out of its optimization and its crawler.
	 *
	 * @param mixed $domains Host names.
	 * @return mixed
	 */
	public function add_language_domains( $domains ) {
		if ( ! is_array( $domains ) || ! $this->url_manager->uses_host_routing() ) {
			return $domains;
		}

		foreach ( $this->url_manager->get_languages() as $language ) {
			$host = $this->url_manager->get_language_host( $language );

			if ( '' !== $host ) {
				// LiteSpeed compares host names without a port.
				$domains[] = (string) preg_replace( '/:\d+$/', '', $host );
			}
		}

		return array_values( array_unique( $domains ) );
	}

	/**
	 * Purges one tag per object.
	 *
	 * @param string $prefix Tag prefix.
	 * @param mixed  $ids    Object identifiers.
	 * @return void
	 */
	private function purge_tags( $prefix, $ids ) {
		$tags = array();

		foreach ( is_array( $ids ) ? $ids : array() as $id ) {
			if ( is_scalar( $id ) && 0 < absint( $id ) ) {
				$tags[] = $prefix . absint( $id );
			}
		}

		if ( ! empty( $tags ) ) {
			$this->send_purge( $tags );
		}
	}

	/**
	 * Hands tags to LiteSpeed.
	 *
	 * @param array<int, string> $tags Cache tags.
	 * @return void
	 */
	private function send_purge( array $tags ) {
		if ( $this->is_caching() && is_callable( array( 'LiteSpeed\Purge', 'add' ) ) ) {
			\LiteSpeed\Purge::add( $tags );
		}
	}

	/**
	 * Reports whether LiteSpeed caches pages on this server.
	 *
	 * @return bool
	 */
	private function is_caching() {
		return defined( 'LITESPEED_ON' );
	}

	/**
	 * Reports whether LiteSpeed is asking for an ESI block.
	 *
	 * @return bool
	 */
	private function is_esi_request() {
		return defined( 'LSCACHE_IS_ESI' );
	}
}
