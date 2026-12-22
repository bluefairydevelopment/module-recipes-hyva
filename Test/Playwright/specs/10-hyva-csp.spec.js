// @ts-check
const { test, expect } = require('@playwright/test');

/**
 * Every storefront page this package renders, on a Hyvä store, with 0 console errors, 0 page errors, 0 Alpine
 * warnings and 0 Content Security Policy violations - and the Alpine components visibly working, because a page
 * where Alpine never ran is also free of errors.
 *
 * RECIPES_CSP_MODE says which store this is, and the response headers must agree:
 *   strict - Hyva/default-csp with an ENFORCED Content-Security-Policy whose script-src has neither
 *            'unsafe-inline' nor 'unsafe-eval' (Hyvä then loads Alpine's CSP build);
 *   plain  - Hyva/default with no enforced Content-Security-Policy header.
 * Store: rig/hyva-serve.sh, with the base module's demo content. Never a live or shared store.
 */
const MODE = process.env.RECIPES_CSP_MODE;

/** Collect what must stay at zero: console errors, page errors, CSP violations (enforced or report-only). */
async function watch(page) {
    const found = { consoleErrors: [], pageErrors: [], csp: [], warnings: [] };
    await page.addInitScript(() => {
        window.__cspViolations = [];
        document.addEventListener('securitypolicyviolation', (e) => {
            window.__cspViolations.push(`${e.disposition} ${e.violatedDirective} ${e.blockedURI} ${e.sample || ''}`);
        });
    });
    page.on('console', (msg) => {
        const text = msg.text();
        if (/Content[- ]Security[- ]Policy|Refused to (execute|load|apply|evaluate)/i.test(text)) {
            found.csp.push(text);
        } else if (msg.type() === 'error') {
            found.consoleErrors.push(text);
        } else if (msg.type() === 'warning') {
            found.warnings.push(text);
        }
    });
    page.on('pageerror', (err) => found.pageErrors.push(String(err)));
    return found;
}

async function assertClean(page, found, where) {
    const events = await page.evaluate(() => window.__cspViolations || []);
    console.log(
        `[${MODE}] ${where}: console errors ${found.consoleErrors.length}, page errors ${found.pageErrors.length}, ` +
            `CSP console ${found.csp.length}, CSP events ${events.length}, warnings ${found.warnings.length}`
    );
    // The Alpine CSP build reports an expression it cannot run as a console WARNING, not an error.
    expect(
        found.warnings.filter((w) => /Alpine/.test(w)),
        `${where}: Alpine warnings`
    ).toEqual([]);
    expect(found.consoleErrors, `${where}: console errors`).toEqual([]);
    expect(found.pageErrors, `${where}: page errors`).toEqual([]);
    expect(found.csp, `${where}: CSP console messages`).toEqual([]);
    expect(events, `${where}: securitypolicyviolation events`).toEqual([]);
}

function assertMode(response, where) {
    const h = response.headers();
    const enforced = h['content-security-policy'] || '';
    if (MODE === 'strict') {
        const scriptSrc = (enforced.match(/script-src[^;]*/) || [''])[0];
        expect(scriptSrc, `${where}: strict store enforces a script-src`).not.toBe('');
        expect(scriptSrc, `${where}: strict script-src`).not.toContain("'unsafe-inline'");
        expect(scriptSrc, `${where}: strict script-src`).not.toContain("'unsafe-eval'");
    } else {
        expect(enforced, `${where}: plain store enforces no CSP`).toBe('');
    }
}

async function visit(page, url, where) {
    const response = await page.goto(url);
    expect(response?.status(), `${where}: HTTP status`).toBe(200);
    assertMode(response, where);
    return response;
}

test('recipe list, a recipe, the writer list and a writer profile: no errors, no violations', async ({ page }) => {
    const found = await watch(page);

    await visit(page, '/recipes', 'recipe list');
    const recipeLinks = page.locator('article a[href]');
    expect(await recipeLinks.count(), 'the demo content lists at least one recipe').toBeGreaterThan(0);
    await page.waitForTimeout(1500);
    await assertClean(page, found, 'recipe list');

    const recipeUrl = await recipeLinks.first().getAttribute('href');
    await visit(page, String(recipeUrl), 'recipe page');
    // The share component is a registered Alpine.data() component; its buttons only exist once it has run.
    await expect(page.locator('[x-data="blueRecipeShare"]')).toHaveCount(1);
    await page.waitForTimeout(1500);
    await assertClean(page, found, 'recipe page');

    await visit(page, '/recipes/chef/', 'writer list');
    const writerLinks = page.locator('li a.block[href]');
    expect(await writerLinks.count(), 'the demo content lists at least one writer').toBeGreaterThan(0);
    await page.waitForTimeout(1500);
    await assertClean(page, found, 'writer list');

    await visit(page, String(await writerLinks.first().getAttribute('href')), 'writer profile');
    await page.waitForTimeout(1500);
    await assertClean(page, found, 'writer profile');
});

test('the review form validates in the browser: Alpine runs', async ({ page }) => {
    const found = await watch(page);
    await visit(page, '/recipes', 'recipe list');
    await visit(page, String(await page.locator('article a[href]').first().getAttribute('href')), 'recipe page');

    const form = page.locator('#recipe-review-form');
    await expect(form, 'guest reviews are on in this store, so the form is rendered').toHaveCount(1);
    await expect(page.locator('#review-nickname-error')).toBeHidden();
    // Spaces satisfy the browser's `required`, so the submit event fires; the component's own validation trims
    // them and refuses. That message and the red border exist only if Alpine evaluated the component.
    await page.locator('#review-nickname').fill('   ');
    await page.locator('#review-text').fill('   ');
    await form.locator('button[type="submit"]').click();
    await expect(page.locator('#review-nickname-error')).toBeVisible();
    await expect(page.locator('#review-nickname-error')).not.toHaveText('');
    await expect(page.locator('#review-nickname')).toHaveClass(/border-red-400/);
    await page.waitForTimeout(1000);
    await assertClean(page, found, 'review form');
});

test('the recipe submission form adds and removes rows: Alpine runs', async ({ page }) => {
    const found = await watch(page);
    await visit(page, '/recipes/index/submit/', 'submission form');

    const ingredients = page.locator('input[aria-label^="Ingredient "][aria-label$=" name"]');
    const before = await ingredients.count();
    await page.locator('button[\\@click="addIngredient"]').click();
    await expect(ingredients).toHaveCount(before + 1);
    await page.locator('button[\\@click="addIngredient"]').click();
    await expect(ingredients).toHaveCount(before + 2);
    await page.locator('button[\\@click="removeIngredient"]').last().click();
    await expect(ingredients).toHaveCount(before + 1);

    const steps = page.locator('button[\\@click="removeStep"]');
    const stepsBefore = await steps.count();
    await page.locator('button[\\@click="addStep"]').click();
    await expect(steps).toHaveCount(stepsBefore + 1);

    // What the form will POST for the steps: the text under `description`, the key the core's moderator view and its
    // approval read. Sent as `instruction`, the moderator saw "No steps were submitted."
    await page.locator('textarea[aria-label^="Step "][aria-label$=" description"]').last().fill('Mix everything.');
    const posted = JSON.parse(await page.locator('input[name="steps_json"]').inputValue());
    expect(posted[posted.length - 1], 'the last step row as the form will post it').toEqual({
        sort_order: posted.length,
        description: 'Mix everything.'
    });

    await page.waitForTimeout(1000);
    await assertClean(page, found, 'submission form');
});
