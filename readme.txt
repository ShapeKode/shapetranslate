=== ShapeTranslate - Multilingual Website Translation ===
Contributors: shapekode22
Tags: multilingual, language, localization, translation, translate
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create a multilingual WordPress site with easy translations, flexible language URLs, and language switchers.

== Description ==

**ShapeTranslate** helps you **create and manage a multilingual WordPress website** without changing your usual content editing workflow.

Add the languages your website needs, **create translations for posts and pages**, manage translated taxonomies and menus, and organize language-specific content from your WordPress dashboard. Each language can have its own URL structure, helping visitors and search engines access the appropriate version of your content.

When you create a translation, ShapeTranslate **copies the original content into a new draft** in the target language. You can then edit the copied content without starting from an empty editor.

The **built-in setup wizard** helps you configure your languages, choose a URL format, and add a language switcher after activation.

ShapeTranslate supports **classic themes, block themes, Elementor, and several popular header and footer builders.**

👉 [Demo](https://shapekode.com/product/shapetranslate-demo/) | [Try Admin Demo](https://shapekode.com/product/shapetranslate-demo/en/try-demo/) | [Documentation](https://shapetranslate.com/docs/) | [RoadMaps](https://shapetranslate.com/roadmap/) | [Get Pro](https://shapetranslate.com/) | **[Facebook Community](https://www.facebook.com/groups/shapekode)** 👈

**Moving from Polylang or WPML?** The free Migration Tools add-on moves your languages, translations, menus and strings from Polylang or WPML to ShapeTranslate without starting over. WPML migration requires [ShapeTranslate Pro](https://shapetranslate.com/pricing/).
**[Download Polylang & WPML Migration Tool](https://shapetranslate.com/shapetranslate-migration-tools.zip)**

= Overview and features =

https://www.youtube.com/watch?v=2GGPOjlG1jA

= Video tutorial =

Learn how to set up languages, create translations, and add a language switcher:

https://www.youtube.com/watch?v=CZIrnl2VkKQ


= Key features =

* **Unlimited languages:** Add languages from the WordPress language catalog or configure custom languages.
* **Content translation:** Translate posts, pages, public custom post types, categories, tags, and custom taxonomies.
* **Translation management:** Find and manage translations from a central dashboard with search and filters.
* **Language-specific URLs:** Choose directories, subdomains, separate domains, or query parameters.
* **Language switchers:** Add language selection to menus, blocks, widgets, Elementor layouts, or a floating switcher.
* **Translation synchronization:** Choose which supported fields and content properties stay synchronized across translations.
* **String translation:** Translate the site title, tagline, and supported strings registered by themes and plugins.
* **Multilingual SEO:** Generate language-specific URLs, `hreflang` links, and translated entries in WordPress sitemaps.
* **Right-to-left support:** Support RTL languages in the frontend and translation editor.
* **Developer API:** Access language information and post or term translations through ShapeTranslate functions.

= ShapeTranslate Pro =

Saves time on translating your site with some very useful extra features such as:

* **AI translation:** Translate with OpenAI, Anthropic, Google and other providers through WordPress Connectors, or with DeepL.
* **One-click and bulk translation:** Translate from the editor, or many posts at once through a queue with retry and pause.
* **Auto-translate on publish:** Create translations automatically when the original is published.
* **Glossary, translation memory and tone presets** for consistent translations.
* **Translation workflow:** Translating, In review and Approved statuses, assignments, email alerts, and a translator role limited to assigned languages.
* **Outdated translation detection** when the original changes.
* **WooCommerce:** Translate products, categories, attributes and store pages, with shared stock, price and variation sync, emails in the customer's language, and translated endpoint slugs.
* **FluentCart** multilingual store support.
* **Bricks Builder:** Translate Bricks pages, templates, components and query loops, with a Bricks language switcher element and AI translation of Bricks layouts.
* **ACF / Secure Custom Fields:** Translate, copy or sync each field.
* **Same URL slug** for posts or terms across languages, and **translated permalink bases** such as `/de/kategorie/`.
* **Advanced SEO:** Language-aware Yoast, Rank Math, SEOPress and Slim SEO sitemaps, translatable schema, Open Graph locale alternates, and breadcrumbs per language.
* **On-page editing** of titles, headings and paragraphs.
* **WPML migration:** Move languages, translations, menus, language switchers, strings and WooCommerce Multilingual currencies from WPML to ShapeTranslate.
* **MCP Server:** Connect Claude, ChatGPT, Gemini or Cursor and manage languages and translations by chat. Read only by default, with a full activity log.
* **Access to Priority Support for personalized assistance.**

See how the MCP Server translates a WordPress site by chatting with AI:

https://www.youtube.com/watch?v=JCcfVs5fwAc

[Get ShapeTranslate Pro](https://shapetranslate.com/)

= Languages and localization =

* Add as many languages as your website needs.
* Select languages from the WordPress language catalog or create custom languages with their own locale, display name, and text direction.
* Enable, disable, and reorder languages.
* Choose the default language for your website.
* Use more than 100 bundled flags in supported language switchers. Flags are assigned automatically from the language locale.
* Replace a flag by placing your own image (SVG, PNG, WebP, JPG, or GIF) named after the locale, such as `fr_FR.svg`, in `wp-content/uploads/shapetranslate/flags/`.
* Support right-to-left languages, including Arabic and Hebrew.

= Content translation =

* Translate posts, pages, public custom post types, categories, tags, and custom taxonomies.
* Create translations from existing content instead of starting with an empty editor.
* Copy supported source content, taxonomies, public custom fields, featured images, and page templates into a new draft in the target language.
* Link translations together so visitors and administrators can navigate between language versions.
* View available translations and create or edit them from the content editing screen.
* See which translations exist or are missing in a central Translations dashboard with search and filtering options.
* Filter post and term lists by language in the WordPress admin.
* Translate media metadata, including alt text, captions, and descriptions, separately for each language while sharing the original media file.
* Filter comment listings, recent comments, and comment feeds by the current language.
* Keep relevant content in the selected language when choosing parent pages, categories, tags, and linked content in the block editor.

= Translation synchronization =

Choose which supported properties should stay synchronized across translations of a post.

Available synchronization options include:

* Taxonomies, with terms mapped to their corresponding translations.
* Public custom fields.
* Featured images.
* Publication dates, post formats, and sticky status.
* Parent pages, page templates, and page order.
* Comment and ping status.

Synchronization settings let you control which supported data is shared across language versions.

= String translation =

Manage supported website strings from the ShapeTranslate String Translation screen.

* Translate the site title, tagline, and supported WordPress options.
* Scan an active theme or plugin for the texts written in its code, such as button labels and headings, and translate them per language. These translations replace the ones in the theme or plugin language files.
* Discover strings declared by compatible themes and plugins through their `wpml-config.xml` configuration.
* Register custom strings with the `shapetranslate_register_string()` developer function.

The available strings depend on the configuration and integration provided by each theme or plugin.

= Language URLs =

Choose how visitors access each language:

* **Directories:** `example.com/fr/`
* **Subdomains:** `fr.example.com`
* **Separate domains:** Use a different domain for each language.
* **Query parameters:** `example.com/?lang=fr`

Additional options include:

* Hide the language prefix from URLs for the default language.
* Enable optional browser language detection for first-time visitors. This feature is disabled by default.
* Keep search forms within the visitor's current language.

= Menus and navigation =

Create language-specific navigation while using WordPress's existing menu management tools.

* Assign different menus to theme locations for each language from Appearance > Menus.
* Translate Navigation block menus in block themes through the Site Editor.
* Automatically link navigation items to the corresponding translated page when a translation is available.

= Language switchers =

Give visitors several ways to change the language of your website.

Available options include:

* Language Switcher block.
* Language Switcher item in the Navigation block.
* Classic WordPress widget.
* Classic menu item.
* Elementor language switcher widget.
* Floating language switcher positioned in a screen corner.
* Horizontal lists, vertical lists, and dropdown layouts.
* Optional flags and current-language visibility settings.
* Dropdown option to show only the flag of the selected language, while the list keeps its language names.
* Option to hide languages without an available translation.

Theme developers can also display a language switcher using:

`shapetranslate_language_switcher()`

= Multilingual SEO =

ShapeTranslate provides language-specific URLs and multilingual SEO signals to help search engines discover translated content.

* Generate separate URLs for language versions.
* Output `hreflang` links, including `x-default`.
* Set the appropriate HTML `lang` attribute.
* Include translated content in WordPress sitemaps.
* Use the correct canonical URL with Yoast SEO, Rank Math, SEOPress, All in One SEO, Slim SEO, ThinkRank, and The SEO Framework.
* Copy Yoast SEO, Rank Math, SEOPress, All in One SEO, Slim SEO, and ThinkRank fields into new translations, and translate their title and description templates.

SEO behavior may depend on the active URL configuration, available translations, and other plugins installed on the website.

= Theme and page builder compatibility =

ShapeTranslate supports classic WordPress themes and block themes.

**Block themes**

* Translate block theme templates and template parts through the Site Editor.
* Manage language-specific headers, footers, and other supported template content.

**Elementor**

* Translate Elementor pages.
* Support Elementor Pro Theme Builder templates and popups.
* Use the Elementor language switcher widget.

**Brizy**

* Translate Brizy pages, global blocks, popups and templates, each with its own design per language.
* Add a language switcher in the Brizy editor with its Translation element.

**Some of the WordPress themes ShapeTranslate supports**

ShapeTranslate works with any theme, including:

* Astra
* Kadence
* Blocksy
* OceanWP
* Neve
* Hestia
* GeneratePress
* And many more

**Header and footer builders**

Compatibility includes supported header and footer builders from:

* Elementor Header & Footer Builder
* Essential Addons
* ElementsKit
* Element Pack
* Happy Addons

**WooCommerce integration**

(**Supported in ShapeTranslate Pro.**) Translate products, categories, attributes and store pages, with shared stock, price and variation sync, emails in the customer's language, and translated endpoint slugs.

https://www.youtube.com/watch?v=7Wan_xbaFlw

**FluentCart integration**

(**Supported in ShapeTranslate Pro.**) Translate FluentCart products and store pages, with carts, orders and emails in the customer's language.

**Bricks Builder integration**

(**Supported in ShapeTranslate Pro.**) Translate Bricks pages, templates and components, with templates shown in the visitor's language, query loops and filters mapped to each language, and a Bricks language switcher element.

https://www.youtube.com/watch?v=FtNVGX4bReU&t=10s

Compatibility applies to the supported integrations and workflows provided by ShapeTranslate; it does not imply that every third-party widget or dynamic feature can be translated.

= Performance and developer tools =

* Use WordPress core functionality for content and translation management.
* Avoid additional page-output parsing for multilingual page rendering.
* Support full-page caching by serving languages through their configured URLs.
* Set the language cookie in the browser on cached pages.
* LiteSpeed Cache: purge translations together and cache ESI blocks per language.
* WP Fastest Cache: purge translations together and keep a separate cache per language domain.
* Export and import ShapeTranslate settings as JSON to transfer configuration between websites.
* Access language and translation information through the developer API.

Available developer functions include:

* `shapetranslate_get_post()`
* `shapetranslate_get_post_translations()`
* `shapetranslate_current_language()`
* `shapetranslate_is_language()`

= What ShapeTranslate does not include =

ShapeTranslate focuses on manually creating and managing translations. The following features are not included:

* Automatic or machine translation.
* WooCommerce-specific multilingual handling.
* General translation of arbitrary custom-field values.
* Translation of URL slugs.
* Translatable schema, Open Graph locale alternates, and breadcrumbs and home links per language for SEO plugins.
* Language-aware sitemaps of Yoast SEO, Rank Math, SEOPress, and Slim SEO.
* Translation of Elementor widget settings.
* Translation of dynamic tag values.
* Form translation.
* Specialized translation integrations for unsupported third-party add-ons.

Review the supported features and integrations before choosing ShapeTranslate for a website that relies on these workflows.

= Privacy Policy =

ShapeTranslate uses [Appsero](https://appsero.com) SDK to collect some telemetry data upon user's confirmation. This helps us to troubleshoot problems faster & make product improvements.

Appsero SDK **does not gather any data by default.** The SDK only starts gathering basic telemetry data **when a user allows it via the admin notice**. We collect the data to ensure a great user experience for all our users.

Integrating Appsero SDK **DOES NOT IMMEDIATELY** start gathering data, **without confirmation from users in any case.**

Learn more about how [Appsero collects and uses this data](https://appsero.com/privacy-policy/).

= ✨ Our Other Plugins =

👉 **[ShapeBlock](https://wordpress.org/plugins/shapeblock/)** – Build pages in the block editor with Gutenberg blocks and a Header & Footer Builder.

👉 **[ShapeOptions](https://wordpress.org/plugins/shapeoptions/)** – Add extra options to WooCommerce products, such as text, selects, dates, colors and file uploads.

== Installation ==

1. Make sure your website runs WordPress 6.4 or later and PHP 7.4 or later.
2. If you are switching from another multilingual plugin, deactivate it before activating ShapeTranslate.
3. Install ShapeTranslate through Plugins > Add New, or upload the `shapetranslate` folder to `/wp-content/plugins/`.
4. Activate ShapeTranslate from the Plugins screen.
5. Follow the setup wizard to add languages, select a URL format, and configure a language switcher.

== Frequently Asked Questions ==

= Does ShapeTranslate translate content automatically? =

No. ShapeTranslate uses a manual translation workflow. Creating a translation copies the supported source content into a new draft in the target language. You can then edit and translate that content yourself.

= How many languages can I add? =

ShapeTranslate supports unlimited languages. You can add languages from the WordPress language catalog or configure custom languages.

= Can I translate custom post types and taxonomies? =

Yes. ShapeTranslate supports public custom post types and custom taxonomies, in addition to standard posts, pages, categories, and tags.

= How do I configure language URLs? =

Choose your preferred URL format in the ShapeTranslate settings. Supported formats include directories, subdomains, separate domains, and query parameters. You can also hide the language prefix for the default language.

= Does ShapeTranslate detect a visitor's browser language? =

Optional browser language detection is available and disabled by default. You can enable it in the plugin settings if your website needs this behavior.

= How do I translate menus? =

For classic themes, create a menu for each language and assign it to the appropriate theme location under Appearance > Menus. For block themes, manage translated Navigation block menus through the Site Editor.

= How do I translate the site title and tagline? =

Open ShapeTranslate > String Translation, select a language, and enter the corresponding translations. Additional strings may be available when compatible themes or plugins declare them through `wpml-config.xml`.

= Can I synchronize selected data across translations? =

Yes. Use the synchronization settings to choose which supported properties remain synchronized, including taxonomies, public custom fields, featured images, publication dates, and page hierarchy settings.

= Does ShapeTranslate support RTL languages? =

Yes. ShapeTranslate supports right-to-left languages on the frontend and provides right-to-left text direction when editing translations in the admin.

= Does ShapeTranslate work with Elementor? =

ShapeTranslate supports Elementor pages, Elementor Pro Theme Builder templates and popups, and its language switcher widget. Compatibility with individual third-party widgets and dynamic features depends on the available integration.

= Is ShapeTranslate compatible with SEO plugins? =

ShapeTranslate works with Yoast SEO, Rank Math, SEOPress, and Slim SEO. It sets the canonical URL of each language and copies their SEO fields into new translations. It also provides language-specific URLs, `hreflang` links, the appropriate HTML language attribute, and translated entries in WordPress sitemaps. Language-aware sitemaps of these SEO plugins, translatable schema, Open Graph locale alternates, and breadcrumbs and home links per language are available in ShapeTranslate Pro.

= Does ShapeTranslate work with caching plugins? =

ShapeTranslate is designed to work with full-page caching by serving each language through its configured URL. On cached pages, the language cookie is set in the browser. Actual behavior may depend on the cache configuration and other plugins.

= Can I transfer my settings to another website? =

Yes. Open the Advanced settings tab to export your ShapeTranslate configuration as a JSON file. You can import the file on another website.

= Where can I see a demo? =

Visit the [ShapeTranslate product page](https://shapetranslate.com/) to explore the demo and product details.

== Changelog ==

= 1.1.6 =
* New: Brizy page builder integration.
* New: Language switcher and menus per language in Brizy.
* Improved: Floating switcher position on RTL pages.

= 1.1.5 =
* Improved: Default term and menu location settings are now shown per language in an easier, mobile-friendly layout.

= 1.1.4 =
* Improved: Fewer database queries per page.
* Improved: Fewer object cache requests with Redis or Memcached.
* New: Language-prefixed REST API URLs, such as `/fr/wp-json/`.
* New: Translatable Links Manager date format.
* Fix: Missing child category posts on parent category archives.
* Fix: Wrong-language ElementsKit and Element Pack headers and footers with object cache.
* Fix: LiteSpeed Cache purge of translated pages.

= 1.1.3 =
* New: Languages REST API: list, add, change, remove and order languages at `/wp-json/shapetranslate/v1/languages`.
* New: Settings REST API: read and change ShapeTranslate settings at `/wp-json/shapetranslate/v1/settings`.
* New: Hestia integration.
* New: `shapetranslate_is_language()` checks whether the current page is in a given language, for language-based conditions in themes and snippets.

= 1.1.2 =
* New: WP Fastest Cache integration.
* New: LiteSpeed Cache integration.
* New: ThinkRank integration.
* New: Slim SEO integration.
* New: SEOPress category and tag fields copied to translations.
* Fix: SEOPress canonical URLs and redirections copied to translations.
* Fix: SEOPress primary terms in translations.
* New: Rank Math category and tag fields copied to translations.
* New: All in One SEO integration.
* Fix: Rank Math settings not translated.
* New: Migration Tools page for Polylang.

= 1.1.1 =
* New: Drag and drop language reordering.
* New: Add or remove languages in the Setup Wizard without a reload.
* New: Language Switcher option to link to each language's home page.
* New: HTML string support via `shapetranslate_string_format`.
* New: Translated header and footer for classic themes with block template parts.
* Improved: Unused default categories are deleted with their language.
* Improved: Language redirects keep query arguments.
* Fix: Correct language in REST API requests.
* Fix: Language data mixing between sites on multisite.
* Fix: Sitemaps redirected to a language URL.
* Fix: Canonical URL of a translated posts page.
* Fix: PHP notices on the fatal error page.
* Fix: Widgets hidden while another multilingual plugin is active.

= 1.1.0 =
* New: Astra integration.
* New: Kadence integration.
* New: Blocksy integration.
* New: OceanWP integration.
* New: Neve integration.
* New: GeneratePress integration.

= 1.0.9 =
* Fix: Titles in the Posts and Pages lists no longer break one letter per line when other plugins add many columns.
* Fix: SEOPress "Title tag" and "Meta Desc." columns stay readable in the Posts and Pages lists.
* Improved: Narrower Language column in admin lists.

= 1.0.8 =
* New: Click any step in the Setup Wizard to jump to it.
* New: Create a translation from the Translations dashboard without leaving the page.
* New: Settings and String Translation warn you before you leave with unsaved changes.

= 1.0.7 =
* Fix: Issue fixes
* Improved: Ui Improved

= 1.0.6 =
* Fix: SEOPress canonical URLs now point to the current language.
* Fix: Show a widget in one language only

= 1.0.5 =
* New: Flag-only dropdown toggle for the language switcher.
* New: Next steps after the setup wizard.
* Fix: RTL language names flipping the switcher layout.


= 1.0.4 =
* New: ShapeTranslate → Overview page with a Free vs Pro feature comparison.
* New: "Upgrade to Pro" link in the ShapeTranslate admin menu.

= 1.0.3 =
* New: "Flag only" option for the language switcher.
* New: WordPress language files are downloaded automatically when adding a language.
* Fix: Homepage pagination with a static front page.
* Fix: 404 on the homepage when its translation is not published.
* Fix: Home link language in `wp_page_menu()`.
* Fix: 404 on category and tag URLs using another language's slug.
* Fix: Sticky posts not synced to translations.

= 1.0.2 =
* Video Added readme

= 1.0.1 =
* Updated the plugin description, feature list, and FAQ.

= 1.0.0 =
* Initial release.