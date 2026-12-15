<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Block;

use Magento\Framework\App\State;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Nebula\StorefrontCore\Model\Assets\EmittedStylesheets;
use Nebula\StorefrontCore\Model\Dev\ViteHmr;
use Nebula\StorefrontCore\Model\ModuleAsset\Registry as ModuleAssetRegistry;
use Nebula\StorefrontCore\ViewModel\Assets\ViteManifest;
use Nebula\StorefrontCore\ViewModel\ThemeConfig;

/**
 * Emits the theme's built (Vite) assets by resolving a logical entry to its URL.
 * Created via getLayout()->createBlock() in root.phtml (core JS + stylesheet) and
 * in each feature template that ships a deferred bundle, so one resolver serves
 * every injection site.
 *
 * Two modes:
 *  - production: content-hashed files from the Vite manifest, served by Magento
 *    static; the CSS is a <link> extracted from the core entry.
 *  - HMR (developer mode + `nebula:storefront:vite-hmr --enable`): the same entries
 *    are served from the running Vite dev server, plus the @vite/client, and the
 *    CSS is injected by Vite (imported in core.ts), so no <link> is emitted.
 *
 * Assets are ES modules (type="module") — external module scripts from 'self'
 * (or the dev origin, admitted by ViteHmrCollector) are allowed under script-src.
 *
 * `moduleStylesheets()` and `moduleScripts()` are the exception to "built by Vite": a module's
 * own assets are plain files Magento serves, so they reach a store with no Node and survive a
 * `composer update` that would overwrite anything added to the theme package.
 */
class Assets extends Template
{
    /** The Vite entry whose extracted CSS is the theme stylesheet. */
    private const CSS_ENTRY = 'ts/core.ts';


    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly ViteManifest $viteManifest,
        private readonly ViteHmr $hmr,
        private readonly ModuleAssetRegistry $moduleCss,
        private readonly ModuleAssetRegistry $moduleStorefrontCss,
        private readonly ModuleAssetRegistry $moduleJs,
        private readonly EmittedStylesheets $emitted,
        private readonly ThemeConfig $themeConfig,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * URL for a Vite entry (e.g. "ts/core.ts"): the dev-server URL in HMR mode,
     * else the content-hashed static URL. Null only when unresolved in prod.
     */
    public function url(string $entry): ?string
    {
        if ($this->hmr->isEnabled()) {
            return $this->hmr->origin() . '/' . ltrim($entry, '/');
        }

        $path = $this->viteManifest->assetPath($entry);

        return $path !== null ? $this->getViewFileUrl($path) : null;
    }

    /**
     * A ready-to-print <script type="module"> tag for a JS entry, preceded by the <link> tags for
     * whatever CSS that entry imports. Or '' when the entry is unresolved (e.g. an unbuilt theme)
     * so no broken src="" is emitted.
     *
     * The stylesheet travels with the script because nothing else can emit it: an entry other than
     * the core one has no route onto the page at all, so a feature bundle that imported its own CSS
     * would ship a script whose styles never arrived (issue #68). Harmless until now only because
     * `ts/core.ts` is the single entry that imports any.
     */
    public function moduleScript(string $entry): string
    {
        $url = $this->url($entry);

        if ($url === null) {
            // Deliberately no tag in production — src="" would resolve to the
            // current document and double every page view. But silence makes an
            // extension author's first typo, or an unbuilt theme, invisible
            // (issue #72): name the entry in developer mode, where the log is
            // watched and the output may differ from production anyway.
            if ($this->_appState->getMode() === State::MODE_DEVELOPER) {
                $this->_logger->warning(sprintf(
                    "Nebula Storefront: Vite entry '%s' did not resolve to a built asset — no <script> emitted. "
                    . 'Check the entry name against web/dist/.vite/manifest.json, or build the theme '
                    . '(`npm run build` in src/magento2-theme-storefront/web).',
                    $entry
                ));
            }

            return '';
        }

        return $this->stylesheetsFor($entry)
            . '<script type="module" src="' . $this->escapeUrl($url) . '"></script>';
    }

    /**
     * <link> tags for the stylesheets a Vite entry imports, each emitted at most once per request.
     *
     * Public because a template that resolves an entry some other way still needs its CSS; the
     * dedup is what makes calling it safe from anywhere.
     *
     * Empty in HMR mode, where Vite injects entry CSS itself with hot-reload.
     */
    public function stylesheetsFor(string $entry): string
    {
        if ($this->hmr->isEnabled()) {
            return '';
        }

        return $this->linkTags($this->viteManifest->cssPaths($entry));
    }

    /**
     * The Vite HMR client tag — required in the <head> before any entry module so
     * hot updates work. Empty string outside HMR mode.
     */
    public function hmrClient(): string
    {
        if (!$this->hmr->isEnabled()) {
            return '';
        }

        return '<script type="module" src="' . $this->escapeUrl($this->hmr->origin() . '/@vite/client') . '"></script>';
    }

    /**
     * <link> tags for the theme stylesheet (the CSS extracted from the core
     * entry). Empty in HMR mode, where Vite injects the CSS with hot-reload.
     */
    public function stylesheets(): string
    {
        if ($this->hmr->isEnabled()) {
            return '';
        }

        return $this->linkTags($this->viteManifest->cssPaths(self::CSS_ENTRY));
    }

    /**
     * <link> tags for theme-relative stylesheet paths that nothing has claimed yet.
     *
     * @param string[] $paths
     */
    private function linkTags(array $paths): string
    {
        $tags = '';
        foreach ($this->emitted->claim($paths) as $css) {
            $tags .= '<link rel="stylesheet" href="' . $this->escapeUrl($this->getViewFileUrl($css)) . '">';
        }

        return $tags;
    }

    /**
     * The active skin's font links: a preload per woff2 file it declares, and the remote stylesheet
     * when it names one. The @font-face rules themselves live in the skin module's module.css, so a
     * preload only starts early a download that stylesheet would start anyway.
     *
     * `crossorigin` is required even on the same origin: fonts are fetched in CORS mode, and a
     * preload without it is a different request the browser downloads a second time.
     */
    public function skinFonts(): string
    {
        $tags = '';
        $stylesheet = $this->themeConfig->fontStylesheet();
        if ($stylesheet !== '') {
            $tags .= '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
                . '<link rel="stylesheet" href="' . $this->escapeUrl($stylesheet) . '">';
        }
        foreach ($this->themeConfig->fontPreloads() as $assetId) {
            $tags .= '<link rel="preload" href="' . $this->escapeUrl($this->getViewFileUrl($assetId))
                . '" as="font" type="font/woff2" crossorigin>';
        }
        foreach ($this->themeConfig->configuredFontPreloads() as $url) {
            $tags .= '<link rel="preload" href="' . $this->escapeUrl($url) . '" as="font" type="font/woff2" crossorigin>';
        }

        return $tags;
    }

    /**
     * <link> tags for every module stylesheet (view/frontend/web/css/module.css), then for every
     * Nebula Storefront-specific one (view/frontend/web/css/nft.css), so a module's Nebula Storefront rules follow its own
     * Luma-facing ones. Both are emitted before the theme bundle so the theme's own rules win a tie.
     *
     * Served by Magento's static pipeline rather than the Vite build, so a module styles
     * itself on an install with no Node — see the registry for why that is the contract.
     * Present in HMR mode too: these are not Vite's to serve.
     */
    public function moduleStylesheets(): string
    {
        $tags = '';
        foreach ([...$this->moduleCss->assetIds(), ...$this->moduleStorefrontCss->assetIds()] as $assetId) {
            $tags .= '<link rel="stylesheet" href="' . $this->escapeUrl($this->getViewFileUrl($assetId)) . '">';
        }

        return $tags;
    }

    /**
     * `<script type="module">` tags for every module bundle (view/frontend/web/js/module.js),
     * emitted after the core bundle and before Alpine starts.
     *
     * **The order is the contract.** Module scripts are ES modules and therefore deferred, so they
     * run in document order after parsing and before `DOMContentLoaded` — which is exactly when
     * `core.ts` calls `Alpine.start()`. A module's `alpine:init` listener is attached in time, every
     * time, without the module knowing anything about the theme's bundle. Emitting them after the
     * core tag rather than before also means `window.Alpine` already exists when a module's top
     * level runs, which makes the first hazard in the extension guide forgiving rather than fatal.
     *
     * Present in HMR mode: Vite neither builds nor serves these.
     */
    public function moduleScripts(): string
    {
        $tags = '';
        foreach ($this->moduleJs->assetIds() as $assetId) {
            $tags .= '<script type="module" src="' . $this->escapeUrl($this->getViewFileUrl($assetId)) . '"></script>';
        }

        return $tags;
    }
}
