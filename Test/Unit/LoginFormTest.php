<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\ViewModel\LoginForm;
use PHPUnit\Framework\TestCase;

/**
 * Copy above the sign in form. Unset settings must render exactly what the template did before
 * they existed: no eyebrow, "Sign In", no lead.
 */
class LoginFormTest extends TestCase
{
    public function testUnsetCopyKeepsTheBuiltInHeadingAndNoEyebrowOrLead(): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn('  ');
        $resolver = new LoginForm($config);

        self::assertSame('', $resolver->eyebrow());
        self::assertSame('Sign In', $resolver->heading());
        self::assertSame('', $resolver->lead());
    }

    public function testCopyIsReadPerSettingFromTheStoreView(): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnMap([
            [LoginForm::XML_EYEBROW, ScopeInterface::SCOPE_STORE, null, ' Your Nebula account '],
            [LoginForm::XML_HEADING, ScopeInterface::SCOPE_STORE, null, 'Welcome back.'],
            [LoginForm::XML_LEAD, ScopeInterface::SCOPE_STORE, null, 'Sign in to see your orders.'],
        ]);
        $resolver = new LoginForm($config);

        self::assertSame('Your Nebula account', $resolver->eyebrow());
        self::assertSame('Welcome back.', $resolver->heading());
        self::assertSame('Sign in to see your orders.', $resolver->lead());
    }
}
