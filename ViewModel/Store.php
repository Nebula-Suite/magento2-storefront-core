<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Current store identity for templates and JS globals (store code, store id,
 * website id). Feeds the #nft-globals island so the customerData store can
 * detect a store-view change and reconcile its cached sections.
 */
class Store implements ArgumentInterface
{
    private ?StoreInterface $store = null;

    public function __construct(
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @throws NoSuchEntityException
     */
    public function getStore(): StoreInterface
    {
        return $this->store ??= $this->storeManager->getStore();
    }

    /**
     * @throws NoSuchEntityException
     */
    public function getStoreCode(): string
    {
        return (string) $this->getStore()->getCode();
    }

    /**
     * @throws NoSuchEntityException
     */
    public function getStoreId(): int
    {
        return (int) $this->getStore()->getId();
    }

    /**
     * @throws NoSuchEntityException
     */
    public function getWebsiteId(): int
    {
        return (int) $this->getStore()->getWebsiteId();
    }

    /**
     * Store base URL (used as the JS BASE_URL global).
     *
     * @throws NoSuchEntityException
     */
    public function getBaseUrl(): string
    {
        return $this->getStore()->getBaseUrl();
    }
}
