<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel\Ui;

use Magento\Framework\View\Asset\Repository;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Fixture data for the component gallery: one section per selection part, each with a case per state.
 * Every case is the plain data array its partial takes, so the gallery shows exactly what a caller passes.
 */
class GalleryFixtures implements ArgumentInterface
{
    /**
     * @param Repository $assets
     */
    public function __construct(
        private readonly Repository $assets
    ) {
    }

    /**
     * Gallery sections in render order.
     *
     * @return array<int, array{id: string, title: string, template: string, list?: string, cases: array<int, array{label: string, data: array<string, mixed>}>}>
     */
    public function getSections(): array
    {
        return [
            [
                'id' => 'choice-tile',
                'title' => (string)__('Choice tile'),
                'template' => 'Nebula_NftCore::ui/choice.phtml',
                'cases' => [
                    ['label' => 'rest', 'data' => $this->choice('tile-rest', (string)__('Aluminium frame'), ['delta' => $this->delta('+€40.00', 'plus')])],
                    ['label' => 'selected', 'data' => $this->choice('tile-selected', (string)__('Carbon frame'), ['checked' => true, 'delta' => $this->delta('', 'zero', true)])],
                    ['label' => 'media', 'data' => $this->choice('tile-media', (string)__('Trail wheels'), ['media' => $this->media(), 'delta' => $this->delta('+€120.00', 'plus')])],
                    ['label' => 'checkbox', 'data' => $this->choice('tile-checkbox', (string)__('Mudguards'), ['type' => 'checkbox', 'checked' => true])],
                    ['label' => 'blocked', 'data' => $this->choice('tile-blocked', (string)__('Steel frame'), [
                        'status' => 'blocked', 'locked' => true, 'badge' => ['tone' => 'blocked', 'label' => (string)__('Unavailable'), 'icon' => ''],
                        'resolveUrl' => '#choice-tile',
                        'reason' => (string)__('Does not fit the chosen wheels.'),
                        'conflictHint' => (string)__('To enable this, change your Wheels selection.'),
                    ])],
                    ['label' => 'forced', 'data' => $this->choice('tile-forced', (string)__('Disc brakes'), [
                        'status' => 'forced', 'locked' => true, 'checked' => true,
                        'badge' => ['tone' => 'forced', 'label' => (string)__('Included'), 'icon' => 'lock'],
                        'reason' => (string)__('Included because you chose Electronic shifting.'),
                    ])],
                ],
            ],
            [
                'id' => 'swatch',
                'title' => (string)__('Colour swatch'),
                'template' => 'Nebula_NftCore::ui/choice.phtml',
                'cases' => [
                    ['label' => 'rest', 'data' => $this->choice('swatch-rest', (string)__('Forest green'), ['variant' => 'swatch', 'swatch' => ['kind' => 'colour', 'value' => 'seagreen']])],
                    ['label' => 'selected', 'data' => $this->choice('swatch-selected', (string)__('Signal red'), ['variant' => 'swatch', 'checked' => true, 'swatch' => ['kind' => 'colour', 'value' => 'firebrick']])],
                    ['label' => 'image', 'data' => $this->choice('swatch-image', (string)__('Meadow print'), ['variant' => 'swatch', 'swatch' => ['kind' => 'image', 'value' => $this->media()['src']]])],
                    ['label' => 'blocked', 'data' => $this->choice('swatch-blocked', (string)__('Matte black'), [
                        'variant' => 'swatch', 'status' => 'blocked', 'locked' => true, 'badge' => ['tone' => 'blocked', 'label' => (string)__('Unavailable'), 'icon' => ''],
                        'swatch' => ['kind' => 'colour', 'value' => 'black'],
                    ])],
                ],
            ],
            [
                'id' => 'segment',
                'title' => (string)__('Segmented choice'),
                'template' => 'Nebula_NftCore::ui/choice.phtml',
                'cases' => [
                    ['label' => 'rest', 'data' => $this->choice('segment-rest', (string)__('Medium'), ['variant' => 'segment'])],
                    ['label' => 'selected', 'data' => $this->choice('segment-selected', (string)__('Large'), ['variant' => 'segment', 'checked' => true])],
                    ['label' => 'blocked', 'data' => $this->choice('segment-blocked', (string)__('XL'), [
                        'variant' => 'segment', 'status' => 'blocked', 'locked' => true,
                        'reason' => (string)__('Out of stock'),
                    ])],
                ],
            ],
            [
                'id' => 'section-heading',
                'title' => (string)__('Section heading with state'),
                'template' => 'Nebula_NftCore::ui/section-tick.phtml',
                'list' => 'c-steps-list',
                'cases' => [
                    ['label' => 'done', 'data' => ['title' => (string)__('Frame'), 'state' => 'done', 'href' => '#section-heading', 'summary' => (string)__('Steel, Large')]],
                    ['label' => 'current', 'data' => ['title' => (string)__('Wheels'), 'state' => 'current', 'href' => '#section-heading']],
                    ['label' => 'todo', 'data' => ['title' => (string)__('Extras'), 'state' => 'todo', 'href' => '#section-heading']],
                ],
            ],
            [
                'id' => 'step-flow',
                'title' => (string)__('Step flow'),
                'template' => 'Nebula_NftCore::ui/step-flow.phtml',
                'cases' => [
                    ['label' => 'three steps', 'data' => [
                        'id' => 'gallery-flow',
                        'label' => (string)__('Choose your set'),
                        'finish' => ['label' => (string)__('Your set'), 'href' => '#step-flow'],
                        'steps' => [
                            ['id' => 'gallery-step-frame', 'title' => (string)__('Frame'), 'state' => 'done', 'summary' => (string)__('Carbon, Large'), 'note' => (string)__('required, pick one'), 'html' => '<p>' . (string)__('Frame choices render here.') . '</p>'],
                            ['id' => 'gallery-step-wheels', 'title' => (string)__('Wheels'), 'state' => 'current', 'note' => (string)__('required, pick one'), 'html' => '<p>' . (string)__('Wheel choices render here.') . '</p>'],
                            ['id' => 'gallery-step-extras', 'title' => (string)__('Extras'), 'state' => 'todo', 'note' => (string)__('optional, pick any'), 'html' => '<p>' . (string)__('Extras render here.') . '</p>'],
                        ],
                    ]],
                ],
            ],
            [
                'id' => 'buy-bar',
                'title' => (string)__('Buy bar'),
                'template' => 'Nebula_NftCore::ui/buy-bar.phtml',
                'cases' => [
                    ['label' => 'incomplete', 'data' => [
                        'total' => '€1,240.00',
                        'status' => (string)__('1 required choice left'),
                        'summaryHref' => '#step-flow',
                        'summaryLabel' => (string)__('Review your choices'),
                        'action' => '<button type="button" class="btn" disabled aria-disabled="true">' . (string)__('Add to Cart') . '</button>',
                    ]],
                    ['label' => 'complete', 'data' => [
                        'total' => '€1,360.00',
                        'status' => (string)__('All required choices made'),
                        'summaryHref' => '#step-flow',
                        'action' => '<button type="button" class="btn">' . (string)__('Add to Cart') . '</button>',
                    ]],
                ],
            ],
            [
                'id' => 'status',
                'title' => (string)__('Status badge'),
                'template' => 'Nebula_NftCore::ui/status.phtml',
                'cases' => [
                    ['label' => 'blocked', 'data' => ['tone' => 'blocked', 'label' => (string)__('Unavailable')]],
                    ['label' => 'forced', 'data' => ['tone' => 'forced', 'label' => (string)__('Included'), 'icon' => 'lock']],
                    ['label' => 'included', 'data' => ['tone' => 'included', 'label' => (string)__('Included')]],
                    ['label' => 'valid', 'data' => ['tone' => 'valid', 'label' => (string)__('Ready'), 'icon' => 'check']],
                    ['label' => 'conflict', 'data' => ['tone' => 'conflict', 'label' => (string)__('Conflict')]],
                    ['label' => 'info', 'data' => ['tone' => 'info', 'label' => (string)__('New')]],
                ],
            ],
            [
                'id' => 'notice',
                'title' => (string)__('Notice line'),
                'template' => 'Nebula_NftCore::ui/notice.phtml',
                'cases' => [
                    ['label' => 'forced', 'data' => ['tone' => 'forced', 'text' => (string)__('Included because you chose Electronic shifting.')]],
                    ['label' => 'info', 'data' => ['tone' => 'info', 'text' => (string)__('Frame sizes follow the rider height you entered.')]],
                    ['label' => 'valid', 'data' => ['tone' => 'valid', 'text' => (string)__('Every choice fits.')]],
                    ['label' => 'error', 'data' => [
                        'tone' => 'error',
                        'text' => (string)__('This wheel does not fit the chosen frame.'),
                        'action' => ['label' => (string)__('Make this work'), 'url' => '#notice'],
                    ]],
                ],
            ],
            [
                'id' => 'price-line',
                'title' => (string)__('Price line'),
                'template' => 'Nebula_NftCore::ui/delta.phtml',
                'cases' => [
                    ['label' => 'plus', 'data' => ['amount' => '€40.00', 'sign' => 'plus', 'current' => false]],
                    ['label' => 'minus', 'data' => ['amount' => '€40.00', 'sign' => 'minus', 'current' => false]],
                    ['label' => 'zero', 'data' => ['amount' => '€0.00', 'sign' => 'zero', 'current' => false]],
                    ['label' => 'current', 'data' => ['amount' => '', 'sign' => 'zero', 'current' => true]],
                ],
            ],
        ];
    }

    /**
     * One option as a caller hands it to the choice partial, with the gallery's own input name.
     *
     * @param string $id detail id suffix, unique per case
     * @param string $label
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function choice(string $id, string $label, array $overrides = []): array
    {
        return $overrides + [
            'name' => 'gallery-' . $id,
            'value' => $id,
            'type' => 'radio',
            'variant' => 'tile',
            'label' => $label,
            'status' => '',
            'checked' => false,
            'locked' => false,
            'delta' => [],
            'badge' => null,
            'reason' => '',
            'conflictHint' => '',
            'resolveUrl' => '',
            'detailId' => 'gallery-reason-' . $id,
            'media' => null,
            'swatch' => null,
        ];
    }

    /**
     * @param string $text
     * @param string $sign plus, minus or zero
     * @param bool $current
     * @return array{text: string, sign: string, current: bool, ariaLabel: string}
     */
    private function delta(string $text, string $sign, bool $current = false): array
    {
        return ['text' => $text, 'sign' => $sign, 'current' => $current, 'ariaLabel' => ''];
    }

    /**
     * @return array{src: string, alt: string, width: int, height: int}
     */
    private function media(): array
    {
        return [
            'src' => $this->assets->getUrl('Nebula_NftCore::images/gallery-option.svg'),
            'alt' => '',
            'width' => 160,
            'height' => 120,
        ];
    }
}
