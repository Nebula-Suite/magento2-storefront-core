<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * The copy of the mobile menu's default slot blocks: a heading above the menu, and a call to
 * action pinned below it.
 *
 * Read from Stores > Configuration > Nebula NFT > Mobile Menu. Every value is empty by default and
 * an empty value renders nothing, so a shop that sets none draws the drawer it always did.
 */
class MobileMenu implements ArgumentInterface
{
    public const XML_HEADING = 'nebula_nft/mobile_menu/heading';
    public const XML_FOOTER_TEXT = 'nebula_nft/mobile_menu/footer_text';
    public const XML_FOOTER_URL = 'nebula_nft/mobile_menu/footer_url';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @return string the line above the menu, or ''
     */
    public function heading(): string
    {
        return $this->value(self::XML_HEADING);
    }

    /**
     * @return string the pinned button text, or ''
     */
    public function footerText(): string
    {
        return $this->value(self::XML_FOOTER_TEXT);
    }

    /**
     * @return string where the pinned button goes, or ''
     */
    public function footerUrl(): string
    {
        return $this->value(self::XML_FOOTER_URL);
    }

    /**
     * Read one trimmed store-scoped value.
     *
     * @param string $path
     * @return string
     */
    private function value(string $path): string
    {
        return trim((string) $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE));
    }
}
