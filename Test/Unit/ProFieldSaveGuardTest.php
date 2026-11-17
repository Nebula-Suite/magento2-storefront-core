<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Config\Model\Config;
use Nebula\NftCore\Model\Edition;
use Nebula\NftCore\Model\Edition\ProTier;
use Nebula\NftCore\Plugin\Config\ProFieldSaveGuard;
use PHPUnit\Framework\TestCase;

/**
 * A Free install cannot save a Pro setting or a Pro option value, whatever the form posts.
 */
final class ProFieldSaveGuardTest extends TestCase
{
    private const POSTED = [
        'catalog' => [
            'fields' => [
                'grid_promo' => ['value' => '1'],
                'bundle_layout' => ['value' => 'b'],
                'show_card_rating' => ['value' => '1'],
            ],
        ],
    ];

    public function testWithoutProProPathsAndProOptionsAreDropped(): void
    {
        $groups = $this->save(self::POSTED, false);

        self::assertSame(['show_card_rating' => ['value' => '1']], $groups['catalog']['fields']);
    }

    public function testAFreeOptionOfAFreeFieldIsKeptWithoutPro(): void
    {
        $posted = ['catalog' => ['fields' => ['bundle_layout' => ['value' => 'a']]]];

        self::assertSame($posted, $this->save($posted, false));
    }

    public function testWithProEverythingIsSaved(): void
    {
        self::assertSame(self::POSTED, $this->save(self::POSTED, true));
    }

    /**
     * @param array<string, mixed> $groups
     * @param bool $pro
     * @return mixed
     */
    private function save(array $groups, bool $pro): mixed
    {
        $edition = $this->createStub(Edition::class);
        $edition->method('isPro')->willReturn($pro);

        $config = (new \ReflectionClass(Config::class))->newInstanceWithoutConstructor();
        $config->setData(['section' => 'nebula_nft', 'groups' => $groups]);

        (new ProFieldSaveGuard($edition, new ProTier()))->beforeSave($config);

        return $config->getData('groups');
    }
}
