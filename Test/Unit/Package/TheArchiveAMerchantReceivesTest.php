<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\Package;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * WHAT A MERCHANT ACTUALLY RECEIVES, MEASURED ON THE ARTEFACT.
 *
 * Ported from the base package, which has the same test for the same reason: an
 * export-ignore rule that names a path which is not there is NOT an error. It silently
 * matches nothing and reports nothing, and that is how both packages shipped their phpunit
 * configuration to every merchant while the rule said `phpunit.xml.dist` and the file was
 * called `phpunit.xml`. The neighbouring phpstan and phpcs rules worked, which is exactly why
 * nobody looked.
 *
 * THIS PACKAGE'S OWN MEASUREMENT, 2026-11-29: `git archive origin/main | tar -t` gave 47
 * entries, one of which was `docs/MARKETING.txt` - our Adobe Marketplace listing copy. It is
 * sales material for a buyer deciding, not documentation for a merchant who has already
 * installed, and Jennifer ruled on 2026-11-28 that it must not ship. With the anchored rule
 * the archive is 46 entries. The `docs/` DIRECTORY entry remains, now empty: the rule is
 * deliberately on the file and not on the directory, because a directory rule would silently
 * swallow anything added to docs/ later - which is how an unanchored `docs/` rule once dropped
 * 15 files from Mega Menu, two of them guide PDFs.
 *
 * IT ASKS WHAT WOULD SHIP, NOT WHAT IS ON DISK. The two differ by exactly the export-ignore
 * rules, and every defect of this shape lives in that difference.
 *
 * IT RUNS THE REAL `git archive`, over a snapshot of the WORKING TREE, so a fix that is not
 * yet committed is visible. `git archive` is the oracle and `git check-attr` is not: they
 * DISAGREE, and that is worth stating. `Test/` with a trailing slash is a directory rule, so
 * the archive drops everything beneath it while check-attr answers `unspecified` for each file
 * inside - disagreeing about precisely the rules most likely to over-match.
 *
 * The working tree gets in through `git stash create`, which writes a dangling commit and
 * touches no ref, no index and no file. That matters in a shared checkout. With a clean tree
 * it prints nothing and HEAD is used.
 *
 * There is a FLOOR on the entry count, because every assertion below is an assertion of
 * ABSENCE and absence is free in an empty archive.
 *
 * @coversNothing
 */
#[CoversNothing]
class TheArchiveAMerchantReceivesTest extends TestCase
{
    private const ROOT_MARKER = 'etc/module.xml';

    /** The archive had 46 entries when this was written, 47 before the MARKETING.txt rule. */
    private const MIN_ENTRIES = 40;

    /** Patterns no merchant should ever receive. */
    private const MUST_NOT_SHIP = [
        '#(^|/)phpunit[^/]*\.xml#'       => 'a test configuration whose bootstrap and suite paths are export-ignored',
        '#(^|/)\.phpunit\.result\.cache#' => "one developer's test-run cache",
        '#(^|/)phpstan\.neon#'           => 'a static-analysis configuration',
        '#(^|/)phpcs\.xml#'              => 'a coding-standard configuration',
        '#(^|/)\.gitattributes$#'        => 'the packaging rules themselves',
        '#(^|/)\.gitignore$#'            => 'our ignore rules',
        '#(^|/)\.prettierrc#'            => 'our formatter configuration',
        '#(^|/)Test/#'                   => 'the test suite',
        '#(^|/)\.github/#'               => 'CI configuration',
        '#(^|/)\.git/#'                  => 'repository internals',
        '#(^|/)docs/MARKETING\.txt$#'    => 'our Adobe Marketplace listing copy',
        '#^\.githooks/#'                 => 'the release gate (pre-push hook)',
        '#^scripts/#'                    => "the release gate's own shell test",
    ];

    /** Files whose absence would mean the package does not work, or is not licensed. */
    private const MUST_SHIP = [
        'registration.php',
        'composer.json',
        'etc/module.xml',
        'etc/frontend/di.xml',
        // The MIT grant itself. A licence that does not reach the archive is the same as no
        // licence, and this package is the free companion whose whole point is that it is MIT.
        'LICENSE.txt',
        'README.md',
        'Plugin/TemplateResolver.php',
        'view/frontend/templates/recipe/list.phtml',
    ];

    private static function repoRoot(): string
    {
        $root = dirname(__DIR__, 3);

        if (!is_file($root . '/' . self::ROOT_MARKER)) {
            throw new RuntimeException(sprintf(
                'resolved the package root to %s, which does not contain %s - the directory '
                . 'depth is wrong and this gate was about to measure somebody else\'s package',
                $root,
                self::ROOT_MARKER
            ));
        }

        return $root;
    }

    /**
     * Run a command in the package root and return stdout, or THROW.
     *
     * A gate that reports "no forbidden entries" because the command fell over is the exact
     * failure this file exists to make impossible.
     */
    private static function git(string $command): string
    {
        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        // phpcs:ignore Magento2.Security.InsecureFunction -- test only: runs git as a child process to measure the package; no request input reaches the command
        $process = proc_open($command, $descriptors, $pipes, self::repoRoot());

        if (!is_resource($process)) {
            throw new RuntimeException('could not run: ' . $command);
        }

        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        // phpcs:ignore Magento2.Security.InsecureFunction -- test only: runs git as a child process to measure the package; no request input reaches the command
        $status = proc_close($process);

        if ($status !== 0) {
            throw new RuntimeException(sprintf(
                '`%s` exited %d: %s. This gate cannot report a clean package from a command '
                . 'that did not run',
                $command,
                $status,
                trim($err)
            ));
        }

        return $out;
    }

    /**
     * Every path `git archive` would hand a merchant, from the working tree.
     *
     * @return list<string>
     */
    private static function shippedPaths(): array
    {
        // A dangling commit of the current tracked state: writes an object and nothing else.
        // No ref moves, the index and working tree are untouched. Empty output means there is
        // nothing uncommitted, so HEAD it is.
        $snapshot = trim(self::git('git stash create')) ?: 'HEAD';

        $entries = array_values(array_filter(
            array_map('trim', explode("\n", self::git('git archive ' . $snapshot . ' | tar -t'))),
            static fn (string $line): bool => $line !== ''
        ));

        if ($entries === []) {
            throw new RuntimeException('git archive produced no entries at all');
        }

        return $entries;
    }

    // ── the search space ──────────────────────────────────────────────────────

    public function testTheArchiveIsTheSizeAPackageShouldBe(): void
    {
        $entries = self::shippedPaths();

        self::assertGreaterThanOrEqual(
            self::MIN_ENTRIES,
            count($entries),
            sprintf(
                'the archive holds %d entries where at least %d are expected. Every assertion '
                . 'below is an assertion of ABSENCE, and absence is free in an empty archive - '
                . 'this floor is what makes the rest of this file mean anything',
                count($entries),
                self::MIN_ENTRIES
            )
        );
    }

    public function testEverythingThePackageNeedsIsInThere(): void
    {
        $entries = self::shippedPaths();

        foreach (self::MUST_SHIP as $path) {
            self::assertContains(
                $path,
                $entries,
                sprintf(
                    '%s is not in the archive. This is the positive control for the exclusion '
                    . 'rules: if .gitattributes ever over-matches, the package stops working and '
                    . 'these are the files that say so first',
                    $path
                )
            );
        }
    }

    // ── the rule ──────────────────────────────────────────────────────────────

    public function testNothingOfOursReachesAMerchant(): void
    {
        $entries = self::shippedPaths();

        foreach (self::MUST_NOT_SHIP as $pattern => $what) {
            $matched = array_values(array_filter(
                $entries,
                static fn (string $entry): bool => preg_match($pattern, $entry) === 1
            ));

            self::assertSame(
                [],
                $matched,
                sprintf(
                    'the archive carries %s: %s. An export-ignore rule that names a path which '
                    . 'is not there matches nothing and reports nothing',
                    $what,
                    implode(', ', array_slice($matched, 0, 5))
                )
            );
        }
    }

    // ── controls ──────────────────────────────────────────────────────────────

    /**
     * EVERY EXCLUSION PATTERN AGAINST A SPECIMEN IT MUST MATCH.
     *
     * Each assertion above is an assertion of absence, and a pattern with a typo in it is
     * absent from everything. The specimen list is asserted to cover the pattern list exactly,
     * so a pattern added without a specimen cannot ride along unproven.
     *
     * @param string $pattern
     * @param string $specimen
     * @dataProvider exclusionSpecimens
     */
    #[DataProvider('exclusionSpecimens')]
    public function testEveryExclusionPatternMatchesItsOwnSpecimen(
        string $pattern,
        string $specimen
    ): void {
        self::assertSame(
            1,
            preg_match($pattern, $specimen),
            sprintf('positive control: %s must match %s', $pattern, $specimen)
        );

        self::assertSame(
            0,
            preg_match($pattern, 'Plugin/TemplateResolver.php'),
            sprintf('negative control: %s must not match ordinary shipped code', $pattern)
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function exclusionSpecimens(): array
    {
        $specimens = [
            '#(^|/)phpunit[^/]*\.xml#'        => 'phpunit.integration.xml.dist',
            '#(^|/)\.phpunit\.result\.cache#' => '.phpunit.result.cache',
            '#(^|/)phpstan\.neon#'            => 'phpstan.neon.dist',
            '#(^|/)phpcs\.xml#'               => 'phpcs.xml.dist',
            '#(^|/)\.gitattributes$#'         => '.gitattributes',
            '#(^|/)\.gitignore$#'             => '.gitignore',
            '#(^|/)\.prettierrc#'             => '.prettierrc',
            '#(^|/)Test/#'                    => 'Test/Unit/Package/SomethingTest.php',
            '#(^|/)\.github/#'                => '.github/workflows/ci.yml',
            '#(^|/)\.git/#'                   => '.git/config',
            '#(^|/)docs/MARKETING\.txt$#'     => 'docs/MARKETING.txt',
            '#^\.githooks/#'                  => '.githooks/pre-push',
            '#^scripts/#'                     => 'scripts/tests/test-pre-push-verdict.sh',
        ];

        $cases = [];
        foreach ($specimens as $pattern => $specimen) {
            $cases[$specimen] = [$pattern, $specimen];
        }

        return $cases;
    }

    /** Every forbidden pattern needs a specimen, or it is unproven. */
    public function testThePatternListAndTheSpecimenListAgree(): void
    {
        $patterns = array_keys(self::MUST_NOT_SHIP);
        $covered  = array_map(
            static fn (array $case): string => $case[0],
            array_values(self::exclusionSpecimens())
        );

        sort($patterns);
        sort($covered);

        self::assertSame(
            $patterns,
            $covered,
            'a MUST_NOT_SHIP pattern has no specimen, so nothing proves it can match anything'
        );
    }

    /**
     * AND THE EMPTY docs/ ENTRY IS EXPECTED, SO IT CANNOT BE MISREAD LATER.
     *
     * The rule is on the file, not the directory, so `git archive` still emits the now-empty
     * `docs/` entry. That is harmless and it is deliberate: a `/docs/` directory rule would
     * silently swallow a file added there later, which is the over-match that cost Mega Menu
     * two guide PDFs. Stated here so the next reader does not "tidy it up" into that trap.
     */
    public function testTheMarketingCopyIsGoneWhileTheDirectoryRuleIsNotUsed(): void
    {
        $entries = self::shippedPaths();

        self::assertNotContains('docs/MARKETING.txt', $entries);
        self::assertContains(
            'docs/',
            $entries,
            'the docs/ entry has gone too, which means a DIRECTORY rule was used - anything '
            . 'added to docs/ later would then be dropped with no warning'
        );
        self::assertFileExists(
            self::repoRoot() . '/docs/MARKETING.txt',
            'the listing copy has been deleted rather than export-ignored; we still need it'
        );
    }
}
