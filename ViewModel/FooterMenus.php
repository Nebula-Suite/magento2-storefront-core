<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Footer link data from Siteation StoreInfo Menus, for the footer variants that
 * own link columns (`columns`, `mega`, or any whose manifest owns `menus`).
 *
 * The Legal menu becomes the bottom legal row; every other menu becomes a column.
 * Both lists are empty when the menus module is absent or unconfigured, and the
 * variant then keeps its own links. The menus view model is read by duck typing
 * so the theme does not depend on the module.
 */
class FooterMenus implements ArgumentInterface
{
    public const MENUS_CLASS = 'Siteation\StoreInfoMenus\ViewModel\StoreInfoMenus';

    private const COLUMN_MENUS = ['about', 'services', 'custom_1', 'custom_2', 'custom_3'];
    private const LEGAL_MENU = 'legal';

    /** @var array{columns: list<array{heading: string, links: list<array{label: string, url: string, external: bool}>}>, legal: list<array{label: string, url: string, external: bool}>}|null */
    private ?array $data = null;

    public function __construct(
        private readonly OptionalViewModel $optional,
        private readonly UrlInterface $urlBuilder,
        private readonly FooterBands $bands,
    ) {
    }

    /**
     * Whether the given footer variant renders the menus itself.
     *
     * @param string $variant Footer variant key
     * @return bool
     */
    public function isOwnedBy(string $variant): bool
    {
        return $this->bands->owns(FooterBands::MENUS, $variant);
    }

    /**
     * The non-legal menus that have links, in admin order.
     *
     * @return list<array{heading: string, links: list<array{label: string, url: string, external: bool}>}>
     */
    public function columns(): array
    {
        return $this->load()['columns'];
    }

    /**
     * The Legal menu's links.
     *
     * @return list<array{label: string, url: string, external: bool}>
     */
    public function legal(): array
    {
        return $this->load()['legal'];
    }

    /**
     * Reads every menu once per request.
     *
     * @return array{columns: list<array{heading: string, links: list<array{label: string, url: string, external: bool}>}>, legal: list<array{label: string, url: string, external: bool}>}
     */
    private function load(): array
    {
        if ($this->data !== null) {
            return $this->data;
        }
        $this->data = ['columns' => [], 'legal' => []];
        /** @var class-string $class */
        $class = self::MENUS_CLASS;
        $menus = $this->optional->get($class);
        if (!$menus || !method_exists($menus, 'getMenu') || !method_exists($menus, 'getMenuHeading')) {
            return $this->data;
        }
        $baseUrl = $this->urlBuilder->getBaseUrl();
        foreach (self::COLUMN_MENUS as $id) {
            $links = $this->links($menus, $id, $baseUrl);
            if ($links) {
                $this->data['columns'][] = ['heading' => (string) $menus->getMenuHeading($id), 'links' => $links];
            }
        }
        $this->data['legal'] = $this->links($menus, self::LEGAL_MENU, $baseUrl);

        return $this->data;
    }

    /**
     * Normalises one menu's rows, dropping rows without a label or URL.
     *
     * @param object $menus The StoreInfo Menus view model
     * @param string $id Menu id
     * @param string $baseUrl Store base URL, to tell external links apart
     * @return list<array{label: string, url: string, external: bool}>
     */
    private function links(object $menus, string $id, string $baseUrl): array
    {
        $links = [];
        foreach ((array) $menus->getMenu($id) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $url = trim((string) ($row['url'] ?? ''));
            $label = trim((string) ($row['text'] ?? ''));
            if ($url === '' || $label === '') {
                continue;
            }
            $links[] = [
                'label' => $label,
                'url' => method_exists($menus, 'getUrl') ? (string) $menus->getUrl($url) : $url,
                'external' => method_exists($menus, 'isExternal') && $menus->isExternal($url, $baseUrl),
            ];
        }

        return $links;
    }
}
