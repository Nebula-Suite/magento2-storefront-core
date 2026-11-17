<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Customer\Model\Registration;
use Magento\Customer\Model\Url as CustomerUrl;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * The "Create an account" link on the sign in page.
 *
 * Follows Magento's own seams by default: Registration::isAllowed() decides whether it shows and
 * Customer\Model\Url::getRegisterUrl() where it points, so a module that closes registration with a
 * plugin (as Magento's B2B does) hides it too. A layout argument on the login block overrides
 * either one without a template override: `create_account_visible` (boolean) and
 * `create_account_route` (route path, such as `account-request/index/index`). On the NFT theme
 * the layout strip drops those arguments unless the module keeps `customer_form_login` for its
 * customer_account_login.xml in StripRules keptBlocks.
 */
class CreateAccountLink implements ArgumentInterface
{
    public function __construct(
        private readonly Registration $registration,
        private readonly CustomerUrl $customerUrl,
        private readonly UrlInterface $urlBuilder
    ) {
    }

    /**
     * Whether the link renders: the layout override when one is set, else Magento's registration seam.
     *
     * @param mixed $override Block data `create_account_visible`; null when the layout sets none
     * @return bool
     */
    public function isVisible(mixed $override = null): bool
    {
        if ($override !== null) {
            return filter_var($override, FILTER_VALIDATE_BOOLEAN);
        }

        return (bool) $this->registration->isAllowed();
    }

    /**
     * Link target: the layout's route when one is set, else Magento's registration URL.
     *
     * @param mixed $route Block data `create_account_route`; null or empty when the layout sets none
     * @return string
     */
    public function url(mixed $route = null): string
    {
        $route = trim((string) $route);

        return $route !== '' ? $this->urlBuilder->getUrl($route) : $this->customerUrl->getRegisterUrl();
    }
}
