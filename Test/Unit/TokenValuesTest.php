<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use InvalidArgumentException;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\NftCore\Model\Token\ColorMath;
use Nebula\NftCore\Model\Token\Definition;
use Nebula\NftCore\Model\Token\RootCss;
use Nebula\NftCore\Model\Token\TokenList;
use Nebula\NftCore\Model\Token\TokenValues;
use Nebula\NftCore\Model\Token\ValueValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TokenValuesTest extends TestCase
{
    public function testNothingConfiguredWritesNothing(): void
    {
        self::assertSame([], $this->values([]));
    }

    public function testTheBrandColoursKeepTheirOnColourAndLightDarkWrapping(): void
    {
        self::assertSame(
            [
                'color-primary' => '#0c640d',
                'color-on-primary' => '#ffffff',
                'color-bg' => 'light-dark(#f7f7f0, #0b0f19)',
            ],
            $this->values([
                'nebula_nft/appearance/primary_color' => '0c640d',
                'nebula_nft/appearance/background_color' => '#0b0f19',
            ])
        );
    }

    /**
     * Text is the other way round from a background: a light text colour is the dark mode value.
     */
    public function testALightTextColourGoesToDarkMode(): void
    {
        self::assertSame(
            ['color-fg' => 'light-dark(#111827, #eeeeee)'],
            $this->values(['nebula_nft/tokens/color_fg' => '#eeeeee'])
        );
        self::assertSame(
            ['color-fg' => 'light-dark(#222222, #f3f4f6)'],
            $this->values(['nebula_nft/tokens/color_fg' => '#222222'])
        );
    }

    public function testTheOtherModeComesFromTheBaseLightDarkPair(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            fn (string $path) => [
                'nebula_nft/appearance/background_color' => '#f0f1e5',
                'nebula_nft/tokens/color_fg' => '#eeeeee',
            ][$path] ?? null
        );

        self::assertSame(
            ['color-bg' => 'light-dark(#f0f1e5, #1b1418)', 'color-fg' => 'light-dark(#2a2a2a, #eeeeee)'],
            (new TokenValues($scopeConfig, new TokenList()))->values([
                'color-bg' => 'light-dark(#fcfaf7, #1b1418)',
                'color-fg' => 'light-dark(#2a2a2a, #f5f5f5)',
            ])
        );
    }

    /**
     * @param string $value
     * @param array{light: string, dark: string}|null $expected
     */
    #[DataProvider('lightDarkPartsProvider')]
    public function testLightDarkPartsSplitsOnlyAWellFormedPair(string $value, ?array $expected): void
    {
        self::assertSame($expected, ColorMath::lightDarkParts($value));
    }

    /**
     * @return array<string, array{string, array{light: string, dark: string}|null}>
     */
    public static function lightDarkPartsProvider(): array
    {
        return [
            'hex pair' => ['light-dark(#fff, #000)', ['light' => '#fff', 'dark' => '#000']],
            'nested functions' => [
                'light-dark(rgb(1, 2, 3), oklch(20% 0.1 250))',
                ['light' => 'rgb(1, 2, 3)', 'dark' => 'oklch(20% 0.1 250)'],
            ],
            'single colour' => ['#f5f4ef', null],
            'empty' => ['', null],
            'three arguments' => ['light-dark(#fff, #000, #111)', null],
            'one argument' => ['light-dark(#fff)', null],
            'unbalanced' => ['light-dark(rgb(1, 2, #000)', null],
            'trailing text' => ['light-dark(#fff, #000) x', null],
        ];
    }

    public function testLengthsAndShadowsAreWrittenAsGiven(): void
    {
        self::assertSame(
            ['radius-control' => '6px', 'shadow-card' => '0 1px 3px rgb(0 0 0 / 0.2)'],
            $this->values([
                'nebula_nft/tokens/radius_control' => ' 6px ',
                'nebula_nft/tokens/shadow_card' => '0 1px 3px rgb(0 0 0 / 0.2)',
            ])
        );
    }

    public function testAnInvalidValueIsSkippedSoTheThemeDefaultStays(): void
    {
        self::assertSame([], $this->values([
            'nebula_nft/tokens/radius_control' => 'round',
            'nebula_nft/tokens/shadow_card' => 'red',
            'nebula_nft/appearance/primary_color' => 'not a colour!',
        ]));
    }

    public function testAnAliasPointsAtTheCanonicalName(): void
    {
        $list = new TokenList(['color-ink' => [
            'label' => 'Ink',
            'type' => Definition::TYPE_COLOR,
            'configPath' => 'nebula_nft/tokens/color_ink',
            'aliases' => ['color-text'],
        ]]);

        self::assertSame(
            ['color-ink' => '#123456', 'color-text' => 'var(--color-ink)'],
            $this->values(['nebula_nft/tokens/color_ink' => '#123456'], $list)
        );
    }

    public function testAnExtraTokenWithTheSameNameReplacesTheFreeOne(): void
    {
        $list = new TokenList(['color-primary' => ['label' => 'Brand', 'type' => Definition::TYPE_COLOR]]);

        $primary = $list->get('color-primary');
        self::assertNotNull($primary);
        self::assertSame('Brand', $primary->label);
        self::assertSame('', $primary->configPath);
    }

    public function testTokensAreSortedBySortOrder(): void
    {
        $names = array_keys((new TokenList(['color-first' => ['type' => 'color', 'sortOrder' => 1]]))->all());

        self::assertSame('color-first', $names[0]);
        self::assertSame('color-primary', $names[1]);
    }

    public function testABadTokenNameIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new TokenList(['--Bad Name' => ['type' => 'color']]))->all();
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function lengthCases(): array
    {
        return [
            'pixels' => ['6px', Definition::TYPE_LENGTH, '6px'],
            'rem fraction' => ['.5rem', Definition::TYPE_LENGTH, '.5rem'],
            'zero' => ['0', Definition::TYPE_LENGTH, '0'],
            'no unit' => ['6', Definition::TYPE_LENGTH, ''],
            'expression' => ['calc(1px + 2px)', Definition::TYPE_LENGTH, ''],
            'shadow none' => ['none', Definition::TYPE_SHADOW, 'none'],
            'shadow word' => ['big', Definition::TYPE_SHADOW, ''],
            'shadow braces' => ['0 0 1px red}body{', Definition::TYPE_SHADOW, ''],
            'bare hex colour' => ['abc', Definition::TYPE_COLOR, '#abc'],
        ];
    }

    #[DataProvider('lengthCases')]
    public function testValuesAreCheckedPerType(string $raw, string $type, string $expected): void
    {
        self::assertSame($expected, ValueValidator::validate(new Definition('x-y', 'X', $type), $raw));
    }

    public function testRootCssUsesPropsBuilderAndEscapesAngleBrackets(): void
    {
        $css = (new RootCss())->build(['color-primary' => '#0a0', 'x' => 'a</style>']);

        self::assertStringStartsWith(":root {\n\t--color-primary: #0a0;", $css);
        self::assertStringNotContainsString('<', $css);
        self::assertSame('', (new RootCss())->build([]));
    }

    /**
     * @param array<string, string> $config
     * @return array<string, string>
     */
    private function values(array $config, ?TokenList $list = null): array
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            fn (string $path) => $config[$path] ?? null
        );

        return (new TokenValues($scopeConfig, $list ?? new TokenList()))->values();
    }
}
