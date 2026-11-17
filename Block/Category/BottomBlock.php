<?php

declare(strict_types=1);

namespace Nebula\NftCore\Block\Category;

use Magento\Cms\Block\Block;

/**
 * The CMS block after a category's product grid. Besides the CMS block's own tag it carries the
 * `category_identities` the template sets, so editing a parent whose override picks the block
 * purges its subcategory pages.
 */
class BottomBlock extends Block
{
    /**
     * @inheritdoc
     * @return string[]
     */
    public function getIdentities()
    {
        return array_merge(parent::getIdentities(), (array) $this->getData('category_identities'));
    }
}
