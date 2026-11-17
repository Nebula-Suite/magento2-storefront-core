<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Token;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * The current store's token values, ready to write as custom properties.
 *
 * nft-pro changes the result through a plugin on `raw()` (a running skin campaign overrides the
 * stored values), so the checks and derived values below apply to campaign values too.
 */
class TokenValues
{
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly TokenList $tokenList
    ) {
    }

    /**
     * Custom properties as `name => value` without the leading `--`: each set token, its derived
     * on-colour, and its aliases as `var(--name)`.
     *
     * A single colour on a light-dark token fills one mode; the other mode keeps the value in
     * `$base` (the active skin's `light-dark()` pair), else the token's own default.
     *
     * @param array<string, string> $base custom properties already set, `name => value`
     * @return array<string, string>
     */
    public function values(array $base = []): array
    {
        return $this->fromRaw($this->raw(), $base);
    }

    /**
     * Checked custom properties for the given unchecked values, built the same way as `values()`.
     *
     * @param array<string, string> $raw unchecked values per token name
     * @param array<string, string> $base custom properties already set, `name => value`
     * @return array<string, string>
     */
    public function fromRaw(array $raw, array $base = []): array
    {
        $values = [];
        foreach ($this->tokenList->all() as $name => $definition) {
            $value = ValueValidator::validate($definition, (string) ($raw[$name] ?? ''), $this->names());
            if ($value === '') {
                continue;
            }

            if ($definition->lightDark !== null) {
                $defaults = ColorMath::lightDarkParts($base[$name] ?? '') ?? $definition->lightDark;
                $value = $definition->lightDarkRole === 'text'
                    ? ColorMath::wrapLightDarkText($value, $defaults['dark'], $defaults['light'])
                    : ColorMath::wrapLightDark($value, $defaults['dark'], $defaults['light']);
            }
            $values[$name] = $value;

            if ($definition->withOnColor) {
                $values[$definition->onColorName()] = ColorMath::contrast($value);
            }
            foreach ($definition->aliases as $alias) {
                $values[$alias] = 'var(--' . $name . ')';
            }
        }

        return $values;
    }

    /**
     * Every token name, for checking a `var()` that points at one.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->tokenList->all());
    }

    /**
     * Unchecked values per token name, read from each token's config path for the current store.
     *
     * @return array<string, string>
     */
    public function raw(): array
    {
        $raw = [];
        foreach ($this->tokenList->all() as $name => $definition) {
            if ($definition->configPath === '') {
                continue;
            }
            $value = (string) $this->scopeConfig->getValue($definition->configPath, ScopeInterface::SCOPE_STORE);
            if ($value !== '') {
                $raw[$name] = $value;
            }
        }

        return $raw;
    }
}
