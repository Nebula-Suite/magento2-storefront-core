<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Customer\Model\Customer;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\LoginAsCustomerApi\Api\GetLoggedAsCustomerAdminIdInterface;
use Magento\ReCaptchaUi\Model\CaptchaTypeResolverInterface;
use Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface;
use Magento\ReCaptchaUi\Model\UiConfigResolverInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\ViewModel\LoginAsCustomer;
use Nebula\NftCore\ViewModel\ReCaptcha;

/**
 * The two view models that ask about a module this package does not require.
 *
 * `ReCaptcha` and `LoginAsCustomer` both reach for interfaces that only exist when an optional
 * Magento module is installed, and both do it the same way on purpose: ask `ModuleListInterface`
 * first, resolve through the `ObjectManager` second, and catch `\Throwable` around the call. The
 * pattern is the storefront twin of the `class_exists()` seams `CrossStackSeamTest` guards, and it
 * exists because nft-core must install and render on a store that has neither module.
 *
 * Two properties matter, and neither is visible from a page that works:
 *
 * **The module check has to come before the ObjectManager, not after.** `ObjectManager::get()` on
 * an interface no module provides does not return null — it throws, and on a form page that is a
 * white screen rather than a missing widget. So the tests assert that the object manager is never
 * *asked* when the module is absent, which is a stronger statement than the false it returns.
 *
 * **The catch must swallow, and only downward.** A misconfigured reCAPTCHA resolves to "off", and
 * a form renders without a token — a real cost, but a recoverable one. The opposite failure, a
 * form that renders a v3 shim for a v2 key, posts a token the backend rejects and looks like a
 * broken checkout. That is why `isV3()` is a distinct question from `isEnabled()` and why the
 * type-mismatch cases below are spelled out.
 */
final class OptionalModuleSeamsTest extends TestCase
{
    // ── ReCaptcha ────────────────────────────────────────────────────────────────────────────

    public function testReCaptchaNeverTouchesTheObjectManagerWhenTheModuleIsNotInstalled(): void
    {
        // The point of the ModuleList guard. `get()` on an unprovided interface throws, so a
        // seam that asked first and guarded after would fatal every form on a store without
        // Magento_ReCaptchaUi — which is most stores.
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->never())->method('get');

        $captcha = new ReCaptcha($this->moduleList(false), $objectManager);

        $this->assertFalse($captcha->isEnabled(ReCaptcha::FORM_CONTACT));
        $this->assertNull($captcha->getType(ReCaptcha::FORM_CONTACT));
        $this->assertFalse($captcha->isV3(ReCaptcha::FORM_CONTACT));
        $this->assertSame('', $captcha->getSiteKey(ReCaptcha::FORM_CONTACT));
        $this->assertSame('', $captcha->getBadgePosition(ReCaptcha::FORM_CONTACT));
    }

    public function testReCaptchaAsksTheEnabledResolverForTheFormItWasGiven(): void
    {
        // Per form, not per store: a merchant can protect the contact form and leave the
        // newsletter open, and a seam that ignored the form id would render the shim on both.
        $isEnabled = $this->createMock(IsCaptchaEnabledInterface::class);
        $isEnabled->expects($this->once())
            ->method('isCaptchaEnabledFor')
            ->with(ReCaptcha::FORM_NEWSLETTER)
            ->willReturn(true);

        $captcha = new ReCaptcha($this->moduleList(true), $this->objectManagerFor([
            IsCaptchaEnabledInterface::class => $isEnabled,
        ]));

        $this->assertTrue($captcha->isEnabled(ReCaptcha::FORM_NEWSLETTER));
    }

    #[DataProvider('captchaTypes')]
    public function testOnlyAV3FormGetsTheV3Shim(?string $configuredType, bool $expectedV3): void
    {
        $captcha = new ReCaptcha($this->moduleList(true), $this->objectManagerFor([
            IsCaptchaEnabledInterface::class => $this->enabledResolver(true),
            CaptchaTypeResolverInterface::class => $this->typeResolver($configuredType),
        ]));

        $this->assertSame($expectedV3, $captcha->isV3(ReCaptcha::FORM_CUSTOMER_LOGIN));
        $this->assertSame($configuredType, $captcha->getType(ReCaptcha::FORM_CUSTOMER_LOGIN));
    }

    /**
     * @return array<string, array{0:?string, 1:bool}>
     */
    public static function captchaTypes(): array
    {
        return [
            'v3' => [ReCaptcha::TYPE_V3, true],
            // The two the shim does not implement. Rendering a v3 shim for either posts a token
            // the backend validator rejects, which reads as a broken form rather than as a
            // misconfiguration — the failure this distinction exists to prevent.
            'invisible' => ['invisible', false],
            'the v2 checkbox' => ['recaptcha', false],
            'a type Magento does not resolve' => [null, false],
        ];
    }

    public function testAFormWithCaptchaOffIsNeverAskedForItsTypeOrItsKey(): void
    {
        $typeResolver = $this->createMock(CaptchaTypeResolverInterface::class);
        $typeResolver->expects($this->never())->method('getCaptchaTypeFor');

        $uiConfig = $this->createMock(UiConfigResolverInterface::class);
        $uiConfig->expects($this->never())->method('get');

        $captcha = new ReCaptcha($this->moduleList(true), $this->objectManagerFor([
            IsCaptchaEnabledInterface::class => $this->enabledResolver(false),
            CaptchaTypeResolverInterface::class => $typeResolver,
            UiConfigResolverInterface::class => $uiConfig,
        ]));

        $this->assertNull($captcha->getType(ReCaptcha::FORM_CONTACT));
        $this->assertSame('', $captcha->getSiteKey(ReCaptcha::FORM_CONTACT));
    }

    public function testTheSiteKeyAndBadgeComeOutOfTheRenderingBlockOfTheUiConfig(): void
    {
        $uiConfig = $this->createStub(UiConfigResolverInterface::class);
        $uiConfig->method('get')->willReturn([
            'rendering' => ['sitekey' => '6Lc-test-key', 'badge' => 'bottomleft', 'size' => 'invisible'],
            'validation' => ['minimum_score' => 0.5],
        ]);

        $captcha = new ReCaptcha($this->moduleList(true), $this->objectManagerFor([
            IsCaptchaEnabledInterface::class => $this->enabledResolver(true),
            UiConfigResolverInterface::class => $uiConfig,
        ]));

        $this->assertSame('6Lc-test-key', $captcha->getSiteKey(ReCaptcha::FORM_PLACE_ORDER));
        $this->assertSame('bottomleft', $captcha->getBadgePosition(ReCaptcha::FORM_PLACE_ORDER));
    }

    public function testAResolverThatThrowsLeavesTheFormUnprotectedRatherThanUnrendered(): void
    {
        // A store with the module installed but half-configured throws out of these resolvers.
        // Swallowing is the deliberate trade: the form posts without a token and the backend
        // validator decides, which is recoverable. A fatal on the contact page is not.
        $throwing = $this->createStub(IsCaptchaEnabledInterface::class);
        $throwing->method('isCaptchaEnabledFor')->willThrowException(new \RuntimeException('no key'));

        $captcha = new ReCaptcha($this->moduleList(true), $this->objectManagerFor([
            IsCaptchaEnabledInterface::class => $throwing,
        ]));

        $this->assertFalse($captcha->isEnabled(ReCaptcha::FORM_CONTACT));
        $this->assertSame('', $captcha->getSiteKey(ReCaptcha::FORM_CONTACT));
    }

    // ── LoginAsCustomer ──────────────────────────────────────────────────────────────────────

    public function testTheImpersonationBarNeverTouchesTheObjectManagerWithoutTheModule(): void
    {
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->never())->method('get');

        $notice = new LoginAsCustomer(
            $this->createStub(CustomerSession::class),
            $this->createStub(StoreManagerInterface::class),
            $this->createStub(UrlInterface::class),
            $this->moduleList(false, 'Magento_LoginAsCustomer'),
            $objectManager
        );

        $this->assertFalse($notice->isActive());
    }

    #[DataProvider('impersonationSessions')]
    public function testTheBarShowsOnlyWhenBothAnAdminAndACustomerAreInTheSession(
        int $adminId,
        int $customerId,
        bool $expected,
        string $why
    ): void {
        $notice = new LoginAsCustomer(
            $this->customerSession($customerId),
            $this->createStub(StoreManagerInterface::class),
            $this->createStub(UrlInterface::class),
            $this->moduleList(true, 'Magento_LoginAsCustomer'),
            $this->objectManagerFor([
                GetLoggedAsCustomerAdminIdInterface::class => $this->adminIdResolver($adminId),
            ])
        );

        $this->assertSame($expected, $notice->isActive(), $why);
    }

    /**
     * @return array<string, array{0:int, 1:int, 2:bool, 3:string}>
     */
    public static function impersonationSessions(): array
    {
        return [
            'an admin impersonating a customer' => [7, 42, true, 'the only case the bar belongs on'],
            'no admin behind the session' => [0, 42, false, 'an ordinary logged-in shopper'],
            'an admin id but no customer' => [
                7,
                0,
                false,
                'a stale admin id with no customer is not an impersonation, and a bar naming nobody is worse than none',
            ],
            'neither' => [0, 0, false, 'an anonymous visitor on a cacheable page'],
        ];
    }

    public function testAThrowingImpersonationCheckHidesTheBarInsteadOfBreakingThePage(): void
    {
        $resolver = $this->createStub(GetLoggedAsCustomerAdminIdInterface::class);
        $resolver->method('execute')->willThrowException(new \RuntimeException('session gone'));

        $notice = new LoginAsCustomer(
            $this->customerSession(42),
            $this->createStub(StoreManagerInterface::class),
            $this->createStub(UrlInterface::class),
            $this->moduleList(true, 'Magento_LoginAsCustomer'),
            $this->objectManagerFor([GetLoggedAsCustomerAdminIdInterface::class => $resolver])
        );

        $this->assertFalse($notice->isActive());
    }

    public function testTheNamesDegradeToEmptyStringsSoTheBarRendersWithAGapRatherThanFataling(): void
    {
        $session = $this->createStub(CustomerSession::class);
        $session->method('getCustomer')->willThrowException(new \RuntimeException('no customer'));

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getWebsite')->willThrowException(new \RuntimeException('no website'));

        $notice = new LoginAsCustomer(
            $session,
            $storeManager,
            $this->createStub(UrlInterface::class),
            $this->moduleList(true, 'Magento_LoginAsCustomer'),
            $this->createStub(ObjectManagerInterface::class)
        );

        $this->assertSame('', $notice->getCustomerName());
        $this->assertSame('', $notice->getWebsiteName());
    }

    public function testTheNamesAreReadFromTheSessionAndTheWebsiteWhenTheyAreThere(): void
    {
        $customer = $this->createStub(Customer::class);
        $customer->method('getName')->willReturn('Ada Lovelace');

        $session = $this->createStub(CustomerSession::class);
        $session->method('getCustomer')->willReturn($customer);

        $website = $this->createStub(WebsiteInterface::class);
        $website->method('getName')->willReturn('Main Website');

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getWebsite')->willReturn($website);

        $url = $this->createMock(UrlInterface::class);
        $url->expects($this->once())
            ->method('getUrl')
            ->with('customer/account/logout')
            ->willReturn('https://shop.test/customer/account/logout');

        $notice = new LoginAsCustomer(
            $session,
            $storeManager,
            $url,
            $this->moduleList(true, 'Magento_LoginAsCustomer'),
            $this->createStub(ObjectManagerInterface::class)
        );

        $this->assertSame('Ada Lovelace', $notice->getCustomerName());
        $this->assertSame('Main Website', $notice->getWebsiteName());
        $this->assertSame(
            'https://shop.test/customer/account/logout',
            $notice->getLogoutUrl(),
            'logging the impersonated customer out is what ends the impersonation'
        );
    }

    // ── Doubles ──────────────────────────────────────────────────────────────────────────────

    private function moduleList(bool $has, string $module = 'Magento_ReCaptchaUi'): ModuleListInterface
    {
        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('has')->willReturnCallback(
            static fn (string $name): bool => $has && $name === $module
        );

        return $moduleList;
    }

    /**
     * @param array<class-string, object> $instances
     */
    private function objectManagerFor(array $instances): ObjectManagerInterface
    {
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnCallback(
            static function (string $type) use ($instances): object {
                if (!isset($instances[$type])) {
                    // What a real ObjectManager does with an interface no module provides, and
                    // the reason the ModuleList guard has to come first.
                    throw new \RuntimeException($type . ' is not provided by any installed module');
                }

                return $instances[$type];
            }
        );

        return $objectManager;
    }

    private function enabledResolver(bool $enabled): IsCaptchaEnabledInterface
    {
        $resolver = $this->createStub(IsCaptchaEnabledInterface::class);
        $resolver->method('isCaptchaEnabledFor')->willReturn($enabled);

        return $resolver;
    }

    private function typeResolver(?string $type): CaptchaTypeResolverInterface
    {
        $resolver = $this->createStub(CaptchaTypeResolverInterface::class);
        $resolver->method('getCaptchaTypeFor')->willReturn($type);

        return $resolver;
    }

    private function adminIdResolver(int $adminId): GetLoggedAsCustomerAdminIdInterface
    {
        $resolver = $this->createStub(GetLoggedAsCustomerAdminIdInterface::class);
        $resolver->method('execute')->willReturn($adminId);

        return $resolver;
    }

    private function customerSession(int $customerId): CustomerSession
    {
        $session = $this->createStub(CustomerSession::class);
        $session->method('getCustomerId')->willReturn($customerId);

        return $session;
    }
}
