<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Resolves a view model from an optional companion package, or null when it
 * cannot be built.
 *
 * A theme layout that names an external class as an `xsi:type="object"`
 * argument dies at argument resolution when the class is missing — a 500 on
 * every page that renders the handle, for a decorative block (#153). The
 * directory convention (`Siteation_X/layout/` applies only when
 * `Siteation_X` is enabled) guards presence of the module that owns the
 * layout, but not presence of a second package the layout reaches into, and
 * not the class surviving a rename inside either package.
 *
 * So layouts inject this always-present resolver instead, and the template
 * asks it for the real view model, treating null as "render nothing". Same
 * shape as the lazy feature-detection in CategoryBanner and Logo.
 *
 * The ObjectManager is used directly and deliberately: the whole point is
 * resolving a class the DI graph may not be able to build, at render time,
 * without taking the page down with it.
 */
class OptionalViewModel implements ArgumentInterface
{
    /** @var array<string, object|null> */
    private array $resolved = [];

    public function __construct(
        private readonly ObjectManagerInterface $objectManager,
    ) {
    }

    /**
     * The shared instance of $class, or null when the class is absent or
     * cannot be constructed.
     *
     * @template T of object
     * @param class-string<T> $class
     * @return T|null
     */
    public function get(string $class): ?object
    {
        if (!array_key_exists($class, $this->resolved)) {
            $instance = null;
            if (class_exists($class)) {
                try {
                    $instance = $this->objectManager->get($class);
                } catch (\Throwable) {
                    $instance = null;
                }
            }
            $this->resolved[$class] = $instance;
        }

        return $this->resolved[$class];
    }
}
