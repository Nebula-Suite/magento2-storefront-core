<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\Config;

use Magento\Config\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Keeps an untouched Appearance colour field from becoming a config row.
 *
 * The form always posts every field with the value it showed, which for a field without a row is
 * the inherited one. Saving that would pin the inherited value at this scope and stop later changes
 * to the parent scope or the skin from reaching it.
 */
class UntouchedColorGuard
{
    private const SECTION = 'nebula_nft';
    private const GROUP = 'appearance';
    private const FIELD_SUFFIX = '_color';

    public function __construct(private readonly ScopeConfigInterface $scopeConfig)
    {
    }

    /**
     * Removes posted colour fields whose value equals what the scope already resolves to.
     *
     * @param Config $subject
     * @return null
     */
    public function beforeSave(Config $subject)
    {
        $groups = $subject->getData('groups');
        if (!is_array($groups) || (string) $subject->getData('section') !== self::SECTION) {
            return null;
        }

        [$scope, $scopeId] = $this->resolveScope($subject);
        foreach ((array) ($groups[self::GROUP]['fields'] ?? []) as $fieldId => $field) {
            if (!str_ends_with((string) $fieldId, self::FIELD_SUFFIX) || !array_key_exists('value', (array) $field)) {
                continue;
            }
            $path = self::SECTION . '/' . self::GROUP . '/' . $fieldId;
            $current = $this->scopeConfig->getValue($path, $scope, $scopeId);
            if ($this->normalise($field['value']) === $this->normalise($current)) {
                unset($groups[self::GROUP]['fields'][$fieldId]);
            }
        }
        $subject->setData('groups', $groups);

        return null;
    }

    /**
     * Resolves the scope the way Config::initScope() will, which has not run yet at this point.
     *
     * @param Config $subject
     * @return array{0: string, 1: int|string|null}
     */
    private function resolveScope(Config $subject): array
    {
        if ($subject->getData('store')) {
            return [ScopeInterface::SCOPE_STORES, $subject->getData('store')];
        }
        if ($subject->getData('website')) {
            return [ScopeInterface::SCOPE_WEBSITES, $subject->getData('website')];
        }

        return [ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null];
    }

    /**
     * @param mixed $value
     * @return string
     */
    private function normalise(mixed $value): string
    {
        return strtolower(ltrim(trim((string) $value), '#'));
    }
}
