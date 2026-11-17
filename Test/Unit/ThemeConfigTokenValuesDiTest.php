<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * ThemeConfig must receive TokenValues from the object manager in every area.
 *
 * The constructor argument is nullable with a null default, so the object manager passes null unless
 * di.xml names the argument, and ThemeConfig then builds its own TokenValues. Plugins on TokenValues
 * and a `tokens` argument on TokenList never apply to that private instance.
 */
class ThemeConfigTokenValuesDiTest extends TestCase
{
    public function testGlobalDiInjectsTokenValuesIntoThemeConfig(): void
    {
        $nodes = $this->tokenValuesArguments('/etc/di.xml');
        $this->assertCount(1, $nodes, 'ThemeConfig falls back to a non DI TokenValues without this argument.');
        $this->assertSame('Nebula\NftCore\Model\Token\TokenValues', trim((string) $nodes[0]));
    }

    public function testFrontendDiDoesNotDeclareThemeConfig(): void
    {
        $this->assertCount(0, $this->tokenValuesArguments('/etc/frontend/di.xml'));
    }

    /**
     * @param string $file di.xml path relative to the module root
     * @return array<int, \SimpleXMLElement>
     */
    private function tokenValuesArguments(string $file): array
    {
        $xml = simplexml_load_file(dirname(__DIR__, 2) . $file);
        $this->assertNotFalse($xml);

        $nodes = $xml->xpath('//type[@name="Nebula\NftCore\ViewModel\ThemeConfig"]/arguments/argument[@name="tokenValues"]');
        $this->assertIsArray($nodes);

        return $nodes;
    }
}
