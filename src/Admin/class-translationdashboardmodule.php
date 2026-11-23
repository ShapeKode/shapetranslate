<?php
/**
 * Translation dashboard admin module.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Admin;

use ShapeTranslate\Assets;
use ShapeTranslate\Content\PostTranslationManager;
use ShapeTranslate\Contracts\ModuleInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders the central translation dashboard.
 */
final class TranslationDashboardModule implements ModuleInterface {

	/**
	 * Dashboard query service.
	 *
	 * @var TranslationDashboardQuery
	 */
	private $dashboard_query;

	/**
	 * Translation manager.
	 *
	 * @var PostTranslationManager
	 */
	private $translation_manager;

	/**
	 * Registered admin screen hook suffix.
	 *
	 * @var string
	 */
	private $hook_suffix = '';

	/**
	 * Constructor.
	 *
	 * @param TranslationDashboardQuery $dashboard_query     Dashboard query service.
	 * @param PostTranslationManager    $translation_manager Translation manager.
	 */
	public function __construct(
		TranslationDashboardQuery $dashboard_query,
		PostTranslationManager $translation_manager
	) {
		$this->dashboard_query     = $dashboard_query;
		$this->translation_manager = $translation_manager;
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'set_screen_option_shapetranslate_translations_per_page', array( $this, 'save_per_page' ), 10, 3 );
		add_action( 'wp_ajax_shapetranslate_dashboard_create_translation', array( $this, 'ajax_create_translation' ) );
	}

	/**
	 * Creates a translated draft from the dashboard without leaving it.
	 *
	 * Makes the same checks as the admin-post handler behind the add link, then
	 * answers with the cell that takes the add button's place. The link still
	 * works on its own without scripts.
	 *
	 * @return void
	 */
	public function ajax_create_translation() {
		check_ajax_referer( 'shapetranslate_dashboard_create_translation' );

		$source_post_id = isset( $_POST['source_post_id'] ) && is_scalar( $_POST['source_post_id'] )
			? absint( wp_unslash( $_POST['source_post_id'] ) )
			: 0;
		$language_id    = isset( $_POST['language_id'] ) && is_scalar( $_POST['language_id'] )
			? sanitize_text_field( wp_unslash( $_POST['language_id'] ) )
			: '';
		$actions        = new TranslationActions();
		$post    = get_post( $source_post_id );

		if (
			! current_user_can( AdminModule::capability() )
			|| ! $post instanceof \WP_Post
			|| ! $this->translation_manager->supports_post_type( $post->post_type )
			|| ! $actions->can_create_translation( $post )
		) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to create this translation.', 'shapetranslate' ) ), 403 );
		}

		$result = $this->translation_manager->create_translation( $source_post_id, $language_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}

		$table = new TranslationDashboardListTable( $this->dashboard_query, $this->translation_manager, $actions );

		wp_send_json_success(
			array(
				'cell' => $table->render_language_cell( $source_post_id, $language_id ),
			)
		);
	}

	/**
	 * Registers ShapeTranslate -> Translations and its load callback.
	 *
	 * @return void
	 */
	public function register_menu() {
		$this->hook_suffix = (string) add_submenu_page(
			'shapetranslate',
			esc_html__( 'ShapeTranslate Translations', 'shapetranslate' ),
			esc_html__( 'Translations', 'shapetranslate' ),
			AdminModule::capability(),
			'shapetranslate-translations',
			array( $this, 'render' )
		);

		if ( '' !== $this->hook_suffix ) {
			add_action( 'load-' . $this->hook_suffix, array( $this, 'add_screen_options' ) );
		}
	}

	/**
	 * Adds the standard per-page screen option.
	 *
	 * @return void
	 */
	public function add_screen_options() {
		add_screen_option(
			'per_page',
			array(
				'label'   => __( 'Content per page', 'shapetranslate' ),
				'default' => 20,
				'option'  => 'shapetranslate_translations_per_page',
			)
		);
	}

	/**
	 * Validates the dashboard per-page preference.
	 *
	 * @param mixed  $status Existing screen option value.
	 * @param string $option Screen option name.
	 * @param mixed  $value  Submitted value.
	 * @return mixed
	 */
	public function save_per_page( $status, $option, $value ) {
		if ( 'shapetranslate_translations_per_page' !== $option ) {
			return $status;
		}

		return min( 100, max( 1, absint( $value ) ) );
	}

	/**
	 * Loads dashboard styles only on this screen.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( '' === $this->hook_suffix || $this->hook_suffix !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'shapetranslate-admin',
			SHAPETRANSLATE_URL . 'assets/css/admin.css',
			array(),
			Assets::version( 'assets/css/admin.css' )
		);

		wp_enqueue_script(
			'shapetranslate-admin',
			SHAPETRANSLATE_URL . 'assets/js/admin.js',
			array(),
			Assets::version( 'assets/js/admin.js' ),
			true
		);
	}

	/**
	 * Renders the translations list table.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( AdminModule::capability() ) ) {
			wp_die(
				esc_html__( 'You are not allowed to access this page.', 'shapetranslate' ),
				'',
				array( 'response' => 403 )
			);
		}

		printf(
			'<div class="wrap shapetranslate-translation-dashboard" data-create-nonce="%1$s" data-create-error="%2$s">',
			esc_attr( wp_create_nonce( 'shapetranslate_dashboard_create_translation' ) ),
			esc_attr__( 'The translation could not be created. Please try again.', 'shapetranslate' )
		);
		echo '<h1>' . esc_html__( 'Translations', 'shapetranslate' ) . '</h1>';

		if ( ! $this->dashboard_query->is_available() ) {
			echo '<div class="shapetranslate-notice notice notice-warning inline"><p>';
			esc_html_e( 'The active translation storage does not provide dashboard reporting.', 'shapetranslate' );
			echo '</p></div></div>';
			return;
		}

		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}

		$table = new TranslationDashboardListTable(
			$this->dashboard_query,
			$this->translation_manager,
			new TranslationActions()
		);
		$table->prepare_items();

		/**
		 * Fires before the translation dashboard form.
		 *
		 * @param TranslationDashboardListTable $table Prepared list table.
		 */
		do_action( 'shapetranslate_translation_dashboard_before_table', $table );

		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="shapetranslate-translations" />';
		$table->search_box( __( 'Search content', 'shapetranslate' ), 'shapetranslate-translations' );
		$table->display();
		echo '</form>';

		/**
		 * Fires after the translation dashboard form.
		 *
		 * @param TranslationDashboardListTable $table Prepared list table.
		 */
		do_action( 'shapetranslate_translation_dashboard_after_table', $table );
		echo '</div>';
	}
}
