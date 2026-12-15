# MageSuite_ThemeHelpers

## Overview

- Module: `MageSuite_ThemeHelpers`
- Namespace: `MageSuite\ThemeHelpers`
- Package: `creativestyle/magesuite-theme-helpers`
- GitLab repo: `magesuite/theme-helpers`
- Project: reusable MageSuite module
- Depends on (`etc/module.xml` sequence: `Magento_Checkout`, `Magento_Store`, `Magento_Theme`, `Magento_Variable`):
  - `MageSuite_CategoryIcon` (composer `require`, not in sequence): icon URL in the category headline block
  - `Magento_Catalog`, `Magento_Cms`, `Magento_ConfigurableProduct`, `Magento_Email`: used by blocks, view models and plugins, not in sequence
  - `Magento_Customer`, `Magento_Quote`, `Magento_Tax`, `Magento_CheckoutAgreements`, `Magento_Directory`, `Magento_Shipping`: used by the checkout step placeholders, not in sequence
  - `theme-creativeshop`: defines the JS validation rules, skip-links, tooltip, page-scroll and qty-increment styling/behaviour that the templates here only render, plus the opt-in placeholder styles (`src/components/checkout/placeholder.scss`, `src/components/skeleton/`)
- Admin config: tab `magesuite`, sections `accessibility`, `view_transition`; Sales > Checkout > Checkout Options (`prerender_step_placeholders`)
- ACL: `MageSuite_ThemeHelpers::accessibility`, `MageSuite_ThemeHelpers::view_transition`
- Config reader: `Helper/Configuration/ViewTransition.php`, `Helper/Configuration.php` (design head title only)

## Summary

Blocks, templates, helpers and small plugins that the MageSuite base theme (theme-creativeshop) relies on: icon rendering (inline or lazy-loaded SVG), category/search/brand page headline, cacheable CMS block, tooltip, qty-increment, page-scroll and skip-links templates, frontend JS utilities (`mgsWaitForElement`, `mgsGetJqueryWidgetInstance`), an admin `validate-json` rule, stricter checkout address validation, checkout page title in `checkoutConfig`, a `locale` email template variable, view.xml config caching, an admin-configurable View Transitions API integration and optional server-rendered checkout step placeholders that improve LCP/CLS.

## Features

### 1. Icon block

- Why: one way to render theme SVG icons inline or lazy-loaded
- Entry: `Block/Icon.php` + `view/frontend/templates/icon.phtml`; created in layout (`icon_url`, `css_class`, `alt_text`, `inlined`, `lazy_loaded`, `width`, `height`) or via `createBlock()` in templates
- Logic:
  - inline SVG markup only when `inlined` and `lazy_loaded === false` and the path is not a remote `http...` URL; `alt_text` gives `role="img"` + `aria-label`, otherwise `aria-hidden="true"`
  - `inlined` + lazy → `<img class="... inline-svg">` with `data-src` and a 1x1 GIF placeholder; theme JS swaps it later
  - `lazy_loaded` defaults to true when not set
- Gotchas:
  - used widely (theme-creativeshop, product tile, project customizations); changing argument names or markup breaks many layouts
  - inline branch injects `css_class` and `alt_text` without escaping

### 2. Category / search / brand headline

- Entry: `Block/Category/View/Headline.php` + `templates/category/headline.phtml`, block `category.page.headline` added in layouts `catalog_category_view` (`content.top`, hides `page.main.title`), `catalogsearch_result_index`, `brands_index_index` (`content`)
- DB: category attributes `hide_headline`, `headline_html_tag` (created and edited in `magesuite-category`; brands use `hide_headline` in `magesuite-brand-management`)
- Logic:
  - headline = `current_category` name, else short page title; tag from `headline_html_tag`, default `h1`
  - `show_collection_size` argument prints the layer product collection size
- Gotchas:
  - theme-creativeshop and theme layouts move/override `category.page.headline`; keep the block name
  - headline text and `additional_css_classes` are printed unescaped

### 3. Cacheable CMS block

- Entry: `Block/Cms/CacheableBlock.php` (extends `\Magento\Cms\Block\Block`), used by class name in theme-creativeshop `Magento_Theme/layout/default.xml` (top bar blocks) and other packages
- Logic:
  - block HTML cache: lifetime 1 day, key = `block_id` + store ID, identities include the loaded CMS block tags so saving the block clears it
  - inactive block renders empty

### 4. Template-only components

- Entry: `templates/tooltip.phtml` (referenced by theme-creativeshop `components/tooltip`), `templates/qty-increment.phtml` (theme `view.xml` and many add-to-cart / cart templates), `templates/page-scroll.phtml` via layout handle `page_scroll` (opt-in, e.g. `<update handle="page_scroll"/>` in a child theme)
- Logic:
  - tooltip: `button` trigger with `aria-expanded`/`aria-controls`; content ID from `content_id` argument, else `<name-in-layout>-content`, else `uniqid()`; trigger `aria-label` from `trigger_label` → `title` → "Tooltip" when there is no trigger text (PROS-1, RK-2268)
  - qty-increment: increment/decrement buttons rendered only when icon URLs are passed

### 5. Skip links (RK-1886, MGS-5419)

- Entry: `templates/skiplinks.phtml`, block `skip.links` in `after.body.start` (`layout/default.xml`), `ifconfig="accessibility/accessibility_settings/skip_links_enabled"`
- Config: `accessibility/accessibility_settings/skip_links_enabled`, default `0`, store scope
- Logic:
  - links from layout argument `skip_links_links` (`element_id`, `text`); defaults: `#maincontent`, `#search`; projects remove items by setting them to `false`
  - removed on checkout (`layout/checkout_index_index.xml`)
- Gotchas:
  - `web/js/checkout/model/step-navigator-ext.js` (mixin on `Magento_Checkout/js/model/step-navigator`) keeps the skip link `href` in sync with the checkout step hash; since skip links are removed on checkout it finds no `.cs-skip-links__link` and does nothing unless a project re-adds `skip.links` there

### 6. View Transitions (MGS-5788, MGS-5871)

- Why: cross-fade between pages and morph the product tile image into the PDP gallery using the browser View Transitions API
- Entry: `Block/ViewTransition.php`, block `magesuite.viewtransition` in `head.additional` (`layout/default.xml`), `ifconfig="view_transition/general/is_enabled"`
- Config: `view_transition/general/is_enabled` default `0`; `view_transition/product_image_transition/is_enabled` default `0`, `gallery_selector`, `gallery_leave_selector`, `tile_link_selector`, `tile_image_selector` (defaults match theme-creativeshop classes, see `etc/config.xml`), `duration` default empty (~250 ms browser default); store scope
- Logic:
  - inline `<style>` with `@view-transition { navigation: auto; }` only under `prefers-reduced-motion: no-preference`
  - product image: inline `<script>` on `pageswap`/`pagereveal` stores the navigation in `sessionStorage` (`view-transition-page`) and sets `view-transition-name: view-transition-to-gallery` on the tile image (PLP) or gallery image (PDP), in both directions; hands the name over to the initialised gallery (`gallery_leave_selector`) when it appears
  - layout argument `is_animation_disabled` (set on `checkout_cart_index` and `checkout_index_index`) disables all transition animations and the image script
- Gotchas:
  - script uses `data-defer-ignore` so MageSuite JS deferring does not move it; tags are rendered through `SecureHtmlRenderer` (CSP)
  - the tile link is found by exact `href` match; the first match in the DOM wins, so hidden duplicates (e.g. navigation flyout tiles) must be excluded in `tile_link_selector` with `:not()`
  - `ready`/`finished` promise rejections are swallowed on purpose (skipped transitions otherwise log console errors)
  - changing theme CSS classes of tiles or gallery requires adjusting the selector config

### 7. Checkout address validation (MGS-5630, RK-2167)

- Why: align frontend validation with backend patterns and DB column lengths, so orders do not fail on save
- Entry: `Plugin/Checkout/Block/Checkout/LayoutProcessor/AdjustFieldsValidation.php`, `afterProcess` on `\Magento\Checkout\Block\Checkout\LayoutProcessor`, `etc/frontend/di.xml`, sortOrder 10
- Logic:
  - shipping fieldset and every payment method's billing form: adds `validate-name` (first/last name, max 255), `validate-city` (max 100), `validate-street-name` per street line (max 255), `validate-phone` (max 50), plus `max_text_length` and `maxlength`
  - merges with existing validation instead of replacing it (RK-2167)
- Gotchas:
  - `validate-name`, `validate-city`, `validate-street-name`, `validate-phone` are custom rules defined in theme-creativeshop (`Magento_Ui/web/js/lib/validation/validator-ext.js`, `web/js/validation-ext.js`), not in this module
  - only per-payment-method billing forms (`payments-list/children/<code>-form`) are covered; the shared billing form used with "Display Billing Address On: Payment Page" (`payment/children/afterMethods/children/billing-address-form`) is not
  - street lines get `maxlength` on the line itself, other fields on `config.maxlength`

### 8. Checkout page title in checkoutConfig (KRG-3188)

- Entry: `Plugin/Checkout/Model/AddCheckoutPageTitleToConfigProvider.php`, `afterGetConfig` on `\Magento\Checkout\Model\DefaultConfigProvider`, `etc/frontend/di.xml`, sortOrder 20
- Config: core `design/head/default_title`, `design/head/title_suffix` (store scope)
- Logic:
  - adds `checkoutPageTitle: {prefix, suffix}`; prefix = page short heading, else default title; suffix gets a leading space
- Gotchas:
  - consumed by theme-creativeshop `Magento_Checkout/web/js/model/step-navigator-page-title.js`

### 9. Locale variable in emails (LOWA-776)

- Entry: `Plugin/Magento/Framework/Mail/Template/TransportBuilder/AddLocaleVariableToEmailTemplates.php`, `beforeSetTemplateVars` on `\Magento\Framework\Mail\Template\TransportBuilder`, global `etc/di.xml`, sortOrder 10
- Entry: `etc/di.xml` adds `general/locale/code` to `\Magento\Variable\Model\Config\Structure\AvailableVariables` (insertable in admin email editor)
- Logic:
  - every email gets `{{var locale}}` = `general/locale/code` with `_` → `-` (e.g. `de-DE`); used by theme-creativeshop `Magento_Email/email/header.html`
- Gotchas:
  - read at store scope without a store ID, i.e. the store of the current context; for emails sent outside the target store's context (admin, cron) the locale may be the wrong one (not verified)

### 10. view.xml config cache (KRA-1685)

- Why: `\Magento\Framework\Config\View::read()` parses all view.xml files of the theme chain on every call
- Entry: `Plugin/Magento/Framework/Config/View/CacheConfigData.php`, `aroundRead` on `\Magento\Framework\Config\View`, `etc/frontend/di.xml`, sortOrder 10
- Logic:
  - result cached in the config cache, key `Magento\Framework\Config\View::read_<scope>_<themeId>`, tag `view.xml`; plus in-memory per scope
- Gotchas:
  - after changing a theme `view.xml`, clean the config cache; frontend area only

### 11. JS utilities and admin validation rule

- Entry: `view/frontend/requirejs-config.js` paths `mgsWaitForElement` (`web/js/utils/wait-for-element.js`, MutationObserver + throttled `querySelector`), `mgsGetJqueryWidgetInstance` (`web/js/utils/get-jquery-widget-instance.js`, Promise for a jQuery UI widget instance)
- Entry: `view/adminhtml/requirejs-config.js` mixin on `mage/validation` adding `validate-json` (value must be a JSON object)
- Gotchas:
  - `mgsWaitForElement` is used by theme-creativeshop and `magesuite-wishlist`; `mgsGetJqueryWidgetInstance` by theme-creativeshop
  - `validate-json` is used by `magesuite-speculation-rules` admin config (speculation rules themselves moved there, MGS-5697)

### 12. Small helpers

- Entry: `Helper/PageLayout.php` (current page layout; used by theme-creativeshop templates and `magesuite-content-constructor-frontend`), `Helper/ImageType.php` (MIME type by file extension; used by product tile, content constructor, notification modal), `ViewModel/Review/Details.php` (review link of a simple product points to its configurable parent; used by theme-creativeshop `review_customer_view`)

### 13. Checkout step placeholders (MGS-5825)

- Why: checkout showed a white page with a spinner until Knockout booted; server-rendered steps put the LCP element in the HTML and keep CLS at 0
- Entry: `view/frontend/layout/checkout_index_index.xml`, three `Block/Checkout/Placeholder.php` blocks after `checkout.root` (`login-or-guest.phtml`, `shipping.phtml`, `payment.phtml`; `items-in-cart.phtml` included via `fetchView`), all `ifconfig="checkout/options/prerender_step_placeholders"`
- Config: `checkout/options/prerender_step_placeholders`, default `0`
- Logic:
  - `Plugin/Magento/Checkout/Block/Onepage/CaptureProcessedJsLayout.php` (frontend, `afterGetJsLayout`, sortOrder 10) stores the already processed jsLayout in the shared `Model/Checkout/ProcessedJsLayout.php`; view models read component paths from it (paths skip the `children` segments; a component under a disabled ancestor counts as disabled) instead of re-running layout processors
  - view models (`ViewModel/Checkout/Placeholder.php`, `Placeholder/LoginOrGuest.php`, `Shipping.php`, `CartItems.php`, `Model/Checkout/AddressLines.php`) mirror Magento/theme-creativeshop checkout rules: step list and initial step, totals rows per tax display config, free payment only for zero total, region requiredness per country, business-only fields (`company`, `vat_id`) hidden unless `customer_type` = `business`, items limited by `checkout/options/max_items_display_count`
  - inline scripts decide by URL hash and initial step which placeholder is shown, add `cs-checkout--prerendered[-<step>]` classes, and remove everything after `FALLBACK_TIMEOUT` (20 s)
  - `view/frontend/web/js/checkout/model/step-placeholder.js` (via `data-mage-init`) polls every 150 ms until the step's selectors exist and no loader is visible, then removes the placeholder; all placeholders are removed on any checkout error message
- Gotchas:
  - the placeholders must render after `checkout.root` (its `getJsLayout()` fills `ProcessedJsLayout`); rendered earlier they see an empty layout and decide "login step disabled" etc.
  - markup and CSS classes copy theme-creativeshop's step markup and the JS selectors; changing step templates in the theme requires updating the placeholder templates and selectors
  - `Block/Checkout/Placeholder.php` swallows any `\Throwable` and logs it, so a broken placeholder silently renders nothing
  - inline scripts carry `data-defer-ignore` so JS deferring does not move them
  - Jira says the fallback is 10 s; the code uses 20 s

## Dead code

No caller found in `vendor/creativestyle` or `app/code` (PHP, XML, PHTML, JS/TS checked); other projects may still use them:

- `Helper/Asset.php`: marked `@deprecated v1.7.1`, replaced by `Block/Icon::getViewFileContents()`
- `Block/JsMageInit.php` + `templates/js-mage-init.phtml`
- `ViewModel/Image.php`
- `web/js/checkout/model/step-navigator-ext.js`: effectively inactive, see Feature 5

## Known inaccuracies

- `etc/changelog.xml` ends at 1.11.3 (2025); later features (view transitions, validation, checkout title, view.xml cache) are not listed
- Commit for Feature 8 cites KRG-3188, branch name KRG-3061
- `composer.json` description says "Blocks and helpers required by base theme", but the module also changes checkout validation and email variables

## Tests

- Integration: `Test/Integration/Block/IconTest/IconTest.php` (asset content, URL, missing asset), `Test/Integration/Helper/AssetTest.php` (deprecated helper), `Test/Integration/ViewModel/ImageTest.php` (namespace says `Helper`)
- Integration: `Test/Integration/ViewModel/Checkout/` (placeholder view models: steps, totals, addresses, payment methods, fields, login step)
- `Test/Unit/Helper/ImageTypeTest.php`: uses the Magento test object manager and namespace `MageSuite\ContentConstructorAdmin\...`, so it is not a pure unit test
- Run: `vendor/bin/phing tests:integration -Dfolder=vendor/creativestyle/magesuite-theme-helpers/Test/Integration/`
- Not covered: the placeholder templates and swap JS, checkout plugins, view transitions, view.xml cache, email locale, headline, cacheable block
