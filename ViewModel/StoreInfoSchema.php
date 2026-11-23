<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Decides whether Siteation StoreInfo's own Store JSON-LD may print.
 *
 * Nebula SEO's Organization node already reads StoreInfo's hours and socials, so a second
 * Organization-like node next to it would make search engines see two businesses. StoreInfo's
 * node therefore only prints when StoreInfo's Schema Data setting is on and Nebula SEO is not
 * printing its Organization.
 */
class StoreInfoSchema implements ArgumentInterface
{
    private const STOREINFO_SCHEMA = 'siteation_storeinfo/schema_data/enabled';
    private const SEO_MODULE = 'Nebula_Seo';
    private const SEO_FLAGS = ['nebula_richsnippets/general/enabled', 'nebula_richsnippets/organization/enabled'];

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ModuleManager $moduleManager,
    ) {
    }

    /**
     * Whether StoreInfo's Store node should print on this request.
     *
     * @return bool
     */
    public function shouldRender(): bool
    {
        return $this->scopeConfig->isSetFlag(self::STOREINFO_SCHEMA, ScopeInterface::SCOPE_STORE)
            && !$this->seoPrintsOrganization();
    }

    /**
     * @return bool
     */
    private function seoPrintsOrganization(): bool
    {
        if (!$this->moduleManager->isEnabled(self::SEO_MODULE)) {
            return false;
        }
        foreach (self::SEO_FLAGS as $path) {
            if (!$this->scopeConfig->isSetFlag($path, ScopeInterface::SCOPE_STORE)) {
                return false;
            }
        }

        return true;
    }
}
