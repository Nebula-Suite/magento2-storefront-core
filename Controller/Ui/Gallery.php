<?php

declare(strict_types=1);

namespace Nebula\NftCore\Controller\Ui;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\State;
use Magento\Framework\Controller\Result\ForwardFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;

/**
 * Component gallery at /nft/ui/gallery: every selection part in every state, rendered from fixtures.
 * Answers only in developer mode; any other mode 404s.
 */
class Gallery implements HttpGetActionInterface
{
    /**
     * @param State $appState
     * @param PageFactory $pageFactory
     * @param ForwardFactory $forwardFactory
     */
    public function __construct(
        private readonly State $appState,
        private readonly PageFactory $pageFactory,
        private readonly ForwardFactory $forwardFactory
    ) {
    }

    /**
     * Render the gallery page, or forward to noroute outside developer mode.
     *
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        if ($this->appState->getMode() !== State::MODE_DEVELOPER) {
            return $this->forwardFactory->create()->forward('noroute');
        }

        $page = $this->pageFactory->create();
        $page->getConfig()->getTitle()->set((string)__('Component gallery'));
        return $page;
    }
}
