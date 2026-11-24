<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\NftCore\Model\Font\FontGenerator;
use Nebula\NftCore\Model\Font\FontSettings;
use Nebula\NftCore\Model\Skin\FontsProviderFactory;
use PHPUnit\Framework\TestCase;

class FontSettingsTest extends TestCase
{
    /**
     * @param array<string,string|null> $stored config path => value
     */
    private function settings(array $stored): FontSettings
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(static fn (string $path): ?string => $stored[$path] ?? null);

        return new FontSettings($config);
    }

    private function generator(FontSettings $settings, ?string $generated = null): FontGenerator
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($generated);

        $dir = $this->createStub(WriteInterface::class);
        $dir->method('getAbsolutePath')->willReturn(sys_get_temp_dir() . '/nft-font-settings');
        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryWrite')->willReturn($dir);

        return new FontGenerator(
            $settings,
            new FontsProviderFactory(),
            $filesystem,
            $this->createStub(StoreManagerInterface::class),
            $scopeConfig,
            $this->createStub(WriterInterface::class),
            new Json()
        );
    }

    public function testBlankFamilyKeepsTheSkinFont(): void
    {
        $this->assertSame([], $this->settings([])->families('default', 0));
    }

    public function testRemoteRoleBecomesAFamily(): void
    {
        $families = $this->settings([
            'nebula_nft/appearance/heading_font_family' => ' Lora ',
            'nebula_nft/appearance/heading_font_provider' => 'google-fonts',
            'nebula_nft/appearance/heading_font_weights' => '400, 700',
            'nebula_nft/appearance/heading_font_styles' => 'normal,italic',
            'nebula_nft/appearance/heading_font_fallback' => 'serif',
            'nebula_nft/appearance/heading_font_preload' => '0',
        ])->families('default', 0);

        $this->assertSame([
            'heading' => [
                'name' => 'Lora',
                'provider' => 'google-fonts',
                'cssVariable' => '--font-heading',
                'fallbacks' => ['serif'],
                'preload' => false,
                'weights' => ['400', '700'],
                'styles' => ['normal', 'italic'],
            ],
        ], $families);
    }

    public function testUploadedFileBecomesALocalVariantPerStyle(): void
    {
        $families = $this->settings([
            'nebula_nft/appearance/body_font_family' => 'Brand Sans',
            'nebula_nft/appearance/body_font_provider' => 'local',
            'nebula_nft/appearance/body_font_file' => 'stores/2/brand.woff2',
            'nebula_nft/appearance/body_font_weights' => '100 900',
            'nebula_nft/appearance/body_font_styles' => 'normal',
        ])->families('stores', 2);

        $this->assertSame(
            [['src' => ['local/stores/2/brand.woff2'], 'weight' => '100 900', 'style' => 'normal']],
            $families['body']['variants']
        );
    }

    public function testFormValuesReplaceStoredOnes(): void
    {
        $families = $this->settings(['nebula_nft/appearance/body_font_family' => 'Inter'])
            ->families('default', 0, ['body' => ['family' => 'Roboto']]);

        $this->assertSame('Roboto', $families['body']['name']);
    }

    public function testErrorsNameTheRole(): void
    {
        $settings = $this->settings([
            'nebula_nft/appearance/body_font_family' => 'Inter',
            'nebula_nft/appearance/body_font_weights' => '400, 300 700',
        ]);
        $errors = $this->generator($settings)->errors($settings->families('default', 0));

        $this->assertNotEmpty($errors);
        $this->assertStringStartsWith('Body font', $errors[0]);
    }

    public function testCorruptStoredFontDataGivesTheEmptySet(): void
    {
        $empty = ['css' => '', 'variables' => [], 'preloads' => []];

        $this->assertSame($empty, $this->generator($this->settings([]), '{not json')->stored());
        $this->assertSame($empty, $this->generator($this->settings([]), '')->stored());
    }

    public function testFontPathsAreRecognised(): void
    {
        $this->assertTrue(FontSettings::isFontPath('nebula_nft/appearance/heading_font_weights'));
        $this->assertFalse(FontSettings::isFontPath('nebula_nft/appearance/primary_color'));
    }
}
