<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Customer\Model\Registration;
use Magento\Customer\Model\Url as CustomerUrl;
use Magento\Framework\UrlInterface;
use Nebula\NftCore\ViewModel\CreateAccountLink;
use PHPUnit\Framework\TestCase;

/**
 * The sign in page's "Create an account" link. Without layout arguments it must follow Magento's
 * registration seam exactly; a layout argument overrides visibility or target.
 */
class CreateAccountLinkTest extends TestCase
{
    /**
     * @param bool $allowed
     * @return CreateAccountLink
     */
    private function link(bool $allowed): CreateAccountLink
    {
        $registration = $this->createStub(Registration::class);
        $registration->method('isAllowed')->willReturn($allowed);
        $customerUrl = $this->createStub(CustomerUrl::class);
        $customerUrl->method('getRegisterUrl')->willReturn('https://shop.test/customer/account/create/');
        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturnCallback(
            static fn(string $route): string => 'https://shop.test/' . $route . '/'
        );

        return new CreateAccountLink($registration, $customerUrl, $urlBuilder);
    }

    public function testDefaultFollowsMagentoRegistration(): void
    {
        self::assertTrue($this->link(true)->isVisible());
        self::assertFalse($this->link(false)->isVisible());
        self::assertSame('https://shop.test/customer/account/create/', $this->link(true)->url());
        self::assertSame('https://shop.test/customer/account/create/', $this->link(true)->url('  '));
    }

    public function testLayoutArgumentOverridesVisibility(): void
    {
        self::assertFalse($this->link(true)->isVisible('false'));
        self::assertFalse($this->link(true)->isVisible('0'));
        self::assertTrue($this->link(false)->isVisible('true'));
        self::assertTrue($this->link(false)->isVisible(true));
    }

    public function testLayoutArgumentOverridesTheTargetRoute(): void
    {
        self::assertSame('https://shop.test/account-request/index/index/', $this->link(true)->url('account-request/index/index'));
    }
}
