<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Copy above the sign in form: an optional eyebrow, the heading and an optional lead line.
 *
 * Read from Stores > Configuration > Nebula NFT > Sign In Page. The submit button keeps its own
 * "Sign In" label, so a shop can retitle the page without relabelling the button.
 */
class LoginForm implements ArgumentInterface
{
    public const XML_EYEBROW = 'nebula_nft/login/eyebrow';
    public const XML_HEADING = 'nebula_nft/login/heading';
    public const XML_LEAD = 'nebula_nft/login/lead';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Short line above the form heading; empty renders no eyebrow.
     *
     * @return string
     */
    public function eyebrow(): string
    {
        return $this->translated(self::XML_EYEBROW);
    }

    /**
     * The form heading, "Sign In" when unset.
     *
     * @return string
     */
    public function heading(): string
    {
        $text = $this->translated(self::XML_HEADING);

        return $text !== '' ? $text : (string) __('Sign In');
    }

    /**
     * Line under the form heading; empty renders no lead.
     *
     * @return string
     */
    public function lead(): string
    {
        return $this->translated(self::XML_LEAD);
    }

    /**
     * Trimmed store view value of a text setting, passed through the translator.
     *
     * @param string $path
     * @return string
     */
    private function translated(string $path): string
    {
        $text = trim((string) $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE));

        return $text !== '' ? (string) __($text) : '';
    }
}
