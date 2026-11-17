<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Layout of the announcement bar above the header (the Siteation StoreInfo Header USPs).
 *
 * Read from Stores > Configuration > Nebula NFT > Announcement Bar. An unset or unknown value
 * falls back to center, so a shop that never touches the setting keeps today's bar.
 */
class AnnouncementBar implements ArgumentInterface
{
    public const XML_ALIGNMENT = 'nebula_nft/announcement_bar/alignment';

    public const CENTER = 'center';
    public const START = 'start';
    public const END = 'end';
    public const SPLIT = 'split';

    public const KEYS = [self::CENTER, self::START, self::END, self::SPLIT];

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Resolve the bar alignment for the current store view.
     *
     * @return string one of KEYS
     */
    public function alignment(): string
    {
        $value = (string) $this->scopeConfig->getValue(self::XML_ALIGNMENT, ScopeInterface::SCOPE_STORE);

        return in_array($value, self::KEYS, true) ? $value : self::CENTER;
    }

    /**
     * The justify-content override for a non-centered bar; '' leaves the template's centered default.
     *
     * @return string
     */
    public function justifyContent(): string
    {
        return match ($this->alignment()) {
            self::START => 'flex-start',
            self::END => 'flex-end',
            self::SPLIT => 'flex-end',
            default => '',
        };
    }

    /**
     * Whether the first message stands alone at the start and the rest group at the end.
     *
     * A split bar shows only its first message below lg, so a phone keeps one line.
     *
     * @return bool
     */
    public function isSplit(): bool
    {
        return $this->alignment() === self::SPLIT;
    }
}
