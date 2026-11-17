<?php

declare(strict_types=1);

namespace Nebula\NftCore\Block;

use Magento\Customer\Model\Context as CustomerContext;
use Magento\Framework\Config\DataInterface;
use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Nebula\NftCore\ViewModel\Cookie;
use Nebula\NftCore\ViewModel\Directory;
use Nebula\NftCore\ViewModel\Locale;
use Nebula\NftCore\ViewModel\Store;
use Nebula\NftCore\ViewModel\StoreConfig;

/**
 * Assembles the JS globals payload (#nft-globals island) from the store/locale/
 * cookie/directory view models. Created directly from root.phtml via
 * createBlock() (like ThemeHead/SectionData) because the base-layout reset strips
 * module layout blocks. Supplies the #nft-globals island.
 */
class Globals extends Template
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly Store $storeVm,
        private readonly Locale $localeVm,
        private readonly Cookie $cookieVm,
        private readonly Directory $directoryVm,
        private readonly StoreConfig $storeConfigVm,
        private readonly HttpContext $httpContext,
        private readonly DataInterface $sectionConfig,
        array $data = []
    ) {
        // Note: property names are suffixed (…Vm) to avoid colliding with parent
        // Template/AbstractBlock properties such as $directory.
        parent::__construct($context, $data);
    }

    /**
     * @return array<string, mixed>
     */
    public function getGlobals(): array
    {
        return [
            'baseUrl' => $this->storeVm->getBaseUrl(),
            'storeCode' => $this->storeVm->getStoreCode(),
            'storeId' => $this->storeVm->getStoreId(),
            'websiteId' => $this->storeVm->getWebsiteId(),
            // Search-suggestion endpoint for the header autocomplete. Built with
            // getUrl rather than concatenated onto the base URL, so a subdirectory
            // install and a store code in the URL both come out right. The product
            // URL suffix used to travel with it; the controller resolves product
            // URLs through the url rewrites now, so JS never builds one.
            'suggestUrl' => $this->getUrl('nft/search/suggest'),
            'locale' => $this->localeVm->getLocale(),
            'defaultCountry' => $this->directoryVm->getDefaultCountry(),
            // The visitor's real auth state. FPC-safe: CONTEXT_AUTH is a page-cache
            // vary dimension, so the guest bucket renders false and the logged-in
            // bucket true (no PII, same for every logged-in customer). The customerData
            // store reconciles its cached sections against this to detect a login /
            // logout (incl. a plain-GET logout that bumps no version) — mirroring
            // Magento's own customer-data.js invalidateCacheByCloseCookieSession.
            'isLoggedIn' => (bool) $this->httpContext->getValue(CustomerContext::CONTEXT_AUTH),
            // When cookie restriction (GDPR) mode is on, JS must defer storage/
            // cookie writes until the visitor consents (see web/ts/util/storage.ts).
            'cookieRestrictionMode' => $this->storeConfigVm->isSetFlag('web/cookie/cookie_restriction'),
            'bfcacheRestore' => $this->storeConfigVm->isSetFlag('nebula_nft/performance/bfcache'),
            'cookie' => [
                'domain' => $this->cookieVm->getDomain(),
                'path' => $this->cookieVm->getPath(),
                'lifetime' => $this->cookieVm->getLifetime(),
                'secure' => $this->cookieVm->getSecure(),
            ],
            // The same sections.xml map core's section-config.js receives. The customerData store
            // invalidates the mapped sections when a POST form submits. An object even when empty.
            'sectionInvalidation' => (object) ($this->sectionConfig->get('sections') ?? []),
            // The theme JS's user-facing strings, translated server-side so no
            // English literal is compiled into the bundles (i18n:collect-phrases
            // needs the __() calls to sit here, in PHP).
            'i18n' => [
                'addedToCart' => (string) __('You added the product to your shopping cart.'),
                'addToCartFailed' => (string) __('Could not add the product. Please try again.'),
                'cartUpdateFailed' => (string) __('Could not update the cart. Please try again.'),
                'trackingLoading' => (string) __('Loading tracking…'),
                'trackingUnavailable' => (string) __('Tracking is unavailable right now.'),
            ],
        ];
    }

    public function getGlobalsJson(): string
    {
        return json_encode(
            $this->getGlobals(),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        ) ?: '{}';
    }
}
