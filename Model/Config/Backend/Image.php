<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Backend;

use Magento\Config\Model\Config\Backend\Image as MagentoImage;

/**
 * Backend model for NFT config images stored under the field's own upload_dir. Identical to
 * Magento's config image backend but also accepts webp and avif.
 */
class Image extends MagentoImage
{
    /**
     * @return string[]
     */
    protected function _getAllowedExtensions()
    {
        return ['jpg', 'jpeg', 'gif', 'png', 'webp', 'avif'];
    }
}
