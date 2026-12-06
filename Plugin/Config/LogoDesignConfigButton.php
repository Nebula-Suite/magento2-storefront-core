<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\Config;

use Magento\Backend\Model\UrlInterface;
use Magento\Config\Block\System\Config\Form\Fieldset;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Escaper;

/**
 * Adds a button to the Logo group comment that opens Content > Design > Configuration for the
 * config scope being edited.
 */
class LogoDesignConfigButton
{
    private const GROUP_ID = 'nebula_nft_logo';

    public function __construct(
        private readonly UrlInterface $url,
        private readonly RequestInterface $request,
        private readonly Escaper $escaper
    ) {
    }

    /**
     * @param Fieldset $subject
     * @param AbstractElement $element
     * @return array{0: AbstractElement}
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeRender(Fieldset $subject, AbstractElement $element): array
    {
        if ($element->getId() === self::GROUP_ID && $element->getComment()) {
            $element->setComment(
                $element->getComment() . ' <a href="'
                . $this->escaper->escapeUrl($this->designConfigUrl()) . '">'
                . $this->escaper->escapeHtml(__('Open Design Configuration')) . '</a>'
            );
        }

        return [$element];
    }

    /**
     * The edit page of the current scope, which always exists for default, a website and a store view.
     *
     * @return string
     */
    private function designConfigUrl(): string
    {
        $storeId = (int) $this->request->getParam('store');
        if ($storeId > 0) {
            return $this->url->getUrl('theme/design_config/edit', ['scope' => 'stores', 'scope_id' => $storeId]);
        }

        $websiteId = (int) $this->request->getParam('website');
        if ($websiteId > 0) {
            return $this->url->getUrl('theme/design_config/edit', ['scope' => 'websites', 'scope_id' => $websiteId]);
        }

        return $this->url->getUrl('theme/design_config/edit', ['scope' => 'default']);
    }
}
