<?php

declare(strict_types=1);

namespace Nebula\NftCore\Controller\Order;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Message\ManagerInterface as MessageManager;
use Magento\OrderCancellation\Model\CancelOrder;
use Magento\OrderCancellationUi\ViewModel\Config as CancellationConfig;
use Magento\Sales\Api\OrderRepositoryInterface;
use Psr\Log\LoggerInterface;

/**
 * Nebula NFT — cancels a customer order.
 *
 * The stock cancel UI submitted a GraphQL `cancelOrder` mutation from a Knockout
 * modal (both removed by the NFT reset / native-first rule). This first-class
 * endpoint reproduces the logged-in resolver's path server-side: verify the
 * order belongs to the session customer, re-check it is cancellable
 * (OrderCancellationUi\ViewModel\Config — config gate + order state), validate
 * the reason against the configured list, then call the same
 * OrderCancellation\Model\CancelOrder service. Redirects back to the order with
 * a success/error message. CSRF via the framework's default form-key check.
 */
class Cancel implements HttpPostActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly ResultFactory $resultFactory,
        private readonly CustomerSession $customerSession,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly CancelOrder $cancelOrder,
        private readonly CancellationConfig $cancellationConfig,
        private readonly MessageManager $messageManager,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): Redirect
    {
        /** @var Redirect $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);

        if (!$this->customerSession->isLoggedIn()) {
            $redirect->setPath('customer/account/login');
            return $redirect;
        }

        $orderId = (int) $this->request->getParam('order_id');
        $reason = trim((string) $this->request->getParam('reason'));
        $redirect->setPath('sales/order/view', ['order_id' => $orderId]);

        try {
            $order = $this->orderRepository->get($orderId);

            if ((int) $order->getCustomerId() !== (int) $this->customerSession->getCustomerId()) {
                $this->messageManager->addErrorMessage(__('You are not allowed to cancel this order.'));
                $redirect->setPath('sales/order/history');
                return $redirect;
            }

            if (!$this->cancellationConfig->canCancel($orderId)) {
                $this->messageManager->addErrorMessage(__('This order can no longer be cancelled.'));
                return $redirect;
            }

            if ($reason === '' || !in_array($reason, $this->cancellationConfig->getCancellationReasons($orderId), true)) {
                $this->messageManager->addErrorMessage(__('Please choose a valid cancellation reason.'));
                return $redirect;
            }

            $this->cancelOrder->execute($order, $reason);
            $this->messageManager->addSuccessMessage(__('Your order has been cancelled.'));
        } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
            $this->messageManager->addErrorMessage(__('We could not find that order.'));
            $redirect->setPath('sales/order/history');
        } catch (\Exception $e) {
            $this->logger->error('NFT order cancel failed: ' . $e->getMessage());
            $this->messageManager->addErrorMessage(__('We could not cancel your order. Please try again.'));
        }

        return $redirect;
    }
}
