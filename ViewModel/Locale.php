<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\Locale\ResolverInterface as LocaleResolver;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Current store locale as a BCP-47 tag (e.g. "en-US"), ready for the JS Intl API
 * and the `lang` attribute / #nft-globals island.
 */
class Locale implements ArgumentInterface
{
    public function __construct(
        private readonly LocaleResolver $localeResolver
    ) {
    }

    /** Locale as a BCP-47 tag ("en_US" → "en-US"). */
    public function getLocale(): string
    {
        return str_replace('_', '-', $this->localeResolver->getLocale());
    }
}
