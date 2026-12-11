<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\Package;

use PHPUnit\Framework\TestCase;

/**
 * M2MAP-1078: the words we use while working - tracker keys, "cure", "planted specimen", "positive control",
 * a reviewer's "adversarial review", "mutant", "sweep", "measured, not assumed", paths on a developer's machine - do
 * not belong in what a merchant installs.
 * module-recipes has carried this sweep since 1.4.0 (in ShippedDocsMatchTheCodeTest); this package had none, and its 1.5.0 changelog, a template and module.css shipped such words.
 *
 * THE SUBJECT IS WHAT SHIPS. The walk reads the package on disk and leaves out exactly what `.gitattributes`
 * export-ignores, parsed from the file itself, so a new export-ignore rule moves the boundary with it. The rules are
 * proved to exclude what they name (testTheShippedSetLeavesOutWhatGitattributesExportIgnores), and the archive test
 * beside this file holds the same rules against a real `git archive` where git is available.
 *
 * Narration of earlier behaviour in template comments is NOT swept here (module-recipes also sweeps that); this
 * package's templates still explain what they replaced, at length, and that is a separate piece of work.
 */
class NoShippedFileCarriesWorkingNotesTest extends TestCase
{
    /** A tracker key, less the standards documents name in the same shape; case-sensitive inside the /i pattern. */
    private const TRACKER_KEY = '(?-i:\\b(?!(?:UTF|SHA|PSR|OSL|AFL|ISO|RFC|PHP|CVE)-)[A-Z][A-Z0-9]{1,9}-\\d+\\b)';

    private const WORKING_WORDS = '/' . self::TRACKER_KEY
        . '|\\bM2MAP\\b|\\bBFDPROD\\b|\\bWPMAP\\b|\\bJennifer\\b'
        . '|\\bcur(?:e[ds]?|ing)\\b|\\bplanted\\b|\\bspecimens?\\b|\\badversarial\\b'
        . '|control that proves|\\bas controls\\b|\\bcarries controls\\b|\\bnew controls\\b|positive control'
        . '|mutation-(?:proven|verified)|seen (?:red|to fail)|\\bround \\d+\\b|\\breview rounds?\\b'
        . '|\\bmutants?\\b|\\bmutation\\b|\\bsweep\\b|measured, not assumed|\\bmeasured against\\b'
        . '|\\/Users\\/|~\\/Sites|\\.worktrees|hyvatest|luma\\.bluefairy|\\brig\\b|\\bestate\\b|\\bbfd-/i';

    /** 31 files ship today; a collapse of the search space must fail, not pass quietly. */
    private const SHIPPED_FLOOR = 28;

    private const SKIP_EXTENSIONS = ['png', 'pdf', 'jpg', 'gif'];

    private static function packageRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * The export-ignore rules, as [pattern, anchored, directory] triples, read from `.gitattributes`.
     *
     * @return array<int, array{0: string, 1: bool, 2: bool}>
     */
    private static function exportIgnoreRules(): array
    {
        $text = file_get_contents(self::packageRoot() . '/.gitattributes');
        self::assertIsString($text, '.gitattributes is missing: the shipped set cannot be derived');
        $rules = [];
        foreach (preg_split('/\R/', $text) as $line) {
            if (!preg_match('/^\s*([^#\s]\S*)\s+.*\bexport-ignore\b/', $line, $m)) {
                continue;
            }
            $pattern = $m[1];
            $directory = substr($pattern, -1) === '/';
            $pattern = rtrim($pattern, '/');
            // A pattern with a slash anywhere but at the end is relative to .gitattributes, like a leading slash.
            $anchored = strpos($pattern, '/') !== false;
            $rules[] = [ltrim($pattern, '/'), $anchored, $directory];
        }
        self::assertGreaterThanOrEqual(5, count($rules), 'too few export-ignore rules parsed from .gitattributes');
        return $rules;
    }

    private static function isExportIgnored(string $relative, array $rules): bool
    {
        $segments = explode('/', $relative);
        foreach ($rules as [$pattern, $anchored, $directory]) {
            if ($anchored) {
                if ($relative === $pattern && !$directory) {
                    return true;
                }
                if (strpos($relative, $pattern . '/') === 0) {
                    return true;
                }
                continue;
            }
            // Unanchored, no slash: any path component at any depth; a directory rule only on a directory component.
            $candidates = $directory ? array_slice($segments, 0, -1) : $segments;
            if (in_array($pattern, $candidates, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return array{0: array<int, string>, 1: array<int, string>} [shipped, excluded], relative paths
     */
    private static function walk(): array
    {
        $rules = self::exportIgnoreRules();
        $root = self::packageRoot();
        $shipped = [];
        $excluded = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $relative = substr($file->getPathname(), strlen($root) + 1);
            $parts = explode('/', $relative);
            if ($parts[0] === '.git' || in_array('node_modules', $parts, true)
                || basename($relative) === '.e2e-revision'
            ) {
                continue;
            }
            if (self::isExportIgnored($relative, $rules)) {
                $excluded[] = $relative;
                continue;
            }
            $shipped[] = $relative;
        }
        sort($shipped);
        sort($excluded);
        return [$shipped, $excluded];
    }

    public function testNoShippedFileCarriesWorkingNotes(): void
    {
        [$shipped] = self::walk();
        $examined = 0;
        $hits = [];
        foreach ($shipped as $relative) {
            if (in_array(strtolower(pathinfo($relative, PATHINFO_EXTENSION)), self::SKIP_EXTENSIONS, true)) {
                continue;
            }
            $examined++;
            $contents = (string) file_get_contents(self::packageRoot() . '/' . $relative);
            if (preg_match_all(self::WORKING_WORDS, $contents, $m)) {
                $hits[] = $relative . ': ' . implode(', ', array_unique($m[0]));
            }
        }
        self::assertGreaterThanOrEqual(self::SHIPPED_FLOOR, $examined, 'too few shipped files examined');
        self::assertSame([], $hits, "working words in shipped files:\n" . implode("\n", $hits));
    }

    /** The parser's control: what .gitattributes names is left out, and what ships is kept. */
    public function testTheShippedSetLeavesOutWhatGitattributesExportIgnores(): void
    {
        [$shipped, $excluded] = self::walk();
        foreach (['.gitattributes', '.githooks/pre-push', 'scripts/tests/test-pre-push-verdict.sh',
            'docs/MARKETING.txt', 'phpunit.xml.dist', 'Test/Unit/Package/NoShippedFileCarriesWorkingNotesTest.php',
        ] as $mustBeExcluded) {
            self::assertContains($mustBeExcluded, $excluded, "{$mustBeExcluded} is export-ignored but was swept");
        }
        foreach (['CHANGELOG.md', 'README.md', 'registration.php', 'view/frontend/tailwind/module.css',
            'view/frontend/templates/recipe/list.phtml',
        ] as $mustShip) {
            self::assertContains($mustShip, $shipped, "{$mustShip} ships but was left out of the sweep");
        }
    }

    /** The pattern's control: each working phrase is seen, and ordinary merchant wording is not. */
    public function testThePatternSeesWorkingWordsAndNotMerchantWording(): void
    {
        $working = ['M2MAP-1078', 'SEC-222', 'the CSP cure', 'curing one', 'it cured nothing', 'a planted specimen',
            'a specimen for every rule', 'an adversarial review', 'the control that proves it', 'with the fixed form as controls',
            'and carries controls: the glob', 'three new controls', 'a positive control', 'Measured on /Users/x',
            'in ~/Sites/x', 'seen red', 'round 3', 'on the rig', 'the estate', 'bfd-rig', 'Jennifer said',
            'a mutant of the template', 'three mutants', 'a mutation of the rule', 'a sweep now checks',
            'Measured, not assumed: 47 entries', 'Measured against the builds Hyva ships',
        ];
        foreach ($working as $phrase) {
            self::assertMatchesRegularExpression(self::WORKING_WORDS, $phrase, "the sweep cannot see: {$phrase}");
        }
        $merchant = ['Controls now bind :value', 'a control that stops working when script is refused',
            'security and privacy', 'an accurate count', 'procure the ingredients', 'UTF-8', 'SHA-256', 'PSR-12',
            'text-gray-600 and mt-2', 'a rigorous check', 'sweeping the old rows', 'measured in minutes',
        ];
        foreach ($merchant as $phrase) {
            self::assertDoesNotMatchRegularExpression(self::WORKING_WORDS, $phrase, "the sweep refuses: {$phrase}");
        }
    }
}
