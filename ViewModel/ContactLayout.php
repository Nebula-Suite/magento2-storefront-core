<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * The contact page as a split form page (story block `nft_contact_story` by default), plus the
 * form's own copy: an optional eyebrow, the heading, the intro under it and the submit button label.
 *
 * Read from Stores > Configuration > Nebula NFT > Contact Page.
 */
class ContactLayout extends SplitFormPage
{
    public const XML_PATH = 'nebula_nft/contact/layout';
    public const XML_EYEBROW = 'nebula_nft/contact/eyebrow';
    public const XML_HEADING = 'nebula_nft/contact/heading';
    public const XML_INTRO = 'nebula_nft/contact/intro';
    public const XML_BUTTON_LABEL = 'nebula_nft/contact/button_label';
    public const XML_STORY_BLOCK = 'nebula_nft/contact/story_block';

    public const DEFAULT_STORY_BLOCK = 'nft_contact_story';

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        parent::__construct($scopeConfig, 'contact', self::DEFAULT_STORY_BLOCK);
    }

    /**
     * Short line above the form heading; empty renders no eyebrow.
     *
     * @return string
     */
    public function eyebrow(): string
    {
        $text = $this->text('eyebrow');

        return $text !== '' ? (string) __($text) : '';
    }

    /**
     * The form heading, "Contact Us" when unset.
     *
     * @return string
     */
    public function heading(): string
    {
        $text = $this->text('heading');

        return $text !== '' ? (string) __($text) : (string) __('Contact Us');
    }

    /**
     * The intro line under the heading, the built-in sentence when unset.
     *
     * @return string
     */
    public function intro(): string
    {
        $text = $this->text('intro');

        return $text !== '' ? (string) __($text) : (string) __('Jot us a note and we’ll get back to you as quickly as possible.');
    }

    /**
     * The submit button label, "Submit" when unset. Set here rather than by translating
     * "Submit", which would relabel every form in the store.
     *
     * @return string
     */
    public function buttonLabel(): string
    {
        $text = $this->text('button_label');

        return $text !== '' ? (string) __($text) : (string) __('Submit');
    }
}
