<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Token;

use Fylgja\PropsBuilder\PropsBuilder;

/**
 * Writes custom properties as one `:root` rule with Fylgja's Props Builder.
 */
class RootCss
{
    /**
     * Props Builder drops a trailing `-default` from a name (`--x-default` would become `--x`).
     * The name is written with this suffix instead and restored after.
     */
    private const DEFAULT_GUARD = 'zzkeep';

    /**
     * @param array<string, string> $variables `name => value` without the leading `--`
     * @return string the rule, or '' when there is nothing to write
     */
    public function build(array $variables): string
    {
        if ($variables === []) {
            return '';
        }

        $props = [];
        foreach ($variables as $name => $value) {
            $props[str_ends_with($name, '-default') ? $name . self::DEFAULT_GUARD : $name] = $value;
        }

        $css = PropsBuilder::build($props, 'tokens.css', writeToFile: false, selector: ':root');
        $css = str_replace('-default' . self::DEFAULT_GUARD . ':', '-default:', $css);

        // Props Builder does not escape. Values are validated per token, but skin manifests feed
        // this too, and the rule is printed inside a <style> element.
        return trim(str_replace('<', '\3C ', $css));
    }
}
