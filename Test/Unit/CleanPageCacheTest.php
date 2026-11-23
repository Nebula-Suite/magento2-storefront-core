<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\PageCache\Cache as PageCache;
use Magento\Framework\Event\Observer;
use Nebula\NftCore\Observer\CleanPageCache;
use PHPUnit\Framework\TestCase;

/**
 * A save in the nebula_nft section must not leave stored storefront pages or block output behind.
 */
class CleanPageCacheTest extends TestCase
{
    public function testSaveCleansWholePageCacheAndBlockCache(): void
    {
        $pageCache = $this->createMock(PageCache::class);
        $pageCache->expects(self::once())->method('clean')->with();
        $typeList = $this->createMock(TypeListInterface::class);
        $typeList->expects(self::once())->method('cleanType')->with('block_html');

        (new CleanPageCache($pageCache, $typeList))->execute(new Observer());
    }
}
