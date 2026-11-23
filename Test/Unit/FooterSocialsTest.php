<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\NftCore\ViewModel\FooterSocials;
use Nebula\NftCore\ViewModel\OptionalViewModel;
use PHPUnit\Framework\TestCase;

/**
 * Every footer variant's social row shows exactly the networks filled in under StoreInfo, and
 * nothing without the module.
 */
class FooterSocialsTest extends TestCase
{
    public function testAbsentModuleYieldsNoItems(): void
    {
        self::assertSame([], $this->socials(null)->items());
    }

    public function testConfiguredNetworksAreKeptInOrder(): void
    {
        $socials = $this->socials(new class {
            /**
             * @return list<array<string, string>|string>
             */
            public function getList(): array
            {
                return [
                    ['type' => 'instagram', 'link' => 'https://instagram.com/shop/', 'title' => 'Instagram'],
                    ['type' => 'facebook', 'link' => '  ', 'title' => 'Facebook'],
                    'stray',
                    ['type' => 'Blue sky"', 'link' => 'https://bsky.app/profile/shop/', 'title' => ''],
                ];
            }
        });

        self::assertSame([
            ['type' => 'instagram', 'label' => 'Instagram', 'url' => 'https://instagram.com/shop/'],
            ['type' => 'bluesky', 'label' => 'Bluesky', 'url' => 'https://bsky.app/profile/shop/'],
        ], $socials->items());
    }

    /**
     * @param object|null $storeSocials Stand-in for the StoreInfo socials view model
     * @return FooterSocials
     */
    private function socials(?object $storeSocials): FooterSocials
    {
        $optional = $this->createStub(OptionalViewModel::class);
        $optional->method('get')->willReturn($storeSocials);

        return new FooterSocials($optional);
    }
}
