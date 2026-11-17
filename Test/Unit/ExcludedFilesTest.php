<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * `excludedFiles` is keyed by module name, and a key that matches no module is ignored without
 * a word: the layout strip then strips that module's layout and the page renders as if it were
 * absent. That is how a module rename took the passkey login button off every NFT storefront. The
 * list names packages this repo does not depend on, so the declaration is the only thing to assert.
 */
class ExcludedFilesTest extends TestCase
{
    /** @return string[] */
    private function excludedModules(): array
    {
        $di = simplexml_load_file(__DIR__ . '/../../etc/di.xml');
        $this->assertNotFalse($di, 'etc/di.xml did not parse.');

        $items = $di->xpath('//type[@name="Nebula\LayoutStrip\Model\StripRules"]'
            . '/arguments/argument[@name="excludedFiles"]/item/@name');
        $this->assertNotEmpty($items, 'excludedFiles is not declared.');

        return array_map('strval', $items);
    }

    public function testExclusionsNameNoRetiredVendorPrefix(): void
    {
        $retired = array_filter($this->excludedModules(), static fn (string $m): bool => str_starts_with($m, 'Siteation_'));

        $this->assertSame([], array_values($retired));
    }

    public function testThePasskeyLoginPageSurvivesTheStrip(): void
    {
        $this->assertContains('Nebula_Passkey', $this->excludedModules());
    }
}
