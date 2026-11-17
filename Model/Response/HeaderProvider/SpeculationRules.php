<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Response\HeaderProvider;

use Magento\Framework\App\Response\HeaderProvider\AbstractHeaderProvider;
use Magento\Framework\UrlInterface;
use Nebula\NftCore\Model\Speculation\RuleSet;

/**
 * Emits the `Speculation-Rules` response header pointing at the external ruleset
 * (nft/speculation/rules) when speculation is enabled.
 *
 * Registered in the HeaderManager provider list (etc/frontend/di.xml). Unlike a
 * render-time plugin, HeaderManager runs on Http::sendResponse for EVERY request
 * — MISS and full-page-cache HIT alike — and the header is present when the
 * response is stored, so it survives builtin cache, Varnish and CDNs. That is
 * the same mechanism the core security headers (X-Frame-Options, etc.) use.
 */
class SpeculationRules extends AbstractHeaderProvider
{
    /**
     * @var string
     */
    protected $headerName = 'Speculation-Rules';

    public function __construct(
        private readonly RuleSet $ruleSet,
        private readonly UrlInterface $urlBuilder
    ) {
    }

    public function canApply()
    {
        return $this->ruleSet->isEnabled();
    }

    public function getValue()
    {
        return '"' . $this->urlBuilder->getUrl('nft/speculation/rules') . '"';
    }
}
