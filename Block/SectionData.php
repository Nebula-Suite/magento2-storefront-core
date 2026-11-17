<?php

declare(strict_types=1);

namespace Nebula\NftCore\Block;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Nebula\NftCore\ViewModel\GuestSectionSnapshot;

/**
 * Renders the default private-content section-data island for the customerData
 * Alpine store. Created directly from root.phtml via createBlock() (like
 * ThemeHead): the NFT base-layout reset strips module layout blocks, so a
 * dedicated block with the view model injected is the reliable way to emit this
 * just before the core bundle at the end of <body>.
 */
class SectionData extends Template
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly GuestSectionSnapshot $guestSectionSnapshot,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getGuestSectionSnapshot(): GuestSectionSnapshot
    {
        return $this->guestSectionSnapshot;
    }
}
