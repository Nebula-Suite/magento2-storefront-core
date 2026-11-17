<?php

declare(strict_types=1);

namespace Nebula\NftCore\Controller\Cart;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Message\ManagerInterface as MessageManager;
use Magento\GiftMessage\Model\GiftMessageManager;
use Psr\Log\LoggerInterface;

/**
 * Nebula NFT — saves the cart's order-level gift message.
 *
 * The stock cart gift message saved through Knockout -> REST, which the NFT
 * base-layout reset removed along with the cart's KO blocks. This first-class
 * endpoint lets the NFT cart's native gift-options form post the message; it
 * reads the legacy `giftmessage[quote][<id>]` field names and hands them to the
 * vendor GiftMessageManager (which persists the gift_message row and links it
 * to the quote), then redirects back to the cart.
 *
 * CSRF is covered by the framework's default form-key validation; the form
 * renders the cart form key. Only the order-level (`quote`) message is handled
 * here — per-item gift messages are out of scope for this cart surface.
 */
class GiftMessage implements HttpPostActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly ResultFactory $resultFactory,
        private readonly CheckoutSession $checkoutSession,
        private readonly GiftMessageManager $giftMessageManager,
        private readonly MessageManager $messageManager,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): Redirect
    {
        /** @var Redirect $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $redirect->setPath('checkout/cart');

        $quote = $this->checkoutSession->getQuote();
        if (!$quote->getItemsCount()) {
            return $redirect;
        }

        $giftMessages = (array) $this->request->getParam('giftmessage');
        // Forward the order-level ('quote') and/or per-item ('quote_item') payloads;
        // GiftMessageManager::add resolves each type to the quote or its item.
        $payload = [];
        foreach (['quote', 'quote_item'] as $type) {
            if (!empty($giftMessages[$type]) && is_array($giftMessages[$type])) {
                $payload[$type] = $giftMessages[$type];
            }
        }
        if (!$payload) {
            return $redirect;
        }

        try {
            // The manager saves each message and links its id to the quote / item
            // (or clears it when blank).
            $this->giftMessageManager->add($payload, $quote);
            $this->messageManager->addSuccessMessage(__('Gift options updated.'));
        } catch (\Exception $e) {
            $this->logger->error('NFT cart gift message save failed: ' . $e->getMessage());
            $this->messageManager->addErrorMessage(__('We could not save your gift options.'));
        }

        return $redirect;
    }
}
