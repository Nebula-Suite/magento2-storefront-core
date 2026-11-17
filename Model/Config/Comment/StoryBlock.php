<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Comment;

use Magento\Backend\Model\UrlInterface;
use Magento\Cms\Model\ResourceModel\Block\CollectionFactory;
use Magento\Config\Model\Config\CommentInterface;
use Magento\Framework\Escaper;
use Nebula\NftCore\ViewModel\SplitFormPage;

/**
 * The Story Block setting's note, with an "Edit block" link to the chosen block in the admin.
 */
class StoryBlock implements CommentInterface
{
    /**
     * @param CollectionFactory $blocks
     * @param UrlInterface $url
     * @param Escaper $escaper
     * @param string $defaultBlock identifier the page uses while the setting is unset
     */
    public function __construct(
        private readonly CollectionFactory $blocks,
        private readonly UrlInterface $url,
        private readonly Escaper $escaper,
        private readonly string $defaultBlock = 'nft_contact_story'
    ) {
    }

    /**
     * Build the note for the saved value of the current scope.
     *
     * @param string $elementValue identifier, or `identifier|id` for a shared identifier
     * @return string HTML
     */
    public function getCommentText($elementValue)
    {
        $note = $this->escaper->escapeHtml(
            (string) __('The CMS block shown beside the form in the split layout.')
        );
        $blockId = $this->blockId((string) $elementValue);
        if ($blockId === null) {
            return $note;
        }

        return sprintf(
            '%s <a href="%s">%s</a>',
            $note,
            $this->escaper->escapeUrl($this->url->getUrl('cms/block/edit', ['block_id' => $blockId])),
            $this->escaper->escapeHtml((string) __('Edit block'))
        );
    }

    /**
     * Resolve the setting to a block entity ID, or null when no block matches.
     *
     * @param string $value
     * @return int|null
     */
    private function blockId(string $value): ?int
    {
        $reference = SplitFormPage::blockReference(trim($value) !== '' ? trim($value) : $this->defaultBlock);
        $collection = $this->blocks->create();
        $collection->addFieldToFilter(
            ctype_digit($reference) ? 'block_id' : 'identifier',
            $reference
        );
        $collection->setPageSize(1);
        $id = $collection->getFirstItem()->getId();

        return $id !== null ? (int) $id : null;
    }
}
