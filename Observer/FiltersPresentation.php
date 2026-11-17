<?php

declare(strict_types=1);

namespace Nebula\NftCore\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Page\Config as PageConfig;
use Nebula\NftCore\Model\FiltersPresentation as Presentation;

/**
 * Adds the off-canvas filters handle to a layered page when the filters resolve to the panel.
 *
 * Layout XML cannot branch on config, so the handle carries the move: it takes the filters out
 * of `sidebar.main` and puts their Filter button on the toolbar row. The controller has set the
 * page's own layout (a category's Layout field) before the layout loads, so it is readable here.
 */
class FiltersPresentation implements ObserverInterface
{
    /**
     * @param Presentation $presentation
     * @param PageConfig $pageConfig
     * @param array<string, string> $offcanvasHandles layered page handle => its off-canvas handle
     */
    public function __construct(
        private readonly Presentation $presentation,
        private readonly PageConfig $pageConfig,
        private readonly array $offcanvasHandles = []
    ) {
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $layout = $observer->getData('layout');
        if (!$layout instanceof LayoutInterface) {
            return;
        }

        $update = $layout->getUpdate();
        $handles = array_intersect_key($this->offcanvasHandles, array_flip($update->getHandles()));
        if (
            $handles === []
            || $this->presentation->resolve((string) $this->pageConfig->getPageLayout()) !== Presentation::OFFCANVAS
        ) {
            return;
        }

        foreach ($handles as $handle) {
            $update->addHandle($handle);
        }
    }
}
