<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\Package;

use PHPUnit\Framework\TestCase;

/**
 * M2MAP-474, ported from module-jira-hyva's test of the same name; M2MAP-1075 carried it into this
 * repository, which the package moved to - it had been written on a branch of module-recipes and never
 * reached the package it protects.
 *
 * Hyvä's Tailwind build scans the THEME. A module's utility classes reach the
 * compiled stylesheet only if the module's own `view/frontend/tailwind/module.css`
 * declares an `@source` glob over its templates - `npx hyva-sources` emits an
 * `@import` for the FILE, and the `@import` brings in the file's content, not the
 * module's templates.
 *
 * module-jira-hyva shipped that file with **no `@source` at all** - 1,466 bytes of
 * comment. Measured on hyvatest 2026-09-11 against the SERVED stylesheet: 39 of 110
 * distinct class tokens across its two templates had no rule, with no console
 * error, no 404, and a 200 carrying the right markup. Estate denominator at the
 * time: 7 Hyvä companions ship a `view/frontend/tailwind/module.css`; 6 declared an
 * `@source`, this one among them - and nothing pinned it. phpcs and phpstan do not
 * read CSS, and phpunit is green across the defect.
 *
 * TailwindSourcesReachTheThemeBuildTest, beside this file, already asserted that
 * module.css contains `@source` - as a substring of the RAW file. This package's
 * module.css mentions `@source inline(...)` in its comment, so that assertion
 * passes with the directive commented out: it is the exact check the original
 * defect read as cured under. This test is the one that can tell.
 *
 * The search space is every .phtml at ANY depth, because Tailwind's `**` reaches
 * any depth and PHP's glob() reads `**` as `*` - one segment. A template added
 * two levels down would otherwise be scanned by Tailwind and either left out of
 * this test or reported uncovered by it: a red from the instrument, dressed as a
 * red from the package. The coverage check models the globstar as a regex, and
 * testTheGlobstarModelMatchesWhatTailwindMatches is that model's control.
 *
 * Every assertion below is written against a specimen this test plants itself.
 */
class TailwindScansThisPackagesTemplatesTest extends TestCase
{
    private const SOURCE_FILE = '/view/frontend/tailwind/module.css';

    /**
     * A floor, not an exact count: an empty search space must not pass. Fourteen
     * templates ship today (recipe/ x10, writer/ x2, product/, widget/); if that
     * drops, the coverage loop is examining less than the package ships.
     */
    private const TEMPLATE_FLOOR = 14;

    private static function packageRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function moduleCss(): string
    {
        $path = self::packageRoot() . self::SOURCE_FILE;
        self::assertFileExists($path, 'the Tailwind registration file is missing entirely');
        $css = file_get_contents($path);
        self::assertIsString($css, 'the Tailwind registration file is unreadable');

        return $css;
    }

    /**
     * Strip block comments. The defect was a file whose ONLY mention of `@source`
     * was inside a comment describing what `@source` does, so a plain substring
     * search over the raw file would have passed on the broken state.
     *
     * The obvious `!/\*.*?\*\/!s` EATS THE GLOB: `../templates/**` + `/*.phtml`
     * contains `/*` ... `*\/`, so a general strip rewrites it to
     * `../templates*.phtml`. The original required the opener to be `/**`; this
     * package's module.css opens with `/*`, so the opener here is `/*` or `/**`
     * FOLLOWED BY WHITESPACE - the `/**` inside a globstar path is followed by `/`,
     * and survives. testTheStripperDoesNotEatAGlobstarPath is the control, and
     * testACommentedOutSourceDoesNotCountAsADeclaration proves both openers strip.
     */
    private static function directives(string $css): string
    {
        return (string) preg_replace('!/\*\*?(?=\s)[\s\S]*?\*/!', '', $css);
    }

    /**
     * Translate a Tailwind `@source` glob to an anchored regex that honours `**`
     * (zero or more directory segments), which PHP's glob() does not.
     */
    private static function globToRegex(string $glob): string
    {
        $out = '';
        $len = strlen($glob);
        for ($i = 0; $i < $len; $i++) {
            $c = $glob[$i];
            if ($c === '*') {
                if (($glob[$i + 1] ?? '') === '*') {
                    if (($glob[$i + 2] ?? '') === '/') {
                        $out .= '(?:[^/]+/)*';
                        $i += 2;
                    } else {
                        $out .= '.*';
                        $i += 1;
                    }
                } else {
                    $out .= '[^/]*';
                }
            } elseif ($c === '?') {
                $out .= '[^/]';
            } else {
                $out .= preg_quote($c, '#');
            }
        }

        return '#^' . $out . '$#';
    }

    /** @return list<string> every quoted `@source "<glob>"` outside comments */
    private static function sourceGlobs(): array
    {
        preg_match_all('/@source\s+"([^"]+)"/', self::directives(self::moduleCss()), $m);

        return $m[1];
    }

    /**
     * True if $absoluteFile is reached by $glob, which is relative to the tailwind/
     * directory it is declared in. The literal prefix is resolved on disk so `../`
     * is normalised the same way for the pattern and the file.
     */
    private static function globReaches(string $glob, string $absoluteFile): bool
    {
        $firstWild = strcspn($glob, '*?');
        $prefixDir = realpath(self::packageRoot() . '/view/frontend/tailwind/' . substr($glob, 0, $firstWild));
        $file = realpath($absoluteFile);
        if ($prefixDir === false || $file === false) {
            return false;
        }
        $prefixDir = rtrim($prefixDir, '/') . '/';
        if (!str_starts_with($file, $prefixDir)) {
            return false;
        }

        return (bool) preg_match(
            self::globToRegex(substr($glob, $firstWild)),
            substr($file, strlen($prefixDir))
        );
    }

    /** @return list<string> every .phtml under view/frontend/templates, at any depth */
    private static function shippedTemplates(): array
    {
        $dir = self::packageRoot() . '/view/frontend/templates';
        self::assertDirectoryExists($dir, 'the template directory is missing - this check has no subject');

        $found = [];
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'phtml') {
                $found[] = $file->getPathname();
            }
        }
        sort($found);

        return $found;
    }

    public function testTheRegistrationFileDeclaresAtLeastOneSourceDirective(): void
    {
        self::assertMatchesRegularExpression(
            '/@source\b/',
            self::directives(self::moduleCss()),
            'view/frontend/tailwind/module.css declares no @source outside its comments, so '
            . 'Hyvä imports the file and scans none of this package\'s templates'
        );
    }

    public function testTheSourceGlobReachesEveryTemplateThisPackageShips(): void
    {
        $globs = self::sourceGlobs();
        self::assertNotEmpty($globs, 'no quoted @source glob to check');

        $templates = self::shippedTemplates();
        self::assertGreaterThanOrEqual(
            self::TEMPLATE_FLOOR,
            count($templates),
            'fewer templates found than this package ships - the search space is wrong'
        );

        foreach ($templates as $template) {
            $covered = false;
            foreach ($globs as $glob) {
                if (self::globReaches($glob, $template)) {
                    $covered = true;
                    break;
                }
            }
            self::assertTrue(
                $covered,
                sprintf(
                    '%s is not reached by any @source glob (%s), so every utility used only there '
                    . 'is absent from the compiled stylesheet',
                    str_replace(self::packageRoot() . '/', '', $template),
                    implode(', ', $globs)
                )
            );
        }
    }

    /**
     * The control. A glob is a claim about a search space, and a claim about a
     * search space is worth nothing until it has been seen to exclude something.
     */
    public function testTheGlobCheckRejectsATemplateOutsideIt(): void
    {
        $outside = self::packageRoot() . '/view/frontend/layout/hyva_blue_recipe_index_view.xml';
        self::assertFileExists($outside, 'the specimen this control needs does not exist');

        $reached = false;
        foreach (self::sourceGlobs() as $glob) {
            if (self::globReaches($glob, $outside)) {
                $reached = true;
            }
        }

        self::assertFalse(
            $reached,
            'the @source glob matches a layout XML file, so it is broader than intended and '
            . 'this test cannot distinguish a covered template from an uncovered one'
        );
    }

    /**
     * The comment-stripping control: prove the stripper removes a planted
     * `@source` inside a comment - under BOTH openers it claims to handle - so the
     * first test above cannot pass on prose.
     */
    public function testACommentedOutSourceDoesNotCountAsADeclaration(): void
    {
        foreach (["/**\n * See the @source directive.\n */\n", "/*\n * See the @source directive.\n */\n"] as $specimen) {
            self::assertDoesNotMatchRegularExpression(
                '/@source\b/',
                self::directives($specimen),
                'the comment stripper leaves @source mentions inside comments, which is exactly how '
                . 'the original defect read as cured'
            );

            $specimen .= '@source "../templates/**/*.phtml";' . "\n";
            self::assertMatchesRegularExpression(
                '/@source\b/',
                self::directives($specimen),
                'the comment stripper removed a real directive'
            );
        }

        // And the shape that costs a real directive, not prose: one `@source` line
        // wrapped in a plain `/* */`. A `/**`-only stripper leaves it in place, and
        // with a one-level glob the coverage test then passes too - measured on
        // module-jira-hyva's original test, 5 of 5 green with its only directive
        // commented out this way.
        self::assertDoesNotMatchRegularExpression(
            '/@source\b/',
            self::directives('/* @source "../templates/*/*.phtml"; */' . "\n"),
            'a @source line commented out with /* */ still counts as a declaration'
        );
    }

    /**
     * The control for the control. A globstar path contains `/*` and `*​/`, so a
     * naive block-comment strip silently truncates it - and the truncated glob
     * still matches SOMETHING, which is why the damage reads as a finding about
     * the package rather than about the stripper.
     */
    public function testTheStripperDoesNotEatAGlobstarPath(): void
    {
        $specimen = '@source "../templates/**/*.phtml";';

        self::assertStringContainsString(
            '../templates/**/*.phtml',
            self::directives($specimen),
            'the comment stripper mangled a globstar path'
        );

        // And the naive form, kept here so the difference is demonstrated rather
        // than asserted: this is what the first version of the original test did.
        self::assertSame(
            '@source "../templates*.phtml";',
            (string) preg_replace('!/\*.*?\*/!s', '', $specimen),
            'the naive stripper no longer truncates the glob, so this control has '
            . 'stopped demonstrating anything and should be re-aimed or removed'
        );
    }

    /**
     * The control for the coverage model. The coverage check is exactly as good as
     * globToRegex - proven here against paths at depth zero, one and two, and
     * against near-misses.
     */
    public function testTheGlobstarModelMatchesWhatTailwindMatches(): void
    {
        $regex = self::globToRegex('**/*.phtml');

        foreach (['view.phtml', 'recipe/view.phtml', 'recipe/parts/steps.phtml'] as $reached) {
            self::assertMatchesRegularExpression($regex, $reached, 'the globstar model misses ' . $reached);
        }
        foreach (['recipe/view.php', 'recipe/view.phtml.bak', 'view.phtml/x'] as $missed) {
            self::assertDoesNotMatchRegularExpression($regex, $missed, 'the globstar model wrongly reaches ' . $missed);
        }
    }
}
