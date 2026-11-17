<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Nebula\NftCore\Model\Variant\Registry;

/**
 * Component-variant option source. One instance per component type
 * (header/footer/menu), configured with its `type` via di.xml virtualTypes, and
 * reading the available variants from the JSON-manifest Registry rather than a
 * hardcoded map. Backs the admin selects; the dispatchers validate the stored
 * key via ThemeConfig (which also reads the Registry). Keys match the variant
 * template file names under theme:
 * Magento_Theme/templates/variants/<type>/<key>.phtml.
 *
 * A leading empty option means "not chosen", which is what lets the active skin's `variants`
 * block apply. The module ships no config.xml default for these paths for the same reason: a
 * shipped default is read back as an ordinary stored value and would make the skin unreachable.
 */
class Variant implements OptionSourceInterface
{
    public function __construct(
        private readonly Registry $registry,
        private readonly string $type = ''
    ) {
    }

    /**
     * @inheritDoc
     *
     * @return array<int, array<string, mixed>>
     */
    public function toOptionArray(): array
    {
        // The leading empty option is the mechanism made visible: unset means the active skin
        // chooses, and the registry default answers when no skin does. Without it the select
        // cannot express "I have not chosen", which is the state a skin needs to be able to fill.
        $options = [['value' => '', 'label' => __('— Skin default —')]];
        foreach ($this->registry->all($this->type) as $manifest) {
            $options[] = ['value' => $manifest['key'], 'label' => __((string) $manifest['label'])];
        }

        return $options;
    }

    /** @return string[] valid variant keys */
    public function keys(): array
    {
        return $this->registry->keys($this->type);
    }
}
