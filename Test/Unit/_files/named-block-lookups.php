<?php

/**
 * Blocks core code looks up by name on NFT pages, which the literal scan in NamedBlockLookupsTest
 * cannot find. Key: block name. Value: the lookup that needs it.
 */

declare(strict_types=1);

return [
    'product.price.render.default' => 'Magento\Catalog\Block\Product\AbstractProduct::getPriceRender(), every price box on cards and the product page',
    'product_review_list.toolbar' => 'Magento\Review\Block\Product\View\ListView::_prepareLayout(), the review pager',
];
