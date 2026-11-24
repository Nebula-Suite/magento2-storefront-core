<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Skin;

use Fylgja\FontsProvider\FontsProvider;
use Fylgja\FontsProvider\Http\Fetcher;
use Fylgja\FontsProvider\Http\Psr18Fetcher;
use Fylgja\FontsProvider\Storage\LocalStorage;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;

/**
 * Builds the fonts provider for one fonts folder, on Magento's Guzzle client unless a fetcher is
 * given. The only place the font pipeline reaches the network.
 */
class FontsProviderFactory
{
    private const TIMEOUT = 60;

    /**
     * @param Fetcher|null $fetcher replaces the Guzzle fetcher, for tests
     */
    public function __construct(private readonly ?Fetcher $fetcher = null)
    {
    }

    /**
     * @param string $fontDir absolute path of the folder the font files are written to
     * @return FontsProvider
     */
    public function create(string $fontDir): FontsProvider
    {
        return new FontsProvider(
            new LocalStorage($fontDir),
            $this->fetcher ?? new Psr18Fetcher(new Client(['timeout' => self::TIMEOUT]), new HttpFactory())
        );
    }
}
