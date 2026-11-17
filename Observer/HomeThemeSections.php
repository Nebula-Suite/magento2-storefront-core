<?php

declare(strict_types=1);

namespace Nebula\NftCore\Observer;

use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\LayoutInterface;
use Nebula\NftCore\Model\Home\ThemeSections;

/**
 * Adds the handle that drops the theme's hero, features and promo from the home page
 * when ThemeSections says they should not render, or the handle that keeps the page to one h1 when the
 * hero stays above content that prints its own.
 *
 * The CMS helper loads the home page before the layout loads, so the shared page
 * model already holds it here. It is injected as a DataObject (see etc/frontend/di.xml)
 * so nft-core takes no Composer dependency on Magento_Cms.
 */
class HomeThemeSections implements ObserverInterface
{
    public function __construct(
        private readonly ThemeSections $themeSections,
        private readonly DataObject $page
    ) {
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        if ($observer->getData('full_action_name') !== 'cms_index_index') {
            return;
        }

        $layout = $observer->getData('layout');
        if (!$layout instanceof LayoutInterface) {
            return;
        }

        $content = (string) $this->page->getData('content');
        if (!$this->themeSections->shouldRender($content)) {
            $layout->getUpdate()->addHandle(ThemeSections::HANDLE_OFF);
        } elseif (ThemeSections::hasOwnH1($content)) {
            $layout->getUpdate()->addHandle(ThemeSections::HANDLE_HERO_H2);
        }
    }
}
