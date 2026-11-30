<?php
/**
 * WP Fastest Cache storage per language.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Cache;

use ShapeTranslate\Infrastructure\OptionsLanguageRepository;
use ShapeTranslate\Routing\LanguageHostResolver;
use ShapeTranslate\Settings\PluginSettings;

defined( 'ABSPATH' ) || exit;

/**
 * Gives each language host its own WP Fastest Cache folder.
 *
 * WP Fastest Cache stores a page under its path alone, so languages on their
 * own subdomain or domain overwrite each other. It has a folder per host, but
 * only for Polylang and WPML, and no filter to ask for it. The questions it
 * asks while building a path are answered as those plugins would answer them,
 * and nobody else's are.
 *
 * It answers cached pages while its own file loads, before plugins_loaded, so
 * this is registered from the main plugin file. The site's own host keeps the
 * folder its .htaccess rules name.
 */
final class FastestCachePaths {

	/**
	 * WP Fastest Cache's main class.
	 *
	 * @var string
	 */
	const WPFC_CLASS = 'WpFastestCache';

	/**
	 * Plugin whose per-host folders are used.
	 *
	 * @var string
	 */
	const HOST_PLUGIN = 'polylang/polylang.php';

	/**
	 * Plugin whose per-language widget files are used.
	 *
	 * @var string
	 */
	const WIDGET_PLUGIN = 'sitepress-multilingual-cms/sitepress.php';

	/**
	 * Language hosts other than the site's own, in comparable form.
	 *
	 * @var array<int, string>|null
	 */
	private static $hosts = null;

	/**
	 * Language slug of the current request, for widget files.
	 *
	 * @var callable|null
	 */
	private static $language_callback = null;

	/**
	 * Whether the hosts are being read.
	 *
	 * @var bool
	 */
	private static $reading = false;

	/**
	 * Attaches the answers.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'option_active_plugins', array( __CLASS__, 'filter_active_plugins' ) );
		add_filter( 'pre_option_polylang', array( __CLASS__, 'filter_polylang_option' ) );
		add_filter( 'wpml_setting', array( __CLASS__, 'filter_wpml_setting' ), 10, 2 );
		add_filter( 'wpml_current_language', array( __CLASS__, 'filter_wpml_language' ) );
	}

	/**
	 * Names the current language for widget files.
	 *
	 * @param callable $callback Returns the language slug.
	 * @return void
	 */
	public static function set_language_callback( $callback ) {
		self::$language_callback = $callback;
	}

	/**
	 * Forgets the hosts once settings or languages change.
	 *
	 * @return void
	 */
	public static function forget() {
		self::$hosts = null;
	}

	/**
	 * Reports a host-keyed plugin as active to WP Fastest Cache's own check.
	 *
	 * @param mixed $plugins Active plugins.
	 * @return mixed
	 */
	public static function filter_active_plugins( $plugins ) {
		if ( ! is_array( $plugins ) || ! class_exists( self::WPFC_CLASS, false ) ) {
			return $plugins;
		}

		$question = self::get_question();

		if ( self::HOST_PLUGIN === $question['plugin'] && self::is_language_host() ) {
			$plugins[] = self::HOST_PLUGIN;
		} elseif ( self::WIDGET_PLUGIN === $question['plugin'] && $question['widget'] && null !== self::$language_callback ) {
			$plugins[] = self::WIDGET_PLUGIN;
		}

		return $plugins;
	}

	/**
	 * Reports routing by host to WP Fastest Cache.
	 *
	 * @param mixed $value Short-circuit value.
	 * @return mixed
	 */
	public static function filter_polylang_option( $value ) {
		if ( ! class_exists( self::WPFC_CLASS, false ) || ! self::get_question()['path'] || ! self::is_language_host() ) {
			return $value;
		}

		return array(
			'force_lang' => 3,
			'domains'    => array( 'https://' . self::get_request_host() ),
		);
	}

	/**
	 * Reports directory routing for widget files.
	 *
	 * @param mixed $value Setting value.
	 * @param mixed $key   Setting name.
	 * @return mixed
	 */
	public static function filter_wpml_setting( $value, $key = '' ) {
		return 'language_negotiation_type' === $key && null !== self::$language_callback && self::get_question()['widget'] ? 1 : $value;
	}

	/**
	 * Names the language a widget file belongs to.
	 *
	 * @param mixed $value Current language.
	 * @return mixed
	 */
	public static function filter_wpml_language( $value ) {
		if ( null === self::$language_callback || ! self::get_question()['widget'] ) {
			return $value;
		}

		return call_user_func( self::$language_callback );
	}

	/**
	 * Reports whether the request host is a language's own.
	 *
	 * @return bool
	 */
	private static function is_language_host() {
		$host = self::get_request_host();

		return '' !== $host && in_array( self::comparable( $host ), self::get_hosts(), true );
	}

	/**
	 * Returns the request host, when it is safe to name a folder after.
	 *
	 * @return string
	 */
	private static function get_request_host() {
		$host = isset( $_SERVER['HTTP_HOST'] ) && is_string( $_SERVER['HTTP_HOST'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) )
			: '';

		return 1 === preg_match( '/^[a-z0-9-]+(?:\.[a-z0-9-]+)*(?::\d+)?$/iD', $host ) ? strtolower( $host ) : '';
	}

	/**
	 * Reduces a host to the form hosts are compared in.
	 *
	 * @param string $host Host name.
	 * @return string
	 */
	private static function comparable( $host ) {
		return (string) preg_replace( array( '/:\d+$/', '/^www\./' ), '', strtolower( $host ) );
	}

	/**
	 * Returns the language hosts other than the site's own.
	 *
	 * @return array<int, string>
	 */
	private static function get_hosts() {
		// WP Fastest Cache already keeps a folder per host on a network.
		if ( self::$reading || is_multisite() ) {
			return array();
		}

		if ( null !== self::$hosts ) {
			return self::$hosts;
		}

		self::$reading = true;

		$resolver = new LanguageHostResolver( new PluginSettings() );
		$hosts    = array();

		if ( $resolver->uses_host_routing() ) {
			foreach ( ( new OptionsLanguageRepository() )->all() as $language ) {
				$hosts[] = self::comparable( $resolver->get_host( $language ) );
			}

			$hosts = array_values( array_diff( array_unique( $hosts ), array( '', $resolver->get_site_host() ) ) );
		}

		self::$hosts   = $hosts;
		self::$reading = false;

		return $hosts;
	}

	/**
	 * Describes what WP Fastest Cache is asking, if it is the one asking.
	 *
	 * @return array{plugin: string, path: bool, widget: bool}
	 */
	private static function get_question() {
		$question = array(
			'plugin' => '',
			'path'   => false,
			'widget' => false,
		);

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_debug_backtrace, WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- No hook carries the caller; inspected in memory and never output.
		foreach ( debug_backtrace( 0, 12 ) as $frame ) {
			if ( ! isset( $frame['class'] ) || self::WPFC_CLASS !== $frame['class'] ) {
				continue;
			}

			$argument = isset( $frame['args'][0] ) && is_string( $frame['args'][0] ) ? $frame['args'][0] : '';

			if ( 'isPluginActive' === $frame['function'] ) {
				$question['plugin'] = $argument;
				continue;
			}

			$question['path']   = in_array( $frame['function'], array( 'getWpContentDir', 'set_content_url' ), true );
			$question['widget'] = 'getWpContentDir' === $frame['function'] && 0 === strpos( $argument, '/cache/wpfc-widget-cache/' );
			break;
		}

		// Its settings page asks the same, and writes the .htaccess rules from it.
		if ( ! $question['path'] ) {
			$question['plugin'] = '';
		}

		return $question;
	}
}
