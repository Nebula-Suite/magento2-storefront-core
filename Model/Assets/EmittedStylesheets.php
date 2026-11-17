<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Assets;

/**
 * Which stylesheets this request has already decided about.
 *
 * A Vite entry can be requested by more than one template on a page — `ts/catalog.ts` is emitted
 * by four of them, and a category page carrying a product widget reaches two at once. The script
 * tag tolerates that (the bundle sets a `__nft*Ready` guard and the second run is a no-op), but a
 * second `<link>` to the same stylesheet is a duplicate download and a second cascade entry for
 * rules that are supposed to appear once.
 *
 * Each block that emits stylesheets is a separate instance, created per template through
 * `getLayout()->createBlock()`, so the log cannot live in the block. It lives here, shared for the
 * request, and every emitter claims before it prints.
 *
 * `Assets::stylesheets()` links the core entry's CSS in the head, and root.phtml requests the same
 * entry again at the end of the body for its script tag. The claim is what keeps that second
 * request from linking the stylesheet twice.
 */
class EmittedStylesheets
{
    /** @var array<string, true> theme-relative path => claimed */
    private array $claimed = [];

    /**
     * Take the paths nobody has claimed yet, and record them as claimed.
     *
     * @param string[] $paths theme-relative stylesheet paths
     * @return string[] the subset the caller is now responsible for, in the order given
     */
    public function claim(array $paths): array
    {
        $fresh = [];

        foreach ($paths as $path) {
            if (!isset($this->claimed[$path])) {
                $this->claimed[$path] = true;
                $fresh[] = $path;
            }
        }

        return $fresh;
    }
}
