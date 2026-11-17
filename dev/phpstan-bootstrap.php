<?php

/**
 * PHPStan bootstrap: load whichever Composer autoloader exists, and make sure real
 * classes always beat generated stubs.
 *
 * The gate needs magento/framework (+ generated code) autoloadable. Three layouts:
 *   - standalone repo (split mirror / CI): `composer install` here → ./vendor/autoload.php
 *   - monorepo root dev harness: <repo>/vendor/autoload.php, three dirs up from this file
 *   - installed in a host Magento (local dev): the app root autoloader, five dirs up
 * Trying all three keeps a single phpstan.neon portable across every layout.
 *
 * The prepended loader below is not redundant. phpstan.neon also bootstraps
 * bitexpert/phpstan-magento's autoload.php, which synthesizes a stub for *any* class
 * whose name ends in `Factory` — including real framework classes like
 * `Magento\Framework\Controller\ResultFactory`. Empirically that stub can win the
 * autoload race, and its stub has no class constants, so `ResultFactory::TYPE_REDIRECT`
 * reads as an undefined constant. Registering a prepended loader that resolves through
 * Composer's own file map guarantees a class that genuinely ships wins over a synthesized
 * one; the synthesizer still covers the module factories that only exist in generated/.
 */

declare(strict_types=1);

$candidates = [
    __DIR__ . '/../vendor/autoload.php',              // standalone repo (split mirror / CI)
    __DIR__ . '/../../../vendor/autoload.php',        // monorepo root dev harness
    __DIR__ . '/../../../../../vendor/autoload.php',  // host Magento app root (dev)
];

foreach ($candidates as $autoload) {
    if (!is_file($autoload)) {
        continue;
    }

    $loader = require $autoload;

    if ($loader instanceof \Composer\Autoload\ClassLoader) {
        spl_autoload_register(static function (string $class) use ($loader): void {
            $file = $loader->findFile($class);
            if ($file !== false) {
                require_once $file;
            }
        }, true, true);
    }

    return;
}

fwrite(STDERR, "phpstan-bootstrap: no vendor/autoload.php found — run `composer install` first.\n");
exit(1);
