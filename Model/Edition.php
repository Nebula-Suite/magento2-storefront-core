<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model;

use Magento\Framework\Module\Manager;

/**
 * Which edition of the NFT storefront this install runs.
 *
 * Pro is present when Nebula_NftPro is enabled; the Pro metapackage requires it. There is no
 * licence check and no per feature module test: one marker, so every seam asks the same question.
 */
class Edition
{
    public const PRO_MODULE = 'Nebula_NftPro';

    public function __construct(
        private readonly Manager $modules
    ) {
    }

    /**
     * True when the Pro marker module is enabled.
     *
     * @return bool
     */
    public function isPro(): bool
    {
        return $this->modules->isEnabled(self::PRO_MODULE);
    }
}
