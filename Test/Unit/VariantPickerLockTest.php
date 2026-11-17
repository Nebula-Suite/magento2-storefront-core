<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Backend\Block\Template\Context;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Escaper;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use Nebula\NftCore\Block\Adminhtml\System\Config\VariantPicker;
use Nebula\NftCore\Model\Edition;
use Nebula\NftCore\Model\Variant\Registry;
use PHPUnit\Framework\TestCase;

/**
 * Pro variants show as locked pills and unpickable options in Free admin, and as plain choices with Pro.
 */
final class VariantPickerLockTest extends TestCase
{
    private const SELECT = '<select id="hdr"><option value="">Skin default</option>'
        . '<option value="classic">Classic</option><option value="centered">Centered</option></select>';

    protected function setUp(): void
    {
        // Backend\Block\Template pulls its helpers from the ObjectManager; none of them are used here.
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturn(new \stdClass());
        ObjectManager::setInstance($objectManager);
    }

    protected function tearDown(): void
    {
        ObjectManager::setInstance($this->createStub(ObjectManagerInterface::class));
    }

    public function testWithoutProProVariantsAreDisabledAndBadged(): void
    {
        $html = $this->render(false);

        self::assertStringContainsString('<option disabled value="centered"', $html);
        self::assertStringContainsString('<option value="classic"', $html);
        self::assertStringContainsString(
            'data-value="centered" disabled>Centered <span class="nebula-pro-badge">Pro</span></button>',
            $html
        );
        self::assertStringContainsString('data-value="classic">Classic</button>', $html);
    }

    public function testWithoutProAProVariantMissingFromTheRegistryStillShowsLocked(): void
    {
        $html = $this->render(false);

        self::assertStringContainsString('data-value="stacked" disabled>Stacked <span class="nebula-pro-badge">', $html);
    }

    public function testWithProNothingIsLocked(): void
    {
        $html = $this->render(true);

        self::assertStringNotContainsString('disabled', $html);
        self::assertStringNotContainsString('nebula-pro-badge', $html);
        self::assertStringNotContainsString('data-value="stacked"', $html);
    }

    /**
     * @param bool $pro
     * @return string
     */
    private function render(bool $pro): string
    {
        $escaper = $this->createStub(Escaper::class);
        $escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES);
        $escaper->method('escapeHtml')->willReturnCallback($escape);
        $escaper->method('escapeHtmlAttr')->willReturnCallback($escape);
        $context = $this->createStub(Context::class);
        $context->method('getEscaper')->willReturn($escaper);

        $registry = $this->createStub(Registry::class);
        $registry->method('all')->willReturn([
            ['key' => 'classic', 'label' => 'Classic'],
            ['key' => 'centered', 'label' => 'Centered'],
        ]);
        $edition = $this->createStub(Edition::class);
        $edition->method('isPro')->willReturn($pro);
        $secure = $this->createStub(SecureHtmlRenderer::class);
        $secure->method('renderTag')->willReturn('');

        $element = $this->createStub(AbstractElement::class);
        $element->method('getElementHtml')->willReturn(self::SELECT);
        $element->method('getHtmlId')->willReturn('hdr');

        $picker = new class ($context, $registry, $secure, $edition, 'header') extends VariantPicker {
            /**
             * @param AbstractElement $element
             * @return string
             */
            public function html(AbstractElement $element): string
            {
                return $this->_getElementHtml($element);
            }
        };

        return $picker->html($element);
    }
}
