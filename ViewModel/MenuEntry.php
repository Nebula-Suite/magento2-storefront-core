<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\ViewModel;

use Magento\Framework\Escaper;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\StorefrontCore\Model\MediaImageSize;

/**
 * Markup for one menu node, shared by every menu variant (partials/menu-bar.phtml and
 * partials/menu-directory.phtml).
 *
 * A Nebula Menu Manager item can carry an image and a badge (NebulaMenuMapper); those render with
 * the `.nft-menu-*` classes of Nebula_StorefrontPro's module.css, which only a shop with Menu Manager
 * loads. Nebula Storefront's own category tree has neither, so on it every method returns the plain markup.
 */
class MenuEntry implements ArgumentInterface
{
    public function __construct(
        private readonly Escaper $escaper,
        private readonly MediaImageSize $imageSize
    ) {
    }

    /**
     * Whether a node points anywhere.
     *
     * A Nebula `label` node is authored with no target on purpose: it is the type for a heading
     * that only opens a dropdown. Nebula Storefront's own category tree always has a URL.
     *
     * @param array<string, mixed> $node
     * @return bool
     */
    public function hasTarget(array $node): bool
    {
        return trim((string) ($node['url'] ?? '')) !== '';
    }

    /**
     * The opening tag for a node's box: an anchor with its target, `rel` and authored CSS class.
     *
     * A node without a target is not a link, since `href=""` reloads the current page. It is a
     * `<button>` where it must stay reachable to open its children (`$focusable` on a top-level
     * parent) and inert text everywhere else.
     *
     * `$popover` names the popover that button opens. It makes the button the popover's invoker,
     * so a click on it is not light dismiss, and `show` keeps a hover-opened panel open.
     *
     * @param array<string, mixed> $node
     * @param string $class
     * @param bool $focusable
     * @param string $popover the id of the popover a target-less button opens, or ''
     * @return string
     */
    public function open(array $node, string $class, bool $focusable = false, string $popover = ''): string
    {
        $authored = trim((string) ($node['cssClass'] ?? ''));
        $attrs = ' class="' . $this->escaper->escapeHtmlAttr($class)
            . ($authored === '' ? '' : ' ' . $this->escaper->escapeHtmlAttr($authored)) . '"';

        if (!$this->hasTarget($node)) {
            return $focusable && !empty($node['hasChildren'])
                ? '<button type="button"' . $attrs . ($popover === '' ? '' : ' popovertarget="'
                    . $this->escaper->escapeHtmlAttr($popover) . '" popovertargetaction="show"') . '>'
                : '<span' . $attrs . '>';
        }

        return '<a href="' . $this->escaper->escapeUrl((string) $node['url']) . '"' . $attrs
            . (empty($node['openInNew']) ? '' : ' target="_blank" rel="noopener noreferrer"') . '>';
    }

    /**
     * The closing tag for {@see open()}. Same node and same `$focusable`, or the tags disagree.
     *
     * @param array<string, mixed> $node
     * @param bool $focusable
     * @return string
     */
    public function close(array $node, bool $focusable = false): string
    {
        if ($this->hasTarget($node)) {
            return '</a>';
        }

        return $focusable && !empty($node['hasChildren']) ? '</button>' : '</span>';
    }

    /**
     * A box class, plus the entry class that lines up an image and a badge with the label.
     *
     * @param array<string, mixed> $node
     * @param string $class
     * @return string
     */
    public function entryClass(array $node, string $class): string
    {
        return ($node['image'] ?? '') === '' && ($node['badge'] ?? '') === ''
            ? $class
            : $class . ' nft-menu-entry';
    }

    /**
     * A node's label with its badge, escaped. The node's image, when it has one and `$thumb` is
     * set, leads as a small thumbnail.
     *
     * @param array<string, mixed> $node
     * @param bool $thumb
     * @return string
     */
    public function label(array $node, bool $thumb = false): string
    {
        $image = (string) ($node['image'] ?? '');
        $badge = (string) ($node['badge'] ?? '');

        return ($thumb && $image !== '' ? $this->image($image, 'nft-menu-thumb') : '')
            . '<span>' . $this->escaper->escapeHtml((string) ($node['label'] ?? $node['name'] ?? '')) . '</span>'
            . ($badge === '' ? '' : '<span class="nft-menu-badge">' . $this->escaper->escapeHtml($badge) . '</span>');
    }

    /**
     * A node in its box: open tag, label, close tag.
     *
     * @param array<string, mixed> $node
     * @param string $class
     * @param bool $thumb
     * @return string
     */
    public function link(array $node, string $class, bool $thumb = true): string
    {
        return $this->open($node, $this->entryClass($node, $class)) . $this->label($node, $thumb)
            . $this->close($node);
    }

    /**
     * A node's image as a lazy, decorative `<img>`, or '' when it has none.
     *
     * @param array<string, mixed> $node
     * @param string $class
     * @return string
     */
    public function media(array $node, string $class): string
    {
        $image = (string) ($node['image'] ?? '');

        return $image === '' ? '' : $this->image($image, $class);
    }

    /**
     * A child as an image card: its image (or an empty frame, so the row stays even), its label
     * and badge, then its own children as links.
     *
     * @param array<string, mixed> $child
     * @return string
     */
    public function card(array $child): string
    {
        $html = '<div class="nft-menu-card">' . $this->open($child, 'nft-menu-card-link')
            . ($this->media($child, 'nft-menu-card-media')
                ?: '<span class="nft-menu-card-media" aria-hidden="true"></span>')
            . '<span class="nft-menu-card-label">' . $this->label($child) . '</span>'
            . $this->close($child);
        if (!empty($child['children'])) {
            $html .= '<ul class="nft-menu-card-subs">';
            foreach ($child['children'] as $grandchild) {
                $html .= '<li>' . $this->open($grandchild, 'nft-nav-col-sublink') . $this->label($grandchild)
                    . $this->close($grandchild) . '</li>';
            }
            $html .= '</ul>';
        }

        return $html . '</div>';
    }

    /**
     * @param string $src
     * @param string $class
     * @return string
     */
    private function image(string $src, string $class): string
    {
        $size = $this->imageSize->of($src);

        return '<img class="' . $class . '" src="' . $this->escaper->escapeUrl($src) . '" alt=""'
            . ($size ? ' width="' . $size['width'] . '" height="' . $size['height'] . '"' : '')
            . ' loading="lazy" decoding="async">';
    }
}
