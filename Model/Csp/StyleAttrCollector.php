<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Csp;

use Magento\Csp\Api\PolicyCollectorInterface;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Nebula\NftCore\Model\ActiveTheme;

/**
 * Adds `style-src-attr 'unsafe-inline'` to the storefront policy.
 *
 * The config `styles` policy sets `style-src 'self' <hash>` (no 'unsafe-inline'),
 * which locks down <style> ELEMENTS. But CSP applies style-src to style=""
 * ATTRIBUTES too unless style-src-attr is set explicitly — and attributes cannot
 * be allowed by a hash. The theme's remaining inline styles are all dynamic
 * presentational attributes (swatch colours, review-star widths) whose values are
 * per-product/per-rating and so unhashable; this directive keeps them working
 * while injected <style> elements stay blocked.
 *
 * Registered globally (etc/di.xml) so it merges with Magento's base collectors,
 * but only contributes on an NFT storefront: the admin keeps its own policy, and a
 * store view on another theme keeps Magento's, where style-src covers attributes
 * because nothing has split style-src-attr out of it. See docs/nft-csp-posture.html.
 */
class StyleAttrCollector implements PolicyCollectorInterface
{
    public function __construct(
        private readonly State $appState,
        private readonly ActiveTheme $activeTheme,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function collect(array $defaultPolicies = []): array
    {
        try {
            if ($this->appState->getAreaCode() !== Area::AREA_FRONTEND) {
                return $defaultPolicies;
            }
        } catch (\Magento\Framework\Exception\LocalizedException $e) {
            // Area not set yet: not a storefront page render, so contribute nothing.
            return $defaultPolicies;
        }

        if ($this->activeTheme->isNft() !== true) {
            return $defaultPolicies;
        }

        $defaultPolicies[] = new FetchPolicy(
            'style-src-attr',
            false, // noneAllowed
            [],    // hostSources
            [],    // schemeSources
            false, // selfAllowed
            true   // inlineAllowed → 'unsafe-inline'
        );

        return $defaultPolicies;
    }
}
