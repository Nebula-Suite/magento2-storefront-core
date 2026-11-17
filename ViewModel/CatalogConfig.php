<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Storefront catalog presentation toggles for the NFT theme.
 *
 * Backs the admin settings under Stores > Configuration > Nebula NFT >
 * Catalog. Bound to the layered navigation and product list blocks so the
 * templates stay free of scope config plumbing.
 */
class CatalogConfig implements ArgumentInterface
{
    private const XML_EXPAND_FIRST_FILTER = 'nebula_nft/catalog/expand_first_filter';
    private const XML_SHOW_CARD_SWATCHES = 'nebula_nft/catalog/show_card_swatches';
    private const XML_CORE_SHOW_LIST_SWATCHES = 'catalog/frontend/show_swatches_in_product_list';
    private const XML_SHOW_CARD_BUTTONS = 'nebula_nft/catalog/show_card_buttons';
    private const XML_OPTIONS_DISCLOSURE = 'nebula_nft/catalog/options_disclosure';
    private const XML_OPTIONS_DISCLOSURE_LABEL = 'nebula_nft/catalog/options_disclosure_label';
    private const XML_OPTIONS_DISCLOSURE_COLLAPSED = 'nebula_nft/catalog/options_disclosure_collapsed';
    private const XML_REVIEW_FORM_DISCLOSURE = 'nebula_nft/catalog/review_form_disclosure';
    private const XML_REVIEW_FORM_DISCLOSURE_LABEL = 'nebula_nft/catalog/review_form_disclosure_label';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /** Open the first layered navigation filter group on page load. */
    public function expandFirstFilter(): bool
    {
        return $this->flag(self::XML_EXPAND_FIRST_FILTER);
    }

    /**
     * Render colour swatches on product cards in the grid. Core's "Show Swatches in Product List"
     * switch turns them off for every theme, so NFT's own toggle can only narrow it.
     */
    public function showCardSwatches(): bool
    {
        return $this->flag(self::XML_CORE_SHOW_LIST_SWATCHES) && $this->flag(self::XML_SHOW_CARD_SWATCHES);
    }

    /** Render an add-to-cart / choose-options button on product cards. */
    public function showCardButtons(): bool
    {
        return $this->flag(self::XML_SHOW_CARD_BUTTONS);
    }

    /**
     * Whether any card affordance is shown. When false the whole card stays a
     * single link (the original NFT behaviour).
     */
    public function cardHasAffordances(): bool
    {
        return $this->showCardSwatches() || $this->showCardButtons();
    }

    /** Wrap the product page custom options in a details/summary disclosure. */
    public function optionsDisclosure(): bool
    {
        return $this->flag(self::XML_OPTIONS_DISCLOSURE);
    }

    /** Disclosure summary text; the merchant's own (translatable) wording, else the default. */
    public function optionsDisclosureLabel(): string
    {
        $label = trim((string) $this->scopeConfig->getValue(
            self::XML_OPTIONS_DISCLOSURE_LABEL,
            ScopeInterface::SCOPE_STORE
        ));

        return $label !== '' ? (string) __($label) : (string) __('Customize');
    }

    /** Start the options disclosure closed. Callers still open it when an option is required or preset. */
    public function optionsDisclosureCollapsed(): bool
    {
        return $this->flag(self::XML_OPTIONS_DISCLOSURE_COLLAPSED);
    }

    /** Collapse the product page write a review form into a details/summary disclosure. */
    public function reviewFormDisclosure(): bool
    {
        return $this->flag(self::XML_REVIEW_FORM_DISCLOSURE);
    }

    /** Review form summary text; the merchant's own (translatable) wording, else the default. */
    public function reviewFormDisclosureLabel(): string
    {
        $label = trim((string) $this->scopeConfig->getValue(
            self::XML_REVIEW_FORM_DISCLOSURE_LABEL,
            ScopeInterface::SCOPE_STORE
        ));

        return $label !== '' ? (string) __($label) : (string) __('Share your experience');
    }

    private function flag(string $path): bool
    {
        return $this->scopeConfig->isSetFlag($path, ScopeInterface::SCOPE_STORE);
    }
}
