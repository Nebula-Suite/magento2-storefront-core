<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Cache\Type\Collection as CollectionCache;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Serialize\SerializerInterface;
use Nebula\NftCore\Model\Config\Source\Variant as VariantSource;
use Nebula\NftCore\Model\Theme\FallbackDirs;
use Nebula\NftCore\Model\Variant\Registry as VariantRegistry;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The module side of the variant registry: a module names `Module_Name::templates/variants/<type>/<key>.json`
 * in the `variants` DI argument and the manifest joins the theme's variants of that type, with the
 * theme winning per type and key. This is the seam Pro registers its header, menu, footer, gallery
 * and PDP variants through. Runs against real files in a temp tree, so path resolution is exercised.
 */
class VariantModulePoolTest extends TestCase
{
    private const CENTERED = 'Vendor_Pro::templates/variants/header/centered.json';

    private string $root;

    /** @var string[] */
    private array $warnings = [];

    /** @var string[] */
    private array $cacheIds = [];

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/nft-variant-pool-' . bin2hex(random_bytes(4));
        $this->write('theme/Magento_Theme/templates/variants/header/classic.json', ['key' => 'classic', 'label' => 'Classic', 'default' => true, 'order' => 10]);
        $this->write('theme/Magento_Theme/templates/variants/header/compact.json', ['key' => 'compact', 'label' => 'Theme compact', 'order' => 30]);
        $this->write('module/view/frontend/templates/variants/header/centered.json', ['key' => 'centered', 'label' => 'Centered', 'order' => 20]);
        $this->write('module/view/frontend/templates/variants/header/compact.json', ['key' => 'compact', 'label' => 'Module compact', 'order' => 5]);
        $this->write('module/view/frontend/templates/variants/footer/mega.json', ['key' => 'mega', 'label' => 'Mega', 'template' => 'Vendor_Pro::footer/mega.phtml']);
        $this->write('module/view/frontend/templates/variants/header/broken.json', 'not json');
    }

    protected function tearDown(): void
    {
        (new File())->deleteDirectory($this->root);
    }

    public function testWithoutAPoolTheThemeVariantsAreUnchanged(): void
    {
        $registry = $this->registry([]);

        self::assertSame(['classic', 'compact'], $registry->keys('header'));
        self::assertSame('Magento_Theme::variants/header/classic.phtml', $registry->get('header', 'classic')['template']);
        self::assertSame([], $this->warnings);
    }

    public function testAModuleVariantJoinsItsTypeInOrderWithAModuleTemplate(): void
    {
        $registry = $this->registry(['header_centered' => self::CENTERED]);

        self::assertSame(['classic', 'centered', 'compact'], $registry->keys('header'));
        self::assertSame('header', $registry->get('header', 'centered')['type']);
        self::assertSame('Vendor_Pro::variants/header/centered.phtml', $registry->get('header', 'centered')['template']);
        self::assertSame('classic', $registry->default('header'));
    }

    public function testTheDirectoryNamesTheTypeAndAnExplicitTemplateIsKept(): void
    {
        $registry = $this->registry(['footer_mega' => 'Vendor_Pro::templates/variants/footer/mega.json']);

        self::assertSame(['mega'], $registry->keys('footer'));
        self::assertSame('Vendor_Pro::footer/mega.phtml', $registry->get('footer', 'mega')['template']);
    }

    public function testTheThemeWinsAKeyBothDeclare(): void
    {
        $registry = $this->registry(['header_compact' => 'Vendor_Pro::templates/variants/header/compact.json']);

        self::assertSame('Theme compact', $registry->get('header', 'compact')['label']);
        self::assertSame('Magento_Theme::variants/header/compact.phtml', $registry->get('header', 'compact')['template']);
    }

    public function testBadEntriesAreLoggedAndSkipped(): void
    {
        $registry = $this->registry([
            'gone' => 'Vendor_Gone::templates/variants/header/gone.json',
            'nomodule' => 'templates/variants/header/centered.json',
            'missing' => 'Vendor_Pro::templates/variants/header/missing.json',
            'broken' => 'Vendor_Pro::templates/variants/header/broken.json',
        ]);

        self::assertSame(['classic', 'compact'], $registry->keys('header'));
        self::assertCount(4, $this->warnings);
    }

    public function testThePickerOffersAModuleVariant(): void
    {
        $options = (new VariantSource($this->registry(['header_centered' => self::CENTERED]), 'header'))->toOptionArray();

        self::assertSame(['', 'classic', 'centered', 'compact'], array_column($options, 'value'));
    }

    public function testThePoolIsPartOfTheCacheId(): void
    {
        $this->registry([])->keys('header');
        $this->registry(['header_centered' => self::CENTERED])->keys('header');

        self::assertCount(2, array_unique($this->cacheIds));
    }

    /**
     * Build a registry over the temp theme with `Vendor_Pro` registered at the temp module dir.
     *
     * @param array<string,string> $pool name => `Module_Name::path`
     * @return VariantRegistry
     */
    private function registry(array $pool): VariantRegistry
    {
        $dirs = $this->createStub(FallbackDirs::class);
        $dirs->method('dirs')->willReturn([$this->root . '/theme']);
        $dirs->method('fingerprint')->willReturn('chain');

        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPath')->willReturnCallback(
            fn (string $type, string $name): ?string => $type === ComponentRegistrar::MODULE && $name === 'Vendor_Pro'
                ? $this->root . '/module'
                : null,
        );

        $serializer = $this->createStub(SerializerInterface::class);
        $serializer->method('unserialize')->willReturnCallback(static function (string $raw): mixed {
            return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        });
        $serializer->method('serialize')->willReturnCallback(static fn (mixed $v): string => (string) json_encode($v));

        $cache = $this->createStub(CollectionCache::class);
        $cache->method('load')->willReturnCallback(function (string $id): false {
            $this->cacheIds[] = $id;

            return false;
        });

        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('warning')->willReturnCallback(function (string|\Stringable $message): void {
            $this->warnings[] = (string) $message;
        });

        return new VariantRegistry($dirs, new File(), $serializer, $cache, $logger, $registrar, $pool);
    }

    /**
     * Write a manifest (array, JSON encoded) or raw content under the temp root.
     *
     * @param string $path Path relative to the temp root
     * @param array<string,mixed>|string $content
     * @return void
     */
    private function write(string $path, array|string $content): void
    {
        $full = $this->root . '/' . $path;
        if (!is_dir(dirname($full))) {
            mkdir(dirname($full), 0777, true);
        }
        file_put_contents($full, is_string($content) ? $content : json_encode($content));
    }
}
