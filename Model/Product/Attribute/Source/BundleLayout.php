<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Product\Attribute\Source;

use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;
use Nebula\NftCore\Model\Config\Source\BundleLayout as Layouts;

/**
 * Options for the per-product bundle layout field. The empty value defers to the
 * shop setting, which is why it is the attribute's default.
 */
class BundleLayout extends AbstractSource
{
    public function __construct(
        private readonly Layouts $layouts
    ) {
    }

    /**
     * @inheritDoc
     *
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function getAllOptions(): array
    {
        return array_merge(
            [['value' => '', 'label' => __('Use shop setting')]],
            $this->layouts->toOptionArray()
        );
    }
}
