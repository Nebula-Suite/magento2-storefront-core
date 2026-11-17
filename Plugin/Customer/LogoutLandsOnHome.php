<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\Customer;

use Magento\Customer\Controller\Account\Logout;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Message\ManagerInterface;

/**
 * Sends a signed out customer to the home page with a success message instead of core's
 * empty logoutSuccess page. The header reset is not done here: the customerData store
 * wipes its cache when the page's isLoggedIn flag changes (see skills/nft-customer-data).
 */
class LogoutLandsOnHome
{
    public function __construct(private readonly ManagerInterface $messageManager)
    {
    }

    /**
     * @param Logout $subject
     * @param Redirect $result
     * @return Redirect
     */
    public function afterExecute(Logout $subject, Redirect $result): Redirect
    {
        $this->messageManager->addSuccessMessage((string) __("You're signed out. Thanks for shopping with us."));

        return $result->setPath('/');
    }
}
