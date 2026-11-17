<?php

declare(strict_types=1);

namespace Nebula\NftCore\Block\Category;

use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Template;
use Nebula\NftCore\ViewModel\SubcategoryNav;

/**
 * The subcategory nav block. Tags the page with its children so a child change purges the parent in FPC.
 */
class Subcategories extends Template implements IdentityInterface
{
    /**
     * @inheritDoc
     *
     * @return string[]
     */
    public function getIdentities(): array
    {
        $nav = $this->getData('subcategory_nav');

        return $nav instanceof SubcategoryNav ? $nav->identities() : [];
    }
}
