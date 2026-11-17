<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\Model\LayoutComposer;

/**
 * The compiler: a JSON page definition in, Magento layout XML out.
 *
 * It is a pure function over a nested array, and its output is a file Magento reads at runtime — so
 * the assertions here are on the XML itself, through XPath, rather than on the calls that built it.
 * A composer that produced the right nodes with the wrong attribute names would pass any
 * builder-watching test and still render an empty page.
 *
 * Two defaults live here that `LayoutDefinitionValidator` accepts without opinion, and this is where
 * they mean something: an untyped block is a **template** block, and an untyped argument is a
 * **string**. The validator cannot tell those apart from any other allowed value — swapping one for
 * another leaves it silent — so they are only really pinned once the XML shows what each produces.
 *
 * The grouping is the other half. Top-level blocks are collected per container and emitted under one
 * `referenceContainer` each, in the order they were written: a definition listing three blocks for
 * `content` must produce one reference with three children, not three references with one each,
 * because Magento merges the second and third over the first.
 */
class LayoutComposerTest extends TestCase
{
    // ── the page element ───────────────────────────────────────────────────────────────────────

    /** The output is a page_configuration document, or Magento will not load it at all. */
    public function testTheOutputIsAPageConfigurationDocument(): void
    {
        $xml = $this->compile(['handle' => 'h', 'blocks' => []]);

        $page = $this->xpath($xml, '/page')[0];
        $this->assertSame(
            'urn:magento:framework:View/Layout/etc/page_configuration.xsd',
            $page->getAttribute('xsi:noNamespaceSchemaLocation')
        );
        $this->assertSame('http://www.w3.org/2001/XMLSchema-instance', $page->getAttribute('xmlns:xsi'));
    }

    /** It says it is generated, because the alternative is someone editing it by hand. */
    public function testTheFileSaysItIsGeneratedAndWhatGeneratedIt(): void
    {
        $xml = $this->compile(['handle' => 'h', 'blocks' => []]);

        $this->assertStringContainsString('Do not edit by hand', $xml);
        $this->assertStringContainsString('nebula:nft-layout:generate', $xml);
    }

    /** A layout is set when the definition asks for one, and left off when it does not. */
    #[DataProvider('pageLayoutProvider')]
    public function testThePageLayoutIsSetOnlyWhenItWasChosen(mixed $layout, ?string $expected): void
    {
        $definition = ['handle' => 'h', 'blocks' => []];
        if ($layout !== null) {
            $definition['layout'] = $layout;
        }

        $page = $this->xpath($this->compile($definition), '/page')[0];

        $this->assertSame($expected !== null, $page->hasAttribute('layout'));
        if ($expected !== null) {
            $this->assertSame($expected, $page->getAttribute('layout'));
        }
    }

    /**
     * @return array<string, array{0: mixed, 1: string|null}>
     */
    public static function pageLayoutProvider(): array
    {
        return [
            'a chosen layout' => ['1column', '1column'],
            'absent' => [null, null],
            'empty, which a cleared field writes' => ['', null],
        ];
    }

    /** An empty definition is still a valid document rather than nothing at all. */
    public function testADefinitionWithNoBlocksIsStillADocument(): void
    {
        $xml = $this->compile(['handle' => 'h', 'blocks' => []]);

        $this->assertCount(1, $this->xpath($xml, '/page/body'));
        $this->assertCount(0, $this->xpath($xml, '//referenceContainer'));
    }

    // ── grouping into containers ───────────────────────────────────────────────────────────────

    /**
     * One reference per container, holding every block that named it, in the order they were
     * written. Emitting one reference per block would still be valid XML and would still render —
     * which is exactly why it needs asserting.
     */
    public function testBlocksSharingAContainerAreEmittedUnderOneReference(): void
    {
        $xml = $this->compile(['blocks' => [
            ['name' => 'a', 'container' => 'content'],
            ['name' => 'b', 'container' => 'content'],
            ['name' => 'c', 'container' => 'content'],
        ]]);

        $refs = $this->xpath($xml, '//referenceContainer');
        $this->assertCount(1, $refs);
        $this->assertSame(['a', 'b', 'c'], $this->names($xml, '//referenceContainer/block'));
    }

    /** Containers appear in the order they were first named, so the file reads like it was written. */
    public function testContainersKeepTheOrderTheyWereFirstNamedIn(): void
    {
        $xml = $this->compile(['blocks' => [
            ['name' => 'a', 'container' => 'content.top'],
            ['name' => 'b', 'container' => 'footer'],
            ['name' => 'c', 'container' => 'content.top'],
        ]]);

        $refs = array_map(
            static fn (\DOMElement $e): string => $e->getAttribute('name'),
            $this->xpath($xml, '//referenceContainer')
        );

        $this->assertSame(['content.top', 'footer'], $refs);
        $this->assertSame(['a', 'c'], $this->names($xml, '//referenceContainer[@name="content.top"]/block'));
    }

    /** A block that names no container goes to `content`, which is where a page's body is. */
    public function testABlockWithNoContainerGoesToContent(): void
    {
        $xml = $this->compile(['blocks' => [['name' => 'a']]]);

        $this->assertSame(['a'], $this->names($xml, '//referenceContainer[@name="content"]/block'));
    }

    // ── the three block types ──────────────────────────────────────────────────────────────────

    /**
     * The default. `LayoutDefinitionValidator` accepts an untyped block without comment, so this is
     * the only place that says what one becomes — and it becomes a Template block with the
     * framework's own class.
     */
    public function testAnUntypedBlockIsATemplateBlockWithTheFrameworkClass(): void
    {
        $xml = $this->compile(['blocks' => [['name' => 'a']]]);

        $block = $this->xpath($xml, '//block[@name="a"]')[0];
        $this->assertSame('Magento\\Framework\\View\\Element\\Template', $block->getAttribute('class'));
        $this->assertFalse($block->hasAttribute('template'), 'And no template attribute it was not given.');
    }

    public function testADeclaredClassAndTemplateAreUsed(): void
    {
        $xml = $this->compile(['blocks' => [[
            'name' => 'a',
            'class' => 'Magento\\Catalog\\Block\\Product\\View',
            'template' => 'Magento_Catalog::product/view.phtml',
        ]]]);

        $block = $this->xpath($xml, '//block[@name="a"]')[0];
        $this->assertSame('Magento\\Catalog\\Block\\Product\\View', $block->getAttribute('class'));
        $this->assertSame('Magento_Catalog::product/view.phtml', $block->getAttribute('template'));
    }

    /** A container is a `<container>`, not a block — the element name is the whole difference. */
    public function testAContainerBecomesAContainerElement(): void
    {
        $xml = $this->compile(['blocks' => [[
            'name' => 'a',
            'type' => 'container',
            'htmlTag' => 'section',
            'htmlClass' => 'nft-band',
        ]]]);

        $this->assertCount(0, $this->xpath($xml, '//block[@name="a"]'));
        $container = $this->xpath($xml, '//container[@name="a"]')[0];
        $this->assertSame('section', $container->getAttribute('htmlTag'));
        $this->assertSame('nft-band', $container->getAttribute('htmlClass'));
    }

    /** Its html attributes are optional, and an absent one is not an empty attribute. */
    public function testAContainerWithNoHtmlWrapperEmitsNoWrapperAttributes(): void
    {
        $xml = $this->compile(['blocks' => [['name' => 'a', 'type' => 'container']]]);

        $container = $this->xpath($xml, '//container[@name="a"]')[0];
        $this->assertFalse($container->hasAttribute('htmlTag'));
        $this->assertFalse($container->hasAttribute('htmlClass'));
    }

    /**
     * A CMS block is Magento's own block class plus the id as an argument. Both halves are required:
     * the class without the id renders nothing, and the id without the class is not a CMS block.
     */
    public function testACmsBlockIsMagentosBlockClassCarryingItsId(): void
    {
        $xml = $this->compile(['blocks' => [['name' => 'a', 'type' => 'cms_block', 'block_id' => 'footer-links']]]);

        $block = $this->xpath($xml, '//block[@name="a"]')[0];
        $this->assertSame('Magento\\Cms\\Block\\Block', $block->getAttribute('class'));

        $arg = $this->xpath($xml, '//block[@name="a"]/arguments/argument[@name="block_id"]')[0];
        $this->assertSame('string', $arg->getAttribute('xsi:type'));
        $this->assertSame('footer-links', $arg->nodeValue);
    }

    /** A CMS block ignores any class or template it was given — its class is not the author's. */
    public function testACmsBlockKeepsItsOwnClassWhateverWasWritten(): void
    {
        $xml = $this->compile(['blocks' => [[
            'name' => 'a',
            'type' => 'cms_block',
            'block_id' => 'x',
            'class' => 'Vendor\\Mod\\Block\\Mine',
            'template' => 'Vendor_Mod::x.phtml',
        ]]]);

        $block = $this->xpath($xml, '//block[@name="a"]')[0];
        $this->assertSame('Magento\\Cms\\Block\\Block', $block->getAttribute('class'));
        $this->assertFalse($block->hasAttribute('template'));
    }

    // ── position and naming ────────────────────────────────────────────────────────────────────

    /**
     * `as`, `before` and `after` are emitted only when set. An empty `before` is not "first" — it is
     * an attribute Magento reads as a sibling name that does not exist.
     */
    #[DataProvider('positionProvider')]
    public function testPositionAttributesAreEmittedOnlyWhenTheyHaveAValue(string $attribute): void
    {
        $set = $this->xpath($this->compile(['blocks' => [['name' => 'a', $attribute => 'x']]]), '//block[@name="a"]')[0];
        $unset = $this->xpath($this->compile(['blocks' => [['name' => 'a', $attribute => '']]]), '//block[@name="a"]')[0];

        $this->assertSame('x', $set->getAttribute($attribute));
        $this->assertFalse($unset->hasAttribute($attribute));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function positionProvider(): array
    {
        return [
            'as' => ['as'],
            'before' => ['before'],
            'after' => ['after'],
        ];
    }

    /**
     * `ifconfig` is how a re-added stock block keeps the setting that used to switch it off. It is
     * emitted only when set, because an empty one is a config path Magento reads as always false.
     */
    #[DataProvider('ifconfigProvider')]
    public function testIfconfigIsEmittedOnlyWhenItHasAValue(mixed $value, ?string $expected): void
    {
        $block = ['name' => 'a'];
        if ($value !== '__absent') {
            $block['ifconfig'] = $value;
        }

        $el = $this->xpath($this->compile(['blocks' => [$block]]), '//block[@name="a"]')[0];

        $this->assertSame($expected !== null, $el->hasAttribute('ifconfig'));
        if ($expected !== null) {
            $this->assertSame($expected, $el->getAttribute('ifconfig'));
        }
    }

    /**
     * @return array<string, array{0: mixed, 1: string|null}>
     */
    public static function ifconfigProvider(): array
    {
        return [
            'a config path' => ['catalog/review/active', 'catalog/review/active'],
            'absent' => ['__absent', null],
            'empty' => ['', null],
        ];
    }

    /** A CMS block takes it too, since it is a block like any other. */
    public function testACmsBlockCarriesIfconfig(): void
    {
        $xml = $this->compile(['blocks' => [[
            'name' => 'a',
            'type' => 'cms_block',
            'block_id' => 'x',
            'ifconfig' => 'web/cookie/cookie_restriction_notice',
        ]]]);

        $this->assertSame(
            'web/cookie/cookie_restriction_notice',
            $this->xpath($xml, '//block[@name="a"]')[0]->getAttribute('ifconfig')
        );
    }

    /**
     * A container does not. Magento's page_configuration schema has no such attribute on a
     * container, and an unknown attribute makes the whole layout file fail to validate.
     */
    public function testAContainerDoesNotCarryIfconfig(): void
    {
        $xml = $this->compile(['blocks' => [[
            'name' => 'a',
            'type' => 'container',
            'ifconfig' => 'catalog/review/active',
        ]]]);

        $this->assertFalse($this->xpath($xml, '//container[@name="a"]')[0]->hasAttribute('ifconfig'));
    }

    /**
     * A container nested in a block is rendered through its alias by that block's template, and its
     * label is what the admin lists as a place for a widget. Both are optional.
     */
    public function testAContainerCarriesPositionAliasAndLabel(): void
    {
        $xml = $this->compile(['blocks' => [
            ['name' => 'a', 'type' => 'container', 'before' => '-', 'as' => 'slot', 'label' => 'Slot'],
            ['name' => 'b', 'type' => 'container'],
        ]]);

        $container = $this->xpath($xml, '//container[@name="a"]')[0];
        $this->assertSame('-', $container->getAttribute('before'));
        $this->assertSame('slot', $container->getAttribute('as'));
        $this->assertSame('Slot', $container->getAttribute('label'));
        $bare = $this->xpath($xml, '//container[@name="b"]')[0];
        $this->assertFalse($bare->hasAttribute('as'));
        $this->assertFalse($bare->hasAttribute('label'));
    }

    // ── children ───────────────────────────────────────────────────────────────────────────────

    /** Children nest inside their parent rather than beside it, which is the whole tree. */
    public function testChildrenNestInsideTheirParent(): void
    {
        $xml = $this->compile(['blocks' => [[
            'name' => 'parent',
            'children' => [['name' => 'child', 'children' => [['name' => 'grandchild']]]],
        ]]]);

        $this->assertCount(1, $this->xpath($xml, '//block[@name="parent"]/block[@name="child"]'));
        $this->assertCount(1, $this->xpath($xml, '//block[@name="child"]/block[@name="grandchild"]'));
        $this->assertCount(1, $this->xpath($xml, '//referenceContainer/block'), 'And only the parent is top level.');
    }

    /** Every type carries children, so a container can hold blocks and a CMS block can hold more. */
    /**
     * @param array<string, mixed> $block
     */
    #[DataProvider('childBearingProvider')]
    public function testEveryBlockTypeCarriesItsChildren(array $block, string $parentXpath): void
    {
        $xml = $this->compile(['blocks' => [$block + ['name' => 'parent', 'children' => [['name' => 'child']]]]]);

        $this->assertCount(1, $this->xpath($xml, $parentXpath . '/block[@name="child"]'));
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function childBearingProvider(): array
    {
        return [
            'a template block' => [[], '//block[@name="parent"]'],
            'a container' => [['type' => 'container'], '//container[@name="parent"]'],
            'a cms block' => [['type' => 'cms_block', 'block_id' => 'x'], '//block[@name="parent"]'],
        ];
    }

    // ── arguments ──────────────────────────────────────────────────────────────────────────────

    public function testAnArgumentCarriesItsDeclaredTypeAndValue(): void
    {
        $xml = $this->compile(['blocks' => [[
            'name' => 'a',
            'arguments' => ['view_model' => ['type' => 'object', 'value' => 'Nebula\\NftCore\\ViewModel\\X']],
        ]]]);

        $arg = $this->xpath($xml, '//argument[@name="view_model"]')[0];
        $this->assertSame('object', $arg->getAttribute('xsi:type'));
        $this->assertSame('Nebula\\NftCore\\ViewModel\\X', $arg->nodeValue);
    }

    /**
     * The other default the validator has no opinion about. An argument with a value and no type is
     * a string, which is what almost every hand-written one is.
     */
    public function testAnArgumentWithNoTypeIsAString(): void
    {
        $xml = $this->compile(['blocks' => [['name' => 'a', 'arguments' => ['label' => ['value' => 'Hello']]]]]);

        $arg = $this->xpath($xml, '//argument[@name="label"]')[0];
        $this->assertSame('string', $arg->getAttribute('xsi:type'));
        $this->assertSame('Hello', $arg->nodeValue);
    }

    /** And the scalar shorthand is the same thing written shorter. */
    public function testAScalarArgumentIsAStringArgument(): void
    {
        $xml = $this->compile(['blocks' => [['name' => 'a', 'arguments' => ['label' => 'Hello']]]]);

        $arg = $this->xpath($xml, '//argument[@name="label"]')[0];
        $this->assertSame('string', $arg->getAttribute('xsi:type'));
        $this->assertSame('Hello', $arg->nodeValue);
    }

    /**
     * Booleans are written the way layout XML reads them. PHP casts `false` to an empty string, and
     * an empty `<argument xsi:type="boolean"/>` is read as false — which happens to be right — while
     * `true` casts to `"1"`, which Magento does not read as true at all.
     */
    #[DataProvider('booleanArgumentProvider')]
    public function testABooleanArgumentIsWrittenAsAWord(bool $value, string $expected): void
    {
        $xml = $this->compile(['blocks' => [[
            'name' => 'a',
            'arguments' => ['flag' => ['type' => 'boolean', 'value' => $value]],
        ]]]);

        $this->assertSame($expected, $this->xpath($xml, '//argument[@name="flag"]')[0]->nodeValue);
    }

    /**
     * @return array<string, array{0: bool, 1: string}>
     */
    public static function booleanArgumentProvider(): array
    {
        return [
            'true' => [true, 'true'],
            'false' => [false, 'false'],
        ];
    }

    public function testANumberArgumentKeepsItsType(): void
    {
        $xml = $this->compile(['blocks' => [[
            'name' => 'a',
            'arguments' => ['limit' => ['type' => 'number', 'value' => 12]],
        ]]]);

        $arg = $this->xpath($xml, '//argument[@name="limit"]')[0];
        $this->assertSame('number', $arg->getAttribute('xsi:type'));
        $this->assertSame('12', $arg->nodeValue);
    }

    /** An array argument becomes named items, which is the only shape Magento accepts. */
    public function testAnArrayArgumentBecomesNamedItems(): void
    {
        $xml = $this->compile(['blocks' => [[
            'name' => 'a',
            'arguments' => ['sizes' => ['type' => 'array', 'value' => ['small' => 320, 'large' => 1024]]],
        ]]]);

        $items = $this->xpath($xml, '//argument[@name="sizes"]/item');
        $this->assertSame(['small', 'large'], array_map(
            static fn (\DOMElement $e): string => $e->getAttribute('name'),
            $items
        ));
        $this->assertSame(['320', '1024'], array_map(
            static fn (\DOMElement $e): string => (string) $e->nodeValue,
            $items
        ));
        $this->assertSame(['string', 'string'], array_map(
            static fn (\DOMElement $e): string => $e->getAttribute('xsi:type'),
            $items
        ));
    }

    /** A list-shaped array keeps its numeric keys as item names, because items must be named. */
    public function testAListArgumentIsNamedByItsIndexes(): void
    {
        $xml = $this->compile(['blocks' => [[
            'name' => 'a',
            'arguments' => ['tags' => ['type' => 'array', 'value' => ['new', 'sale']]],
        ]]]);

        $this->assertSame(['0', '1'], array_map(
            static fn (\DOMElement $e): string => $e->getAttribute('name'),
            $this->xpath($xml, '//argument[@name="tags"]/item')
        ));
    }

    /** No arguments means no `<arguments>` element, rather than an empty one Magento walks. */
    #[DataProvider('noArgumentsProvider')]
    public function testABlockWithNoArgumentsEmitsNoArgumentsElement(mixed $arguments): void
    {
        $block = ['name' => 'a'];
        if ($arguments !== '__absent') {
            $block['arguments'] = $arguments;
        }

        $xml = $this->compile(['blocks' => [$block]]);

        $this->assertCount(0, $this->xpath($xml, '//block[@name="a"]/arguments'));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function noArgumentsProvider(): array
    {
        return [
            'absent' => ['__absent'],
            'an empty map' => [[]],
        ];
    }

    // ── the whole thing, once ──────────────────────────────────────────────────────────────────

    /**
     * A realistic definition end to end, because every test above looks at one node and a compiler
     * can get each node right while assembling them wrongly.
     */
    public function testARealisticDefinitionCompilesToTheExpectedTree(): void
    {
        $xml = $this->compile([
            'handle' => 'catalog_product_view',
            'layout' => '1column',
            'blocks' => [
                [
                    'name' => 'nft.product.gallery',
                    'container' => 'content',
                    'class' => 'Magento\\Catalog\\Block\\Product\\View',
                    'template' => 'Magento_Catalog::product/gallery.phtml',
                    'arguments' => ['swatches' => ['type' => 'object', 'value' => 'Nebula\\NftCore\\ViewModel\\SwatchData']],
                    'children' => [
                        ['name' => 'nft.product.gallery.thumbs', 'as' => 'thumbs', 'template' => 'x.phtml'],
                    ],
                ],
                ['name' => 'nft.product.usps', 'container' => 'content', 'type' => 'cms_block', 'block_id' => 'usps'],
                ['name' => 'nft.footer.band', 'container' => 'footer', 'type' => 'container', 'htmlTag' => 'section'],
            ],
        ]);

        $this->assertSame('1column', $this->xpath($xml, '/page')[0]->getAttribute('layout'));
        $this->assertSame(
            ['nft.product.gallery', 'nft.product.usps'],
            $this->names($xml, '//referenceContainer[@name="content"]/block')
        );
        $this->assertSame(
            ['thumbs'],
            array_map(
                static fn (\DOMElement $e): string => $e->getAttribute('as'),
                $this->xpath($xml, '//block[@name="nft.product.gallery"]/block')
            )
        );
        $this->assertCount(1, $this->xpath($xml, '//referenceContainer[@name="footer"]/container[@name="nft.footer.band"]'));
    }

    /** And it parses — a compiler that emits unbalanced XML fails at generate time, not at render. */
    public function testTheOutputIsWellFormedXml(): void
    {
        $xml = $this->compile(['handle' => 'h', 'blocks' => [['name' => 'a', 'children' => [['name' => 'b']]]]]);

        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML($xml));
    }

    // ── Harness ─────────────────────────────────────────────────────────────────────────────────

    /**
     * @param array<string, mixed> $definition
     */
    private function compile(array $definition): string
    {
        return (new LayoutComposer())->compile($definition);
    }

    /**
     * @return list<\DOMElement>
     */
    private function xpath(string $xml, string $query): array
    {
        $dom = new \DOMDocument();
        self::assertTrue($dom->loadXML($xml), 'The composer emitted XML that does not parse.');

        $nodes = (new \DOMXPath($dom))->query($query);
        self::assertNotFalse($nodes, 'Bad XPath: ' . $query);

        $out = [];
        foreach ($nodes as $node) {
            if ($node instanceof \DOMElement) {
                $out[] = $node;
            }
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function names(string $xml, string $query): array
    {
        return array_map(
            static fn (\DOMElement $e): string => $e->getAttribute('name'),
            $this->xpath($xml, $query)
        );
    }
}
