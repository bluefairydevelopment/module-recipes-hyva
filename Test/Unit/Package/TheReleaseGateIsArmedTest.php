<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\Package;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * NOTHING STOOD BETWEEN A RED SUITE AND A PUBLISHED TAG OF THIS PACKAGE.
 *
 * Measured for M2MAP-993: this repository had no tracked `.githooks/pre-push` on main, so every
 * clone pushed tags ungated. The hook is now ported from module-free-gift, the estate's reference
 * copy (M2MAP-986), and this test holds the facts that decide whether it exists at all: it is
 * TRACKED and executable, a tag push is allowed by a RECORDED VERDICT naming the tree and both
 * edition pairs and by nothing else, nothing heavy runs on the machine that pushes, and THIS CLONE
 * is wired to it. A hook that is tracked and correct and not configured is the same as no hook,
 * and a clone configured for a hook that is not there is worse: git silently runs nothing.
 *
 * The hook's behaviour is also RUN, not only read: scripts/tests/test-pre-push-verdict.sh drives
 * it as git does and must show one correct verdict accepted and every refusal refused.
 *
 * Ported from module-free-gift's FreeGift/Test/Unit/Package/TheReleaseGateIsArmedTest
 * (testATagPushRunsNoHeavyToolHereAndIsRefusedWithoutAVerdict and its comment-stripper control).
 *
 * @coversNothing
 */
#[CoversNothing]
class TheReleaseGateIsArmedTest extends TestCase
{
    private const ROOT_MARKER = 'etc/module.xml';

    private const HOOK = '.githooks/pre-push';

    private const INSTRUCTION = 'gate both pairs, then RIG_VERDICT=<file> git push origin <tag>';

    private static function root(): string
    {
        $root = dirname(__DIR__, 3);
        if (!is_file($root . '/' . self::ROOT_MARKER)) {
            throw new RuntimeException(sprintf(
                'resolved the package root to %s, which does not contain %s',
                $root,
                self::ROOT_MARKER
            ));
        }

        return $root;
    }

    /**
     * Run a command in the repository root; return [exit status, stdout + stderr].
     *
     * @param string $command
     * @return array{int, string}
     */
    private static function shell(string $command): array
    {
        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        // phpcs:ignore Magento2.Security.InsecureFunction -- test only: its subject is the git repository and a shell hook; no request input reaches the command
        $process = proc_open($command, $descriptors, $pipes, self::root());
        if (!is_resource($process)) {
            throw new RuntimeException('could not run: ' . $command);
        }
        $out = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        // phpcs:ignore Magento2.Security.InsecureFunction -- test only: see above
        $status = proc_close($process);

        return [$status, $out];
    }

    private static function hook(): string
    {
        $path = self::root() . '/' . self::HOOK;
        self::assertFileExists($path, self::HOOK . ' does not exist, so no tag push of this package is gated');

        return (string) file_get_contents($path);
    }

    /** Shell source with every comment line removed. */
    private static function executableLines(string $shell): string
    {
        $kept = [];
        foreach (explode("\n", $shell) as $line) {
            $stripped = preg_replace('/^\s*#.*$/', '', $line);
            if (trim((string) $stripped) !== '') {
                $kept[] = $stripped;
            }
        }

        return implode("\n", $kept);
    }

    /**
     * What is wrong with a clone's wiring, or null when nothing is.
     *
     * @param string $hooksPath the clone's core.hooksPath, '' when unset
     * @param bool $hookIsTracked whether .githooks/pre-push is a tracked file in this clone
     * @return string|null
     */
    private static function wiringProblem(string $hooksPath, bool $hookIsTracked): ?string
    {
        if ($hooksPath !== '.githooks') {
            return "This clone's core.hooksPath is '" . $hooksPath . "', not .githooks, so the tracked "
                . "release gate is NOT running for you and a tag push here is ungated. Fix, once:\n\n"
                . "    git config core.hooksPath .githooks\n";
        }
        if (!$hookIsTracked) {
            return 'core.hooksPath points at .githooks but there is no tracked .githooks/pre-push: git '
                . 'finds nothing to run, so every push - tags included - goes out ungated and nothing '
                . 'says so.';
        }

        return null;
    }

    public function testTheHookIsTrackedAndExecutable(): void
    {
        [$status, $out] = self::shell('git ls-files -- ' . escapeshellarg(self::HOOK));
        self::assertSame(0, $status, 'git ls-files failed: ' . $out);
        self::assertSame(
            self::HOOK,
            trim($out),
            self::HOOK . ' is not tracked. An untracked hook is absent in every fresh clone, which is '
            . 'the state the gate exists to refuse.'
        );
        self::assertTrue(is_executable(self::root() . '/' . self::HOOK), 'the hook is not executable, so git will not run it');
    }

    /**
     * A TAG PUSH IS ALLOWED BY A RECORDED VERDICT AND BY NOTHING ELSE.
     *
     * Adapted from the reference: no heavy tool is invoked on this machine, no gate() runner, no
     * MAGENTO_ROOT and no GATE_LOCAL escape hatch in executable code; the verdict must name the
     * tree and carry both edition pairs; and the refusal tells the developer what to do.
     */
    public function testATagPushRunsNoHeavyToolHereAndIsRefusedWithoutAVerdict(): void
    {
        $code = self::executableLines(self::hook());
        self::assertStringContainsString('refs/tags/', $code, 'the hook does not distinguish a tag push');

        // Not "does not mention": does not INVOKE. A refusal message may name a tool.
        foreach (['phpunit', 'phpcs', 'phpstan'] as $tool) {
            self::assertDoesNotMatchRegularExpression(
                '#vendor/bin/' . $tool . '#',
                $code,
                "the hook runs {$tool} on this machine; suites belong on the test server"
            );
            self::assertDoesNotMatchRegularExpression(
                '/^\s*gate \S+ .*' . preg_quote($tool, '/') . '/m',
                $code,
                "the hook has a gate() line for {$tool}"
            );
        }
        self::assertDoesNotMatchRegularExpression('/^\s*gate\(\)/m', $code, 'the hook defines gate(), the local-gate runner');
        self::assertStringNotContainsString(
            'MAGENTO_ROOT',
            $code,
            'the hook reads MAGENTO_ROOT in executable code, so it can be pointed at a local install'
        );
        self::assertStringNotContainsString(
            'GATE_LOCAL',
            $code,
            'the hook still has a GATE_LOCAL switch, a way to gate on this machine instead'
        );

        self::assertStringContainsString('RIG_VERDICT', $code, 'the hook does not read a recorded verdict');
        foreach (['249 248', '249c 248c'] as $pair) {
            self::assertStringContainsString(
                '(installs ' . $pair . ')',
                $code,
                "the hook does not require a GREEN verdict for the {$pair} pair"
            );
        }
        self::assertMatchesRegularExpression(
            '/\^\{tree\}/',
            $code,
            'the hook matches the verdict on something other than the tree. A squash merge makes a '
            . 'new commit with an identical tree, so the commit is the wrong thing to match on'
        );
        self::assertMatchesRegularExpression('/Tag push refused/', $code, 'the hook does not refuse a tag that has no usable verdict');
        self::assertStringContainsString(self::INSTRUCTION, $code, 'a refusal does not say how to get a verdict');
    }

    public function testACommentNamingAGateDoesNotCountAsRunningIt(): void
    {
        $specimen = "#!/usr/bin/env bash\n# this hook runs vendor/bin/phpunit, GATE_LOCAL and MAGENTO_ROOT\nexit 0\n";
        $code = self::executableLines($specimen);
        self::assertStringNotContainsString('phpunit', $code, 'CONTROL: the comment stripper left a tool name from a comment');
        self::assertStringNotContainsString('MAGENTO_ROOT', $code, 'CONTROL: the comment stripper left MAGENTO_ROOT from a comment');

        $real = "gate phpunit env MAGENTO_ROOT=x \$root/vendor/bin/phpunit -c phpunit.xml.dist\n";
        $kept = self::executableLines($real);
        self::assertMatchesRegularExpression('/^\s*gate \S+ .*phpunit/m', $kept, 'CONTROL: a real gate line was not recognised');
        self::assertMatchesRegularExpression('#vendor/bin/phpunit#', $kept, 'CONTROL: a real tool call was not recognised');
        self::assertStringContainsString('MAGENTO_ROOT', $kept, 'CONTROL: a real MAGENTO_ROOT read was not recognised');
    }

    /**
     * The wiring rule against the two specimens that matter, so the clone check below is seen to
     * be able to fail: unwired, and wired to a hook that is not there.
     */
    public function testTheWiringRuleRefusesAHooksPathWithNoHookBehindIt(): void
    {
        self::assertNull(self::wiringProblem('.githooks', true), 'CONTROL: a correctly wired clone was refused');
        self::assertStringContainsString(
            'there is no tracked .githooks/pre-push',
            (string) self::wiringProblem('.githooks', false),
            'a clone wired to .githooks with no hook there was accepted'
        );
        self::assertStringContainsString(
            'git config core.hooksPath .githooks',
            (string) self::wiringProblem('', true),
            'an unwired clone was accepted'
        );
    }

    public function testThisCloneIsWiredToATrackedHook(): void
    {
        [, $hooksPath] = self::shell('git config core.hooksPath');
        [$status, $tracked] = self::shell('git ls-files -- ' . escapeshellarg(self::HOOK));
        self::assertSame(0, $status, 'git ls-files failed: ' . $tracked);

        $problem = self::wiringProblem(
            trim($hooksPath),
            trim($tracked) === self::HOOK && is_file(self::root() . '/' . self::HOOK)
        );
        self::assertNull($problem, (string) $problem);
    }

    /**
     * THE HOOK, RUN. Reading it cannot show that it refuses; only driving it can. The shell test
     * accepts one correct verdict and refuses each bad one, and reports its own denominator.
     */
    public function testTheHookAcceptsOnlyACorrectVerdictWhenRun(): void
    {
        [$status, $out] = self::shell('bash scripts/tests/test-pre-push-verdict.sh 2>&1');
        self::assertSame(0, $status, "the hook's verdict controls failed:\n" . $out);
        self::assertMatchesRegularExpression(
            '/^\s+11 passed, 0 failed, 11 cases$/m',
            $out,
            "the hook's verdict controls did not run all 11 cases:\n" . $out
        );
    }
}
