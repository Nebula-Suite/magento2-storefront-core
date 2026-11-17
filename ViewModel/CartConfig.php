<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\ScopeInterface;

/**
 * Cart page presentation settings for the NFT theme.
 *
 * Backs the admin settings under Stores > Configuration > Nebula NFT > Cart.
 */
class CartConfig implements ArgumentInterface
{
    private const XML_DELIVERY_ROW = 'nebula_nft/cart/delivery_row';
    private const XML_DELIVERY_ROW_LABEL = 'nebula_nft/cart/delivery_row_label';
    private const XML_DELIVERY_ROW_VALUE = 'nebula_nft/cart/delivery_row_value';
    private const XML_EYEBROW = 'nebula_nft/cart/eyebrow';
    private const XML_EMPTY_TITLE = 'nebula_nft/cart/empty_title';
    private const XML_EMPTY_MESSAGE = 'nebula_nft/cart/empty_message';
    private const XML_EMPTY_BUTTON_LABEL = 'nebula_nft/cart/empty_button_label';
    private const XML_EMPTY_BUTTON_URL = 'nebula_nft/cart/empty_button_url';
    private const XML_EMPTY_IMAGE = 'nebula_nft/cart/empty_image';

    /** Media folder the admin upload writes to (system.xml upload_dir). */
    private const EMPTY_IMAGE_DIR = 'nebula/cart';

    /**
     * Totals the placeholder renders in front of. Core sorts shipping after discount and before
     * tax, so this keeps the row where the shipping line appears once a method is chosen.
     */
    private const DELIVERY_ROW_ANCHORS = ['shipping', 'tax', 'grand_total'];

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ShippingEstimator $shippingEstimator,
        private readonly UrlInterface $urlBuilder,
        private readonly Filesystem $filesystem
    ) {
    }

    /**
     * Whether the cart totals show the Delivery placeholder: enabled, a physical quote, and no
     * shipping line of its own yet. Once a method is chosen the shipping total takes its place.
     *
     * @param Quote $quote
     * @return bool
     */
    public function showsDeliveryRow(Quote $quote): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_DELIVERY_ROW, ScopeInterface::SCOPE_STORE)
            && $this->shippingEstimator->isApplicable($quote)
            && !$this->shippingEstimator->showsShippingTotal($quote);
    }

    /**
     * The totals code the Delivery placeholder renders in front of, or null when it does not render.
     *
     * @param Quote $quote
     * @param array<int,string> $totalCodes The cart totals' codes, in display order.
     * @return string|null
     */
    public function deliveryRowBefore(Quote $quote, array $totalCodes): ?string
    {
        if (!$this->showsDeliveryRow($quote)) {
            return null;
        }

        foreach ($totalCodes as $code) {
            if (in_array($code, self::DELIVERY_ROW_ANCHORS, true)) {
                return $code;
            }
        }

        return null;
    }

    /**
     * Delivery row label; the merchant's own (translatable) wording, else the default.
     *
     * @return string
     */
    public function deliveryRowLabel(): string
    {
        return $this->text(self::XML_DELIVERY_ROW_LABEL) ?? (string) __('Delivery');
    }

    /**
     * Delivery row value; the merchant's own (translatable) wording, else the default.
     *
     * @return string
     */
    public function deliveryRowValue(): string
    {
        return $this->text(self::XML_DELIVERY_ROW_VALUE) ?? (string) __('Calculated at checkout');
    }

    /**
     * Line above the cart heading, or an empty string when none is set.
     *
     * @return string
     */
    public function eyebrow(): string
    {
        return $this->text(self::XML_EYEBROW) ?? '';
    }

    /**
     * Whether the empty cart shows the merchant's block instead of the stock message.
     *
     * @return bool
     */
    public function hasEmptyBlock(): bool
    {
        return $this->emptyTitle() !== '' || $this->emptyMessage() !== '' || $this->emptyButtonLabel() !== '';
    }

    /**
     * Empty cart block title, or an empty string when none is set.
     *
     * @return string
     */
    public function emptyTitle(): string
    {
        return $this->text(self::XML_EMPTY_TITLE) ?? '';
    }

    /**
     * Empty cart block message, or an empty string when none is set.
     *
     * @return string
     */
    public function emptyMessage(): string
    {
        return $this->text(self::XML_EMPTY_MESSAGE) ?? '';
    }

    /**
     * Empty cart button text; an empty string means no button.
     *
     * @return string
     */
    public function emptyButtonLabel(): string
    {
        return $this->text(self::XML_EMPTY_BUTTON_LABEL) ?? '';
    }

    /**
     * Empty cart button target: a full URL as given, a path on this store, or the home page.
     *
     * @return string
     */
    public function emptyButtonUrl(): string
    {
        $value = trim((string) $this->scopeConfig->getValue(self::XML_EMPTY_BUTTON_URL, ScopeInterface::SCOPE_STORE));
        if (preg_match('#^(https?:)?//#i', $value)) {
            return $value;
        }

        $path = ltrim($value, '/');

        return $path !== '' ? $this->urlBuilder->getUrl('', ['_direct' => $path]) : $this->urlBuilder->getBaseUrl();
    }

    /**
     * Empty cart image URL, or an empty string when none is set or the file is missing. The value is
     * relative to the upload folder, or to the media root for a seeded file.
     *
     * @return string
     */
    public function emptyImageUrl(): string
    {
        $value = ltrim(trim((string) $this->scopeConfig->getValue(self::XML_EMPTY_IMAGE, ScopeInterface::SCOPE_STORE)), '/');
        if ($value === '' || str_contains($value, '..')) {
            return '';
        }

        $media = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
        foreach ([self::EMPTY_IMAGE_DIR . '/' . $value, $value] as $path) {
            if ($media->isFile($path)) {
                return rtrim($this->urlBuilder->getBaseUrl(['_type' => UrlInterface::URL_TYPE_MEDIA]), '/') . '/' . $path;
            }
        }

        return '';
    }

    /**
     * A translated store scope text setting, or null when it is empty.
     *
     * @param string $path
     * @return string|null
     */
    private function text(string $path): ?string
    {
        $value = trim((string) $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE));

        return $value !== '' ? (string) __($value) : null;
    }
}
