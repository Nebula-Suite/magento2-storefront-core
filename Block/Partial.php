<?php

declare(strict_types=1);

namespace Nebula\NftCore\Block;

use Magento\Framework\View\Element\Template;

/**
 * Lightweight partial renderer: the Nebula/Hyva-style equivalent of a drop-in
 * presentational component, without a Block class per fragment.
 *
 * A template obtains one renderer for the whole template (works in any block,
 * including CMS-placed widgets that have no layout argument hook) and renders
 * reusable phtml partials with a scoped data array:
 *
 *   $partial = $block->getLayout()->createBlock(\Nebula\NftCore\Block\Partial::class);
 *   echo $partial->render('Magento_Theme::partials/button.phtml', [
 *       'label'   => __('Save'),
 *       'variant' => 'primary',
 *   ]);
 *
 * Inside the partial, data keys are available as $block->getData('label') (or
 * the magic $block->getLabel()), and $escaper is available as usual. Partials
 * are presentational only: the caller prepares the data, so no block-specific
 * logic leaks into a shared fragment.
 */
class Partial extends Template
{
    /**
     * Render a partial template with the given scoped data and return its HTML.
     *
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = []): string
    {
        return $this->getLayout()
            ->createBlock(Template::class)
            ->setTemplate($template)
            ->addData($data)
            ->toHtml();
    }
}
