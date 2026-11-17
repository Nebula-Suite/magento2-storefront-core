<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Customer\Controller\Account\Logout;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Message\ManagerInterface;
use Nebula\NftCore\Plugin\Customer\LogoutLandsOnHome;
use PHPUnit\Framework\TestCase;

/**
 * Signing out lands on the home page with the success message, not on core's empty logoutSuccess page.
 */
class LogoutLandsOnHomeTest extends TestCase
{
    public function testItRedirectsHomeWithTheSuccessMessage(): void
    {
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects($this->once())
            ->method('addSuccessMessage')
            ->with("You're signed out. Thanks for shopping with us.");
        $redirect = $this->createMock(Redirect::class);
        $redirect->expects($this->once())->method('setPath')->with('/')->willReturnSelf();

        $result = (new LogoutLandsOnHome($messages))->afterExecute($this->createStub(Logout::class), $redirect);

        $this->assertSame($redirect, $result);
    }
}
