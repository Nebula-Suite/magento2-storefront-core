<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Csp;

use Magento\Csp\Api\Data\PolicyInterface;
use Magento\Csp\Api\PolicyCollectorInterface;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Nebula\NftCore\Model\Dev\ViteHmr;

/**
 * Developer-mode-only CSP relaxation for the Vite HMR dev server. When (and only
 * when) HMR is enabled — which itself requires developer mode — it adds the dev
 * server origin (+ ws: for the HMR socket) and the inline/eval the Vite client
 * needs, to script-src, style-src and connect-src. Production and admin are never
 * touched: the guard is frontend-area AND ViteHmr::isEnabled().
 *
 * Registered in the global CompositePolicyCollector.collectors array (see di.xml)
 * so it merges with Magento's collectors instead of replacing them.
 */
class ViteHmrCollector implements PolicyCollectorInterface
{
    public function __construct(
        private readonly State $appState,
        private readonly ViteHmr $hmr
    ) {
    }

    /**
     * @param PolicyInterface[] $defaultPolicies
     * @return PolicyInterface[]
     */
    public function collect(array $defaultPolicies = []): array
    {
        if (!$this->isFrontend() || !$this->hmr->isEnabled()) {
            return $defaultPolicies;
        }

        $origin = $this->hmr->origin();
        $ws = $this->hmr->wsOrigin();

        // module scripts served from the dev server + the inline/eval its client uses
        $defaultPolicies[] = new FetchPolicy('script-src', false, [$origin], [], false, true, true);
        // Vite injects <style> for imported CSS in dev
        $defaultPolicies[] = new FetchPolicy('style-src', false, [$origin], [], false, true);
        // HMR websocket + module/update fetches
        $defaultPolicies[] = new FetchPolicy('connect-src', false, [$origin, $ws], [], false);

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
