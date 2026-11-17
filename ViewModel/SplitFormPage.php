<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * A form page that can run split: a CMS story block beside the form. Each page reads its own
 * `nebula_nft/<group>/layout` and `nebula_nft/<group>/story_block` settings; the page's layout
 * declares the story as a `story` child block of the form block.
 *
 * An unknown layout value falls back to single, and a missing, disabled or empty story block
 * keeps the single column.
 */
class SplitFormPage implements ArgumentInterface
{
    public const SINGLE = 'single';
    public const SPLIT = 'split';

    public const KEYS = [self::SINGLE, self::SPLIT];

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param string $group config group under `nebula_nft`, such as `register`
     * @param string $defaultStoryBlock CMS block identifier used while the setting is unset
     */
    public function __construct(
        protected readonly ScopeConfigInterface $scopeConfig,
        private readonly string $group,
        private readonly string $defaultStoryBlock
    ) {
    }

    /**
     * Resolve the layout key for the current store view.
     *
     * @return string one of KEYS
     */
    public function layout(): string
    {
        $value = $this->text('layout');

        return in_array($value, self::KEYS, true) ? $value : self::SINGLE;
    }

    /**
     * Whether the store asks for the split layout.
     *
     * @return bool
     */
    public function isSplit(): bool
    {
        return $this->layout() === self::SPLIT;
    }

    /**
     * The CMS block the split layout renders beside the form, as an identifier or a block ID.
     *
     * @return string
     */
    public function storyBlockId(): string
    {
        $value = $this->text('story_block');

        return self::blockReference($value !== '' ? $value : $this->defaultStoryBlock);
    }

    /**
     * Render the form block's `story` child when the page is split, pointed at the chosen block.
     *
     * @param AbstractBlock $form the block whose layout declares the `story` child
     * @return string the story HTML, empty when the page renders single column
     */
    public function story(AbstractBlock $form): string
    {
        $story = $this->isSplit() ? $form->getChildBlock('story') : false;
        if (!$story) {
            return '';
        }
        $story->setData('block_id', $this->storyBlockId());

        return trim((string) $form->getChildHtml('story'));
    }

    /**
     * Turn a CMS block option value into something a block loads by.
     *
     * The native block source suffixes `|<block id>` to an identifier that more than one block
     * shares, and only the ID tells those blocks apart.
     *
     * @param string $value
     * @return string
     */
    public static function blockReference(string $value): string
    {
        $pipe = strrpos($value, '|');

        return $pipe === false ? $value : substr($value, $pipe + 1);
    }

    /**
     * Trimmed store view value of a setting in this page's group.
     *
     * @param string $field
     * @return string
     */
    protected function text(string $field): string
    {
        return trim((string) $this->scopeConfig->getValue(
            'nebula_nft/' . $this->group . '/' . $field,
            ScopeInterface::SCOPE_STORE
        ));
    }
}
