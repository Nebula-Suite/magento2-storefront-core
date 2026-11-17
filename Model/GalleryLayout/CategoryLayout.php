<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\GalleryLayout;

/**
 * The category attribute that chooses a product's gallery layout. Free installs it so the value
 * survives a move between tiers; only NftPro reads it.
 */
final class CategoryLayout
{
    public const ATTRIBUTE = 'nebula_gallery_variant';
}
