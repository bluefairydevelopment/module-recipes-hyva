<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\Package;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * EVERY DATA PROVIDER MUST CARRY BOTH FORMS, AND THIS PACKAGE NEEDS BOTH DIRECTIONS CHECKED.
 *
 * PHPUnit 12 - which Magento 2.4.9 ships, and which the 249 and 249c gate installs therefore
 * run - no longer reads the `@dataProvider` docblock. A method relying on it is called with no
 * arguments and dies with ArgumentCountError; because that is an ERROR and not a failure, the
 * whole phpunit step comes back rc=2.
 *
 * AND THIS PACKAGE'S LOCAL RUNNER IS PHPUnit 9.6, which reads ONLY the docblock and ignores
 * the attribute. So an attribute-only provider dies here while passing the 2.4.9 gate, and a
 * docblock-only provider does the reverse. Each failure mode is invisible from the install
 * that cannot see it, which is why both directions are swept rather than one.
 *
 * Measured while writing this, in the estate's own example of this test: the cookie-consent
 * copy checks the docblock->attribute direction only, and its own `oursNotTheMerchants`
 * provider carries `#[DataProvider]` with NO docblock - a case that would be supplied no
 * arguments by a 9.6 runner. A one-directional sweep over the wrong direction.
 *
 * @coversNothing
 */
#[CoversNothing]
class DataProvidersSurvivePhpUnit12Test extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    /** Test files in this suite, excluding this one: 11 when these floors were set. */
    private const FILE_FLOOR = 10;

    /** Providers of each kind across those files: 15 of each when these floors were set. */
    private const PROVIDER_FLOOR = 12;

    private const DOCBLOCK = '/@dataProvider\s+([A-Za-z0-9_]+)/';

    private const ATTRIBUTE = "/#\\[(?:\\\\?PHPUnit\\\\Framework\\\\Attributes\\\\)?DataProvider\\('([^']+)'\\)\\]/";

    /**
     * The suite, MINUS THIS FILE.
     *
     * This file has to contain literal `#[DataProvider('...')]` and `@dataProvider` text,
     * because its controls plant specimens for both predicates to catch. Scanning itself, it
     * would report its own planted specimens as findings.
     *
     * The exclusion is asserted to remove EXACTLY ONE file, so it cannot quietly widen into
     * one that empties the search space - which is the failure this whole class exists to
     * prevent, and it would be embarrassing to have it here.
     *
     * @return array<string, string> realpath => contents
     */
    private function suiteFiles(): array
    {
        $all  = [];
        $walk = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(self::ROOT . '/Test', \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($walk as $file) {
            if (preg_match('/Test\.php$/', $file->getPathname())) {
                $all[(string) realpath($file->getPathname())]
                    = (string) file_get_contents($file->getPathname());
            }
        }

        $self = (string) realpath(__FILE__);
        self::assertArrayHasKey(
            $self,
            $all,
            'the scan must have reached this file in order to exclude it'
        );

        $files = $all;
        unset($files[$self]);
        self::assertCount(count($all) - 1, $files, 'exactly one file may be excluded');

        self::assertGreaterThanOrEqual(
            self::FILE_FLOOR,
            count($files),
            sprintf(
                'the scan found %d test files where this suite has 11. A shrunken search space '
                . 'reads exactly like a clean one',
                count($files)
            )
        );

        return $files;
    }

    // ── direction one: docblock -> attribute (PHPUnit 12, the 2.4.9 gate) ──────

    public function testEveryDocblockProviderAlsoCarriesTheAttribute(): void
    {
        $docblocks = 0;
        $missing   = [];

        foreach ($this->suiteFiles() as $path => $source) {
            preg_match_all(self::DOCBLOCK, $source, $named);

            foreach ($named[1] as $provider) {
                $docblocks++;

                // Either spelling. A fully-qualified attribute is valid PHP, and a guard that
                // only knows the short form makes a false accusation against working code -
                // which is worse than the gap it was written to close.
                $short     = sprintf("#[DataProvider('%s')]", $provider);
                $qualified = sprintf("#[\\PHPUnit\\Framework\\Attributes\\DataProvider('%s')]", $provider);

                if (!str_contains($source, $short) && !str_contains($source, $qualified)) {
                    $missing[] = basename($path) . ': ' . $provider;
                }
            }
        }

        // THE DENOMINATOR. "None missing" is worth nothing if nothing was examined.
        self::assertGreaterThanOrEqual(
            self::PROVIDER_FLOOR,
            $docblocks,
            'only ' . $docblocks . ' docblock providers were found, where there are 15'
        );

        self::assertSame(
            [],
            $missing,
            'PHPUnit 12 ignores the docblock, so these would be called with no arguments and '
            . 'error on the 2.4.9 gate: ' . implode(', ', $missing)
        );
    }

    // ── direction two: attribute -> docblock (PHPUnit 9.6, this runner) ────────

    public function testEveryAttributeProviderAlsoCarriesTheDocblock(): void
    {
        $attributes = 0;
        $missing    = [];

        foreach ($this->suiteFiles() as $path => $source) {
            preg_match_all(self::ATTRIBUTE, $source, $named);

            foreach ($named[1] as $provider) {
                $attributes++;

                if (preg_match('/@dataProvider\s+' . preg_quote($provider, '/') . '\b/', $source) !== 1) {
                    $missing[] = basename($path) . ': ' . $provider;
                }
            }
        }

        self::assertGreaterThanOrEqual(
            self::PROVIDER_FLOOR,
            $attributes,
            'only ' . $attributes . ' attribute providers were found, where there are 15'
        );

        self::assertSame(
            [],
            $missing,
            'PHPUnit 9.6 - this package\'s local runner - reads only the docblock, so these '
            . 'would be supplied no cases here while passing the 2.4.9 gate: '
            . implode(', ', $missing)
        );
    }

    // ── and every named provider has to exist ─────────────────────────────────

    public function testEveryNamedProviderIsAMethodThatExists(): void
    {
        $named   = 0;
        $missing = [];

        foreach ($this->suiteFiles() as $path => $source) {
            preg_match_all(self::ATTRIBUTE, $source, $fromAttributes);
            preg_match_all(self::DOCBLOCK, $source, $fromDocblocks);

            // Keyed rather than array_merge()d, because the Magento standard warns about
            // array_merge in a loop and a standard check is only useful at zero.
            $declared = [];
            foreach ($fromAttributes[1] as $provider) {
                $declared[$provider] = true;
            }
            foreach ($fromDocblocks[1] as $provider) {
                $declared[$provider] = true;
            }

            foreach (array_keys($declared) as $provider) {
                $named++;

                if (preg_match('/function\s+' . preg_quote($provider, '/') . '\s*\(/', $source) !== 1) {
                    $missing[] = basename($path) . ': ' . $provider;
                }
            }
        }

        self::assertGreaterThanOrEqual(
            self::PROVIDER_FLOOR,
            $named,
            'only ' . $named . ' distinct provider names were found, where there are 15'
        );
        self::assertSame(
            [],
            $missing,
            'a provider named in an attribute or a docblock that is not a method fails just as '
            . 'loudly as a missing attribute: ' . implode(', ', $missing)
        );
    }

    // ── controls ──────────────────────────────────────────────────────────────

    /**
     * CONTROL. All three cases above assert an absence, and an absence over a regex is the
     * shape that passes when the regex matches nothing at all. These are the same predicates
     * run against planted sources: one with a docblock and no attribute, one with an attribute
     * and no docblock, and one naming a method that does not exist. Each must be caught.
     */
    public function testAllThreePredicatesCatchAPlantedSpecimen(): void
    {
        // A docblock with no attribute: dies on PHPUnit 12.
        $docblockOnly = "/** @dataProvider plantedProvider */\n"
            . "public function testSomething(string \$x): void {}\n"
            . "public static function plantedProvider(): array { return []; }";

        preg_match_all(self::DOCBLOCK, $docblockOnly, $named);
        self::assertSame(['plantedProvider'], $named[1], 'the docblock predicate found nothing');
        self::assertStringNotContainsString("#[DataProvider('plantedProvider')]", $docblockOnly);

        // An attribute with no docblock: dies on PHPUnit 9.6, which is this runner.
        $attributeOnly = "#[DataProvider('attributeOnlyProvider')]\n"
            . "public function testSomething(string \$x): void {}\n"
            . "public static function attributeOnlyProvider(): array { return []; }";

        preg_match_all(self::ATTRIBUTE, $attributeOnly, $named);
        self::assertSame(['attributeOnlyProvider'], $named[1], 'the attribute predicate found nothing');
        self::assertDoesNotMatchRegularExpression(
            '/@dataProvider\s+attributeOnlyProvider\b/',
            $attributeOnly
        );

        // An attribute naming no method.
        $noSuchMethod = "#[DataProvider('noSuchProvider')]\npublic function testSomething(): void {}";
        preg_match_all(self::ATTRIBUTE, $noSuchMethod, $named);
        self::assertSame(['noSuchProvider'], $named[1]);
        self::assertDoesNotMatchRegularExpression('/function\s+noSuchProvider\s*\(/', $noSuchMethod);
    }

    /**
     * AND THE PREDICATES MUST LEAVE A CORRECTLY PAIRED PROVIDER ALONE, including the
     * fully-qualified attribute spelling, which is what the real suite uses in one place.
     */
    public function testThePredicatesAcceptACorrectlyPairedProvider(): void
    {
        $paired = "/**\n * @dataProvider goodProvider\n */\n"
            . "#[DataProvider('goodProvider')]\n"
            . "public function testSomething(string \$x): void {}\n"
            . "public static function goodProvider(): array { return [['a']]; }";

        preg_match_all(self::DOCBLOCK, $paired, $fromDoc);
        self::assertSame(['goodProvider'], $fromDoc[1]);
        self::assertStringContainsString("#[DataProvider('goodProvider')]", $paired);
        self::assertMatchesRegularExpression('/@dataProvider\s+goodProvider\b/', $paired);
        self::assertMatchesRegularExpression('/function\s+goodProvider\s*\(/', $paired);

        $qualified = "/** @dataProvider qualifiedProvider */\n"
            . "#[\\PHPUnit\\Framework\\Attributes\\DataProvider('qualifiedProvider')]\n"
            . "public function testSomething(string \$x): void {}\n"
            . "public static function qualifiedProvider(): array { return [['a']]; }";

        preg_match_all(self::ATTRIBUTE, $qualified, $fromAttr);
        self::assertSame(
            ['qualifiedProvider'],
            $fromAttr[1],
            'the attribute predicate does not recognise the fully-qualified spelling, so it '
            . 'would report working code as missing a docblock pair'
        );
    }
}
