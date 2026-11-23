<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Config\Block\System\Config\Form\Fieldset;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Fieldset as FieldsetElement;
use Magento\Framework\Data\Form\Element\Text;
use Magento\Framework\Escaper;
use Nebula\NftCore\Model\Edition;
use Nebula\NftCore\Model\Edition\ProTier;
use Nebula\NftCore\Plugin\Config\ProGroupLock;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

/**
 * A group that is Pro as a whole renders locked in Free admin and untouched with Pro installed.
 */
#[AllowMockObjectsWithoutExpectations]
final class ProGroupLockTest extends TestCase
{
    /** @var \ArrayObject<string, Text> */
    private \ArrayObject $children;

    private const GROUP = ['path' => 'nebula_checkout', 'id' => 'marketing'];

    private const STYLE = ['path' => 'nebula_checkout/marketing', 'id' => 'style'];

    private const PRO_FIELD = ['path' => 'nebula_checkout/marketing', 'id' => 'banner_cms_block'];

    private const OTHER_FIELD = ['path' => 'nebula_checkout/marketing', 'id' => 'show_trust_badges'];

    public function testTheProFieldsAreDroppedAndTheGroupIsBadgedAndLockedWithoutPro(): void
    {
        $element = $this->render(self::GROUP, [self::STYLE, self::PRO_FIELD], false);

        self::assertSame(['style'], $this->fieldIds($element));
        self::assertSame('Marketing <span class="nebula-pro-badge">Pro</span>', $element->getLegend());
        self::assertSame('nebula-config-group-pro-locked', $element->getData('group')['fieldset_css']);
    }

    public function testAFreeFieldOfAnotherModuleKeepsTheGroupEditable(): void
    {
        $element = $this->render(self::GROUP, [self::STYLE, self::PRO_FIELD, self::OTHER_FIELD], false);

        self::assertSame(['style', 'show_trust_badges'], $this->fieldIds($element));
        self::assertSame('Marketing', $element->getLegend());
        self::assertArrayNotHasKey('fieldset_css', $element->getData('group'));
    }

    public function testTheGroupIsUntouchedWithPro(): void
    {
        $element = $this->render(self::GROUP, [self::STYLE, self::PRO_FIELD], true);

        self::assertSame(['style', 'banner_cms_block'], $this->fieldIds($element));
        self::assertSame('Marketing', $element->getLegend());
    }

    public function testAnotherGroupIsUntouchedWithoutPro(): void
    {
        $element = $this->render(['path' => 'nebula_checkout', 'id' => 'success'], [self::PRO_FIELD], false);

        self::assertSame(['banner_cms_block'], $this->fieldIds($element));
        self::assertSame('Marketing', $element->getLegend());
    }

    /**
     * @param AbstractElement $element
     * @return list<string>
     */
    private function fieldIds(AbstractElement $element): array
    {
        $ids = [];
        foreach ($this->children as $child) {
            $ids[] = $child->getData('field_config')['id'];
        }

        return $ids;
    }

    /**
     * @param array<string, string> $group
     * @param list<array<string, string>> $fields
     * @param bool $pro
     * @return AbstractElement
     */
    private function render(array $group, array $fields, bool $pro): AbstractElement
    {
        $edition = $this->createStub(Edition::class);
        $edition->method('isPro')->willReturn($pro);
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);

        /** @var \ArrayObject<string, Text> $children */
        $children = new \ArrayObject();
        foreach ($fields as $field) {
            $child = (new \ReflectionClass(Text::class))->newInstanceWithoutConstructor();
            $child->setData(['field_config' => $field]);
            $child->setId($field['id']);
            $children[$field['id']] = $child;
        }

        $element = $this->createPartialMock(FieldsetElement::class, ['getElements', 'removeField']);
        $element->setData(['group' => $group, 'legend' => 'Marketing']);
        $element->method('getElements')->willReturnCallback(static fn () => new \ArrayIterator($children->getArrayCopy()));
        $element->method('removeField')->willReturnCallback(static function (string $id) use ($children, $element) {
            unset($children[$id]);

            return $element;
        });
        $this->children = $children;

        [$result] = (new ProGroupLock($edition, new ProTier(), $escaper))
            ->beforeRender($this->createStub(Fieldset::class), $element);

        return $result;
    }
}
