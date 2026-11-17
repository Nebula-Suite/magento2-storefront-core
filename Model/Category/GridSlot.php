<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Category;

/**
 * The category attributes of the grid promo band and the editorial tile.
 *
 * The band and tile render in Pro (nft-pro's GridPromo and GridTile), but their attributes, data
 * patches and source models stay in Free, so a Free install keeps the stored values and loads
 * every patch without Pro code. `NONE` is shared by every CMS block override that can hide a slot.
 */
final class GridSlot
{
    public const ATTRIBUTE_PROMO_BLOCK = 'nebula_grid_promo_block';
    public const ATTRIBUTE_PROMO_POSITION = 'nebula_grid_promo_position';

    public const ATTRIBUTE_TILE_BLOCK = 'nebula_grid_tile_block';
    public const ATTRIBUTE_TILE_ROW = 'nebula_grid_tile_row';
    public const ATTRIBUTE_TILE_POSITION = 'nebula_grid_tile_position';

    /** Category value that hides the slot whatever the shop setting says. */
    public const NONE = '-';
}
