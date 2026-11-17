<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Pricing\Price\FinalPrice;
use Magento\Downloadable\Block\Catalog\Product\Links;
use Magento\Framework\Locale\FormatInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Downloadable link picker contract (Option A JSON) and card render data.
 *
 * Sums the product base price with the per-link prices (taken from the links
 * block's jsonConfig, Magento\Downloadable\Block\Catalog\Product\Links) so
 * nftDownloadableLinks can show a running total as separately-purchased links are
 * checked. Both the base and the per-link amounts are tax-adjusted, matching the
 * server-rendered price. The links jsonConfig carries no base price or format, so
 * those are supplied here.
 *
 * Shape: { basePrice: float, priceFormat: {...}, currencyFormat: string,
 *          links: { <linkId>: price }, i18n: { chooseLink } }
 *
 * cards() gives links.phtml one row per link, labelled the way the bundle
 * configurator labels a fixed-price choice ("+ $5.00", or "Included"). A link
 * that adds nothing starts ticked, unless a cart item being edited carries the
 * customer's own choice.
 */
class DownloadableData implements ArgumentInterface
{
    public function __construct(
        private readonly FormatInterface $localeFormat,
        private readonly BundleData $bundleData
    ) {
    }

    /**
     * @param array<string, mixed> $priceConfig decoded links block getJsonConfig (`links` map)
     */
    public function build(Product $product, array $priceConfig): object
    {
        $priceFormat = $this->localeFormat->getPriceFormat();

        $links = [];
        foreach (($priceConfig['links'] ?? []) as $linkId => $link) {
            $links[(string) $linkId] = (float) ($link['finalPrice'] ?? 0);
        }

        $base = (float) $product->getPriceInfo()
            ->getPrice(FinalPrice::PRICE_CODE)
            ->getAmount()
            ->getValue();

        return (object) [
            'basePrice' => $base,
            'priceFormat' => $priceFormat,
            'currencyFormat' => $priceFormat['pattern'] ?? '%s',
            'links' => (object) $links,
            'i18n' => ['chooseLink' => (string) __('Choose at least one link')],
        ];
    }

    /**
     * One row per link of the product the links block holds, in the block's order (core sorts by
     * the merchant's sort order).
     *
     * @param Links $block the downloadable links block
     * @return list<array{id: int, title: string, initials: string, fileType: string, price: string,
     *              checked: bool, sampleUrl: string}>
     */
    public function cards(Links $block): array
    {
        $separate = (bool) $block->getLinksPurchasedSeparately();
        $prices = json_decode((string) $block->getJsonConfig(), true)['links'] ?? [];
        $preconfigured = $block->getProduct()->getPreconfiguredValues()->getData('links');
        $hasChoice = is_array($preconfigured) && $preconfigured !== [];

        $cards = [];
        foreach ($block->getLinks() as $link) {
            $id = (int) $link->getId();
            $title = (string) $link->getTitle();
            $hasSample = $link->getSampleFile() || $link->getSampleUrl();
            $price = $separate ? (float) ($prices[$id]['finalPrice'] ?? 0) : 0.0;
            $isFree = $separate && abs($price) < 0.00001;
            $cards[] = [
                'id' => $id,
                'title' => $title,
                'initials' => $this->bundleData->initials($title),
                'fileType' => $this->fileType($link),
                'price' => $this->bundleData->priceLabel($price, true),
                'checked' => $hasChoice ? (bool) $block->getIsLinkChecked($link) : $isFree,
                'sampleUrl' => $hasSample ? (string) $block->getLinkSampleUrl($link) : '',
            ];
        }

        return $cards;
    }

    /**
     * The badge a row shows in place of a picture: the file's extension, or URL for a link to elsewhere.
     *
     * @param \Magento\Downloadable\Model\Link $link
     * @return string up to four letters, or '' when the file has no extension
     */
    private function fileType(\Magento\Downloadable\Model\Link $link): string
    {
        if ($link->getLinkType() === 'url') {
            return 'URL';
        }
        $extension = strtoupper(pathinfo((string) $link->getLinkFile(), PATHINFO_EXTENSION));

        return preg_match('/^[A-Z0-9]{1,4}$/', $extension) ? $extension : '';
    }
}
