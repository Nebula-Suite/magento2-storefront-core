<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\Config;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Escaper;
use Nebula\NftCore\Model\Edition;
use Nebula\NftCore\Model\Edition\ProTier;

/**
 * Shows every Pro config field locked with a Pro badge when Pro is not installed.
 *
 * `if_module_enabled` would hide the field, and the owner wants Free merchants to see what Pro
 * adds, so the field still renders, disabled and without an inherit checkbox to re-enable it.
 */
class ProFieldLock
{
    public function __construct(
        private readonly Edition $edition,
        private readonly ProTier $proTier,
        private readonly Escaper $escaper
    ) {
    }

    /**
     * Disables and badges the element when its config path is Pro and Pro is absent.
     *
     * @param Field $subject
     * @param AbstractElement $element
     * @return array{AbstractElement}
     */
    public function beforeRender(Field $subject, AbstractElement $element): array
    {
        if (!$this->proTier->isConfigPath($this->path($element)) || $this->edition->isPro()) {
            return [$element];
        }

        $element->setDisabled(true);
        $element->setCanUseDefaultValue(false);
        $element->setCanUseWebsiteValue(false);
        $element->setCanRestoreToDefault(false);
        $element->setLabel(
            $element->getLabel() . ' <span class="nebula-pro-badge">' . $this->escaper->escapeHtml((string) __('Pro')) . '</span>'
        );

        return [$element];
    }

    /**
     * The stored path of a config field, honouring a `config_path` override.
     *
     * @param AbstractElement $element
     * @return string
     */
    private function path(AbstractElement $element): string
    {
        /** @var array<string, mixed> $field */
        $field = (array) $element->getData('field_config');
        if (!empty($field['config_path'])) {
            return (string) $field['config_path'];
        }

        return (string) ($field['path'] ?? '') . '/' . (string) ($field['id'] ?? '');
    }
}
