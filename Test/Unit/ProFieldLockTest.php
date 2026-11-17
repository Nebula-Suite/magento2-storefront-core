<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Text;
use Magento\Framework\Escaper;
use Nebula\NftCore\Model\Edition;
use Nebula\NftCore\Model\Edition\ProTier;
use Nebula\NftCore\Plugin\Config\ProFieldLock;
use PHPUnit\Framework\TestCase;

/**
 * A Pro config field renders locked in Free admin and untouched with Pro installed.
 */
final class ProFieldLockTest extends TestCase
{
    private const PRO_FIELD = ['path' => 'nebula_nft/catalog', 'id' => 'grid_promo'];

    private const FREE_FIELD = ['path' => 'nebula_nft/catalog', 'id' => 'bundle_layout'];

    public function testAProFieldIsLockedAndBadgedWithoutPro(): void
    {
        $element = $this->render(self::PRO_FIELD, false);

        self::assertTrue($element->getDisabled());
        self::assertFalse($element->getCanUseDefaultValue());
        self::assertFalse($element->getCanUseWebsiteValue());
        self::assertFalse($element->getCanRestoreToDefault());
        self::assertSame('Grid promo <span class="nebula-pro-badge">Pro</span>', $element->getLabel());
    }

    public function testAProFieldIsUntouchedWithPro(): void
    {
        $element = $this->render(self::PRO_FIELD, true);

        self::assertNull($element->getDisabled());
        self::assertSame('Grid promo', $element->getLabel());
    }

    public function testAFreeFieldIsUntouchedWithoutPro(): void
    {
        $element = $this->render(self::FREE_FIELD, false);

        self::assertNull($element->getDisabled());
        self::assertSame('Grid promo', $element->getLabel());
    }

    public function testAConfigPathOverrideDecides(): void
    {
        $element = $this->render(self::FREE_FIELD + ['config_path' => 'nebula_nft/catalog/grid_promo'], false);

        self::assertTrue($element->getDisabled());
    }

    /**
     * @param array<string, string> $field
     * @param bool $pro
     * @return AbstractElement
     */
    private function render(array $field, bool $pro): AbstractElement
    {
        $edition = $this->createStub(Edition::class);
        $edition->method('isPro')->willReturn($pro);
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);

        $element = (new \ReflectionClass(Text::class))->newInstanceWithoutConstructor();
        $element->setData(['field_config' => $field, 'label' => 'Grid promo']);

        [$result] = (new ProFieldLock($edition, new ProTier(), $escaper))
            ->beforeRender($this->createStub(Field::class), $element);

        return $result;
    }
}
