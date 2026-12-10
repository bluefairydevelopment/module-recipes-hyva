// @ts-check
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

module.exports = defineConfig({
    testDir: './specs',
    workers: 1,
    fullyParallel: false,
    retries: 0,
    timeout: 300_000,
    expect: { timeout: 30_000 },
    reporter: [['list']],
    use: {
        baseURL: process.env.BFD_HYVA_CSP_BASE_URL,
        screenshot: 'only-on-failure',
        trace: 'retain-on-failure',
        actionTimeout: 60_000,
        navigationTimeout: 180_000
    },
    projects: [{ name: `hyva-${process.env.RECIPES_CSP_MODE}`, use: { browserName: 'chromium' } }]
});
