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
 * THE RIG'S UPLOAD CHECKS, RUN. Test/Playwright/rig/upload.sh and pw-lib.sh's pw_verify_upload and pw_verify_tree
 * decide what an E2E run records as tested. A check that has stopped refusing passes exactly like one with nothing to
 * refuse, so scripts/tests/test-pw-verify-upload.sh makes each refuse on purpose and sees the clean case accepted, and
 * reports its own denominator. This test runs it and holds the count, so a case that is dropped fails here too.
 *
 * @coversNothing
 */
#[CoversNothing]
class TheRigUploadChecksRefuseTest extends TestCase
{
    private const ROOT_MARKER = 'etc/module.xml';

    private const CASES = 43;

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

    public function testEveryUploadCheckAcceptsTheCleanTreeAndRefusesEachBadOne(): void
    {
        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        // phpcs:ignore Magento2.Security.InsecureFunction -- test only: a fixed shell test in this repository; no request input reaches the command
        $process = proc_open('bash scripts/tests/test-pw-verify-upload.sh 2>&1', $descriptors, $pipes, self::root());
        if (!is_resource($process)) {
            throw new RuntimeException('could not run scripts/tests/test-pw-verify-upload.sh');
        }
        $out = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        // phpcs:ignore Magento2.Security.InsecureFunction -- test only: see above
        $status = proc_close($process);

        self::assertSame(0, $status, "the rig's upload checks failed:\n" . $out);
        self::assertMatchesRegularExpression(
            '/^\s+' . self::CASES . ' passed, 0 failed, ' . self::CASES . ' cases$/m',
            $out,
            "the rig's upload checks did not run all " . self::CASES . " cases:\n" . $out
        );
    }
}
