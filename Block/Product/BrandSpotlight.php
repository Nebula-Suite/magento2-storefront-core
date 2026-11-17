<?php

declare(strict_types=1);

namespace Nebula\NftCore\Block\Product;

use Magento\Catalog\Block\Product\AbstractProduct;
use Magento\Catalog\Block\Product\Context;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Swatches\Helper\Data as SwatchHelper;
use Magento\Swatches\Helper\Media as SwatchMedia;
use Magento\Swatches\Model\Swatch;
use Nebula\NftCore\Model\Product\CategoryResolver;

/**
 * The product page aside that puts the product's brand in the spotlight: an image, the brand name,
 * its range and a link to the brand's products in the product's category.
 *
 * Brand and range are dropdown attributes named in config. The image is the brand option's visual
 * swatch when it has one, otherwise the product's last gallery image (the demo's lifestyle shot).
 * Without a brand value the aside renders nothing.
 */
class BrandSpotlight extends AbstractProduct implements IdentityInterface
{
    public const XML_PATH_BRAND_ATTRIBUTE = 'nebula_nft/catalog/brand_spotlight_brand_attribute';
    public const XML_PATH_RANGE_ATTRIBUTE = 'nebula_nft/catalog/brand_spotlight_range_attribute';
    private const IMAGE_ROLE = 'product_page_image_medium';

    /** @var Category|null|false false until resolved, null when the product has no usable category */
    private Category|null|false $category = false;

    /**
     * @param Context $context
     * @param CategoryResolver $categoryResolver
     * @param SwatchHelper $swatchHelper
     * @param SwatchMedia $swatchMedia
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly CategoryResolver $categoryResolver,
        private readonly SwatchHelper $swatchHelper,
        private readonly SwatchMedia $swatchMedia,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * The brand's option label, or an empty string when the product has no brand.
     *
     * @return string
     */
    public function getBrandLabel(): string
    {
        return $this->optionLabel($this->attributeCode(self::XML_PATH_BRAND_ATTRIBUTE));
    }

    /**
     * The range's option label, or an empty string when none is configured or set.
     *
     * @return string
     */
    public function getRangeLabel(): string
    {
        return $this->optionLabel($this->attributeCode(self::XML_PATH_RANGE_ATTRIBUTE));
    }

    /**
     * The spotlight image: the brand's visual swatch, else the product's last gallery image.
     *
     * @return array{url: string, width: int, height: int, alt: string}|null
     */
    public function getSpotlightImage(): ?array
    {
        $product = $this->getProduct();
        $optionId = $this->brandOptionId();
        if ($optionId !== null) {
            $swatch = $this->swatchHelper->getSwatchesByOptionsId([$optionId])[$optionId] ?? null;
            if ($swatch && (int) $swatch['type'] === Swatch::SWATCH_TYPE_VISUAL_IMAGE && $swatch['value']) {
                return [
                    'url' => $this->swatchMedia->getSwatchAttributeImage('swatch_image', (string) $swatch['value']),
                    'width' => 0,
                    'height' => 0,
                    'alt' => $this->getBrandLabel(),
                ];
            }
        }

        $gallery = $product->getMediaGalleryImages();
        if ($gallery->getSize() < 2) {
            return null;
        }
        $items = $gallery->getItems();
        $last = end($items);
        if (!$last || ($last->getData('media_type') ?: 'image') !== 'image') {
            return null;
        }
        $image = $this->_imageHelper->init($product, self::IMAGE_ROLE)->setImageFile((string) $last->getData('file'));

        return [
            'url' => $image->getUrl(),
            'width' => (int) $image->getWidth(),
            'height' => (int) $image->getHeight(),
            'alt' => (string) ($last->getData('label') ?: $product->getName()),
        ];
    }

    /**
     * The product's category, which the copy names and the link filters.
     *
     * @return Category|null
     */
    public function getCategory(): ?Category
    {
        if ($this->category === false) {
            $this->category = $this->categoryResolver->resolve($this->getProduct());
        }

        return $this->category;
    }

    /**
     * The category page filtered to this brand, or an empty string without a category.
     *
     * @return string
     */
    public function getLinkUrl(): string
    {
        $category = $this->getCategory();
        $optionId = $this->brandOptionId();
        if (!$category || $optionId === null) {
            return '';
        }
        $url = (string) $category->getUrl();

        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query(
            [$this->attributeCode(self::XML_PATH_BRAND_ATTRIBUTE) => $optionId]
        );
    }

    /**
     * @return string[]
     */
    public function getIdentities(): array
    {
        $category = $this->getCategory();

        return array_merge($this->getProduct()->getIdentities(), $category ? $category->getIdentities() : []);
    }

    /**
     * Render nothing when the product has no brand.
     *
     * @return string
     */
    protected function _toHtml(): string
    {
        return $this->getBrandLabel() === '' ? '' : parent::_toHtml();
    }

    /**
     * @return int|null
     */
    private function brandOptionId(): ?int
    {
        $code = $this->attributeCode(self::XML_PATH_BRAND_ATTRIBUTE);
        $value = $code === '' ? null : $this->getProduct()->getData($code);

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @param string $path
     * @return string
     */
    private function attributeCode(string $path): string
    {
        return trim((string) $this->_scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE));
    }

    /**
     * The store label of a dropdown value on the product.
     *
     * @param string $code
     * @return string
     */
    private function optionLabel(string $code): string
    {
        if ($code === '' || $this->getProduct()->getData($code) === null) {
            return '';
        }
        $text = $this->getProduct()->getAttributeText($code);

        return is_string($text) ? $text : '';
    }
}
