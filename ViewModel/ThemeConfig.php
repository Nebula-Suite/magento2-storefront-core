<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\Model\Config\Source\DarkMode;
use Nebula\NftCore\Model\Config\Source\HeaderFooterBg;
use Nebula\NftCore\Model\Css\ValueSanitizer;
use Nebula\NftCore\Model\Font\FontGenerator;
use Nebula\NftCore\Model\Skin\Registry as SkinRegistry;
use Nebula\NftCore\Model\Token\ColorMath;
use Nebula\NftCore\Model\Token\TokenList;
use Nebula\NftCore\Model\Token\TokenValues;
use Nebula\NftCore\Model\Variant\Registry;

/**
 * Storefront appearance settings for the NFT theme: brand colours and colour
 * mode. Backs Stores > Configuration > Nebula NFT > Appearance.
 *
 * Brand colours are injected at runtime as CSS custom properties in root.phtml,
 * so the whole site (which styles via var(--color-primary) etc.) restyles with
 * no asset rebuild. The admin picks only base colours: hover/active tints
 * derive in CSS (color-mix) and the readable text colour on primary is computed
 * here. See proposals/02-theming.md.
 */
class ThemeConfig implements ArgumentInterface
{
    public const SEARCH_LAYOUT_SHEET = 'sheet';
    public const SEARCH_LAYOUT_PANEL = 'panel';
    public const PANEL_DISPLAY_POPOVER = 'popover';
    public const PANEL_DISPLAY_SIDE = 'side';
    public const MENU_PANEL_STYLES = ['columns', 'editorial'];

    private const XML_WISHLIST_ACTIVE = 'wishlist/general/active';
    private const XML_REVIEW_ACTIVE = 'catalog/review/active';
    private const XML_NEWSLETTER_ACTIVE = 'newsletter/general/active';
    private const XML_PRIMARY = 'nebula_nft/appearance/primary_color';
    private const XML_SECONDARY = 'nebula_nft/appearance/secondary_color';
    private const XML_TERTIARY = 'nebula_nft/appearance/tertiary_color';
    private const XML_BACKGROUND = 'nebula_nft/appearance/background_color';
    private const XML_SURFACE = 'nebula_nft/appearance/surface_color';
    private const XML_HEADER_BG = 'nebula_nft/appearance/header_background';
    private const XML_FOOTER_BG = 'nebula_nft/appearance/footer_background';
    private const XML_FOOTER_WORDMARK = 'nebula_nft/appearance/footer_wordmark';
    private const XML_FOOTER_TAGLINE = 'nebula_nft/appearance/footer_tagline';
    private const XML_FOOTER_CENTRE_TEXT = 'nebula_nft/appearance/footer_centre_text';
    private const XML_FOOTER_BACK_TO_TOP = 'nebula_nft/appearance/footer_back_to_top';
    private const XML_FOOTER_COPYRIGHT = 'design/footer/copyright';
    private const XML_STORE_NAME = 'general/store_information/name';
    private const XML_DARK_DEFAULT = 'nebula_nft/appearance/dark_mode_default';
    private const XML_DARK_TOGGLE = 'nebula_nft/appearance/dark_mode_toggle';
    private const XML_HEADER_VARIANT = 'nebula_nft/components/header_variant';
    private const XML_HEADER_SEARCH_INLINE = 'nebula_nft/components/header_search_inline';
    private const XML_HEADER_HIDE_UTILITY = 'nebula_nft/components/header_hide_utility';
    private const XML_HEADER_SEARCH_PLACEHOLDER = 'nebula_nft/components/header_search_placeholder';
    private const XML_HEADER_SEARCH_BUTTON = 'nebula_nft/components/header_search_button';
    private const XML_HEADER_SEARCH_LAYOUT = 'nebula_nft/components/header_search_layout';
    private const XML_HEADER_PANEL_DISPLAY = 'nebula_nft/components/header_panel_display';
    private const XML_FOOTER_VARIANT = 'nebula_nft/components/footer_variant';
    private const XML_MENU_VARIANT = 'nebula_nft/components/menu_variant';
    private const XML_MENU_MOBILE_ROW = 'nebula_nft/components/menu_mobile_row';
    private const XML_CARD_VARIANT = 'nebula_nft/components/card_variant';
    private const XML_GALLERY_VARIANT = 'nebula_nft/components/gallery_variant';
    private const XML_PDP_DETAILS_VARIANT = 'nebula_nft/components/pdp_details_variant';
    private const XML_PDP_JUMP_LABEL = 'nebula_nft/components/pdp_jump_label_';
    private const XML_SKIN = 'nebula_nft/skin/active';

    /**
     * Memoised active-skin manifest. `false` = not yet resolved; `null` = resolved
     * to "no active skin"; array = the manifest.
     *
     * @var array<string,mixed>|null|false
     */
    private array|null|false $activeSkin = false;

    private readonly TokenValues $tokenValues;

    /** @var array{css: string, variables: array<string,string>, preloads: list<string>}|null */
    private ?array $configuredFonts = null;

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Registry $variantRegistry,
        private readonly SkinRegistry $skinRegistry,
        ?TokenValues $tokenValues = null,
        private readonly ?FontGenerator $fontGenerator = null
    ) {
        $this->tokenValues = $tokenValues ?? new TokenValues($scopeConfig, new TokenList());
    }

    /**
     * The active skin manifest for the current store: the merchant's stored choice, and the
     * manifest flagged `default` when nothing is stored or the stored key is unknown (a removed skin
     * package). Null only when no skin is registered at all (→ theme defaults from tokens.css). Read live from
     * store config, so switching skins in admin is immediate.
     *
     * The unstored case resolves through the registry and NOT through a default in
     * `etc/config.xml`, which would appear to work: getValue() hands a config.xml default back as
     * an ordinary stored value, indistinguishable here from a merchant selecting the same key by
     * hand. That is what made the skin branch unreachable for the component variants between
     * 2026-07-14 and 2026-09-09, and the comment in etc/config.xml keeps the full account.
     *
     * @return array<string,mixed>|null
     */
    public function activeSkin(): ?array
    {
        if ($this->activeSkin !== false) {
            return $this->activeSkin;
        }

        $key = (string) $this->scopeConfig->getValue(self::XML_SKIN, ScopeInterface::SCOPE_STORE);
        $skin = $key === '' ? null : $this->skinRegistry->get($key);
        if ($skin === null) {
            $default = $this->skinRegistry->default();
            $skin = $default === '' ? null : $this->skinRegistry->get($default);
        }

        return $this->activeSkin = $skin;
    }

    /** Active header variant key (validated; falls back to the registry default). */
    public function headerVariant(): string
    {
        return $this->variant(self::XML_HEADER_VARIANT, 'header');
    }

    /**
     * Whether a header that supports it shows the search as an open field instead of an icon.
     * Off by default.
     *
     * @return bool
     */
    public function headerSearchInline(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_HEADER_SEARCH_INLINE, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Whether the Wishlist feature is switched on for the store.
     *
     * @return bool
     */
    public function wishlistActive(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_WISHLIST_ACTIVE, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Whether product reviews are switched on for the store.
     *
     * @return bool
     */
    public function reviewsActive(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_REVIEW_ACTIVE, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Whether the Newsletter feature is switched on for the store.
     *
     * @return bool
     */
    public function newsletterActive(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_NEWSLETTER_ACTIVE, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Whether a header with a utility row (Stacked) leaves it out. Off by default.
     *
     * @return bool
     */
    public function headerHideUtility(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_HEADER_HIDE_UTILITY, ScopeInterface::SCOPE_STORE);
    }

    /**
     * The merchant's hint text for the header search field; empty when unset, so the template
     * falls back to its translated default.
     *
     * @return string
     */
    public function headerSearchPlaceholder(): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_HEADER_SEARCH_PLACEHOLDER, ScopeInterface::SCOPE_STORE));
    }

    /**
     * Whether the header search field carries a submit icon button. Off by default.
     *
     * @return bool
     */
    public function headerSearchButton(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_HEADER_SEARCH_BUTTON, ScopeInterface::SCOPE_STORE);
    }

    /**
     * How the search behind the header icon opens: the compact sheet under the icon (default) or the
     * header wide panel. Any other stored value, such as the retired `takeover`, reads as the sheet.
     *
     * @return string
     */
    public function headerSearchLayout(): string
    {
        $layout = (string) $this->scopeConfig->getValue(self::XML_HEADER_SEARCH_LAYOUT, ScopeInterface::SCOPE_STORE);

        return $layout === self::SEARCH_LAYOUT_PANEL ? $layout : self::SEARCH_LAYOUT_SHEET;
    }

    /**
     * How the header account menu and mini cart open: a popover under the icon (default) or a
     * side panel. Any other stored value reads as the popover.
     *
     * @return string
     */
    public function headerPanelDisplay(): string
    {
        $display = (string) $this->scopeConfig->getValue(self::XML_HEADER_PANEL_DISPLAY, ScopeInterface::SCOPE_STORE);

        return $display === self::PANEL_DISPLAY_SIDE ? $display : self::PANEL_DISPLAY_POPOVER;
    }

    /**
     * The class slots of the resolved header manifest (`classes`, keyed by role), so a merchant
     * restyles a header by overriding its manifest instead of its template. Non-string slots are
     * dropped; empty when the manifest declares none.
     *
     * @return array<string,string>
     */
    public function headerClasses(): array
    {
        $classes = $this->variantRegistry->get('header', $this->headerVariant())['classes'] ?? [];

        return is_array($classes) ? array_filter($classes, 'is_string') : [];
    }

    /** Active footer variant key. */
    public function footerVariant(): string
    {
        return $this->variant(self::XML_FOOTER_VARIANT, 'footer');
    }

    /** Active menu variant key. */
    public function menuVariant(): string
    {
        return $this->variant(self::XML_MENU_VARIANT, 'menu');
    }

    /**
     * The template a variant renders: the manifest's `template`, so a child theme can alias a variant to
     * a template it does not ship under the key's own name. Falls back to the `<type>/<key>.phtml`
     * convention when the manifest is unknown or names none.
     *
     * @param string $type Variant type, such as header, menu or footer.
     * @param string $key Variant key.
     * @return string Template reference for the Partial renderer.
     */
    public function variantTemplate(string $type, string $key): string
    {
        $template = $this->variantRegistry->get($type, $key)['template'] ?? '';

        return is_string($template) && $template !== ''
            ? $template
            : 'Magento_Theme::variants/' . $type . '/' . $key . '.phtml';
    }

    /**
     * Whether the departments menu opens from a labelled row under the header instead of the
     * hamburger on small screens. Off by default; has no effect on other menu variants.
     *
     * @return bool
     */
    public function menuMobileRow(): bool
    {
        return $this->menuVariant() === 'departments'
            && $this->scopeConfig->isSetFlag(self::XML_MENU_MOBILE_ROW, ScopeInterface::SCOPE_STORE);
    }

    /** Active product-card variant key (same precedence as the other components). */
    public function cardVariant(): string
    {
        return $this->variant(self::XML_CARD_VARIANT, 'card');
    }

    /**
     * Active PDP gallery layout key, with the same precedence as the other components. NftPro lets
     * the product's categories choose first, which is why the product is passed.
     *
     * @param ProductInterface|null $product
     * @return string
     */
    public function galleryVariant(?ProductInterface $product = null): string
    {
        return $this->variant(self::XML_GALLERY_VARIANT, 'gallery');
    }

    /** Active product details variant key: `tabs`, `jump` for stacked sections under a jump bar, or `jump-tabs`. */
    public function pdpDetailsVariant(): string
    {
        return $this->variant(self::XML_PDP_DETAILS_VARIANT, 'pdp-details');
    }

    /**
     * The shop's own jump bar label for a product page section, empty to keep the theme's.
     *
     * @param string $section details, more, band, reviews or related
     * @return string
     */
    public function pdpJumpLabel(string $section): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_PDP_JUMP_LABEL . $section, ScopeInterface::SCOPE_STORE));
    }

    /**
     * The manifest of the resolved gallery layout, for the per layout settings a template reads
     * (`stacked`, `mobile`, `sizes`). Empty when the theme ships no gallery layouts.
     *
     * @param ProductInterface|null $product
     * @return array<string,mixed>
     */
    public function galleryLayout(?ProductInterface $product = null): array
    {
        $key = $this->galleryVariant($product);

        return $key === '' ? [] : ($this->variantRegistry->get('gallery', $key) ?? []);
    }

    /**
     * The class slots of the active footer variant's manifest, keyed by role, so a merchant
     * restyles a footer part by editing its manifest instead of the template.
     *
     * @return array<string,string>
     */
    public function footerClasses(): array
    {
        $classes = $this->variantRegistry->get('footer', $this->footerVariant())['classes'] ?? [];

        return is_array($classes) ? array_filter($classes, 'is_string') : [];
    }

    /**
     * Resolve a stored variant key against the registry's known keys for its
     * type. Precedence: an explicit per-store admin selection wins; otherwise the
     * active skin's variant selection (if any) applies; otherwise the registry
     * default. So a skin can restyle component variants without overriding a
     * merchant's explicit choice, and a missing/invalid value never renders a
     * non-existent template.
     */
    private function variant(string $path, string $type): string
    {
        $value = (string) $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE);
        if (in_array($value, $this->variantRegistry->keys($type), true)) {
            return $value;
        }

        $skinVariant = (string) ($this->activeSkin()['variants'][$type] ?? '');
        if (in_array($skinVariant, $this->variantRegistry->keys($type), true)) {
            return $skinVariant;
        }

        return $this->variantRegistry->default($type);
    }

    public function primary(): string
    {
        return $this->color(self::XML_PRIMARY);
    }

    public function secondary(): string
    {
        return $this->color(self::XML_SECONDARY);
    }

    public function tertiary(): string
    {
        return $this->color(self::XML_TERTIARY);
    }

    public function backgroundColor(): string
    {
        return $this->color(self::XML_BACKGROUND);
    }

    public function surfaceColor(): string
    {
        return $this->color(self::XML_SURFACE);
    }

    public function headerBgClass(): string
    {
        $val = (string) $this->scopeConfig->getValue(self::XML_HEADER_BG, ScopeInterface::SCOPE_STORE);

        return $val === HeaderFooterBg::SURFACE ? 'bg-surface' : 'bg-bg';
    }

    public function footerBgClass(): string
    {
        $val = (string) $this->scopeConfig->getValue(self::XML_FOOTER_BG, ScopeInterface::SCOPE_STORE);

        return $val === HeaderFooterBg::SURFACE ? 'bg-surface' : 'bg-bg';
    }

    /**
     * The copyright line the merchant set under Content > Design > Configuration > Footer. Empty when unset.
     *
     * @return string
     */
    public function footerCopyright(): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_FOOTER_COPYRIGHT, ScopeInterface::SCOPE_STORE));
    }

    /**
     * The store name from General > Store Information, for the copyright fallback. Empty when unset.
     *
     * @return string
     */
    public function storeName(): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_STORE_NAME, ScopeInterface::SCOPE_STORE));
    }

    /**
     * The optional display line set across the footer width. Empty, the default, renders nothing.
     *
     * @return string
     */
    public function footerWordmark(): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_FOOTER_WORDMARK, ScopeInterface::SCOPE_STORE));
    }

    /**
     * The merchant's tagline under the footer logo. Empty when unset, so the variant shows its default.
     *
     * @return string
     */
    public function footerTagline(): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_FOOTER_TAGLINE, ScopeInterface::SCOPE_STORE));
    }

    /**
     * The footer tagline as display lines. The field is single-line text, so a "|" starts a new line
     * (a newline does too, for values set by import or config:set). Empty when unset.
     *
     * @return list<string>
     */
    public function footerTaglineLines(): array
    {
        $lines = preg_split('/\s*[|\r\n]+\s*/', $this->footerTagline()) ?: [];

        return array_values(array_filter($lines, static fn (string $line): bool => $line !== ''));
    }

    /**
     * The optional line in the middle of the footer's copyright row. Empty, the default, renders nothing.
     *
     * @return string
     */
    public function footerCentreText(): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_FOOTER_CENTRE_TEXT, ScopeInterface::SCOPE_STORE));
    }

    /**
     * Whether the footer's copyright row ends with a "Back to top" link. Off by default.
     *
     * @return bool
     */
    public function footerBackToTop(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_FOOTER_BACK_TO_TOP, ScopeInterface::SCOPE_STORE);
    }

    /** 'light' | 'dark' | 'auto'. */
    public function darkModeDefault(): string
    {
        $value = (string) $this->scopeConfig->getValue(self::XML_DARK_DEFAULT, ScopeInterface::SCOPE_STORE);

        return in_array($value, [DarkMode::LIGHT, DarkMode::DARK, DarkMode::AUTO], true)
            ? $value
            : DarkMode::LIGHT;
    }

    public function showToggle(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_DARK_TOGGLE, ScopeInterface::SCOPE_STORE);
    }

    /**
     * CSS custom-property declarations rendered as one :root rule in a <style> element
     * (Block\ThemeHead::rootVarsCss(), hashed for style-src) so the storefront restyles
     * with no asset rebuild.
     * Two sources, in this order:
     *   1. the active skin's declared fonts (--font-*), then its token overrides
     *      (any --token: --color-*, --radius-*, …), so a hand-set font token wins;
     *   2. the configured tokens from `Model\Token\TokenList` (Free: the five brand colours plus the
     *      derived on-primary, on-secondary and on-tertiary; Pro adds more), aliases included.
     * Brand colours come LAST so a merchant's explicit colour wins over the skin.
     * Empty when neither is configured, so no override is emitted.
     */
    public function cssVarDeclarations(): string
    {
        $declarations = [];
        foreach ($this->rootVariables() as $name => $value) {
            $declarations[] = '--' . $name . ':' . $value;
        }

        return implode(';', $declarations);
    }

    /**
     * The same custom properties as `cssVarDeclarations()`, as `name => value` without the leading
     * `--`. A later source overwrites an earlier one under the same name.
     *
     * @return array<string, string>
     */
    public function rootVariables(): array
    {
        $variables = [];
        foreach ([...$this->fontTokenDeclarations(), ...$this->skinTokenDeclarations()] as $declaration) {
            [$name, $value] = explode(':', $declaration, 2);
            $variables[substr($name, 2)] = $value;
        }

        foreach ($this->configuredFonts()['variables'] as $name => $stack) {
            $variables[ltrim((string) $name, '-')] = (string) $stack;
        }

        return array_replace($variables, $this->tokenValues->values($variables));
    }

    /**
     * The active skin's layout switches, as `name => value`, for `<html data-nft-flag-<name>>`.
     * Only a name and a string value both made of `[a-z0-9-]` pass; anything else in the manifest's
     * `flags` block is not a switch CSS can select on and is skipped. No skin, no flags.
     *
     * @return array<string, string>
     */
    public function skinFlags(): array
    {
        $flags = $this->activeSkin()['flags'] ?? [];
        if (!is_array($flags)) {
            return [];
        }

        $valid = [];
        foreach ($flags as $name => $value) {
            if (is_string($value) && $this->isFlagWord((string) $name) && $this->isFlagWord($value)) {
                $valid[(string) $name] = $value;
            }
        }

        return $valid;
    }

    /**
     * The shared menu panel a skin asks for through its flags. `style` is `columns` (intro, then
     * the groups as columns of links) or `editorial` (the same with each group's image), and ''
     * keeps the mosaic. `story` adds the item's image, or its first static block, as a card beside
     * the links. Column counts are CSS only (`menu-panel-columns`, `menu-panel-mobile-columns`).
     *
     * @return array{style: string, story: bool}
     */
    public function menuPanel(): array
    {
        $flags = $this->skinFlags();
        $style = $flags['menu-panel'] ?? '';

        return [
            'style' => in_array($style, self::MENU_PANEL_STYLES, true) ? $style : '',
            'story' => ($flags['menu-panel-story'] ?? '') === 'card',
        ];
    }

    private function isFlagWord(string $word): bool
    {
        return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*\z/', $word) === 1;
    }


    /**
     * Asset ids (`Module_Name::fonts/file.woff2`) of the font files the active skin asks to preload.
     *
     * @return string[]
     */
    public function fontPreloads(): array
    {
        $preloads = [];
        $configured = $this->configuredFonts()['variables'];
        foreach ($this->activeSkin()['fonts']['roles'] ?? [] as $role => $font) {
            if (isset($configured['--font-' . $role])) {
                continue;
            }
            array_push($preloads, ...($font['preload'] ?? []));
        }

        return array_values(array_unique($preloads));
    }

    /**
     * The `@font-face` rules of the fonts set in Appearance, '' when none is set.
     */
    public function configuredFontFaceCss(): string
    {
        return $this->configuredFonts()['css'];
    }

    /**
     * Media paths of the Appearance font files to preload.
     *
     * @return list<string>
     */
    public function configuredFontPreloads(): array
    {
        return $this->configuredFonts()['preloads'];
    }

    /**
     * @return array{css: string, variables: array<string,string>, preloads: list<string>}
     */
    private function configuredFonts(): array
    {
        return $this->configuredFonts ??= $this->fontGenerator?->stored() ?? ['css' => '', 'variables' => [], 'preloads' => []];
    }

    /**
     * The remote font stylesheet the active skin asks for, or '' for a self-hosted skin.
     */
    public function fontStylesheet(): string
    {
        return (string) ($this->activeSkin()['fonts']['stylesheet'] ?? '');
    }

    /**
     * The active skin's declared fonts as `--font-<role>` declarations. They come before the skin's
     * own tokens, so a skin that also sets the token by hand keeps the hand-set value. A downloaded
     * font with a fallback face gets that face right after it in the stack.
     *
     * @return string[]
     */
    private function fontTokenDeclarations(): array
    {
        $declarations = [];
        foreach ($this->activeSkin()['fonts']['roles'] ?? [] as $role => $font) {
            $adjusted = empty($font['download']['fallback']) ? [] : [$font['family'] . ' fallback'];
            $stack = ValueSanitizer::sanitize(implode(', ', [$font['family'], ...$adjusted, ...($font['fallbacks'] ?? [])]));
            if ($stack !== '') {
                $declarations[] = '--font-' . $role . ':' . $stack;
            }
        }

        return $declarations;
    }

    /**
     * The active skin's token overrides as "--name:value" declarations. Only
     * well-formed custom-property names are accepted and every value is sanitised
     * the same way as brand colours, so a manifest cannot break out of the :root
     * rule (defence in depth; manifests are developer-authored).
     *
     * @return string[]
     */
    private function skinTokenDeclarations(): array
    {
        $tokens = $this->activeSkin()['tokens'] ?? [];
        if (!is_array($tokens)) {
            return [];
        }

        $declarations = [];
        foreach ($tokens as $name => $value) {
            $name = (string) $name;
            if (!preg_match('/^--[a-z0-9-]+$/i', $name)) {
                continue;
            }
            $clean = ValueSanitizer::sanitize((string) $value);
            if ($clean !== '') {
                $declarations[] = $name . ':' . $clean;
            }
        }

        return $declarations;
    }

    /**
     * Read a configured colour, sanitised to characters valid in a CSS colour
     * token so it cannot break out of the inline <style> (defence in depth;
     * admin is trusted), then normalised so what reaches the token is a colour a
     * browser can actually use. Allows hex, rgb()/hsl()/oklch(), named colours and
     * `var()` of a known token.
     */
    private function color(string $path): string
    {
        return ColorMath::usable(
            ValueSanitizer::sanitize((string) $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE)),
            $this->tokenValues->names()
        );
    }
}
