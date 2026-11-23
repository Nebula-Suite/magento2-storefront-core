<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\Config;

use Magento\Config\Block\System\Config\Form\Fieldset;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Escaper;
use Nebula\NftCore\Model\Edition;
use Nebula\NftCore\Model\Edition\ProTier;

/**
 * Locks a config group that is Pro as a whole when Pro is not installed.
 *
 * The Pro fields are not rendered, the group closes and takes one Pro badge in its heading, so a
 * Free merchant sees what Pro adds without ten disabled fields. Groups are listed in
 * `ProTier::LOCKED_GROUPS`. A group that still holds a Free field of another module stays editable.
 */
class ProGroupLock
{
    public const LOCKED_CSS_CLASS = 'nebula-config-group-pro-locked';

    public function __construct(
        private readonly Edition $edition,
        private readonly ProTier $proTier,
        private readonly Escaper $escaper
    ) {
    }

    /**
     * Drops the Pro fields from a locked group and, when nothing else is left to edit, locks it.
     *
     * @param Fieldset $subject
     * @param AbstractElement $element
     * @return array{AbstractElement}
     */
    public function beforeRender(Fieldset $subject, AbstractElement $element): array
    {
        /** @var array<string, mixed> $group */
        $group = (array) $element->getData('group');
        $freeFields = ProTier::LOCKED_GROUPS[$this->path($group)] ?? null;
        if ($freeFields === null || $this->edition->isPro()) {
            return [$element];
        }

        $editable = false;
        $proIds = [];
        foreach ($element->getElements() as $child) {
            /** @var AbstractElement $child */
            $field = (array) $child->getData('field_config');
            if ($this->proTier->isConfigPath($this->fieldPath($field))) {
                $proIds[] = $child->getId();
            } elseif (!in_array($field['id'] ?? '', $freeFields, true)) {
                $editable = true;
            }
        }
        foreach ($proIds as $id) {
            $element->removeField($id);
        }
        if ($editable) {
            return [$element];
        }

        $group['fieldset_css'] = trim(($group['fieldset_css'] ?? '') . ' ' . self::LOCKED_CSS_CLASS);
        $element->setData('group', $group);
        $element->setLegend(
            $element->getLegend() . ' <span class="nebula-pro-badge">' . $this->escaper->escapeHtml((string) __('Pro')) . '</span>'
        );

        return [$element];
    }

    /**
     * The path of a config group, section and group id.
     *
     * @param array<string, mixed> $group
     * @return string
     */
    private function path(array $group): string
    {
        return (string) ($group['path'] ?? '') . '/' . (string) ($group['id'] ?? '');
    }

    /**
     * The stored path of a config field, honouring a `config_path` override.
     *
     * @param array<string, mixed> $field
     * @return string
     */
    private function fieldPath(array $field): string
    {
        if (!empty($field['config_path'])) {
            return (string) $field['config_path'];
        }

        return (string) ($field['path'] ?? '') . '/' . (string) ($field['id'] ?? '');
    }
}
