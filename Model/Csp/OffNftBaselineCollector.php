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
 * Gives a store view that is not running NFT its permissive policy back.
 *
 * `etc/config.xml` hardens `script-src` and `style-src` at `<default>` scope, which is the fallback
 * for every store view in the installation regardless of theme. That is right for NFT, which has no
 * inline scripts outside two hashed ones and runs the `@alpinejs/csp` build, and wrong for anybody
 * else: Luma is built on RequireJS and `x-magento-init`, both of which need `'unsafe-inline'`, and
 * Knockout needs `'unsafe-eval'`. Installing this module would otherwise break those store views on
 * the next cache flush, with no error anywhere except a browser console.
 *
 * The direction matters. `CompositePolicyCollector` merges same-id policies through
 * `FetchPolicyMerger`, which ORs every flag, so a collector can only ever widen what an earlier one
 * allowed. Hardening therefore has to come from config, which runs first, and the exception has to
 * come from here. What is added back is exactly Magento's own storefront default for these two
 * directives, so a non-NFT store view ends up where it would have been if this module were not
 * installed.
 *
 * Registered globally rather than frontend-only, like the other NFT collectors, because an
 * area-scoped array argument replaces Magento's collector list instead of merging with it. So the
 * area is checked here.
 */
class OffNftBaselineCollector implements PolicyCollectorInterface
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
        // `=== false` and not `!isNft()`: unknown must not widen anything. Reading "I could not
        // tell" as "somebody else's storefront" is what handed NFT's own cached pages
        // 'unsafe-inline' and 'unsafe-eval' back on every full-page-cache hit.
        if (!$this->isFrontend() || $this->activeTheme->isNft() !== false) {
            return $defaultPolicies;
        }

        // Magento\Csp\etc\config.xml, storefront: scripts self/inline/eval, styles self/inline.
        $defaultPolicies[] = new FetchPolicy(
            'script-src',
            false, // noneAllowed
            [],    // hostSources
            [],    // schemeSources
            true,  // selfAllowed
            true,  // inlineAllowed
            true   // evalAllowed
        );
        $defaultPolicies[] = new FetchPolicy('style-src', false, [], [], true, true, false);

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
