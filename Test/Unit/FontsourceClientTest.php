<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\NftCore\Model\Skin\FontsourceClient;
use PHPUnit\Framework\TestCase;

/**
 * Drives the client with scripted curl answers, so redirect handling is tested without a network.
 */
class FontsourceClientTest extends TestCase
{
    private const FILE = 'https://cdn.jsdelivr.net/fontsource/fonts/manrope@latest/latin-400-normal.woff2';

    public function testARedirectInsideTheCdnIsFollowed(): void
    {
        $client = $this->client([
            [302, ['Location' => 'https://cdn.jsdelivr.net/moved.woff2'], ''],
            [200, [], 'bytes'],
        ], $requested);

        self::assertSame('bytes', $client->file(self::FILE));
        self::assertSame([self::FILE, 'https://cdn.jsdelivr.net/moved.woff2'], $requested->getArrayCopy());
    }

    public function testARedirectToAnotherHostIsRefused(): void
    {
        $client = $this->client([[301, ['location' => 'https://evil.example/font.woff2'], '']], $requested);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Refusing to download from https://evil.example/font.woff2');
        try {
            $client->file(self::FILE);
        } finally {
            self::assertSame([self::FILE], $requested->getArrayCopy());
        }
    }

    public function testTheApiMayNotRedirectToTheCdn(): void
    {
        $client = $this->client([[302, ['Location' => self::FILE], '']], $requested);

        $this->expectException(\RuntimeException::class);
        $client->metadata('manrope');
    }

    /**
     * @param array<int,array{0:int,1:array<string,string>,2:string}> $answers status, headers, body per request
     * @param \ArrayObject<int,string> $requested receives the urls asked for
     */
    private function client(array $answers, ?\ArrayObject &$requested): FontsourceClient
    {
        $requested = new \ArrayObject();

        return new class ($answers, $requested) extends FontsourceClient {
            /**
             * @param array<int,array{0:int,1:array<string,string>,2:string}> $answers
             * @param \ArrayObject<int,string> $requested
             */
            public function __construct(private array $answers, private readonly \ArrayObject $requested)
            {
            }

            protected function fetch(string $url): array
            {
                $this->requested->append($url);

                return array_shift($this->answers);
            }
        };
    }
}
