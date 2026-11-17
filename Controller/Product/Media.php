<?php

declare(strict_types=1);

namespace Nebula\NftCore\Controller\Product;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable as ConfigurableType;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\LayoutInterface;
use Magento\PageCache\Model\Config as PageCacheConfig;
use Nebula\NftCore\Block\Product\Listing\ConfigurableCard;

/**
 * Lazy variant-image callback for the listing cards (nft/product/media?id=<id>).
 *
 * ConfigurableCard omits the per-variant images map from the inline card config
 * (it is roughly a third of a category page's HTML); nftConfigurable fetches it
 * from here the first time a shopper touches a swatch. The response is the same
 * shape the images used to carry inline, so the component merges it straight in.
 *
 * The payload is public product media (no session), so it is product-tagged and
 * served with public cache headers: Varnish/FPC caches it per product and only
 * hits PHP again after the product changes.
 */
class Media implements HttpGetActionInterface
{
    public function __construct(
        private readonly ResultFactory $resultFactory,
        private readonly RequestInterface $request,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly LayoutInterface $layout,
        private readonly PageCacheConfig $pageCacheConfig,
        private readonly Http $response
    ) {
    }

    public function execute(): Json
    {
        /** @var Json $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_JSON);

        $images = [];
        $product = $this->loadProduct((int) $this->request->getParam('id'));
        if ($product !== null) {
            /** @var ConfigurableCard $block */
            $block = $this->layout->createBlock(ConfigurableCard::class);
            $block->setProduct($product);
            $images = $block->getImagesConfig();

            // Product-tagged + publicly cacheable so FPC/Varnish serves repeats.
            $result->setHeader('X-Magento-Tags', implode(',', $product->getIdentities()));
            $this->response->setPublicHeaders($this->pageCacheConfig->getTtl());
        }

        $result->setData(['images' => $images]);

        return $result;
    }

    /**
     * Load an enabled configurable product, or null if the id is not one.
     */
    private function loadProduct(int $productId): ?ProductInterface
    {
        if ($productId <= 0) {
            return null;
        }
        try {
            $product = $this->productRepository->getById($productId);
        } catch (NoSuchEntityException) {
            return null;
        }
        if (
            $product->getTypeId() !== ConfigurableType::TYPE_CODE
            || (int) $product->getStatus() !== Status::STATUS_ENABLED
        ) {
            return null;
        }

        return $product;
    }
}
