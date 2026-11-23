<?php
/**
 * ShapeTranslate setup wizard page.
 *
 * @package ShapeTranslate
 */

namespace ShapeTranslate\Admin;

use ShapeTranslate\Language\FlagRegistry;
use ShapeTranslate\Language\LanguageCatalog;
use ShapeTranslate\Language\LanguageManager;
use ShapeTranslate\Routing\LanguageHostResolver;
use ShapeTranslate\Routing\LanguageUrlManager;
use ShapeTranslate\Settings\PluginSettings;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the five-step setup workflow.
 */
final class SetupWizardPage {

	/**
	 * Language manager.
	 *
	 * @var LanguageManager
	 */
	private $language_manager;

	/**
	 * Language catalog.
	 *
	 * @var LanguageCatalog
	 */
	private $catalog;

	/**
	 * Central plugin settings.
	 *
	 * @var PluginSettings
	 */
	private $settings;

	/**
	 * Language flag registry.
	 *
	 * @var FlagRegistry
	 */
	private $flags;

	/**
	 * Constructor.
	 *
	 * @param LanguageManager $language_manager Language manager.
	 * @param LanguageCatalog $catalog          Language catalog.
	 * @param PluginSettings  $settings         Central plugin settings.
	 */
	public function __construct( LanguageManager $language_manager, LanguageCatalog $catalog, PluginSettings $settings ) {
		$this->language_manager = $language_manager;
		$this->catalog          = $catalog;
		$this->settings         = $settings;
		$this->flags            = new FlagRegistry();
	}

	/** Renders the current wizard step. */
	public function render() {
		if ( ! current_user_can( AdminModule::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to set up ShapeTranslate.', 'shapetranslate' ), '', array( 'response' => 403 ) );
		}

		$step = $this->current_step();
		?>
		<div class="wrap shapetranslate-admin shapetranslate-setup-wizard">
			<h1><?php esc_html_e( 'Set Up ShapeTranslate', 'shapetranslate' ); ?></h1>
			<?php $this->render_notice(); ?>
			<?php $this->render_progress( $step ); ?>
			<div class="shapetranslate-wizard-content">
				<?php $this->render_step( $step ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders one wizard step.
	 *
	 * @param int $step Current step.
	 */
	private function render_step( $step ) {
		$method = 'render_step_' . $step;
		$this->{$method}();
	}

	/** Selects the site default language. */
	private function render_step_1() {
		$languages = $this->language_manager->get_languages();
		$catalog   = $this->catalog->get_languages();
		?>
		<h2><?php esc_html_e( 'Site Language', 'shapetranslate' ); ?></h2>
		<p><?php esc_html_e( 'Choose the language used by your existing content.', 'shapetranslate' ); ?></p>
		<?php $this->form_start( 1 ); ?>
		<table class="form-table" role="presentation"><tbody><tr>
			<th scope="row"><label for="shapetranslate-setup-language"><?php esc_html_e( 'Default language', 'shapetranslate' ); ?></label></th>
			<td><div class="shapetranslate-flag-select" data-shapetranslate-flag-select data-search-label="<?php esc_attr_e( 'Search languages', 'shapetranslate' ); ?>" data-empty-text="<?php esc_attr_e( 'No languages found.', 'shapetranslate' ); ?>"><select id="shapetranslate-setup-language" name="<?php echo empty( $languages ) ? 'locale' : 'language_id'; ?>" class="regular-text">
			<?php if ( empty( $languages ) ) : ?>
				<?php
				foreach ( $catalog as $locale => $language ) :
					?>
					<option value="<?php echo esc_attr( $locale ); ?>" data-flag="<?php echo esc_url( $this->flags->get_flag_url( $language ) ); ?>" <?php selected( get_locale(), $locale ); ?>><?php echo esc_html( $language['name'] . ' - ' . $language['native_name'] ); ?></option><?php endforeach; ?>
			<?php else : ?>
				<?php
				foreach ( $languages as $language ) :
					?>
					<option value="<?php echo esc_attr( $language['id'] ); ?>" data-flag="<?php echo esc_url( $this->flags->get_flag_url( $language ) ); ?>" <?php selected( $this->language_manager->get_default_id(), $language['id'] ); ?>><?php echo esc_html( $language['native_name'] . ' (' . $language['locale'] . ')' ); ?></option><?php endforeach; ?>
			<?php endif; ?>
			</select></div></td>
		</tr></tbody></table>
		<?php $this->form_end( __( 'Continue', 'shapetranslate' ) ); ?>
		<?php
	}

	/** Builds the language list and marks the default. */
	private function render_step_2() {
		$languages = $this->language_manager->get_languages();
		$default   = $this->language_manager->get_default_id();
		$catalog   = $this->catalog->get_languages();
		$used      = wp_list_pluck( $languages, 'locale' );
		?>
		<h2><?php esc_html_e( 'Languages', 'shapetranslate' ); ?></h2>
		<p><?php esc_html_e( 'Add every language this site will be translated into, and mark the one your existing content is written in. More can be added later from the Languages screen.', 'shapetranslate' ); ?></p>
		<?php $this->form_start( 2 ); ?>
		<table class="widefat striped shapetranslate-wizard-languages">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Language', 'shapetranslate' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Locale', 'shapetranslate' ); ?></th>
					<th scope="col"><?php esc_html_e( 'URL slug', 'shapetranslate' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Default', 'shapetranslate' ); ?></th>
					<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'shapetranslate' ); ?></span></th>
				</tr>
			</thead>
			<tbody>
			<?php
			foreach ( $languages as $language ) {
				$this->render_language_row( $language, $default );
			}
			?>
			</tbody>
		</table>
		<div
			class="shapetranslate-wizard-add"
			data-shapetranslate-wizard-add
			data-adding-text="<?php esc_attr_e( 'Adding…', 'shapetranslate' ); ?>"
			data-error-text="<?php esc_attr_e( 'ShapeTranslate could not add that language. Please try again.', 'shapetranslate' ); ?>"
			data-choose-text="<?php esc_attr_e( 'Select a language to add.', 'shapetranslate' ); ?>"
			data-remove-error-text="<?php esc_attr_e( 'ShapeTranslate could not remove that language. Please try again.', 'shapetranslate' ); ?>"
			data-remove-title="<?php esc_attr_e( 'Remove language?', 'shapetranslate' ); ?>"
			data-remove-confirm="<?php esc_attr_e( 'Remove', 'shapetranslate' ); ?>"
			data-remove-cancel="<?php esc_attr_e( 'Cancel', 'shapetranslate' ); ?>"
		>
			<label for="shapetranslate-add-language"><?php esc_html_e( 'Add a language', 'shapetranslate' ); ?></label>
			<div class="shapetranslate-flag-select" data-shapetranslate-flag-select data-search-label="<?php esc_attr_e( 'Search languages', 'shapetranslate' ); ?>" data-empty-text="<?php esc_attr_e( 'No languages found.', 'shapetranslate' ); ?>">
				<select id="shapetranslate-add-language" name="add_locale">
					<option value=""><?php esc_html_e( 'Select a language', 'shapetranslate' ); ?></option>
					<?php foreach ( $catalog as $locale => $language ) : ?>
						<?php if ( ! in_array( $locale, $used, true ) ) : ?>
							<option
								value="<?php echo esc_attr( $locale ); ?>"
								data-flag="<?php echo esc_url( $this->flags->get_flag_url( $language ) ); ?>"
								data-native-name="<?php echo esc_attr( $language['native_name'] ); ?>"
								data-url-slug="<?php echo esc_attr( $language['url_slug'] ); ?>"
							><?php echo esc_html( $language['name'] . ' - ' . $language['native_name'] ); ?></option>
						<?php endif; ?>
					<?php endforeach; ?>
				</select>
			</div>
			<button type="submit" class="button" name="wizard_action" value="add"><?php esc_html_e( 'Add language', 'shapetranslate' ); ?></button>
		</div>
		<?php $this->form_end( __( 'Continue', 'shapetranslate' ), 1, 'continue' ); ?>
		<?php
	}

	/**
	 * Prints one row of the wizard's language table.
	 *
	 * Public because adding a language without leaving the page answers with
	 * this same row, so the table looks the same whichever way it was built.
	 *
	 * @param array<string, mixed> $language   Language record.
	 * @param string               $default_id Default language identifier.
	 * @return void
	 */
	public function render_language_row( array $language, $default_id ) {
		$make_default = sprintf(
			/* translators: %s: language name. */
			__( 'Make %s the default language', 'shapetranslate' ),
			$language['native_name']
		);
		$confirm      = sprintf(
			/* translators: %s: language name. */
			__( 'Remove %s? Content already assigned to it keeps its language until the content itself is deleted.', 'shapetranslate' ),
			$language['native_name']
		);
		// The default language stays, so the site keeps the language its
		// untranslated content is written in.
		$is_default = $default_id === $language['id'];
		?>
		<tr>
			<td>
				<span class="shapetranslate-language-code">
					<?php echo $this->flags->get_flag_html( $language ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by FlagRegistry::get_flag_html(). ?>
					<?php echo esc_html( $language['native_name'] ); ?>
				</span>
			</td>
			<td><code><?php echo esc_html( $language['locale'] ); ?></code></td>
			<td><code><?php echo esc_html( $language['url_slug'] ); ?></code></td>
			<td>
				<input
					type="radio"
					name="default_language"
					value="<?php echo esc_attr( $language['id'] ); ?>"
					<?php checked( $default_id, $language['id'] ); ?>
					aria-label="<?php echo esc_attr( $make_default ); ?>"
				/>
			</td>
			<td>
				<?php if ( ! $is_default ) : ?>
					<a
						class="shapetranslate-wizard-remove"
						href="<?php echo esc_url( $this->remove_language_url( $language['id'] ) ); ?>"
						data-shapetranslate-confirm="<?php echo esc_attr( $confirm ); ?>"
					><?php esc_html_e( 'Remove', 'shapetranslate' ); ?></a>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Returns the nonce-protected URL that removes one language from setup.
	 *
	 * Removal is a link rather than another submit button in the language form.
	 * A browser submits the first submit button when Enter is pressed in a field,
	 * and with a Remove button per row that key would delete a language instead of
	 * moving on.
	 *
	 * @param string $language_id Language identifier.
	 * @return string
	 */
	private function remove_language_url( $language_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'   => 'shapetranslate_setup_remove_language',
					'language' => $language_id,
				),
				admin_url( 'admin-post.php' )
			),
			'shapetranslate_setup_remove_language_' . $language_id
		);
	}

	/** Chooses how a language appears in public URLs. */
	private function render_step_3() {
		$url       = $this->settings->get_section( 'url' );
		$mode      = isset( $url['mode'] ) ? (string) $url['mode'] : LanguageHostResolver::MODE_DIRECTORY;
		$languages = $this->language_manager->get_languages();
		$hosts     = new LanguageHostResolver( $this->settings );
		$base      = $hosts->get_base_host();
		$sample    = empty( $languages ) ? 'en' : $languages[0]['url_slug'];
		$site      = untrailingslashit( LanguageHostResolver::site_url() );
		$scheme    = 0 === strpos( $site, 'https://' ) ? 'https://' : 'http://';
		?>
		<h2><?php esc_html_e( 'Language URLs', 'shapetranslate' ); ?></h2>
		<div class="shapetranslate-notice notice notice-warning inline"><p><?php esc_html_e( 'This choice sets public URLs and canonical links. Changing it later may require link and cache updates.', 'shapetranslate' ); ?></p></div>
		<?php $this->form_start( 3 ); ?>
		<table class="form-table" role="presentation"><tbody>
			<tr>
				<th scope="row"><?php esc_html_e( 'URL format', 'shapetranslate' ); ?></th>
				<td>
					<fieldset class="shapetranslate-option-list shapetranslate-option-list--examples" data-shapetranslate-url-mode>
						<label>
							<input type="radio" name="url_mode" value="directory" <?php checked( $mode, LanguageHostResolver::MODE_DIRECTORY ); ?> />
							<?php esc_html_e( 'The language is set from the directory name', 'shapetranslate' ); ?>
							<code><?php echo esc_html( $site . '/' . $sample . '/my-post/' ); ?></code>
						</label>
						<label>
							<input type="radio" name="url_mode" value="subdomain" <?php checked( $mode, LanguageHostResolver::MODE_SUBDOMAIN ); ?> />
							<?php esc_html_e( 'The language is set from a subdomain', 'shapetranslate' ); ?>
							<code><?php echo esc_html( $scheme . $sample . '.' . $base . '/my-post/' ); ?></code>
						</label>
						<label>
							<input type="radio" name="url_mode" value="domain" <?php checked( $mode, LanguageHostResolver::MODE_DOMAIN ); ?> />
							<?php esc_html_e( 'The language is set from a separate domain', 'shapetranslate' ); ?>
							<code><?php echo esc_html( $scheme . 'example.fr/my-post/' ); ?></code>
						</label>
						<label>
							<input type="radio" name="url_mode" value="query" <?php checked( $mode, LanguageHostResolver::MODE_QUERY ); ?> />
							<?php esc_html_e( 'The language is set from a query argument', 'shapetranslate' ); ?>
							<code><?php echo esc_html( $site . '/my-post/?' . LanguageUrlManager::PUBLIC_QUERY_VAR . '=' . $sample ); ?></code>
						</label>
					</fieldset>
					<p class="description"><?php esc_html_e( 'Subdomains and separate domains must already point at this WordPress installation, each with its own certificate. The query argument is the only format that works on a site without pretty permalinks.', 'shapetranslate' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Default language', 'shapetranslate' ); ?></th>
				<td><fieldset class="shapetranslate-option-list shapetranslate-option-list--examples">
					<label>
						<input type="radio" name="prefix_default" value="0" <?php checked( empty( $url['prefix_default'] ) ); ?> />
						<?php esc_html_e( 'Hide the language for the default language', 'shapetranslate' ); ?>
						<code><?php echo esc_html( $site . '/my-post/' ); ?></code>
					</label>
					<label>
						<input type="radio" name="prefix_default" value="1" <?php checked( ! empty( $url['prefix_default'] ) ); ?> />
						<?php esc_html_e( 'Show the language for every language', 'shapetranslate' ); ?>
						<code><?php echo esc_html( $site . '/' . $sample . '/my-post/' ); ?></code>
					</label>
				</fieldset></td>
			</tr>
			<tr class="shapetranslate-domain-panel" data-shapetranslate-mode-panel="domain" <?php echo LanguageHostResolver::MODE_DOMAIN === $mode ? '' : 'hidden'; ?>>
				<th scope="row"><?php esc_html_e( 'Domains', 'shapetranslate' ); ?></th>
				<td>
					<fieldset class="shapetranslate-option-list">
					<?php foreach ( $languages as $language ) : ?>
						<label>
							<span class="shapetranslate-language-code">
								<?php echo $this->flags->get_flag_html( $language ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by FlagRegistry::get_flag_html(). ?>
								<?php echo esc_html( $language['native_name'] ); ?>
							</span>
							<input
								type="text"
								class="regular-text"
								name="domain[<?php echo esc_attr( $language['id'] ); ?>]"
								value="<?php echo esc_attr( isset( $language['domain'] ) ? (string) $language['domain'] : '' ); ?>"
								placeholder="<?php echo esc_attr( 'https://example.' . $language['url_slug'] ); ?>"
							/>
						</label>
					<?php endforeach; ?>
					</fieldset>
					<p class="description"><?php esc_html_e( 'A language left empty is served from the site domain. Domains are saved whichever format is selected, so they can be filled in before the switch.', 'shapetranslate' ); ?></p>
				</td>
			</tr>
		</tbody></table>
		<?php $this->form_end( __( 'Continue', 'shapetranslate' ), 2 ); ?>
		<?php
	}

	/** Configures and optionally inserts the switcher. */
	private function render_step_4() {
		$switcher = $this->settings->get_section( 'switcher' );
		$menus    = current_user_can( 'edit_theme_options' ) ? wp_get_nav_menus() : array();
		?>
		<h2><?php esc_html_e( 'Language Switcher', 'shapetranslate' ); ?></h2>
		<?php $this->form_start( 4 ); ?>
		<table class="form-table" role="presentation"><tbody>
			<tr><th scope="row"><label for="shapetranslate-setup-display"><?php esc_html_e( 'Label', 'shapetranslate' ); ?></label></th><td><select id="shapetranslate-setup-display" name="display"><option value="native_name" <?php selected( $switcher['display'], 'native_name' ); ?>><?php esc_html_e( 'Native name', 'shapetranslate' ); ?></option><option value="name" <?php selected( $switcher['display'], 'name' ); ?>><?php esc_html_e( 'Language name', 'shapetranslate' ); ?></option><option value="language_code" <?php selected( $switcher['display'], 'language_code' ); ?>><?php esc_html_e( 'Language code', 'shapetranslate' ); ?></option><option value="flag" <?php selected( $switcher['display'], 'flag' ); ?>><?php esc_html_e( 'Flag only', 'shapetranslate' ); ?></option></select></td></tr>
			<tr><th scope="row"><label for="shapetranslate-setup-layout"><?php esc_html_e( 'Layout', 'shapetranslate' ); ?></label></th><td><select id="shapetranslate-setup-layout" name="layout"><option value="horizontal" <?php selected( $switcher['layout'], 'horizontal' ); ?>><?php esc_html_e( 'Horizontal list', 'shapetranslate' ); ?></option><option value="vertical" <?php selected( $switcher['layout'], 'vertical' ); ?>><?php esc_html_e( 'Vertical list', 'shapetranslate' ); ?></option><option value="dropdown" <?php selected( $switcher['layout'], 'dropdown' ); ?>><?php esc_html_e( 'Dropdown', 'shapetranslate' ); ?></option></select></td></tr>
			<tr><th scope="row"><label for="shapetranslate-setup-menu"><?php esc_html_e( 'Add to menu', 'shapetranslate' ); ?></label></th><td><select id="shapetranslate-setup-menu" name="menu_id"><option value="0"><?php esc_html_e( 'Do not add to a menu', 'shapetranslate' ); ?></option>
			<?php
			foreach ( $menus as $menu ) :
				?>
				<option value="<?php echo esc_attr( $menu->term_id ); ?>"><?php echo esc_html( $menu->name ); ?></option><?php endforeach; ?></select><p class="description"><?php esc_html_e( 'The switcher can also be added later with the block, shortcode, or Appearance > Menus.', 'shapetranslate' ); ?></p></td></tr>
		</tbody></table>
		<?php $this->form_end( __( 'Continue', 'shapetranslate' ), 3 ); ?>
		<?php
	}

	/** Displays the completion summary and the next steps. */
	private function render_step_5() {
		$languages = $this->language_manager->get_languages( true );
		$names     = array();

		foreach ( $languages as $language ) {
			$names[] = isset( $language['native_name'] ) && '' !== $language['native_name'] ? $language['native_name'] : $language['name'];
		}
		?>
		<h2><?php esc_html_e( 'You’re ready to translate', 'shapetranslate' ); ?></h2>
		<p class="shapetranslate-wizard-summary">
		<?php
		echo esc_html(
			sprintf(
				/* translators: 1: number of enabled languages, 2: comma-separated language names. */
				_n( '%1$d language is enabled: %2$s.', '%1$d languages are enabled: %2$s.', count( $languages ), 'shapetranslate' ),
				count( $languages ),
				implode( ', ', $names )
			)
		);
		?>
		</p>

		<ul class="shapetranslate-wizard-next">
			<?php foreach ( $this->next_step_cards() as $card ) : ?>
				<li class="<?php echo empty( $card['highlight'] ) ? '' : 'is-pro'; ?>">
					<span class="dashicons <?php echo esc_attr( $card['icon'] ); ?>" aria-hidden="true"></span>
					<span class="shapetranslate-wizard-next__text">
						<strong><?php echo esc_html( $card['title'] ); ?></strong>
						<?php echo esc_html( $card['text'] ); ?>
					</span>
					<a href="<?php echo esc_url( $card['url'] ); ?>"<?php echo empty( $card['external'] ) ? '' : ' target="_blank" rel="noopener noreferrer"'; ?>>
						<?php echo esc_html( $card['label'] ); ?>
						<?php if ( ! empty( $card['external'] ) ) : ?>
							<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'shapetranslate' ); ?></span>
						<?php endif; ?>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>

		<p class="description">
			<?php esc_html_e( 'Add the language switcher anywhere with', 'shapetranslate' ); ?>
			<code>[shapetranslate_switcher]</code>
		</p>
		<?php $this->form_start( 5 ); ?>
		<?php $this->form_end( __( 'Finish Setup', 'shapetranslate' ), 4 ); ?>
		<?php
	}

	/**
	 * Returns the next-step cards shown on the final wizard step.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function next_step_cards() {
		/*
		 * Classic themes assign a menu per language on Manage Locations; block
		 * themes build menus as Navigation blocks in the Site Editor.
		 */
		$menu_url = current_theme_supports( 'menus' ) || ! wp_is_block_theme()
			? admin_url( 'nav-menus.php?action=locations' )
			: admin_url( 'site-editor.php?p=%2Fnavigation' );

		$cards = array(
			array(
				'icon'  => 'dashicons-admin-page',
				'title' => __( 'Translate your pages', 'shapetranslate' ),
				'text'  => __( 'Add translations from the language column.', 'shapetranslate' ),
				'url'   => admin_url( 'edit.php?post_type=page' ),
				'label' => __( 'View Pages', 'shapetranslate' ),
			),
			array(
				'icon'  => 'dashicons-menu',
				'title' => __( 'Create menu translations', 'shapetranslate' ),
				'text'  => __( 'Assign a menu to each language’s location.', 'shapetranslate' ),
				'url'   => $menu_url,
				'label' => __( 'Translate Menus', 'shapetranslate' ),
			),
			array(
				'icon'     => 'dashicons-book',
				'title'    => __( 'Read the documentation', 'shapetranslate' ),
				'text'     => __( 'Step-by-step guides for every feature.', 'shapetranslate' ),
				'url'      => OverviewModule::DOCS_URL,
				'label'    => __( 'Documentation', 'shapetranslate' ),
				'external' => true,
			),
			array(
				'icon'      => 'dashicons-star-filled',
				'title'     => __( 'Upgrade to Pro', 'shapetranslate' ),
				'text'      => __( 'AI and DeepL translation, WooCommerce, and team workflow.', 'shapetranslate' ),
				'url'       => OverviewModule::pro_url( 'setup-wizard' ),
				'label'     => __( 'Upgrade to Pro', 'shapetranslate' ),
				'external'  => true,
				'highlight' => true,
			),
		);

		/**
		 * Filters the next-step cards on the final setup wizard step.
		 *
		 * @param array<int, array<string, mixed>> $cards Cards with icon, title, text, url and label.
		 */
		$filtered = apply_filters( 'shapetranslate_setup_next_steps', $cards );

		return is_array( $filtered ) ? $filtered : $cards;
	}

	/**
	 * Opens one wizard form with its nonce.
	 *
	 * @param int $step Step.
	 */
	private function form_start( $step ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="shapetranslate_setup_step" />
			<input type="hidden" name="step" value="<?php echo esc_attr( $step ); ?>" />
			<?php wp_nonce_field( 'shapetranslate_setup_step_' . $step ); ?>
		<?php
	}

	/**
	 * Closes one wizard form with navigation actions.
	 *
	 * @param string $label     Button label.
	 * @param int    $back_step Back step.
	 * @param string $action    Optional wizard action carried by the submit button.
	 */
	private function form_end( $label, $back_step = 0, $action = '' ) {
		?>
		<p class="submit shapetranslate-wizard-actions">
			<?php
			if ( 0 < $back_step ) :
				?>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=shapetranslate-setup&step=' . $back_step ) ); ?>"><?php esc_html_e( 'Back', 'shapetranslate' ); ?></a><?php endif; ?>
			<button type="submit" class="button button-primary" <?php echo '' === $action ? '' : 'name="wizard_action" value="' . esc_attr( $action ) . '"'; ?>><?php echo esc_html( $label ); ?></button>
		</p></form>
		<?php
	}

	/**
	 * Renders the setup progress indicator.
	 *
	 * @param int $current Current step.
	 */
	private function render_progress( $current ) {
		$labels = array( __( 'Site Language', 'shapetranslate' ), __( 'Languages', 'shapetranslate' ), __( 'URL Format', 'shapetranslate' ), __( 'Switcher', 'shapetranslate' ), __( 'Finish', 'shapetranslate' ) );
		?>
		<ol class="shapetranslate-wizard-progress">
		<?php
		foreach ( $labels as $index => $label ) :
			$step  = $index + 1;
			$class = $step === $current ? 'is-current' : ( $step < $current ? 'is-complete' : '' );
			?>
			<li class="<?php echo esc_attr( $class ); ?>">
				<?php if ( $step === $current ) : ?>
					<span class="shapetranslate-wizard-step" aria-current="step"><span class="shapetranslate-wizard-step__number"><?php echo esc_html( (string) $step ); ?></span><?php echo esc_html( $label ); ?></span>
				<?php else : ?>
					<?php
					/* translators: %s: setup step name. */
					$go_to = sprintf( __( 'Go to: %s', 'shapetranslate' ), $label );
					?>
					<a class="shapetranslate-wizard-step" href="<?php echo esc_url( admin_url( 'admin.php?page=shapetranslate-setup&step=' . $step ) ); ?>" title="<?php echo esc_attr( $go_to ); ?>"><span class="shapetranslate-wizard-step__number"><?php echo esc_html( (string) $step ); ?></span><?php echo esc_html( $label ); ?></a>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
		</ol>
		<p class="shapetranslate-wizard-progress-hint">
			<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
			<?php esc_html_e( 'Click any step to jump to it. Changes on this step are saved only when you press the button below.', 'shapetranslate' ); ?>
		</p>
		<?php
	}

	/**
	 * Returns the requested or resumable setup step.
	 *
	 * @return int
	 */
	private function current_step() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only wizard navigation.
		$step = isset( $_GET['step'] ) && is_scalar( $_GET['step'] ) ? absint( wp_unslash( $_GET['step'] ) ) : $this->settings->get_setup_step();

		return min( 5, max( 1, $step ) );
	}

	/** Renders a wizard notice. */
	private function render_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only allowlisted notice.
		$notice = isset( $_GET['shapetranslate_notice'] ) ? sanitize_key( wp_unslash( $_GET['shapetranslate_notice'] ) ) : '';

		if ( 'setup_error' === $notice ) {
			$key     = 'shapetranslate_setup_error_' . get_current_user_id();
			$message = get_transient( $key );
			delete_transient( $key );
			printf( '<div class="shapetranslate-notice notice notice-error"><p>%s</p></div>', esc_html( is_string( $message ) ? $message : __( 'ShapeTranslate could not save this setup step.', 'shapetranslate' ) ) );
		}
	}
}
