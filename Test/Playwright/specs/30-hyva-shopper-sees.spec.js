// @ts-check
const { test, expect } = require('@playwright/test');

/**
 * What a shopper SEES after each action on the recipe pages: the message in Hyvä's message area, the number on the
 * cart icon, the thank-you panel, a shared address that opens, and where the keyboard is afterwards.
 * Runs in both modes. Store: rig/hyva-serve.sh, whose demo content links one recipe ingredient to a product.
 */
const ADD = 'button[\\@click="addStoreIngredients"]';
const messages = (page) => page.locator('#messages .message');
const cartCount = (page) => page.locator('#menu-cart-icon span[x-text="summaryCount"]');

async function recipeUrls(page) {
    const response = await page.goto('/recipes');
    expect(response?.status(), 'recipe list: HTTP status').toBe(200);
    const urls = await page.locator('article a[href]').evaluateAll((links) => [
        ...new Set(links.map((link) => /** @type {HTMLAnchorElement} */ (link).href))
    ]);
    expect(urls.length, 'the demo content lists at least one recipe').toBeGreaterThan(0);
    return urls;
}

/** Opens the first recipe that offers the add-to-cart button, and returns its URL. */
async function openRecipeWithStoreIngredients(page) {
    for (const url of await recipeUrls(page)) {
        await page.goto(url);
        if ((await page.locator(ADD).count()) > 0) {
            return url;
        }
    }
    throw new Error('no demo recipe has an ingredient linked to a product');
}

/** Clicks add-to-cart with the controller's answer replaced by `answer`. */
async function addWithAnswer(page, answer) {
    await openRecipeWithStoreIngredients(page);
    await page.route(/\/recipes\/ajax\/addtocart/, (route) => route.fulfill({ json: answer }));
    await page.locator(ADD).click();
}

test('adding the ingredients says so, shows the tick and updates the cart icon', async ({ page }) => {
    await openRecipeWithStoreIngredients(page);
    await expect(cartCount(page), 'an empty cart shows no number').toBeHidden();

    const [response] = await Promise.all([
        page.waitForResponse(/\/recipes\/ajax\/addtocart/),
        page.locator(ADD).click()
    ]);
    const answer = await response.json();
    expect(answer.added.length, 'the store really added something').toBeGreaterThan(0);

    await expect(messages(page)).toHaveClass(/success/);
    await expect(messages(page)).toContainText(`${answer.added.length} ingredient(s) added to cart.`);
    await expect(page.locator(ADD)).toContainText('Added!');
    await expect(cartCount(page)).toBeVisible();
    await expect(cartCount(page)).toHaveText(String(answer.cart_count));
});

test('skipped ingredients are named with the reason, as text and not as markup', async ({ page }) => {
    await addWithAnswer(page, {
        added: [{ name: 'Flour', qty: 1 }],
        skipped: [{ name: '<b>Milk</b> & $& cream', reason: 'Out of stock.' }]
    });
    await expect(messages(page)).toHaveClass(/success/);
    await expect(messages(page)).toContainText(
        '1 ingredient(s) added to cart. Skipped: <b>Milk</b> & $& cream (Out of stock.)'
    );
    await expect(page.locator('#messages b'), 'the name was not rendered as HTML').toHaveCount(0);
});

test('a refused add and an add of nothing are errors, without the tick', async ({ page }) => {
    await addWithAnswer(page, { error: true, message: 'Invalid form key.' });
    await expect(messages(page)).toHaveClass(/error/);
    await expect(messages(page)).toContainText('Invalid form key.');
    await expect(page.locator(ADD)).toContainText('Add Store Ingredients to Cart');

    await page.unrouteAll();
    await addWithAnswer(page, { added: [], skipped: [] });
    await expect(messages(page)).toHaveClass(/error/);
    await expect(messages(page)).toContainText('No ingredients could be added to cart.');
    await expect(page.locator(ADD)).toContainText('Add Store Ingredients to Cart');
});

test('a second visitor adds to the cart from a page the cache stored for the first', async ({ browser, page }) => {
    const url = await openRecipeWithStoreIngredients(page);

    const context = await browser.newContext();
    try {
        const second = await context.newPage();
        const response = await second.goto(url);
        // Magento answers this header in developer mode, which is what hyva-serve.sh sets.
        expect(response?.headers()['x-magento-cache-debug'], 'served from the full page cache').toBe('HIT');
        const cachedKey = ((await response?.text()) || '').match(/name="form_key"[^>]*value="([^"]+)"/)?.[1];
        expect(cachedKey, 'the cached page carries a form key').toBeTruthy();

        const [request] = await Promise.all([
            second.waitForRequest(/\/recipes\/ajax\/addtocart/),
            second.locator(ADD).click()
        ]);
        const sentKey = new URLSearchParams(request.postData() || '').get('form_key');
        const ownKey = (await context.cookies()).find((cookie) => cookie.name === 'form_key')?.value;
        expect(sentKey, "the visitor's own key").toBe(ownKey);
        expect(sentKey, 'not the key in the cached page').not.toBe(cachedKey);

        await expect(messages(second)).toHaveClass(/success/);
        await expect(messages(second)).toContainText('added to cart.');
        await expect(cartCount(second)).toBeVisible();
    } finally {
        await context.close();
    }
});

test('while the ingredients are added the button keeps the focus and adds nothing twice', async ({ page }) => {
    await openRecipeWithStoreIngredients(page);
    /** @type {Array<() => void>} */
    const held = [];
    await page.route(/\/recipes\/ajax\/addtocart/, async (route) => {
        await new Promise((resolve) => held.push(() => resolve(undefined)));
        await route.fulfill({ json: { added: [], skipped: [] } });
    });

    const button = page.locator(ADD);
    await button.focus();
    await page.keyboard.press('Enter');
    await expect(button).toHaveAttribute('aria-disabled', 'true');
    await expect(button).toHaveAttribute('aria-busy', 'true');
    await page.keyboard.press('Enter');
    await expect(button).toBeFocused();
    expect(held).toHaveLength(1);

    held[0]();
    await expect(messages(page)).toContainText('No ingredients could be added to cart.');
    await expect(button).not.toHaveAttribute('aria-disabled', 'true');
    await expect(button).toBeFocused();
});

async function sendReview(page) {
    await page.locator('#review-nickname').fill('Test shopper');
    await page.locator('label[for="review-rating-4"]').click();
    await page.locator('#review-text').fill('Turned out well.');
    const [response] = await Promise.all([
        page.waitForResponse(/\/recipes\/ajax\/review/),
        page.locator('#recipe-review-form button[type="submit"]').click()
    ]);
    return response.json();
}

test('a review is thanked for in the words of the store, and a refused one says why', async ({ page }) => {
    const [url] = await recipeUrls(page);
    await page.goto(url);
    const panel = page.locator('[x-text="thanksText"]');

    const accepted = await sendReview(page);
    expect(accepted.success, `the first review is accepted: ${accepted.message}`).toBe(true);
    await expect(panel).toHaveText(accepted.message);
    await expect(panel, 'the form that held the focus is gone').toBeFocused();
    await expect(messages(page)).toHaveClass(/success/);

    // The same visitor again at once: the store refuses it.
    await page.goto(url);
    const refused = await sendReview(page);
    expect(refused.success, 'the second review is refused').toBe(false);
    await expect(messages(page)).toHaveClass(/error/);
    await expect(messages(page)).toContainText(refused.message);
    await expect(panel).toHaveCount(0);
    await expect(page.locator('#review-text'), 'what was typed is still there').toHaveValue('Turned out well.');
});

test('while a review is sent the button keeps the focus and sends nothing twice', async ({ page }) => {
    const [url] = await recipeUrls(page);
    /** @type {Array<() => void>} */
    const held = [];
    await page.route(/\/recipes\/ajax\/review/, async (route) => {
        await new Promise((resolve) => held.push(() => resolve(undefined)));
        await route.fulfill({ json: { success: false, message: 'Please wait a minute.' } });
    });
    await page.goto(url);
    await page.locator('#review-nickname').fill('Test shopper');
    await page.locator('label[for="review-rating-4"]').click();
    await page.locator('#review-text').fill('Turned out well.');

    const button = page.locator('#recipe-review-form button[type="submit"]');
    await button.focus();
    await page.keyboard.press('Enter');
    await expect(button).toHaveAttribute('aria-disabled', 'true');
    await page.keyboard.press('Enter');
    await expect(button).toBeFocused();
    expect(held).toHaveLength(1);

    held[0]();
    await expect(messages(page)).toContainText('Please wait a minute.');
    await expect(button).not.toHaveAttribute('aria-disabled', 'true');
    await expect(button).toBeFocused();
});

/** Gives the page a share sheet that ends as `outcome` says, and records what was handed to it. */
async function withShareSheet(page, outcome) {
    await page.addInitScript((name) => {
        Object.defineProperty(navigator, 'share', {
            configurable: true,
            value: async (data) => {
                /** @type {any} */ (window).__shared = data;
                if (name) {
                    throw new DOMException('stopped', name);
                }
            }
        });
    }, outcome);
}

/** Opens the first recipe with the platform buttons showing: no share sheet, and the given clipboard. */
async function openRecipeWithClipboard(page, works) {
    await page.addInitScript((clipboardWorks) => {
        Object.defineProperty(navigator, 'share', { configurable: true, value: undefined });
        Object.defineProperty(navigator, 'clipboard', {
            configurable: true,
            value: clipboardWorks
                ? {
                      writeText: async (text) => {
                          /** @type {any} */ (window).__copied = text;
                      }
                  }
                : undefined
        });
    }, works);
    const [url] = await recipeUrls(page);
    await page.goto(url);
}

async function assertOpens(page, address, how) {
    expect(address, how).toBe(await page.locator('link[rel="canonical"]').getAttribute('href'));
    const response = await page.request.get(address, { maxRedirects: 0 });
    expect(response.status(), `${how}: ${address}`).toBe(200);
}

test('every shared address opens the recipe', async ({ page }) => {
    await openRecipeWithClipboard(page, true);

    const facebook = await page.locator('a[href*="facebook.com/sharer"]').getAttribute('href');
    await assertOpens(page, new URL(String(facebook)).searchParams.get('u'), 'Facebook link');

    await page.locator('button[\\@click="copyPageUrl"]').click();
    await expect(messages(page)).toContainText('Link copied to clipboard!');
    await assertOpens(page, await page.evaluate(() => /** @type {any} */ (window).__copied), 'copied link');
});

test('a browser without a clipboard shows the link to copy', async ({ page }) => {
    await openRecipeWithClipboard(page, false);
    await page.locator('button[\\@click="copyPageUrl"]').click();
    await expect(messages(page)).toHaveClass(/error/);
    await expect(messages(page)).toContainText(
        String(await page.locator('link[rel="canonical"]').getAttribute('href'))
    );
});

test('closing the share sheet keeps the Share button and the focus on it', async ({ page }) => {
    await withShareSheet(page, 'AbortError');
    const [url] = await recipeUrls(page);
    await page.goto(url);
    const share = page.locator('button[\\@click="shareNative"]');
    await share.click();
    await expect.poll(() => page.evaluate(() => Boolean(/** @type {any} */ (window).__shared))).toBe(true);
    await assertOpens(page, await page.evaluate(() => /** @type {any} */ (window).__shared.url), 'share sheet');
    await expect(share).toBeVisible();
    await expect(share).toBeFocused();
});

test('a share sheet that fails gives way to the platform links, with the focus on the first', async ({ page }) => {
    await withShareSheet(page, 'NotAllowedError');
    const [url] = await recipeUrls(page);
    await page.goto(url);
    const share = page.locator('button[\\@click="shareNative"]');
    await share.click();
    await expect(share).toBeHidden();
    await expect(page.locator('[x-ref="platforms"]').locator('a, button').first()).toBeFocused();
});

test('submission rows are numbered, and removing one keeps the keyboard in the list', async ({ page }) => {
    await page.goto('/recipes/index/submit/');
    const add = page.locator('button[\\@click="addIngredient"]');
    await expect(add).toBeEnabled();
    for (const name of ['Flour', 'Milk', 'Eggs']) {
        await add.click();
        await page.locator('input[aria-label$=" name"]').last().fill(name);
    }
    await expect(page.getByLabel('Ingredient 3 name', { exact: true })).toHaveValue('Eggs');

    // The last row's own button goes away with it; the first row is taken over by the one after it.
    await page.getByRole('button', { name: 'Remove ingredient 3', exact: true }).click();
    await expect(page.getByLabel('Ingredient 2 amount', { exact: true })).toBeFocused();
    await page.getByRole('button', { name: 'Remove ingredient 1', exact: true }).click();
    await expect(page.getByLabel('Ingredient 1 name', { exact: true })).toHaveValue('Milk');
    await expect(page.getByLabel('Ingredient 1 amount', { exact: true })).toBeFocused();
    await page.getByRole('button', { name: 'Remove ingredient 1', exact: true }).click();
    await expect(add).toBeFocused();
});
