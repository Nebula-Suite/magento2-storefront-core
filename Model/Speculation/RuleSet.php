<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Speculation;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The browser speculation ruleset for the current store view.
 *
 * Links inside the store are fetched ahead, minus three exclusions that integrators extend
 * through di.xml: paths (the path and everything below it), file types (by extension, anywhere
 * in the store) and link markers (CSS selectors). Templates opt a link out with the
 * `data-nebula-no-speculate` attribute, which the default marker list matches.
 */
class RuleSet
{
    public const TAG = 'nebula-nft';
    private const METHOD_PATH = 'nebula_nft/speculation_rules/method';
    private const EAGERNESS_PATH = 'nebula_nft/speculation_rules/eagerness';
    private const DEFAULT_EAGERNESS = 'moderate';
    private const METHODS = ['prefetch', 'prerender'];

    /**
     * @param list<string> $excludedPaths Paths below the store root, excluded with their descendants.
     * @param list<string> $excludedFileTypes Extensions, with or without the leading dot.
     * @param list<string> $excludedLinkMarkers CSS selectors of links to leave alone.
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager,
        private readonly array $excludedPaths = [],
        private readonly array $excludedFileTypes = [],
        private readonly array $excludedLinkMarkers = []
    ) {
    }

    /**
     * Whether a speculation method is configured for the current store.
     */
    public function isEnabled(): bool
    {
        return $this->method() !== null;
    }

    /**
     * The ruleset as JSON that is safe to serve and to embed, or an empty string when off.
     *
     * @param list<string> $extraExcludedPaths Paths excluded for this call only.
     * @return string
     */
    public function toJson(array $extraExcludedPaths = []): string
    {
        $method = $this->method();
        if ($method === null) {
            return '';
        }

        $prefix = $this->storePrefix();
        $conditions = [
            ['href_matches' => $prefix . '/*'],
            ['not' => ['or' => array_map(
                static fn (string $pattern): array => ['href_matches' => $pattern],
                $this->excludedPatterns($prefix, [...$this->excludedPaths, ...$extraExcludedPaths])
            )]],
        ];

        $markers = $this->clean($this->excludedLinkMarkers, false);
        if ($markers !== []) {
            $conditions[] = ['not' => ['selector_matches' => $markers]];
        }

        return json_encode([
            'tag' => self::TAG,
            $method => [[
                'source' => 'document',
                'eagerness' => $this->eagerness(),
                'where' => ['and' => $conditions],
            ]],
        ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
    }

    private function method(): ?string
    {
        $method = $this->scopeConfig->getValue(self::METHOD_PATH, ScopeInterface::SCOPE_STORE);

        return is_string($method) && in_array($method, self::METHODS, true) ? $method : null;
    }

    private function eagerness(): string
    {
        $eagerness = $this->scopeConfig->getValue(self::EAGERNESS_PATH, ScopeInterface::SCOPE_STORE);

        return is_string($eagerness) && $eagerness !== '' ? $eagerness : self::DEFAULT_EAGERNESS;
    }

    /** The path part of the store base URL, without a trailing slash; empty for a store at the root. */
    private function storePrefix(): string
    {
        $baseUrl = $this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_LINK);
        $path = parse_url($baseUrl, PHP_URL_PATH);

        return is_string($path) ? $this->escape(rtrim($path, '/')) : '';
    }

    /**
     * @param list<string> $paths
     * @return list<string>
     */
    private function excludedPatterns(string $prefix, array $paths): array
    {
        $patterns = [];
        foreach ($this->clean($paths, true) as $path) {
            $patterns[] = $prefix . '/' . $this->escape($path);
            $patterns[] = $prefix . '/' . $this->escape($path) . '/*';
        }
        $types = array_map(static fn (string $type): string => ltrim($type, '.'), $this->clean($this->excludedFileTypes, true));
        foreach ($this->clean($types, true) as $type) {
            $patterns[] = $prefix . '/*.' . $this->escape($type);
        }

        return array_values(array_unique($patterns));
    }

    /**
     * Trims entries, drops empty and duplicate ones and, for paths and types, slashes at the edges.
     *
     * @param array<mixed> $entries
     * @return list<string>
     */
    private function clean(array $entries, bool $stripSlashes): array
    {
        $clean = [];
        foreach ($entries as $entry) {
            if (!is_string($entry)) {
                continue;
            }
            $entry = trim($entry);
            if ($stripSlashes) {
                $entry = trim($entry, '/');
            }
            if ($entry !== '') {
                $clean[] = $entry;
            }
        }

        return array_values(array_unique($clean));
    }

    /** Backslash-escapes the characters the browser's URL pattern syntax treats as operators. */
    private function escape(string $text): string
    {
        return (string) preg_replace('/[\\\\*+?:(){}]/', '\\\\$0', $text);
    }
}
