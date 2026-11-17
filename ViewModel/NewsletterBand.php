<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * The full-width newsletter band above the footer: whether it renders, and its copy.
 *
 * Read from Stores > Configuration > Nebula NFT > Newsletter Band. Off by default. An empty copy
 * field returns '', and the template falls back to its own translated default.
 */
class NewsletterBand implements ArgumentInterface
{
    public const XML_ENABLED = 'nebula_nft/newsletter_band/enabled';
    public const XML_EYEBROW = 'nebula_nft/newsletter_band/eyebrow';
    public const XML_HEADING = 'nebula_nft/newsletter_band/heading';
    public const XML_TEXT = 'nebula_nft/newsletter_band/text';
    public const XML_CONSENT = 'nebula_nft/newsletter_band/consent';
    public const XML_BUTTON_TEXT = 'nebula_nft/newsletter_band/button_text';
    public const XML_PLACEHOLDER = 'nebula_nft/newsletter_band/placeholder';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Whether the store renders the band (and so hides the small footer form).
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_ENABLED, ScopeInterface::SCOPE_STORE);
    }

    /**
     * @return string the small label above the heading, or ''
     */
    public function eyebrow(): string
    {
        return $this->value(self::XML_EYEBROW);
    }

    /**
     * @return string the band heading, or ''
     */
    public function heading(): string
    {
        return $this->value(self::XML_HEADING);
    }

    /**
     * @return string the blurb under the heading, or ''
     */
    public function text(): string
    {
        return $this->value(self::XML_TEXT);
    }

    /**
     * @return string the consent note under the form (may hold links), or ''
     */
    public function consent(): string
    {
        return $this->value(self::XML_CONSENT);
    }

    /**
     * @return string the subscribe button label, or ''
     */
    public function buttonText(): string
    {
        return $this->value(self::XML_BUTTON_TEXT);
    }

    /**
     * @return string the email field placeholder, or ''
     */
    public function placeholder(): string
    {
        return $this->value(self::XML_PLACEHOLDER);
    }

    /**
     * Read one trimmed store-scoped copy value.
     *
     * @param string $path
     * @return string
     */
    private function value(string $path): string
    {
        return trim((string) $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE));
    }
}
