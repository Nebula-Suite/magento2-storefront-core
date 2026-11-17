<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\Session\Config\ConfigInterface as SessionConfig;
use Magento\Framework\Validator\Ip as IpValidator;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Configured cookie settings (domain, path, lifetime, secure) for JS that writes
 * cookies. Feeds the #nft-globals island; M3's consent-aware cookie/storage
 * helper reads these so client-set cookies match Magento's scope. Reads the same
 * settings as Magento\Framework\Stdlib\Cookie\PhpCookieManager.
 */
class Cookie implements ArgumentInterface
{
    public function __construct(
        private readonly SessionConfig $sessionConfig,
        private readonly IpValidator $ipValidator
    ) {
    }

    /** Cookie domain, dot-prefixed for host names (not raw IPs) to match Magento. */
    public function getDomain(): string
    {
        $domain = (string) $this->sessionConfig->getCookieDomain();

        if ($this->ipValidator->isValid($domain)) {
            return $domain;
        }
        if ($domain !== '' && $domain[0] !== '.') {
            $domain = '.' . $domain;
        }

        return $domain;
    }

    public function getPath(): string
    {
        return (string) $this->sessionConfig->getCookiePath();
    }

    public function getLifetime(): int
    {
        return (int) $this->sessionConfig->getCookieLifetime();
    }

    public function getSecure(): bool
    {
        return (bool) $this->sessionConfig->getCookieSecure();
    }
}
