<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\Cms;

use Magento\Framework\View\Element\AbstractBlock;
use Nebula\NftCore\Model\Home\ThemeSections;

/**
 * Keep a Nebula Content tree out of the page when nothing renders it.
 *
 * A static block or CMS page saved by the builder holds its JSON envelope. Without the builder installed the
 * content prints that JSON as one unbroken line, which pushes the document wider than the viewport.
 * With the builder installed the output is HTML, so this leaves it alone.
 */
class HideUnrenderedBuilderBlock
{
    /**
     * @param AbstractBlock $subject
     * @param string $result
     * @return string
     */
    public function afterToHtml(AbstractBlock $subject, string $result): string
    {
        return ThemeSections::isBuilderContent($result) ? '' : $result;
    }
}
