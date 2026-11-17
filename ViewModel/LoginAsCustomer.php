<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\LoginAsCustomerApi\Api\GetLoggedAsCustomerAdminIdInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Merchant "Login as Customer" impersonation notice bar.
 *
 * The base-layout reset strips the vendor notice (Knockout: data-bind scope +
 * text/x-magento-init), so NFT re-renders it server-side. Whether the current
 * session is an impersonation session is a server-side signal:
 * GetLoggedAsCustomerAdminIdInterface::execute() returns the admin id (0 when
 * not impersonating). The notice block renders nothing for normal/anonymous
 * visitors, so it is cache-safe (an impersonated shopper is a logged-in session,
 * which bypasses full-page cache).
 *
 * The LoginAsCustomer interfaces are resolved lazily via the ObjectManager
 * (guarded by ModuleListInterface) so module-nft-core needs no hard dependency
 * on the feature and self-suppresses when it is absent — the same approach as
 * Nebula\NftCore\ViewModel\ReCaptcha. See docs/modules/t4-infra.md.
 */
class LoginAsCustomer implements ArgumentInterface
{
    public function __construct(
        private readonly CustomerSession $customerSession,
        private readonly StoreManagerInterface $storeManager,
        private readonly UrlInterface $url,
        private readonly ModuleListInterface $moduleList,
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    /** True when the current customer session is an active admin impersonation. */
    public function isActive(): bool
    {
        if (!$this->moduleList->has('Magento_LoginAsCustomer')) {
            return false;
        }

        try {
            $adminId = $this->objectManager->get(GetLoggedAsCustomerAdminIdInterface::class)->execute();
        } catch (\Throwable) {
            return false;
        }

        return $adminId > 0 && (int) $this->customerSession->getCustomerId() > 0;
    }

    /** Name of the impersonated customer. */
    public function getCustomerName(): string
    {
        try {
            return (string) $this->customerSession->getCustomer()->getName();
        } catch (\Throwable) {
            return '';
        }
    }

    /** Website name shown in the notice (matches the vendor bar). */
    public function getWebsiteName(): string
    {
        try {
            return (string) $this->storeManager->getWebsite()->getName();
        } catch (\Throwable) {
            return '';
        }
    }

    /** Close-Session target: logging the impersonated customer out ends the session. */
    public function getLogoutUrl(): string
    {
        return $this->url->getUrl('customer/account/logout');
    }
}
