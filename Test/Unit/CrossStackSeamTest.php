<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * The cross-stack soft seams, asserted by reflection.
 *
 * WHAT THIS GUARDS
 *
 * nft-core reaches into two Nebula Pro packages through `class_exists()`:
 *
 *   ViewModel/Logo.php           -> Nebula\Image\ViewModel\Image::url()
 *   ViewModel/CategoryBanner.php -> Nebula\Image\ViewModel\Image::url()
 *   ViewModel/CategoryBanner.php -> Nebula\CategoryHero\ViewModel\CategoryHero::html()
 *
 * and into the standalone checkout through OptionalViewModel::get():
 *
 *   ViewModel/OrderPages.php     -> Nebula\Checkout\ViewModel\OrderItemOptions::lines()
 *
 * There is no Composer dependency in either direction, by design — NFT must render
 * without Qoliber packages, and Nebula must not require a storefront theme. The
 * cost of that design is that **nothing at install time will ever tell you these
 * have broken.** Rename the method, add a required parameter, move the class, and
 * every gate in both repositories stays green: the `class_exists()` guard simply
 * takes its false branch, the optimiser resolves to null, and the storefront
 * quietly serves an unoptimised logo. No error, no log line, no failing test.
 *
 * All three were verified end to end on 2026-08-12 — by hand, once, in a browser.
 * That was the first time the true branch of any of them had ever executed. A
 * one-off manual check is not a guard, and these are the seams most exposed to the
 * Pro consolidation, which will move both packages into one repository and tidy
 * their DI paths.
 *
 * WHY REFLECTION AND NOT A CALL
 *
 * Calling these needs a booted Magento: `Image::url()` goes through the transform
 * pipeline to the filesystem, `CategoryHero::html()` renders a block. What breaks
 * on a rename is the SIGNATURE, and a signature is checkable statically. This test
 * asserts exactly what the call sites depend on and nothing more:
 *
 *   - the class exists and is concrete (nft-core resolves it through ObjectManager)
 *   - the method exists, is public and is not static
 *   - it accepts the number of arguments the call site passes
 *   - the parameter types accept the values the call site passes
 *   - the return type is what the call site casts
 *
 * WHY IT SKIPS
 *
 * When Nebula is absent the seam cannot be wrong — the guard's false branch is the
 * supported configuration. So each case skips, which keeps a standalone NFT clone
 * and its CI green and honest. In the combined dev install (this repo inside a
 * Magento that also has the Nebula packages) the same test asserts for real. The
 * host autoloader that makes that possible is registered by dev/phpunit-bootstrap.php.
 *
 * A skip here is therefore information, not absence: it means the run had nothing
 * to check against. If every case skips in an environment you believe has Nebula
 * installed, the bootstrap did not find the host install, and that is the finding.
 */
final class CrossStackSeamTest extends TestCase
{
    /**
     * One row per seam: the class, the method, and the argument shape the call
     * site actually passes.
     *
     * @return array<string, array{0: string, 1: string, 2: list<string>, 3: string}>
     */
    public static function seams(): array
    {
        return [
            // Logo.php:218 and CategoryBanner.php:152 — one contract, two call sites.
            // Both pass (string $url, array $opts) and cast the result to string.
            'NebulaImage::url' => [
                \Nebula\Image\ViewModel\Image::class,
                'url',
                ['string', 'array'],
                'string',
            ],
            // CategoryBanner.php:62 — passes a single int category id and casts to
            // string. CategoryHero::html() has a second optional $storeId; the call
            // site does not use it, so only the first parameter is contractual.
            'NebulaCategoryHero::html' => [
                \Nebula\CategoryHero\ViewModel\CategoryHero::class,
                'html',
                ['int'],
                'string',
            ],
            // CategoryBanner.php:127 — passes the banner image url and casts the result to string.
            // The override parameters are optional and unused here.
            'NebulaCmsFrontend::FocalPosition::position' => [
                \Nebula\CmsFrontend\ViewModel\FocalPosition::class,
                'position',
                ['string'],
                'string',
            ],
            // OrderPages.php:43 — passes one order item and returns the lines as they are.
            'NebulaCheckout::OrderItemOptions::lines' => [
                \Nebula\Checkout\ViewModel\OrderItemOptions::class,
                'lines',
                [\Magento\Sales\Model\Order\Item::class],
                'array',
            ],
        ];
    }

    /**
     * @param list<string> $passes the built-in types nft-core passes, in order
     */
    #[DataProvider('seams')]
    public function testSeamSignatureIsWhatTheCallSitePasses(
        string $class,
        string $method,
        array $passes,
        string $returns
    ): void {
        if (!class_exists($class)) {
            self::markTestSkipped(
                "{$class} is not installed — the class_exists() guard's false branch is "
                . 'the supported configuration, so there is no contract to check here.'
            );
        }

        $reflection = new \ReflectionClass($class);
        self::assertFalse(
            $reflection->isAbstract() || $reflection->isInterface(),
            "{$class} must be concrete: nft-core resolves it through ObjectManager::get()."
        );

        self::assertTrue(
            $reflection->hasMethod($method),
            "{$class}::{$method}() is gone. nft-core calls it behind a class_exists() guard "
            . 'that only checks the CLASS, so this rename would silently disable the feature.'
        );

        $signature = $reflection->getMethod($method);
        self::assertTrue($signature->isPublic(), "{$class}::{$method}() must stay public.");
        self::assertFalse($signature->isStatic(), "{$class}::{$method}() must stay an instance method.");

        $passedCount = count($passes);
        self::assertLessThanOrEqual(
            $passedCount,
            $signature->getNumberOfRequiredParameters(),
            "{$class}::{$method}() now requires more than the {$passedCount} argument(s) nft-core "
            . 'passes. A new required parameter throws an ArgumentCountError inside a try/catch '
            . 'that returns the unoptimised value, so the failure is invisible.'
        );
        self::assertGreaterThanOrEqual(
            $passedCount,
            $signature->getNumberOfParameters(),
            "{$class}::{$method}() accepts fewer parameters than the {$passedCount} nft-core passes."
        );

        $parameters = $signature->getParameters();
        foreach ($passes as $position => $expected) {
            $type = $parameters[$position]->getType();
            self::assertInstanceOf(
                ReflectionNamedType::class,
                $type,
                "{$class}::{$method}() parameter #" . ($position + 1) . ' lost its declared type; '
                . 'nft-core passes a ' . $expected . ' and relies on that being accepted.'
            );
            self::assertSame(
                $expected,
                $type->getName(),
                "{$class}::{$method}() parameter #" . ($position + 1) . " must accept {$expected} — "
                . 'that is what the nft-core call site passes.'
            );
        }

        $return = $signature->getReturnType();
        self::assertInstanceOf(ReflectionNamedType::class, $return);
        self::assertSame(
            $returns,
            $return->getName(),
            "{$class}::{$method}() must return {$returns}; nft-core casts the result to it."
        );
    }

    /**
     * The `fit` values the two call sites pass are Nebula's own published constants,
     * not strings nft-core invented. Logo passes 'contain', CategoryBanner passes
     * 'cover'. A rename on the Nebula side normalises to the default fit rather than
     * erroring, so a logo would start being centre-cropped with nothing reported.
     */
    public function testFitValuesTheCallSitesPassAreStillDeclared(): void
    {
        $driver = \Nebula\Image\Model\Engine\DriverInterface::class;
        if (!interface_exists($driver)) {
            self::markTestSkipped("{$driver} is not installed.");
        }

        self::assertSame(
            'contain',
            constant($driver . '::FIT_CONTAIN'),
            'Logo.php passes fit => "contain". An unrecognised fit normalises to the default '
            . 'instead of erroring, so the logo silently starts being cropped.'
        );
        self::assertSame(
            'cover',
            constant($driver . '::FIT_COVER'),
            'CategoryBanner.php passes fit => "cover".'
        );
    }

    /**
     * A guard for the guard. Reads the nft-core ViewModels that hold a seam, asserting
     * they still feature-detect (class_exists() or OptionalViewModel::get()) exactly the
     * classes this test knows about.
     *
     * Without this, adding a fourth `class_exists()` seam and forgetting to add a row
     * to seams() leaves the new one unguarded, and the suite stays green while
     * covering less than it did. The failure mode of the test file is the same as the
     * failure mode of the code it tests, so it gets the same treatment.
     */
    public function testEverySoftSeamInNftCoreIsCoveredHere(): void
    {
        $sources = [
            dirname(__DIR__, 2) . '/ViewModel/Logo.php',
            dirname(__DIR__, 2) . '/ViewModel/CategoryBanner.php',
            dirname(__DIR__, 2) . '/ViewModel/OrderPages.php',
        ];

        $found = [];
        foreach ($sources as $source) {
            self::assertFileExists($source);
            preg_match_all(
                '/(?:class_exists\(|->get\()\s*\\\\?([A-Za-z0-9_\\\\]+)::class/',
                (string) file_get_contents($source),
                $matches
            );
            foreach ($matches[1] as $class) {
                $found[ltrim($class, '\\')] = true;
            }
        }

        $covered = [];
        foreach (self::seams() as [$class]) {
            $covered[$class] = true;
        }

        self::assertSame(
            [],
            array_diff_key($found, $covered),
            'nft-core feature-detects a class this test does not cover. Add it to seams() — '
            . 'an unguarded soft seam is the whole problem this file exists for.'
        );
    }
}
