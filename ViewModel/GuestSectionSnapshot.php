<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Customer\CustomerData\SectionPool;
use Magento\Customer\Model\Group;
use Magento\Customer\Model\Session;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Guest-state snapshot of the private-content sections, embedded in every page.
 *
 * Pages from the full page cache must never carry anything about the visitor, so the snapshot is
 * always computed as a guest: the session identity is swapped for the duration of the read and put
 * back afterwards, also when a section throws. Which sections are seeded is set per section in DI:
 * `live` takes the guest value from Magento's section pool, `fixed` uses the JSON document in `json`.
 * A section that is not listed is seeded as an empty object.
 */
class GuestSectionSnapshot implements ArgumentInterface
{
    public const MODE_LIVE = 'live';
    public const MODE_FIXED = 'fixed';

    private const SESSION_CUSTOMER_ID = 'customer_id';
    private const SESSION_GROUP_ID = 'customer_group_id';

    /**
     * @param array<string, array{mode?: string, json?: string}> $sections section name => seeding mode
     */
    public function __construct(
        private readonly SectionPool $sectionPool,
        private readonly Session $session,
        private readonly array $sections = []
    ) {
    }

    /**
     * Section name => payload, for every section the pool knows, as a guest would see it.
     *
     * @return array<string, array<mixed>>
     */
    public function snapshot(): array
    {
        $names = $this->sectionPool->getSectionNames();
        $liveNames = array_values(
            array_filter($names, fn (string $name): bool => $this->mode($name) === self::MODE_LIVE)
        );

        $live = $liveNames === [] ? [] : $this->asGuest(fn (): array => $this->sectionPool->getSectionsData($liveNames));

        $snapshot = [];
        foreach ($names as $name) {
            $snapshot[$name] = match ($this->mode($name)) {
                self::MODE_LIVE => $this->asArray($live[$name] ?? null),
                self::MODE_FIXED => $this->decodeObject((string) ($this->sections[$name]['json'] ?? '')),
                default => [],
            };
        }

        return $snapshot;
    }

    /**
     * The snapshot as JSON for an inline script element of type application/json.
     *
     * Empty payloads become `{}`, and `<`, `>`, `&` and quotes are escaped so the content can neither
     * close the element nor break out of an attribute. Returns `{}` when encoding fails.
     *
     * @return string
     */
    public function toJson(): string
    {
        $payloads = array_map(
            static fn (array $payload): array|\stdClass => $payload === [] ? new \stdClass() : $payload,
            $this->snapshot()
        );

        try {
            return json_encode(
                $payloads === [] ? new \stdClass() : $payloads,
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
            );
        } catch (\JsonException) {
            return '{}';
        }
    }

    /**
     * Run a callback with the session showing a guest, then restore the session exactly.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function asGuest(callable $callback): mixed
    {
        $customerId = $this->session->getData(self::SESSION_CUSTOMER_ID);
        $groupId = $this->session->getData(self::SESSION_GROUP_ID);

        $this->session->setCustomerId(null);
        $this->session->setCustomerGroupId(Group::NOT_LOGGED_IN_ID);

        try {
            return $callback();
        } finally {
            $this->session->setCustomerId($customerId);
            $this->session->setCustomerGroupId($groupId);
        }
    }

    /**
     * @param string $name
     * @return string one of the MODE_ constants, or an empty string for an unlisted section
     */
    private function mode(string $name): string
    {
        return (string) ($this->sections[$name]['mode'] ?? '');
    }

    /**
     * @param mixed $value
     * @return array<mixed>
     */
    private function asArray(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * Decode a JSON object into a payload. Anything that is not an object gives an empty payload.
     *
     * @param string $json
     * @return array<mixed>
     */
    private function decodeObject(string $json): array
    {
        if (!json_decode($json) instanceof \stdClass) {
            return [];
        }

        return $this->asArray(json_decode($json, true));
    }
}
