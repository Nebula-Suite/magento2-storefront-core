<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\Model\ActiveTheme;
use Nebula\NftCore\Model\Csp\FrameSrcWildcardCollector;

/**
 * A bundled payment module puts a bare `*` on `frame-src`, which makes every other host in that
 * directive decoration. This removes it on an NFT storefront and must do nothing else
 * (nebula-frontend#211).
 *
 * The assertions that matter are the ones about what it leaves alone: the other hosts, the other
 * directives, and every store view that is not NFT's.
 */
class FrameSrcWildcardCollectorTest extends TestCase
{
    public function testTheWildcardIsRemovedAndTheNamedHostsStay(): void
    {
        $result = $this->collect([$this->frameSrc(['*.youtube.com', '*', 'player.vimeo.com'])]);

        self::assertInstanceOf(FetchPolicy::class, $result[0]);
        self::assertSame(['*.youtube.com', 'player.vimeo.com'], $result[0]->getHostSources());
    }

    /**
     * Rewriting the existing entry, not adding a second one. Policies sharing an id are merged by
     * union after every collector has run, so contributing a frame-src without the wildcard would
     * leave the wildcard exactly where it was.
     */
    public function testItRewritesRatherThanAppends(): void
    {
        self::assertCount(1, $this->collect([$this->frameSrc(['*'])]));
    }

    public function testEverythingElseAboutThePolicyIsPreserved(): void
    {
        $result = $this->collect([
            new FetchPolicy('frame-src', false, ['*', 'a.test'], ['https'], true, true, false, [], [], false, false),
        ]);

        self::assertInstanceOf(FetchPolicy::class, $result[0]);
        self::assertSame(['a.test'], $result[0]->getHostSources());
        self::assertSame(['https'], $result[0]->getSchemeSources());
        self::assertTrue($result[0]->isSelfAllowed());
        self::assertTrue($result[0]->isInlineAllowed());
    }

    /**
     * `form-action` carries the same wildcard from the same module and is deliberately untouched:
     * its named hosts are issuing banks' 3-D Secure endpoints, a list that cannot be complete,
     * so removing it would decline payments for cardholders at any unlisted bank.
     */
    public function testAnotherDirectiveWithTheSameWildcardIsUntouched(): void
    {
        $result = $this->collect([new FetchPolicy('form-action', false, ['*', 'acs.test'])]);

        self::assertInstanceOf(FetchPolicy::class, $result[0]);
        self::assertSame(['*', 'acs.test'], $result[0]->getHostSources());
    }

    public function testAPolicyWithNoWildcardIsLeftAlone(): void
    {
        $policy = $this->frameSrc(['player.vimeo.com']);

        self::assertSame([$policy], $this->collect([$policy]));
    }

    /**
     * A store view on somebody else's theme keeps Magento's policy. This is NFT's posture, not a
     * judgement about the payment module, and NFT is the theme that claims to enforce.
     */
    public function testAStoreViewThatIsNotNftIsLeftAlone(): void
    {
        $policy = $this->frameSrc(['*']);

        self::assertSame([$policy], $this->collect([$policy], isNft: false));
    }

    public function testOutsideTheFrontendAreaNothingIsTouched(): void
    {
        $policy = $this->frameSrc(['*']);

        self::assertSame([$policy], $this->collect([$policy], area: Area::AREA_ADMINHTML));
    }

    /**
     * A CLI or a bootstrap that has not set an area yet is not a storefront render, so the
     * collector contributes nothing rather than guessing.
     */
    public function testAnUnsetAreaIsNotAnError(): void
    {
        $policy = $this->frameSrc(['*']);

        self::assertSame([$policy], $this->collect([$policy], area: null));
    }

    /**
     * @param list<FetchPolicy> $policies
     * @return list<\Magento\Csp\Api\Data\PolicyInterface>
     */
    private function collect(array $policies, ?string $area = Area::AREA_FRONTEND, bool $isNft = true): array
    {
        $state = $this->createStub(State::class);
        if ($area === null) {
            $state->method('getAreaCode')->willThrowException(new LocalizedException(__('not set')));
        } else {
            $state->method('getAreaCode')->willReturn($area);
        }

        $theme = $this->createStub(ActiveTheme::class);
        $theme->method('isNft')->willReturn($isNft);

        return (new FrameSrcWildcardCollector($state, $theme))->collect($policies);
    }

    /**
     * @param list<string> $hosts
     */
    private function frameSrc(array $hosts): FetchPolicy
    {
        return new FetchPolicy('frame-src', false, $hosts);
    }
}
