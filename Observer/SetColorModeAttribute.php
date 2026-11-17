<?php

declare(strict_types=1);

namespace Nebula\NftCore\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\Page\Config as PageConfig;
use Nebula\NftCore\ViewModel\ThemeConfig;

/**
 * Bakes theme state into the <html> element during layout generation, so it is
 * part of the cacheable HTML:
 *   - data-color-mode="…"  — the configured colour mode. Lets the no-flash inline
 *     script read the mode from the DOM instead of PHP interpolation, keeping that
 *     script BYTE-CONSTANT across requests/stores. A constant script has a
 *     constant sha256, whitelisted statically in csp_whitelist.xml — the only
 *     FPC/Varnish-safe allowance for a cacheable inline script (a per-request
 *     nonce cannot survive edge caching).
 *   - data-nft-skin="…"    — the active skin key, so skin-specific rules can be scoped
 *     to :root[data-nft-skin="key"] and stay inert under any other skin. Omitted when
 *     no skin resolves.
 *   - data-nft-flag-<name>="…" — each layout switch the active skin declares under
 *     `flags`, so a skin picks an NFT layout option by name instead of shipping CSS.
 *
 * The skin and brand-colour custom properties are NOT set here. They used to ride a
 * style="" attribute on <html>, about 120 declarations on one element. They now
 * render as a :root{…} <style> element in <head> (Block\ThemeHead::rootVarsCss(),
 * Magento_Theme::partials/theme-head.phtml), through $secureRenderer so the content
 * hash lands in the response's style-src.
 *
 * See docs/nft-csp-posture.html.
 */
class SetColorModeAttribute implements ObserverInterface
{
    public function __construct(
        private readonly PageConfig $pageConfig,
        private readonly ThemeConfig $themeConfig
    ) {
    }

    public function execute(Observer $observer): void
    {
        $this->pageConfig->setElementAttribute(
            PageConfig::ELEMENT_TYPE_HTML,
            'data-color-mode',
            $this->themeConfig->darkModeDefault()
        );

        $skin = (string) ($this->themeConfig->activeSkin()['key'] ?? '');
        if ($skin !== '') {
            $this->pageConfig->setElementAttribute(PageConfig::ELEMENT_TYPE_HTML, 'data-nft-skin', $skin);
        }

        foreach ($this->themeConfig->skinFlags() as $name => $value) {
            $this->pageConfig->setElementAttribute(PageConfig::ELEMENT_TYPE_HTML, 'data-nft-flag-' . $name, $value);
        }
    }
}
