<?php

declare(strict_types=1);

namespace Nebula\NftCore\Controller\Search;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultFactory;
use Nebula\NftCore\Model\Search\ProductSuggestions;
use Psr\Log\LoggerInterface;

/**
 * Nebula NFT — header search suggestions (nft/search/suggest?q=...).
 *
 * The dropdown used to post a `products` query straight to /graphql. Shops block
 * that route as containment for CVE-2026-75650, which killed the one storefront
 * feature in the estate that needed GraphQL, silently and with no symptom a
 * merchant would notice. This reproduces it server side over the same path the
 * search results page takes, through ProductSuggestions (shared with Nebula_Find's
 * find/suggest). The layer's own CollectionFilter plugin reads the search text
 * from `q`, the parameter the form already submits.
 *
 * Read-only and session free, so it is a plain GET with no form key. It is
 * deliberately NOT sent with public cache headers: the minimal final price
 * varies by customer group, and a shared cache entry would show one group's
 * price to another.
 */
class Suggest implements HttpGetActionInterface
{
    public function __construct(
        private readonly ResultFactory $resultFactory,
        private readonly RequestInterface $request,
        private readonly ProductSuggestions $productSuggestions,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): Json
    {
        /** @var Json $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_JSON);
        $queryText = trim((string) $this->request->getParam('q', ''));

        try {
            $items = $this->productSuggestions->forQuery($queryText);
        } catch (\Throwable $e) {
            // An unreachable search engine degrades to "no suggestions" rather
            // than a 500, because the dropdown renders both the same way. This
            // log line is the only witness that the feature is down, so it is an
            // error and it names the query that produced it.
            $this->logger->error('NFT search suggest failed for "' . $queryText . '"', ['exception' => $e]);
            $items = [];
        }

        return $result->setData(['items' => $items]);
    }
}
