<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Config\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\NftCore\Plugin\Config\UntouchedColorGuard;
use PHPUnit\Framework\TestCase;

/**
 * Saving the Appearance form must not turn an untouched colour field into a config row.
 */
final class UntouchedColorGuardTest extends TestCase
{
    public function testAnInheritedValueIsNotSaved(): void
    {
        $fields = $this->save(['background_color' => ['value' => 'F0F1E5']], '#f0f1e5');

        self::assertSame([], $fields);
    }

    public function testABlankFieldWithoutAValueIsNotSaved(): void
    {
        self::assertSame([], $this->save(['surface_color' => ['value' => '']], null));
    }

    public function testAChangedColourIsSaved(): void
    {
        $posted = ['background_color' => ['value' => '112233']];

        self::assertSame($posted, $this->save($posted, 'F0F1E5'));
    }

    public function testOtherAppearanceFieldsAreKept(): void
    {
        $posted = ['dark_mode_default' => ['value' => 'auto']];

        self::assertSame($posted, $this->save($posted, 'auto'));
    }

    public function testAnInheritFlagIsKept(): void
    {
        $posted = ['background_color' => ['inherit' => '1']];

        self::assertSame($posted, $this->save($posted, 'F0F1E5'));
    }

    public function testTheScopeComesFromTheRequestAtWebsiteLevel(): void
    {
        $posted = ['background_color' => ['value' => 'F0F1E5']];

        self::assertSame([], $this->save($posted, null, ['website' => '2'], ['websites', '2', 'F0F1E5']));
    }

    public function testADefaultTypedOverAWebsiteRowIsSaved(): void
    {
        $posted = ['background_color' => ['value' => 'F0F1E5']];
        $resolved = ['websites', '2', 'AABBCC'];

        self::assertSame($posted, $this->save($posted, null, ['website' => '2'], $resolved));
    }

    public function testTheStoreWinsOverTheWebsiteAtStoreLevel(): void
    {
        $posted = ['background_color' => ['value' => 'AABBCC']];
        $request = ['website' => '2', 'store' => '5'];

        self::assertSame([], $this->save($posted, null, $request, ['stores', '5', 'aabbcc']));
        self::assertSame($posted, $this->save($posted, null, $request, ['stores', '5', 'F0F1E5']));
    }

    /**
     * Resolves values per scope: only the expected scope and id return the value, others return the default.
     *
     * @param array<string, mixed> $fields
     * @param string|null $current Value resolved at the default scope
     * @param array<string, string> $request Website and store params as the admin controller passes them
     * @param array{0: string, 1: string, 2: string}|null $scoped Scope, id and value resolved there
     * @return mixed
     */
    private function save(array $fields, ?string $current, array $request = [], ?array $scoped = null): mixed
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn ($path, $scope = 'default', $id = null) => $scoped !== null
                && $scope === $scoped[0] && (string) $id === $scoped[1] ? $scoped[2] : $current
        );

        $config = (new \ReflectionClass(Config::class))->newInstanceWithoutConstructor();
        $config->setData($request + [
            'section' => 'nebula_nft',
            'groups' => ['appearance' => ['fields' => $fields]],
        ]);

        (new UntouchedColorGuard($scopeConfig))->beforeSave($config);

        return $config->getData('groups')['appearance']['fields'];
    }
}
