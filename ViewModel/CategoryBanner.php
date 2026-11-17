<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Layer\Resolver;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Category banner image for the NFT category page. Renders the category's `image` attribute as a
 * full-width hero strip, cover-cropped to a wide aspect around the asset's focal point (so the subject
 * stays in frame) and served as webp/avif.
 *
 * Optimisation is an optional, soft dependency on Nebula_Image: when the module is present the
 * banner is resized/cropped/optimised; without it the raw category image URL is returned unchanged, so
 * NFT renders the same banner with or without Nebula installed.
 */
class CategoryBanner implements ArgumentInterface
{
    /** Responsive widths and matching heights for the banner strip (~16:5). */
    private const SIZES = [[768, 240], [1280, 400], [1600, 500]];

    private bool $optimiserResolved = false;
    private ?object $optimiser = null;

    private bool $focalResolved = false;
    private ?object $focal = null;

    private bool $heroResolved = false;
    private ?object $hero = null;

    /** @var array<int, string> Hero HTML per category id, so the banner, title and description agree. */
    private array $heroCache = [];

    public function __construct(
        private readonly ObjectManagerInterface $objectManager,
        private readonly Resolver $layerResolver
    ) {
    }

    /**
     * Rendered Nebula hero HTML for the category, or '' when the optional Category Hero module is
     * absent, the feature is off, or the category has no hero. When this returns HTML the banner
     * renders it instead of the image (soft dependency, like the image optimiser).
     */
    public function heroHtml(Category $category): string
    {
        if (!$category->getId()) {
            return '';
        }
        $id = (int) $category->getId();
        if (!isset($this->heroCache[$id])) {
            $this->heroCache[$id] = $this->renderHero($id);
        }

        return $this->heroCache[$id];
    }

    /**
     * Whether a filled hero stands in for the theme's category title. Uses the
     * current category when none is given.
     */
    public function heroFilled(?Category $category = null): bool
    {
        $category ??= $this->layerResolver->get()->getCurrentCategory();

        return $this->heroHtml($category) !== '';
    }

    /**
     * Whether the filled hero already carries the page H1, so the theme title can step aside. Uses
     * the current category when none is given.
     */
    public function heroHasHeading(?Category $category = null): bool
    {
        $category ??= $this->layerResolver->get()->getCurrentCategory();

        return preg_match('/<h1[\s>]/i', $this->heroHtml($category)) === 1;
    }

    /**
     * Whether the filled hero was built from the category itself (Pro auto fill), which already
     * repeats the description as its subtitle. False for an authored hero, no hero, or a Category
     * Hero version that cannot tell. Uses the current category when none is given.
     */
    public function heroAutoFilled(?Category $category = null): bool
    {
        $category ??= $this->layerResolver->get()->getCurrentCategory();
        $hero = $this->heroRenderer();
        if ($hero === null || !method_exists($hero, 'isAutoFilled') || !$this->heroFilled($category)) {
            return false;
        }
        try {
            return (bool) $hero->isAutoFilled((int) $category->getId());
        } catch (\Throwable) {
            return false;
        }
    }

    private function renderHero(int $id): string
    {
        $hero = $this->heroRenderer();
        if ($hero === null) {
            return '';
        }
        try {
            return (string) $hero->html($id);
        } catch (\Throwable) {
            return '';
        }
    }

    /** Lazily resolve the optional Category Hero ViewModel (null when the Pro module is absent). */
    private function heroRenderer(): ?object
    {
        if (!$this->heroResolved) {
            $this->heroResolved = true;
            if (class_exists(\Nebula\CategoryHero\ViewModel\CategoryHero::class)) {
                try {
                    $this->hero = $this->objectManager->get(\Nebula\CategoryHero\ViewModel\CategoryHero::class);
                } catch (\Throwable) {
                    $this->hero = null;
                }
            }
        }

        return $this->hero;
    }

    /** The category's raw image URL, or '' when none is configured. */
    public function imageUrl(Category $category): string
    {
        try {
            $url = $category->getImageUrl();
        } catch (\Throwable) {
            return '';
        }

        return is_string($url) ? $url : '';
    }

    /**
     * CSS `object-position` keeping the banner subject in frame at every viewport ratio, or '' for
     * the browser's centre. Needs the optional Nebula CMS frontend (asset focal point); Free stays centred.
     */
    public function focalPosition(Category $category): string
    {
        $focal = $this->focalResolver();
        if ($focal === null) {
            return '';
        }

        try {
            return (string) $focal->position($this->imageUrl($category));
        } catch (\Throwable) {
            return '';
        }
    }

    /** Lazily resolve the optional focal position ViewModel (null when the Pro module is absent). */
    private function focalResolver(): ?object
    {
        if (!$this->focalResolved) {
            $this->focalResolved = true;
            if (class_exists(\Nebula\CmsFrontend\ViewModel\FocalPosition::class)) {
                try {
                    $this->focal = $this->objectManager->get(\Nebula\CmsFrontend\ViewModel\FocalPosition::class);
                } catch (\Throwable) {
                    $this->focal = null;
                }
            }
        }

        return $this->focal;
    }

    public function has(Category $category): bool
    {
        return $this->imageUrl($category) !== '';
    }

    public function alt(Category $category): string
    {
        return (string) $category->getName();
    }

    /** Default <img> src (the largest derivative). */
    public function src(Category $category): string
    {
        $url = $this->imageUrl($category);
        if ($url === '') {
            return '';
        }
        [$width, $height] = self::SIZES[count(self::SIZES) - 1];

        return $this->optimise($url, $width, $height);
    }

    /** Responsive srcset of cover-cropped (focal-point aware) banner derivatives. */
    public function srcset(Category $category): string
    {
        $url = $this->imageUrl($category);
        if ($url === '') {
            return '';
        }

        $entries = [];
        foreach (self::SIZES as [$width, $height]) {
            $entries[] = $this->optimise($url, $width, $height) . ' ' . $width . 'w';
        }

        return implode(', ', $entries);
    }

    /**
     * Cover-crop + optimise via the Nebula image ViewModel (fit=cover applies the asset's focal point),
     * falling back to the original URL when the module is absent or on any failure.
     *
     * @param string $url
     * @param int $width
     * @param int $height
     * @return string
     */
    public function optimise(string $url, int $width, int $height): string
    {
        $optimiser = $this->imageOptimiser();
        if ($optimiser === null) {
            return $url;
        }

        try {
            return (string) $optimiser->url($url, [
                'width' => $width,
                'height' => $height,
                'fit' => 'cover',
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
}
