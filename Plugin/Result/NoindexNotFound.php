<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\Result;

use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Framework\View\Result\Page;

/**
 * Marks every 404 page result noindex. Core renders the CMS no-route page with the
 * default INDEX,FOLLOW robots, so crawlers index a "not found" page as content.
 * Keyed on the status, not the handle, so the CMS no-route page, the default
 * no-route page and any other module's 404 result are all covered.
 *
 * It hooks the result rather than the layout events: the response code is only
 * copied from the result to the response after layout generation.
 */
class NoindexNotFound
{
    private const NOT_FOUND = 404;

    public function __construct(private readonly PageConfig $pageConfig)
    {
    }

    /**
     * @param Page $subject
     * @param Page $result
     * @param int $httpCode
     * @return Page
     */
    public function afterSetStatusHeader(Page $subject, Page $result, $httpCode): Page
    {
        return $this->mark($result, $httpCode);
    }

    /**
     * @param Page $subject
     * @param Page $result
     * @param int $httpCode
     * @return Page
     */
    public function afterSetHttpResponseCode(Page $subject, Page $result, $httpCode): Page
    {
        return $this->mark($result, $httpCode);
    }

    /**
     * @param Page $result
     * @param int|string $httpCode
     * @return Page
     */
    private function mark(Page $result, $httpCode): Page
    {
        if ((int) $httpCode === self::NOT_FOUND) {
            $this->pageConfig->setRobots('NOINDEX,FOLLOW');
        }

        return $result;
    }
}
