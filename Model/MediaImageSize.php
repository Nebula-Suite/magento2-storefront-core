<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Pixel size of an image in the media folder, for the width and height of its `<img>`.
 */
class MediaImageSize
{
    /** @var array<string, array{width: int, height: int}|null> */
    private array $sizes = [];

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Size of the file a media URL points at; null for an external or unreadable one.
     *
     * @param string $url
     * @param int|null $maxHeight Scales a higher image down to this height, its ratio kept.
     * @return array{width: int, height: int}|null
     */
    public function of(string $url, ?int $maxHeight = null): ?array
    {
        if (!array_key_exists($url, $this->sizes)) {
            $this->sizes[$url] = $this->read($url);
        }
        $size = $this->sizes[$url];
        if ($size === null || $maxHeight === null || $size['height'] <= $maxHeight) {
            return $size;
        }

        return [
            'width' => max(1, (int) round($size['width'] * $maxHeight / $size['height'])),
            'height' => $maxHeight,
        ];
    }

    /**
     * @param string $url
     * @return array{width: int, height: int}|null
     */
    private function read(string $url): ?array
    {
        try {
            $file = $this->mediaFile($url);
            if ($file === '' || str_contains($file, '..')) {
                return null;
            }
            $media = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
            if (!$media->isFile($file)) {
                return null;
            }
            if (str_ends_with(strtolower($file), '.svg')) {
                return $this->svg($media->readFile($file));
            }
            $size = getimagesizefromstring($media->readFile($file));
        } catch (\Throwable) {
            return null;
        }

        return $size ? $this->size((float) $size[0], (float) $size[1]) : null;
    }

    /**
     * Path in the media folder of a URL under the store's media base URL, or '' for any other URL.
     *
     * @param string $url
     * @return string
     */
    private function mediaFile(string $url): string
    {
        $base = $this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);
        $basePath = rtrim((string) parse_url($base, PHP_URL_PATH), '/') . '/';
        $path = (string) parse_url($url, PHP_URL_PATH);
        $host = parse_url($url, PHP_URL_HOST);
        if (($host && $host !== parse_url($base, PHP_URL_HOST)) || !str_starts_with($path, $basePath)) {
            return '';
        }

        return rawurldecode(substr($path, strlen($basePath)));
    }

    /**
     * @param string $source
     * @return array{width: int, height: int}|null
     */
    private function svg(string $source): ?array
    {
        if (!preg_match('/<svg\b[^>]*>/i', $source, $tag)) {
            return null;
        }
        $hasSize = preg_match('/\swidth=["\']([\d.]+)(?:px)?["\']/', $tag[0], $width)
            && preg_match('/\sheight=["\']([\d.]+)(?:px)?["\']/', $tag[0], $height);
        if ($hasSize) {
            return $this->size((float) $width[1], (float) $height[1]);
        }

        return preg_match('/\sviewBox=["\']\s*\S+[\s,]+\S+[\s,]+([\d.]+)[\s,]+([\d.]+)/', $tag[0], $box)
            ? $this->size((float) $box[1], (float) $box[2])
            : null;
    }

    /**
     * @param float $width
     * @param float $height
     * @return array{width: int, height: int}|null
     */
    private function size(float $width, float $height): ?array
    {
        $size = ['width' => (int) round($width), 'height' => (int) round($height)];

        return $size['width'] > 0 && $size['height'] > 0 ? $size : null;
    }
}
