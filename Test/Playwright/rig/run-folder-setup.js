// @ts-check
/*
 * Playwright's globalSetup: runs ONCE, in the runner process, before any worker starts. It leaves a marker, .runner,
 * in the run folder the runner chose (the parent of its outputDir), so that specs/99-one-run-folder checks, from inside
 * a worker, that the worker writes into that same folder. rig/pw-lib.sh pw_e2e_end removes the marker.
 */
const fs = require('fs');
const path = require('path');

/** @param {import('@playwright/test').FullConfig} config */
module.exports = async (config) => {
    const runDir = path.dirname(config.projects[0].outputDir);
    fs.mkdirSync(runDir, { recursive: true });
    fs.writeFileSync(path.join(runDir, '.runner'), `${process.pid}\n`);
};
