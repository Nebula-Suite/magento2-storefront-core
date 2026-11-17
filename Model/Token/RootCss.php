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
     * @param array<string, string> $variables `name => value` without the leading `--`
     * @return string the rule, or '' when there is nothing to write
     */
    public function build(array $variables): string
    {
        if ($variables === []) {
            return '';
        }

        $css = PropsBuilder::build($variables, 'tokens.css', writeToFile: false, selector: ':root');

        // Props Builder does not escape. Values are validated per token, but skin manifests feed
        // this too, and the rule is printed inside a <style> element.
        return trim(str_replace('<', '\3C ', $css));
    }
}
