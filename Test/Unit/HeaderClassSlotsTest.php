<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\NftCore\Model\Skin\Registry as SkinRegistry;
use Nebula\NftCore\Model\Variant\Registry as VariantRegistry;
use Nebula\NftCore\ViewModel\ThemeConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The `clean`, `compact` and `stacked` headers take every restylable class from their manifest's
 * `classes` slots, so a merchant restyles one by overriding the manifest rather than the template.
 * A slot the template reads and the manifest lacks renders an element with no class at all.
 */
class HeaderClassSlotsTest extends TestCase
{
    private const FREE_DIR = __DIR__ . '/../../../magento2-theme-frontend-nft/Magento_Theme/templates/variants/header';
    private const PRO_DIR = __DIR__ . '/../../../magento2-nft-pro/view/frontend/templates/variants/header';

    /** @var list<string> */
    private const COMMON_SLOTS = ['header', 'band', 'logo', 'nav', 'actions'];

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function slotProvider(): array
    {
        return [
            'clean' => ['clean', []],
            'compact' => ['compact', ['brand', 'search']],
            'stacked' => ['stacked', ['search', 'utility']],
        ];
    }

    /**
     * @param string $key
     * @param list<string> $extra
     */
    #[DataProvider('slotProvider')]
    public function testEverySlotTheTemplateReadsIsInTheManifest(string $key, array $extra): void
    {
        $manifest = $this->manifest($key);
        $template = (string) file_get_contents($this->dir($key) . "/{$key}.phtml");

        preg_match_all("/\\\$cls\('([a-z]+)'/", $template, $read);
        $read = array_values(array_unique($read[1]));
        sort($read);
        $expected = [...self::COMMON_SLOTS, ...$extra];
        sort($expected);

        $this->assertSame($expected, $read);
        foreach ($expected as $slot) {
            $this->assertNotSame('', trim((string) ($manifest['classes'][$slot] ?? '')), "{$key}: slot {$slot}");
        }
    }

    /**
     * @param string $key
     * @param list<string> $extra
     */
    #[DataProvider('slotProvider')]
    public function testTheManifestNamesNoOutsideSource(string $key, array $extra): void
    {
        $manifest = $this->manifest($key);

        $this->assertArrayNotHasKey('source', $manifest);
        $this->assertArrayNotHasKey('adaptation', $manifest);
    }

    public function testHeaderClassesAreTheResolvedManifestsStringSlots(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path): ?string => $path === 'nebula_nft/components/header_variant' ? 'clean' : null
        );
        $variants = $this->createStub(VariantRegistry::class);
        $variants->method('keys')->willReturn(['classic', 'clean']);
        $variants->method('get')->willReturnCallback(
            static fn (string $type, string $key): array => $key === 'clean'
                ? ['key' => 'clean', 'classes' => ['band' => 'flex', 'nav' => ['not', 'a', 'string']]]
                : ['key' => $key]
        );
        $themeConfig = new ThemeConfig(
            $scopeConfig,
            $variants,
            $this->createStub(SkinRegistry::class)
        );

        $this->assertSame(['band' => 'flex'], $themeConfig->headerClasses());
    }

    private function dir(string $key): string
    {
        return $key === 'compact' ? self::FREE_DIR : self::PRO_DIR;
    }

    /**
     * @param string $key
     * @return array<string, mixed>
     */
    private function manifest(string $key): array
    {
        $manifest = json_decode((string) file_get_contents($this->dir($key) . "/{$key}.json"), true);
        $this->assertIsArray($manifest);

        return $manifest;
    }
}
