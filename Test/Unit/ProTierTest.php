<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Cache\Type\Collection as CollectionCache;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\Manager;
use Magento\Framework\Serialize\Serializer\Json;
use Nebula\NftCore\Model\Edition;
use Nebula\NftCore\Model\Edition\ProTier;
use Nebula\NftCore\Model\Theme\FallbackDirs;
use Nebula\NftCore\Model\Variant\Registry as VariantRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The tier list must name things that exist: a typo in it would leave a Pro setting unlocked in
 * Free admin without any error. Paths are checked against nft-core's system.xml (live field or,
 * once the field moves to Pro, its Free stub); variants against the real registry with Pro on.
 */
final class ProTierTest extends TestCase
{
    private const PACKAGES = __DIR__ . '/../../..';

    /** @var list<string> */
    private array $warnings = [];

    public function testEveryProConfigPathIsAFieldInSystemXml(): void
    {
        $fields = $this->systemXmlPaths();
        $paths = array_merge(ProTier::CONFIG_PATHS, array_keys(ProTier::OPTIONS));

        self::assertSame([], array_values(array_diff($paths, $fields)));
        self::assertSame($paths, array_values(array_unique($paths)));
    }

    public function testEveryProCategoryAttributeIsDeclaredInNftCore(): void
    {
        $declared = [];
        foreach (['Model', 'ViewModel'] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../' . $dir));
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                preg_match_all("/const ATTRIBUTE\w* = '(\w+)'/", (string) file_get_contents($file->getPathname()), $m);
                array_push($declared, ...$m[1]);
            }
        }

        self::assertSame([], array_values(array_diff(ProTier::CATEGORY_ATTRIBUTES, $declared)));
    }

    public function testEveryProVariantResolvesInTheRegistryWhenProIsOn(): void
    {
        $registry = $this->proRegistry();
        $missing = [];
        foreach (ProTier::VARIANTS as $type => $keys) {
            foreach ($keys as $key) {
                if ($registry->get($type, $key) === null) {
                    $missing[] = $type . '/' . $key;
                }
            }
        }

        self::assertSame([], $missing);
        self::assertSame([], $this->warnings);
    }

    public function testNoTypeDefaultsToAProVariant(): void
    {
        $registry = $this->proRegistry();
        foreach (array_keys(ProTier::VARIANTS) as $type) {
            self::assertFalse((new ProTier())->isVariant($type, $registry->default($type)), $type);
        }
    }

    /**
     * @param string $method
     * @param list<string> $args
     * @param bool $expected
     * @return void
     */
    #[DataProvider('lookupProvider')]
    public function testLookups(string $method, array $args, bool $expected): void
    {
        self::assertSame($expected, (new ProTier())->{$method}(...$args));
    }

    /**
     * @return array<string,array{string,list<string>,bool}>
     */
    public static function lookupProvider(): array
    {
        return [
            'pro path' => ['isConfigPath', ['nebula_nft/catalog/grid_promo'], true],
            'free path' => ['isConfigPath', ['nebula_nft/catalog/card_badge_attribute'], false],
            'pro variant' => ['isVariant', ['header', 'centered'], true],
            'free variant' => ['isVariant', ['header', 'classic'], false],
            'pro key under another type' => ['isVariant', ['footer', 'centered'], false],
            'unknown type' => ['isVariant', ['nope', 'mega'], false],
            'pro category attribute' => ['isCategoryAttribute', ['nebula_menu_label'], true],
            'free category attribute' => ['isCategoryAttribute', ['nebula_subcategory_nav'], false],
            'pro option' => ['isOption', ['nebula_nft/catalog/bundle_layout', 'b'], true],
            'free option' => ['isOption', ['nebula_nft/catalog/bundle_layout', 'a'], false],
            'option of another path' => ['isOption', ['nebula_nft/catalog/grid_promo', 'b'], false],
        ];
    }

    /**
     * @param bool $enabled
     * @return void
     */
    #[DataProvider('enablementProvider')]
    public function testEditionFollowsTheProModule(bool $enabled): void
    {
        $modules = $this->createMock(Manager::class);
        $modules->expects(self::once())->method('isEnabled')->with('Nebula_NftPro')->willReturn($enabled);

        self::assertSame($enabled, (new Edition($modules))->isPro());
    }

    /**
     * @return array<string,array{bool}>
     */
    public static function enablementProvider(): array
    {
        return ['enabled' => [true], 'disabled' => [false]];
    }

    /**
     * Every `section/group/field` path in the admin config of nft-core and the Pro packages.
     *
     * @return list<string>
     */
    private function systemXmlPaths(): array
    {
        $paths = [];
        foreach (['magento2-nft-core', 'magento2-nft-pro', 'magento2-checkout-marketing'] as $package) {
            $xml = simplexml_load_file(self::PACKAGES . '/' . $package . '/etc/adminhtml/system.xml');
            self::assertNotFalse($xml);
            foreach ($xml->xpath('/config/system/section/group/field') ?: [] as $field) {
                $group = $field->xpath('..')[0];
                $section = $group->xpath('..')[0];
                $paths[] = $section['id'] . '/' . $group['id'] . '/' . $field['id'];
            }
        }

        return $paths;
    }

    /**
     * The real registry over the NFT theme plus the variants Nebula_NftPro registers in its di.xml.
     *
     * @return VariantRegistry
     */
    private function proRegistry(): VariantRegistry
    {
        $proDir = (string) realpath(self::PACKAGES . '/magento2-nft-pro');
        $themeDir = (string) realpath(self::PACKAGES . '/magento2-theme-frontend-nft');

        $dirs = $this->createStub(FallbackDirs::class);
        $dirs->method('dirs')->willReturn([$themeDir]);
        $dirs->method('fingerprint')->willReturn('');

        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPath')->willReturnCallback(
            static fn (string $type, string $name): ?string => $type === ComponentRegistrar::MODULE
                && $name === Edition::PRO_MODULE ? $proDir : null
        );

        $cache = $this->createStub(CollectionCache::class);
        $cache->method('load')->willReturn(false);

        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('warning')->willReturnCallback(
            function (string|\Stringable $message): void {
                $this->warnings[] = (string) $message;
            }
        );

        return new VariantRegistry($dirs, new File(), new Json(), $cache, $logger, $registrar, $this->proPool($proDir));
    }

    /**
     * The `variants` argument Nebula_NftPro passes to the registry, from any of its di.xml files.
     *
     * @param string $proDir
     * @return array<string,string>
     */
    private function proPool(string $proDir): array
    {
        $pool = [];
        foreach (glob($proDir . '/etc/{,*/}di.xml', GLOB_BRACE) ?: [] as $file) {
            $xml = simplexml_load_file($file);
            self::assertNotFalse($xml);
            $query = sprintf('//type[@name="%s"]/arguments/argument[@name="variants"]/item', VariantRegistry::class);
            foreach ($xml->xpath($query) ?: [] as $item) {
                $pool[(string) $item['name']] = (string) $item;
            }
        }

        return $pool;
    }
}
