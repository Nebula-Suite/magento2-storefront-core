<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Directory\Model\ResourceModel\Country\CollectionFactory as CountryCollectionFactory;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Directory data for address/checkout surfaces: the store's default country and
 * the configured "top destinations" country list. Pairs with the core
 * RegionProvider view model already wired for the address form.
 */
class Directory implements ArgumentInterface
{
    public function __construct(
        private readonly DirectoryHelper $directoryHelper,
        private readonly CountryCollectionFactory $countryCollectionFactory
    ) {
    }

    /**
     * Allowed-country options for the current store (value/label pairs), for the
     * checkout/address country <select>.
     *
     * @return array<int,array{value:string,label:string}>
     */
    public function getCountryOptions(): array
    {
        return $this->countryCollectionFactory->create()->loadByStore()->toOptionArray(false);
    }

    /** ISO2 default country code (general/country/default). */
    public function getDefaultCountry(): string
    {
        return (string) $this->directoryHelper->getDefaultCountry();
    }

    /**
     * ISO2 codes of the configured top/destination countries.
     *
     * @return string[]
     */
    public function getTopCountryCodes(): array
    {
        return $this->directoryHelper->getTopCountryCodes();
    }
}
