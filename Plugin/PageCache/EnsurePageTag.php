<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Plugin\PageCache;

use Magento\PageCache\Model\PageCacheTagsPreprocessorComposite;

/**
 * Keeps a page that carries no cache identities from being saved under an empty tag.
 *
 * The layout strip leaves pages such as the guest order lookup with no block that implements
 * IdentityInterface. Core then writes an empty X-Magento-Tags header, and the kernel's explode()
 * turns it into the tag '', which the file cache backend cannot store (500 on save).
 */
class EnsurePageTag
{
    public const TAG = 'nft_page';

    /**
     * @param PageCacheTagsPreprocessorComposite $subject
     * @param string[] $result
     * @return string[]
     */
    public function afterProcess(PageCacheTagsPreprocessorComposite $subject, array $result): array
    {
        $tags = array_values(array_filter($result, static fn ($tag): bool => $tag !== '' && $tag !== null));

        return $tags === [] ? [self::TAG] : $tags;
    }
}
