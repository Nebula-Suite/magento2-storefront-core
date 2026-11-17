<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Session;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * The values the account form should show, including after a post that failed.
 *
 * `Customer\Controller\Account\EditPost` stores the whole post in the session and redirects
 * back to the form on every failure path. Reading that post from a block does not work,
 * though, and the reason is worth writing down: `Controller\Account\Edit` consumes it first.
 * It calls `getCustomerFormData(true)`, which **clears** the key, merges the post onto the
 * stored customer and puts the result back as `customer_data`. By the time any block runs,
 * the raw post is gone and the merged customer is the only record of what was typed.
 *
 * So this reads `customer_data`. `Block\Account\Dashboard::getCustomer()` does not: it goes
 * to the repository, which is why the stock Luma form comes back showing the address the
 * shopper was trying to move away from.
 *
 * **What cannot be restored.** `change_password` is not a customer attribute, so the merge
 * drops it and no block can know the box was ticked. Magento's own form has the same hole.
 * It matters less than it reads: after a failed combined change the address still differs
 * from the stored one, so the challenge is open and only the tick has to be repeated.
 */
class CustomerFormData implements ArgumentInterface
{
    public function __construct(private readonly Session $customerSession)
    {
    }

    /**
     * The value to render for a field.
     *
     * @param string $key the input's name
     * @param string $fallback the stored value, used when the session has nothing usable
     */
    public function value(string $key, string $fallback = ''): string
    {
        $customer = $this->restored();

        if ($customer === null) {
            return $fallback;
        }

        $value = match ($key) {
            'email' => $customer->getEmail(),
            'firstname' => $customer->getFirstname(),
            'lastname' => $customer->getLastname(),
            default => null,
        };

        return is_string($value) && $value !== '' ? $value : $fallback;
    }

    /**
     * The customer the edit controller assembled for this request, if it is this customer's.
     *
     * The id check is the guard against a stale session: `customer_data` is written by the
     * edit action and never cleared, so a block rendered under any other action could
     * otherwise show a previous visit's values, or another account's after a switch.
     */
    private function restored(): ?CustomerInterface
    {
        $data = $this->customerSession->getCustomerData();

        if (!$data instanceof CustomerInterface) {
            return null;
        }

        return (int) $data->getId() === (int) $this->customerSession->getCustomerId() ? $data : null;
    }
}
