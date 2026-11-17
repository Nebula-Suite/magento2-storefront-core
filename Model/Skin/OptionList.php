<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Skin;

/**
 * The skin rows of an admin skin picker, shared by the Appearance config and the nft-pro campaign
 * form so both read the same. Without a seasonal skin the rows are flat, as they always were. With
 * one, base and seasonal skins sit in two option groups (Magento's nested `value` shape), seasonal
 * ones ordered by their base skin so each base keeps its seasons together.
 */
class OptionList
{
    public function __construct(
        private readonly Registry $registry
    ) {
    }

    /**
     * @return list<array{value: string|list<array{value: string, label: string}>, label: string}>
     */
    public function toOptionArray(): array
    {
        $manifests = $this->registry->all();
        $base = array_values(array_filter(
            $manifests,
            static fn (array $manifest): bool => ($manifest['kind'] ?? Registry::KIND_BASE) !== Registry::KIND_SEASONAL
        ));
        $seasonal = array_values(array_filter(
            $manifests,
            static fn (array $manifest): bool => ($manifest['kind'] ?? Registry::KIND_BASE) === Registry::KIND_SEASONAL
        ));

        if ($seasonal === []) {
            return $this->rows($base);
        }

        $position = array_flip(array_map(static fn (array $manifest): string => (string) $manifest['key'], $manifests));
        usort($seasonal, static function (array $a, array $b) use ($position): int {
            return [$position[$a['base'] ?? ''] ?? PHP_INT_MAX, $position[$a['key']]]
                <=> [$position[$b['base'] ?? ''] ?? PHP_INT_MAX, $position[$b['key']]];
        });

        return array_values(array_filter([
            $base === [] ? null : ['label' => (string) __('Skins'), 'value' => $this->rows($base)],
            ['label' => (string) __('Seasonal and campaign skins'), 'value' => $this->rows($seasonal)],
        ]));
    }

    /**
     * @param list<array<string, mixed>> $manifests
     * @return list<array{value: string, label: string}>
     */
    private function rows(array $manifests): array
    {
        return array_map(static fn (array $manifest): array => [
            'value' => (string) $manifest['key'],
            'label' => (string) __((string) ($manifest['label'] ?? $manifest['key'])),
        ], $manifests);
    }
}
