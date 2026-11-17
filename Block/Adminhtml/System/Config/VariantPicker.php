<?php

declare(strict_types=1);

namespace Nebula\NftCore\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use Nebula\NftCore\Model\Edition;
use Nebula\NftCore\Model\Edition\ProTier;
use Nebula\NftCore\Model\Variant\Registry;

/**
 * Admin config field for choosing a component variant.
 *
 * Renders compact label pills (which set the value) plus a "Preview" button per
 * variant that opens a native <dialog> modal showing a large header preview.
 * The standard <select> stays the authoritative input (save, "use default" and
 * store-scope all keep working) — progressive enhancement: pills set it, and if
 * the JS is missing the select still works. Variants without a `preview` simply
 * have no Preview button.
 *
 * One instance per component type via di.xml virtualTypes (HeaderVariantPicker,
 * …) that inject `type`. Preview images come from each manifest's `preview`
 * (a module view-file id, resolved as an adminhtml asset here).
 */
class VariantPicker extends Field
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly Registry $registry,
        private readonly SecureHtmlRenderer $secureRenderer,
        private readonly Edition $edition,
        private readonly string $type = '',
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    protected function _getElementHtml(AbstractElement $element): string
    {
        $select = parent::_getElementHtml($element);

        $variants = $this->registry->all($this->type);
        $locked = [];
        if (!$this->edition->isPro()) {
            $locked = ProTier::VARIANTS[$this->type] ?? [];
            $listed = array_map(static fn (array $v): string => (string) ($v['key'] ?? ''), $variants);
            foreach (array_diff($locked, $listed) as $key) {
                $variants[] = ['key' => $key, 'label' => ucwords(str_replace('-', ' ', $key))];
            }
            $select = $this->lockOptions($select, $locked);
        }
        if (count($variants) === 0) {
            return $select;
        }

        $selectId = (string) $element->getHtmlId();
        $rootId = 'nft-vp-' . $selectId;
        $modalId = 'nft-vp-modal-' . $selectId;

        $hasPreview = false;
        // The pills mirror the select, so they need the select's empty option too, or a merchant
        // who picked a variant from a pill has no way back to letting the skin decide.
        $rows = '<span class="nft-vp-row">'
            . '<button type="button" class="nft-vp-pick" data-value="">'
            . $this->escapeHtml(__('— Skin default —')) . '</button>'
            . '</span>';
        foreach ($variants as $variant) {
            $key = (string) ($variant['key'] ?? '');
            $label = (string) ($variant['label'] ?? $key);

            $preview = '';
            if (!empty($variant['preview'])) {
                $hasPreview = true;
                $url = $this->getViewFileUrl((string) $variant['preview']);
                $preview = '<button type="button" class="nft-vp-preview" data-img="'
                    . $this->escapeUrl($url) . '" data-label="' . $this->escapeHtmlAttr($label) . '">'
                    . $this->escapeHtml(__('Preview')) . '</button>';
            }

            $isLocked = in_array($key, $locked, true);
            $rows .= '<span class="nft-vp-row">'
                . '<button type="button" class="nft-vp-pick" data-value="' . $this->escapeHtmlAttr($key) . '"'
                . ($isLocked ? ' disabled' : '') . '>'
                . $this->escapeHtml($label)
                . ($isLocked ? ' <span class="nebula-pro-badge">' . $this->escapeHtml((string) __('Pro')) . '</span>' : '')
                . '</button>'
                . $preview
                . '</span>';
        }

        $modal = '';
        if ($hasPreview) {
            $modal = '<dialog id="' . $this->escapeHtmlAttr($modalId) . '" class="nft-vp-modal">'
                . '<div class="nft-vp-modal-bar">'
                . '<strong class="nft-vp-modal-title"></strong>'
                . '<button type="button" class="nft-vp-modal-close" aria-label="'
                . $this->escapeHtmlAttr(__('Close')) . '">&times;</button>'
                . '</div>'
                . '<img class="nft-vp-modal-img" src="" alt=""/>'
                . '</dialog>';
        }

        $js = '(function(){'
            . 'var root=document.getElementById(' . json_encode($rootId) . ');'
            . 'var sel=document.getElementById(' . json_encode($selectId) . ');'
            . 'if(!root||!sel){return;}'
            . 'var picks=root.querySelectorAll(".nft-vp-pick");'
            . 'function sync(){picks.forEach(function(p){'
            . 'p.toggleAttribute("data-active",p.getAttribute("data-value")===sel.value);});}'
            . 'picks.forEach(function(p){p.addEventListener("click",function(){'
            . 'sel.value=p.getAttribute("data-value");sel.dispatchEvent(new Event("change"));sync();});});'
            . 'sel.addEventListener("change",sync);sync();'
            . 'var modal=document.getElementById(' . json_encode($modalId) . ');'
            . 'if(modal){'
            . 'var img=modal.querySelector(".nft-vp-modal-img");'
            . 'var title=modal.querySelector(".nft-vp-modal-title");'
            . 'root.querySelectorAll(".nft-vp-preview").forEach(function(b){'
            . 'b.addEventListener("click",function(){'
            . 'img.setAttribute("src",b.getAttribute("data-img"));'
            . 'img.setAttribute("alt",b.getAttribute("data-label"));'
            . 'title.textContent=b.getAttribute("data-label");'
            . 'if(modal.showModal){modal.showModal();}else{modal.setAttribute("open","");}});});'
            . 'var c=modal.querySelector(".nft-vp-modal-close");'
            . 'if(c){c.addEventListener("click",function(){modal.close();});}'
            . 'modal.addEventListener("click",function(e){if(e.target===modal){modal.close();}});'
            . '}'
            . '})();';
        $script = $this->secureRenderer->renderTag('script', [], $js, false);

        return '<div id="' . $this->escapeHtmlAttr($rootId) . '" class="nft-vp">'
            . '<div class="nft-vp-rows">' . $rows . '</div>'
            . $modal
            . '<p class="nft-vp-select-hint">' . $this->escapeHtml(__('Or choose from the list:')) . '</p>'
            . $select
            . $script
            . '</div>';
    }

    /**
     * Disables the select's options for locked keys, so the list cannot pick what the pills cannot.
     *
     * @param string $select
     * @param list<string> $keys
     * @return string
     */
    private function lockOptions(string $select, array $keys): string
    {
        foreach ($keys as $key) {
            $select = str_replace(
                '<option value="' . $this->escapeHtmlAttr($key) . '"',
                '<option disabled value="' . $this->escapeHtmlAttr($key) . '"',
                $select
            );
        }

        return $select;
    }
}
