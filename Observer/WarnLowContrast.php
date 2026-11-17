<?php

declare(strict_types=1);

namespace Nebula\NftCore\Observer;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Phrase;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\NftCore\Model\Skin\Registry as SkinRegistry;
use Nebula\NftCore\Model\Token\ContrastCheck;
use Nebula\NftCore\Model\Token\TokenList;
use Nebula\NftCore\Model\Token\TokenValues;

/**
 * Warns, never refuses, when the saved Storefront Appearance colours put text below WCAG AA.
 */
class WarnLowContrast implements ObserverInterface
{
    private const XML_SKIN = 'nebula_nft/skin/active';

    public function __construct(
        private readonly SkinRegistry $skinRegistry,
        private readonly TokenList $tokenList,
        private readonly TokenValues $tokenValues,
        private readonly ContrastCheck $contrastCheck,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager,
        private readonly ManagerInterface $messageManager
    ) {
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $storeId = (int) $observer->getEvent()->getData('store');
        $websiteId = (int) $observer->getEvent()->getData('website');

        $warnings = [];
        foreach ($this->storeManager->getStores() as $store) {
            if ($storeId !== 0 && (int) $store->getId() !== $storeId) {
                continue;
            }
            if ($storeId === 0 && $websiteId !== 0 && (int) $store->getWebsiteId() !== $websiteId) {
                continue;
            }
            foreach ($this->failures((int) $store->getId()) as $warning) {
                $warnings[$warning] = true;
            }
        }

        if ($warnings !== []) {
            $this->messageManager->addWarningMessage((string) __(
                'Contrast is below WCAG AA (%1:1) for: %2.',
                '4.5',
                implode('; ', array_keys($warnings))
            ));
        }
    }

    /**
     * @param int $storeId
     * @return list<string>
     */
    private function failures(int $storeId): array
    {
        $key = (string) $this->scopeConfig->getValue(self::XML_SKIN, ScopeInterface::SCOPE_STORE, $storeId);
        $manifest = $key === '' ? null : $this->skinRegistry->get($key);
        $manifest ??= $this->skinRegistry->get($this->skinRegistry->default());

        $base = [];
        foreach ((array) ($manifest['tokens'] ?? []) as $name => $value) {
            if (is_scalar($value) && preg_match('/^--([a-z0-9-]+)$/i', (string) $name, $match)) {
                $base[$match[1]] = (string) $value;
            }
        }
        $palette = array_replace($base, $this->tokenValues->fromRaw($this->storeRaw($storeId), $base));

        $warnings = [];
        foreach ($this->contrastCheck->check($palette) as $row) {
            if ($row['ratio'] === null || $row['ratio'] >= ContrastCheck::MIN_RATIO) {
                continue;
            }
            $warnings[] = (string) __(
                '%1 (%2:1, %3 mode)',
                $this->pairLabel($row['foreground'], $row['background']),
                rtrim(rtrim(number_format(floor($row['ratio'] * 10) / 10, 1, '.', ''), '0'), '.'),
                $row['mode'] === 'dark' ? __('dark') : __('light')
            );
        }

        return $warnings;
    }

    /**
     * @param int $storeId
     * @return array<string, string>
     */
    private function storeRaw(int $storeId): array
    {
        $raw = [];
        foreach ($this->tokenList->all() as $name => $definition) {
            if ($definition->configPath === '') {
                continue;
            }
            $value = (string) $this->scopeConfig->getValue(
                $definition->configPath,
                ScopeInterface::SCOPE_STORE,
                $storeId
            );
            if ($value !== '') {
                $raw[$name] = $value;
            }
        }

        return $raw;
    }

    /**
     * @param string $foreground
     * @param string $background
     * @return Phrase
     */
    private function pairLabel(string $foreground, string $background): Phrase
    {
        return match ($foreground . '|' . $background) {
            'color-fg|color-bg' => __('Text on the page background'),
            'color-muted|color-bg' => __('Muted text on the page background'),
            'color-fg|color-surface' => __('Text on surfaces'),
            'color-muted|color-surface' => __('Muted text on surfaces'),
            'color-on-primary|color-primary' => __('Text on Primary'),
            'color-on-secondary|color-secondary' => __('Text on Secondary'),
            'color-on-tertiary|color-tertiary' => __('Text on Tertiary'),
            default => __('A colour pair'),
        };
    }
}
