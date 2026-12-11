// @ts-check
/*
 * The runner and its workers write into ONE run folder. Each worker loads playwright.config.js again; unless the
 * runner hands it E2E_RUN_DIR, a run started without one stamps a second folder (the stamp has milliseconds) and the
 * worker's test-results land apart from the runner's report. rig/run-folder-setup.js, in the runner, marked the
 * runner's folder with .runner; this test, in a worker, requires that marker in its own folder. Needs no store.
 */
const fs = require('fs');
const path = require('path');
const { test, expect } = require('@playwright/test');

test("the worker writes into the runner's run folder", async () => {
    // Handed a folder from outside (the rig scripts export E2E_RUN_DIR), runner and workers share it whatever the
    // config does, so this would pass with the hand-over broken: it is skipped, and rig/README.md section 3 runs it
    // with the variable unset, where it can fail.
    test.skip(
        process.env.E2E_RUN_DIR_STAMPED !== '1',
        'E2E_RUN_DIR came from outside; run this spec with it unset (rig/README.md section 3)'
    );
    // outputDir is <run folder>/test-results/<this test>.
    const workerRunDir = path.dirname(path.dirname(test.info().outputDir));
    expect(
        fs.existsSync(path.join(workerRunDir, '.runner')),
        `the runner's marker in the worker's run folder ${workerRunDir}`
    ).toBe(true);
});
