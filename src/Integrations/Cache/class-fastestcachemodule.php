<?php
/**
 * WP Fastest Cache integration.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Cache;

use ShapeTranslate\Content\PostTranslationManager;
use ShapeTranslate\Contracts\ModuleInterface;
use ShapeTranslate\Routing\LanguageHostResolver;
use ShapeTranslate\Routing\LanguageUrlManager;
use ShapeTranslate\Taxonomy\TermTranslationManager;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps WP Fastest Cache and the site's languages in step.
 *
 * WP Fastest Cache drops the page of the post that changed and the default
 * language's home. The translations link to that post from their switchers
 * and hreflang tags, and every language has a home of its own.
 */
final class FastestCacheModule implements ModuleInterface {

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
		'shapetranslate_term_translation_unlinked',
	);

	/**
	 * Preload cron action.
	 *
	 * @var string
	 */
	const PRELOAD_ACTION = 'wp_fastest_cache_Preload';

	/**
	 * User agents WP Fastest Cache preloads with.
	 *
	 * @var array<string, string>
	 */
	const PRELOAD_AGENTS = array(
		'desktop' => 'WP Fastest Cache Preload Bot',
		'mobile'  => 'WP Fastest Cache Preload iPhone Mobile Bot',
	);

	/**
	 * Post translation API.
	 *
	 * @var PostTranslationManager
	 */
	private $posts;

	/**
	 * Term translation API.
	 *
	 * @var TermTranslationManager
	 */
	private $terms;

	/**
	 * Language URL API.
	 *
	 * @var LanguageUrlManager
	 */
	private $url_manager;

	/**
	 * Whether this request already dropped every page.
	 *
	 * @var bool
	 */
	private $purged_site = false;

	/**
	 * Language home standing in for the site's.
	 *
	 * @var string
	 */
	private $home = '';

	/**
	 * Constructor.
	 *
	 * @param PostTranslationManager $posts       Post translation API.
	 * @param TermTranslationManager $terms       Term translation API.
	 * @param LanguageUrlManager     $url_manager Language URL API.
	 */
	public function __construct( PostTranslationManager $posts, TermTranslationManager $terms, LanguageUrlManager $url_manager ) {
		$this->posts       = $posts;
		$this->terms       = $terms;
		$this->url_manager = $url_manager;
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		if ( ! defined( 'WPFC_MAIN_PATH' ) || null === $this->get_cache() ) {
			return;
		}

		FastestCachePaths::set_language_callback( array( $this, 'get_language_slug' ) );

		// Posts. WP Fastest Cache's own callbacks run at 10.
		add_action( 'transition_post_status', array( $this, 'purge_changed_post' ), 20, 3 );
		add_action( 'wp_trash_post', array( $this, 'purge_deleted_post' ), 5 );
		add_action( 'before_delete_post', array( $this, 'purge_deleted_post' ), 5 );
		add_action( 'shapetranslate_translation_items_synchronized', array( $this, 'purge_post' ) );
		add_action( 'shapetranslate_post_synchronized', array( $this, 'purge_post' ) );
		add_action( 'shapetranslate_ai_post_translated', array( $this, 'purge_post' ) );
		add_action( 'shapetranslate_post_language_changed', array( $this, 'purge_post' ) );
		add_action( 'shapetranslate_translations_linked', array( $this, 'purge_linked_posts' ), 10, 2 );
		add_action( 'shapetranslate_post_translation_unlinked', array( $this, 'purge_unlinked_posts' ) );
		add_action( 'comment_post', array( $this, 'purge_new_comment' ), 20, 2 );
		add_action( 'wp_set_comment_status', array( $this, 'purge_comment' ), 20 );
		add_action( 'edit_comment', array( $this, 'purge_comment' ), 20 );

		// Terms.
		add_action( 'edited_term', array( $this, 'purge_edited_term' ), 20, 3 );
		add_action( 'pre_delete_term', array( $this, 'purge_term_group' ), 5, 2 );
		add_action( 'shapetranslate_term_translations_linked', array( $this, 'purge_linked_terms' ), 10, 2 );
		add_action( 'shapetranslate_term_language_changed', array( $this, 'purge_term' ) );

		// The whole site.
		foreach ( self::SITE_ACTIONS as $action ) {
			add_action( $action, array( $this, 'purge_site' ), 10, 0 );
		}

		add_action( 'wpfc_delete_cache', array( $this, 'purge_other_hosts' ), 10, 0 );

		// The address visitors are sent to their language from.
		add_filter( 'shapetranslate_exclude_detected_root_from_cache', array( $this, 'exclude_detected_root' ), 100 );

		// Preload and scheduled clearing.
		add_action( self::PRELOAD_ACTION, array( $this, 'preload_homes' ), 5, 0 );
		add_filter( 'shapetranslate_filter_terms_by_language', array( $this, 'list_preloaded_terms' ) );

		if ( wp_doing_cron() ) {
			$this->register_timeouts();
		}
	}

	/**
	 * Returns the current language's slug.
	 *
	 * @return string
	 */
	public function get_language_slug() {
		$language = $this->url_manager->get_current_language();

		return is_array( $language ) && isset( $language['url_slug'] ) ? sanitize_title( (string) $language['url_slug'] ) : '';
	}

	/**
	 * Purges what a post's change shows on, in the other languages.
	 *
	 * @param mixed $new_status New status.
	 * @param mixed $old_status Old status.
	 * @param mixed $post       Post.
	 * @return void
	 */
	public function purge_changed_post( $new_status, $old_status, $post ) {
		if ( ! $post instanceof \WP_Post || ( 'publish' !== $new_status && 'publish' !== $old_status ) ) {
			return;
		}

		// It drops every page when a post is unpublished.
		if ( ! $this->is_caching() || in_array( $new_status, array( 'draft', 'pending', 'private' ), true ) || ! $this->posts->supports_post_type( $post->post_type ) ) {
			return;
		}

		$this->purge_translations( $post->ID );

		$lists = $this->clears_lists( $new_status, $old_status );

		// WP Fastest Cache looked for it under the host being used now.
		if ( $this->url_manager->uses_host_routing() ) {
			$this->purge_page( $post->ID, $lists );
		}

		if ( $lists ) {
			$this->purge_home( $this->posts->get_post_language( $post->ID ) );
		}
	}

	/**
	 * Purges the pages of a published post about to be trashed or deleted.
	 *
	 * WP Fastest Cache does not find a trashed post whose slug is not Latin.
	 *
	 * @param mixed $post_id Post identifier.
	 * @return void
	 */
	public function purge_deleted_post( $post_id ) {
		$post_id = is_scalar( $post_id ) ? absint( $post_id ) : 0;

		if ( 'publish' !== get_post_status( $post_id ) || ! $this->is_caching() || ! $this->posts->supports_post_type( (string) get_post_type( $post_id ) ) ) {
			return;
		}

		$this->purge_translations( $post_id );
		$this->purge_post( $post_id );
	}

	/**
	 * Purges a published post whose fields changed without it being saved.
	 *
	 * @param mixed $post_id Post identifier.
	 * @return void
	 */
	public function purge_post( $post_id ) {
		$post_id = is_scalar( $post_id ) ? absint( $post_id ) : 0;

		if ( 0 < $post_id && $this->is_caching() && 'publish' === get_post_status( $post_id ) ) {
			$this->purge_page( $post_id, true );
			$this->purge_home( $this->posts->get_post_language( $post_id ) );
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

		foreach ( is_array( $translations ) ? $translations : array() as $post_id ) {
			$this->purge_page( $post_id );
		}
	}

	/**
	 * Purges the site after a post left its translation group.
	 *
	 * The group it left is no longer known by then.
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
	 * Purges what a new comment shows on.
	 *
	 * @param mixed $comment_id Comment identifier.
	 * @param mixed $approved   Approval status.
	 * @return void
	 */
	public function purge_new_comment( $comment_id, $approved ) {
		if ( 1 === $approved ) {
			$this->purge_comment( $comment_id );
		}
	}

	/**
	 * Purges the home of a commented post's language.
	 *
	 * @param mixed $comment_id Comment identifier.
	 * @return void
	 */
	public function purge_comment( $comment_id ) {
		$comment = is_scalar( $comment_id ) ? get_comment( absint( $comment_id ) ) : null;

		if ( ! $comment instanceof \WP_Comment || ! $this->is_caching() ) {
			return;
		}

		$post_id = absint( $comment->comment_post_ID );

		if ( $this->url_manager->uses_host_routing() ) {
			$this->purge_page( $post_id, true );
		}

		$this->purge_home( $this->posts->get_post_language( $post_id ) );
	}

	/**
	 * Purges the archives of an edited term and its translations.
	 *
	 * @param mixed $term_id  Term identifier.
	 * @param mixed $tt_id    Term taxonomy identifier.
	 * @param mixed $taxonomy Taxonomy.
	 * @return void
	 */
	public function purge_edited_term( $term_id, $tt_id = 0, $taxonomy = '' ) {
		unset( $tt_id );

		$this->purge_term_group( $term_id, $taxonomy );
	}

	/**
	 * Purges the archives of a term and its translations.
	 *
	 * @param mixed $term_id  Term identifier.
	 * @param mixed $taxonomy Taxonomy.
	 * @return void
	 */
	public function purge_term_group( $term_id, $taxonomy = '' ) {
		$term_id = is_scalar( $term_id ) ? absint( $term_id ) : 0;

		if ( 0 < $term_id && is_string( $taxonomy ) && $this->is_caching() && $this->terms->supports_taxonomy( $taxonomy ) ) {
			$this->purge_linked_terms( '', array_merge( array( $term_id ), array_values( $this->terms->get_translations( $term_id, $taxonomy ) ) ) );
		}
	}

	/**
	 * Purges the archives of several terms.
	 *
	 * @param mixed $group_id     Translation group.
	 * @param mixed $translations Term IDs.
	 * @return void
	 */
	public function purge_linked_terms( $group_id, $translations = array() ) {
		unset( $group_id );

		foreach ( is_array( $translations ) ? array_unique( $translations ) : array() as $term_id ) {
			$this->purge_term( $term_id );
		}
	}

	/**
	 * Purges one term's archives.
	 *
	 * @param mixed $term_id Term identifier.
	 * @return void
	 */
	public function purge_term( $term_id ) {
		$term = is_scalar( $term_id ) && $this->is_caching() ? get_term( absint( $term_id ) ) : null;

		if ( ! $term instanceof \WP_Term ) {
			return;
		}

		$cache = $this->get_cache();

		$this->on_language_host(
			$this->terms->get_term_language( $term->term_id, $term->taxonomy ),
			static function () use ( $cache, $term ) {
				$cache->delete_cache_of_term( $term->term_taxonomy_id );
			}
		);
	}

	/**
	 * Purges every cached page, once per request.
	 *
	 * @return void
	 */
	public function purge_site() {
		FastestCachePaths::forget();

		if ( ! $this->purged_site && $this->is_caching() ) {
			$this->purged_site = true;

			wpfc_clear_all_cache();
		}
	}

	/**
	 * Empties the folders of the other hosts with the one just emptied.
	 *
	 * @return void
	 */
	public function purge_other_hosts() {
		if ( is_multisite() || ! $this->url_manager->uses_host_routing() ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

		$files = new \WP_Filesystem_Direct( null );
		$root  = WPFC_WP_CONTENT_DIR . '/cache/';
		$paths = array( $root . 'all', $root . 'wpfc-mobile-cache' );

		foreach ( $this->url_manager->get_languages() as $language ) {
			$folder = $this->get_language_folder( $language );

			if ( '' !== $folder ) {
				$paths[] = $root . $folder;
			}
		}

		foreach ( $paths as $path ) {
			if ( $files->is_dir( $path ) ) {
				$files->delete( $path, true );
			}
		}
	}

	/**
	 * Keeps the address detection starts from out of the cache.
	 *
	 * WP Fastest Cache does not read DONOTCACHEPAGE.
	 *
	 * @param mixed $exclude Whether the response is excluded.
	 * @return mixed
	 */
	public function exclude_detected_root( $exclude ) {
		if ( $exclude ) {
			wpfc_exclude_current_page();
		}

		return $exclude;
	}

	/**
	 * Preloads the language homes together with the site's.
	 *
	 * @return void
	 */
	public function preload_homes() {
		$preload = json_decode( (string) get_option( 'WpFastestCachePreLoad' ) );

		// 0 until the home was preloaded, -1 afterwards.
		if ( is_object( $preload ) && isset( $preload->homepage ) && 0 === (int) $preload->homepage ) {
			$this->fetch_homes();
		}
	}

	/**
	 * Lists the terms of every language for preloading.
	 *
	 * @param mixed $filter Whether terms are limited to one language.
	 * @return mixed
	 */
	public function list_preloaded_terms( $filter ) {
		return doing_action( self::PRELOAD_ACTION ) ? false : $filter;
	}

	/**
	 * Clears the language homes when the site's home is cleared on schedule.
	 *
	 * @param mixed $rule Encoded rule.
	 * @return void
	 */
	public function purge_homes_on_schedule( $rule = '' ) {
		$rule = is_string( $rule ) ? json_decode( $rule ) : null;

		if ( ! is_object( $rule ) || ! isset( $rule->prefix ) || 'homepage' !== $rule->prefix ) {
			return;
		}

		foreach ( $this->url_manager->get_languages() as $language ) {
			$this->purge_home( $language );
		}

		if ( $this->has_option( 'wpFastestCachePreload_homepage' ) ) {
			$this->fetch_homes();
		}
	}

	/**
	 * Purges the translations of a post.
	 *
	 * @param int  $post_id Post identifier.
	 * @param bool $lists   Whether the pages listing them are purged too.
	 * @return void
	 */
	public function purge_translations( $post_id, $lists = false ) {
		foreach ( array_diff( $this->posts->get_translations( $post_id ), array( $post_id ) ) as $translation ) {
			$this->purge_page( $translation, $lists );

			if ( $lists ) {
				$this->purge_home( $this->posts->get_post_language( $translation ) );
			}
		}
	}

	/**
	 * Names a language's home as the site's.
	 *
	 * @param mixed $url  Home URL.
	 * @param mixed $path Requested path.
	 * @return mixed
	 */
	public function filter_home_url( $url, $path = '' ) {
		return '' === $path ? $this->home : $url;
	}

	/**
	 * Purges the page of one post.
	 *
	 * @param mixed $post_id Post identifier.
	 * @param bool  $lists   Whether its archives are purged too.
	 * @return void
	 */
	private function purge_page( $post_id, $lists = false ) {
		$post_id = is_scalar( $post_id ) ? absint( $post_id ) : 0;

		if ( 0 === $post_id || ! $this->is_caching() || ! in_array( get_post_status( $post_id ), array( 'publish', 'trash' ), true ) ) {
			return;
		}

		$language = $this->posts->get_post_language( $post_id );

		/*
		 * A front page's address is its language's home, and WP Fastest Cache
		 * drops everything below the address of a post.
		 */
		if ( $this->is_front_page( $post_id ) ) {
			$this->purge_home( $language );
			return;
		}

		$cache = $this->get_cache();

		$this->on_language_host(
			$language,
			static function () use ( $cache, $post_id, $lists ) {
				$cache->singleDeleteCache( false, $post_id, $lists );
			}
		);
	}

	/**
	 * Purges the home and the posts page of one language.
	 *
	 * @param mixed $language Language record.
	 * @return void
	 */
	private function purge_home( $language ) {
		$home = is_array( $language ) && $this->is_caching() ? $this->url_manager->get_language_home_url( $language ) : '';

		if ( '' === $home ) {
			return;
		}

		$cache      = $this->get_cache();
		$this->home = untrailingslashit( $home );

		add_filter( 'home_url', array( $this, 'filter_home_url' ), PHP_INT_MAX, 2 );

		try {
			$this->on_language_host(
				$language,
				static function () use ( $cache ) {
					$cache->deleteHomePageCache( false );
				}
			);
		} finally {
			remove_filter( 'home_url', array( $this, 'filter_home_url' ), PHP_INT_MAX );
		}

		/**
		 * Filters the pages cleared together with a language's home.
		 *
		 * @param array<int, int> $pages Source page IDs.
		 */
		$pages = apply_filters( 'shapetranslate_fastest_cache_home_pages', array( $this->url_manager->get_posts_page_id() ) );

		foreach ( is_array( $pages ) ? array_filter( array_map( 'absint', $pages ) ) : array() as $page_id ) {
			$translation = $this->posts->get_translation( $page_id, $language['id'] );

			// Its home was just cleared, should it be the front page as well.
			if ( $translation && ! $this->is_front_page( absint( $translation ) ) ) {
				$this->purge_page( $translation );
			}
		}
	}

	/**
	 * Runs a callback as if the request had come to a language's host.
	 *
	 * WP Fastest Cache picks the folder by the request host.
	 *
	 * @param mixed    $language Language record.
	 * @param callable $callback Callback.
	 * @return void
	 */
	private function on_language_host( $language, $callback ) {
		$host = is_array( $language ) && ! is_multisite() && $this->url_manager->uses_host_routing() ? $this->get_language_host( $language ) : '';

		if ( '' === $host ) {
			call_user_func( $callback );
			return;
		}

		$server = $_SERVER;

		$_SERVER['HTTP_HOST'] = $host;

		try {
			call_user_func( $callback );
		} finally {
			$_SERVER = $server;
		}
	}

	/**
	 * Returns the host browsers name for a language, with the site's port.
	 *
	 * @param array<string, mixed> $language Language record.
	 * @return string
	 */
	private function get_language_host( array $language ) {
		$host = $this->url_manager->get_language_host( $language );
		$port = wp_parse_url( LanguageHostResolver::site_url(), PHP_URL_PORT );

		return '' === $host || empty( $port ) ? $host : $host . ':' . $port;
	}

	/**
	 * Returns the cache folder of a language's own host.
	 *
	 * @param array<string, mixed> $language Language record.
	 * @return string Empty when the language is on the site's host.
	 */
	private function get_language_folder( array $language ) {
		$hosts = $this->url_manager->hosts();
		$host  = $this->url_manager->get_language_host( $language );

		return '' === $host || $hosts->normalize( $host ) === $hosts->get_site_host() ? '' : $this->get_language_host( $language );
	}

	/**
	 * Reports whether a post is the front page in some language.
	 *
	 * @param int $post_id Post identifier.
	 * @return bool
	 */
	private function is_front_page( $post_id ) {
		$front = $this->url_manager->get_front_page_id();

		return 0 < $front && 'page' === get_option( 'show_on_front' )
			&& ( $front === $post_id || in_array( $post_id, $this->posts->get_translations( $front ), true ) );
	}

	/**
	 * Reports whether WP Fastest Cache clears lists for a status change.
	 *
	 * @param mixed $new_status New status.
	 * @param mixed $old_status Old status.
	 * @return bool
	 */
	private function clears_lists( $new_status, $old_status ) {
		if ( 'publish' !== $new_status ) {
			return true;
		}

		return $this->has_option( 'publish' === $old_status ? 'wpFastestCacheUpdatePost' : 'wpFastestCacheNewPost' );
	}

	/**
	 * Requests each language's home as the preload does.
	 *
	 * @return void
	 */
	private function fetch_homes() {
		$agents = self::PRELOAD_AGENTS;

		if ( ! $this->has_option( 'wpFastestCacheMobileTheme' ) ) {
			unset( $agents['mobile'] );
		}

		$site = untrailingslashit( LanguageHostResolver::site_url() );

		foreach ( $this->url_manager->get_languages() as $language ) {
			$home = $this->url_manager->get_language_home_url( $language );

			// The site's own is preloaded already, and query addresses are not cached.
			if ( '' === $home || untrailingslashit( $home ) === $site || false !== strpos( $home, '?' ) ) {
				continue;
			}

			foreach ( $agents as $agent ) {
				$this->get_cache()->wpfc_remote_get( $home, $agent );
			}
		}
	}

	/**
	 * Listens to the scheduled clearing rules.
	 *
	 * @return void
	 */
	private function register_timeouts() {
		foreach ( (array) _get_cron_array() as $hooks ) {
			foreach ( array_keys( (array) $hooks ) as $hook ) {
				if ( 1 === preg_match( '/^wp_fastest_cache_\d+$/', (string) $hook ) && ! has_action( $hook, array( $this, 'purge_homes_on_schedule' ) ) ) {
					add_action( $hook, array( $this, 'purge_homes_on_schedule' ), 20 );
				}
			}
		}
	}

	/**
	 * Reports whether WP Fastest Cache is switched on.
	 *
	 * @return bool
	 */
	private function is_caching() {
		return $this->has_option( 'wpFastestCacheStatus' );
	}

	/**
	 * Reports whether one of WP Fastest Cache's settings is on.
	 *
	 * @param string $name Setting name.
	 * @return bool
	 */
	private function has_option( $name ) {
		$options = isset( $GLOBALS['wp_fastest_cache_options'] ) ? $GLOBALS['wp_fastest_cache_options'] : null;

		return is_object( $options ) && ! empty( $options->{$name} );
	}

	/**
	 * Returns WP Fastest Cache itself.
	 *
	 * @return object|null
	 */
	private function get_cache() {
		$cache = isset( $GLOBALS['wp_fastest_cache'] ) ? $GLOBALS['wp_fastest_cache'] : null;

		return is_object( $cache ) && method_exists( $cache, 'singleDeleteCache' ) && method_exists( $cache, 'deleteHomePageCache' ) ? $cache : null;
	}
}
