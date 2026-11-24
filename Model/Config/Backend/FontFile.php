<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Backend;

use Magento\Config\Model\Config\Backend\File;

/**
 * The uploaded font of a role whose provider is "Uploaded file": one woff2, stored in
 * pub/media/nebula/fonts/local, where the library's local provider reads it.
 */
class FontFile extends File
{
    /**
     * @return string[]
     */
    protected function _getAllowedExtensions()
    {
        return ['woff2'];
    }
}
