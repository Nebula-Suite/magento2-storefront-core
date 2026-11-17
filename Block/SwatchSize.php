<?php

declare(strict_types=1);

namespace Nebula\NftCore\Block;

use Magento\Framework\View\Element\Template;

/**
 * Swatch dimensions from the active theme's view.xml, as CSS custom properties.
 *
 * `swatch_image` sizes the swatch chip and `swatch_thumb` its hover preview, the same two
 * Magento_Catalog image ids core resizes swatch images to, so a child theme changes both the
 * files and the chips in one place. The swatch templates put properties() on each swatch group
 * through CustomProperties; .c-swatch reads them. Templates obtain it with
 * $block->getLayout()->createBlock(SwatchSize::class), as the layered navigation block has no
 * NFT view models wired.
 */
class SwatchSize extends Template
{
    /** Core's own view.xml values, for a theme chain that declares neither id. */
    private const DEFAULTS = [
        'swatch_image' => ['width' => 30, 'height' => 20],
        'swatch_thumb' => ['width' => 110, 'height' => 90],
    ];

    private const PROPERTIES = [
        'swatch_image' => '--swatch-image',
        'swatch_thumb' => '--swatch-thumb',
    ];

    /** @var array<string, string>|null */
    private ?array $properties = null;

    /**
     * The custom properties for CustomProperties::attribute().
     *
     * @return array<string, string> e.g. ['--swatch-image-w' => '36px', '--swatch-image-h' => '36px', ...]
     */
    public function properties(): array
    {
        if ($this->properties !== null) {
            return $this->properties;
        }

        $viewConfig = $this->_viewConfig->getViewConfig();
        $properties = [];
        foreach (self::PROPERTIES as $id => $property) {
            $attributes = (array) $viewConfig->getMediaAttributes('Magento_Catalog', 'images', $id);
            $width = $this->dimension($attributes['width'] ?? null, self::DEFAULTS[$id]['width']);
            $height = $this->dimension($attributes['height'] ?? null, self::DEFAULTS[$id]['height']);
            $properties[$property . '-w'] = $width . 'px';
            $properties[$property . '-h'] = $height . 'px';
        }

        return $this->properties = $properties;
    }

    /**
     * @param mixed $value a view.xml dimension, a numeric string when declared
     * @param int $fallback used when the value is missing or not a positive number
     * @return int
     */
    private function dimension(mixed $value, int $fallback): int
    {
        $pixels = is_numeric($value) ? (int) $value : 0;

        return $pixels > 0 ? $pixels : $fallback;
    }
}
