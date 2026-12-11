#!/usr/bin/env node
/*
 * run-folder.js <run-dir> <theme> - after a Playwright run, finish its run folder (Developer Handbook section 5).
 * Run ON the rig by pw-lib.sh pw_e2e_end, never on a developer machine.
 *
 *   - reads <run-dir>/report/results.json (the JSON reporter's output);
 *   - copies every screenshot attachment into <run-dir>/screenshots/<spec>-<step>-<theme>.png, where <spec> is the
 *     spec file without .spec.js, <step> the test's title path (describe blocks and title) made file-safe, and a
 *     second screenshot of the same test gets -2, -3, ...;
 *   - prints the totals as key=value lines for summary.txt: total, passed, failed, flaky, skipped, screenshots, and
 *     one failed=<title> line per failed test.
 *
 * Exits 2 when results.json is missing or unreadable, or holds no test at all: a run folder without its denominator
 * is not a record, and pw_e2e_end writes that into summary.txt rather than totals of zero.
 */
'use strict';
const fs = require('fs');
const path = require('path');

const [runDir, theme] = process.argv.slice(2);
if (!runDir || !theme) {
    console.error('usage: run-folder.js <run-dir> <theme>');
    process.exit(2);
}

const resultsFile = path.join(runDir, 'report', 'results.json');
let results;
try {
    results = JSON.parse(fs.readFileSync(resultsFile, 'utf8'));
} catch (e) {
    console.error(`run-folder: cannot read ${resultsFile}: ${e.message}`);
    process.exit(2);
}

const slug = (s) =>
    String(s)
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 80) || 'untitled';

const shotsDir = path.join(runDir, 'screenshots');
fs.mkdirSync(shotsDir, { recursive: true });

const counts = { total: 0, passed: 0, failed: 0, flaky: 0, skipped: 0, screenshots: 0 };
const failed = [];
const used = new Set();

function visit(suite, titles) {
    for (const spec of suite.specs || []) {
        const file = spec.file || suite.file || 'spec';
        const specName = slug(path.basename(file).replace(/\.spec\.[cm]?[jt]s$/, ''));
        const step = slug([...titles, spec.title].join(' '));
        for (const t of spec.tests || []) {
            counts.total++;
            // The JSON reporter's own verdict per test: expected, unexpected, flaky or skipped.
            const status = { expected: 'passed', unexpected: 'failed', flaky: 'flaky', skipped: 'skipped' }[t.status];
            counts[status || 'failed']++;
            if (status !== 'passed' && status !== 'skipped' && status !== 'flaky') {
                failed.push(`${path.basename(file)} > ${[...titles, spec.title].join(' > ')}`);
            }
            for (const r of t.results || []) {
                for (const a of r.attachments || []) {
                    if (a.name !== 'screenshot' || !a.path || !fs.existsSync(a.path)) continue;
                    let name = `${specName}-${step}-${slug(theme)}`;
                    for (let n = 2; used.has(name); n++) name = `${specName}-${step}-${slug(theme)}-${n}`;
                    used.add(name);
                    fs.copyFileSync(a.path, path.join(shotsDir, `${name}.png`));
                    counts.screenshots++;
                }
            }
        }
    }
    for (const child of suite.suites || []) {
        // A file's own suite has the file name as its title; only describe() titles belong in the step.
        visit(child, child.file && child.title === child.file ? titles : [...titles, child.title]);
    }
}

for (const s of results.suites || []) visit(s, []);

for (const [k, v] of Object.entries(counts)) console.log(`${k}=${v}`);
for (const f of failed) console.log(`failed_test=${f}`);
if (counts.total === 0) {
    console.error('run-folder: results.json holds no test');
    process.exit(2);
}
