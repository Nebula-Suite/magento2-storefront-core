<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Model\Search;

use Magento\Catalog\Block\Product\ImageFactory;
use Magento\Catalog\Model\Layer\Resolver as LayerResolver;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Pricing\Price\FinalPrice;
use Magento\Catalog\Pricing\Price\FinalPriceInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Search\Model\Query;
use Magento\Store\Model\ScopeInterface;

/**
 * Product matches for a typed search term, already formatted for a dropdown.
 *
 * Reads the catalog search layer's product collection, the same path the search results page
 * takes, so the configured search engine, the visibility rules, the store filter, url rewrites
 * and catalog price rules are all Magento's own rather than reimplemented here. The layer's own
 * CollectionFilter plugin reads the search text from the request's `q`, so callers must be
 * serving a request whose `q` is the term passed in.
 *
 * Shared by the header dropdown (nft/search/suggest) and Nebula_Find's sectioned popover
 * (find/suggest), so both answer a term with the same products. It throws when the search engine
 * is unreachable; each caller decides how to degrade and what to log.
 */
class ProductSuggestions
{
    /** Matches the dropdown, which has room for six rows before it scrolls. */
    public const DEFAULT_LIMIT = 6;

    /** A 156px thumbnail from the theme's view.xml, rendered at 48px. */
    private const IMAGE_ID = 'mini_cart_product_thumbnail';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly LayerResolver $layerResolver,
        private readonly ImageFactory $imageFactory,
        private readonly PriceCurrencyInterface $priceCurrency
    ) {
    }

    /**
     * Up to $limit matches, or none when the term is not worth putting to the search engine.
     *
     * @return array<int, array{name: string, url: string, image: string, price: string}>
     */
    public function forQuery(string $queryText, int $limit = self::DEFAULT_LIMIT): array
    {
        if ($limit < 1 || !$this->isSearchable($queryText)) {
            return [];
        }

        $this->layerResolver->create(LayerResolver::CATALOG_LAYER_SEARCH);
        $collection = $this->layerResolver->get()->getProductCollection();
        // Relevance is not the collection's default, and taking the first six of an
        // unordered match set is the difference between a useful dropdown and a
        // baffling one: measured against the sample catalog, "jacket" led with a tote
        // bag and a gym kit before any jacket. The search results page gets this from
        // its toolbar (Toolbar::setCollection), which the dropdown has no equivalent
        // of, so it is asked for here in the same words the toolbar uses.
        $collection->setOrder('relevance', 'desc');
        $collection->setPageSize($limit)->setCurPage(1);

        $items = [];
        foreach ($collection as $product) {
            $image = $this->imageFactory->create($product, self::IMAGE_ID);
            $items[] = [
                'name' => (string) $product->getName(),
                'url' => (string) $product->getProductUrl(),
                'image' => (string) $image->getImageUrl(),
                'image_width' => (int) $image->getWidth(),
                'image_height' => (int) $image->getHeight(),
                'price' => $this->formatPrice($product),
            ];
        }

        return $items;
    }

    /**
     * Whether the term is worth putting to the search engine.
     *
     * The short-query half is not cosmetic: below catalog/search/min_query_length
     * the search layer's CollectionFilter plugin skips addSearchFilter entirely,
     * and an unfiltered collection would hand back the first products in the
     * catalog as though they matched. The long half caps what reaches the engine,
     * which the stock flow gets from Query truncating the term on load.
     */
    public function isSearchable(string $queryText): bool
    {
        $length = mb_strlen(trim($queryText));

        return $length >= (int) $this->searchConfig(Query::XML_PATH_MIN_QUERY_LENGTH)
            && $length <= (int) $this->searchConfig(Query::XML_PATH_MAX_QUERY_LENGTH)
            && $length > 0;
    }

    private function searchConfig(string $path): mixed
    {
        return $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE);
    }

    /**
     * The cheapest final price, formatted in the store's currency and locale.
     *
     * Matches what the GraphQL query returned (minimum_price.final_price), so a
     * configurable still advertises its cheapest variant. Formatting moved to the
     * server with the rest: Intl.NumberFormat in the browser used the visitor's
     * locale rather than the store's.
     */
    private function formatPrice(Product $product): string
    {
        $price = $product->getPriceInfo()->getPrice(FinalPrice::PRICE_CODE);
        $amount = $price instanceof FinalPriceInterface
            ? $price->getMinimalPrice()->getValue()
            : $price->getValue();

        return (string) $this->priceCurrency->format((float) $amount, false);
    }
}
