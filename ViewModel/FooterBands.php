<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\NftCore\Model\Variant\Registry as VariantRegistry;

/**
 * Which separate footer bands (`menus`, `info`, `payments`, `usps`) a footer variant renders
 * itself, so the band stays out instead of showing twice.
 *
 * A variant manifest declares them as `"owns": ["menus", "info", "payments", "usps"]`. A
 * manifest without a valid `owns` list owns no band.
 */
class FooterBands implements ArgumentInterface
{
    public const MENUS = 'menus';
    public const INFO = 'info';
    public const PAYMENTS = 'payments';
    public const USPS = 'usps';

    public function __construct(
        private readonly VariantRegistry $variants,
    ) {
    }

    /**
     * Whether the given footer variant renders the band itself.
     *
     * @param string $band Band key, one of the class constants
     * @param string $variant Footer variant key
     * @return bool
     */
    public function owns(string $band, string $variant): bool
    {
        $manifest = $this->variants->get('footer', $variant);
        if ($manifest === null) {
            return false;
        }
        $owns = $manifest['owns'] ?? null;

        return is_array($owns) && array_filter($owns, 'is_string') === $owns && in_array($band, $owns, true);
    }
}
