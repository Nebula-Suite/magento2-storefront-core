<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Home;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\Model\Edition;

/**
 * Whether the home page keeps the demo hero, features strip and promo of the default skin.
 *
 * The shop setting under Stores > Configuration > Nebula > Nebula Frontend Theme (NFT) > Home Page
 * picks one of three modes: show them, hide them, or hide them only when the home page holds
 * builder content. The builder mode needs the Content Builder, so it is the default on Pro only;
 * on Free it reads as show. An unset or unknown value reads as the edition's default.
 */
class ThemeSections
{
    public const XML_PATH = 'nebula_nft/home/theme_sections';

    public const SHOW = 'show';
    public const BUILDER = 'builder';
    public const HIDE = 'hide';

    public const MODES = [self::SHOW, self::BUILDER, self::HIDE];

    /**
     * The layout handle that removes the theme sections.
     */
    public const HANDLE_OFF = 'nft_home_sections_off';

    /**
     * The layout handle that turns the hero heading into an h2.
     */
    public const HANDLE_HERO_H2 = 'nft_home_hero_h2';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Edition $edition
    ) {
    }

    /**
     * Resolve whether the theme sections render above the given home page content.
     *
     * @param string|null $content the CMS page's stored content
     * @param int|null $storeId
     * @return bool
     */
    public function shouldRender(?string $content, ?int $storeId = null): bool
    {
        $mode = (string) $this->scopeConfig->getValue(self::XML_PATH, ScopeInterface::SCOPE_STORE, $storeId);

        $mode = in_array($mode, self::MODES, true) ? $mode : self::BUILDER;
        if ($mode === self::BUILDER && !$this->edition->isPro()) {
            $mode = self::SHOW;
        }

        return match ($mode) {
            self::SHOW => true,
            self::HIDE => false,
            default => !self::isBuilderContent($content),
        };
    }

    /**
     * Whether stored content is a non-empty Nebula Content builder tree.
     *
     * Reads the envelope `{"_nebula":"content","tree":[...]}` directly rather than
     * through the builder module, because NFT must render without it installed.
     *
     * @param string|null $content
     * @return bool
     */
    public static function isBuilderContent(?string $content): bool
    {
        $content = trim((string) $content);
        if ($content === '' || $content[0] !== '{') {
            return false;
        }

        $decoded = json_decode($content, true);

        return is_array($decoded)
            && ($decoded['_nebula'] ?? null) === 'content'
            && is_array($decoded['tree'] ?? null)
            && $decoded['tree'] !== [];
    }

    /**
     * Whether the content already prints the page's h1, as an HTML tag or as a builder heading tag setting.
     *
     * @param string|null $content
     * @return bool
     */
    public static function hasOwnH1(?string $content): bool
    {
        return (bool) preg_match('/<h1[\s>]|"[a-z_]*(?:tag|level)"\s*:\s*"h1"/i', (string) $content);
    }
}
