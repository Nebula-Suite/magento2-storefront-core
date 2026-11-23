<?php

declare(strict_types=1);

namespace Nebula\NftCore\Setup\Patch\Data;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Gives the Nebula NFT themes their preview image on shops that registered them before the
 * themes shipped media/preview.jpg.
 *
 * Magento copies a theme's preview only when it first registers the theme row, so those shops
 * keep "No preview image" in Content > Design > Themes. A row that already names a preview is
 * left alone: it is either this patch's earlier work or an image a merchant uploaded. A theme
 * that is not installed, has no row yet (Magento then copies the preview itself) or has lost
 * its source file is skipped. Nothing here throws, so a missing file never blocks setup:upgrade.
 */
class AddThemePreviewImages implements DataPatchInterface
{
    public const THEMES = [
        'Nebula/Nft' => 'nebula-nft-preview',
        'Nebula/NftChild' => 'nebula-nft-child-preview',
    ];

    private const SOURCE = 'media/preview.jpg';
    private const TARGET_DIRECTORY = 'theme/preview';

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly ComponentRegistrarInterface $componentRegistrar,
        private readonly Filesystem $filesystem
    ) {
    }

    /**
     * @return self
     */
    public function apply(): self
    {
        foreach (self::THEMES as $themePath => $baseName) {
            $this->addPreview('frontend/' . $themePath, $themePath, $baseName);
        }

        return $this;
    }

    /**
     * Copies one theme's preview into the media folder and records it on the theme row.
     *
     * @param string $registeredName Component name, area first.
     * @param string $themePath Value of theme.theme_path.
     * @param string $baseName File name of the copy, without extension.
     * @return void
     */
    private function addPreview(string $registeredName, string $themePath, string $baseName): void
    {
        $themeDirectory = $this->componentRegistrar->getPath(ComponentRegistrar::THEME, $registeredName);
        if ($themeDirectory === null || !is_file($themeDirectory . '/' . self::SOURCE)) {
            return;
        }

        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable('theme');
        $current = $connection->fetchRow(
            $connection->select()
                ->from($table, ['theme_id', 'preview_image'])
                ->where('area = ?', 'frontend')
                ->where('theme_path = ?', $themePath)
        );
        if (!$current || (string) $current['preview_image'] !== '') {
            return;
        }

        $contents = file_get_contents($themeDirectory . '/' . self::SOURCE);
        if ($contents === false) {
            return;
        }

        $media = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
        $fileName = $baseName . '.jpg';
        $target = self::TARGET_DIRECTORY . '/' . $fileName;
        if ($media->isExist($target) && $media->readFile($target) !== $contents) {
            $fileName = $baseName . '-' . substr(md5($contents), 0, 8) . '.jpg';
            $target = self::TARGET_DIRECTORY . '/' . $fileName;
        }
        if (!$media->isExist($target)) {
            $media->writeFile($target, $contents);
        }

        $connection->update($table, ['preview_image' => $fileName], ['theme_id = ?' => $current['theme_id']]);
    }

    /**
     * @return string[]
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @return string[]
     */
    public function getAliases(): array
    {
        return [];
    }
}
