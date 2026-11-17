<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Css;

/**
 * A URL as a CSS url() value. Characters that could close the string or the function are percent encoded.
 */
class CssUrl implements \Stringable
{
    private const ENCODE = [
        '"' => '%22',
        "'" => '%27',
        '(' => '%28',
        ')' => '%29',
        '\\' => '%5C',
        ' ' => '%20',
        "\n" => '',
        "\r" => '',
        "\t" => '',
        "\f" => '',
    ];

    /**
     * @param string $url
     */
    public function __construct(private readonly string $url)
    {
    }

    /**
     * @return string e.g. url("https://example.com/swatch.png")
     */
    public function __toString(): string
    {
        return 'url("' . strtr(trim($this->url), self::ENCODE) . '")';
    }
}
