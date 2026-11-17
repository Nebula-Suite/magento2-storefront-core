<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Csp;

use Magento\Csp\Api\Data\PolicyInterface;
use Magento\Csp\Api\PolicyCollectorInterface;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Nebula\NftCore\Model\ActiveTheme;

/**
 * Storefront CSP resource-directive hardening (WS2). The NFT posture keeps inline
 * *styles* allowed (style-src-attr 'unsafe-inline') because CSS custom properties
 * are how components are themed — inline styles cannot execute script. The real
 * risk lives in what resources a document can pull, so we harden *those* vectors
 * instead: object-src 'none' blocks <object>/<embed>/<applet> (a classic
 * injection/exfiltration surface the theme never uses).
 *
 * NFT store views only. `object-src 'none'` is the one directive here that cannot be
 * taken back: FetchPolicyMerger ORs `isNoneAllowed`, so no later collector can widen
 * it again. A store view on somebody else's theme must therefore never receive it.
 *
 * Frontend-area only (like StyleAttrCollector); registered in the global
 * CompositePolicyCollector.collectors array so it merges with Magento's collectors.
 *
 * NOTE: tightening img-src `data:` (the malicious-SVG/base64 vector) is a separate
 * follow-up — it needs an audit of which data: images the storefront legitimately
 * uses (inline icons/placeholders) before it can be restricted safely.
 */
class ResourceHardeningCollector implements PolicyCollectorInterface
{
    public function __construct(
        private readonly State $appState,
        private readonly ActiveTheme $activeTheme,
    ) {
    }

    /**
     * @param PolicyInterface[] $defaultPolicies
     * @return PolicyInterface[]
     */
    public function collect(array $defaultPolicies = []): array
    {
        if (!$this->isFrontend() || $this->activeTheme->isNft() !== true) {
            return $defaultPolicies;
        }

        // object-src 'none' — no <object>/<embed> on the storefront.
        $defaultPolicies[] = new FetchPolicy('object-src', true);

        return $defaultPolicies;
    }

    private function isFrontend(): bool
    {
        try {
            return $this->appState->getAreaCode() === Area::AREA_FRONTEND;
        } catch (\Throwable) {
            return false;
        }
    }
}
