<?php

declare(strict_types=1);

namespace Nebula\NftCore\Controller\Speculation;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\ResultFactory;
use Nebula\NftCore\Model\Speculation\RuleSet;

/**
 * Serves the browser Speculation Rules as an external JSON ruleset
 * (application/speculationrules+json) at nft/speculation/rules.
 *
 * Delivering the rules by URL (referenced from a Speculation-Rules response
 * header) instead of an inline <script type="speculationrules"> removes the
 * inline script from the CSP surface entirely: the same-origin ruleset fetch is
 * covered by `script-src 'self'` (static, FPC/Varnish-safe), so nothing needs a
 * per-request nonce or a content hash. See docs/nft-csp-posture.html.
 */
class Rules implements HttpGetActionInterface
{
    public function __construct(
        private readonly ResultFactory $resultFactory,
        private readonly RuleSet $ruleSet
    ) {
    }

    public function execute(): Raw
    {
        /** @var Raw $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_RAW);
        $result->setHeader('Content-Type', 'application/speculationrules+json');
        $result->setContents($this->ruleSet->toJson() ?: '{}');

        return $result;
    }
}
