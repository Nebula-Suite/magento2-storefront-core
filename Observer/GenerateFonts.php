<?php

declare(strict_types=1);

namespace Nebula\NftCore\Observer;

use Fylgja\FontsProvider\ConfigException;
use Magento\Config\Model\ResourceModel\Config\Data\CollectionFactory;
use Magento\Framework\App\Cache\Type\Block as BlockCache;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\NftCore\Model\Font\FontGenerator;
use Nebula\NftCore\Model\Font\FontSettings;
use Psr\Log\LoggerInterface;

/**
 * After the nebula_nft section is saved with a changed font field, downloads the fonts of the saved
 * scope and of every scope below it that sets fonts of its own, since those mix their own fields
 * with the inherited ones.
 */
class GenerateFonts implements ObserverInterface
{
    public function __construct(
        private readonly FontGenerator $generator,
        private readonly CollectionFactory $configCollectionFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly ReinitableConfigInterface $appConfig,
        private readonly ManagerInterface $messageManager,
        private readonly LoggerInterface $logger,
        private readonly TypeListInterface $cacheTypeList
    ) {
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $event = $observer->getEvent();
        $changed = (array) ($event->getData('changed_paths') ?? []);
        if (array_filter($changed, [FontSettings::class, 'isFontPath']) === []) {
            return;
        }

        [$scopeType, $scopeId] = $this->savedScope((int) $event->getData('website'), (int) $event->getData('store'));
        $own = $this->scopesWithOwnFonts();
        foreach ($this->scopesFrom($scopeType, $scopeId) as [$type, $id]) {
            $key = $type . ':' . $id;
            if ($type !== ScopeConfigInterface::SCOPE_TYPE_DEFAULT && !isset($own[$key])) {
                $this->generator->clear($type, $id);
                continue;
            }
            $this->run($type, $id);
        }
        $this->appConfig->reinit();
        // The @font-face CSS and preloads are baked into page-cached HTML, as with AppearanceCache.
        foreach (['full_page', BlockCache::TYPE_IDENTIFIER] as $cacheType) {
            $this->cacheTypeList->cleanType($cacheType);
        }
    }

    private function run(string $type, int $id): void
    {
        try {
            ['saved' => $saved, 'warnings' => $warnings] = $this->generator->generate($type, $id);
        } catch (ConfigException $e) {
            [$saved, $warnings] = [false, $e->errors()];
        } catch (\Throwable $e) {
            $this->logger->error('Nebula fonts: ' . $e->getMessage(), ['exception' => $e]);
            [$saved, $warnings] = [false, [$e->getMessage()]];
        }
        if (!$saved) {
            $this->messageManager->addWarningMessage((string) __(
                'The fonts were not updated, the storefront keeps its previous fonts: %1',
                implode(' ', $warnings)
            ));
        } elseif ($warnings !== []) {
            $this->messageManager->addWarningMessage((string) __(
                'The fonts were updated with a note: %1',
                implode(' ', $warnings)
            ));
        }
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function savedScope(int $websiteId, int $storeId): array
    {
        if ($storeId > 0) {
            return [ScopeInterface::SCOPE_STORES, $storeId];
        }
        if ($websiteId > 0) {
            return [ScopeInterface::SCOPE_WEBSITES, $websiteId];
        }

        return [ScopeConfigInterface::SCOPE_TYPE_DEFAULT, 0];
    }

    /**
     * The saved scope first, then every scope below it.
     *
     * @return list<array{0: string, 1: int}>
     */
    private function scopesFrom(string $type, int $id): array
    {
        $scopes = [[$type, $id]];
        if ($type === ScopeInterface::SCOPE_STORES) {
            return $scopes;
        }
        foreach ($this->storeManager->getWebsites() as $website) {
            $websiteId = (int) $website->getId();
            if ($type === ScopeInterface::SCOPE_WEBSITES && $websiteId !== $id) {
                continue;
            }
            if ($type === ScopeConfigInterface::SCOPE_TYPE_DEFAULT) {
                $scopes[] = [ScopeInterface::SCOPE_WEBSITES, $websiteId];
            }
            foreach ($this->storeManager->getStores() as $store) {
                if ((int) $store->getWebsiteId() === $websiteId) {
                    $scopes[] = [ScopeInterface::SCOPE_STORES, (int) $store->getId()];
                }
            }
        }

        return $scopes;
    }

    /**
     * Scopes with a stored font field of their own, as "type:id".
     *
     * @return array<string,true>
     */
    private function scopesWithOwnFonts(): array
    {
        $collection = $this->configCollectionFactory->create()
            ->addFieldToFilter('path', ['like' => FontSettings::PATH_PREFIX . '%_font_%']);
        $scopes = [];
        foreach ($collection as $row) {
            if (FontSettings::isFontPath((string) $row->getData('path'))) {
                $scopes[$row->getData('scope') . ':' . (int) $row->getData('scope_id')] = true;
            }
        }

        return $scopes;
    }
}
