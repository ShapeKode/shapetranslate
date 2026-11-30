<?php
/**
 * Rank Math settings handling.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Integrations\Seo;

use ShapeTranslate\Contracts\ModuleInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Shows Rank Math's settings translated.
 *
 * Rank Math reads its settings once, while plugins load, which is before
 * their translations are attached. They are read again once the request's
 * language is known, or every title template stays in the original language.
 */
final class RankMathModule implements ModuleInterface {

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		if ( ! defined( 'RANK_MATH_VERSION' ) ) {
			return;
		}

		// After REST requests have been answered: a settings form must load the originals.
		add_action( 'parse_request', array( $this, 'reload_settings' ), 100 );
	}

	/**
	 * Makes Rank Math read its settings again, translated this time.
	 *
	 * @return void
	 */
	public function reload_settings() {
		if ( is_admin() || ! function_exists( 'rank_math' ) ) {
			return;
		}

		$settings = rank_math()->settings;

		if ( is_object( $settings ) && is_callable( array( $settings, 'reset' ) ) ) {
			$settings->reset();
		}
	}
}
