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
 * Removes a bare `*` host from `frame-src` on an NFT storefront.
 *
 * `paypal/module-braintree-core` declares `<value id="all_potential_frame" type="host">*</value>`
 * in its own `csp_whitelist.xml`. One wildcard makes every other host in that directive decoration:
 * the page may frame anything. NFT ships `csp/mode/storefront/report_only 0` against Magento's
 * default of `1`, and accepts a real cost for enforcing — an undeclared host is a broken feature
 * rather than a console line — so paying that on `script-src` and `style-src` while `frame-src`
 * permits everything is not a coherent posture (nebula-frontend#211).
 *
 * WHY IT IS SAFE TO DROP, and why only this directive. Braintree's `frame-src` list names eight
 * hosts beside the wildcard and every one is MERCHANT-side: `www.paypal.com`,
 * `www.sandbox.paypal.com`, `c.paypal.com`, `checkout.paypal.com`, `assets.braintreegateway.com`,
 * `pay.google.com`, `*.cardinalcommerce.com`, `*.paypal.com`. That set is enumerable, so the
 * wildcard reads as belt and braces.
 *
 * ITS `form-action` WILDCARD IS LEFT ALONE, deliberately, and it is the more dangerous of the two.
 * `form-action` is what stops an injected form posting a customer's card details to an attacker's
 * host. But its thirteen named hosts are issuing banks' 3-D Secure ACS endpoints
 * (`3ds-secure.cardcomplete.com`, `www.clicksafe.lloydstsb.com`, `*.monzo.com`, `*.arcot.com` and
 * the rest), and that list cannot be complete by construction: the ACS belongs to the CARDHOLDER's
 * bank, not to the merchant's gateway. Removing it would plausibly decline 3-D Secure for anyone
 * banking outside those thirteen, and it would fail as a declined payment that looks like the
 * shopper's own bank refusing, with nothing naming CSP. That one needs real 3DS flows before
 * anybody touches it, and it is recorded as a known limitation rather than fixed quietly.
 *
 * Frontend area and NFT store views only, like its siblings here: a store view on somebody else's
 * theme keeps Magento's policy, because this is NFT's posture rather than a judgement about
 * Braintree.
 */
class FrameSrcWildcardCollector implements PolicyCollectorInterface
{
    private const DIRECTIVE = 'frame-src';
    private const WILDCARD = '*';

    public function __construct(
        private readonly State $appState,
        private readonly ActiveTheme $activeTheme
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

        // REWRITES an existing entry rather than adding one. Policies with the same id are merged
        // after every collector has run, and merging is a union: contributing a frame-src without
        // the wildcard would leave the wildcard exactly where it was.
        foreach ($defaultPolicies as $index => $policy) {
            if (!$policy instanceof FetchPolicy || $policy->getId() !== self::DIRECTIVE) {
                continue;
            }

            $hosts = $policy->getHostSources();
            if (!in_array(self::WILDCARD, $hosts, true)) {
                continue;
            }

            $defaultPolicies[$index] = new FetchPolicy(
                self::DIRECTIVE,
                $policy->isNoneAllowed(),
                array_values(array_filter($hosts, static fn (string $host): bool => $host !== self::WILDCARD)),
                $policy->getSchemeSources(),
                $policy->isSelfAllowed(),
                $policy->isInlineAllowed(),
                $policy->isEvalAllowed(),
                $policy->getNonceValues(),
                $policy->getHashes(),
                $policy->isDynamicAllowed(),
                $policy->areEventHandlersAllowed()
            );
        }

        return $defaultPolicies;
    }

    private function isFrontend(): bool
    {
        try {
            return $this->appState->getAreaCode() === Area::AREA_FRONTEND;
        } catch (\Magento\Framework\Exception\LocalizedException) {
            // Area not set yet: not a storefront render, so contribute nothing.
            return false;
        }
    }
}
