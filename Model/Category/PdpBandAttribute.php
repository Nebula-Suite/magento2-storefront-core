<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Category;

/**
 * The category attribute that picks the product page band (`nebula_pdp_band_block`). nft-core installs it
 * and places it on the category form; nft-pro's `PdpBand` view model reads it.
 */
final class PdpBandAttribute
{
    public const ATTRIBUTE_BLOCK = 'nebula_pdp_band_block';
}
