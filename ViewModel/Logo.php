<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\ViewModel;

use Magento\Config\Model\Config\Backend\Image\Logo as LogoUpload;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Theme\ViewModel\Block\Html\Header\LogoPathResolver;
use Magento\Theme\ViewModel\Block\Html\Header\LogoSizeResolver;
use Nebula\StorefrontCore\Model\MediaImageSize;

/**
 * Single source of truth for the store logo across the Nebula Storefront shell (header and
 * footer variants), rendered by partials/logo.phtml. See proposals/07-logo.md.
 *
 * The header logo honours Magento's standard backend settings
 * (design/header/logo_*): the configured image, alt, width and height are read
 * via the native 2.4.x view models (LogoPathResolver, LogoSizeResolver) rather
 * than the deprecated header Logo block. Nebula Storefront-specific extras (dark-mode logo,
 * footer logo enable/monochrome/source) live under nebula_storefront/logo. When no
 * image is configured the partial falls back to the store-name text wordmark,
 * so an unconfigured store looks as it did before.
 */
class Logo implements ArgumentInterface
{
    private const XML_LOGO_ALT = 'design/header/logo_alt';
    private const XML_STORE_NAME = 'general/store_information/name';
    private const XML_DARK_SRC = 'nebula_storefront/logo/dark_src';
    private const XML_HEADER_MONO = 'nebula_storefront/logo/header_monochrome';
    private const XML_HEADER_TAGLINE = 'nebula_storefront/logo/header_tagline';
    private const XML_FOOTER_ENABLED = 'nebula_storefront/logo/footer_enabled';
    private const XML_FOOTER_MONO = 'nebula_storefront/logo/footer_monochrome';
    private const XML_FOOTER_SRC = 'nebula_storefront/logo/footer_src';

    /** Raster formats the Nebula image engine can optimise; svg/ico pass through untouched. */
    private const OPTIMISABLE = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];

    /** Retina cap for the logo's display width (header max-width is ~200px). */
    private const LOGO_WIDTH = 400;

    private ?ReadInterface $mediaDir = null;
    private bool $optimiserResolved = false;
    private ?object $optimiser = null;

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager,
        private readonly Filesystem $filesystem,
        private readonly LogoPathResolver $logoPathResolver,
        private readonly LogoSizeResolver $logoSizeResolver,
        private readonly MediaImageSize $imageSize,
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    /** True when a header logo image is configured and the file exists. */
    public function hasImage(): bool
    {
        return $this->src() !== '';
    }

    /** Resolved header logo URL (from design/header/logo_src), or '' if none. */
    public function src(): string
    {
        return $this->resolveUrl($this->logoPathResolver->getPath());
    }

    /** Optional dark-mode logo URL (nebula_storefront/logo/dark_src), or null. */
    public function darkSrc(): ?string
    {
        $url = $this->resolveUploaded(self::XML_DARK_SRC);

        return $url === '' ? null : $url;
    }

    /** Logo alt text: design/header/logo_alt, else the store name. */
    public function alt(): string
    {
        $alt = trim((string) $this->scopeConfig->getValue(self::XML_LOGO_ALT, ScopeInterface::SCOPE_STORE));

        return $alt !== '' ? $alt : $this->storeName();
    }

    /** Configured logo width (design/header/logo_width), or null. */
    public function width(): ?int
    {
        return $this->logoSizeResolver->getWidth();
    }

    /** Configured logo height (design/header/logo_height), or null. */
    public function height(): ?int
    {
        return $this->logoSizeResolver->getHeight();
    }

    /**
     * The `<img>` size of a logo: the configured one, else the file's own.
     *
     * @param string $url
     * @return array{width: int, height: int}|null
     */
    public function imageSize(string $url): ?array
    {
        $width = $this->width();
        $height = $this->height();

        return $width && $height ? ['width' => $width, 'height' => $height] : $this->imageSize->of($url);
    }

    /** Configured store name (general/store_information/name), or '' if unset. */
    public function storeName(): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_STORE_NAME, ScopeInterface::SCOPE_STORE));
    }

    /** Store home URL, for the link wrapper. */
    public function homeUrl(): string
    {
        try {
            return $this->storeManager->getStore()->getBaseUrl();
        } catch (\Throwable) {
            return '/';
        }
    }

    /** Render the header logo single-tone (nebula_storefront/logo/header_monochrome). */
    public function headerMonochrome(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_HEADER_MONO, ScopeInterface::SCOPE_STORE);
    }

    /** The short line beside the header logo, or '' (nebula_storefront/logo/header_tagline). */
    public function headerTagline(): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_HEADER_TAGLINE, ScopeInterface::SCOPE_STORE));
    }

    /** Show a logo in the footer brand area (nebula_storefront/logo/footer_enabled). */
    public function footerEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_FOOTER_ENABLED, ScopeInterface::SCOPE_STORE);
    }

    /** Render the footer logo single-tone (nebula_storefront/logo/footer_monochrome). */
    public function footerMonochrome(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_FOOTER_MONO, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Footer logo URL: a footer-specific upload if set, else the header logo.
     * Empty when the footer logo is disabled, so the partial falls back to the
     * store-name wordmark (the footers' pre-logo look).
     */
    public function footerSrc(): string
    {
        if (!$this->footerEnabled()) {
            return '';
        }
        $url = $this->resolveUploaded(self::XML_FOOTER_SRC);

        return $url !== '' ? $url : $this->src();
    }

    /**
     * Resolve a logo uploaded under the standard logo upload dir (the same
     * backend image model as design/header/logo_src) to a media URL.
     */
    private function resolveUploaded(string $configPath): string
    {
        $value = trim((string) $this->scopeConfig->getValue($configPath, ScopeInterface::SCOPE_STORE));

        return $value === '' ? '' : $this->resolveUrl(LogoUpload::UPLOAD_DIR . '/' . $value);
    }

    /**
     * Turn a media-relative path into a media URL, returning '' when the path
     * is empty or the file does not exist (so the partial falls back cleanly).
     */
    private function resolveUrl(?string $path): string
    {
        if ($path === null || $path === '') {
            return '';
        }

        try {
            if (!$this->mediaDirectory()->isFile($path)) {
                return '';
            }
            $base = $this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);
            $url = rtrim($base, '/') . '/' . ltrim($path, '/');

            return $this->optimise($url, $path);
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Route a raster logo URL through the Nebula image optimiser (resize + webp/avif) when the module
     * is present; otherwise (or for svg/ico, or on any failure) return the original URL unchanged.
     * Optional, soft dependency: Nebula Storefront renders the same logo without Nebula_Image installed.
     */
    private function optimise(string $url, string $path): string
    {
        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($extension, self::OPTIMISABLE, true)) {
            return $url;
        }

        $optimiser = $this->imageOptimiser();
        if ($optimiser === null) {
            return $url;
        }

        try {
            return (string) $optimiser->url($url, [
                'width' => self::LOGO_WIDTH,
                'fit' => 'contain',
                'format' => 'auto',
            ]);
        } catch (\Throwable) {
            return $url;
        }
    }

    /** Lazily resolve the optional Nebula image ViewModel (null when the module is absent). */
    private function imageOptimiser(): ?object
    {
        if (!$this->optimiserResolved) {
            $this->optimiserResolved = true;
            if (class_exists(\Nebula\Image\ViewModel\Image::class)) {
                try {
                    $this->optimiser = $this->objectManager->get(\Nebula\Image\ViewModel\Image::class);
                } catch (\Throwable) {
                    $this->optimiser = null;
                }
            }
        }

        return $this->optimiser;
    }

    private function mediaDirectory(): ReadInterface
    {
        if ($this->mediaDir === null) {
            $this->mediaDir = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
        }

        return $this->mediaDir;
    }
}
