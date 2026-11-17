<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Csp\Api\Data\PolicyInterface;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\Model\ActiveTheme;
use Nebula\NftCore\Model\Csp\OffNftBaselineCollector;
use Nebula\NftCore\Model\Csp\ResourceHardeningCollector;
use Nebula\NftCore\Model\Csp\StyleAttrCollector;
use Nebula\NftCore\Model\Csp\ViteHmrCollector;
use Nebula\NftCore\Model\Dev\ViteHmr;

/**
 * The four collectors that write the storefront's Content-Security-Policy.
 *
 * All three are registered in the GLOBAL `CompositePolicyCollector.collectors` array, which is
 * what makes them worth testing together: the composite runs them in every area, on every page,
 * and hands each one everything the previous collectors decided. Two mistakes are available at
 * that seam, and neither shows up on a working storefront:
 *
 * **Returning something other than the array you were given.** A collector that returns `[]`, or
 * builds a fresh array, silently discards Magento's own policies and every other contributor's.
 * The page still renders — with a weaker header, or none. So every case here asserts the incoming
 * policies are still there, identical and in order, not merely that the new one was added.
 *
 * **Contributing outside the frontend.** The admin has its own policy, and these three exist to
 * loosen the storefront's: `style-src-attr 'unsafe-inline'` for the dynamic presentational
 * attributes the theme cannot hash, and — in developer mode only — the Vite dev server's origin
 * with `'unsafe-inline'` and `'unsafe-eval'` on script-src. That last one reaching a production
 * storefront is the worst outcome in this file, which is why it is guarded twice (frontend area
 * AND `ViteHmr::isEnabled()`, itself developer-mode-only) and asserted twice below.
 *
 * The area check is worth its own cases too. `getAreaCode()` throws when the area is not set yet,
 * which is a real state during early bootstrap and in CLI — a collector that let that escape would
 * turn a policy build into a fatal.
 *
 * **Contributing on somebody else's storefront.** `etc/config.xml` hardens script-src and style-src
 * at `<default>` scope, which is the fallback for every store view in the installation and carries
 * no theme dimension, so a multi-store install got NFT's policy on its Luma views as well. Three of
 * these four now ask which theme is rendering, and each is asserted in both answers.
 */
final class CspCollectorsTest extends TestCase
{
    // ── What every collector owes the composite ──────────────────────────────────────────────

    #[DataProvider('everyCollector')]
    public function testACollectorNeverDropsWhatTheCompositeAlreadyDecided(string $collector): void
    {
        $existing = [
            new FetchPolicy('default-src', false, [], [], true),
            new FetchPolicy('script-src', false, ['https://cdn.test'], [], true),
        ];

        $result = $this->{$collector}(frontend: true)->collect($existing);

        $this->assertSame($existing[0], $result[0], 'the first incoming policy, same instance');
        $this->assertSame($existing[1], $result[1], 'and the second, in order');
        $this->assertGreaterThan(2, count($result), 'this collector is expected to add something on the frontend');
    }

    #[DataProvider('everyCollector')]
    public function testACollectorContributesNothingOutsideTheStorefront(string $collector): void
    {
        // The admin keeps its own policy. A relaxation meant for the storefront, applied there,
        // weakens the one screen where a weakened policy matters most.
        $existing = [new FetchPolicy('default-src', false, [], [], true)];

        $this->assertSame($existing, $this->{$collector}(frontend: false)->collect($existing));
    }

    #[DataProvider('everyCollector')]
    public function testAnAreaThatIsNotSetYetIsNotAFatal(string $collector): void
    {
        // getAreaCode() throws before the area is set — early bootstrap, CLI, some cron paths.
        // Building a policy is not the place to discover that.
        $existing = [new FetchPolicy('default-src', false, [], [], true)];

        $this->assertSame($existing, $this->{$collector}(frontend: false, areaThrows: true)->collect($existing));
    }

    #[DataProvider('everyCollector')]
    public function testACollectorWithNothingToStartFromStillReturnsAnArray(string $collector): void
    {
        $result = $this->{$collector}(frontend: true)->collect([]);

        $this->assertContainsOnlyInstancesOf(PolicyInterface::class, $result);
    }

    /**
     * @return array<string, array{0:string}>
     */
    public static function everyCollector(): array
    {
        return [
            'style-src-attr' => ['styleAttr'],
            'resource hardening' => ['resourceHardening'],
            'vite hmr' => ['viteHmrEnabled'],
            // Built in its contributing state, which is a store view that is not on NFT.
            'off-NFT baseline' => ['offNftBaseline'],
        ];
    }

    // ── StyleAttrCollector ───────────────────────────────────────────────────────────────────

    public function testInlineStyleAttributesAreAllowedWithoutReopeningStyleElements(): void
    {
        // The whole point of the directive. `style-src` stays hashed and closed for <style>
        // ELEMENTS; `style-src-attr` is separate, and an attribute cannot be allowed by a hash
        // because its value is per-product (a swatch colour, a review-star width).
        $policy = $this->onlyAddition($this->styleAttr(frontend: true)->collect([]));

        $this->assertSame('style-src-attr', $policy->getId());
        $this->assertTrue($policy->isInlineAllowed(), "'unsafe-inline' is what makes style=\"\" work");
        $this->assertFalse($policy->isNoneAllowed());
        $this->assertFalse($policy->isSelfAllowed(), 'a directive for attributes has no host to allow');
        $this->assertFalse($policy->isEvalAllowed(), 'nothing here should ever permit eval');
        $this->assertSame([], $policy->getHostSources());
        $this->assertSame([], $policy->getSchemeSources());
    }

    // ── ResourceHardeningCollector ───────────────────────────────────────────────────────────

    public function testObjectSrcIsClosedCompletelyRatherThanNarrowed(): void
    {
        // 'none' and not 'self': the theme has no <object>, <embed> or <applet> anywhere, so the
        // directive can be absolute. A host list would leave the vector open to its own origin.
        $policy = $this->onlyAddition($this->resourceHardening(frontend: true)->collect([]));

        $this->assertSame('object-src', $policy->getId());
        $this->assertTrue($policy->isNoneAllowed());
        $this->assertFalse($policy->isSelfAllowed());
        $this->assertFalse($policy->isInlineAllowed());
        $this->assertSame([], $policy->getHostSources());
    }

    // ── ViteHmrCollector ─────────────────────────────────────────────────────────────────────

    public function testTheDevServerRelaxationIsAbsentUnlessHmrSaysItIsOn(): void
    {
        // The guard that keeps 'unsafe-eval' and a localhost origin off a production storefront.
        // ViteHmr::isEnabled() is itself developer-mode-only, so this is the second of two locks.
        $existing = [new FetchPolicy('script-src', false, [], [], true)];

        $this->assertSame($existing, $this->viteHmr(frontend: true, hmrEnabled: false)->collect($existing));
    }

    public function testTheDevServerIsNeverEvenAskedAboutOutsideTheStorefront(): void
    {
        $hmr = $this->createMock(ViteHmr::class);
        $hmr->expects($this->never())->method('isEnabled');

        $collector = new ViteHmrCollector($this->appState(frontend: false), $hmr);

        $this->assertSame([], $collector->collect([]));
    }

    public function testHmrOpensScriptStyleAndConnectToTheDevServerAndNothingElse(): void
    {
        $added = $this->viteHmrEnabled(frontend: true)->collect([]);

        $this->assertSame(['script-src', 'style-src', 'connect-src'], array_map(
            static fn (PolicyInterface $p): string => $p->getId(),
            $added
        ));

        [$script, $style, $connect] = array_map([$this, 'fetchPolicy'], $added);

        // The Vite client evaluates the modules it fetches and injects its own inline bootstrap.
        $this->assertSame(['http://localhost:5173'], $script->getHostSources());
        $this->assertTrue($script->isInlineAllowed());
        $this->assertTrue($script->isEvalAllowed(), "the dev client needs 'unsafe-eval'; production never gets this policy");

        // Vite injects a <style> element per imported stylesheet in dev.
        $this->assertSame(['http://localhost:5173'], $style->getHostSources());
        $this->assertTrue($style->isInlineAllowed());
        $this->assertFalse($style->isEvalAllowed(), 'eval belongs to script-src alone');

        // The HMR socket is a second origin — ws:, not http: — and both are needed.
        $this->assertSame(['http://localhost:5173', 'ws://localhost:5173'], $connect->getHostSources());
        $this->assertFalse($connect->isInlineAllowed(), 'connect-src has no inline to allow');

        foreach ($added as $policy) {
            $this->assertFalse(
                $this->fetchPolicy($policy)->isNoneAllowed(),
                'a relaxation that blocked everything would break the dev server'
            );
        }
    }

    // ── Whose storefront is this ─────────────────────────────────────────────────────────────

    public function testAStoreViewOnAnotherThemeGetsMagentosScriptAndStylePolicyBack(): void
    {
        // The T-05 defect. Luma is RequireJS and x-magento-init, both inline, and Knockout needs
        // eval. Config hardened both directives for the whole installation, so installing this
        // module broke every store view that was not NFT's on the next cache flush.
        $added = $this->offNftBaseline(frontend: true)->collect([]);

        $this->assertSame(['script-src', 'style-src'], array_map(
            static fn (PolicyInterface $p): string => $p->getId(),
            $added
        ));

        [$script, $style] = array_map([$this, 'fetchPolicy'], $added);

        // Exactly Magento\Csp\etc\config.xml's storefront defaults, so the view ends up where it
        // would have been if this module were not installed. FetchPolicyMerger ORs every flag, so
        // these widen the hardened config values rather than replacing them.
        $this->assertTrue($script->isSelfAllowed());
        $this->assertTrue($script->isInlineAllowed(), 'x-magento-init is an inline script');
        $this->assertTrue($script->isEvalAllowed(), 'Knockout compiles templates with eval');
        $this->assertFalse($script->isNoneAllowed());
        $this->assertFalse($script->isDynamicAllowed(), "'strict-dynamic' would ignore 'self'");
        $this->assertSame([], $script->getHostSources(), 'restoring a default is not whitelisting a host');

        $this->assertTrue($style->isSelfAllowed());
        $this->assertTrue($style->isInlineAllowed());
        $this->assertFalse($style->isEvalAllowed(), 'eval belongs to script-src alone');
        $this->assertFalse($style->isNoneAllowed());
    }

    public function testNftsOwnStorefrontIsNotHandedThePermissiveBaseline(): void
    {
        // The other direction, and the one that would be silent: a widening collector that fired on
        // NFT too would put 'unsafe-inline' back on the theme the strict policy was built for, and
        // nothing would look wrong. The 2026-07-12 enforce pass is what this protects.
        $existing = [new FetchPolicy('script-src', false, [], [], true)];

        $this->assertSame($existing, $this->offNftBaseline(frontend: true, nft: true)->collect($existing));
    }

    #[DataProvider('nftOnlyCollectors')]
    public function testHardeningStaysOffAStoreViewThatIsNotNfts(string $collector): void
    {
        // object-src 'none' is the one that cannot be undone: FetchPolicyMerger ORs isNoneAllowed,
        // so no later collector can widen it again. It has to not be contributed in the first place.
        $existing = [new FetchPolicy('default-src', false, [], [], true)];

        $this->assertSame($existing, $this->{$collector}(frontend: true, areaThrows: false, nft: false)->collect($existing));
    }

    /**
     * @return array<string, array{0:string}>
     */
    public static function nftOnlyCollectors(): array
    {
        return [
            'style-src-attr' => ['styleAttr'],
            'resource hardening' => ['resourceHardening'],
        ];
    }

    // ── When the theme cannot be determined, which is most page views ────────────────────────

    #[DataProvider('everyThemeAwareCollector')]
    public function testACollectorDoesNothingWhenTheThemeIsUnknown(string $collector): void
    {
        // Full-page cache answers most requests without rendering anything, and the theme was read
        // off the loaded design, which is not loaded then. Every cache hit therefore looked like
        // somebody else's storefront: the hardening went away and `'unsafe-inline'` and
        // `'unsafe-eval'` came back, on NFT's own pages. Unknown now means nobody acts, in either
        // direction, so the shipped policy is what survives a question we cannot answer.
        $existing = [new FetchPolicy('script-src', false, [], [], true)];

        $this->assertSame(
            $existing,
            $this->{$collector}(frontend: true, areaThrows: false, nft: null)->collect($existing)
        );
    }

    /**
     * @return array<string, array{0:string}>
     */
    public static function everyThemeAwareCollector(): array
    {
        return [
            'style-src-attr' => ['styleAttr'],
            'resource hardening' => ['resourceHardening'],
            'off-NFT baseline' => ['offNftBaseline'],
        ];
    }

    // ── Doubles ──────────────────────────────────────────────────────────────────────────────

    /**
     * The collectors declare `PolicyInterface`, and only `FetchPolicy` carries the source lists
     * and the inline/eval flags every assertion here is about — so narrowing is part of the
     * contract being checked, not a cast to get past the analyser.
     */
    private function fetchPolicy(PolicyInterface $policy): FetchPolicy
    {
        $this->assertInstanceOf(FetchPolicy::class, $policy);

        return $policy;
    }

    /**
     * @param PolicyInterface[] $policies
     */
    private function onlyAddition(array $policies): FetchPolicy
    {
        $this->assertCount(1, $policies, 'this collector contributes exactly one directive');

        return $this->fetchPolicy($policies[0]);
    }

    private function styleAttr(bool $frontend, bool $areaThrows = false, ?bool $nft = true): StyleAttrCollector
    {
        return new StyleAttrCollector($this->appState($frontend, $areaThrows), $this->activeTheme($nft));
    }

    private function resourceHardening(
        bool $frontend,
        bool $areaThrows = false,
        ?bool $nft = true
    ): ResourceHardeningCollector {
        return new ResourceHardeningCollector($this->appState($frontend, $areaThrows), $this->activeTheme($nft));
    }

    private function offNftBaseline(
        bool $frontend,
        bool $areaThrows = false,
        ?bool $nft = false
    ): OffNftBaselineCollector {
        return new OffNftBaselineCollector($this->appState($frontend, $areaThrows), $this->activeTheme($nft));
    }

    private function activeTheme(?bool $nft): ActiveTheme
    {
        $activeTheme = $this->createStub(ActiveTheme::class);
        $activeTheme->method('isNft')->willReturn($nft);

        return $activeTheme;
    }

    private function viteHmrEnabled(bool $frontend, bool $areaThrows = false): ViteHmrCollector
    {
        return $this->viteHmr($frontend, true, $areaThrows);
    }

    private function viteHmr(bool $frontend, bool $hmrEnabled, bool $areaThrows = false): ViteHmrCollector
    {
        $hmr = $this->createStub(ViteHmr::class);
        $hmr->method('isEnabled')->willReturn($hmrEnabled);
        $hmr->method('origin')->willReturn('http://localhost:5173');
        $hmr->method('wsOrigin')->willReturn('ws://localhost:5173');

        return new ViteHmrCollector($this->appState($frontend, $areaThrows), $hmr);
    }

    private function appState(bool $frontend, bool $areaThrows = false): State
    {
        $state = $this->createStub(State::class);

        if ($areaThrows) {
            // LocalizedException rather than a plain one: it is what Magento actually throws, and
            // StyleAttrCollector catches that type specifically where the other two catch
            // \Throwable. A test using RuntimeException would pass for two collectors and fail for
            // the third without either behaviour being wrong.
            $state->method('getAreaCode')->willThrowException(new LocalizedException(__('Area code is not set')));

            return $state;
        }

        $state->method('getAreaCode')->willReturn($frontend ? Area::AREA_FRONTEND : Area::AREA_ADMINHTML);

        return $state;
    }
}
