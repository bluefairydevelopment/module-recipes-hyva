// @ts-check
const path = require('path');
const { defineConfig } = require('@playwright/test');

/**
 * The Hyvä Content Security Policy check: specs/ against a THROWAWAY Hyvä store built on the rig by
 * rig/hyva-serve.sh (see rig/README.md), once with `mode strict` and once with `mode plain`. Both variables are
 * required; there is no default store.
 *
 *   BFD_HYVA_CSP_BASE_URL=http://127.0.0.1:5249 RECIPES_CSP_MODE=strict npx playwright test
 */
for (const name of ['BFD_HYVA_CSP_BASE_URL', 'RECIPES_CSP_MODE']) {
    if (!process.env[name]) {
        throw new Error(`${name} is not set (see rig/README.md)`);
    }
}
if (!['strict', 'plain'].includes(process.env.RECIPES_CSP_MODE)) {
    throw new Error('RECIPES_CSP_MODE must be strict or plain');
}

/*
 * The run folder (Developer Handbook section 5, "Where E2E results and screenshots go"): everything a run leaves
 * goes under E2E_RUN_DIR, which rig/hyva-serve.sh test sets to <UTC stamp>-<sha7> under $PW_ROOT/e2e-runs and
 * which the README copies back to the Mac before the rig is stopped. It holds report/ (the HTML report and
 * report/results.json), screenshots/ (rig/run-folder.js names them <spec>-<step>-<theme>.png), summary.txt and
 * log.txt. Run without E2E_RUN_DIR, Playwright writes a stamped folder under ./e2e-runs (git-ignored).
 */
// Whether this file stamped the folder itself (E2E_RUN_DIR unset) rather than being handed one, as the rig scripts
// hand it. Only a stamped folder exercises the hand-over to the workers below, so specs/99 runs only then.
if (!process.env.E2E_RUN_DIR) {
    process.env.E2E_RUN_DIR_STAMPED = '1';
}
const runDir = path.resolve(
    process.env.E2E_RUN_DIR || path.join(__dirname, 'e2e-runs', new Date().toISOString().replace(/[-:.]/g, ''))
);
// Every worker loads this file again, a moment later: without this its stamp would differ and its test-results land in
// another folder. Workers inherit the runner's environment, so they all take this one.
process.env.E2E_RUN_DIR = runDir;

module.exports = defineConfig({
    testDir: './specs',
    // In the runner process, before any worker: marks the run folder the RUNNER chose (specs/99 checks its worker's).
    globalSetup: './rig/run-folder-setup.js',
    outputDir: path.join(runDir, 'test-results'),
    workers: 1,
    fullyParallel: false,
    retries: 0,
    timeout: 300_000,
    expect: { timeout: 30_000 },
    // html BEFORE json: the HTML reporter empties its folder when the run ends, and reporters end in this order,
    // so a results.json written first into report/ would be deleted.
    reporter: [
        ['list'],
        ['html', { outputFolder: path.join(runDir, 'report'), open: 'never' }],
        ['json', { outputFile: path.join(runDir, 'report', 'results.json') }]
    ],
    use: {
        baseURL: process.env.BFD_HYVA_CSP_BASE_URL,
        // 'on', so a passing run has pictures too (one per test, at its end).
        screenshot: 'on',
        trace: 'retain-on-failure',
        actionTimeout: 60_000,
        navigationTimeout: 180_000
    },
    projects: [{ name: `hyva-${process.env.RECIPES_CSP_MODE}`, use: { browserName: 'chromium' } }]
});
