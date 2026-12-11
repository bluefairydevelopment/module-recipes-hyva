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
    // outputDir is <run folder>/test-results/<this test>.
    const workerRunDir = path.dirname(path.dirname(test.info().outputDir));
    expect(
        fs.existsSync(path.join(workerRunDir, '.runner')),
        `the runner's marker in the worker's run folder ${workerRunDir}`
    ).toBe(true);
});
