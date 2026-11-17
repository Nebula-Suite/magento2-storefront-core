<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model;

/**
 * Option B: compile a JSON page definition into Magento layout XML.
 *
 * A definition is a small JSON tree of blocks grouped into containers. The
 * output is standard Magento layout (page_configuration), so it merges with the
 * framework and third party layout, and the layout cache covers it at runtime.
 * This keeps NFT owned page composition authorable in JSON without a parallel
 * rendering engine.
 *
 * Definition shape:
 *   {
 *     "handle": "catalog_product_view",
 *     "layout": "1column",
 *     "blocks": [
 *       {
 *         "name": "product.info",
 *         "class": "Magento\\Catalog\\Block\\Product\\View",
 *         "template": "Magento_Catalog::product/view.phtml",
 *         "container": "content",
 *         "arguments": {
 *           "swatch_data": { "type": "object", "value": "Nebula\\NftCore\\ViewModel\\SwatchData" }
 *         },
 *         "children": [
 *           { "name": "product.media", "as": "media", "class": "...", "template": "..." }
 *         ]
 *       }
 *     ]
 *   }
 *
 * Block types: "template" (a Template block, optional template/class), "cms_block"
 * (a static block by block_id), "container" (a plain container). A block may carry
 * `as`, `before`, `after`, `ifconfig`, an `arguments` map and nested `children`. A container
 * takes `as`, `label`, `htmlTag`, `htmlClass`, `before`, `after` and `children`.
 *
 * Argument types: object, string, boolean, number, array (of scalar items).
 */
class LayoutComposer
{
    private const TEMPLATE_CLASS = 'Magento\\Framework\\View\\Element\\Template';
    private const CMS_BLOCK_CLASS = 'Magento\\Cms\\Block\\Block';

    /**
     * @param array<string, mixed> $definition
     */
    public function compile(array $definition): string
    {
        $blocks = $definition['blocks'] ?? [];

        $dom = new \DOMDocument('1.0');
        $dom->formatOutput = true;
        $dom->appendChild($dom->createComment(
            ' Generated from an nft-layout JSON definition by nebula:nft-layout:generate. Do not edit by hand. '
        ));

        $page = $dom->createElement('page');
        $page->setAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        if (!empty($definition['layout'])) {
            $page->setAttribute('layout', (string) $definition['layout']);
        }
        $page->setAttribute(
            'xsi:noNamespaceSchemaLocation',
            'urn:magento:framework:View/Layout/etc/page_configuration.xsd'
        );
        $dom->appendChild($page);
        $body = $dom->createElement('body');
        $page->appendChild($body);

        // Group top level blocks by their target container, preserving order.
        $byContainer = [];
        foreach ($blocks as $block) {
            $container = $block['container'] ?? 'content';
            $byContainer[$container][] = $block;
        }

        foreach ($byContainer as $container => $containerBlocks) {
            $ref = $dom->createElement('referenceContainer');
            $ref->setAttribute('name', $container);
            $body->appendChild($ref);
            foreach ($containerBlocks as $block) {
                $ref->appendChild($this->buildBlock($dom, $block));
            }
        }

        return (string) $dom->saveXML();
    }

    /**
     * @param array<string, mixed> $block
     */
    private function buildBlock(\DOMDocument $dom, array $block): \DOMElement
    {
        $type = $block['type'] ?? 'template';
        $name = (string) ($block['name'] ?? '');

        if ($type === 'container') {
            $el = $dom->createElement('container');
            $el->setAttribute('name', $name);
            // A container nested in a block is rendered by that block's template through its alias,
            // and the label is what lists it as a place for a widget in the admin.
            foreach (['as', 'label', 'htmlTag', 'htmlClass'] as $attribute) {
                if (!empty($block[$attribute])) {
                    $el->setAttribute($attribute, (string) $block[$attribute]);
                }
            }
            $this->applyPosition($el, $block);
            $this->appendChildren($dom, $el, $block);
            return $el;
        }

        $el = $dom->createElement('block');
        $el->setAttribute('name', $name);

        if ($type === 'cms_block') {
            $el->setAttribute('class', self::CMS_BLOCK_CLASS);
            $this->applyCommon($el, $block);
            $args = $dom->createElement('arguments');
            $args->appendChild($this->buildArgument($dom, 'block_id', [
                'type' => 'string',
                'value' => (string) ($block['block_id'] ?? ''),
            ]));
            $el->appendChild($args);
            $this->appendChildren($dom, $el, $block);
            return $el;
        }

        // default: template block (optional class and template)
        $el->setAttribute('class', $block['class'] ?? self::TEMPLATE_CLASS);
        if (!empty($block['template'])) {
            $el->setAttribute('template', (string) $block['template']);
        }
        $this->applyCommon($el, $block);
        $this->appendArguments($dom, $el, $block);
        $this->appendChildren($dom, $el, $block);
        return $el;
    }

    /**
     * @param array<string, mixed> $block
     */
    private function applyCommon(\DOMElement $el, array $block): void
    {
        if (!empty($block['as'])) {
            $el->setAttribute('as', (string) $block['as']);
        }
        // Blocks only. Magento's page_configuration schema has no ifconfig on a
        // container, and a block that re-adds a stock one has to carry the same
        // switch the stock declaration did or the setting stops meaning anything.
        if (!empty($block['ifconfig'])) {
            $el->setAttribute('ifconfig', (string) $block['ifconfig']);
        }
        $this->applyPosition($el, $block);
    }

    /**
     * @param array<string, mixed> $block
     */
    private function applyPosition(\DOMElement $el, array $block): void
    {
        if (!empty($block['before'])) {
            $el->setAttribute('before', (string) $block['before']);
        }
        if (!empty($block['after'])) {
            $el->setAttribute('after', (string) $block['after']);
        }
    }

    /**
     * @param array<string, mixed> $block
     */
    private function appendChildren(\DOMDocument $dom, \DOMElement $parent, array $block): void
    {
        foreach ($block['children'] ?? [] as $child) {
            $parent->appendChild($this->buildBlock($dom, $child));
        }
    }

    /**
     * @param array<string, mixed> $block
     */
    private function appendArguments(\DOMDocument $dom, \DOMElement $el, array $block): void
    {
        $arguments = $block['arguments'] ?? [];
        if (!$arguments) {
            return;
        }
        $args = $dom->createElement('arguments');
        foreach ($arguments as $name => $spec) {
            $args->appendChild($this->buildArgument($dom, (string) $name, $spec));
        }
        $el->appendChild($args);
    }

    /**
     * @param array<string,mixed>|string|bool|int|float $spec
     */
    private function buildArgument(\DOMDocument $dom, string $name, $spec): \DOMElement
    {
        // Shorthand: a scalar value is treated as a string argument.
        if (!is_array($spec)) {
            $spec = ['type' => 'string', 'value' => $spec];
        }
        $argType = (string) ($spec['type'] ?? 'string');
        $value = $spec['value'] ?? '';

        $arg = $dom->createElement('argument');
        $arg->setAttribute('name', $name);
        $arg->setAttribute('xsi:type', $argType);

        if ($argType === 'array') {
            foreach ((array) $value as $itemName => $itemValue) {
                $item = $dom->createElement('item', $this->scalar($itemValue));
                $item->setAttribute('name', (string) $itemName);
                $item->setAttribute('xsi:type', 'string');
                $arg->appendChild($item);
            }
            return $arg;
        }

        $arg->nodeValue = $this->scalar($value);
        return $arg;
    }

    private function scalar(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        return (string) $value;
    }
}
