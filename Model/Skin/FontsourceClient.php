<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Skin;

use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\HTTP\Client\CurlFactory;

/**
 * Reads the Fontsource API and the files it points at. The only class that touches the network,
 * so the downloader can be tested against a stub.
 */
class FontsourceClient
{
    private const API = 'https://api.fontsource.org/v1/fonts/';

    private const MAX_REDIRECTS = 3;

    private const FILE_HOST = 'https://cdn.jsdelivr.net/';

    public function __construct(private readonly CurlFactory $curlFactory)
    {
    }

    /**
     * The catalogue entry of a font: its subsets, unicode ranges and the woff2 url of every variant.
     *
     * @param string $id the Fontsource id, the lower case hyphenated family
     * @return array<string,mixed>
     * @throws \RuntimeException when Fontsource does not know the font
     */
    public function metadata(string $id): array
    {
        $data = json_decode($this->get(self::API . rawurlencode($id), self::API), true);
        if (!is_array($data) || !isset($data['variants'])) {
            throw new \RuntimeException(sprintf('Fontsource returned no usable data for "%s".', $id));
        }

        return $data;
    }

    /**
     * The bytes of one font file. Only the Fontsource CDN is fetched, whatever the API returns.
     *
     * @param string $url the woff2 url from `metadata()`
     * @return string
     * @throws \RuntimeException on a foreign host, a non 200 answer or an empty body
     */
    public function file(string $url): string
    {
        if (!str_starts_with($url, self::FILE_HOST)) {
            throw new \RuntimeException('Refusing to download from ' . $url);
        }

        return $this->get($url, self::FILE_HOST);
    }

    /**
     * GET with redirects followed by hand, so every hop must stay on the host the request started on.
     *
     * @param string $url
     * @param string $allowedPrefix the only url prefix a redirect may land on
     * @return string
     * @throws \RuntimeException on a foreign redirect, a non 200 answer or an empty body
     */
    private function get(string $url, string $allowedPrefix): string
    {
        for ($hops = 0; $hops <= self::MAX_REDIRECTS; $hops++) {
            [$status, $headers, $body] = $this->fetch($url);
            if ($status >= 300 && $status < 400) {
                $url = $this->location($headers);
                if (!str_starts_with($url, $allowedPrefix)) {
                    throw new \RuntimeException('Refusing to download from ' . $url);
                }
                continue;
            }

            if ($status !== 200 || $body === '') {
                throw new \RuntimeException(sprintf('GET %s answered %d.', $url, $status));
            }

            return $body;
        }

        throw new \RuntimeException('Too many redirects for ' . $url);
    }

    /**
     * One GET without following redirects.
     *
     * @param string $url
     * @return array{0: int, 1: array<string,string>, 2: string} status, response headers, body
     */
    protected function fetch(string $url): array
    {
        /** @var Curl $curl */
        $curl = $this->curlFactory->create();
        $curl->setOptions([CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 60]);
        $curl->get($url);

        return [$curl->getStatus(), $curl->getHeaders(), $curl->getBody()];
    }

    /**
     * @param array<string,string> $headers
     */
    private function location(array $headers): string
    {
        foreach ($headers as $name => $value) {
            if (strtolower((string) $name) === 'location') {
                return (string) $value;
            }
        }

        return '';
    }
}
