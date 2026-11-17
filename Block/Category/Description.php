<?php

declare(strict_types=1);

namespace Nebula\NftCore\Block\Category;

use Magento\Catalog\Block\Category\View;

/**
 * Category description that stays absent under an auto-filled category hero, which already shows it
 * as its subtitle. The suppression lives in the block rather than a template because PageBuilder
 * swaps the template of `category.description`.
 */
class Description extends View
{
    protected function _toHtml(): string
    {
        $banner = $this->getData('banner');
        $category = $this->getCurrentCategory();
        if ($banner !== null && $category !== null && $banner->heroAutoFilled($category)) {
            return '';
        }

        return parent::_toHtml();
    }
}
