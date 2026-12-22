<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\Package;

use Composer\Semver\Semver;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * THE RULES THEMSELVES, AND WHAT THE MANIFEST CLAIMS.
 *
 * The companion to TheArchiveAMerchantReceivesTest, which measures the artefact. This one
 * reads the rules, because the two fail differently: an archive test cannot tell an anchored
 * rule from an unanchored one that happens not to over-match in a single-package repository,
 * and that distinction is the whole of the Mega Menu defect - an unanchored `docs/x` rule also
 * matches `<Package>/docs/x`, which silently dropped 15 files including two guide PDFs.
 *
 * AND THE PHP CONSTRAINT ADMITS ONLY WHAT WE MEASURE. The estate standard (Jennifer,
 * 2026-11-28) is that every extension runs on 8.3, 8.4 and 8.5, proven on the rig. A `^8.3`
 * would also admit 8.6 and everything after it - releases that do not exist yet and that no
 * gate has run. This package already declares `~8.3.0||~8.4.0||~8.5.0`; this is what keeps it
 * that way.
 *
 * @coversNothing
 */
#[CoversNothing]
class PackagingAndSupportMatrixTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    /** Every line of PHP this package is gated on. */
    private const PHP_MEASURED = ['8.3.35', '8.4.26', '8.5.11'];

    /** Lines the constraint must refuse: one behind the floor, one ahead of anything measured. */
    private const PHP_NOT = ['8.2.29', '8.6.0'];

    private static function attributes(): string
    {
        $path = self::ROOT . '/.gitattributes';
        self::assertFileExists(
            $path,
            'the file has to live inside the package directory: git archive reads it there'
        );

        return (string) file_get_contents($path);
    }

    private static function composer(): array
    {
        return (array) json_decode(
            (string) file_get_contents(self::ROOT . '/composer.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    private static function constraint(): string
    {
        return (string) self::composer()['require']['php'];
    }

    /**
     * Paths that are ours and not the merchant's.
     *
     * @return array<string, array{string}>
     */
    public static function oursNotTheMerchants(): array
    {
        return [
            'Test/'                  => ['Test/'],
            '.gitattributes'         => ['.gitattributes'],
            'phpunit.xml.dist'       => ['phpunit.xml.dist'],
            'phpunit.xml'            => ['phpunit.xml'],
            'phpstan.neon.dist'      => ['phpstan.neon.dist'],
            'phpcs.xml.dist'         => ['phpcs.xml.dist'],
            // M2MAP-970's estate pattern, and the one this release adds: our Adobe Marketplace
            // listing copy. Sales material for a buyer deciding, not documentation for a
            // merchant who has already installed.
            '/docs/MARKETING.txt'    => ['/docs/MARKETING.txt'],
        ];
    }

    /**
     * @param string $path
     * @dataProvider oursNotTheMerchants
     */
    #[DataProvider('oursNotTheMerchants')]
    public function testTheArchiveLeavesOutWhatIsOurs(string $path): void
    {
        self::assertMatchesRegularExpression(
            '/^' . preg_quote($path, '/') . '\s+export-ignore\s*$/m',
            self::attributes(),
            $path . ' would ship to a merchant'
        );
    }

    /**
     * A PATH INSIDE A DIRECTORY MUST BE ANCHORED WITH A LEADING SLASH.
     *
     * Unanchored, `docs/MARKETING.txt` also matches `<Package>/docs/MARKETING.txt` at any
     * depth. This package is its own root so nothing is below it today, but the rule travels
     * with the file into whatever tree it lands in next, and the habit is the point.
     */
    public function testEveryNestedPathIsAnchored(): void
    {
        $nested = array_values(array_filter(
            array_map(static fn (array $case): string => $case[0], self::oursNotTheMerchants()),
            static fn (string $path): bool => str_contains(trim($path, '/'), '/')
        ));

        /* ASSERT SOMETHING EVEN WHEN THERE IS NOTHING TO ANCHOR. In a package whose only
           exclusions are top-level files this loop body never runs, and a case that makes no
           assertion is counted by the gate as "1 case with 0 assertions" while reading like a
           pass - a test that silently guards nothing in one package while guarding another. */
        if ($nested === []) {
            self::assertSame([], $nested, 'this package excludes nothing inside a directory');

            return;
        }

        self::assertSame(['/docs/MARKETING.txt'], $nested, 'the nested exclusion set has changed');

        foreach ($nested as $path) {
            self::assertStringStartsWith(
                '/',
                $path,
                $path . ' must be anchored to the package root'
            );
        }
    }

    /**
     * CONTROL. The predicate above must be able to fail: the files a merchant NEEDS must have
     * no such rule. Without this, a .gitattributes that export-ignored everything would pass.
     */
    public function testTheFilesAMerchantNeedsAreNotExcluded(): void
    {
        $attributes = self::attributes();
        $examined   = 0;

        foreach (['registration.php', 'composer.json', 'etc/module.xml', 'LICENSE.txt', 'README.md'] as $shipped) {
            $examined++;
            self::assertDoesNotMatchRegularExpression(
                '/^\/?' . preg_quote($shipped, '/') . '\s+export-ignore/m',
                $attributes,
                $shipped . ' must reach the merchant'
            );
        }

        self::assertSame(5, $examined, 'the five files whose absence breaks or unlicenses the package');
    }

    /**
     * AND THE EXCLUSION PREDICATE MUST BE ABLE TO REPORT A MISSING RULE. Both cases above read
     * the same file with the same regex shape; a regex that matched nothing would make the
     * first fail loudly, but one that matched EVERYTHING would make both pass quietly.
     */
    public function testTheExclusionPredicateCatchesAPlantedAbsence(): void
    {
        $withoutTheRule = "Test/ export-ignore\nphpcs.xml.dist export-ignore\n";

        self::assertSame(
            0,
            preg_match('/^' . preg_quote('/docs/MARKETING.txt', '/') . '\s+export-ignore\s*$/m', $withoutTheRule),
            'positive control: a .gitattributes missing the rule must not satisfy the predicate'
        );
        self::assertSame(
            1,
            preg_match('/^' . preg_quote('Test/', '/') . '\s+export-ignore\s*$/m', $withoutTheRule),
            'negative control: a rule that IS present must satisfy it'
        );

        // And an UNANCHORED rule must not pass for the anchored one.
        $unanchored = "docs/MARKETING.txt export-ignore\n";
        self::assertSame(
            0,
            preg_match('/^' . preg_quote('/docs/MARKETING.txt', '/') . '\s+export-ignore\s*$/m', $unanchored),
            'positive control: an unanchored rule must not be accepted as the anchored one'
        );
    }

    // ── the support matrix ────────────────────────────────────────────────────

    /**
     * @param string $version
     * @dataProvider measuredPhpLines
     */
    #[DataProvider('measuredPhpLines')]
    public function testTheConstraintAdmitsEveryMeasuredPhpLine(string $version): void
    {
        self::assertTrue(
            Semver::satisfies($version, self::constraint()),
            $version . ' is gated on the rig but the manifest refuses it'
        );
    }

    /**
     * @param string $version
     * @dataProvider unmeasuredPhpLines
     */
    #[DataProvider('unmeasuredPhpLines')]
    public function testTheConstraintRefusesWhatHasNeverBeenMeasured(string $version): void
    {
        self::assertFalse(
            Semver::satisfies($version, self::constraint()),
            $version . ' has never been run; the manifest must not claim it'
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function measuredPhpLines(): array
    {
        return array_combine(
            self::PHP_MEASURED,
            array_map(static fn (string $v): array => [$v], self::PHP_MEASURED)
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unmeasuredPhpLines(): array
    {
        return array_combine(
            self::PHP_NOT,
            array_map(static fn (string $v): array => [$v], self::PHP_NOT)
        );
    }

    /**
     * THE DOCS MUST NAME THE SAME THREE LINES. "PHP 8.3 or later" is the prose form of `^8.3`
     * and makes a promise about releases nothing has run.
     *
     * @param string $document
     * @dataProvider customerFacingDocuments
     */
    #[DataProvider('customerFacingDocuments')]
    public function testNoDocumentPromisesAnUnmeasuredPhpLine(string $document): void
    {
        $text = (string) file_get_contents(self::ROOT . '/' . $document);
        self::assertNotSame('', $text, $document . ' is empty or missing');

        self::assertDoesNotMatchRegularExpression(
            '/PHP\s*8\.3\s*(?:\+|or (?:later|above|newer|higher))/i',
            $text,
            $document . ' promises PHP 8.3 and anything after it. Say "PHP 8.3, 8.4 or 8.5" - '
            . 'the three lines the rig has actually run'
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function customerFacingDocuments(): array
    {
        return [
            'README.md'          => ['README.md'],
            'FEATURES.md'        => ['FEATURES.md'],
            'CHANGELOG.md'       => ['CHANGELOG.md'],
            'docs/MARKETING.txt' => ['docs/MARKETING.txt'],
        ];
    }

    /**
     * CONTROL for the case above: the predicate has to catch the phrasing it forbids, in each
     * of the forms somebody would really write.
     *
     * @param string $phrase
     * @dataProvider forbiddenPhpPhrasings
     */
    #[DataProvider('forbiddenPhpPhrasings')]
    public function testThePhpPhrasingPredicateCatchesEachForbiddenForm(string $phrase): void
    {
        self::assertMatchesRegularExpression(
            '/PHP\s*8\.3\s*(?:\+|or (?:later|above|newer|higher))/i',
            $phrase,
            'positive control: "' . $phrase . '" must be caught'
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function forbiddenPhpPhrasings(): array
    {
        return [
            'or later'  => ['Requires PHP 8.3 or later.'],
            'or above'  => ['Requires PHP 8.3 or above.'],
            'or newer'  => ['Requires php 8.3 or newer.'],
            'or higher' => ['Requires PHP 8.3 or higher.'],
            'a plus'    => ['Requires PHP 8.3+.'],
        ];
    }

    /** AND IT MUST LEAVE THE CORRECT WORDING ALONE. */
    public function testThePhpPhrasingPredicateAcceptsTheCorrectWording(): void
    {
        $examined = 0;

        foreach (['PHP 8.3, 8.4 or 8.5', 'PHP 8.3, 8.4 and 8.5 (unchanged).', '~8.3.0||~8.4.0||~8.5.0'] as $ok) {
            $examined++;
            self::assertDoesNotMatchRegularExpression(
                '/PHP\s*8\.3\s*(?:\+|or (?:later|above|newer|higher))/i',
                $ok,
                'negative control: "' . $ok . '" is the correct wording'
            );
        }

        self::assertSame(3, $examined, 'the three correct phrasings in use across the docs');
    }

    /** The constraint itself, stated, so a silent widening has somewhere to fail. */
    public function testTheConstraintIsTheThreeMeasuredLinesAndNothingElse(): void
    {
        self::assertSame('~8.3.0||~8.4.0||~8.5.0', self::constraint());
        self::assertSame('bluefairy/module-recipes-hyva', (string) self::composer()['name']);
        self::assertSame('MIT', (string) self::composer()['license']);
    }

    /**
     * The core this package needs: 1.4. The review form posts as an ordinary form when Alpine has not run, and only
     * the core's 1.4.0 review controller answers such a post with a redirect; 1.3 answers it with JSON. The README
     * states the same constraint in both places it names one, and no shipped document still says ^1.3.
     */
    public function testTheCoreConstraintIsTheReleaseWhoseReviewControllerAnswersAFormPost(): void
    {
        self::assertSame('^1.4', (string) (self::composer()['require']['bluefairy/module-recipes'] ?? ''));
        $readme = (string) file_get_contents(self::ROOT . '/README.md');
        self::assertStringContainsString('`BlueFairy_Recipes ^1.4`', $readme);
        self::assertStringContainsString('This package requires it (^1.4)', $readme);
        $changelog = (string) file_get_contents(self::ROOT . '/CHANGELOG.md');
        self::assertStringContainsString(
            '**Requires `bluefairy/module-recipes` 1.4 (`^1.4`; it was `^1.3`).**',
            $changelog,
            'the 1.5.0 changelog does not say the core constraint was raised'
        );
        // How a store on 1.4 or earlier gets there: both packages in one command, in both documents that say so.
        $upgrade = 'composer update bluefairy/module-recipes bluefairy/module-recipes-hyva';
        self::assertStringContainsString($upgrade, $readme, 'the README does not give the upgrade command');
        self::assertStringContainsString($upgrade, self::currentRelease($changelog), 'the 1.5.0 entry does not give the upgrade command');

        // No shipped Markdown document still names ^1.3, except the changelog's entries for earlier releases, which
        // say what those releases required, and the one sentence in this release's entry that says it was ^1.3.
        $examined = 0;
        $found = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $relative = substr($file->getPathname(), strlen(self::ROOT) + 1);
            $parts = explode('/', $relative);
            if (strtolower($file->getExtension()) !== 'md' || in_array($parts[0], ['Test', '.git'], true)
                || in_array('node_modules', $parts, true)
            ) {
                continue;
            }
            $examined++;
            $text = (string) file_get_contents($file->getPathname());
            if ($relative === 'CHANGELOG.md') {
                $text = str_replace('it was `^1.3`', '', self::currentRelease($text));
            }
            // ^1.3.11 is the Hyva theme module, not the core.
            if (preg_match('/\^1\.3(?!\.?\d)/', $text) === 1) {
                $found[] = $relative;
            }
        }
        self::assertGreaterThanOrEqual(3, $examined, 'too few Markdown documents examined: README, FEATURES and CHANGELOG at least');
        self::assertSame([], $found, 'shipped documents that still name ^1.3');
    }

    /** 1.3.11 is the first theme module with the HyvaCsp view model, which the templates with scripts require. */
    public function testTheThemeModuleConstraintStartsWhereHyvaCspDoes(): void
    {
        self::assertSame(
            '^1.3.11',
            (string) (self::composer()['require']['hyva-themes/magento2-theme-module'] ?? '')
        );
        $readme = (string) file_get_contents(self::ROOT . '/README.md');
        self::assertStringContainsString('`hyva-themes/magento2-theme-module ^1.3.11`', $readme);
    }

    /** The changelog's entry for the release being made: from its first "## " heading to the next. */
    private static function currentRelease(string $changelog): string
    {
        $parts = preg_split('/^## /m', $changelog);
        self::assertIsArray($parts);
        self::assertGreaterThan(2, count($parts), 'the changelog has no release entries');

        return $parts[1];
    }

    /**
     * The changelog's release claim is what the process does, not what a tool enforces: a tag is made after a recorded
     * passing run. "Cannot be tagged without" claimed a guarantee nothing in the package provides, in any case.
     */
    public function testTheChangelogClaimsNoMoreThanTheReleaseProcessDoes(): void
    {
        $changelog = (string) file_get_contents(self::ROOT . '/CHANGELOG.md');
        self::assertDoesNotMatchRegularExpression('/cannot\s+be\s+tagged\s+without/i', $changelog);
        self::assertStringContainsString('Releases are tagged only after a recorded passing run', $changelog);
    }
}
