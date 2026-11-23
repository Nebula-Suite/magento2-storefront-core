<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Social links from Siteation StoreInfo (Stores > Configuration > Siteation > Store Info > Socials),
 * for the one social row every footer variant renders.
 *
 * Empty when the module is absent or no network is filled in, and the row then renders nothing.
 * The StoreInfo view model is read by duck typing so the theme does not depend on the module.
 */
class FooterSocials implements ArgumentInterface
{
    public const SOCIALS_CLASS = 'Siteation\StoreInfo\ViewModel\StoreInfoSocials';

    /** @var list<array{type: string, label: string, url: string}>|null */
    private ?array $items = null;

    public function __construct(
        private readonly OptionalViewModel $optional,
    ) {
    }

    /**
     * The configured networks in StoreInfo's order.
     *
     * @return list<array{type: string, label: string, url: string}>
     */
    public function items(): array
    {
        if ($this->items !== null) {
            return $this->items;
        }
        $this->items = [];
        /** @var class-string $class */
        $class = self::SOCIALS_CLASS;
        $socials = $this->optional->get($class);
        if (!$socials || !method_exists($socials, 'getList')) {
            return $this->items;
        }
        foreach ((array) $socials->getList() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $type = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($row['type'] ?? ''))) ?? '';
            $url = trim((string) ($row['link'] ?? ''));
            if ($type === '' || $url === '') {
                continue;
            }
            $this->items[] = ['type' => $type, 'label' => trim((string) ($row['title'] ?? '')) ?: ucfirst($type), 'url' => $url];
        }

        return $this->items;
    }
}
