<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\Config;

use Magento\Config\Model\Config;
use Nebula\NftCore\Model\Edition;
use Nebula\NftCore\Model\Edition\ProTier;

/**
 * Drops Pro config values from a section save when Pro is not installed.
 *
 * The locked field is disabled in the form, but a disabled input is a browser promise only; this
 * keeps a crafted or scripted post from writing a Pro path or a Pro option value in Free.
 */
class ProFieldSaveGuard
{
    public function __construct(
        private readonly Edition $edition,
        private readonly ProTier $proTier
    ) {
    }

    /**
     * Removes Pro fields from the posted groups before the section is saved.
     *
     * @param Config $subject
     * @return null
     */
    public function beforeSave(Config $subject)
    {
        $groups = $subject->getData('groups');
        if (!is_array($groups) || $this->edition->isPro()) {
            return null;
        }

        $section = (string) $subject->getData('section');
        foreach ($groups as $groupId => $group) {
            foreach ((array) ($group['fields'] ?? []) as $fieldId => $field) {
                $path = $section . '/' . $groupId . '/' . $fieldId;
                $value = $field['value'] ?? null;
                if (
                    $this->proTier->isConfigPath($path)
                    || (is_scalar($value) && $this->proTier->isOption($path, (string) $value))
                ) {
                    unset($groups[$groupId]['fields'][$fieldId]);
                }
            }
        }
        $subject->setData('groups', $groups);

        return null;
    }
}
