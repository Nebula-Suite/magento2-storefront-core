<?php

declare(strict_types=1);

namespace Nebula\NftCore\Block;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Nebula\CspUtilities\ViewModel\InlineScript;
use Nebula\NftCore\ViewModel\ThemeConfig;
use Nebula\NftCore\Model\Token\RootCss;

/**
 * Renders the theme <head> additions (the :root custom-property <style> + dark-mode
 * no-flash setter). Rendered directly from root.phtml via createBlock(), not
 * through a layout container: the NFT base-layout reset strips the standard
 * head.additional container (it lives in a module layout file), so a dedicated
 * block with ThemeConfig injected is the reliable way to reach the <head>.
 */
class ThemeHead extends Template
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly ThemeConfig $themeConfig,
        private readonly InlineScript $inlineScript,
        private readonly RootCss $rootCss,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getThemeConfig(): ThemeConfig
    {
        return $this->themeConfig;
    }

    public function getInlineScript(): InlineScript
    {
        return $this->inlineScript;
    }

    /**
     * The `@font-face` rules of the Appearance fonts, then the skin and token custom properties as
     * one `:root{…}` rule, or '' when none are configured.
     * The template renders it through $secureRenderer, which adds the sha256 of this exact content
     * to the response's style-src.
     */
    public function rootVarsCss(): string
    {
        return $this->themeConfig->configuredFontFaceCss() . $this->rootCss->build($this->themeConfig->rootVariables());
    }
}
