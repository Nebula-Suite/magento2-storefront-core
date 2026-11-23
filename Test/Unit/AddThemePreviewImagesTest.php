<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Nebula\NftCore\Setup\Patch\Data\AddThemePreviewImages;
use PHPUnit\Framework\TestCase;

/**
 * Existing shops get the theme preview once, a merchant's own preview stays, and a theme without
 * its source file or row is skipped without an error.
 */
final class AddThemePreviewImagesTest extends TestCase
{
    private string $themeDirectory;

    protected function setUp(): void
    {
        $this->themeDirectory = sys_get_temp_dir() . '/nft-preview-' . uniqid('', true);
        mkdir($this->themeDirectory . '/media', 0777, true);
        file_put_contents($this->themeDirectory . '/media/preview.jpg', 'jpeg-bytes');
    }

    protected function tearDown(): void
    {
        @unlink($this->themeDirectory . '/media/preview.jpg');
        @rmdir($this->themeDirectory . '/media');
        @rmdir($this->themeDirectory);
    }

    public function testCopiesThePreviewAndRecordsItOnAnEmptyRow(): void
    {
        $media = $this->createMock(WriteInterface::class);
        $media->method('isExist')->willReturn(false);
        $media->expects($this->exactly(2))->method('writeFile')->with(
            $this->matchesRegularExpression('#^theme/preview/nebula-nft(-child)?-preview\.jpg$#'),
            'jpeg-bytes'
        );

        $connection = $this->connection(['theme_id' => '5', 'preview_image' => null]);
        $connection->expects($this->exactly(2))->method('update')->with(
            'theme',
            $this->callback(static fn (array $bind): bool => str_ends_with($bind['preview_image'], '-preview.jpg')),
            ['theme_id = ?' => '5']
        );

        $this->patch($connection, $media, $this->themeDirectory)->apply();
    }

    public function testLeavesARowThatAlreadyHasAPreview(): void
    {
        $media = $this->createMock(WriteInterface::class);
        $media->expects($this->never())->method('writeFile');
        $connection = $this->connection(['theme_id' => '5', 'preview_image' => 'preview_image_abc.jpg']);
        $connection->expects($this->never())->method('update');

        $this->patch($connection, $media, $this->themeDirectory)->apply();
    }

    public function testSkipsAThemeWithoutARow(): void
    {
        $media = $this->createMock(WriteInterface::class);
        $media->expects($this->never())->method('writeFile');
        $connection = $this->connection(false);
        $connection->expects($this->never())->method('update');

        $this->patch($connection, $media, $this->themeDirectory)->apply();
    }

    public function testSkipsAMissingSourceFileAndAnUnregisteredTheme(): void
    {
        $media = $this->createMock(WriteInterface::class);
        $media->expects($this->never())->method('writeFile');
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects($this->never())->method('update');

        $this->patch($connection, $media, $this->themeDirectory . '/missing')->apply();
        $this->patch($connection, $media, null)->apply();
    }

    public function testReusesAnIdenticalFileFromAnEarlierRun(): void
    {
        $media = $this->createMock(WriteInterface::class);
        $media->method('isExist')->willReturn(true);
        $media->method('readFile')->willReturn('jpeg-bytes');
        $media->expects($this->never())->method('writeFile');
        $connection = $this->connection(['theme_id' => '5', 'preview_image' => '']);
        $connection->expects($this->exactly(2))->method('update')->with(
            'theme',
            $this->callback(static fn (array $bind): bool => !str_contains($bind['preview_image'], 'preview-')),
            $this->anything()
        );

        $this->patch($connection, $media, $this->themeDirectory)->apply();
    }

    public function testDoesNotOverwriteADifferentFileOfTheSameName(): void
    {
        $media = $this->createMock(WriteInterface::class);
        $media->method('isExist')->willReturnCallback(
            static fn (string $path): bool => !str_contains($path, '-' . substr(md5('jpeg-bytes'), 0, 8))
        );
        $media->method('readFile')->willReturn('someone elses bytes');
        $media->expects($this->exactly(2))->method('writeFile')->with(
            $this->stringContains(substr(md5('jpeg-bytes'), 0, 8)),
            'jpeg-bytes'
        );
        $connection = $this->connection(['theme_id' => '5', 'preview_image' => null]);
        $connection->expects($this->exactly(2))->method('update')->willReturn(1);

        $this->patch($connection, $media, $this->themeDirectory)->apply();
    }

    /**
     * @param array<string, mixed>|false $row The theme row the lookup returns.
     * @return AdapterInterface&\PHPUnit\Framework\MockObject\MockObject
     */
    private function connection(array|false $row): AdapterInterface
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchRow')->willReturn($row);

        return $connection;
    }

    private function patch(AdapterInterface $connection, WriteInterface $media, ?string $directory): AddThemePreviewImages
    {
        $setup = $this->createStub(ModuleDataSetupInterface::class);
        $setup->method('getConnection')->willReturn($connection);
        $setup->method('getTable')->willReturnArgument(0);

        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPath')->willReturn($directory);

        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('getDirectoryWrite')->with(DirectoryList::MEDIA)->willReturn($media);

        return new AddThemePreviewImages($setup, $registrar, $filesystem);
    }
}
