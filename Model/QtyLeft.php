<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model;

use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\ObjectManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * How many of a product a shopper can still buy, for an "Only N left" line.
 *
 * The same number core's own Stockqty block shows. With MSI that is the salable qty of the
 * website's stock (Magento_InventorySalesFrontendUi plugs it into the block): the legacy stock
 * item holds the default source only and ignores reservations, so on an MSI shop it overstates.
 * Without MSI it is core's legacy rule, the indexed qty less the out-of-stock threshold.
 *
 * MSI is optional for nft-core, so its interfaces are resolved only once the module list says
 * they exist, the same seam as the ReCaptcha and LoginAsCustomer view models. They are named as
 * strings because nothing here may require them to exist.
 */
class QtyLeft
{
    private const STOCK_BY_WEBSITE = 'Magento\\InventorySalesApi\\Model\\StockByWebsiteIdResolverInterface';
    private const STOCK_ITEM_CONFIGURATION = 'Magento\\InventoryConfigurationApi\\Api\\GetStockItemConfigurationInterface';
    private const SALABLE_QTY = 'Magento\\InventorySalesApi\\Api\\GetProductSalableQtyInterface';

    /** A broken MSI setup fails for every variant on every page; one line per request says it. */
    private bool $fallbackLogged = false;

    public function __construct(
        private readonly ModuleListInterface $moduleList,
        private readonly ObjectManagerInterface $objectManager,
        private readonly StockRegistryInterface $stockRegistry,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param Product $product
     * @return float|null the qty left, or null when the product's stock is not managed
     */
    public function get(Product $product): ?float
    {
        $websiteId = (int) $product->getStore()->getWebsiteId();

        if (
            $this->moduleList->has('Magento_InventorySalesApi')
            && $this->moduleList->has('Magento_InventoryConfigurationApi')
        ) {
            try {
                return $this->salableQty((string) $product->getSku(), $websiteId);
            } catch (\Throwable $e) {
                // The legacy numbers can overstate, so the fallback must leave a trace.
                if (!$this->fallbackLogged) {
                    $this->fallbackLogged = true;
                    $this->logger->warning('QtyLeft: MSI salable qty lookup failed, using legacy stock', [
                        'sku' => $product->getSku(),
                        'exception' => $e,
                    ]);
                }
            }
        }

        $item = $this->stockRegistry->getStockItem((int) $product->getId());
        if (!$item->getManageStock()) {
            return null;
        }
        $indexed = (float) $this->stockRegistry->getStockStatus((int) $product->getId(), $websiteId)->getQty();
        // Core shows nothing at zero stock, even when a negative out-of-stock threshold (backorders)
        // makes stock less threshold positive.
        if ($indexed <= 0) {
            return 0.0;
        }

        return $indexed - (float) $item->getMinQty();
    }

    /**
     * @param string $sku
     * @param int $websiteId
     * @return float|null
     */
    private function salableQty(string $sku, int $websiteId): ?float
    {
        $stockId = (int) $this->objectManager->get(self::STOCK_BY_WEBSITE)->execute($websiteId)->getStockId();
        if (!$this->objectManager->get(self::STOCK_ITEM_CONFIGURATION)->execute($sku, $stockId)->isManageStock()) {
            return null;
        }

        return (float) $this->objectManager->get(self::SALABLE_QTY)->execute($sku, $stockId);
    }
}
