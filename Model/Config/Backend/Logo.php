<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Backend;

use Magento\Config\Model\Config\Backend\Image\Logo as MagentoLogo;

/**
 * Backend model for the NFT logo config images (dark-mode / footer logo). Identical to Magento's
 * config logo backend but also accepts webp + avif, so modern formats can be uploaded for the NFT logos.
 */
class Logo extends MagentoLogo
{
    /**
     * @return string[]
     */
    protected function _getAllowedExtensions()
    {
        return ['jpg', 'jpeg', 'gif', 'png', 'webp', 'avif'];
    }
}
