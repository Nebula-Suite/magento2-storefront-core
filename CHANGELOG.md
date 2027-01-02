# Changelog

All notable changes to this package are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Versions move in **lockstep** across every package in the NFT stack.

## [Unreleased]

### Added

- **Styles for the content blocks.** Row, grid, column, heading, text, button, image, divider, gap and video are styled. On a row or column with its own text colour the buttons, quotes, small text, code, accent phrase, divider and focus ring follow that colour, so they stay readable. A column on the page surface inside such a row keeps the page colours, its filled buttons included. A filled button on a row or column of its own colour swaps its two colours, so it stays visible. That also works through a transparent column. In a column with any other colour that is not a theme token, a tint for example, the button keeps its colours and gets a border in its text colour.

### Fixed

- **Logo, menu, card label and search images carry width and height.** A new `MediaImageSize` model reads the size of a media file.

## [1.3.0] - 2026-12-13

### Changed

- **Subcategory cards follow the theme grid tokens (nebula-frontend#254).** From 768px the cards use `--grid-tile-min` (9rem) and cap at `--grid-tile-max-cols` (6), so a skin changes both through tokens. Below 768px the horizontal scroller is unchanged.

- **Theme codes renamed (nebula-frontend#175 part 3).** `Nebula/Nft` is now `Nebula/Storefront` and `Nebula/NftChild` is `Nebula/StorefrontChild`, titled "Nebula Storefront". `setup:upgrade` moves every `design/theme/theme_id` (default, website and store scope), child theme parents, the design grid, the preview image, widget instances with their placements, theme files, and the page, category, product and scheduled custom design onto the new row, then removes the old row (`ThemeCodeRename`, run from the recurring data script because the new row only exists after `Magento_Theme` registered it). A merchant child theme must change its `theme.xml` parent to `Nebula/Storefront`. Run `bin/magento cache:flush` after `setup:upgrade` and the static deploy, because cached pages still name the old static paths. The layout strip output directory is now `var/nebula/layout-strip/Nebula_Storefront`.
- **Renamed to storefront (nebula-frontend#175).** The module is `Nebula_StorefrontCore`, the namespace `Nebula\StorefrontCore`, the config section `nebula_storefront` and the commands `nebula:storefront:*`, `nebula:storefront-layout:generate` and `nebula:storefront-tailwind:sources`. The new `MigrateNftNames` patch moves `nebula_nft/*` config at every scope, admin role rules, class names stored in EAV attributes, widgets, CMS content and layout updates, and drops the old `setup_module` rows. Renamed patches carry their old class name as alias, so an upgraded install does not run them again. Values pinned in `app/etc/env.php` or `config.php` under `nebula_nft` are not moved; rename them by hand. Clear `var/cache` and `generated` before `setup:upgrade`: a cached plugin list that still names a `Nebula\NftCore` class stops `bin/magento` from booting.

### Fixed

- The config section migration no longer overwrites a value already stored under the new path.
- **PDP gallery images no longer jump from 700 to 1400 px.** The stage image's srcset was `product_page_image_medium` (700) and `_large` (1400), so a 2x screen on a 390 px stage (780 px needed) took the 1400 file, 309 KiB more than needed across a gallery. `GalleryData` now returns a `srcset` of `product_page_image_compact` (400), `_mid` (800) and `_large` (1400), with `showcase_` twins for the showcase layout. The `main`, `large` and `large_width` keys stay. The theme's default `sizes` was `(min-width: 64rem) 40vw, 100vw`, which claimed about 540 px for a stage that is 390 px wide from 72rem up; each gallery layout manifest (`rail`, `thumbs-below`, `slider`) now carries its own `sizes`, measured per layout, and the template default is the widest layout. Thumbs below and the slider are 520 to 584 px wide from 72rem, the rail stage up to 488 px.

- **Sharp bundle card pictures on Retina screens.** `BundleData::cards()` gives each card an `image2x` next to `image`, from the theme image ids `bundle_option_card` (280) and `bundle_option_card_large` (560). The card used `product_thumbnail_image` (75 px) for a picture shown at up to about 225 CSS px, so a Retina screen upscaled it about 6 times.


### Added

- **Back/forward cache headers.** On an NFT storefront with `nebula_nft/performance/bfcache` on (the default), a page the full page cache may store (a public `s-maxage`) no longer gets `no-store` from `setNoCacheHeaders()`, so the browser can restore it from its back/forward cache. Pages without a public `s-maxage` (cart, checkout, account) keep `no-store`. This is the header rule of magento/magento2#40750 (packaged as GrimLink/magento-patch-bfcache), rebuilt as a plugin (`Plugin\Response\BfcacheHeaders`). It only changes a header core just set with `no-store`, so on a Magento that ships the fix it does nothing. The theme's restore handler refreshes the private state; the switch now governs both halves and is labelled Back/Forward Cache.

- `ViewModel\LineDisplay` dispatches `nebula_nft_line_display` so a module can replace a cart or order line's displayed name, unit price and row total. The theme's cart and order view use it.

- **Selection parts and a dev gallery.** Generic `Nebula_NftCore::ui/` templates: `choice` (tile, segment and swatch variants via `data-variant`), `media`, `status`, `notice`, `delta` (price line) and `section-tick` (section heading with state). Swatch colours and images go out as `--swatch-bg` / `--swatch-img` custom properties. In developer mode the route `nft/ui/gallery` renders every part from fixtures. Ported from the canopy add-on, whose `data-canopy-*` hooks are now `data-c-choice-*`, `data-c-delta` and `data-c-status*`. (`Controller\Ui\Gallery`, `ViewModel\Ui\GalleryFixtures`; the icons view model gained `lock`; the gallery layout is kept through the layout strip.)
- **Step flow and buy bar parts.** `ui/step-flow` renders every step in full without JS: a jump list of section ticks, then the steps, each ending in a "Next: <destination>" link (the last one links to the target the caller names). `ui/buy-bar` shows the total, a status line, the action and a link to the summary, fixed to the viewport foot below 64rem. `ui/section-tick` takes an optional `id`, emitted as `data-step-tick`. Both parts are in the dev gallery.

## [1.2.0]

### Added

- **Font picker in Storefront Appearance.** Heading and body font fields per scope for Fontsource, Google Fonts, Bunny Fonts, Fontshare and an uploaded woff2, with fallback and style options. After a save the fonts download into `pub/media/nebula/fonts` and the `@font-face` CSS and preloads are stored per scope; a run with warnings keeps the last good result. Saving a font also cleans the page and block caches. (`Model\Font\FontGenerator`, `Model\Font\FontSettings`, `Observer\GenerateFonts`; translations in nl_NL, de_DE, fr_FR and pl_PL.)

### Changed

- **Skin fonts build on Fylgja's Fonts Provider.** `FontsourceClient` and `FallbackFace` are gone; fetching, measuring and the fallback face come from `fylgja/fonts-provider` ^1.0 (new dependency) on Magento's Guzzle 7. The `nebula:nft:skin-fonts:download` command, manifest format, file names and the managed `module.css` block stay the same.

### Fixed

- **Corrupt stored font data no longer breaks the storefront.** `FontGenerator` guards against stored font settings it cannot read.
- **Trailing `-default` token names are kept in `RootCss`.**

## [1.0.0]

First release. `magento2-nft-core` is the companion module for the NFT storefront theme: view models,
blocks, controllers, DI, CSP collectors, the JSON-layout composer, and the theme's admin configuration.

### Changed

- **A single colour is always the light mode value.** `Model\Token\ColorMath::wrapLightDark()` wraps one colour as `light-dark(<colour>, <default dark>)` however dark it is, and leaves a `light-dark()` value alone; it now takes two arguments, `wrapLightDarkText()` and `Definition::lightDarkRole` are gone, so text colours follow the same rule. The field help says so. nl_NL, de_DE, pl_PL and fr_FR follow.
- **The home sections setting says demo content.** `nebula_nft/home/theme_sections` is now "Home Page Demo Content", with options "Show demo content" and "Hide demo content". Free offers only those two; Pro adds "Hide when the home page has Content Builder content". `Model\Config\Source\HomeThemeSections` and `Model\Home\ThemeSections` take `Edition` for that. The `builder` default is gone from `config.xml`: an unset value reads as builder on Pro and as show on Free, and a stored `builder` on Free reads as show. nl_NL, de_DE and pl_PL follow.
- **Shops installed before the theme preview get it too.** The `AddThemePreviewImages` data patch copies `media/preview.jpg` of Nebula NFT and the child theme into `pub/media/theme/preview` and sets `theme.preview_image`, because Magento copies a preview only when it first registers a theme row. A row that already has a preview is left alone, and a missing source file or theme row is skipped.
- **A seasonal skin may name its months.** A `kind: seasonal` manifest may declare `"months": {"from": 11, "to": 2}`, months 1 to 12 inclusive, wrapping over the new year when `from` is later than `to`. `Model\Skin\Registry` normalises it to `months` (null for base skins, a missing range or a malformed one, which is logged), and `Registry::inMonths()` says whether a month falls in a range. nft-pro warns when a campaign runs outside it.
- **The admin background colour keeps the skin's dark background.** `Model\Token\TokenValues::values()` takes the custom properties already set (the active skin's tokens) and, for a single colour on a light-dark token, keeps the skin's `light-dark()` half for the other mode instead of the theme default. A background colour set in Storefront Appearance now replaces only the light page background when the skin ships a dark one. `Model\Token\ColorMath::lightDarkParts()` splits a `light-dark()` pair.
- **Seasonal skins have their own group in the skin picker.** A skin manifest may declare `"kind": "seasonal"` with the `base` skin it builds on; `Model\Skin\Registry` normalises both (missing or unknown counts as `base`, so third party skins are unchanged). `Model\Skin\OptionList` builds the picker rows: flat as before when no seasonal skin exists, otherwise the option groups "Skins" and "Seasonal and campaign skins", seasonal ones ordered by their base. `Model\Config\Source\Skin` uses it.
- **A weight attribute reads with the store weight unit.** `Model\Product\AttributeText::text()` formats an attribute with the `weight` input through the new `Model\Product\WeightFormatter`, so a product card chip reads "231 g" instead of "0.231000". `AttributeText` takes the formatter as a second constructor argument.
- **The Checkout Marketing group shows locked in Free admin.** `Plugin\Config\ProGroupLock` drops the Pro fields of the groups in `ProTier::LOCKED_GROUPS` (`nebula_checkout/marketing`) when Pro is not installed, adds one Pro badge to the group heading and marks the group `nebula-config-group-pro-locked`, which `pro-group-lock.css` renders as a closed, non interactive card. The label only stubs for the 17 `nebula_checkout/marketing/*` fields are gone from `etc/adminhtml/system.xml`; Pro's `Nebula_CheckoutMarketing` declares the fields and a Pro install is unchanged. Config paths are unchanged.
- **Checkout marketing settings are on the Pro tier list.** `ProTier::CONFIG_PATHS` names the 17 `nebula_checkout/marketing/*` settings that moved to nebula/magento2-checkout-marketing.
- **BREAKING: PDP merchandising panels moved to nft-pro.** `ViewModel\PdpBand`, `ViewModel\ProductHighlights`, `Block\Product\PdpBand`, `Block\Product\Profile`, `Model\Config\Source\EyebrowSource` and `Model\Config\Source\FactPlacement` are now in the `Nebula\NftPro` namespace, and the Product Highlights group, the profile, eyebrow, key fact and product page band fields and their defaults ship with nft-pro. `ProductHeading` keeps the brand line and stock text and asks the new `Model\Product\HeadingProviderInterface` for the eyebrow and key facts; nft-core's `HeadingProvider` shows the brand line, no category eyebrow or badge and the built-in facts. `PdpBand::ATTRIBUTE_BLOCK` is now `Model\Category\PdpBandAttribute::ATTRIBUTE_BLOCK`; the `nebula_pdp_band_block` category attribute and its data patch stay. `ProductHeading::FACTS_UNDER_TITLE` and `FACTS_TILES` moved to `Nebula\NftPro\Model\Product\HeadingProvider`.
- **BREAKING: bundle layouts B and C moved to nft-pro.** `Model\BundleLayout` now always answers layout A. The new `Model\BundleLayoutInterface` carries the `A`, `B`, `C`, `ATTRIBUTE` and `XML_PATH` constants, and NFT Pro prefers its resolver for it. The shop setting, the `nebula_bundle_layout` attribute and its patch stay in nft-core, so a stored B or C is kept and renders A until Pro is enabled. Code that injects `Model\BundleLayout` for the resolved key should depend on the interface.

- **BREAKING: menu variants moved to nft-pro.** The left, megamenu, shop and departments menu variants, `partials/menu-directory.phtml` and their admin previews now ship with nft-pro, as do the `nebula_nft/components/menu_departments_links` and `menu_mobile_row` fields and the departments links default. `ThemeConfig::menuDepartmentsLinks()` is gone; use `Nebula\NftPro\ViewModel\MenuDepartments::links()`. `ThemeConfig::menuMobileRow()` stays because the stacked header reads it. Without Pro only the inline menu is offered, and a stored Pro `menu_variant` falls back to it.
- **BREAKING: Pro gallery layouts and the per category gallery moved to nft-pro.** `Model\GalleryLayout\CategoryChoice`, `Observer\CategoryGalleryCache` and `Plugin\Catalog\GalleryCacheTags` are now in `Nebula\NftPro`, `Model\GalleryLayout\InvalidationTags` is gone (nft-pro reuses `Model\Cms\InvalidationTags`), and `ThemeConfig` no longer takes a `categoryChoice` argument. `CategoryChoice::ATTRIBUTE` is `Model\GalleryLayout\CategoryLayout::ATTRIBUTE`; the attribute itself still installs with nft-core. Without Pro a category's gallery layout is ignored, and only rail, slider and thumbs-below are offered.
- **Category menu label and menu text moved to nft-pro.** `Navigation::getMenuTree()` no longer reads `nebula_menu_label` or `nebula_menu_text`: without Pro each category's label is its name and its `headerText` is empty. The attributes, their data patches and the `ATTRIBUTE_MENU_*` constants stay here, so stored values survive. Their fields left `category_form.xml` and the Promotions tab; `CategoryFormFields` takes a new `sectionFields` argument (section id => field codes) through which another module adds fields to a Promotions section.
- **BREAKING: card brand line and chips move to NFT Pro.** `ViewModel\CardFields` keeps the size line and badge and gains a `providers` argument of `Model\Card\CardFieldProviderInterface` items that fill `brand` and `chips`; Free registers none, so those stay empty. `brandCode()`, `chipCodes()` and `MAX_CHIPS` are gone, and the `show_card_brand` and `card_chip_attributes` fields now ship in nft-pro. Stored values keep their config paths.
- **BREAKING: grouped specifications moved to nft-pro.** `Nebula\NftCore\ViewModel\SpecGroups` is now `Nebula\NftPro\ViewModel\SpecGroups`, and the `nebula_nft/catalog/specs_grouped` field and its default ship with nft-pro. Without Pro the product page shows one flat specification list; a stored `specs_grouped` value is ignored.
- **BREAKING: grid promo band and editorial tile move to nft-pro.** `ViewModel\GridPromo`, `ViewModel\GridTile`, `Block\GridTileBlock` and `Model\Config\Source\GridTileRotation` are now under `Nebula\NftPro`, with the seven `nebula_nft/catalog/grid_promo*` and `grid_tile*` fields and their defaults. The category attributes, their three data patches and the `GridPromoBlock` and `GridTileBlock` source models stay here; their attribute codes and `NONE` are on the new `Model\Category\GridSlot`, which `CategoryBottom`, `PdpBand` and the category form plugins now read. Stored values are kept. Code that named the old classes must switch to the `Nebula\NftPro` ones.
- **Product page jump bar moved to Nebula Pro.** The `jump` and `jump-tabs` product details variants, the jump bar markup and its CSS, and the five `pdp_jump_label_*` settings now ship in `nebula/magento2-nft-pro`. Free renders the `tabs` default. `view.phtml` renders the bar through the active variant's template, so a child theme can register its own.
- **BREAKING: guest section snapshot DI is now `sections` on `GuestSectionSnapshot`.** The `Nebula\NftCore\ViewModel\CustomerSectionData` view model is `Nebula\NftCore\ViewModel\GuestSectionSnapshot`, and its `defaultSectionDataKeys` argument is `sections`. Each value is no longer `true` or a JSON string but an item with a `mode`. To migrate a `di.xml`: change the `<type name>` to `Nebula\NftCore\ViewModel\GuestSectionSnapshot`, rename `<argument name="defaultSectionDataKeys">` to `<argument name="sections">`, turn every `<item name="x" xsi:type="boolean">true</item>` into `<item name="x" xsi:type="array"><item name="mode" xsi:type="string">live</item></item>`, and every `<item name="x" xsi:type="string">{"a":1}</item>` into `<item name="x" xsi:type="array"><item name="mode" xsi:type="string">fixed</item><item name="json" xsi:type="string">{"a":1}</item></item>`. The old argument name is not read, so an unmigrated module seeds every section as `{}`.
- **Speculation rules rebuilt.** The builder is now `Model/Speculation/RuleSet`, with three DI lists: excluded paths (a path and everything below it, no wildcards), excluded file types (extensions) and excluded link markers (CSS selectors). Templates opt a link out with `data-nebula-no-speculate`. The old `.no-preload` and `.do-not-prerender` classes are dropped from the defaults; nothing in the templates used them. Migrate any such opt-outs to `data-nebula-no-speculate`. Config, controller URL, ruleset tag and `Speculation-Rules` header are unchanged.
- **Variant picker modal uses single classes.** `nft-vp-modal__bar`, `__title`, `__close` and `__img` are now `nft-vp-modal-bar`, `-title`, `-close` and `-img`. The active pick carries `data-active` instead of `is-active`.

### Added

- **Search Synonyms work on OpenSearch.** `Plugin\Search\SynonymExpansion` runs after core's `MatchQuery` builder and offers every full-text clause again with each member of its Search Synonyms group swapped in, under a `dis_max`, so "wood" also finds products that say "timber" or "lumber". Quick search, the suggest dropdown and the Find popover all expand the same way, and groups keep their store view, website and global scope. A quoted phrase stays a phrase and `minimum_should_match` keeps its meaning, because each variant is matched on its own instead of joined into one string. nft-core now requires `magento/module-elasticsearch`.

- **StoreInfo view models.** `ViewModel\FooterSocials` (the configured networks for every footer variant's social row), `ViewModel\StoreDetails` (address lines, phones, WhatsApp, e-mail, opening hours and VAT, CoC and IBAN, for the footer band and contact page) and `ViewModel\StoreInfoSchema` (StoreInfo's JSON-LD only when Nebula SEO prints no Organization). All read Siteation StoreInfo by duck typing and return nothing without it.
- **Contrast check for token colours.** `Model\Token\ColorMath::contrastRatio()`, `TokenValues::fromRaw()` and `Model\Token\ContrastCheck` measure WCAG contrast of the seven text and background pairs in both modes. `Observer\WarnLowContrast` warns, never refuses, after Storefront Appearance is saved with a failing pair, as one message with readable pair names.
- **Theme type guard.** `Plugin\Theme\RegistrationGuard` replaces `Registration::checkPhysicalThemes()`: a `Nebula/*` theme whose files are missing stays physical (warning logged) instead of being relabelled virtual, which took the storefront down with "Unable to find a physical ancestor". Any virtual row that still carries a `theme_path` is promoted back to physical once its files are present, so `setup:upgrade` heals a restored database. Each change drops the theme's untagged cache entries (`theme-by-id-<id>` and `theme<full path>`). Other vendors' missing themes are relabelled as before. The `UninstalledThemes` docblock and `nebula:nft:theme-audit` text no longer claim that a virtual theme without a path renders; on 2.4.9 it does not.
- **Design token editor.** `Model\Token\TokenList` lists every editable token; the five brand colours keep their Appearance fields and seven more (text, muted text and border colours, control and card radius, card and popover shadow) appear in a generated **Design Tokens** group under `nebula_nft/tokens/*`. Values are checked per type, `light-dark()` wrapped where the token defines it, and aliases are written as `var(--canonical)`. The `:root` rule is now built by Fylgja's Props Builder (new dependency `fylgja/props-builder` ^2.3) in `Model\Token\RootCss`, which keeps a token name ending in `-default` intact (Props Builder would drop the suffix); `ThemeConfig::rootVariables()` merges skin and token values so a name appears once. Colour helpers moved from `ThemeConfig` to `Model\Token\ColorMath` unchanged. New `de_DE` and `fr_FR` files carry the new admin strings.
- **Sticky header skin flag.** A skin manifest sets `"flags": { "header-position": "sticky" }` and
  the header bar stays at the top while scrolling; the USP topbar above it scrolls away. Sticky keeps the
  header in flow, so nothing shifts. `module.js` publishes `--nft-header-stuck`, which the sticky product
  page columns, bundle summary, jump bar and anchor jumps clear. Without the flag nothing changes.
- **Pro settings show locked in Free.** Without `Nebula_NftPro`, every config path in `ProTier::CONFIG_PATHS` renders disabled with a `nebula-pro-badge` and no inherit checkbox, and a section save drops Pro paths and Pro option values. Variant pickers show Pro variants greyed and unpickable, including ones whose manifest no longer ships in Free. On Nebula's category form every `ProTier::CATEGORY_ATTRIBUTES` field is disabled with a Pro note. `VariantPicker` and `CategoryFormFields` take `Edition`; a `di.xml` constructing them positionally must add it.
- **Pro tier list and edition marker.** `Nebula\NftCore\Model\Edition::isPro()` is true when `Nebula_NftPro` is enabled. `Nebula\NftCore\Model\Edition\ProTier` lists the Pro config paths, variants, category attributes and option values; anything not listed is Free.
- **`css/nft.css` module asset.** A module that also runs on Luma ships its Luma-facing `module.css` and an NFT-only `view/frontend/web/css/nft.css`. `Block\Assets::moduleStylesheets()` links every `nft.css` after every `module.css`, collected by a third `Registry` virtualType (`NftCssRegistry`). Nebula_Passkey is the first user.
- **Key fact tile formats.** `nebula_nft/catalog/key_fact_tile_formats` (store scope, one line per
  attribute code, `length_mm = Length | {value} mm`) gives the product page tiles their own label and value
  format. Either part may be left out; attributes without a line, the placement under the name and the
  specifications table keep the attribute label and raw value. `ProductHeading::tileFacts()`.
- **Account and Cart Display.** `nebula_nft/components/header_panel_display` picks how the header
  account menu and mini cart open: `popover` (under the icon, the default) or `side` (a modal side panel,
  a native `<dialog>`). Any other stored value reads as the popover. `ThemeConfig::headerPanelDisplay()`.
  The side panels open through `commandfor`/`command`, with a script fallback for browsers without it
  (Firefox before 144, Safari before 26.2).
- **Header Search Layout.** `nebula_nft/components/header_search_layout` picks how the search
  opens from the header icon: `sheet` (Compact sheet under the icon, the default) or `panel` (Header wide panel). Any other stored value reads as the sheet, and the data patch `MigrateHeaderSearchLayoutValues`
  rewrites the retired `takeover` value onto `sheet` so the admin select matches the storefront.
- **In stock line on product cards.** `nebula_nft/catalog/show_card_in_stock_text` (default off) shows
  the In Stock Text under the price on salable cards, in the category grid, search and the product slider,
  with the PDP's `c-stock-line` styling. A plugin on `ListItem::getStockLine()` can return a low stock
  message instead.
- **Category accent colour on the product page.** A category can carry `nebula_accent_color` (a hex,
  rgb() or hsl() colour, set under Promotions > Product page). The product page emits it as
  `--category-accent` on `.c-pdp-page` (wrapping the gallery, jump bar and band), taken from the category at `eyebrow_category_depth`, whatever the eyebrow
  source. No value, no property. Surface and ink are the skin's to derive. Needs the data patch
  `AddCategoryAccentColorAttribute` (`setup:upgrade`). `ViewModel\CategoryAccent`, and
  `CategoryResolver::idAtDepth()` now shared with the eyebrow.
- **Category path in product breadcrumbs.** `nebula_nft/catalog/breadcrumb_category_path` (default
  off): a product page opened without a category in its URL shows Home, the path to the product's
  deepest active category (the one `CategoryResolver` picks for the strip and brand spotlight) and
  the product, instead of Home and the product.
- **Product eyebrow source and badge.** `nebula_nft/catalog/eyebrow_source` (`brand` by default, `category`
  or `none`) picks the line above the product name. `category` links the product's category at
  `eyebrow_category_depth` (1 is the top menu category), optionally prefixed with its two digit menu
  position (`eyebrow_category_position`). `eyebrow_badge_attribute` shows an attribute value as a pill at
  the end of the line. `ViewModel\ProductHeading::categoryEyebrow()` and `badge()` read them.
- **Category bottom block.** `nebula_nft/catalog/bottom_block` (default empty, so off) names a
  CMS block shown after the product grid and pagination on every page of a category listing. A
  category overrides it with `nebula_bottom_block` (a block, "No bottom block", or follow the parent
  category, then the shop setting), so subcategories show their department's block.
  `ViewModel\CategoryBottom` resolves it, and `Block\Category\BottomBlock` tags the page with the
  category path so a parent's override change purges its subcategories.
- `Model\Search\ProductSuggestions`: the header dropdown's layer-based product lookup as a service, shared
  by `nft/search/suggest` and Nebula_Find's `find/suggest`.
- **`ThemeConfig::headerClasses()`**: the `classes` slots of the resolved header manifest, so a
  header template takes its restylable classes from the manifest.

- **Key facts as tiles and an in stock line on the product page.**
  `nebula_nft/catalog/key_fact_placement` (default `title`, today's list under the name) takes `tiles`:
  the SKU, and the brand when `brand_line_attribute` is set, stay as rows under the name, and the
  `key_fact_attributes` facts show as tiles after the short description. `in_stock_text` (default empty)
  shows a line such as "Available to order" for a salable product with no low stock message.
  `ViewModel\ProductHeading` gains `brandRow()`, `factsAsTiles()` and `inStockText()`.
- **Optional badge on product cards.** `nebula_nft/catalog/card_badge_attribute` (default empty)
  names a product attribute whose value shows as a badge over the card image; a dropdown shows its
  option label. `ViewModel\CardFields` reads it as `badge`, and the listing collection selects it like
  the other card fields, so the attribute needs no Used in Product Listing flag.
- **Subcategory nav follows the page container token.** `.nft-subcats` reads `--container-page`
  (fallback `80rem`), so it stays aligned when a skin widens the page.
- **Readable text on the admin secondary colour.** Setting the secondary brand colour now also
  emits `--color-on-secondary` (white or near black by luminance).
- **Readable text on the admin tertiary colour.** Setting the tertiary brand colour now also emits
  `--color-on-tertiary` (white or near black by luminance), as the primary colour does for on-primary.
- **Grid tile chrome tokens.** `.nft-grid-tile` takes `--grid-tile-padding` (default
  `1.5rem`), `--grid-tile-border` (default a 1px `--color-border` line) and `--grid-tile-bg` (default
  `--color-surface`), so a skin can run the tile flush and tinted. Unset, it renders as before.
- **Metric adjusted skin font fallback.** The font download also writes a
  `<Family> fallback` face that reshapes a local font (Arial, Georgia and a few more) with
  `size-adjust` and the ascent, descent and line gap overrides measured from the webfont, and the
  font token names it right after the family, so the page no longer shifts when the webfont swaps in.
  `"adjustFallback": false` on a role turns it off.
- **Skin font download.** `nebula:nft:skin-fonts:download <skin>` fetches the woff2 files of a
  role that declares `"provider": "fontsource"` into the skin module and writes its `@font-face`
  rules into `module.css`. Each role fetches only its own weight, style and subset combinations,
  files come only from the Fontsource CDN, and a weight, style or subset Fontsource does not have
  fails the command before anything is written.
- **Skin layout flags.** A skin manifest's `flags` entries whose name and string value are
  `[a-z0-9-]` words render as `<html data-nft-flag-<name>="<value>">`, so a skin selects an NFT
  layout option by name instead of shipping CSS. Nothing else in `flags` is emitted.
- **More from this category heading.** `nebula_nft/catalog/same_category_eyebrow` (default
  empty) sets a translatable label above the "More from <category>" heading, and
  `same_category_link` (default off) adds an "Explore the collection" link to the category beside
  it. `SameCategory::getEyebrow()` and `getCategoryLink()` read them.
- **Listing card for content product lists.** `Block\Product\ProductCards` loads products by id
  with the listing attributes and indexed prices, and hands out the `ListItem` card wired as on the
  category grid, so a list outside the catalog renders the same card with its brand, chips and size.
- **Product page brand line text.** `nebula_nft/catalog/brand_line_aside` (default empty) sets a
  text shown at the end of the brand line, opposite the brand, per store view. It shows only on
  products that have a brand line. `ProductHeading::brandAside()` reads it, and the theme styles it
  with `.c-pdp__brand-aside`.
- **Empty cart image.** `nebula_nft/cart/empty_image` (empty by default) takes an image upload
  (jpg, png, gif, webp, avif) for the empty cart block. `ViewModel\CartConfig::emptyImageUrl()` resolves it
  from `pub/media/nebula/cart/` or, for a seeded file, the media root, and returns an empty string when the
  file is missing.
- **Cart eyebrow and empty cart block.** `nebula_nft/cart/eyebrow` sets a line above the cart
  heading. `empty_title`, `empty_message`, `empty_button_label` and `empty_button_url` set a block an
  empty cart shows in place of the stock message; `empty_button_url` takes a store path or a full URL
  and falls back to the home page. All are empty by default, which renders nothing new.
  `ViewModel\CartConfig` reads them.
- **Sign in form copy.** `nebula_nft/login/eyebrow`, `heading` and `lead` (all empty by default)
  set the line above the sign in heading, the heading itself and a line under it per store view. Empty
  keeps no eyebrow, "Sign In" and no lead. The submit button keeps its own "Sign In" label.
  `ViewModel\LoginForm` reads them.
- **Newsletter band button and placeholder.** `nebula_nft/newsletter_band/button_text` and
  `placeholder` (empty by default) set the band's subscribe label and email placeholder per store view.
  Empty keeps "Subscribe" and "Enter your email". The footer form is unchanged.
- **Newsletter band setting.** `nebula_nft/newsletter_band/enabled` (default off) shows a full
  width newsletter signup above the footer. `eyebrow`, `heading`, `text` and `consent` set its copy per
  store view; an empty heading or text falls back to the theme default, and the consent note keeps
  links. `ViewModel\NewsletterBand` reads them.
- **Product card brand, chips and size.** Product cards (listing, search, related, upsell,
  cross-sell and the catalog widget) can show three optional attribute lines, all off by default.
  `nebula_nft/catalog/show_card_brand` (default off) shows the product page's
  `brand_line_attribute` above the name. `card_chip_attributes` (default empty) lists up to two
  attribute codes shown as chips, each with a visually hidden attribute label, and
  `card_size_attribute` (default empty) adds a size line. `ViewModel\CardFields` reads them, and
  `Plugin\Catalog\CardFieldAttributes` adds their codes to the listing collections so no card
  loads a product. `Model\Product\AttributeText` resolves option labels from the cached option
  list instead of one query per value, and `ProductHeading` now uses it too.
- **Cart delivery row.** `nebula_nft/cart/delivery_row` (default off) adds a Delivery row,
  "Calculated at checkout", to the cart totals while a physical quote has no shipping method. Once one
  is chosen the shipping total shows in its place. `delivery_row_label` and `delivery_row_value` set
  the wording (default empty, which reads "Delivery" and "Calculated at checkout", translatable).
- **Product page band.** A CMS block shown as a full width band below the product details,
  above reviews. `nebula_nft/catalog/pdp_band` (default off) and `pdp_band_block` set it per store; a
  category overrides it with `nebula_pdp_band_block` (a block, "No band", or the shop setting), and
  a subcategory with no value follows its parent. The category is the one `CategoryResolver` picks.
  `ViewModel\PdpBand` resolves the block, and the theme styles its markup with `.c-pdp-band`.
- **Product profile panel.** An opt in panel at the end of the product buy box built from
  attributes named in config (`nebula_nft/catalog/profile_enabled`, default off): a title attribute
  (`profile_title_attribute`, its label is the caption), comma separated fact attributes
  (`profile_fact_attributes`), a chip list from a multiselect or comma separated text attribute
  (`profile_chip_attribute`), and an optional link to the product's category (`profile_link`). The
  label above the title is `profile_eyebrow` (default "Product profile"). Parts without a value are
  left out, and a product with no title, facts or chips renders no panel. `Block\Product\Profile`
  renders it; `Model\Product\AttributeText` turns an attribute code into its label and display text.
- **Subcategory image nav.** The current category's children as image cards above the product
  grid: active, in menu, in position order, a tinted box where a child has no image. Off by default
  (`nebula_nft/catalog/subcategory_nav`); a category forces it on or off with
  `nebula_subcategory_nav`. `ViewModel\SubcategoryNav` builds the cards, styled in `module.css`.
- **Grid editorial tile.** CMS blocks shown as one full width tile on a grid row of a
  category's first product page. `nebula_nft/catalog/grid_tile` (default off), `grid_tile_block`,
  `grid_tile_row` (empty means row 2) and `grid_tile_rotation` (`off` or `rotate`) set it per store; a
  category overrides the blocks and row with `nebula_grid_tile_block` (now a multiselect, stored comma
  separated, a single value is a list of one) and `nebula_grid_tile_row`. With rotation on, every listed
  block is rendered and `js/module.js` (`nftGridTile`) shows one at random per page view, so the page
  cache stays one entry per category; without JavaScript the first block shows. Every listed block's
  `cms_b_` tag goes on the page. `ViewModel\GridPromo::resolve()` accepts a block list and returns
  `identifiers` and `identities`. The old card count (`grid_tile_position`,
  `nebula_grid_tile_position`) is read for one release when no row is set, converted to a row for four
  columns, and is no longer editable. `ViewModel\GridTile` resolves the slot, and `GridTile::placement()`
  moves a tile on the promo band's row one row down.
- **Contact form copy.** `nebula_nft/contact/eyebrow`, `heading` and `button_label` (all empty by
  default) set the line above the contact form heading, the heading itself and the submit label per store view.
  Empty keeps no eyebrow, "Contact Us" and "Submit", so other forms keep their own "Submit".
- **Review form disclosure.** `nebula_nft/catalog/review_form_disclosure` (default off) puts the
  product page write a review form behind a native details/summary, closed on load. `review_form_disclosure_label`
  sets the summary text (default "Share your experience", translatable). A link to `#review-form` opens it.
- **Custom options disclosure.** `nebula_nft/catalog/options_disclosure` (default off) wraps the product page
  custom options in a native details/summary. `options_disclosure_label` sets the summary text (default
  "Customize", translatable) and `options_disclosure_collapsed` starts it closed. A required option or a
  preselected value always renders it open.
- **Product page brand line, key facts and related fallback.**
  `nebula_nft/catalog/brand_line_attribute` (default empty) shows an attribute's value above the
  product name. `key_fact_attributes` lists the attributes under the name, in order, with a
  label and value per fact (default empty, which keeps the built-in SKU, color, material and size). `same_category_strip` gains a third
  value, 2, that shows the "More from <category>" row only when the product has no related
  products, and `same_category_limit` sets its product count. `ViewModel\ProductHeading` reads
  the brand line and the facts.
  Key facts skip a configurable product's super attributes, so they never repeat its swatches.
- **Grid promo band.** A CMS block shown as a full width row after row N of a category's
  first product page. `nebula_nft/catalog/grid_promo` (default off), `grid_promo_block` and
  `grid_promo_position` (default 2 rows) set it per store; a category overrides both with
  `nebula_grid_promo_block` (a block, "No promo", or the shop setting) and
  `nebula_grid_promo_position`. `ViewModel\GridPromo` resolves the slot.
- **Contact page split layout.** `nebula_nft/contact/layout` picks single (the form only,
  default) or split, which puts the `nft_contact_story` CMS block on the left and the form on the
  right. `ViewModel\ContactLayout` resolves the setting, and an unknown value or an empty story
  block keeps the single column.
- **Product page CMS slots and a same category strip.** Two widget containers on the product
  page, `nft.product.buybox.after` and `nft.product.details.after`, and an opt in "More from
  <category>" row (`nebula_nft/catalog/same_category_strip`, default off). The layout composer now
  accepts `as` and `label` on a container.
- **Theme home sections setting.** `nebula_nft/home/theme_sections` decides whether the
  home page keeps the theme's hero, features strip and promo: hide them when the page holds Nebula
  Content builder content (default), always show, or always hide. The observer adds the
  `nft_home_sections_off` handle, which the theme uses to remove the three blocks.
- **Product highlights panel.** `ViewModel\ProductHighlights` builds a product page panel from
  attributes mapped under `nebula_nft/product_highlights`: a heading, a title attribute, fact attributes,
  one list attribute (multiselect options, or text split per line) and a link to the current or deepest
  category. Off by default; unknown codes and empty values are left out. The category link alone never
  makes a panel: at least one title, fact or list value is required.
- **Bundle page layout setting.** `nebula_nft/catalog/bundle_layout` picks layout A, B or C
  for bundle product pages at store view scope, default A. A bundle product can override it with
  the `nebula_bundle_layout` attribute (Design section, store view scope, "Use shop setting" by
  default). `Model\BundleLayout` resolves the product value, else the shop setting, else A.
- **`ViewModel\ProductStrip`.** Records for the recently viewed and recently compared
  strips, with the price in the base currency, and the current currency's rate, format and labels
  for the page that shows them.

- **`DownloadableData::cards()`.** One card per downloadable link (title, initials, price
  label, checked state, sample URL) for the link picker, and an `i18n.chooseLink` string in the
  live-price payload.

- **`ViewModel\OptionalViewModel`**, a resolver for view models from packages the stack does
  not require: `get($class)` returns the shared instance or null when the class is missing or
  unbuildable, cached per class. Exists so theme layouts can stop naming external classes as
  object arguments, where a missing class is a storefront-wide 500.
- **`ViewModel\OrderPages`**, for the customer account's order pages: each line's chosen options
  (read by Nebula_Checkout's `OrderItemOptions` when the checkout is installed, a soft seam covered
  by `CrossStackSeamTest`) and the tabs to an order's invoices, shipments and refunds. The
  package now declares `magento/module-sales`, which it already listed in its load order.
- **`ViewModel\OrderDocuments`**, for an order's invoice, shipment and refund pages and their
  print pages: the documents a page shows (the one a print page was asked for, else all of the
  type), their lines, totals, tracking numbers and storefront comments, and the print and back
  links for customer and guest routes.

### Added

#### Build

- **`bin/magento nebula:nft:build`**: one command that regenerates the theme's generated Tailwind
  inputs and then compiles the theme assets, in that order. The Magento side calls the Node one
  because only it can resolve where the theme is without counting `../` levels. `--scanned-only`
  leaves the module-derived files alone, `--no-compile` stops after regenerating, and a Composer
  install with no `node_modules` is reported as the supported state it is.
- **`Model/Tailwind/TemplateClassScanner::files()`**: the file list the scan reads, made public so a
  staleness check has the same answer rather than a second opinion.

#### Skin and variant engines

- **Skin engine.** `Model/Skin/Registry` discovers skin manifests from
  `Magento_Theme/templates/skins/*.json` (`key`, `label`, `tokens`, `variants`, `flags`, `order`,
  `default`), cached under its own id/tag. A store-scoped `nebula_nft/skin/active` field exposes them in
  admin. Token overrides merge into `ViewModel/ThemeConfig::cssVarDeclarations()` and ride the existing
  `<html style="--…">` route, so a skin can override **any** token, CSP-clean, FPC-safe, no rebuild.
  A skin is a token set and never ships CSS; the stylesheet is always the theme's one build. Ships
  `default` and `midnight` (demo) manifests.
- **Variant engine.** `Model/Variant/Registry`, `Model/Config/Source/Variant` and
  `Block/Adminhtml/System/Config/VariantPicker` provide admin-selectable header, menu, footer and
  product-card variants from co-located JSON manifests. Precedence: admin choice → active skin → registry
  default.

#### Build and asset pipeline

- **Vite manifest resolution.** `ViewModel/Assets/ViteManifest` maps a logical entry (`nft-core`,
  `nft-catalog`, `nft-customer`, `nft-checkout`, `nft-orders`) to its content-hashed URL; `Block/Assets`
  emits `type="module"` script and style tags. This retires Magento's `static/version<N>` cache-busting and
  the stale-asset class of bug that came with it.
- **Vite HMR dev mode.** `bin/magento nebula:nft:vite-hmr --enable|--disable` plus
  `Model/Csp/ViteHmrCollector`, a **developer-mode-only** CSP relaxation for the HMR socket. The production
  policy is untouched.
- **Content-scan generator.** `bin/magento nebula:nft-tailwind:sources` scans every theme
  `<Vendor_Module>/templates` `.phtml` **and** `.json` (variant manifests included) plus configured
  companion modules, and writes `web/css/source/generated/tailwind-scanned.txt`. It extracts all three ways
  a class reaches Magento markup: static `class=""`, PHP class-string variables, and Alpine `:class` nested
  literals. This permanently closes the "Tailwind only scans files inside the Vite root" gap that caused
  nine separate render defects, and retires the hand-maintained safelist. `--scanned-only` regenerates just
  the safelist.
- **Module-CSS registration.** `Model/Tailwind/SourceGenerator` discovers every module shipping
  `view/frontend/css/module.css` and emits a plain `@import` manifest included by **both** skins. A module
  can ship a token-consuming stylesheet with no theme edit and no Tailwind dependency.
- **JSON layout composer.** `Model/LayoutComposer` + `Model/LayoutDefinitionValidator` +
  `bin/magento nebula:nft-layout:generate` compile small JSON page definitions into standard Magento
  layout XML at runtime, page composition in JSON, with no parallel rendering engine.

#### Storefront data and features

- Curated view models for templates and Alpine: `GalleryData`, `SwatchData`, `ListingSwatches`,
  `CatalogConfig`, `CustomerSectionData`, `Navigation`, `Price`, `ProductImage`, `Directory`,
  `ShippingEstimator`, `DownloadableData`, `CategoryBanner`, `Locale`, `Store`, `StoreConfig`, `Cookie`,
  `Icons`, `Logo`, `LoginAsCustomer`, `ReCaptcha`, `BundleData`, surfaced through the `#nft-globals` and
  `#nft-section-data` JSON-island contract (`Block/Globals`, `Block/SectionData`).
- **Listing performance.** Per-item cacheable listing cards (`Block/Product/ListItem`, with a cache key
  covering customer group, currency and category-vs-search context), `Block/Product/Listing/ConfigurableCard`,
  and a lazy variant-image callback controller (`Controller/Product/Media`).
- **Speculation Rules.** `Controller/Speculation/Rules`, `ViewModel/SpeculationRules` and a response header
  provider, with an admin *Performance* group (method / eagerness; defaults `prefetch` / `moderate`,
  private paths, the store switcher and search results (`catalogsearch`) excluded). Links are also excluded by markup (`.no-preload`,
  `.do-not-prerender`, `[download]`, `[rel~=nofollow]`, `[target]`, set in di.xml as
  `excludeSelectors`), the ruleset is tagged `nebula-nft`, and eagerness offers `immediate`.
- **Admin appearance configuration**: brand primary/secondary/tertiary colours, default colour mode and
  light/dark toggle, a logo group (dark-mode logo, monochrome header/footer logo, footer logo on/off), and a
  catalog group (expand first layered filter, show card swatches, show card buy button).
- `Setup/RecurringData` enables the NFT theme on `setup:upgrade`, once per install.
- `Controller/Cart/GiftMessage` and `Controller/Order/Cancel`.

### Changed

- **Root custom properties in a `<style>` tag.** The skin and brand-colour custom properties no longer
  ride a `style` attribute on `<html>` (about 120 declarations on one element). `Block\ThemeHead::rootVarsCss()`
  returns them as one `:root{…}` rule, which the theme's `theme-head.phtml` renders through `$secureRenderer`,
  so the content hash lands in `style-src` and `Plugin\PageCachePolicies` replays it on a cache hit.
  `Observer\SetColorModeAttribute` keeps only the `data-*` attributes. Computed values are unchanged.

- **Promotions tab on Nebula's category form.** Every NFT category field now sits in one top level
  Promotions tab after Content, in all four views, split into Category hero (empty here, Pro's launcher
  goes in it), Product grid, Product page and Menu and navigation. The product gallery leaves Design, the
  subcategory nav and menu text no longer sit in Display Settings and General, and the stray Content tab is
  gone. Each section has a stable id (`nebula_promotions_*`). `nebula_grid_tile_position` is read only, its
  note pointing to Tile Row.
- **Card swatches honour core's "Show Swatches in Product List".** With
  `catalog/frontend/show_swatches_in_product_list` off, product cards show no swatches whatever
  `nebula_nft/catalog/show_card_swatches` says; NFT's toggle can only narrow core's.
- **`Block\SwatchSize`** hands the theme's view.xml `swatch_image` and `swatch_thumb` sizes to the swatch
  templates as CSS custom properties.
- `Block/Globals` renders the real `isLoggedIn` state, read from `httpContext` `CONTEXT_AUTH` so it stays
  FPC-safe, letting the customer-data store reconcile auth on load. Without it the header could stay
  logged-in after logout.
- The minicart's configurable-product image defaults to `itself`
  (`checkout/cart/configurable_product_image`), so the selected variant's own image appears instead of the
  grey parent.
- The NFT system-config section attaches to its own admin tab rather than the optional `qoliber_nebula` tab.

### Fixed

- **The home hero hands the h1 to the content**. `HomeThemeSections` adds
  the `nft_home_hero_h2` handle when the hero stays above content that prints its own h1.
- **Header Search Layout reaches the in-row field.** With the compact sheet chosen, the results of the field
  in the Compact, Centered (Inline Header Search) and Stacked headers hang from the field as a card about 36rem
  wide from 1024px up, instead of dropping across the full header. The wide panel keeps today's drop.
- **Child themes resolve like themes (T-06).** The Vite manifest, the skin and variant registries and
  the Tailwind source generator resolve through the active theme's fallback chain (`ActiveTheme::chainPaths()`
  via the new `Model/Theme/FallbackDirs`, NFT always the floor) instead of the hardcoded theme path. A child
  shipping its own `web/dist` serves its own bundle, a child shipping nothing inherits the parent's bundle,
  skins and variants, and a child adds or overrides a variant without touching the parent. Registry cache ids
  carry the chain fingerprint so stores on different chains cannot read each other's discovery back.

- **`ViewModel/CustomerFormData` puts a failed account post back on screen.** `EditPost` stashes the
  post and redirects to the form on every failure path, but `Controller\Account\Edit` consumes that
  key before any block runs and re-publishes it merged onto the stored customer as `customer_data`.
  Reading the obvious key returns nothing, so a wrong current password used to return a form filled
  with the address the shopper was trying to leave. This reads `customer_data`, guarded by an id
  check so a stale session key cannot show a previous visit's values.
- **The strict storefront CSP no longer disappears on a full-page-cache hit.** `Model/ActiveTheme`
  read the active theme off `getDesignTheme()`, which needs the design area loaded, and that does not
  happen when the cache answers a request. Every hit therefore looked like somebody else's storefront:
  `script-src` regained `'unsafe-inline'` and `'unsafe-eval'`, `object-src 'none'` and
  `style-src-attr` were dropped, and the mode fell back to report-only, on the majority of page views.
  The theme is now resolved from `getConfigurationDesignTheme()`, which reads configuration rather
  than render state, and the answer is three-valued so a request whose theme cannot be determined
  changes neither the policy nor the mode.
- **Adding a skin or variant manifest no longer needs a full cache flush.** `Model/Skin/Registry` and
  `Model/Variant/Registry` saved their discovered sets under private tags (`nebula_nft_skins`,
  `nebula_nft_variants`) that nothing anywhere cleaned, and which appeared in no `cache:status`,
  no `cache:clean` and no Cache Management screen, while reading in the source exactly like targeted
  invalidation somebody had implemented. Both now save through Magento's `collections` cache type, so
  `bin/magento cache:clean collections` picks a new manifest up. Not a cache type of this module's
  own, deliberately: a newly declared type arrives **disabled** on an existing install and
  `setup:upgrade` does not enable it, which would have traded a stale cache for a silent filesystem
  scan on every request.
- **A build can no longer be compiled from a stale generated safelist.** `tailwind-scanned.txt` is
  written by a Magento command, nothing regenerated it during a build, and nothing checked it, so a
  class added to a template and never harvested compiled nowhere and its element rendered unstyled.
  `Model/Tailwind/SourceGenerator` now records `inputs-sha256`, a digest of the files it read, which
  the theme's `generated:sources` gate recomputes on every build. It hashes inputs rather than
  re-running the scan on purpose: regenerating needs a booted application, and a JavaScript
  reimplementation of the class extractor would put one grammar in two places.
- **Installing this module no longer replaces a storefront theme somebody already chose.**
  `SetDefaultTheme` wrote `design/theme/theme_id` at default scope unconditionally, so `composer require`
  onto an existing store silently swapped its theme on the next `setup:upgrade`. It now claims only an
  *unclaimed* storefront: nothing configured, a dangling id that no longer resolves, or one of Magento's
  stock Blank/Luma themes. Anything else is left alone, and a fresh install still needs no manual step in
  Design Configuration.
- **The storefront CSP no longer reaches store views this theme does not own.** The policy and the
  enforce mode both ship in `etc/config.xml` under `<default>`, which is the fallback for every store
  view in the installation and carries no theme dimension. Installing this module therefore hardened
  every storefront in the install: a view on Luma lost `'unsafe-inline'`, which RequireJS and
  `x-magento-init` both need, and `'unsafe-eval'`, which Knockout needs, and broke on the next cache
  flush with nothing in any log. The exception is now made per render. `Model/ActiveTheme` answers
  whether the active theme is NFT or inherits from it, so a merchant's customised copy still counts;
  `Model/Csp/OffNftBaselineCollector` hands a view that is not NFT's exactly Magento's own `script-src`
  and `style-src` back; `StyleAttrCollector` and `ResourceHardeningCollector` contribute nothing there;
  and `Plugin/Csp/StorefrontMode` returns report-only, which is Magento's own default, unless a merchant
  has stored a mode of their own at any scope. NFT's own store views are unchanged, enforce included.
- **The theme is now actually activated on a store that already existed.** The claim was a data patch, and
  Magento registers themes in `Magento_Theme`'s recurring data script, which runs after every module's data
  patches. So on any store that met this package through `composer require`, the patch looked up a theme row
  that did not exist yet, wrote nothing, and was recorded as applied. A data patch runs exactly once, so it
  could never self-correct. Only a fresh `setup:install`, which runs both in one pass, appeared to work.
  The claim moved to `Setup/RecurringData`, which runs after theme registration on every `setup:upgrade`.
  It is attempted **once per install** and the attempt is recorded in
  `nebula_nft/setup/default_theme_claimed`, so a merchant who moves the storefront back to Luma keeps it.
  Delete that config row to offer the storefront again.
- **Skin, variant and appearance changes now purge full-page cache.**
  `Model/Config/Backend/AppearanceCache` cleans `full_page` and `block_html` on save and delete, wired as
  `<backend_model>` on all 10 render-affecting fields. Previously a skin switch appeared not to take: the
  stylesheet `<link>` is baked into the cached page shell, and `cache:clean` only drops *invalidated* tags,
  so the old look survived until the TTL expired or someone ran `cache:flush`.

### Removed

- **The native checkout moved to `nebula/magento2-checkout`**: `Block/Checkout`, the four `nft/checkout/*`
  JSON controllers, `ReCaptchaValidator`, `MollieRedirectResolver` and the checkout admin configuration all
  left this package. Installing the NFT stack still gets a checkout; it is now a standalone, theme-agnostic
  module.
- **The `PREVIEW_SKINS` gate is gone entirely.** Fylgja was its only entry and reached 100% measured
  parity, so the whole mechanism was removed rather than emptied; every registered skin now carries an
  unqualified admin label. Gate an incomplete skin in its own manifest instead.

### Security

- **Strict, eval-free storefront CSP by default** (`etc/config.xml`): `script-src 'self'` with inline, eval
  and dynamic all disabled; `object-src 'none'` via `Model/Csp/ResourceHardeningCollector`; and a split
  `style-src` (hashed) / `style-src-attr` (`'unsafe-inline'`) via `Model/Csp/StyleAttrCollector`.
- The storefront policy ships in **enforce** mode, flipped only after a full report-only pass showed zero
  violations across home, category, PDP, cart, checkout, login, contact and search, on both full-page-cache
  miss **and** hit.
- Inline scripts are allowed by sha256 content hash rather than nonce, so the allowance survives full-page
  cache and Varnish.

### Development

- PHPStan **level 6 with a zero baseline**, running in CI through the monorepo's root Composer harness, a
  gate that could not exist before the monorepo, because this package's siblings could not resolve in
  standalone CI.

[Unreleased]: https://github.com/Nebula-Suite/nebula-frontend/commits/main
