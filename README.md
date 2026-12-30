# [DD] - Core Library
*This documentation is also available in: [Deutsch](README.de.md)*

![Version](https://img.shields.io/badge/version-1.8.0-blue.svg) ![XenForo](https://img.shields.io/badge/XenForo-2.3%2B-orange.svg) ![PHP](https://img.shields.io/badge/PHP-8.2%2B-qt.svg)

**[DD] - Core Library** is the foundational framework required for (nearly) all cv6 / Dice Dragons add-ons. It provides a rich set of shared resources, UI components, and developer tools to ensure stability and reduce code duplication.

---

## Features & Developer Tools

This library includes essential tools for XenForo development:

### Centralized Comparison Operators Subsystem
* **Standardized Comparison Operators**: Suite-wide centralized operator definitions, symbols (`=`, `!=`, `>`, `>=`, `<`, `<=`), and concise uppercase keywords (`BETWEEN`, `NOT BETWEEN`, `IN`, `NOT IN`, `CONTAINS`, `NOT CONTAINS`, `EMPTY`, `NOT EMPTY`, `STARTS WITH`, `ENDS WITH`).
* **PHP Helper (`\cv6\Core\Helper\Operator`)**: Centralized constants, mathematical and logical groupings, and filter methods.
* **Templater Integration**: Global template functions `{{ cv6_operators() }}` and `{{ cv6_grouped_operators() }}` for `<xf:options source="..." />`.
* **AdminCP Macros**: Pre-built `<xf:macro template="cv6_admin_macros" name="operator_select" ... />` and `operator_select_row` with optgroup grouping and filtering.

### Multi-Provider Icon Framework
* **Modular Icon Providers**: Extensible provider architecture (`IconProviderInterface`, `AbstractIconProvider`, `FontAwesomeProvider`) enabling third-party icon libraries (Google Material Symbols, Game Icons, Font Awesome 6/7, etc.) to integrate into XenForo.
* **Code Event (`cv6_icon_provider`)**: Einhängepunkt für Dritt-Add-ons zur einfachen Registrierung eigener Icon-Sets.
* **Core Extensions & Fallback Protection**: Extends `XF\IconRenderer` and `XF\CssRenderer` for automatic delegation, missing-provider fallback icons, and dynamic `@<prefix>-var-<name>` Data-URI mask generation in LESS.
* **4-Step Icon Migration Wizard**: Guided ACP tool (`admin.php?cv6-core/migrate`) for converting icons across Database, Style Properties, and Phrases between any registered providers with interactive override modals.
* **Universal Multi-Provider Icon Chooser & Live Autocomplete**: Enhanced `cv6_inputIcon` macro and `cv6/core/icon.js` with provider switching and live Ajax SVG previews.
* **Frontend Icon Picker (`public:cv6_icon_picker`)**: Visual-first icon picker (`row` / `input` macros in `full`, `compact`, and `mini` sizes) with curated language-agnostic categories, recent icons, preset suggestions, floating popover / modal-inline flow, `XF.Animate` transitions, `cv6FrontendIconProviders` option, and server-side validation (`cv6\Core\Service\Icon\FrontendPicker`).
* **Additional Icon Sets**: Further icon set add-ons (Material Symbols, Game Icons, etc.) can be downloaded at [Dice Dragons Icon Interfaces](https://forum.dice-dragons.de/downloads/categories/icon-interfaces.61/).

### Shared Gemini API, AI Permissions & Central Config
* **Shared Gemini API Client (`cv6\Core\Service\Gemini\Client`)**: Reusable Interactions REST API client with `[DD] Gemini API` ACP options (`cv6Gemini`), live ACP connector test, and API key override support.
* **Central Config Helper (`cv6\Core\Helper\Config`)**: Standardized `$config['cv6'][...]` namespace accessor (e.g. `$config['cv6']['GeminiApiKey']`).
* **Central AI Permissions (`cv6AiPermissions`)**: Shared master permission `cv6Ai:useAi` (Administrators enabled by default) used as `depend_permission_id` across cv6 add-on AI features.

### Central Asset Management (`cv6_asset_types`)
* **Asset Manager (`cv6\Core\Service\Asset\Manager`)**: Collision-free asset upload & processing for static and dynamic pattern-based asset types registered via `cv6_asset_types`, featuring ACP-aware WebP conversion (`cv6AssetWebpMode`, `cv6AssetWebpQuality`), optional downscale resize, raster & SVG dimension detection (`width`/`height`), two-stage `tmp_*` finalization (`finalizeAsset()`), and daily orphaned temp cleanup (`cv6CoreAssetCleanup`).

### UI Components & Templates
* **Multi-Toggle & Collapsible Rows (`cv6-multi-toggle`)**: Standardized multi-target collapse handler for AdminCP tables (`.dataList-row--childRow`) and lists. Features synchronized table row sliding via `XF.Animate`, atomic cross-page state persistence in `localStorage`, and zero-FOUC initialization.
* **View-Matrix ACP Option Component (`cv6_admin_macros::view_matrix`)**: Compact `valueToEdge` datalist macro and option template (`admin:cv6_options_template_view_matrix`) combining Active checkboxes and Default radios with Vanilla-JS live sync (`cv6/core/view-matrix.js`) and server-side `Check::verifyViewMatrix()` / `Check::normalizeViewMatrix()`.
* **Submit-Loading Bar (`cv6_submit_loading::loading_bar`)**: Shared AJAX submission progress bar for AdminCP and Public forms (`cv6/core/submit-loading.js`) with safe submit-button locking and optional `hideSubmitRow` mode.
* **FontAwesome Icon Auto-Completion**: Interactive auto-completion dropdown (`fa-` + 2 characters) with live SVG mask previews inheriting current text color (`currentColor`), smooth `XF.Animate.fadeDown`/`fadeUp` transitions, and full support for modifier/variant classes (`fas`, `fa-spin`, `fa-rotate-90`). Filters suggested icons based on enabled styles in `cv6CoreFaStyle` (excluding Brand icons when `fab` is disabled). Supports `autocomplete=1` in option format parameters (`edit_format_params`).
* **FontAwesome Icon Chooser**: Ready-to-use template with a menu interface for selecting icons.
* **Asset Uploader (`cv6_assetuploadrow`)**: Standardized upload macro with live image preview, optional `default` path support, integrated Reset button (`fa-undo`), and smooth 180° counter-clockwise rotation animation on hover.
* **Universal Integration**: Specialized templates to use the Icon Chooser and Asset Uploader easily in both **Style Properties** and **Add-on Options**.
* **Tabbed Interfaces**: Traits and templates to quickly create tabbed index pages.

### Backend & Logic
* **Dual-Compatible Structured Logger (`cv6\Core\Helper\Logger`)**: Standardized `cv6-<slug>` PSR-3 logging helper with automatic secret redaction, native XenForo 2.4+ Monolog delegation (`\XF::logger()->channel(...)`), and zero-overhead XenForo 2.3 fallback.
* **Icon Helper Service (`cv6\Core\Helper\Icon`)**: Caches and scans native XenForo FontAwesome SVG icons (`styles/fa/`) into XenForo registry (`cv6IconList`) for fast search lookups.
* **Icon Controllers**: Public (`cv6\Core\Pub\Controller\Icon`) and Admin (`cv6\Core\Admin\Controller\Icon`) controllers mapped to `cv6-core/auto-complete`.
* **Option Validators (`cv6\Core\Option\Check`)**:
    * `verifyValidIconMandatory`: Requires a valid icon class name. Validates format classes against enabled settings in the `cv6Core` group (`cv6CoreFaStyle`, `cv6CoreFaRotation`, `cv6CoreFaAnimation`).
    * `verifyValidIconOptional`: Clears input field if only modifiers are entered without an icon name, while properly validating unknown or disallowed classes using native `XF\Repository\IconRepository` constants.
* **Setup Traits (`cv6\Core\Setup\SetupTrait`)**: Reusable, idempotent traits for installation, upgrades, and schema management with bulk column creation (`addColumnsIfMissing`), safe drops (`dropColumnIfExists`, `dropIndexIfExists`), renames (`renameTableIfExists`, `renameColumnIfExists`), and widget cleanup (`deleteWidgets`).
* **Multi-Alphabet Index Provider Repository (`cv6\Core\Repository\Alphabet`)**: Extensible multi-script alphabet registry (Latin, Greek, Cyrillic, Hebrew, Arabic) with RTL and variant mapping. See [Adding Custom Alphabet Providers](_docs/custom_alphabet.md).
* **JS Dependency Handler**: Efficient management of JavaScript dependencies.
* **Widget Framework**: Base functionality for creating index widgets.

### Styling & LESS
* **LESS Icon Helpers**: Functionality to easily render FontAwesome icons directly within `.less` files.
* **Global Style Settings**: Centralized opacity settings (standardizing the look across all cv6 add-ons).

---

## Requirements

* **XenForo**: 2.3.0 or higher
* **PHP**: **8.2.0** or higher
* **Dependency**: This add-on is the required base for all cv6 extensions.

---

## Installation

### 1. Upload
Upload the contents to `src/addons/cv6/Core`.

### 2. Install
Install the add-on via the Admin Control Panel or per CLI:
```bash
php cmd.php xf-addon:install cv6/Core
```

### 3. German Language Pack (Optional)
If you require German translations, import the German language pack:
1. Go to **AdminCP > Appearance > Languages**.
2. Click **Import** in the top right.
3. Select the XML file from `src/addons/cv6/Core/language/Core-1050070-de.xml`.
4. Choose **Overwrite language** and select **Deutsch [Du]** (or import as child language).
5. Click **Import**.

---

## Configuration

While this add-on primarily works in the background, it provides central settings:
1. Navigate to **ACP > Options > [DD] Core Settings**.
2. **Font Awesome Integration**: Configure how icons and format styles/rotations/animations are rendered and permitted globally for dependent add-ons.
3. **Central Design Settings**: Adjust global opacity for all cv6 extensions.

---

## Links & Support

* **Developer**: [Hoffi](https://forum.dice-dragons.de/mitglieder/hoffi.1/)
* **Support Thread**: [Get Help Here](https://forum.dice-dragons.de/forum/core/)
* **FAQ**: [View FAQ](https://forum.dice-dragons.de/downloads/core.145/)