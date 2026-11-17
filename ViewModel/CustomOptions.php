<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Catalog\Block\Product\View\Options as OptionsBlock;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Option;
use Magento\Catalog\Model\Product\Option\Type\Date as DateType;
use Magento\Catalog\Pricing\Price\FinalPrice;
use Magento\Framework\File\Size as FileSize;
use Magento\Framework\Locale\FormatInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Product custom options render and live-price contract (Option A JSON).
 *
 * Turns the product's custom options into plain render data for
 * product/view/options.phtml, and the price map nftCustomOptions sums as the
 * shopper fills them in. Per option and per value amounts come from the options
 * block's own getJsonConfig(), so tax display, currency conversion, percent
 * prices and the catalog_product_option_price_configuration_after listeners
 * (Weee) all match what Magento charges. Fields post Magento's own names:
 * options[<id>] (and options[<id>][] for multi-value types, options[<id>][day]
 * and friends for dates), options_<id>_file for uploads.
 *
 * Config shape: { basePrice: float, priceFormat: {...}, currencyFormat: string,
 *                 maxFileSize: int, prices: { <optionId>: float | { <valueId>: float } },
 *                 oldPrices: (same shape, on the regular price),
 *                 i18n: { chooseOne: string, fileTooLarge: string } }
 */
class CustomOptions implements ArgumentInterface
{
    public const SELECT_TYPES = ['drop_down', 'radio', 'checkbox', 'multiple'];
    public const DATE_TYPES = ['date', 'date_time', 'time'];

    public function __construct(
        private readonly FormatInterface $localeFormat,
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly DateType $dateType,
        private readonly FileSize $fileSize
    ) {
    }

    /**
     * Render data for each option, in the merchant's sort order.
     *
     * @return list<array<string, mixed>>
     */
    public function options(OptionsBlock $block): array
    {
        $prices = $this->prices($block);
        $product = $block->getProduct();
        $rows = [];

        foreach ($block->getOptions() as $option) {
            $id = (int) $option->getId();
            $type = (string) $option->getType();
            $row = [
                'id' => $id,
                'type' => $type,
                'title' => (string) $option->getTitle(),
                'required' => (bool) $option->getIsRequire(),
                'value' => $product->getPreconfiguredValues()->getData('options/' . $id),
            ];

            if (in_array($type, self::SELECT_TYPES, true)) {
                $row['values'] = [];
                foreach ($option->getValues() ?? [] as $valueId => $value) {
                    $amount = (float) (($prices[$id] ?? [])[$valueId] ?? 0);
                    $row['values'][] = [
                        'id' => (int) $valueId,
                        'title' => (string) $value->getTitle(),
                        'price' => $this->priceLabel($amount),
                    ];
                }
            } else {
                $amount = $prices[$id] ?? 0.0;
                $row['price'] = $this->priceLabel(is_float($amount) ? $amount : 0.0);
            }

            if ($type === 'field' || $type === 'area') {
                $row['maxCharacters'] = (int) $option->getMaxCharacters();
            } elseif ($type === 'file') {
                $row += $this->fileRules($option);
            } elseif (in_array($type, self::DATE_TYPES, true)) {
                $row += $this->dateRules($type);
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * The live-price payload for nftCustomOptions.
     */
    public function config(OptionsBlock $block): object
    {
        $priceFormat = $this->localeFormat->getPriceFormat();
        $asObject = static function (array $map): object {
            $out = [];
            foreach ($map as $id => $price) {
                $out[(string) $id] = is_array($price) ? (object) $price : $price;
            }

            return (object) $out;
        };

        return (object) [
            'basePrice' => $this->basePrice($block->getProduct()),
            'priceFormat' => $priceFormat,
            'currencyFormat' => $priceFormat['pattern'] ?? '%s',
            'maxFileSize' => (int) $this->fileSize->getMaxFileSize(),
            'prices' => $asObject($this->prices($block)),
            // The same options priced on the regular price, for a struck-through "was" price.
            'oldPrices' => $asObject($this->prices($block, 'oldPrice')),
            'i18n' => [
                'chooseOne' => (string) __('Please select at least one option.'),
                'fileTooLarge' => (string) __('The file is too large. Maximum file size: %1 MB', $this->fileSize->getMaxFileSizeInMb(1)),
            ],
        ];
    }

    /**
     * "+ €5.00" for a surcharge, "- €2.00" for a discount, nothing when free.
     */
    public function priceLabel(float $amount): string
    {
        if (abs($amount) < 0.00001) {
            return '';
        }

        return ($amount > 0 ? '+ ' : '- ') . $this->priceCurrency->format(abs($amount), false);
    }

    /**
     * Option id => amount, or option id => (value id => amount) for select types.
     *
     * @param OptionsBlock $block
     * @param string $priceCode finalPrice, or oldPrice (core's amount on the regular price, which
     *        falls back to finalPrice where core gives none)
     * @return array<int, float|array<int, float>>
     */
    private function prices(OptionsBlock $block, string $priceCode = 'finalPrice'): array
    {
        $config = json_decode((string) $block->getJsonConfig(), true);
        $prices = [];
        foreach (is_array($config) ? $config : [] as $optionId => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            if (isset($entry['prices'])) {
                $prices[(int) $optionId] = $this->amount($entry['prices'], $priceCode);
                continue;
            }
            $values = [];
            foreach ($entry as $valueId => $valueEntry) {
                $values[(int) $valueId] = $this->amount($valueEntry['prices'] ?? [], $priceCode);
            }
            $prices[(int) $optionId] = $values;
        }

        return $prices;
    }

    /**
     * @param array<string, mixed> $prices one option's or value's `prices` entry
     * @param string $priceCode
     * @return float
     */
    private function amount(array $prices, string $priceCode): float
    {
        return (float) ($prices[$priceCode]['amount'] ?? $prices['finalPrice']['amount'] ?? 0);
    }

    private function basePrice(Product $product): float
    {
        return (float) $product->getPriceInfo()->getPrice(FinalPrice::PRICE_CODE)->getAmount()->getValue();
    }

    /**
     * @return array{extensions: list<string>, maxWidth: int, maxHeight: int, maxFileSizeMb: float}
     */
    private function fileRules(Option $option): array
    {
        $extensions = preg_split('/[\s,]+/', strtolower((string) $option->getFileExtension())) ?: [];

        return [
            'extensions' => array_values(array_filter($extensions, static fn (string $e): bool => $e !== '')),
            'maxWidth' => (int) $option->getImageSizeX(),
            'maxHeight' => (int) $option->getImageSizeY(),
            'maxFileSizeMb' => (float) $this->fileSize->getMaxFileSizeInMb(1),
        ];
    }

    /**
     * @return array{hasDate: bool, hasTime: bool, fieldsOrder: list<string>, years: list<int>, is24h: bool}
     */
    private function dateRules(string $type): array
    {
        $order = array_values(array_intersect(
            explode(',', (string) $this->dateType->getConfigData('date_fields_order')),
            ['m', 'd', 'y']
        ));

        return [
            'hasDate' => $type !== 'time',
            'hasTime' => $type !== 'date',
            'fieldsOrder' => count($order) === 3 ? $order : ['m', 'd', 'y'],
            'years' => range((int) $this->dateType->getYearStart(), (int) $this->dateType->getYearEnd()),
            'is24h' => $this->dateType->is24hTimeFormat(),
        ];
    }
}
