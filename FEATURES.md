# BlueFairy_RecipesHyva — Features

Hyvä theme companion for BlueFairy_Recipes. Free and open source under the MIT licence; the core module is sold separately.

---

## Template Overrides (14 templates)

All Luma `.phtml` templates are replaced with Tailwind CSS + Alpine.js equivalents via a `TemplateResolver` plugin. No layout XML changes are needed on the storefront.

- **Recipe listing** (`list.phtml`) — card grid with filter panel and keyword search
- **Recipe detail** (`view.phtml`) — hero, meta badges, writer attribution
- **Ingredients** (`ingredients.phtml`) — ingredient list with add-to-cart and affiliate drawer trigger
- **Steps** (`steps.phtml`) — numbered cooking instructions
- **Nutrition** (`nutrition.phtml`) — nutritional facts table (populated fields only)
- **Schema** (`schema.phtml`) — Schema.org `Recipe` JSON-LD output
- **Reviews** (`reviews.phtml`) — approved reviews list and write-a-review form
- **Recipe share** (`share.phtml`) — social share buttons using the native Web Share API with per-platform fallbacks
- **Submit** (`submit.phtml`) — customer recipe submission form
- **Writer profile** (`writer/profile.phtml`) — full profile page with recipe grid
- **Writer listing** (`writer/list.phtml`) — grid of all writers, each linking to its profile
- **Featured widget** (`widget/featured.phtml`) — CMS widget recipe cards
- **Product recipes tab** (`product/recipes-tab.phtml`) — product page tab wrapper
- **Affiliate drawer** (`recipe/affiliate-drawer.phtml`) — off-canvas affiliate links panel

---

## Storefront Behaviour

- **Server-rendered filters and search** — the recipe listing's toolbar is a plain GET form with a search button (a magnifying glass in the search box) and an Apply button. Submitting it reloads the page with the results. The selected option and the keyword are rendered by the server, so the controls state the page you are on; Clear is an ordinary link. There is no JavaScript in this template.
- **Add-to-cart feedback** — reactive button state (idle → loading spinner → success tick) when adding the linked ingredient products to the cart, a message that says how many were added and names any that were skipped, and an updated minicart. The button is shown only when an ingredient is linked to a store product.
- **Review form** — a real posting form with the form key. Alpine submits it in the background and shows a thank-you panel with the store's answer (published, or waiting for approval); the same form posts normally where Alpine is unavailable. The rating is a native radio group: one tab stop, arrow-key selection, and it submits with no JavaScript.
- **Submission form** — with core 1.5.0 or later, a refused submission comes back filled in and the form shows how large a photo may be. No page links to the form; add the link to `/recipes/index/submit` yourself.
- **Affiliate drawer** — off-canvas slide-in panel listing affiliate ingredient links. It moves focus to its close button on open, traps Tab inside the panel, marks the rest of the page `inert`, closes on the Escape key and on a click on the backdrop, and restores focus to the control that opened it.

---

## Content Security Policy

Hyvä loads the Alpine **CSP build** by itself whenever `script-src` forbids `unsafe-eval`, and that build resolves property and method names only. These templates are written for it:

- every inline `<script>` is registered with Hyvä's CSP view model, so the policy admits it;
- every component is registered with `Alpine.data()` and referenced by a bare name;
- no directive contains a call, an operator, a ternary, a bracket index or an object literal — named getters and methods instead;
- no template uses `x-model`, which the CSP build cannot write back through;
- controls are server-rendered markup that Alpine enhances, not markup Alpine creates, so the page is usable where it does not run.

**Use Varnish if you enforce a strict policy.** Hyvä allows the inline
scripts of a cacheable page by adding their hashes to the `Content-Security-Policy` header, and the
built-in page cache stores a page before that header is written. A page served from it then arrives
without the hashes and the browser refuses its inline scripts, Hyvä's own included. Varnish caches the
whole response, header included, so it does not have this problem.

Automated tests over all 14 templates enforce each of the points in the list above, with the Alpine CSP build's own evaluator as the reference.

---

## Layout Handles

Three Hyvä-specific layout handles allow Hyvä-aware blocks and containers to be targeted independently from Luma:

| Handle | Page |
|---|---|
| `hyva_blue_recipe_index_index` | Recipe listing (`/recipes/`) |
| `hyva_blue_recipe_index_view` | Recipe detail (`/recipes/{url-key}`) |
| `hyva_blue_recipe_index_submit` | Submission form (`/recipes/index/submit`) |

---

## Developer Notes

- Template swapping is implemented as an `after` plugin on `\Magento\Framework\View\Element\Template::getTemplate()` — no layout XML overrides required
- `TemplateResolver` uses a typed `private const array TEMPLATE_MAP` (PHP 8.3 syntax) covering all 14 recipe templates
- No additional database tables or cron jobs. One observer is registered — `RegisterModuleForHyvaConfig` on the `hyva_config_generate_before` event — which adds this module's templates to the Hyvä Tailwind build (see the README's Tailwind CSS Source Scanning section)
- A navigation plugin (`Plugin/Navigation/AddRecipesLink.php`) adds the Recipes link to the Hyvä menu, using the Enabled, Show in Navigation Menu and Navigation Menu Label settings
