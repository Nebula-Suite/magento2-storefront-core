<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * The one extra link every menu variant draws after its categories.
 *
 * Read from Stores > Configuration > Nebula NFT > Menu Link. Text and link are empty by default
 * and the link renders only when both are set, so a shop that sets neither keeps its menu.
 */
class MenuLink implements ArgumentInterface
{
    public const XML_LABEL = 'nebula_nft/menu_link/label';
    public const XML_URL = 'nebula_nft/menu_link/url';
    public const XML_ARROW = 'nebula_nft/menu_link/arrow';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly UrlInterface $urlBuilder
    ) {
    }

    /**
     * @return bool whether the link has both text and a target
     */
    public function isEnabled(): bool
    {
        return $this->label() !== '' && $this->url() !== '';
    }

    /**
     * @return string the link text, or ''
     */
    public function label(): string
    {
        return $this->value(self::XML_LABEL);
    }

    /**
     * A full URL as configured, or a store path resolved against the store base URL.
     *
     * @return string the href, or '' when no link is set
     */
    public function href(): string
    {
        $url = $this->url();
        if ($url === '' || preg_match('#^(?:[a-z][a-z0-9+.-]*:|//)#i', $url)) {
            return $url;
        }

        return $this->urlBuilder->getUrl('', ['_direct' => ltrim($url, '/')]);
    }

    /**
     * @return bool whether a ↗ follows the text
     */
    public function hasArrow(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_ARROW, ScopeInterface::SCOPE_STORE);
    }

    /**
     * @return string the configured link, untouched
     */
    private function url(): string
    {
        return $this->value(self::XML_URL);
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
