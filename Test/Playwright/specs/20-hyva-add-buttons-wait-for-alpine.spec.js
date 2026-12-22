// @ts-check
const { test, expect } = require('@playwright/test');

/**
 * The submission form's "Add Ingredient" and "Add Step" buttons do their work in Alpine (@click="addIngredient",
 * @click="addStep"). Until Alpine has evaluated the component, a click on them did nothing and said nothing. They are
 * now rendered disabled, with :disabled bound to the component's addLocked (false), so Alpine enables them the moment
 * they work.
 *
 * Until then each also carries a title from the server, "Needs JavaScript; available once the page has loaded", which is its accessible
 * description too, and Alpine's :title binding (bound to null) removes it. A page where Alpine never starts therefore
 * says why the buttons are disabled, without a message that appears and then moves the form.
 *
 * This holds the request for Alpine itself, so the page is exactly in that window, and requires both buttons to be
 * disabled there, with the title; then lets Alpine through and requires them enabled, without it, and adding rows. It
 * runs in both modes (strict CSP loads Alpine's CSP build, plain the standard one; either is held).
 * Store: rig/hyva-serve.sh.
 */
// True in both windows the buttons are disabled in: before Alpine has run, and with JavaScript off.
const HINT = 'Needs JavaScript; available once the page has loaded';
test("the submission form's Add buttons are disabled until Alpine runs, then work", async ({ page }) => {
    /** @type {(value?: unknown) => void} */
    let release = () => {};
    const released = new Promise((resolve) => {
        release = resolve;
    });
    const held = [];
    await page.route(
        (url) => /alpine[^/]*\.js$/i.test(url.pathname),
        async (route) => {
            held.push(route.request().url());
            await released;
            await route.continue();
        }
    );

    // Not 'domcontentloaded': Alpine is a deferred script, and deferred scripts run BEFORE that event, so holding
    // Alpine holds it too. The page is parsed all the same; the button below is waited for on its own.
    const response = await page.goto('/recipes/index/submit/', { waitUntil: 'commit' });
    expect(response?.status(), 'submission form: HTTP status').toBe(200);
    const addIngredient = page.locator('button[\\@click="addIngredient"]');
    const addStep = page.locator('button[\\@click="addStep"]');
    await expect(addIngredient).toBeVisible();
    await expect
        .poll(() => held.length, { message: 'the page asked for Alpine and the request is being held' })
        .toBeGreaterThan(0);

    await expect(addIngredient, 'before Alpine has run').toBeDisabled();
    await expect(addStep, 'before Alpine has run').toBeDisabled();
    // Why they are disabled, from the server: a title (hover) that is also the accessible description.
    for (const button of [addIngredient, addStep]) {
        await expect(button, 'before Alpine has run: the reason').toHaveAttribute('title', HINT);
        await expect(button, 'before Alpine has run: the reason, announced').toHaveAccessibleDescription(HINT);
    }

    release();
    await expect(addIngredient, 'once Alpine has run').toBeEnabled();
    await expect(addStep, 'once Alpine has run').toBeEnabled();
    for (const button of [addIngredient, addStep]) {
        await expect(button, 'once Alpine has run: no reason left behind').not.toHaveAttribute('title');
    }
    const ingredients = page.locator('input[aria-label^="Ingredient "][aria-label$=" name"]');
    const before = await ingredients.count();
    await addIngredient.click();
    await expect(ingredients).toHaveCount(before + 1);
    const steps = page.locator('textarea[aria-label^="Step "][aria-label$=" description"]');
    const stepsBefore = await steps.count();
    await addStep.click();
    await expect(steps).toHaveCount(stepsBefore + 1);
});

// With JavaScript off the buttons never work, so the page must say why instead of showing two dead buttons.
test.describe('with JavaScript off', () => {
    test.use({ javaScriptEnabled: false });

    test('the form says adding ingredients and steps needs JavaScript', async ({ page }) => {
        const response = await page.goto('/recipes/index/submit/');
        expect(response?.status(), 'submission form: HTTP status').toBe(200);
        // THIS PACKAGE'S FORM, not any form with a noscript note: the Luma template uses the same form id and the same
        // sentences, so the form is the one holding Hyvä's dashed Tailwind Add buttons, and the notes are its own.
        // getByText never matches inside <noscript> (Playwright skips it for text matching), so the notes are read
        // by element.
        const hyvaForm = page.locator('#recipe-submit-form:has(button.border-dashed)');
        await expect(hyvaForm, 'the Hyvä template rendered the form, not the Luma one').toHaveCount(1);
        const notes = hyvaForm.locator('fieldset > noscript > p');
        await expect(notes).toHaveText([
            'Adding ingredients needs JavaScript, which is turned off in this browser.',
            'Adding steps needs JavaScript, which is turned off in this browser.'
        ]);
        await expect(notes.nth(0)).toBeVisible();
        await expect(notes.nth(1)).toBeVisible();
        // The buttons' own reason is true here as well: they need JavaScript.
        for (const button of [
            hyvaForm.locator('button[\\@click="addIngredient"]'),
            hyvaForm.locator('button[\\@click="addStep"]')
        ]) {
            await expect(button, 'JavaScript off').toBeDisabled();
            await expect(button, 'JavaScript off: the reason').toHaveAttribute('title', HINT);
        }
    });
});
