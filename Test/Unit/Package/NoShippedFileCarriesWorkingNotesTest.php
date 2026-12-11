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
 * Narration of earlier behaviour in template comments is NOT swept here (module-recipes also sweeps that); the
 * template headers of the drawer, list and reviews describe what the code does now.
 */
class NoShippedFileCarriesWorkingNotesTest extends TestCase
{
    /** A tracker key, less the standards documents name in the same shape; case-sensitive inside the /i pattern. */
    private const TRACKER_KEY = '(?-i:\\b(?!(?:UTF|SHA|PSR|OSL|AFL|ISO|RFC|PHP|CVE)-)[A-Z][A-Z0-9]{1,9}-\\d+\\b)';

    /**
     * The words we use while working, one alternative per entry, matched case-insensitively: module-recipes' list
     * (ShippedDocsMatchTheCodeTest) plus "measured against", which this package's templates carried. Every entry has
     * a specimen in WORKING_WORD_SPECIMENS that it alone matches (testThePatternSeesWorkingWordsAndNotMerchantWording).
     */
    private const WORKING_WORD_ALTERNATIVES = [
        self::TRACKER_KEY, 'M2MAP\b', 'BFDPROD\b', 'WPMAP\b', '\bJennifer\b', '\bcur(?:e[ds]?|ing)\b', '\bplanted\b',
        '\bspecimens?\b', '\badversarial\b', 'control that proves', '\bas controls\b', '\bcarries controls\b',
        '\bnew controls\b', 'seen (?:red|to fail)', '\bround \d+\b', '\breview rounds?\b', '\bmutants?\b',
        '\bmutation\b', '\bsweep\b', 'measured, not assumed', '\/Users\/', '~\/Sites', '\.worktrees', '\bGate [0-9]\b',
        'positive control', 'hyvatest', 'luma\.bluefairy', '\bMeasured (?:on (?:the|a|this|module)\b|20\d\d)', '\brig\b',
        '\bestate\b', '\bbfd-', '\bmeasured against\b',
    ];

    /** Each is matched by exactly one alternative above, so taking any alternative out leaves its specimen unseen. */
    private const WORKING_WORD_SPECIMENS = [
        'fixed (SEC-222)', 'M2MAP notes', 'see BFDPROD notes', 'WPMAP notes', 'Jennifer said', 'the CSP cure',
        'curing one', 'a planted file', 'a specimen', 'an adversarial review', 'the control that proves it',
        'kept as controls', 'carries controls', 'three new controls', 'seen red', 'seen to fail', 'round 3',
        'review rounds', 'a mutant of the template', 'three mutants', 'a mutation of the rule', 'mutation-proven',
        'a sweep now checks', 'Measured, not assumed: 47 entries', 'in /Users/x', 'in ~/Sites/x', 'a .worktrees path',
        'Gate 2', 'a positive control', 'hyvatest', 'luma.bluefairy', 'Measured 2026', 'measured on the box',
        'Measured on the store', 'on the rig', 'the estate', 'bfd-tools', 'Measured against the builds Hyva ships',
    ];

    private static function workingWords(): string
    {
        return '/' . implode('|', self::WORKING_WORD_ALTERNATIVES) . '/i';
    }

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
            if (preg_match_all(self::workingWords(), $contents, $m)) {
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

    /**
     * The pattern's control. Every specimen is seen by exactly ONE alternative, so taking any alternative out of the
     * list leaves its specimens unseen and this fails; every alternative has a specimen of its own, so one added
     * without a specimen fails too. Merchant wording is seen by none.
     */
    public function testThePatternSeesWorkingWordsAndNotMerchantWording(): void
    {
        $seenBy = static fn (string $text): array => array_values(array_filter(
            self::WORKING_WORD_ALTERNATIVES,
            static fn (string $alternative): bool => preg_match('/' . $alternative . '/i', $text) === 1
        ));
        $owned = [];
        foreach (self::WORKING_WORD_SPECIMENS as $specimen) {
            self::assertSame(1, preg_match(self::workingWords(), $specimen), 'the sweep cannot see: ' . $specimen);
            $by = $seenBy($specimen);
            self::assertCount(1, $by, 'not exactly one alternative sees "' . $specimen . '": ' . implode(' , ', $by));
            $owned[$by[0]] = true;
        }
        self::assertSame(
            [],
            array_values(array_diff(self::WORKING_WORD_ALTERNATIVES, array_keys($owned))),
            'an alternative with no specimen of its own'
        );
        $merchant = ['Controls now bind :value', 'a control that stops working when script is refused',
            'security and privacy', 'an accurate count', 'procure the ingredients', 'UTF-8', 'SHA-256', 'PSR-12',
            'text-gray-600 and mt-2', 'a rigorous check', 'sweeping the old rows', 'measured in minutes',
        ];
        foreach ($merchant as $phrase) {
            self::assertSame(0, preg_match(self::workingWords(), $phrase), 'the sweep refuses merchant wording: ' . $phrase);
        }
    }
}
