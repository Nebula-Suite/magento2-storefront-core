<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model;

/**
 * Validates an nft-layout JSON definition before it is compiled.
 *
 * A lightweight, dependency free schema check: it enforces the shape the
 * LayoutComposer expects so a malformed definition fails the generate step with
 * a clear message rather than producing broken layout XML at runtime.
 *
 * Returns a flat list of human readable error strings (empty means valid).
 */
class LayoutDefinitionValidator
{
    private const BLOCK_TYPES = ['template', 'cms_block', 'container'];
    private const ARG_TYPES = ['object', 'string', 'boolean', 'number', 'array'];

    /**
     * @param array<string, mixed> $definition
     * @return string[]
     */
    public function validate(array $definition): array
    {
        $errors = [];

        if (!$this->isNonEmptyString($definition['handle'] ?? null)) {
            $errors[] = 'handle is required and must be a non-empty string.';
        }
        foreach (['module', 'layout'] as $optionalString) {
            if (isset($definition[$optionalString]) && !is_string($definition[$optionalString])) {
                $errors[] = $optionalString . ' must be a string.';
            }
        }

        if (!isset($definition['blocks']) || !is_array($definition['blocks'])) {
            $errors[] = 'blocks is required and must be an array.';
            return $errors;
        }

        foreach ($definition['blocks'] as $i => $block) {
            $this->validateBlock($block, "blocks[$i]", true, $errors);
        }

        return $errors;
    }

    /**
     * @param list<string> $errors
     */
    private function validateBlock(mixed $block, string $path, bool $topLevel, array &$errors): void
    {
        if (!is_array($block)) {
            $errors[] = "$path must be an object.";
            return;
        }

        if (!$this->isNonEmptyString($block['name'] ?? null)) {
            $errors[] = "$path.name is required and must be a non-empty string.";
        }

        $type = $block['type'] ?? 'template';
        if (!is_string($type) || !in_array($type, self::BLOCK_TYPES, true)) {
            $errors[] = "$path.type must be one of: " . implode(', ', self::BLOCK_TYPES) . '.';
        }

        if ($topLevel && !$this->isNonEmptyString($block['container'] ?? null)) {
            $errors[] = "$path.container is required for a top level block.";
        }

        if ($type === 'cms_block' && !$this->isNonEmptyString($block['block_id'] ?? null)) {
            $errors[] = "$path.block_id is required for a cms_block.";
        }

        foreach (['class', 'template', 'as', 'before', 'after', 'ifconfig', 'label', 'htmlTag', 'htmlClass'] as $stringAttr) {
            if (isset($block[$stringAttr]) && !is_string($block[$stringAttr])) {
                $errors[] = "$path.$stringAttr must be a string.";
            }
        }

        $this->validateArguments($block['arguments'] ?? null, "$path.arguments", $errors);

        if (isset($block['children'])) {
            if (!is_array($block['children'])) {
                $errors[] = "$path.children must be an array.";
            } else {
                foreach ($block['children'] as $j => $child) {
                    $this->validateBlock($child, "$path.children[$j]", false, $errors);
                }
            }
        }
    }

    /**
     * @param list<string> $errors
     */
    private function validateArguments(mixed $arguments, string $path, array &$errors): void
    {
        if ($arguments === null) {
            return;
        }
        if (!is_array($arguments)) {
            $errors[] = "$path must be an object map of name to value.";
            return;
        }
        foreach ($arguments as $name => $spec) {
            if (!is_array($spec)) {
                // Scalar shorthand is allowed (treated as a string argument).
                continue;
            }
            $argType = $spec['type'] ?? 'string';
            if (!is_string($argType) || !in_array($argType, self::ARG_TYPES, true)) {
                $errors[] = "$path.$name.type must be one of: " . implode(', ', self::ARG_TYPES) . '.';
            }
            if (!array_key_exists('value', $spec)) {
                $errors[] = "$path.$name.value is required.";
            }
        }
    }

    private function isNonEmptyString(mixed $value): bool
    {
        return is_string($value) && $value !== '';
    }
}
