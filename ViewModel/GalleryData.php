<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Gallery JSON contract (Option A).
 *
 * Produces the product gallery as a typed array of images, so the template only
 * emits JSON and the nftGallery Alpine component consumes it. The image array
 * building (previously inline in gallery.phtml) lives here, separating data from
 * presentation.
 *
 * Contract (mirrored by GalleryImage in web/ts/components/gallery.ts):
 *   { main, large, full, thumb, width, height, large_width, thumb_width, thumb_height, caption,
 *     media_type: 'image'|'external-video', video_url?, provider?, video_title?, spin?, focus? }[]
 * The image in the product's `image` (main) role comes first, so it is the one the
 * template renders as the LCP candidate. `main` is the medium PDP size (shown in the
 * frame), `large` its 2x counterpart for srcset, and width/height are the configured
 * view.xml sizes (the frame is kept, so they are the served dimensions); `full` is the original,
 * full-resolution media URL used by the lightbox so a zoom shows real detail
 * (no extra image generation). Video entries (ProductVideo) carry the embeddable
 * iframe URL so nftGallery can play them in-place, and the title the iframe is
 * announced by; image entries omit the video keys.
 *
 * An image whose label starts with `360:` is a frame of a 360 spin: it gets `spin: true` and its
 * caption loses the prefix. Frames run in gallery position order. Only the `showcase` layout plays
 * them as a sequence; every other layout shows them as ordinary images.
 *
 * A label that starts with `focus:x,y` (after any `360:`) sets the image's focal point: x and y are
 * percentages from 0 to 100 of the width and the height, so `focus:50,20 Front` keeps the top middle
 * in view when a frame crops the image. The entry gets `focus` as an `object-position` value
 * ("50% 20%") and the caption loses the token. A token that does not parse, or is out of range, is
 * still removed from the caption but sets no focus, so the image stays centred.
 *
 * `$unframed` serves the `showcase` sizes, which keep the image's own shape instead of padding it to
 * a square (view.xml `frame` false). Their width and height are the configured box, not the served
 * size, which the showcase frame ignores: it fills with `object-fit: cover`.
 */
class GalleryData implements ArgumentInterface
{
    private const ROLE_THUMB = 'product_page_image_small';
    private const ROLE_MAIN = 'product_page_image_medium';
    private const ROLE_LARGE = 'product_page_image_large';
    private const ROLE_SHOWCASE_MAIN = 'product_page_image_showcase';
    private const ROLE_SHOWCASE_LARGE = 'product_page_image_showcase_large';
    private const ROLE_COMPACT = 'product_page_image_compact';
    private const ROLE_MID = 'product_page_image_mid';
    private const ROLE_SHOWCASE_COMPACT = 'product_page_image_showcase_compact';
    private const ROLE_SHOWCASE_MID = 'product_page_image_showcase_mid';
    private const SPIN_LABEL_PREFIX = '360:';
    private const FOCUS_LABEL_PREFIX = 'focus:';

    public function __construct(
        private readonly ImageHelper $imageHelper
    ) {
    }

    /**
     * The annotation used to stop at `caption`, which made `media_type` — set on every entry since
     * video support landed — invisible to PHPStan, and the two video keys with it. A test reading
     * `$images[0]['media_type']` was the first thing to ask.
     *
     * @return array<int,array{main:string,large:string,srcset:string,full:string,thumb:string,width:int,height:int,large_width:int,thumb_width:int,thumb_height:int,caption:string,media_type:string,video_url?:string,provider?:string,video_title?:string,spin?:bool,focus?:string}>
     */
    public function forProduct(ProductInterface $product, bool $unframed = false): array
    {
        $roleMain = $unframed ? self::ROLE_SHOWCASE_MAIN : self::ROLE_MAIN;
        $roleLarge = $unframed ? self::ROLE_SHOWCASE_LARGE : self::ROLE_LARGE;
        $roleCompact = $unframed ? self::ROLE_SHOWCASE_COMPACT : self::ROLE_COMPACT;
        $roleMid = $unframed ? self::ROLE_SHOWCASE_MID : self::ROLE_MID;
        $gallery = $product->getMediaGalleryImages();
        if (!$gallery) {
            return [];
        }

        $mainFile = (string) $product->getData('image');
        $images = [];
        foreach ($gallery as $image) {
            $file = $image->getData('file');
            $mediaType = (string) ($image->getData('media_type') ?: 'image');
            $label = (string) $image->getData('label');
            $spin = $mediaType === 'image' && str_starts_with($label, self::SPIN_LABEL_PREFIX);
            if ($spin) {
                $label = trim(substr($label, strlen(self::SPIN_LABEL_PREFIX)));
            }
            [$label, $focus] = $this->focus($label);
            $entry = [
                'main' => $this->url($product, $roleMain, $file),
                'large' => $this->url($product, $roleLarge, $file),
                'srcset' => $this->srcset($product, $file, [$roleCompact, $roleMid, $roleLarge]),
                // Original, full-resolution URL for the lightbox; the media-gallery
                // item's `url` is the un-resized source, so no extra image is
                // generated. Falls back to the medium `main` if it is ever absent.
                'full' => (string) ($image->getData('url') ?: $this->url($product, $roleMain, $file)),
                'thumb' => $this->url($product, self::ROLE_THUMB, $file),
                ...$this->size($product, $roleMain, 'width', 'height'),
                'large_width' => $this->size($product, $roleLarge, 'w', 'h')['w'],
                ...$this->size($product, self::ROLE_THUMB, 'thumb_width', 'thumb_height'),
                'caption' => $label !== '' ? $label : (string) $product->getName(),
                'media_type' => $mediaType,
            ];
            if ($spin) {
                $entry['spin'] = true;
            }
            if ($focus !== null) {
                $entry['focus'] = $focus;
            }
            if ($mediaType === 'external-video') {
                $videoUrl = (string) ($image->getData('video_url') ?? '');
                $entry['video_url'] = $this->toEmbedUrl($videoUrl);
                $entry['provider'] = $this->provider($videoUrl);
                $entry['video_title'] = (string) ($image->getData('video_title') ?: $entry['caption']);
            }
            if ($mainFile !== '' && $file === $mainFile && $images !== []) {
                array_unshift($images, $entry);
                $mainFile = '';
                continue;
            }
            $images[] = $entry;
        }

        return $images;
    }

    /**
     * Split a gallery for the `showcase` layout: the stage keeps the photos, and the spin frames
     * and the videos move to their own tabs. A spin needs two frames to turn, so a lone frame
     * stays a photo. With no photo left there is nothing to put first on the stage, so the
     * gallery stays whole and gets no tabs.
     *
     * @param array<int,array<string,mixed>> $images The result of forProduct().
     * @return array{photos:array<int,array<string,mixed>>,spin:array<int,array<string,mixed>>,videos:array<int,array<string,mixed>>}
     */
    public function showcaseSets(array $images): array
    {
        $frames = count(array_filter($images, static fn (array $image): bool => !empty($image['spin'])));
        $sets = ['photos' => [], 'spin' => [], 'videos' => []];
        foreach ($images as $image) {
            $set = match (true) {
                $frames >= 2 && !empty($image['spin']) => 'spin',
                ($image['media_type'] ?? '') === 'external-video' => 'videos',
                default => 'photos',
            };
            $sets[$set][] = $image;
        }

        return $sets['photos'] === [] ? ['photos' => $images, 'spin' => [], 'videos' => []] : $sets;
    }

    /**
     * Split a leading `focus:x,y` token off a label.
     *
     * @param string $label
     * @return array{0:string,1:?string} The label without the token, and the focal point as an
     *     `object-position` value, or null when there is none or it is invalid.
     */
    private function focus(string $label): array
    {
        if (!str_starts_with($label, self::FOCUS_LABEL_PREFIX)) {
            return [$label, null];
        }
        $rest = substr($label, strlen(self::FOCUS_LABEL_PREFIX));
        if (!preg_match('/^\s*(\d+(?:\.\d+)?)\s*,\s*(\d+(?:\.\d+)?)(?=\s|$)(.*)$/s', $rest, $m)) {
            return [trim((string) preg_replace('/^\S*/', '', $rest)), null];
        }
        $x = (float) $m[1];
        $y = (float) $m[2];
        $focus = $x <= 100 && $y <= 100 ? $x . '% ' . $y . '%' : null;

        return [trim($m[3]), $focus];
    }

    /**
     * Normalize a watch URL to its embeddable iframe form so the iframe src works
     * without client-side rewriting (e.g. youtu.be/ID -> youtube-nocookie.com/embed/ID).
     * youtube-nocookie is YouTube's privacy-enhanced mode: a view there does not feed the
     * shopper's YouTube history or recommendations.
     */
    private function toEmbedUrl(string $url): string
    {
        if (preg_match('~(?:youtube\.com/watch\?v=|youtu\.be/)([\w-]+)~', $url, $m)) {
            return 'https://www.youtube-nocookie.com/embed/' . $m[1];
        }
        if (preg_match('~vimeo\.com/(?:video/)?(\d+)~', $url, $m)) {
            return 'https://player.vimeo.com/video/' . $m[1];
        }
        return $url;
    }

    private function provider(string $url): string
    {
        if (str_contains($url, 'vimeo')) {
            return 'vimeo';
        }
        return 'youtube';
    }

    /**
     * Configured view.xml size of an image role, keyed for the gallery entry.
     *
     * @param ProductInterface $product
     * @param string $imageId view.xml image id
     * @param string $widthKey
     * @param string $heightKey
     * @return array<string,int>
     */
    private function size(ProductInterface $product, string $imageId, string $widthKey, string $heightKey): array
    {
        $image = $this->imageHelper->init($product, $imageId);

        return [$widthKey => (int) $image->getWidth(), $heightKey => (int) $image->getHeight()];
    }

    /**
     * A srcset of the given roles, each at its configured width, so a 2x screen on a narrow
     * stage gets the nearest step instead of the largest file.
     *
     * @param ProductInterface $product
     * @param string|null $file
     * @param string[] $roles view.xml image ids, smallest first
     * @return string
     */
    private function srcset(ProductInterface $product, ?string $file, array $roles): string
    {
        $candidates = [];
        foreach ($roles as $role) {
            $width = $this->size($product, $role, 'w', 'h')['w'];
            if ($width > 0) {
                $candidates[] = $this->url($product, $role, $file) . ' ' . $width . 'w';
            }
        }

        return implode(', ', $candidates);
    }

    private function url(ProductInterface $product, string $imageId, ?string $file): string
    {
        $image = $this->imageHelper->init($product, $imageId);
        if ($file) {
            $image->setImageFile($file);
        }
        return $image->getUrl();
    }
}
