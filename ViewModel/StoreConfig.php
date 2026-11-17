<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Generic store-scoped system-config accessor for templates. Lets a template read
 * any `section/group/field` config value without its own view model.
 * Foundational: M3 (CSP/consent), checkout and later surfaces read config
 * through this.
 */
class StoreConfig implements ArgumentInterface
{
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /** Raw config value at the given path, resolved in the current store scope. */
    public function getStoreConfig(string $path): mixed
    {
        return $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE);
    }

    /** Config value interpreted as a boolean flag (1/true/yes → true). */
    public function isSetFlag(string $path): bool
    {
        return $this->scopeConfig->isSetFlag($path, ScopeInterface::SCOPE_STORE);
    }
}
