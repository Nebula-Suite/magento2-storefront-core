<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\Config;

use Magento\Config\Model\Config\Structure\Data;
use Nebula\NftCore\Model\Config\Backend\TokenValue;
use Nebula\NftCore\Model\Token\Definition;
use Nebula\NftCore\Model\Token\TokenList;

/**
 * Adds the "Design Tokens" group to Stores › Configuration › Nebula Frontend Theme, one field per
 * token in `TokenList` that is kept under `nebula_nft/tokens/`. A new token needs no system.xml.
 */
class TokenFields
{
    private const SECTION = 'nebula_nft';
    private const GROUP = 'tokens';
    private const SORT_ORDER = 40;

    /** @var array<string, string> */
    private const COMMENTS = [
        Definition::TYPE_COLOR => 'A CSS colour such as #1d4ed8, oklch(46% 0.2 265) or light-dark(#111827, #f3f4f6). A single colour sets light mode and dark mode keeps the default. Leave blank to use the theme default.',
        Definition::TYPE_LENGTH => 'A length such as 6px, 0.5rem or 0. Leave blank to use the theme default.',
        Definition::TYPE_SHADOW => 'A box shadow such as 0 1px 3px rgb(0 0 0 / 0.2), or none. Leave blank to use the theme default.',
    ];

    public function __construct(
        private readonly TokenList $tokenList
    ) {
    }

    /**
     * @param Data $subject
     * @param array<string, mixed> $config
     * @return array{0: array<string, mixed>}
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeMerge(Data $subject, array $config): array
    {
        $root = isset($config['config']['system']) ? ['config', 'system'] : [];
        $system = $root ? $config['config']['system'] : $config;
        if (!isset($system['sections'][self::SECTION])) {
            return [$config];
        }

        $fields = $this->fields();
        if ($fields !== []) {
            $groups = &$system['sections'][self::SECTION]['children'];
            $groups[self::GROUP] = [
                'id' => self::GROUP,
                'translate' => 'label comment',
                'type' => 'text',
                // A merchant's own system.xml may re-declare the group to move it.
                'sortOrder' => (string) ($groups[self::GROUP]['sortOrder'] ?? self::SORT_ORDER),
                'showInDefault' => '1',
                'showInWebsite' => '1',
                'showInStore' => '1',
                'label' => 'Design Tokens',
                'comment' => 'Override the theme\'s design tokens for this scope. Every field is optional.',
                '_elementType' => 'group',
                'path' => self::SECTION,
                'children' => $fields,
            ];
            // Core sorts groups before this plugin runs, so an added group would render last.
            uasort(
                $groups,
                static fn (array $a, array $b): int
                    => (float) ($a['sortOrder'] ?? 0) <=> (float) ($b['sortOrder'] ?? 0)
            );
            unset($groups);
        }

        if ($root) {
            $config['config']['system'] = $system;
        } else {
            $config = $system;
        }

        return [$config];
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function fields(): array
    {
        $prefix = TokenList::CONFIG_GROUP_PATH . '/';
        $fields = [];
        foreach ($this->tokenList->all() as $definition) {
            if (!str_starts_with($definition->configPath, $prefix)) {
                continue;
            }
            $id = substr($definition->configPath, strlen($prefix));
            $fields[$id] = [
                'id' => $id,
                'translate' => 'label comment',
                'type' => 'text',
                'sortOrder' => (string) $definition->sortOrder,
                'showInDefault' => '1',
                'showInWebsite' => '1',
                'showInStore' => '1',
                'label' => $definition->label,
                'comment' => $definition->comment !== '' ? $definition->comment : (self::COMMENTS[$definition->type] ?? ''),
                'backend_model' => TokenValue::class,
                '_elementType' => 'field',
                'path' => TokenList::CONFIG_GROUP_PATH,
            ];
        }

        return $fields;
    }
}
