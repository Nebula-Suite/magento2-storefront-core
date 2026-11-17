<?php

/**
 * Stock layout instructions the layout strip drops from blocks the theme re-adds, each
 * with the reason the theme does without it. Read by StockLayoutDropsTest.
 *
 * An entry starting "Open:" is a real loss nobody has decided on yet. It is listed so the gate
 * can catch the next drop; it is not a decision to keep the loss.
 */

declare(strict_types=1);

return [
    'Magento_Catalog/catalog_category_view.xml: category.products.list argument viewModel'
        => 'OptionsData, read only by core list.phtml; the theme list template does not use it',
    'Magento_Catalog/catalog_category_view.xml: page.main.title argument add_base_attribute_aria'
        => 'The theme title template renders no aria-labelledby',
    'Magento_Catalog/catalog_product_view.xml: breadcrumbs argument viewModel'
        => 'Read only by core product/breadcrumbs.phtml, which the strip drops with it; the theme adds catalog.breadcrumbs',
    'Magento_Catalog/catalog_product_view.xml: page.main.title argument add_base_attribute'
        => 'page.main.title does not render on the product page; the heading in product/view.phtml carries itemprop="name" itself',
    'Magento_Catalog/catalog_product_view.xml: page.main.title argument css_class'
        => 'The theme title template renders no css_class',
    'Magento_CatalogSearch/catalogsearch_advanced_result.xml: search_result_list argument viewModel'
        => 'OptionsData, read only by core list.phtml; the theme list template does not use it',
    'Magento_CatalogSearch/catalogsearch_result_index.xml: search.result action setListCollection'
        => 'Result has no setListCollection() (only Advanced\Result does), so core calls a magic setter nothing reads',
    'Magento_CatalogSearch/catalogsearch_result_index.xml: search.result action setListModes'
        => 'The theme toolbar renders no mode switcher; modes fall back to catalog/frontend/list_mode, as on a category',
    'Magento_Customer/customer_account_index.xml: page.main.title action setPageTitle'
        => 'The strip keeps the <title>My Account</title> from customer_account.xml, and the title block falls back to it',
    'Magento_ProductAlert/catalog_product_view.xml: productalert.price action setHtmlClass'
        => 'The theme alert template renders a button partial and reads no html class',
    'Magento_ProductAlert/catalog_product_view.xml: productalert.price action setSignupLabel'
        => 'The theme alert template falls back to its own label when none is set',
    'Magento_ProductAlert/catalog_product_view.xml: productalert.stock action setHtmlClass'
        => 'The theme alert template renders a button partial and reads no html class',
    'Magento_ProductAlert/catalog_product_view.xml: productalert.stock action setSignupLabel'
        => 'The theme alert template falls back to its own label when none is set',
];
