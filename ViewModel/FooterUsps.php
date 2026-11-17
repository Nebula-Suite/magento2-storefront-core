<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Footer promises from Siteation StoreInfo USPs, for the footer variants that
 * render their own USP strip (`mega`, or any whose manifest owns `usps`).
 *
 * With the module installed its Footer USPs are the list, so a merchant can
 * change or empty it in config. Without the module the list is null and the
 * variant keeps its own promises. The module is read by duck typing so the
 * theme does not depend on it.
 */
class FooterUsps implements ArgumentInterface
{
    public const USPS_CLASS = 'Siteation\StoreInfoUsps\ViewModel\StoreInfoUsps';

    public function __construct(
        private readonly OptionalViewModel $optional,
        private readonly FooterBands $bands,
    ) {
    }

    /**
     * Whether the given footer variant renders the USPs itself.
     *
     * @param string $variant Footer variant key
     * @return bool
     */
    public function isOwnedBy(string $variant): bool
    {
        return $this->bands->owns(FooterBands::USPS, $variant);
    }

    /**
     * The configured promises as HTML snippets, or null when the USPs module is absent.
     *
     * @return list<string>|null
     */
    public function items(): ?array
    {
        /** @var class-string $class */
        $class = self::USPS_CLASS;
        $usps = $this->optional->get($class);
        if (!$usps || !method_exists($usps, 'getFooterUsps')) {
            return null;
        }
        $items = [];
        foreach ((array) $usps->getFooterUsps() as $row) {
            $content = trim((string) (is_array($row) ? ($row['content'] ?? '') : ''));
            if ($content !== '') {
                $items[] = $content;
            }
        }

        return $items;
    }
}
