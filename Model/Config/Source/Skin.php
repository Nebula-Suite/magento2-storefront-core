<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Nebula\NftCore\Model\Skin\OptionList;
use Nebula\NftCore\Model\Skin\Registry;

/**
 * Skin option source for the admin select (Stores > Configuration > Siteation
 * NFT > Skin). Reads the available skins from the JSON-manifest skin Registry.
 * A leading empty option stores no choice, which ThemeConfig resolves to the
 * manifest flagged `default`; ThemeConfig also validates a stored key against
 * the Registry so a stale value degrades to the theme's own tokens.css.
 * Seasonal skins get a group of their own, see OptionList.
 */
class Skin implements OptionSourceInterface
{
    public function __construct(
        private readonly Registry $registry,
        private readonly OptionList $optionList
    ) {
    }

    /**
     * @inheritDoc
     *
     * @return array<int, array<string, mixed>>
     */
    public function toOptionArray(): array
    {
        return [['value' => '', 'label' => __('— Shipped default —')], ...$this->optionList->toOptionArray()];
    }

    /** @return string[] valid skin keys */
    public function keys(): array
    {
        return $this->registry->keys();
    }
}
