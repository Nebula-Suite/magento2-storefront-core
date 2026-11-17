<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Customer\CustomerData\SectionPool;
use Magento\Customer\Model\Session;
use Nebula\NftCore\ViewModel\GuestSectionSnapshot;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The snapshot sits in HTML that full page cache serves to everyone, so it must read as a guest and
 * leave the real session exactly as it found it.
 */
class GuestSectionSnapshotTest extends TestCase
{
    private const LIVE = ['mode' => GuestSectionSnapshot::MODE_LIVE];

    /** @var array<string, mixed> */
    private array $stored = [];

    /**
     * A session whose identity is held in $this->stored, as the real one holds it in its storage.
     */
    private function session(mixed $customerId = null, mixed $groupId = null): Session
    {
        $this->stored = ['customer_id' => $customerId, 'customer_group_id' => $groupId];
        $session = $this->createStub(Session::class);
        $session->method('getData')->willReturnCallback(fn (string $key): mixed => $this->stored[$key] ?? null);
        $session->method('setCustomerId')->willReturnCallback(function (mixed $id) use ($session): Session {
            $this->stored['customer_id'] = $id;
            return $session;
        });
        $session->method('setCustomerGroupId')->willReturnCallback(function (mixed $id) use ($session): Session {
            $this->stored['customer_group_id'] = $id;
            return $session;
        });

        return $session;
    }

    /**
     * A pool that answers per section with whatever the session shows at that moment.
     *
     * @param array<string, mixed> $guestValues
     */
    private function pool(array $guestValues, ?\Closure $onRead = null): SectionPool
    {
        $pool = $this->createStub(SectionPool::class);
        $pool->method('getSectionNames')->willReturn(array_keys($guestValues));
        $pool->method('getSectionsData')->willReturnCallback(
            function (?array $names) use ($guestValues, $onRead): array {
                if ($onRead !== null) {
                    $onRead($this->stored);
                }
                return array_intersect_key($guestValues, array_flip($names ?? []));
            }
        );

        return $pool;
    }

    public function testDefaultListSeedsCartCustomerAndWishlistLive(): void
    {
        $pool = $this->pool(['cart' => ['items' => []], 'customer' => ['fullname' => 'Guest'], 'wishlist' => ['counter' => '0']]);
        $sections = ['cart' => self::LIVE, 'customer' => self::LIVE, 'wishlist' => self::LIVE];

        $snapshot = (new GuestSectionSnapshot($pool, $this->session(), $sections))->snapshot();

        self::assertSame(
            ['cart' => ['items' => []], 'customer' => ['fullname' => 'Guest'], 'wishlist' => ['counter' => '0']],
            $snapshot
        );
    }

    public function testUnlistedSectionIsEmpty(): void
    {
        $pool = $this->pool(['cart' => ['items' => [1]], 'compare-products' => ['count' => 3]]);

        $snapshot = (new GuestSectionSnapshot($pool, $this->session(), ['cart' => self::LIVE]))->snapshot();

        self::assertSame(['items' => [1]], $snapshot['cart']);
        self::assertSame([], $snapshot['compare-products']);
        self::assertSame('{"cart":{"items":[1]},"compare-products":{}}', (new GuestSectionSnapshot(
            $pool,
            $this->session(),
            ['cart' => self::LIVE]
        ))->toJson());
    }

    public function testFixedJsonIsUsedVerbatim(): void
    {
        $pool = $this->pool(['promo' => ['live' => 'ignored']]);
        $sections = ['promo' => ['mode' => GuestSectionSnapshot::MODE_FIXED, 'json' => '{"banner":"on","n":[1,2]}']];

        $snapshot = (new GuestSectionSnapshot($pool, $this->session(), $sections))->snapshot();

        self::assertSame(['banner' => 'on', 'n' => [1, 2]], $snapshot['promo']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidFixedJsonProvider(): array
    {
        return [
            'broken' => ['{"a":'],
            'empty string' => [''],
            'list' => ['[1,2]'],
            'scalar' => ['"text"'],
            'null' => ['null'],
        ];
    }

    #[DataProvider('invalidFixedJsonProvider')]
    public function testInvalidFixedJsonIsEmpty(string $json): void
    {
        $pool = $this->pool(['promo' => []]);
        $sections = ['promo' => ['mode' => GuestSectionSnapshot::MODE_FIXED, 'json' => $json]];

        $view = new GuestSectionSnapshot($pool, $this->session(), $sections);

        self::assertSame(['promo' => []], $view->snapshot());
        self::assertSame('{"promo":{}}', $view->toJson());
    }

    public function testNonArrayPoolValueIsEmpty(): void
    {
        $pool = $this->pool(['cart' => 'oops', 'customer' => null]);
        $sections = ['cart' => self::LIVE, 'customer' => self::LIVE];

        $snapshot = (new GuestSectionSnapshot($pool, $this->session(), $sections))->snapshot();

        self::assertSame(['cart' => [], 'customer' => []], $snapshot);
    }

    public function testLoggedInSessionProducesGuestOutputAndIsRestored(): void
    {
        $session = $this->session(42, 3);
        $seen = [];
        $pool = $this->pool(['customer' => ['fullname' => 'Guest']], function (array $stored) use (&$seen): void {
            $seen = $stored;
        });

        $snapshot = (new GuestSectionSnapshot($pool, $session, ['customer' => self::LIVE]))->snapshot();

        self::assertNull($seen['customer_id']);
        self::assertSame(0, $seen['customer_group_id']);
        self::assertSame(['customer' => ['fullname' => 'Guest']], $snapshot);
        self::assertSame(['customer_id' => 42, 'customer_group_id' => 3], $this->stored);
    }

    public function testSessionIsRestoredWhenASectionThrows(): void
    {
        $session = $this->session(42, 3);
        $pool = $this->pool(['cart' => []], static function (): void {
            throw new \RuntimeException('section source failed');
        });
        $view = new GuestSectionSnapshot($pool, $session, ['cart' => self::LIVE]);

        try {
            $view->snapshot();
            self::fail('The section failure should reach the caller.');
        } catch (\RuntimeException $e) {
            self::assertSame('section source failed', $e->getMessage());
        }

        self::assertSame(['customer_id' => 42, 'customer_group_id' => 3], $this->stored);
    }

    public function testGuestSessionStaysAGuest(): void
    {
        $session = $this->session();
        $pool = $this->pool(['cart' => ['items' => []]]);

        (new GuestSectionSnapshot($pool, $session, ['cart' => self::LIVE]))->snapshot();

        self::assertSame(['customer_id' => null, 'customer_group_id' => null], $this->stored);
    }

    public function testJsonCannotCloseTheScriptElement(): void
    {
        $pool = $this->pool(['cart' => ['label' => '</script><b a="x">&\'']]);

        $json = (new GuestSectionSnapshot($pool, $this->session(), ['cart' => self::LIVE]))->toJson();

        foreach (['<', '>', '&', "'", 'a="x"'] as $raw) {
            self::assertStringNotContainsString($raw, $json);
        }
        self::assertStringContainsString('\\u003C\\/script\\u003E', $json);
        self::assertSame(['cart' => ['label' => '</script><b a="x">&\'']], json_decode($json, true));
    }

    public function testEmptyPayloadsAndEmptyPoolEncodeAsObjects(): void
    {
        $pool = $this->pool(['cart' => []]);
        self::assertSame('{"cart":{}}', (new GuestSectionSnapshot($pool, $this->session(), ['cart' => self::LIVE]))->toJson());

        $empty = $this->pool([]);
        self::assertSame('{}', (new GuestSectionSnapshot($empty, $this->session()))->toJson());
    }

    public function testEncodingFailureGivesEmptyObject(): void
    {
        $pool = $this->pool(['cart' => ['bad' => "\xB1\x31"]]);

        self::assertSame('{}', (new GuestSectionSnapshot($pool, $this->session(), ['cart' => self::LIVE]))->toJson());
    }
}
