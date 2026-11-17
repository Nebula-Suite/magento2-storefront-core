<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Category\Attribute\Source;

use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;
use Nebula\NftCore\Model\Variant\Registry;

/**
 * Options for a category's gallery layout. The empty value follows the parent category, and
 * with no parent choosing, the shop setting; it is the attribute's default.
 */
class GalleryVariant extends AbstractSource
{
    public function __construct(
        private readonly Registry $registry
    ) {
    }

    /**
     * @inheritDoc
     *
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function getAllOptions(): array
    {
        $options = [['value' => '', 'label' => __('Use parent / shop setting')]];
        foreach ($this->registry->all('gallery') as $manifest) {
            $options[] = ['value' => (string) $manifest['key'], 'label' => __((string) $manifest['label'])];
        }

        return $options;
    }
}
