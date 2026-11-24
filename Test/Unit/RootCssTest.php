<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\NftCore\Model\Token\RootCss;
use PHPUnit\Framework\TestCase;

/**
 * Props Builder strips a trailing `-default` from a name, so a skin token `--x-default` must not
 * reach the storefront `:root` as `--x`.
 */
class RootCssTest extends TestCase
{
    public function testATrailingDefaultSurvives(): void
    {
        $this->assertSame(
            ":root {\n\t--border-default: #ccc;\n\t--border: #000;\n}",
            (new RootCss())->build(['border-default' => '#ccc', 'border' => '#000'])
        );
    }

    public function testADefaultInsideANameIsLeftAlone(): void
    {
        $this->assertSame(
            ":root {\n\t--default-gap: 1rem;\n\t--gap-default-wide: 2rem;\n\t--a-default-b-default: 3rem;\n}",
            (new RootCss())->build([
                'default-gap' => '1rem',
                'gap-default-wide' => '2rem',
                'a-default-b-default' => '3rem',
            ])
        );
    }
}
