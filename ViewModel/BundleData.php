<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Bundle\Block\Catalog\Product\View\Type\Bundle\Option as OptionBlock;
use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\Model\QtyLeft;

/**
 * Bundle configurator contract (Option A JSON) and card render data.
 *
 * build() reshapes the bundle options block's own price jsonConfig
 * (Magento\Bundle\Block\Catalog\Product\View\Type\Bundle::getJsonConfig) into
 * the compact payload nftBundleOptions recomputes the "as configured" total
 * from. Magento's numbers are reused verbatim (they already honour the price
 * type and the active tax-display setting); nothing is recomputed here.
 *
 * For a dynamic-price bundle `basePrice` is 0 and each selection carries its full
 * price; for a fixed-price bundle `basePrice` is the product price and selections
 * carry their delta. The component sums base + selected (price * qty) either way.
 *
 * Shape:
 *   {
 *     isFixedPrice: bool,
 *     basePrice: float,
 *     priceFormat: {...},        // Magento locale price format
 *     currencyFormat: string,    // its pattern, e.g. "$%s"
 *     selections: { <selectionId>: { price, defaultQty, canChangeQty, name } },
 *     i18n: { oneLeft, manyLeft, included, complete, madeOf, change, add, choose }
 *   }
 *
 * cards() gives the option templates one card per selection: picture (or the
 * initials a tinted tile shows when there is none), price or price delta, the
 * first tier price, and a stock line that does not rely on colour.
 */
class BundleData implements ArgumentInterface
{
    private const ROLE_CARD = 'bundle_option_card';
    private const ROLE_CARD_2X = 'bundle_option_card_large';

    /** @var array<int, array<string, mixed>> decoded jsonConfig per bundle product id */
    private array $configs = [];

    public function __construct(
        private readonly ProductImage $productImage,
        private readonly StockRegistryInterface $stockRegistry,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly QtyLeft $qtyLeft
    ) {
    }

    /**
     * @param array<string, mixed> $priceConfig decoded bundle block getJsonConfig
     */
    public function build(array $priceConfig): object
    {
        $priceFormat = $priceConfig['priceFormat'] ?? [];

        $selections = [];
        foreach (($priceConfig['options'] ?? []) as $option) {
            foreach (($option['selections'] ?? []) as $selectionId => $selection) {
                $selections[(string) $selectionId] = [
                    'price' => (float) ($selection['prices']['finalPrice']['amount'] ?? 0),
                    'defaultQty' => (float) ($selection['qty'] ?? 1),
                    'canChangeQty' => (bool) ($selection['customQty'] ?? false),
                    'name' => (string) ($selection['name'] ?? ''),
                ];
            }
        }

        return (object) [
            'isFixedPrice' => (bool) ($priceConfig['isFixedPrice'] ?? false),
            'basePrice' => (float) ($priceConfig['prices']['basePrice']['amount'] ?? 0),
            'priceFormat' => $priceFormat ?: (object) [],
            'currencyFormat' => $priceFormat['pattern'] ?? '%s',
            'selections' => (object) $selections,
            'i18n' => [
                'oneLeft' => (string) __('1 required choice left'),
                // The placeholder is passed back as its own value, so the component fills in the count.
                'manyLeft' => (string) __('%1 required choices left', '%1'),
                'included' => (string) __('Included'),
                'complete' => (string) __('All required choices made'),
                'madeOf' => (string) __('%1 of %2 required choices made', '%1', '%2'),
                'change' => (string) __('Change'),
                'add' => (string) __('Add'),
                'choose' => (string) __('Choose'),
            ],
        ];
    }

    /**
     * One card per selection of the option the renderer block holds.
     *
     * @param OptionBlock $block a bundle option renderer (select, radio, checkbox, multi)
     * @return list<array{id: int, name: string, image: string, image2x: string, initials: string, price: string,
     *     tier: string, qty: float, salable: bool, stock: string, stockState: string, selected: bool,
     *     qtyDecimal: bool}>
     */
    public function cards(OptionBlock $block): array
    {
        $option = $block->getOption();
        $config = $this->priceConfig($block);
        $isFixed = (bool) ($config['isFixedPrice'] ?? false);
        $selectionConfigs = $config['options'][$option->getId()]['selections'] ?? [];

        $cards = [];
        foreach ($option->getSelections() ?? [] as $selection) {
            $id = (int) $selection->getSelectionId();
            $selectionConfig = $selectionConfigs[$id] ?? [];
            $amount = (float) ($selectionConfig['prices']['finalPrice']['amount'] ?? 0);
            [$stock, $stockState, $qtyDecimal] = $this->stock($selection);
            [$image, $image2x] = $this->image($selection);

            $cards[] = [
                'id' => $id,
                'name' => (string) $selection->getName(),
                'image' => $image,
                'image2x' => $image2x,
                'initials' => $this->initials((string) $selection->getName()),
                'price' => $this->priceLabel($amount, $isFixed),
                'tier' => $this->tierLabel($selectionConfig['tierPrice'] ?? []),
                'qty' => (float) $selection->getSelectionQty() ?: 1.0,
                'salable' => (bool) $selection->isSaleable(),
                'stock' => $stock,
                'stockState' => $stockState,
                'selected' => (bool) $block->isSelected($selection),
                'qtyDecimal' => $qtyDecimal,
            ];
        }

        return $cards;
    }

    /**
     * An option's description and picture, as Nebula-Admin fills them into core's option collection
     * (`nebula_description`, `nebula_image_url`). Without Nebula-Admin the keys are absent and both
     * are empty, so nothing renders. Only an http(s) or root-relative picture URL is kept.
     *
     * @param DataObject $option a bundle option from the storefront collection
     * @return array{description: string, image: string}
     */
    public function optionContent(DataObject $option): array
    {
        $image = trim((string) $option->getData('nebula_image_url'));
        if (!preg_match('#^(https?://|/)#i', $image)) {
            $image = '';
        }

        return [
            'description' => trim((string) $option->getData('nebula_description')),
            'image' => $image,
        ];
    }

    /**
     * The rule under an option's name: how many to pick, and whether it is required.
     *
     * @param string $type the option's input type (radio, select, checkbox, multi)
     * @param bool $required
     * @return string
     */
    public function optionRule(string $type, bool $required): string
    {
        if (in_array($type, ['checkbox', 'multi'], true)) {
            return (string) ($required ? __('required, pick at least one') : __('optional, pick any'));
        }

        return (string) ($required ? __('required, pick one') : __('optional, pick one'));
    }

    /**
     * A fixed-price bundle shows what a choice adds; a dynamic one shows what it costs.
     *
     * @param float $amount the selection's final price from jsonConfig
     * @param bool $isFixed whether the bundle has a fixed price
     * @return string
     */
    public function priceLabel(float $amount, bool $isFixed): string
    {
        if (!$isFixed) {
            return $this->priceCurrency->format($amount, false);
        }
        if (abs($amount) < 0.00001) {
            return (string) __('Included');
        }

        return ($amount > 0 ? '+ ' : '- ') . $this->priceCurrency->format(abs($amount), false);
    }

    /**
     * Up to two letters for the tile a selection without a picture gets.
     *
     * @param string $name the selection's product name
     * @return string
     */
    public function initials(string $name): string
    {
        $words = preg_split('/[\s\-_]+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = '';
        foreach (array_slice($words, 0, 2) as $word) {
            $letters .= mb_strtoupper(mb_substr($word, 0, 1));
        }

        return $letters;
    }

    /**
     * Qty without trailing zeros, so 1.5 stays 1.5 and 2 is not 2.0000.
     *
     * @param float $qty
     * @return string
     */
    public function formatQty(float $qty): string
    {
        return rtrim(rtrim(number_format($qty, 4, '.', ''), '0'), '.');
    }

    /**
     * @param array<int|string, mixed> $tiers the selection's tierPrice list from jsonConfig
     * @return string
     */
    private function tierLabel(array $tiers): string
    {
        $first = reset($tiers);
        if (!is_array($first) || !isset($first['price_qty'], $first['prices']['finalPrice']['amount'])) {
            return '';
        }

        return (string) __(
            'Buy %1 for %2 each',
            $this->formatQty((float) $first['price_qty']),
            $this->priceCurrency->format((float) $first['prices']['finalPrice']['amount'], false)
        );
    }

    /**
     * @param Product $selection
     * @return array{0: string, 1: string, 2: bool} message, state (in, low, out), decimal qty allowed
     */
    private function stock(Product $selection): array
    {
        $item = $this->stockRegistry->getStockItem((int) $selection->getId());
        $qtyDecimal = (bool) $item->getIsQtyDecimal();
        if (!$selection->isSaleable()) {
            return [(string) __('Out of stock'), 'out', $qtyDecimal];
        }

        $threshold = (float) $this->scopeConfig->getValue(
            'cataloginventory/options/stock_threshold_qty',
            ScopeInterface::SCOPE_STORE
        );
        $left = $threshold > 0 ? $this->qtyLeft->get($selection) : null;
        if ($left !== null && $left > 0 && $left <= $threshold) {
            return [(string) __('Only %1 left', $this->formatQty($left)), 'low', $qtyDecimal];
        }

        return [(string) __('In stock'), 'in', $qtyDecimal];
    }

    /**
     * The card picture at 1x and 2x, so a Retina screen gets real pixels instead of an upscale.
     *
     * @param Product $selection
     * @return array{0: string, 1: string} both URLs, or two '' when the product has no picture
     */
    private function image(Product $selection): array
    {
        $file = (string) $selection->getData('thumbnail') ?: (string) $selection->getData('small_image');
        if ($file === '' || $file === 'no_selection') {
            return ['', ''];
        }

        return [
            $this->productImage->url($selection, self::ROLE_CARD),
            $this->productImage->url($selection, self::ROLE_CARD_2X),
        ];
    }

    /**
     * The bundle block's jsonConfig, decoded once per bundle product.
     *
     * @param OptionBlock $block
     * @return array<string, mixed>
     */
    private function priceConfig(OptionBlock $block): array
    {
        $productId = (int) $block->getProduct()->getId();
        if (!isset($this->configs[$productId])) {
            $typeBlock = $block->getParentBlock();
            $json = $typeBlock && method_exists($typeBlock, 'getJsonConfig') ? (string) $typeBlock->getJsonConfig() : '';
            $this->configs[$productId] = json_decode($json, true) ?: [];
        }

        return $this->configs[$productId];
    }
}
