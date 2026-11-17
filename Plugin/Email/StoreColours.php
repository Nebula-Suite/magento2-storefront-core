<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\Email;

use Magento\Email\Model\Template\Filter;
use Nebula\NftCore\Model\ActiveTheme;
use Nebula\NftCore\ViewModel\ThemeConfig;
use Nebula\NftCore\ViewModel\ThemeConfigFactory;

/**
 * Appends the store's skin and brand colours to the compiled email stylesheet.
 *
 * email-inline.css is compiled once per theme and locale, but the skin and brand colours are
 * per-store config, so the LESS file only holds the default-skin fallbacks. Registered globally:
 * mails are also sent from admin and cron, where store emulation picks the store whose config
 * ThemeConfig reads. Mail clients cannot use custom properties, so each token is resolved to
 * a plain colour or left out.
 *
 * Also drops the placeholder comment Filter::cssDirective() prints when a stylesheet such as
 * css/email.css is missing or empty. That comment is hardcoded there, so this plugin is the only seam.
 */
class StoreColours
{
    private const NFT_THEME = ActiveTheme::NFT;

    /**
     * Mail rule => property => token. Later rules win over the LESS defaults at equal specificity.
     */
    private const RULES = [
        '.wrapper' => ['background-color' => '--color-surface'],
        '.main, .main-content, .email-information, .message-info, .message-details, .order-details'
            => ['color' => '--color-fg'],
        '.footer' => ['border-top-color' => '--color-border', 'color' => '--color-muted'],
        '.address-details, .method-info, .no-link a, a.no-link' => ['color' => '--color-muted'],
        '.button a, a.button' => ['background-color' => '--color-primary', 'color' => '--color-on-primary'],
    ];

    public function __construct(private readonly ThemeConfigFactory $themeConfigFactory)
    {
    }

    /**
     * @param Filter $subject
     * @param string $result
     * @param string[] $files
     * @return string
     */
    public function afterGetCssFilesContent(Filter $subject, string $result, array $files): string
    {
        if ($result === '' || !$this->isNftMail($subject)) {
            return $result;
        }

        // A fresh instance: ThemeConfig memoises the active skin, and one process (a cron run)
        // sends mails for several stores.
        $tokens = $this->tokens($this->themeConfigFactory->create());

        return $result . $this->block($tokens);
    }

    /**
     * @param Filter $subject
     * @param string $result
     * @return string
     */
    public function afterCssDirective(Filter $subject, string $result): string
    {
        if (!$this->isCommentOnly($result) || !$this->isNftMail($subject)) {
            return $result;
        }

        return '';
    }

    /**
     * @param string $css
     * @return bool
     */
    private function isCommentOnly(string $css): bool
    {
        return (bool) preg_match('~^\s*/\*(?:(?!\*/).)*\*/\s*$~s', $css);
    }

    /**
     * Resolve the declarations of a ThemeConfig to mail-safe colours, keyed by token.
     *
     * @param ThemeConfig $themeConfig
     * @return array<string,string>
     */
    private function tokens(ThemeConfig $themeConfig): array
    {
        $tokens = [];
        foreach (explode(';', $themeConfig->cssVarDeclarations()) as $declaration) {
            [$name, $value] = array_pad(explode(':', $declaration, 2), 2, '');
            $colour = $this->mailColour($value);
            if ($colour !== '') {
                $tokens[trim($name)] = $colour;
            }
        }

        return $tokens;
    }

    /**
     * The light half of a light-dark() pair when it is a hex, rgb() or hsl() colour, else ''.
     * Newer colour functions (oklch, color-mix) would be dropped by Outlook, so the LESS default stays.
     *
     * @param string $value
     * @return string
     */
    private function mailColour(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^light-dark\(\s*(#[0-9a-f]{3,8}|(?:rgb|hsl)a?\([^()]*\))\s*,/i', $value, $match)) {
            return $match[1];
        }
        if (preg_match('/^(?:#[0-9a-f]{3,8}|(?:rgb|hsl)a?\([^()]*\))$/i', $value)) {
            return $value;
        }

        return '';
    }

    /**
     * @param array<string,string> $tokens
     * @return string
     */
    private function block(array $tokens): string
    {
        $css = '';
        foreach (self::RULES as $selector => $properties) {
            $declarations = '';
            foreach ($properties as $property => $token) {
                if (isset($tokens[$token])) {
                    $declarations .= $property . ':' . $tokens[$token] . ';';
                }
            }
            if ($declarations !== '') {
                $css .= $selector . '{' . $declarations . '}';
            }
        }

        return $css === '' ? '' : "\n" . $css;
    }

    /**
     * Only mails rendered in an NFT theme (or a child of it) get the NFT colours.
     *
     * @param Filter $filter
     * @return bool
     */
    private function isNftMail(Filter $filter): bool
    {
        $theme = $filter->getDesignParams()['themeModel'] ?? null;
        if ($theme === null) {
            return false;
        }
        foreach ($theme->getInheritedThemes() ?: [$theme] as $ancestor) {
            if ((string) $ancestor->getFullPath() === self::NFT_THEME) {
                return true;
            }
        }

        return false;
    }
}
