<?php

/**
 * The classes Magento GENERATES at `setup:di:compile`, for this package's tests.
 *
 * None of them is shipped in any package. The compiler writes them into `generated/code/` — one
 * `*Factory` per type that is injected as one — so a unit harness, which has no compiler and no
 * generated directory, cannot even construct a class that type-hints one.
 *
 * `Navigation` type-hints the category collection factory, which is why it is here.
 *
 * DELIBERATELY A SECOND COPY of the same shape as
 * `packages/magento2-checkout/Test/Unit/_files/generated-code.php`, rather than a require across
 * packages. magento2-checkout is standalone by design — no Siteation dependency, in either
 * direction, and a CI job enforces it — so a test in nft-core reaching into its files would make
 * the checkout package a test-time dependency of this one. The duplication is four lines; the
 * coupling would be a rule.
 *
 * Every declaration is guarded, so an environment that DOES have the generated code — a full
 * install, or a harness that learns to compile — keeps its own and this file does nothing.
 */

declare(strict_types=1);

$declare = static function (string $fqcn, string $namespace, string $code): void {
    if (!class_exists($fqcn, false) && !interface_exists($fqcn, false)) {
        // phpcs:ignore Squiz.PHP.Eval.Discouraged
        eval('namespace ' . $namespace . '; ' . $code);
    }
};

$declare(
    \Magento\Catalog\Model\ResourceModel\Category\CollectionFactory::class,
    'Magento\\Catalog\\Model\\ResourceModel\\Category',
    'class CollectionFactory {'
    . ' public function create(array $data = []): Collection { throw new \LogicException("stub"); } }'
);

// SameCategory type-hints the product collection factory.
$declare(
    \Magento\Catalog\Model\ResourceModel\Product\CollectionFactory::class,
    'Magento\\Catalog\\Model\\ResourceModel\\Product',
    'class CollectionFactory {'
    . ' public function create(array $data = []): Collection { throw new \LogicException("stub"); } }'
);

// ShippingEstimator type-hints the country collection factory. Declared here and
// not borrowed from magento2-checkout's twin fixture, per the header above: the
// isolation CI job runs each package's suite in its own process, so a package's
// tests may only rely on what the package itself brings.
$declare(
    \Magento\Directory\Model\ResourceModel\Country\CollectionFactory::class,
    'Magento\\Directory\\Model\\ResourceModel\\Country',
    'class CollectionFactory {'
    . ' public function create(array $data = []): Collection { throw new \LogicException("stub"); } }'
);

// AddBundleLayoutAttribute type-hints the EAV setup factory.
$declare(
    \Magento\Eav\Setup\EavSetupFactory::class,
    'Magento\\Eav\\Setup',
    'class EavSetupFactory {'
    . ' public function create(array $data = []): EavSetup { throw new \LogicException("stub"); } }'
);

// UninstalledThemes type-hints the theme collection factory, for the same reason: a theme row is
// read through a collection and the factory for it exists only after compilation.
$declare(
    \Magento\Theme\Model\ResourceModel\Theme\CollectionFactory::class,
    'Magento\\Theme\\Model\\ResourceModel\\Theme',
    'class CollectionFactory {'
    . ' public function create(array $data = []): Collection { throw new \LogicException("stub"); } }'
);
