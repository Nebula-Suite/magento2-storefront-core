<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\Component\ComponentRegistrarInterface;
use Nebula\NftCore\Console\Command\SkinFontsDownload;
use Nebula\NftCore\Model\Skin\FontDownloader;
use Nebula\NftCore\Model\Skin\Registry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class SkinFontsDownloadTest extends TestCase
{
    public function testWarningsPrintButTheCommandSucceeds(): void
    {
        $registry = $this->createStub(Registry::class);
        $registry->method('get')->willReturn(['fonts' => ['roles' => ['body' => ['download' => []]]]]);
        $registry->method('moduleOf')->willReturn('Vendor_Skin');
        $downloader = $this->createStub(FontDownloader::class);
        $downloader->method('download')->willReturn(['files' => ['a.woff2'], 'skipped' => [], 'warnings' => ['Manrope has no latin 900 normal in woff2.']]);
        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPath')->willReturn('/tmp/skin');

        $tester = new CommandTester(new SkinFontsDownload($registry, $downloader, $registrar));
        $exit = $tester->execute(['skin' => 'x']);

        self::assertSame(0, $exit);
        self::assertStringContainsString('Manrope has no latin 900 normal in woff2.', $tester->getDisplay());
    }
}
