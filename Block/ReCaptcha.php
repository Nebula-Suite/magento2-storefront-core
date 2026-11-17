<?php

declare(strict_types=1);

namespace Nebula\NftCore\Block;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Nebula\NftCore\ViewModel\ReCaptcha as ReCaptchaViewModel;

/**
 * Thin DI holder exposing the reCAPTCHA view model to templates that have no
 * layout-argument hook (notably the footer newsletter partial, which is rendered
 * through the Partial renderer rather than a layout block). Block-backed forms
 * receive the view model via a layout <argument> instead. See
 * docs/modules/t4-cluster-captcha.md.
 */
class ReCaptcha extends Template
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly ReCaptchaViewModel $viewModel,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getViewModel(): ReCaptchaViewModel
    {
        return $this->viewModel;
    }
}
