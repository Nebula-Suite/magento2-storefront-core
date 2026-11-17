<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\ReCaptchaUi\Model\CaptchaTypeResolverInterface;
use Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface;
use Magento\ReCaptchaUi\Model\UiConfigResolverInterface;

/**
 * reCAPTCHA resolution for the NFT theme.
 *
 * The base-layout reset strips Magento's Knockout reCAPTCHA widget (data-bind /
 * <!-- ko --> / text/x-magento-init) and its UI-component-injected api.js, so a
 * protected form would post without a token and the backend validator would
 * reject it. NFT re-adds bot protection with a no-RequireJS shim: this view
 * model resolves, per form, whether reCAPTCHA is on, its type and site key, and
 * the host template renders a hidden g-recaptcha-response input plus data-attrs.
 * The core shim (recaptcha.ts) lazy-loads Google api.js on first interaction and
 * calls grecaptcha.execute() on submit; the backend's existing per-form
 * validation plugins then accept the post unchanged.
 *
 * Resolution goes through Magento's @api interfaces (IsCaptchaEnabled / type /
 * UiConfig resolvers) so it tracks whatever the merchant configures. The
 * interfaces are resolved lazily via the ObjectManager (guarded by
 * ModuleListInterface) so module-nft-core needs no hard dependency on
 * Magento_ReCaptchaUi and self-suppresses cleanly when reCAPTCHA is absent —
 * the same approach Hyva\Theme\ViewModel\ReCaptcha uses. See
 * docs/modules/t4-cluster-captcha.md.
 */
class ReCaptcha implements ArgumentInterface
{
    public const TYPE_V3 = 'recaptcha_v3';

    /** Magento form ids for the NFT-themed host forms (recaptcha_frontend/type_for/<id>). */
    public const FORM_CONTACT = 'contact';
    public const FORM_CUSTOMER_CREATE = 'customer_create';
    public const FORM_CUSTOMER_LOGIN = 'customer_login';
    public const FORM_CUSTOMER_FORGOT_PASSWORD = 'customer_forgot_password';
    public const FORM_NEWSLETTER = 'newsletter';
    public const FORM_PRODUCT_REVIEW = 'product_review';
    public const FORM_SEND_FRIEND = 'sendfriend';
    public const FORM_WISHLIST = 'wishlist';
    public const FORM_PLACE_ORDER = 'place_order';

    public function __construct(
        private readonly ModuleListInterface $moduleList,
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    /** True when reCAPTCHA is enabled (and keyed) for the given form id. */
    public function isEnabled(string $formId): bool
    {
        if (!$this->moduleList->has('Magento_ReCaptchaUi')) {
            return false;
        }

        try {
            return $this->objectManager->get(IsCaptchaEnabledInterface::class)->isCaptchaEnabledFor($formId);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * True only when the form is enabled AND configured for reCAPTCHA v3 — the
     * one type the NFT no-RequireJS shim handles. Host templates gate the shim
     * wiring on this (not on isEnabled), so a form mis-set to 'invisible' or the
     * v2 checkbox does not silently render a v3-only shim that would fail.
     * v2-invisible support is a documented follow-up (see t4-cluster-captcha.md).
     */
    public function isV3(string $formId): bool
    {
        return $this->getType($formId) === self::TYPE_V3;
    }

    /**
     * Attributes that make a form a protected one for the NFT shim (recaptcha.ts), escaped, with a
     * leading space; empty unless the form is on for v3.
     *
     * @param string $formId one of the FORM_ constants
     * @return string
     */
    public function formAttributes(string $formId): string
    {
        if (!$this->isV3($formId)) {
            return '';
        }

        return ' data-nft-recaptcha data-recaptcha-sitekey="'
            . htmlspecialchars($this->getSiteKey($formId), ENT_QUOTES)
            . '" data-recaptcha-action="' . htmlspecialchars($formId, ENT_QUOTES) . '"';
    }

    /** Configured type for the form: 'recaptcha_v3' | 'invisible' | 'recaptcha' | null. */
    public function getType(string $formId): ?string
    {
        if (!$this->isEnabled($formId)) {
            return null;
        }

        try {
            return $this->objectManager->get(CaptchaTypeResolverInterface::class)->getCaptchaTypeFor($formId);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Public site key resolved for whatever type the form uses (empty if none). */
    public function getSiteKey(string $formId): string
    {
        return (string) ($this->rendering($formId)['sitekey'] ?? '');
    }

    /** Badge position for invisible/v3 ('bottomright' | 'bottomleft' | 'inline'). */
    public function getBadgePosition(string $formId): string
    {
        return (string) ($this->rendering($formId)['badge'] ?? '');
    }

    /**
     * Resolved rendering config for a form (sitekey, badge, size, theme, hl), or
     * an empty array when reCAPTCHA is off / unknown for it.
     *
     * @return array<string, mixed>
     */
    private function rendering(string $formId): array
    {
        if (!$this->isEnabled($formId)) {
            return [];
        }

        try {
            return $this->objectManager->get(UiConfigResolverInterface::class)->get($formId)['rendering'] ?? [];
        } catch (\Throwable) {
            return [];
        }
    }
}
