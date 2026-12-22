# BlueFairy_RecipesHyva

**Free and open source (MIT).** The Hyvä theme companion for the paid `bluefairy/module-recipes` extension. Published on packagist.org; the core module is sold separately.

Hyvä theme companion for [BlueFairy_Recipes](https://hyva.bluefairydevelopment.com/recipes.html). Replaces all Luma frontend templates with Tailwind CSS and Alpine.js equivalents, gives the recipe listing a server-rendered filter and search form (submitting it reloads the page with the results), and registers Hyvä-native layout handles.

**This package is MIT-licensed and free.** It is not part of the core extension's licence agreement, and no licence key or purchase covers it. The core module it extends, `bluefairy/module-recipes`, is sold separately.

---

## Requirements

- Magento Open Source or Adobe Commerce 2.4.8 or 2.4.9 (`magento/framework ~103.0.8`). The constraint refuses 2.4.7 and earlier and any 103.1 framework.
- PHP 8.3, 8.4 or 8.5 (composer.json admits `~8.3.0||~8.4.0||~8.5.0`).
- [Hyvä Theme](https://hyva.io/) (`hyva-themes/magento2-theme-module ^1.3.11`)
- `BlueFairy_Recipes ^1.4` (the core module, installed first). Since 1.5.0 the review form posts as an ordinary form when Alpine has not run, and only the core's 1.4.0 review controller answers such a post; 1.3 answers with JSON only.

---

## Installation

```bash
# 1. This companion is free and public - no credentials needed
composer require bluefairy/module-recipes-hyva

# The core module, bluefairy/module-recipes, is a paid extension. Install it from
# wherever you bought it: your Private Packagist repository, or the Adobe Commerce
# Marketplace with your Marketplace access keys. This package requires it (^1.4)
# and composer will tell you if it is not reachable.

# 2. Enable both modules (on a Luma storefront, enable BlueFairy_Recipes alone and do not install this package)
php bin/magento module:enable BlueFairy_Recipes BlueFairy_RecipesHyva

# 3. Upgrade, compile, deploy
php bin/magento setup:upgrade
php -d memory_limit=2G bin/magento setup:di:compile
php bin/magento setup:static-content:deploy
php bin/magento cache:flush
```

### Upgrading from 1.4 or earlier

1.5.0 needs the core module at 1.4 or later, so update both packages in one command, then run step 3 above:

```bash
composer update bluefairy/module-recipes bluefairy/module-recipes-hyva
```

---

## What It Does

The module registers a `TemplateResolver` plugin that intercepts `getTemplate()` calls on any Recipes block. When a Hyvä theme is active, the plugin swaps each Luma template for its Hyvä equivalent — no layout XML changes required on the storefront side.

### Templates replaced (14 total)

| Luma template | Hyvä equivalent (full identifier) |
|---|---|
| `product/recipes-tab.phtml` | `BlueFairy_RecipesHyva::product/recipes-tab.phtml` |
| `recipe/affiliate-drawer.phtml` | `BlueFairy_RecipesHyva::recipe/affiliate-drawer.phtml` |
| `recipe/ingredients.phtml` | `BlueFairy_RecipesHyva::recipe/ingredients.phtml` |
| `recipe/list.phtml` | `BlueFairy_RecipesHyva::recipe/list.phtml` |
| `recipe/nutrition.phtml` | `BlueFairy_RecipesHyva::recipe/nutrition.phtml` |
| `recipe/reviews.phtml` | `BlueFairy_RecipesHyva::recipe/reviews.phtml` |
| `recipe/schema.phtml` | `BlueFairy_RecipesHyva::recipe/schema.phtml` |
| `recipe/share.phtml` | `BlueFairy_RecipesHyva::recipe/share.phtml` |
| `recipe/steps.phtml` | `BlueFairy_RecipesHyva::recipe/steps.phtml` |
| `recipe/submit.phtml` | `BlueFairy_RecipesHyva::recipe/submit.phtml` |
| `recipe/view.phtml` | `BlueFairy_RecipesHyva::recipe/view.phtml` |
| `widget/featured.phtml` | `BlueFairy_RecipesHyva::widget/featured.phtml` |
| `writer/list.phtml` | `BlueFairy_RecipesHyva::writer/list.phtml` |
| `writer/profile.phtml` | `BlueFairy_RecipesHyva::writer/profile.phtml` |

### Layout handles added

- `hyva_blue_recipe_index_index` — recipe listing
- `hyva_blue_recipe_index_view` — recipe detail
- `hyva_blue_recipe_index_submit` — submission form

### Storefront behaviour

- **Recipe listing** — the filters and the keyword search are a plain GET form. Press the search button (a magnifying glass in the search box) or **Apply**, or Enter in the search box, and the page reloads with the results. The chosen option carries `selected` and the search box carries the keyword, both rendered by the server, so the controls always state the page you are actually on. There is no JavaScript in this template at all.
- **Add to Cart** — the button shows a loading spinner, then a tick. Hyvä's message area says how many ingredients were added and names any that were skipped, with the reason, and the minicart updates. The button is shown only when at least one ingredient is linked to a store product.
- **Share** — every link and button shares the recipe's canonical URL. Where the browser cannot copy a link, the message shows it so it can be copied by hand.
- **Write a review** — a real `<form method="post">` carrying the form key. Alpine submits it in the background and shows a thank-you panel that says whether the review is published at once or waits for approval; where Alpine is unavailable the same form posts normally and the page comes back with a message. The rating is five native radio buttons, so it is one tab stop with arrow-key selection and it submits without JavaScript.
- **Submit a recipe** — the ingredient and step rows are added by Alpine. The two hidden JSON fields carry `value="[]"` from the server, so a form submitted before Alpine has run posts an empty list rather than an empty string. The **Add Ingredient** and **Add Step** buttons are rendered disabled and become usable when Alpine starts; with JavaScript turned off, the form says that adding ingredients and steps needs it. With core 1.5.0 or later a refused submission comes back filled in, and the form shows how large a photo may be.
  - **This form needs Alpine to start.** Until it does, each of the two buttons carries the title "Needs JavaScript; available once the page has loaded" (shown on hover, and available to screen readers browsing the page as its description), and Alpine removes it as the buttons start to work. If JavaScript is on but Alpine never starts, or this form's component fails to start, the buttons stay disabled with that title; check the browser console for the error. There is deliberately no visible message that waits for Alpine: it would appear on every page view while Alpine loads, then move the form as it disappears.
- **Affiliate drawer** — off-canvas drawer, `role="dialog"` with `aria-modal="true"`. It moves focus to its close button when opened, keeps Tab inside the panel, marks the rest of the page `inert` while it is open, closes on the Escape key and on a click on the backdrop, and returns focus to the control that opened it.

### Content Security Policy

Hyvä switches Alpine to its **CSP build** on its own whenever your `script-src` policy forbids
`unsafe-eval`, and that build resolves property and method *names* only — a call, an operator,
a ternary or a bracket index in a directive resolves to nothing and the control silently does
not run. So, in this package:

- every inline `<script>` is registered with Hyvä's CSP helper (`$hyvaCsp->registerInlineScript()`),
  which adds its hash or a nonce to the header;
- every Alpine component is registered with `Alpine.data()` and referenced by a bare name, with
  no expression in any directive — named getters and methods instead;
- no template uses `x-model`, which the CSP build cannot write back through;
- every control that matters is server-rendered markup, enhanced by Alpine rather than created
  by it.

**Use Varnish if you enforce a strict policy.** Hyvä allows the inline
scripts of a cacheable page by adding their hashes to the `Content-Security-Policy` header, and the
built-in page cache stores a page before that header is written. A page served from it then arrives
without the hashes and the browser refuses its inline scripts, Hyvä's own included. Varnish caches the
whole response, header included, so it does not have this problem.

The intent is that these templates behave the same on a store with CSP enforced and on one
without. If you run CSP, the storefront policies live under
**Stores → Configuration → Security → Content Security Policy**.

---

## Tailwind CSS Source Scanning

The Hyvä templates use Tailwind utility classes, and the theme build has to scan them. This package registers its own Tailwind source with Hyvä's configuration generator (it listens to the `hyva_config_generate_before` event, `Observer/RegisterModuleForHyvaConfig.php`), so a standard Hyvä theme needs no manual `@source` lines. After installing or upgrading the package, run:

```bash
php bin/magento hyva:config:generate
cd app/design/frontend/<Vendor>/<theme>/web/tailwind
npm ci && npm run build
php bin/magento cache:flush
```

If your theme build does not use the generated configuration, add the following `@source` directives to your child theme's Tailwind entry point instead. Adjust the relative path to match your theme's directory depth.

```css
/* BlueFairy Recipes — Hyvä templates */
@source "../../../../../../../vendor/bluefairy/module-recipes-hyva/view/frontend/**/*.phtml";
@source "../../../../../../../vendor/bluefairy/module-recipes-hyva/view/frontend/**/*.xml";
```

After adding them, rebuild your theme CSS and flush the cache:

```bash
cd app/design/frontend/<Vendor>/<theme>/web/tailwind
npm run build
php bin/magento cache:flush
```

---

## Troubleshooting

**Hyvä templates not loading**
- Confirm the module is enabled: `php bin/magento module:status BlueFairy_RecipesHyva`
- Run `php bin/magento setup:di:compile && php bin/magento cache:flush`
- Confirm your active theme extends the Hyvä base theme

**The filters do not apply**
- The listing toolbar is a form: choose your filters and press **Apply** or the search button. It does not submit on its own, by design — a page that reloads mid-word throws focus to the top of the document (WCAG 2.2 3.2.2 On Input)
- Confirm `BlueFairy_RecipesHyva` is enabled (not just `BlueFairy_Recipes`)

**A button or drawer does nothing, and the console says "Alpine is unable to interpret the following expression"**
- That is the Alpine CSP build refusing a directive. Nothing in this package's own templates should produce it — if one does, please report it with the expression from the console
- Check the same page with a child theme override removed: an override written for the plain Alpine build will fail this way under CSP

**Tailwind utility classes missing (unstyled output)**
- Run `php bin/magento hyva:config:generate`, confirm `app/etc/hyva-themes.json` has an entry whose `src` is `vendor/bluefairy/module-recipes-hyva`, and rebuild the theme CSS
- If your build does not use the generated configuration, add the `@source` directives above

---

## Full Documentation

See the core extension's own README, shipped in `bluefairy/module-recipes`, for full configuration, admin usage, ACL roles and troubleshooting.
