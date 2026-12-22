// @ts-check
const { test, expect } = require('@playwright/test');

/**
 * A refused submission comes back filled in, rows included, and a photo that is too large is noticed before it is
 * sent. Runs in both modes (strict CSP and plain). Needs a core that keeps the draft (1.4.1).
 * Store: rig/hyva-serve.sh.
 */
const FORM = '/recipes/index/submit/';

test('a refused submission comes back with everything that was typed', async ({ page }) => {
    await page.goto(FORM);
    await page.locator('button[\\@click="addIngredient"]').click();
    await page.getByLabel('Ingredient 1 amount').fill('1 cup');
    await page.getByLabel('Ingredient 1 name').fill('crème "double"');
    await page.locator('button[\\@click="addStep"]').click();
    await page.getByLabel('Step 1 description').fill('Whisk.');
    // Spaces satisfy the browser's own check and not the server's.
    await page.fill('#submit-title', '   ');
    await page.fill('#submit-description', 'Kept text');
    await page.locator('#recipe-submit-form button[type="submit"]').click();

    await expect(page).toHaveURL(/\/recipes\/index\/submit\/draft\/1/);
    await expect(page.locator('#submit-description')).toHaveValue('Kept text');
    await expect(page.getByLabel('Ingredient 1 amount')).toHaveValue('1 cup');
    await expect(page.getByLabel('Ingredient 1 name')).toHaveValue('crème "double"');
    await expect(page.getByLabel('Step 1 description')).toHaveValue('Whisk.');
    expect(JSON.parse(await page.locator('input[name="steps_json"]').inputValue())).toEqual([
        { sort_order: 1, description: 'Whisk.' }
    ]);

    await page.goto(FORM);
    await expect(page.locator('#submit-description')).toHaveValue('');
});

test('a photo above the limit is named and the form is not valid', async ({ page }) => {
    await page.goto(FORM);
    await expect(page.locator('button[\\@click="addStep"]')).toBeEnabled();
    const input = page.locator('#submit-thumbnail');
    const limit = Number(await input.getAttribute('data-max-bytes'));
    expect(limit).toBeGreaterThan(0);
    await input.setInputFiles({ name: 'large.jpg', mimeType: 'image/jpeg', buffer: Buffer.alloc(limit + 1) });
    await expect(page.locator('#submit-thumbnail-error')).toContainText('This photo is too large.');
    expect(await input.evaluate((field) => field.matches(':invalid'))).toBe(true);

    await input.setInputFiles([]);
    await expect(page.locator('#submit-thumbnail-error')).toHaveText('');
});
