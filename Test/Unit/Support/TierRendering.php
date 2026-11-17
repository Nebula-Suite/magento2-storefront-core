<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit\Support;

use Composer\InstalledVersions;
use Magento\Framework\App\Cache\Type\Collection as CollectionCache;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Escaper;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Translate\InlineInterface;
use Magento\Framework\ZendEscaper;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\Model\Skin\Registry as SkinRegistry;
use Nebula\NftCore\Model\Theme\FallbackDirs;
use Nebula\NftCore\Model\Variant\Registry as VariantRegistry;
use Nebula\NftCore\ViewModel\ThemeConfig;
use Psr\Log\LoggerInterface;

/**
 * Free and Pro render assertions for the tier seams (Siteation/nebula-frontend#1282).
 *
 * CI runs every unit suite twice: the Pro job with the whole harness, and the Free job with
 * `nebula/magento2-nft-pro` removed from it, which is the harness's equivalent of
 * `Nebula_NftPro` being disabled. A seam test renders through this trait and states both
 * answers with tierExpect(), so the same test proves "Free renders the Free default" in one
 * job and "Pro renders the variant" in the other:
 *
 *     $html = $this->renderTemplate($themeConfig->variantTemplate('header', $key), $data);
 *     $this->assertStringContainsString($this->tierExpect('header-classic', 'header-centered'), $html);
 *
 * Templates resolve the way the storefront resolves them for the NFT theme: a theme override
 * first, then the module's view/frontend/templates. Partials a template renders through
 * `Nebula\NftCore\Block\Partial` are rendered too, down to $depth levels, and below that left
 * as an HTML comment naming the template, so a test only has to feed the templates it asserts on.
 */
trait TierRendering
{
    /** Equals Edition::PRO_MODULE (Siteation/nebula-frontend#1283). */
    private const PRO_MODULE = 'Nebula_NftPro';

    /**
     * Whether this run is the Pro tier, read from what the harness installed.
     *
     * @return bool
     */
    protected static function isProTier(): bool
    {
        return InstalledVersions::isInstalled('nebula/magento2-nft-pro');
    }

    /**
     * The value this tier must produce.
     *
     * @param string $free expected with Nebula_NftPro disabled
     * @param string $pro expected with Nebula_NftPro enabled
     * @return string
     */
    protected function tierExpect(string $free, string $pro): string
    {
        return self::isProTier() ? $pro : $free;
    }

    /**
     * A module manager that reports Nebula_NftPro as this tier has it, for constructing Edition.
     *
     * @return ModuleManager
     */
    protected function tierModuleManager(): ModuleManager
    {
        $isPro = self::isProTier();
        $manager = $this->createStub(ModuleManager::class);
        $manager->method('isEnabled')->willReturnCallback(
            static fn (string $module): bool => $module === self::PRO_MODULE ? $isPro : true
        );

        return $manager;
    }

    /**
     * The NFT theme package root.
     *
     * @return string
     */
    protected static function themeDir(): string
    {
        return dirname(__DIR__, 4) . '/magento2-theme-frontend-nft';
    }

    /**
     * The variant registry as the theme's own manifests define it, uncached.
     *
     * @return VariantRegistry
     */
    protected function tierVariantRegistry(): VariantRegistry
    {
        $dirs = $this->createStub(FallbackDirs::class);
        $dirs->method('dirs')->willReturn([self::themeDir()]);
        $dirs->method('fingerprint')->willReturn('tier');

        return new VariantRegistry(
            $dirs,
            new File(),
            new Json(),
            $this->createStub(CollectionCache::class),
            $this->createStub(LoggerInterface::class),
            new ComponentRegistrar(),
            self::tierVariantPool()
        );
    }

    /**
     * The `variants` argument nft-pro's di.xml gives the registry, empty on the Free tier.
     *
     * @return array<string, string>
     */
    protected static function tierVariantPool(): array
    {
        $di = dirname(__DIR__, 4) . '/magento2-nft-pro/etc/di.xml';
        if (!self::isProTier() || !is_file($di)) {
            return [];
        }

        $pool = [];
        $xml = simplexml_load_file($di);
        foreach ($xml->xpath('//type[@name="Nebula\\NftCore\\Model\\Variant\\Registry"]//argument[@name="variants"]/item') ?: [] as $item) {
            $pool[(string) $item['name']] = trim((string) $item);
        }

        return $pool;
    }

    /**
     * ThemeConfig over the tier's variant registry, with store config from a map and no skin.
     *
     * @param array<string, string> $config store scope values by config path
     * @return ThemeConfig
     */
    protected function tierThemeConfig(array $config = []): ThemeConfig
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path, string $scope = ScopeInterface::SCOPE_STORE): ?string => $config[$path] ?? null
        );

        return new ThemeConfig(
            $scopeConfig,
            $this->tierVariantRegistry(),
            $this->createStub(SkinRegistry::class)
        );
    }

    /**
     * Render a template the way a Template block would, with $data as the block data.
     *
     * @param string $template a Module::path template id
     * @param array<string, mixed> $data
     * @param int $depth partial levels rendered below this one
     * @return string
     */
    protected function renderTemplate(string $template, array $data = [], int $depth = 1): string
    {
        $file = self::templateFile($template);
        $this->assertNotNull($file, 'No template file for ' . $template);

        $block = new TierTemplateBlock(
            $data,
            fn (string $child, array $childData): string => $depth > 0
                ? $this->renderTemplate($child, $childData, $depth - 1)
                : '<!-- partial:' . $child . ' -->',
            static fn (string $id): string|false => self::templateFile($id) ?? false
        );

        // escapeHtmlAttr() asks the object manager for these two unless they are set.
        $escaper = new Escaper();
        (new \ReflectionProperty(Escaper::class, 'translateInline'))
            ->setValue($escaper, $this->createStub(InlineInterface::class));
        (new \ReflectionProperty(Escaper::class, 'escaper'))->setValue($escaper, new ZendEscaper());

        ob_start();
        try {
            (static function (string $file, TierTemplateBlock $block, Escaper $escaper): void {
                include $file;
            })($file, $block, $escaper);
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }

    /**
     * The file a template id renders from, or null when neither the theme nor the module has it.
     *
     * @param string $template
     * @return string|null
     */
    private static function templateFile(string $template): ?string
    {
        [$module, $path] = explode('::', $template, 2) + ['', ''];

        $candidates = [self::themeDir() . '/' . $module . '/templates/' . $path];
        $moduleDir = (new ComponentRegistrar())->getPath(ComponentRegistrar::MODULE, $module);
        if ($moduleDir !== null) {
            $candidates[] = $moduleDir . '/view/frontend/templates/' . $path;
        }

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
