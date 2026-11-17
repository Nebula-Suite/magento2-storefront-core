<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Whether the layered filters show as a sidebar column or as an off-canvas panel
 * (Siteation/nebula-frontend#943).
 *
 * Automatic keeps the sidebar wherever the page has a sidebar column and uses the panel
 * everywhere else. An empty page layout means the page takes its layout from layout XML,
 * which is a sidebar layout on every layered page, so it counts as one.
 */
class FiltersPresentation
{
    public const XML_PATH = 'nebula_nft/catalog/filters_presentation';

    public const AUTO = 'auto';
    public const SIDEBAR = 'sidebar';
    public const OFFCANVAS = 'offcanvas';
    public const MODES = [self::AUTO, self::SIDEBAR, self::OFFCANVAS];

    /** Page layouts that render the `sidebar.main` container. */
    public const SIDEBAR_LAYOUTS = ['2columns-left', '2columns-right', '3columns'];

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * The store setting; anything unknown reads as Automatic.
     *
     * @return string
     */
    public function setting(): string
    {
        $value = (string) $this->scopeConfig->getValue(self::XML_PATH, ScopeInterface::SCOPE_STORE);

        return in_array($value, self::MODES, true) ? $value : self::AUTO;
    }

    /**
     * Resolve the store setting against a page layout.
     *
     * @param string $pageLayout the layout set on the page, empty when layout XML decides
     * @return string `sidebar` or `offcanvas`
     */
    public function resolve(string $pageLayout): string
    {
        $setting = $this->setting();
        if ($setting !== self::AUTO) {
            return $setting;
        }

        return $pageLayout === '' || in_array($pageLayout, self::SIDEBAR_LAYOUTS, true)
            ? self::SIDEBAR
            : self::OFFCANVAS;
    }
}
