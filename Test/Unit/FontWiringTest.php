<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\NftCore\Model\Font\FontGenerator;
use Nebula\NftCore\Model\Font\FontSettings;
use PHPUnit\Framework\TestCase;

/**
 * The admin fields and the DI wiring the font picker relies on, which unit tests of the classes
 * alone cannot see.
 */
class FontWiringTest extends TestCase
{
    private const ETC = __DIR__ . '/../../etc/';

    public function testEveryFontFieldSavesUnderThePathFontSettingsReads(): void
    {
        $xml = simplexml_load_file(self::ETC . 'adminhtml/system.xml');
        $this->assertNotFalse($xml);

        $paths = [];
        foreach ($xml->xpath('//section[@id="nebula_nft"]/group/field') ?: [] as $field) {
            $group = $field->xpath('..')[0];
            $paths[] = 'nebula_nft/' . $group['id'] . '/' . $field['id'];
        }

        foreach (array_keys(FontSettings::ROLES) as $role) {
            foreach (FontSettings::FIELDS as $name) {
                $this->assertContains(FontSettings::path($role, $name), $paths);
            }
        }
    }

    public function testThemeConfigGetsTheFontGeneratorFromDi(): void
    {
        $xml = simplexml_load_file(self::ETC . 'di.xml');
        $this->assertNotFalse($xml);

        $argument = $xml->xpath(
            '//type[@name="Nebula\NftCore\ViewModel\ThemeConfig"]/arguments/argument[@name="fontGenerator"]'
        );
        $this->assertSame(FontGenerator::class, trim((string) ($argument[0] ?? '')));
    }
}
