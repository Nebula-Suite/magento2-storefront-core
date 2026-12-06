<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Response\Http;
use Nebula\NftCore\Model\ActiveTheme;
use Nebula\NftCore\Plugin\Response\BfcacheHeaders;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Storable NFT pages lose `no-store`; everything else keeps what core set.
 */
class BfcacheHeadersTest extends TestCase
{
    private const NO_STORE = 'no-store, no-cache, must-revalidate, max-age=0';

    private const PATCHED = 'no-cache, must-revalidate, max-age=0';

    /**
     * @return array<string, array{string|null, string, bool, bool|null, string}>
     */
    public static function cases(): array
    {
        $public = 'public, max-age=86400, s-maxage=86400';

        return [
            'storable NFT page drops no-store' => [$public, self::NO_STORE, true, true, self::PATCHED],
            'uncacheable page keeps no-store' => [null, self::NO_STORE, true, true, self::NO_STORE],
            'private page keeps no-store' => ['private, max-age=0', self::NO_STORE, true, true, self::NO_STORE],
            'switch off keeps no-store' => [$public, self::NO_STORE, false, true, self::NO_STORE],
            'other theme keeps no-store' => [$public, self::NO_STORE, true, false, self::NO_STORE],
            'unknown theme keeps no-store' => [$public, self::NO_STORE, true, null, self::NO_STORE],
            'core with the fix is left alone' => [$public, self::PATCHED, true, true, self::PATCHED],
        ];
    }

    #[DataProvider('cases')]
    public function testCacheControlAfterNoCacheHeaders(
        ?string $before,
        string $coreSets,
        bool $enabled,
        ?bool $isNft,
        string $expected
    ): void {
        $response = $this->response($before);
        $plugin = $this->plugin($enabled, $isNft);

        $plugin->beforeSetNoCacheHeaders($response);
        $response->setHeader('cache-control', $coreSets, true);
        $plugin->afterSetNoCacheHeaders($response, null);

        $this->assertSame(
            str_contains($expected, 'no-store'),
            str_contains($response->getHeader('Cache-Control')->getFieldValue(), 'no-store')
        );
    }

    public function testSecondCallAfterStoringKeepsNoStore(): void
    {
        $response = $this->response('public, max-age=86400, s-maxage=86400');
        $plugin = $this->plugin(true, true);

        $plugin->beforeSetNoCacheHeaders($response);
        $response->setHeader('cache-control', self::NO_STORE, true);
        $plugin->afterSetNoCacheHeaders($response, null);

        // A later call, such as a vary cookie mismatch on send, sees no public s-maxage any more.
        $plugin->beforeSetNoCacheHeaders($response);
        $response->setHeader('cache-control', self::NO_STORE, true);
        $plugin->afterSetNoCacheHeaders($response, null);

        $this->assertStringContainsString('no-store', $response->getHeader('Cache-Control')->getFieldValue());
    }

    /**
     * @param string|null $cacheControl
     * @return Http
     */
    private function response(?string $cacheControl): Http
    {
        $headers = new \Laminas\Http\Headers();
        if ($cacheControl !== null) {
            $headers->addHeaderLine('Cache-Control', $cacheControl);
        }
        $response = (new \ReflectionClass(Http::class))->newInstanceWithoutConstructor();
        $response->setHeaders($headers);

        return $response;
    }

    /**
     * @param bool $enabled
     * @param bool|null $isNft
     * @return BfcacheHeaders
     */
    private function plugin(bool $enabled, ?bool $isNft): BfcacheHeaders
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn($enabled);
        $theme = $this->createStub(ActiveTheme::class);
        $theme->method('isNft')->willReturn($isNft);

        return new BfcacheHeaders($config, $theme);
    }
}
