<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Cache\Type\Collection as CollectionCache;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\Model\ModuleAsset\Registry;

/**
 * How a module gets its own assets onto the storefront.
 *
 * This is the extensibility contract, so the test is written from the outside: a module is a
 * directory that either does or does not hold the file, and the registry answers with asset ids the
 * view layer can resolve. It runs against a real temp tree with the real file driver for the reason
 * `SourceGeneratorTest` gives — discovery is filesystem behaviour, and a stubbed filesystem would
 * let it pass against an answer the test invented.
 *
 * One class, configured twice in `di.xml`: `module.css` and `module.js`. The configured-path tests
 * at the end are what keep that a configuration rather than a second copy of this file.
 *
 * Two properties matter more than the happy path. **The answer is an asset id, not a path**, because
 * the id is what goes through Magento's view-file fallback: a theme overrides a module's stylesheet
 * by shipping its own copy, and an absolute path would take that away. And **the order is by module
 * name**, because these are separate `<link>` elements and the cascade therefore depends on it —
 * unordered discovery would mean two installs of the same modules rendering differently.
 */
class ModuleAssetRegistryTest extends TestCase
{
    private string $root = '';

    protected function setUp(): void
    {
        $this->root = (string) realpath((string) sys_get_temp_dir())
            . '/nft-module-css-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0o777, true);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
    }

    /** The whole contract: drop the file in, get emitted. No layout XML, no registration call. */
    public function testAModuleShippingTheStylesheetContributesIt(): void
    {
        $this->makeModule('Vendor_Styled', true);

        $this->assertSame(['Vendor_Styled::css/module.css'], $this->registry()->assetIds());
    }

    /** A module without one contributes nothing, rather than a link to a 404. */
    public function testAModuleWithoutTheStylesheetContributesNothing(): void
    {
        $this->makeModule('Vendor_Plain', false);

        $this->assertSame([], $this->registry()->assetIds());
    }

    /**
     * Enabled, not merely installed — the opposite of the SourceGenerator's policy, and deliberately
     * so. There, dropping a disabled module would silently purge its classes from a compiled bundle
     * nobody rebuilds. Here the set is computed live, so a module that comes back brings its
     * stylesheet with it on the next request, and shipping CSS for templates that never render is
     * only weight.
     */
    public function testADisabledModuleIsSkipped(): void
    {
        $this->makeModule('Vendor_Off', true);

        $this->assertSame([], $this->registry(enabled: [])->assetIds());
    }

    /** Separate <link> elements, so document order is the cascade and it may not vary by install. */
    public function testTheOrderIsByModuleName(): void
    {
        $this->makeModule('Zed_Last', true);
        $this->makeModule('Acme_First', true);
        $this->makeModule('Mid_One', true);

        $this->assertSame(
            ['Acme_First::css/module.css', 'Mid_One::css/module.css', 'Zed_Last::css/module.css'],
            $this->registry()->assetIds()
        );
    }

    /** A cached set is trusted, so the storefront does not stat every installed module per request. */
    public function testTheDiscoveredSetIsCached(): void
    {
        $this->makeModule('Vendor_Styled', true);

        $cache = $this->createMock(CollectionCache::class);
        $cache->method('load')->willReturn(false);
        $cache->expects($this->once())
            ->method('save')
            ->with($this->stringContains('Vendor_Styled'));

        $registry = $this->registry(cache: $cache);
        $registry->assetIds();
        $registry->assetIds();
    }

    /** And a cache hit answers without touching the filesystem at all. */
    public function testACacheHitIsUsedInsteadOfWalkingTheModules(): void
    {
        $this->makeModule('Vendor_Styled', true);

        $cache = $this->createMock(CollectionCache::class);
        $cache->method('load')->willReturn('["Cached_Module::css\/module.css"]');
        $cache->expects($this->never())->method('save');

        $this->assertSame(['Cached_Module::css/module.css'], $this->registry(cache: $cache)->assetIds());
    }

    // ── the second configuration ───────────────────────────────────────────────────────────────

    /**
     * The JS half of the contract is the same registry with a different path, which is the only
     * reason there is one class here rather than two nearly identical ones.
     */
    public function testTheConfiguredPathDecidesWhatIsCollected(): void
    {
        $this->makeModuleWithBundle('Vendor_Behaviour');

        $registry = $this->registry(
            modulePath: 'view/frontend/web/js/module.js',
            assetIdFormat: '%s::js/module.js'
        );

        $this->assertSame(['Vendor_Behaviour::js/module.js'], $registry->assetIds());
    }

    /** And the two do not see each other's files, so a module can ship either, or both, or neither. */
    public function testAStylesheetIsNotCollectedAsABundle(): void
    {
        $this->makeModule('Vendor_StyledOnly', true);

        $registry = $this->registry(
            modulePath: 'view/frontend/web/js/module.js',
            assetIdFormat: '%s::js/module.js'
        );

        $this->assertSame([], $registry->assetIds());
    }

    // ── harness ────────────────────────────────────────────────────────────────────────────────

    /**
     * @param string[]|null $enabled module names the module list knows; null means "all discovered"
     * @param string $modulePath the file this registry looks for
     * @param string $assetIdFormat the asset id it answers with
     */
    private function registry(
        ?array $enabled = null,
        ?CollectionCache $cache = null,
        string $modulePath = 'view/frontend/web/css/module.css',
        string $assetIdFormat = '%s::css/module.css'
    ): Registry {
        $paths = [];
        foreach ((array) scandir($this->root) as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $paths[$entry] = $this->root . '/' . $entry;
            }
        }

        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPaths')->willReturnCallback(
            static fn (string $type): array => $type === ComponentRegistrar::MODULE ? $paths : []
        );

        $known = $enabled ?? array_keys($paths);
        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('has')->willReturnCallback(
            static fn (string $name): bool => in_array($name, $known, true)
        );

        if ($cache === null) {
            $cache = $this->createStub(CollectionCache::class);
            $cache->method('load')->willReturn(false);
        }

        return new Registry(
            $registrar,
            $moduleList,
            new FileDriver(),
            new Json(),
            $cache,
            $modulePath,
            $assetIdFormat,
            'nebula_nft_module_asset_registry_test'
        );
    }

    private function makeModule(string $name, bool $withStylesheet): void
    {
        $dir = $this->root . '/' . $name;
        mkdir($dir, 0o777, true);

        if ($withStylesheet) {
            mkdir($dir . '/view/frontend/web/css', 0o777, true);
            file_put_contents($dir . '/view/frontend/web/css/module.css', '.x{color:var(--color-primary,#000)}');
        }
    }

    private function makeModuleWithBundle(string $name): void
    {
        $dir = $this->root . '/' . $name . '/view/frontend/web/js';
        mkdir($dir, 0o777, true);
        file_put_contents($dir . '/module.js', 'document.addEventListener("alpine:init",()=>{});');
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        foreach ((array) scandir($path) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $child = $path . '/' . $entry;
            is_dir($child) ? $this->removeTree($child) : unlink($child);
        }

        rmdir($path);
    }
}
