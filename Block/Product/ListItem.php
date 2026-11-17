<?php

declare(strict_types=1);

namespace Nebula\NftCore\Block\Product;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Block\Product\AbstractProduct;
use Magento\Catalog\Block\Product\Context;
use Magento\Catalog\Model\Product;
use Magento\Customer\Model\Context as CustomerContext;
use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\DataObject\IdentityInterface;
use Nebula\NftCore\Block\CardStyle;
use Nebula\NftCore\Block\Product\Listing\ConfigurableCard;
use Nebula\NftCore\Model\Listing\FilterKey;
use Nebula\NftCore\ViewModel\ProductHeading;

/**
 * One cacheable product-grid card (per-item block_html cache).
 *
 * list.phtml delegates each card to this block instead of rendering it inline,
 * so the (expensive) per-card work — the configurable jsonConfig + swatch build,
 * price and image rendering — is cached per product and reused across category
 * pages on the same store. On a full-page-cache MISS or an uncached context the
 * card renders once and is served from block_html thereafter; on a HIT the whole
 * page is already cached and this block never runs.
 *
 * Correctness rests on the cache key (getCacheKeyInfo) covering everything the
 * markup varies by: product, store, customer group and currency (prices), the
 * card-style variant, and the first-row position bucket (which drives the
 * eager/fetchpriority LCP attributes). getIdentities() tags the entry with the
 * single product so a product save invalidates just its cards. The add-to-cart
 * URL is emitted without uenc (getCardAddToCartUrl) so a cached card is not
 * pinned to the page it first rendered on — safe because the theme adds to cart
 * over AJAX and the no-JS POST simply falls back to the default redirect.
 */
class ListItem extends AbstractProduct implements IdentityInterface
{
    /** Card block_html cache TTL; product tags invalidate entries before this. */
    private const CACHE_LIFETIME = 86400;

    private HttpContext $appHttpContext;

    private ?string $liClass = null;

    private ?CardStyle $cardStyle = null;

    private FilterKey $filterKey;

    private ProductHeading $productHeading;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        HttpContext $httpContext,
        FilterKey $filterKey,
        ProductHeading $productHeading,
        array $data = []
    ) {
        $this->productHeading = $productHeading;
        $this->appHttpContext = $httpContext;
        $this->filterKey = $filterKey;
        parent::__construct($context, $data);
    }

    /**
     * The configurable-card child block (per-variant swatch/json config).
     */
    public function getConfigurableCard(): ?ConfigurableCard
    {
        $block = $this->getChildBlock('nft_card_configurable');

        return $block instanceof ConfigurableCard ? $block : null;
    }

    /**
     * Active product-card style variant wrapper class (registry "card" type),
     * memoised: it is the same for every card in the list.
     */
    public function getLiClass(): string
    {
        return $this->liClass ??= $this->getCardStyle()->liClass();
    }

    /**
     * The card's optional brand, chip and size lines for one product.
     *
     * @param ProductInterface $product
     * @return array{brand: string, chips: list<array{code: string, label: string, value: string}>, size: array{label: string, value: string}, badge: string}
     */
    public function getCardFields(ProductInterface $product): array
    {
        return $product instanceof Product
            ? $this->getCardStyle()->fields($product)
            : ['brand' => '', 'chips' => [], 'size' => ['label' => '', 'value' => ''], 'badge' => ''];
    }

    /**
     * The labels drawn over the card image, per corner, from every registered label provider.
     *
     * @param ProductInterface $product
     * @return array<string, list<array{text: string, position: string, priority: int, class: string, image: string}>>
     */
    public function getCardLabels(ProductInterface $product): array
    {
        return $product instanceof Product ? $this->getCardStyle()->labels($product) : [];
    }

    /**
     * Why the product cannot be ordered, from the registered providers; null for plain stock.
     *
     * @param ProductInterface $product
     * @return array{text: string, url: string, variant: string}|null
     */
    public function getNotSalableReason(ProductInterface $product): ?array
    {
        return $product instanceof Product ? $this->getCardStyle()->notSalableReason($product) : null;
    }

    /**
     * The availability line under the price. A plugin on this method can return a low stock message instead.
     *
     * @param ProductInterface $product
     * @return string Empty when cards show none or the product is not salable.
     */
    public function getStockLine(ProductInterface $product): string
    {
        return $product instanceof Product && $product->isSalable() ? $this->productHeading->cardInStockText() : '';
    }

    /**
     * The card style block, created once and shared by every card in the list.
     *
     * @return CardStyle
     */
    private function getCardStyle(): CardStyle
    {
        return $this->cardStyle ??= $this->getLayout()->createBlock(CardStyle::class);
    }

    /**
     * Which card affordances this context renders (swatches/buttons), as a
     * short cache-key discriminator: "00" on search (no view models wired),
     * "11" on a category listing. Prevents category and search cards for the
     * same product from colliding in block_html.
     */
    public function getAffordanceKey(): string
    {
        $config = $this->getCatalogConfig();
        $swatches = $config && $config->showCardSwatches() ? '1' : '0';
        $buttons = $config && $config->showCardButtons() ? '1' : '0';

        return $swatches . $buttons;
    }

    /**
     * Add-to-cart URL WITHOUT uenc, so the cached card is page-independent.
     */
    public function getCardAddToCartUrl(ProductInterface $product): string
    {
        return $this->getUrl('checkout/cart/add', [
            'product' => $product->getId(),
            '_secure' => $this->getRequest()->isSecure(),
        ]);
    }

    /**
     * @inheritDoc
     *
     * @return array<int, mixed>
     */
    public function getCacheKeyInfo()
    {
        $product = $this->getProduct();
        $store = $this->_storeManager->getStore();
        $index = (int) $this->getCardIndex();
        // Position bucket: LCP card (0), first row (eager, <4), rest (lazy).
        $bucket = $index === 0 ? 'p' : ($index < 4 ? 'e' : 'l');

        return [
            'NFT_PRODUCT_LIST_ITEM',
            $product ? (int) $product->getId() : 0,
            (int) $store->getId(),
            (string) $this->appHttpContext->getValue(CustomerContext::CONTEXT_GROUP),
            (string) $store->getCurrentCurrencyCode(),
            $bucket,
            // Card affordances differ by context (category vs search): the same
            // product must not share a cache entry between them.
            $this->getAffordanceKey(),
            $this->getLiClass(),
            $this->getCardStyle()->fieldsKey(),
            $this->productHeading->cardInStockText(),
            (string) $this->getTemplate(),
            // A colour filter repaints the tile (Magento_Swatches ProductImage plugin).
            $this->filterKey->forProduct($product, $this),
        ];
    }

    /**
     * Tag the cached card with just its product, so one product save clears it.
     *
     * @inheritDoc
     */
    public function getIdentities()
    {
        $product = $this->getProduct();

        return $product ? $product->getIdentities() : [];
    }

    /**
     * @inheritDoc
     */
    public function getCacheLifetime()
    {
        return self::CACHE_LIFETIME;
    }
}
