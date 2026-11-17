<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Directory\Model\ResourceModel\Country\CollectionFactory as CountryCollectionFactory;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Quote\Model\Quote;

/**
 * Cart "Estimate Shipping and Tax" data provider.
 *
 * Feeds the native (no-JS) estimator on the cart page: the allowed-country
 * options for the select, plus the shipping rates Magento has calculated for the
 * quote's current estimate address. The form posts to the stock
 * checkout/cart/estimatePost (set destination) and estimateUpdatePost (pick a
 * rate), both of which redirect back to the cart — so no Alpine/JS is needed.
 */
class ShippingEstimator implements ArgumentInterface
{
    public function __construct(
        private readonly CountryCollectionFactory $countryCollectionFactory,
        private readonly DirectoryHelper $directoryHelper
    ) {
    }

    /**
     * Allowed-country options for the current store (value/label pairs).
     *
     * @return array<int,array{value:string,label:string}>
     */
    public function getCountryOptions(): array
    {
        return $this->countryCollectionFactory->create()->loadByStore()->toOptionArray(false);
    }

    /**
     * The country the select preselects: the estimate destination saved on the quote, else the
     * store's default country, as Luma's estimator and the checkout address form both do.
     *
     * @param Quote $quote
     * @return string
     */
    public function getCountryId(Quote $quote): string
    {
        return (string) $quote->getShippingAddress()->getCountryId()
            ?: (string) $this->directoryHelper->getDefaultCountry($quote->getStore());
    }

    public function getPostcode(Quote $quote): string
    {
        return (string) $quote->getShippingAddress()->getPostcode();
    }

    public function getRegion(Quote $quote): string
    {
        return (string) $quote->getShippingAddress()->getRegion();
    }

    /**
     * The currently selected estimate method code (e.g. "flatrate_flatrate").
     */
    public function getSelectedMethod(Quote $quote): string
    {
        return (string) $quote->getShippingAddress()->getShippingMethod();
    }

    /**
     * Whether the estimator should render at all (physical quote only).
     */
    public function isApplicable(Quote $quote): bool
    {
        return !$quote->isVirtual();
    }

    /**
     * Whether the cart's totals list a shipping line. Core shows none until a method is chosen
     * (Tax's checkout shipping block, displayShipping), and a virtual quote never has one.
     *
     * @param Quote $quote
     * @return bool
     */
    public function showsShippingTotal(Quote $quote): bool
    {
        return !$quote->isVirtual() && (bool) $quote->getShippingAddress()->getShippingMethod();
    }

    /**
     * Shipping rates for the quote's estimate destination, flattened.
     * Empty until a destination has been submitted.
     *
     * @return array<int,array{code:string,carrier:string,method:string,price:float,error:string}>
     */
    public function getRates(Quote $quote): array
    {
        $address = $quote->getShippingAddress();
        if (!$address->getCountryId()) {
            return [];
        }

        // Use the rates the quote's own totals collection already computed for
        // this destination. Only force a collect when none are present yet (e.g.
        // straight after an estimatePost) — forcing it on every render would
        // recompute on top of the loaded quote and double a per-item flat rate.
        $grouped = $address->getGroupedAllShippingRates();
        if (!$grouped) {
            $address->setCollectShippingRates(true)->collectShippingRates();
            $grouped = $address->getGroupedAllShippingRates();
        }

        $rates = [];
        foreach ($grouped as $group) {
            foreach ($group as $rate) {
                $rates[] = [
                    'code' => (string) $rate->getCode(),
                    'carrier' => (string) $rate->getCarrierTitle(),
                    'method' => (string) $rate->getMethodTitle(),
                    'price' => (float) $rate->getPrice(),
                    'error' => (string) $rate->getErrorMessage(),
                ];
            }
        }

        return $rates;
    }
}
