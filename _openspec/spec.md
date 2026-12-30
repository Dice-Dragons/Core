# OpenSpec: [DD] Core Library (`cv6/Core`)

## 1. Metadata & Scope
* **Add-On ID**: `cv6/Core`
* **Title**: `[DD] - Core Library`
* **Current Version**: `1.8.0` (Version ID: `1080070`)
* **Vendor**: `cv6` / Hoffi
* **Target Environment**: XenForo 2.3.0+, PHP 8.2.0+
* **Dependencies**: None (Core foundational library for all `cv6/*` add-ons)

---

## 2. Shared Components & UI Subsystems

### A. Multi-Provider Icon Framework & Migration Wizard
* **Interfaces & Core**:
  * `cv6\Core\Icon\Provider\IconProviderInterface`: Contract for all icon providers (`getId()`, `getPrefix()`, `getStyles()`, `render()`, `getMaskUrl()`, `search()`, `isValidIcon()`, `getMigrationMap()`, `getStyleMap()`).
  * `cv6\Core\Icon\Provider\AbstractIconProvider`: Base class providing prefix normalization, automatic Data-URI CSS mask extraction (`fill="black"`), and style mapping defaults.
  * `cv6\Core\Icon\Provider\FontAwesomeProvider`: Native Font Awesome provider (`fa-`).
* **Code Event (`cv6_icon_provider`)**: Official XenForo event enabling third-party add-ons to register custom icon sets.
* **Core Extensions**:
  * `cv6\Core\XF\IconRenderer`: Extends `XF\IconRenderer` to delegate rendering calls dynamically by prefix/class, with fallback placeholder rendering on missing providers.
  * `cv6\Core\XF\CssRenderer`: Extends `XF\CssRenderer` to intercept `@<prefix>-var-<name>` variables in LESS and generate runtime `data:image/svg+xml` masks.
* **Migration Wizard (`cv6\Core\Admin\Controller\Icon::actionMigrate`)**:
  * 4-step wizard to convert icons across Database (options, standard XF tables, dynamic `cv6_icon` tables), Style Properties (`@...-var-...`), and Phrases (`<xf:fa>`), with interactive override modal (`actionMigrateChange`) and automatic cache rebuilds.
* **Autocomplete & Picker**:
  * `cv6_fa_icon::cv6_inputIcon`: Multi-provider selector dropdown with brand icons/colors, dynamic styles, and live Ajax SVG autocomplete (`_files/js/cv6/core/icon.js`).
* **Editor & BBCode Toolbar Integration**:
  * `cv6\Core\XF\Data\Editor`: Extends `XF\Data\Editor` to preserve clean custom icon names for non-FontAwesome providers (`gi-*`, `gm-*`, `lu-*`), stripping XenForo's forced `fa-` prefix in the BB Code Button Manager.
  * `Templater` & Template Modification `cv6_core_editor_icons`: Registers `{{ cv6_editor_icons() }}` injecting pre-rendered SVGs via `.js-cv6EditorIcons` and initializes Froala custom icon templates (`FroalaEditor.DefineIconTemplate('cv6_html', '[HTML]')`) via `_files/js/cv6/core/editor.js`.
* **Available Icon Set Add-Ons**: Additional icon providers (e.g. Material Symbols, Game Icons) are distributed as modular add-ons at `https://forum.dice-dragons.de/downloads/categories/icon-interfaces.61/`.

### B. Asset Upload Field & Reset Subsystem (`cv6_assetupload`)
* **Macro**: `cv6_assetupload::cv6_assetuploadrow`
* **Arguments**:
  * `arg-name` (Required): Form input name.
  * `arg-asset` (Required): Asset type/key for permission mapping (e.g. `cv6publisher`, `cv6coreoptions`).
  * `arg-default` (Optional, Default `""`): Default path/URL to an asset graphic. When non-empty, renders an integrated Reset button.
  * `arg-value` (Optional): Current input value.
  * `arg-label`, `arg-hint`, `arg-explain`, `arg-placeholder`, `arg-rowclass`, `arg-class`, `arg-preselector`.
* **Reset Button Specification**:
  * Tag: `<xf:button>` with classes `inputGroup inputGroup--button button--alt cv6button--reset js-cv6AssetReset`.
  * Tooltip: `title="{{ phrase('reset') }}"` with `data-xf-init="tooltip"`.
  * Click Handler: `data-xf-click="cv6-asset-reset"` and `data-default="{$default}"`.
  * Icon: `<xf:fa icon="fa-undo" />`.
* **LESS & Visual Styling (`cv6_core.less`)**:
  * `.inputGroup.inputGroup--asset`: Styled with `display: flex; flex-wrap: nowrap;`.
  * Seamless Joined Bar: Zeroes the right border-radius of `.inputGroup--joined > :last-child` and the left border-radius of `.cv6button--reset`.
  * Hover Animation: On `.cv6button--reset:hover`, `.fa--xf` rotates **180° counter-clockwise** (`transform: rotate(-180deg)`) using `.m-transition(transform; 0.3s; ease);`.
* **JavaScript Architecture (`asset.js`)**:
  * `XF.cv6AssetImage`: Registered on `cv6--asset-imagepreview`. Manages live background previews, input/change listeners, and exposes `reset()` and `updatePreview(val)`.
  * `XF.cv6AssetReset`: Event handler registered via `XF.Event.register('click', 'cv6-asset-reset', 'XF.cv6AssetReset')`.
* **Option Integration (`cv6_options_template_asset.html`)**:
  * Forwards `arg-default="{$option.default_value}"` to the macro so options using this template gain the reset capability automatically.

### B. Multi-Toggle & Collapsible Rows Subsystem (`cv6-multi-toggle`)
* **JavaScript**: `_files/js/cv6/core/toggle.js` (`XF.cv6MultiToggle`).
* **Registration**: `XF.Event.register('click', 'cv6-multi-toggle', 'XF.cv6MultiToggle')` and `cv6-bundle-toggle`.
* **Features**:
  * Synchronized sliding of native `<tr>` table rows without breaking table display via cell wrapping and `XF.Animate.animate`.
  * Atomic LocalStorage state persistence preventing cross-page key wiping.
  * Synchronous pre-paint execution to prevent Flash of Unstyled Content (FOUC).
* **Templates & Macros**:
  * Macro: `<xf:macro template="cv6_admin_macros" name="toggle_js" />`.
  * Classes: `.dataList-row--childRow`, `.dataList-row--bundleChild`.

### C. FontAwesome Icon Selection & Helper (`cv6_fa_icon`)
* **Components**: `icon.js`, `cv6_fa_icon.html`, `cv6_options_icon.html`, `cv6_style_fa_icon.html`.
* **Helper**: `cv6\Core\Helper\Icon` providing FA6 icon searching, validation, caching, and custom rendering overrides.
* **Option Verifiers**: `cv6\Core\Option\Check::verifyValidIconMandatory` and `verifyValidIconOptional`.
* **AutoComplete**: Live search (`fa-` + 2 characters) with standalone SVG mask previews.

### D. Letter Index Filter Subsystem (`cv6_letterindex`)
* **Components**: `cv6_letterindex.html`, `cv6_letterindex.less`.
* **Controller / Trait**: Provides tabbed alphabetical / numeric filtering for public and admin listings.

### E. ComboSort & Phrase Quick Edit
* **ComboSort (`combosort.js`)**: Enables multi-select reordering and sorting in ACP lists.
* **Phrase Quick Edit (`phrase.js`, `cv6_core_phrase_quick_edit.html`)**: In-place phrase editing without navigating away from the current page.

### F. Centralized Comparison Operators Subsystem (`\cv6\Core\Helper\Operator`)
* **Standardized Operators**: Suite-wide uniform comparison phrases with mathematical symbols (`=`, `!=`, `>`, `>=`, `<`, `<=`) and concise uppercase keywords (`BETWEEN`, `NOT BETWEEN`, `IN`, `NOT IN`, `CONTAINS`, `NOT CONTAINS`, `EMPTY`, `NOT EMPTY`, `STARTS WITH`, `ENDS WITH`).
* **Helper (`\cv6\Core\Helper\Operator`)**: Exposes constants (`OP_EQUALS`, `OP_CONTAINS`, etc.), category groupings (`GROUP_MATH`, `GROUP_LOGIC`), and retrieval/filter methods (`getMathematicalOperators()`, `getLogicalOperators()`, `getAllOperators()`, `getGroupedOperators()`, `getOperators()`).
* **Template Functions**: `{{ cv6_operators() }}` and `{{ cv6_grouped_operators() }}` registered on `XF\Template\Templater`.
* **AdminCP Macros**: `<xf:macro template="cv6_admin_macros" name="operator_select" ... />` and `operator_select_row` supporting optgroup categorization and filtering.

### G. Reusable Setup & Migration Helpers (`\cv6\Core\Setup\SetupTrait`)
* **Bulk Column Creation (`addColumnsIfMissing($table, array $columns)`)**: Iterates column closures, verifying column existence via `$this->columnExists($table, $column)` before applying schema alter closures.
* **Safe Column Drop (`dropColumnIfExists($table, $column)`)**: Drops table column only if it exists.
* **Safe Index Drop (`dropIndexIfExists($table, $indexName)`)**: Checks `$sm->tableExists()` and `$sm->indexExists()` before dropping index.
* **Safe Table Rename (`renameTableIfExists($oldTable, $newTable)`)**: Verifies old table exists and new table does not exist before renaming.
* **Safe Column Rename (`renameColumnIfExists($table, $oldColumn, $newColumn, ?\Closure $definition = null)`)**: Checks presence of `$oldColumn` and absence of `$newColumn` before renaming.
* **Widget Cleanup (`deleteWidgets(array $keys)`)**: Automatically removes widget definitions and positions by key on uninstall or upgrade.
* **Admin Default Permission (`applyAdminDefaultPermission($groupId, $permId)`)**: Idempotently grants a flag permission to `User::GROUP_ADMIN` while keeping all other groups on Inherit.

### F. Frontend Icon Picker (`public:cv6_icon_picker`)
* **Macros**: `public:cv6_icon_picker::row` and `public:cv6_icon_picker::input` (`arg-size`: `full`, `compact`, `mini`; `arg-optional`, `arg-providers`, `arg-presets`, `arg-defaultcategory`).
* **Service & Endpoints**: `cv6\Core\Service\Icon\FrontendPicker` (`browse()`, `hydrateIcons()`, `validateIcon()`, `formatLabel()`), served via `cv6-core/picker-browse` (registered users only in Public; also exposed in AdminCP for `cv6FrontendIconSample`).
* **UX & Animation**: Native `inputGroup--joined` trigger bar, inline hover-clear `×`, floating popover on regular pages with automatic `position: static` inline flow inside XF modals, smooth `XF.Animate` open/close/resize transitions, `localStorage` recents, and code event `cv6_icon_search_query`.

### G. Shared Google Gemini API, AI Permissions & Config Namespace
* **Config Helper**: `cv6\Core\Helper\Config::get()` / `getString()` reading nested `$config['cv6'][...]` entries in `src/config.php`.
* **Gemini REST Client**: `cv6\Core\Service\Gemini\Client` (Interactions REST API, `x-goog-api-key`, `$config['cv6']['GeminiApiKey']` override priority, `steps`/`model_output` extraction, `canUseAi()`, `testConnection()`), backed by option group `cv6Gemini` and `Admin\Controller\Gemini::actionTest()`.
* **AI Permissions**: Interface group `cv6AiPermissions` and master permission `cv6Ai:useAi` (`Setup.php` grants `allow` to `GROUP_ADMIN` on install/upgrade `1070070`).

### H. Central Asset Management (`cv6_asset_types`)
* **Service**: `cv6\Core\Service\Asset\Manager` (`resolveType()`, `upload()`, `finalizeAsset()`, `finalizeAssetWithMeta()`, `deleteAsset()`, `cleanupOrphanedTempFiles()`, `detectImageDimensions()`).
* **Registration**: Code event `cv6_asset_types` supporting static types and dynamic regex `pattern` + `resolver` callbacks; `XF\Admin\Controller\AssetController` (`execute_order: 5`) delegates registered types automatically and preserves unregistered types via `parent::actionUpload()`.
* **Lifecycle & Cleanup**: `twoStage => false` (default) writes permanent collision-free `<prefix><16-hex>.<ext>`; `twoStage => true` writes `tmp_<prefix><16-hex>.<ext>` finalized on save and cleaned conservatively (> `tempTtl`, min 1h, default 24h) by daily cron `cv6CoreAssetCleanup` (`cv6\Core\Cron\AssetCleanup::runDaily`).

### I. View-Matrix ACP Option Component (`cv6_admin_macros::view_matrix`)
* **Templates**: `admin:cv6_admin_macros::view_matrix` & `view_matrix_js`, plus ready-to-use `admin:cv6_options_template_view_matrix` for `AbstractOption::getTemplate()`.
* **JavaScript & LESS**: `_files/js/cv6/core/view-matrix.js` (`XF.cv6ViewMatrix`, `data-xf-init="cv6-view-matrix"`) synchronizes Active checkboxes and Default radios live, locks the sole active checkbox while enabling a companion hidden input so form submission preserves the active key, and restores standard `.formRow-explain` paddings inside `.formRow--cv6ViewMatrix.formRow--valueToEdge`.
* **PHP Validator**: `cv6\Core\Option\Check::verifyViewMatrix()` and `Check::normalizeViewMatrix()`.

### J. Submit-Loading Bar (`cv6_submit_loading::loading_bar`)
* **Templates & LESS**: `admin:cv6_submit_loading.html`, `public:cv6_submit_loading.html`, and `public:cv6_submit_loading.less` (using `@xf-globalActionColor`).
* **JavaScript**: `_files/js/cv6/core/submit-loading.js` (`XF.cv6SubmitLoading`, `data-xf-init="cv6-submit-loading"`) listens to `ajax-submit:before` / `ajax-submit:always`, safely disables only previously enabled submit buttons, and supports `arg-hideSubmitRow="{{ true }}"` to hide `.formSubmitRow` while submitting.

### K. Dual-Compatible Structured Logger (`\cv6\Core\Helper\Logger`)
* **Classes**: `cv6\Core\Helper\Logger` and immutable proxy `cv6\Core\Helper\LoggerChannel` (`Logger::channel('cv6-<slug>')`).
* **Dual Routing**: Feature-detects XenForo 2.4+ (`method_exists(\XF::class, 'logger')`) to delegate to `\XF::logger()->channel($channel)->{$level}(...)`; falls back on XenForo 2.3 to no-op for `debug`/`info`/`notice`, configurable `warning` via `$config['cv6']['logLevel'] = 'warning'`, `\XF::logError()` with PSR-3 interpolation for `error`/`critical`, and `\XF::logException()` for `exception()`.
* **Redaction**: Recursively redacts sensitive keys (`api_key`, `token`, `secret`, `password`, `authorization`, `cookie`, `credential`, `private_key`, `bearer`, `signature`) and inline secret patterns (`AIza...`, `Bearer ...`).

---

## 3. Options & Assets

### AdminCP Options
| Option Key | Data Type | Edit Format | Default Value | Description |
| --- | --- | --- | --- | --- |
| `cv6CoreImageSample` | `string` | `cv6_options_template_asset` | `styles/cv6/core/sample.png` | Sample asset upload field demonstrating default value and reset functionality. |
| `cv6IconSample` | `string` | `cv6_options_icon` | `far fa-smile` | Sample icon option demonstrating FA6 icon picker. |
| `cv6CoreFaStyle` | `string` | `select` | `solid` | Default FontAwesome style variant. |
| `cv6CoreFaAnimation` | `string` | `select` | `none` | Default FontAwesome animation. |
| `cv6CoreFaRotation` | `string` | `select` | `0` | Default FontAwesome rotation degree. |
| `cv6extraFaIcons` | `array` | - | `[]` | Additional custom FA icons registered in the system. |
| `cv6AllowedIconProviders` | `array` | `callback` (`cv6\Core\Option\IconProvider::renderCheckbox`) | `['fa' => true]` | Select active icon providers available in the system. |
| `cv6FrontendIconProviders` | `array` | `callback` (`cv6\Core\Option\IconProvider::renderFrontendCheckbox`) | `[]` (inherits `cv6AllowedIconProviders`) | Select icon providers available in the public frontend icon picker. |
| `cv6FrontendIconSample` | `string` | `cv6_options_template_frontend_icon` | `fa-dragon` | Debug preview of the public frontend icon picker in ACP. |
| `cv6AssetWebpMode` | `string` | `select` | `follow_xf` | Controls WebP conversion for `cv6_asset_types` raster uploads (`follow_xf`, `always`, `never`). |
| `cv6AssetWebpQuality` | `unsigned_integer` | `spinbox` (`1–100`) | `85` | Default WebP compression quality for `cv6_asset_types` uploads. |
| `cv6GeminiApiKey` | `string` | `callback` (`cv6\Core\Option\Gemini::renderApiKey`) | `""` | Shared Google Gemini API key (overridable via `$config['cv6']['GeminiApiKey']`). |
| `cv6GeminiDefaultModel` | `string` | `select` | `gemini-4-hydrogen` | Default Gemini model identifier for cv6 add-ons. |
| `cv6GeminiApiVersion` | `string` | `select` | `v1beta` | Default Gemini Interactions REST API version (`v1beta`, `v1`). |
| `cv6GeminiConnectorTest` | `string` | `callback` (`cv6\Core\Option\Gemini::renderConnectorTest`) | `""` | Live ACP connection test button for Gemini API credentials. |
| `cv6ShowIconHelper` | `boolean` | `onoff` | `true` | Display helper tools for icon selection in ACP. |

### Build Process & Static Assets (`build.json`)
* **Additional Files**:
  * `js/cv6/core/asset.js`
  * `js/cv6/core/combosort.js`
  * `js/cv6/core/editor.js`
  * `js/cv6/core/gemini-test.js`
  * `js/cv6/core/icon.js`
  * `js/cv6/core/icon-picker.js`
  * `js/cv6/core/phrase.js`
  * `js/cv6/core/submit-loading.js`
  * `js/cv6/core/toggle.js`
  * `js/cv6/core/view-matrix.js`
  * `styles/cv6/core` (includes `sample.png` and future static style assets)
* **Minification**: Automatically minifies all JavaScript files in `_files/js/cv6/core/` into the release package.

---

## 4. Acceptance Criteria & Test Scenarios

- [x] **Asset Upload Default & Reset**:
  - `cv6_assetuploadrow` renders Reset button only when `arg-default` is non-empty.
  - Clicking Reset updates the input to the default value, clears temporary values, and updates the background preview.
  - Hovering the reset button rotates the `fa-undo` icon smoothly by 180° counter-clockwise.
- [x] **Sample Asset Delivery**:
  - `styles/cv6/core/sample.png` is packaged by `build.json` and served with HTTP 200 in development.
- [x] **Multi-Toggle Collapsibles**:
  - Smooth animation on `<tr>` elements without layout glitching.
  - State persisted in LocalStorage across navigation.
- [x] **FontAwesome Validation**:
  - Full compatibility with FA6 icon formats and XenForo 2.3 SVG rendering.
- [x] **Centralized Comparison Operators**:
  - `Operator::getAllOperators()` returns all 16 standardized mathematical and logical operators.
  - Template functions `{{ cv6_operators() }}` and macros render formatted dropdowns with English and German translations.
- [x] **Reusable Setup Traits**:
  - `SetupTrait` provides idempotent column adding, dropping, renaming, and widget cleanup across add-on migrations.

