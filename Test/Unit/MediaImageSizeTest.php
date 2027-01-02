<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Unit;

use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\StorefrontCore\Model\MediaImageSize;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MediaImageSizeTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAABCAYAAAD0In+KAAAAC0lEQVR4nGNgQAcAABIAAeRVjecAAAAASUVORK5CYII=';

    /**
     * @param array{width: int, height: int}|null $expected
     */
    #[DataProvider('fileProvider')]
    public function testSizeOfAMediaUrl(string $url, string $content, ?array $expected): void
    {
        $this->assertSame($expected, $this->sizeOf($url, $content));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: array{width: int, height: int}|null}>
     */
    public static function fileProvider(): array
    {
        $media = 'https://shop.test/media/';
        $png = (string) base64_decode(self::PNG);
        $two = ['width' => 2, 'height' => 1];

        return [
            'a raster file' => [$media . 'label/a.png', $png, $two],
            'with a query string' => [$media . 'label/a.png?v=1', $png, $two],
            'without a host' => ['/media/label/a.png', $png, $two],
            'on the other scheme' => ['http://shop.test/media/label/a.png', $png, $two],
            'an empty file' => [$media . 'label/a.png', '', null],
            'not an image' => [$media . 'label/a.png', 'text', null],
            'SVG attributes' => [$media . 'a.svg', '<svg width="40px" height="20">', ['width' => 40, 'height' => 20]],
            'SVG viewBox' => [$media . 'a.svg', '<svg viewBox="0 0 120.4 32">', ['width' => 120, 'height' => 32]],
            'SVG without a size' => [$media . 'a.svg', '<svg width="100%">', null],
            'outside media' => ['https://example.com/a.png', $png, null],
            'the media path of another host' => ['https://example.com/media/a.png', $png, null],
            'a path that climbs out' => [$media . '../app/a.png', $png, null],
        ];
    }

    public function testAMediaHostOfItsOwn(): void
    {
        $size = $this->imageSize((string) base64_decode(self::PNG), 'https://cdn.test/');

        $this->assertSame(['width' => 2, 'height' => 1], $size->of('https://cdn.test/label/a.png'));
        $this->assertNull($size->of('https://shop.test/media/label/a.png'));
    }

    /**
     * @param array{width: int, height: int} $expected
     */
    #[DataProvider('maxHeightProvider')]
    public function testASizeIsScaledDownToAMaximumHeight(int $width, int $height, array $expected): void
    {
        $size = $this->imageSize(sprintf('<svg width="%d" height="%d">', $width, $height));

        $this->assertSame($expected, $size->of('https://shop.test/media/a.svg', 24));
    }

    /**
     * @return array<string, array{0: int, 1: int, 2: array{width: int, height: int}}>
     */
    public static function maxHeightProvider(): array
    {
        return [
            'a higher image keeps its ratio' => [800, 200, ['width' => 96, 'height' => 24]],
            'a lower image keeps its size' => [30, 16, ['width' => 30, 'height' => 16]],
            'a very narrow image keeps a width' => [1, 400, ['width' => 1, 'height' => 24]],
        ];
    }

    public function testAFileIsReadOncePerUrl(): void
    {
        $directory = $this->createMock(ReadInterface::class);
        $directory->method('isFile')->willReturn(true);
        $directory->expects($this->once())->method('readFile')->willReturn('<svg width="800" height="200">');
        $size = $this->imageSizeIn($directory);

        $this->assertSame(['width' => 800, 'height' => 200], $size->of('https://shop.test/media/a.svg'));
        $this->assertSame(['width' => 96, 'height' => 24], $size->of('https://shop.test/media/a.svg', 24));
    }

    private function sizeOf(string $url, string $content): mixed
    {
        set_error_handler(static fn (int $level, string $message) => throw new \ErrorException($message));
        try {
            return $this->imageSize($content)->of($url);
        } finally {
            restore_error_handler();
        }
    }

    private function imageSize(string $content, string $mediaBase = 'https://shop.test/media/'): MediaImageSize
    {
        $directory = $this->createStub(ReadInterface::class);
        $directory->method('isFile')->willReturn(true);
        $directory->method('readFile')->willReturn($content);

        return $this->imageSizeIn($directory, $mediaBase);
    }

    private function imageSizeIn(
        ReadInterface $directory,
        string $mediaBase = 'https://shop.test/media/'
    ): MediaImageSize {
        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryRead')->willReturn($directory);
        $store = $this->createStub(Store::class);
        $store->method('getBaseUrl')->willReturn($mediaBase);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new MediaImageSize($filesystem, $storeManager);
    }
}
