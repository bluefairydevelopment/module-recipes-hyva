# Changelog — BlueFairy_RecipesHyva

## 1.5.1 — 2026-12-21

**Requires `hyva-themes/magento2-theme-module` 1.3.11 or later** (`^1.3.11`; it was `^1.0`). The templates use a
part of the Hyvä theme module that older releases do not have.

Works with `bluefairy/module-recipes` 1.4.0 and later. To update both packages in one command:

```bash
composer update bluefairy/module-recipes bluefairy/module-recipes-hyva
```

The templates use new Tailwind classes, so rebuild your theme's CSS after updating (see the README's
Tailwind CSS Source Scanning section).

### Fixed — submission form (needs `bluefairy/module-recipes` 1.5.0; with 1.4.0 the form works as before)

- **A recipe submission that is refused comes back with everything that was typed**, ingredients and steps
  included. The shopper only has to choose the photo again.
- **The submission form shows how large a photo may be**, and says that a photo is too large before it is sent.

### Fixed — messages and add to cart

- **Add Store Ingredients to Cart now says what happened.** Products were added, but the shopper saw no
  message, no tick and no change in the minicart. The page now says how many ingredients were added,
  names those that were skipped and why, shows the tick and updates the minicart.
- **Add to cart works on pages served from the full page cache.** The request could carry a form key
  that was not the visitor's own, and was refused.
- **The messages of the review form and the share buttons are shown.** They were sent to an event
  Hyvä does not listen to, so a refused review gave no reason.
- **The add-to-cart button is shown only when an ingredient is linked to a store product.**

### Fixed — sharing, reviews and writer pages

- **Shared links open the recipe.** Every share link and the copied link led to a "not found" page.
- **Copying the link never fails silently.** Where the browser cannot copy, the message shows the link.
- **The thank-you text after a review matches the store's approval setting.** It said "pending
  approval" also on stores that publish reviews at once.
- **A writer's page shows the whole range of servings** of a recipe, such as "4–6". It showed only the
  smaller number.
- **Review dates follow the store's locale and time zone** instead of the raw database value.

### Fixed — accessibility

- The rating of each review is written out ("4 out of 5") beside the stars, the selected rating in the
  form has a dark outline, and the rating is announced as required and together with its error message.
- Error messages and the Facebook, Twitter and Instagram share buttons have enough contrast, and the
  share buttons and the remove buttons on the submission form show a clear focus ring.
- Keyboard focus is kept: it stays on the button while a review is sent or the ingredients are added to the cart,
  moves to the thank-you text after a review, to the nearest row after one is removed from the submission form,
  into the affiliate drawer when it opens, and to the share links when the share sheet does not work. It stays on
  Share when the share sheet is closed.
- Ingredient and step rows on the submission form carry their number in every label.
- Recipe and writer cards are announced once, emoji are no longer read aloud, no heading level is
  skipped on the listing or in the reviews, and the method is announced as a list.
- The nickname field can be filled in by the browser.

## 1.5.0 — 2026-12-10

**Requires `bluefairy/module-recipes` 1.4 (`^1.4`; it was `^1.3`).** The review form now posts as
an ordinary form where Alpine has not run, and only the core's 1.4.0 review controller answers such
a post by returning the shopper to the recipe; 1.3 answers it with JSON. Update both packages in
one command, then run `setup:upgrade` as usual:

```bash
composer update bluefairy/module-recipes bluefairy/module-recipes-hyva
```

### Fixed — the templates now work on a storefront with Content Security Policy enforced

**Nothing interactive in this package worked on a store with `script-src` enforced, and nothing
said so.** Not broken controls — no controls, and no error anywhere. Two mechanisms were in play
and fixing one without the other would have fixed nothing:

- **No inline script was registered with Hyvä's CSP helper.** Five executable inline `<script>`
  blocks shipped unregistered, so the policy refused them outright and the component factories
  never existed. Each now calls `$hyvaCsp->registerInlineScript()`, which adds the block's
  sha256 hash (full page cache on) or a nonce (cache off) to the header. `recipe/schema.phtml`
  is `type="application/ld+json"`, which is data and not a `script-src` subject, and is
  deliberately left alone.
- **Hyvä switches Alpine to its CSP build by itself** when `script-src` forbids `unsafe-eval`,
  and that build resolves a dotted path of property and method *names* and nothing else. Every
  component is now registered with `Alpine.data()` and referenced by a bare identifier, and
  every expression — calls, negations, ternaries, comparisons, arithmetic, bracket indexes and
  one inline `x-data` object literal — is a named getter or method. `x-for`'s
  `(item, index) in path` form is kept: Alpine parses the alias list itself.
- **`x-model` is gone from every template.** The CSP build implements it by evaluating
  `<expression> = __placeholder`, an assignment its evaluator cannot resolve, so every bound
  control was inert under CSP while looking entirely normal — including the recipe-submission
  repeater, which would then have posted `[]`. Controls now bind `:value` and name a setter on
  `@input`/`@change`, which is what Hyvä's own CSP theme does in its templates.
- **Anything hidden by default now carries `x-cloak`.** `x-show` only hides once Alpine has
  evaluated it, so on a page where Alpine never ran the loading spinners and success ticks were
  all visible at once.

### Fixed — the affiliate drawer called a magic Alpine does not have

**`this.$cleanup(...)` is not an Alpine API**, and the drawer's `init()` called it, so `init()`
threw `TypeError` every time the drawer rendered — on a plain store exactly as much as on a CSP
one, with nothing anywhere saying so. The Alpine builds Hyvä ships (`alpine3.js` and
`alpine3-csp.js`) have nine magics (`$data`, `$dispatch`, `$el`, `$id`, `$nextTick`, `$refs`,
`$root`, `$store`, `$watch`), and `cleanup` is not one of them: it is the third argument of a
*directive* callback, not a component magic. The open event is now bound declaratively with
`@open-affiliate-drawer.window`, which needs no listener bookkeeping because Alpine removes it with
the element, and the inert flags are released in `destroy()`, which both builds do call.

### Fixed — controls that did not exist, or lied about the page

- **The submission form's "Add Ingredient" and "Add Step" buttons wait for Alpine.** Until Alpine
  had run, a click on either did nothing and said nothing; they are now shown disabled until they
  work, with the title "Needs JavaScript; available once the page has loaded" (also available to
  screen readers browsing the page), which goes when they start to work. With JavaScript turned off the form says that adding
  ingredients and steps needs it.
- **The "Write a Review" form is a real `<form method="post">` carrying the form key.** The whole
  UI was inside `<template x-if>`, which renders nothing until Alpine clones it, and there was no
  form element in the file at all — so where Alpine did not run the page showed no form and no
  error. Alpine now enhances markup that is already there, and a native post degrades correctly.
- **The star rating is five native radio buttons in a `<fieldset>` with a `<legend>`.** It was
  five `<button role="radio">` under a `role="radiogroup"`: five tab stops where the pattern
  wants one with arrow-key navigation and a roving `tabindex`, and nothing submittable without
  JavaScript. The browser provides all of that for a real radio group.
- **The two hidden JSON fields on the submission form carry `value="[]"`.** They had only
  `:value="…()"`, so before Alpine ran the attribute did not exist and the field submitted the
  empty string: the controller saved a recipe with no ingredients and no steps and reported
  success.
- **The recipe listing's toolbar is a GET form.** There was no form anywhere in the template:
  selection came only from `x-model` over a JSON blob, no `<option>` carried `selected`, and
  Clear was `x-show`/`x-cloak`. A filtered URL therefore rendered the correct grid while every
  dropdown read "All" and there was no Clear — the page contradicted itself. Now the chosen
  option carries `selected`, the search box carries the keyword, Clear is an `<a href>`, and
  there is a real submit button, all from the server.
- **The submission form no longer asks for an ingredient type or an affiliate URL.** Each ingredient
  row had a "Type" and an "Affiliate URL" box, and approving a submission has never kept either: the
  recipe it creates gets the amount and the name of each ingredient and nothing else. A shopper on a
  Hyvä store filled in two fields for nothing. The Luma form dropped the same two boxes in
  `bluefairy/module-recipes` 1.4.0; this is the Hyvä form catching up.
- **The review form's error messages show on a strict-CSP store.** The component started its error
  list empty, and the messages read `errors.nickname`, `errors.rating` and `errors.reviewText`. Alpine's
  CSP build stops at the first undefined step of a path, so it warned on every render and a blank
  submit showed no message and no red border. Every key now starts as an empty string.

- **The moderator sees the steps of a recipe submitted from a Hyvä store.** The submission form
  sent each step's text as `instruction`; the admin's submission screen reads `description`, as the
  core's Luma form sends it, so the moderator saw "No steps were submitted." The form now sends
  `description`. The core's 1.4.0 submission screen also reads the old key, so submissions already
  waiting show their steps.

### Fixed — accessibility

- **WCAG 2.2 3.2.2 On Input (Level A).** Changing a filter navigated the whole page after 250 ms
  and typing a character after 600 ms, so the page reloaded mid-word and focus was thrown to the
  top of the document. The debounced auto-navigation is gone; the form submits when you ask it to.
- **WCAG 1.4.3 and 1.4.11, contrast.** `text-gray-400` is 2.60:1 on white and 2.48:1 on the
  review card, and it was carrying the review date, the affiliate-commission disclosure (the
  FTC-facing line) and four icon-only buttons. Text is now `text-gray-500` (4.83:1) and
  icon-only controls `text-gray-600` (7.0:1). Decorative `aria-hidden` graphics are unchanged.
- **WCAG 2.4.3 Focus Order, in the affiliate drawer.** `close()` did not give focus back to the
  control that opened it, so focus landed on `<body>`; Tab walked out of the panel; and the page
  behind stayed reachable. The drawer now stores its opener and restores it, cycles Tab inside
  the panel, and marks the rest of the page `inert` while open — by inerting each ancestor's
  other children rather than `#maincontent`, which contains the drawer.
- The read-only star row's `aria-label` sat on a bare `<span>`, where it is not reliably
  announced; the row is now `role="img"`.

### Changed

- **The listing's dead AJAX search URL is gone.** The template computed and embedded a
  `recipes/ajax/search` URL that nothing in the package ever called — there is no fetch or XHR
  anywhere in it — so every search was already a full page load. Wiring it up is a feature, and
  it would reintroduce a control that stops working when script is refused; the Luma twin keeps
  its in-page search because it has a RequireJS component for it. **The two themes are not
  feature-equivalent here**, and the guides say a page load happens.

### Packaging

- **`docs/MARKETING.txt` is no longer in the package.**

### Tests

These cover the package's development and are not part of what you install.

- The automated tests now check every template for what Alpine's CSP build can run, for text
  contrast and for accessible names, check that the Tailwind build reaches every template and that
  the package contains what it should and nothing else, and a browser test walks the recipe list, a
  recipe, the writer pages, the review form and the submission form on a strict-CSP Hyvä store and
  on a plain one.
- Releases are tagged only after a recorded passing run on Magento Open Source and Adobe Commerce,
  2.4.9 and 2.4.8.
- The browser tests follow the shared Prettier formatting, which the release check enforces.

## 1.4.0 — 2026-11-27

**This package is now free and open source under the MIT licence, and lives in its own public
repository**, `github.com/bluefairydevelopment/module-recipes-hyva`, published on packagist.org.
It was a package inside the paid `module-recipes` monorepo and declared `proprietary`.

Nothing about the templates or their behaviour changes. What changes is how you get it and what
you may do with it:

- `composer require bluefairy/module-recipes-hyva` now works with no repository configuration and
  no credentials, because the package is on public Packagist.
- The core module it extends, `bluefairy/module-recipes` (`^1.3`), is still a paid extension and is
  installed from wherever you bought it - your Private Packagist repository, or the Adobe Commerce
  Marketplace with your Marketplace access keys. Adobe's repository carries no `hyva-themes/*`
  packages, which is why a Hyvä companion cannot be listed there and is distributed this way
  instead.
- The README and FEATURES.md no longer say this package is licensed together with the core module,
  because it is not. No licence key or purchase covers it; the MIT licence does.
- `LICENSE.txt` is the MIT licence. It was the paid end-user licence agreement.

A minor version rather than a patch, because the licence and the distribution channel both change
even though no code does. Existing installations resolve 1.4.0 from packagist.org on their next
`composer update` without any configuration change, since the package name is unchanged.

## 1.3.2 — 2026-11-22

- The Tailwind content configuration follows the Magento JavaScript coding standard and is formatted consistently. No change to the templates' behaviour.
- The development test configuration is now `phpunit.xml.dist` (was `phpunit.xml`). It is still not shipped to merchants.

## 1.3.1 — 2026-10-15

Released alongside `bluefairy/module-recipes` 1.3.1; one tag releases both. No change to the templates' behaviour.

## 1.3.0 — 2026-10-14

Released alongside `bluefairy/module-recipes` 1.3.0; one tag releases both. Minor release that raises the minimum Magento: this version requires Magento Open Source 2.4.8 or 2.4.9 and no longer installs on 2.4.7 or earlier. No template or behaviour change.

### Changed
- `bluefairy/module-recipes` is required at `^1.3` (it was `^1.0`): this package is released together with the 1.3 core package.
- `magento/framework` is required at `~103.0.8` (it was `^103.0`). The README and product description name the supported releases.

### Requirements
- Requires Magento Open Source 2.4.8 or 2.4.9 (`magento/framework ~103.0.8`); Magento 2.4.7 and earlier are no longer supported by this release; it no longer installs on them. Run `composer update` after upgrading.
- PHP 8.3, 8.4 or 8.5 (unchanged).

### Licence
The independent-contractor clause of the licence is reworded to "Nothing in this Agreement creates a joint venture, agency, franchise or employment relationship". The meaning is unchanged.

## 1.2.1 — 2026-09-25

- No changes to this package. Released alongside `bluefairy/module-recipes` 1.2.1 because one
  tag releases both; see that package's changelog.

## 1.2.0 — 2026-09-16

### Fixed
- `TemplateResolver` ran on **every block on every frontend request, in every
  theme**. It is declared on `Magento\Framework\View\Element\Template`, and it
  swapped all fourteen recipe templates with no theme check at all — Alpine
  markup handed to a theme with no Alpine. Now gated on the theme read at
  render time, which is what a layout argument cannot do without 500ing the
  page. The cheap template-prefix test stays first: this plugin is called
  hundreds of times per request.

### Added
- Tailwind registration: `view/frontend/tailwind/module.css` with explicit
  `@source` globs, and an observer on `hyva_config_generate_before` so this
  module reaches `app/etc/hyva-themes.json` and therefore the compiled CSS.
  A test guards the reason no safelist is needed — Tailwind's scanner is a
  plain-text scan, and every class token here is a **literal** in the file it
  scans. An edit that builds a class name from a variable now fails the suite
  rather than vanishing silently from the compiled CSS.

### Removed
- Four empty, deprecated layout files (`blue_recipe_index_index.xml`,
  `blue_recipe_index_view.xml`, `blue_recipe_index_writer.xml`,
  `blue_recipes_override.xml`) — zero block or container declarations between
  them, rendering nothing on any theme.

### Internal
- A coding-standard gate (`phpcs.xml.dist`), which this package did not have.
  It reads `.phtml` as well as `.php`, so the 14 templates here are examined
  by something for the first time. Exits 0.
- The unit suite now tests this repository rather than the copy installed in
  the Magento install's `vendor/`, and carries its own static-analysis bootstrap.
  Static analysis is at zero.

### Security & pre-release hardening
- The recipe-submission photo field accepts WebP again in the Hyvä submit
  template (the server accepts it; a prior change removed it from the picker
  only).
- The writer profile and listing blocks now emit cache identities, so a writer
  edit purges their full-page-cache entries instead of serving stale.
- `FEATURES.md` now lists all fourteen template overrides (was twelve), pinned to
  the template map by a test.

## 1.1.3 — 2026-09-05

### Changed
- PHP constraint widened to `~8.3.0||~8.4.0||~8.5.0`, the range Magento 2.4.9
  itself declares. Magento 2.4.9 moved to PHP 8.5 and the previous constraint
  meant composer refused this package outright, blocking installs and locks
  that had nothing to do with it. No code change.

## 1.1.2 — 2026-08-12

### Added
- `README.md` — companion installation guide with template map, Alpine.js feature notes, and Tailwind scanning instructions
- `FEATURES.md` — feature reference for the Hyvä companion module
- `docs/MARKETING.txt` — marketplace copy (3-sentence summary and HTML long description)

### Fixed
- Remove hardcoded `"version"` field from `composer.json` so git tags are authoritative (same fix applied to `BlueFairy_Recipes` in v1.0.2)

## 1.1.1 — 2026-08-12

### Changed
- Released in step with BlueFairy_Recipes 1.1.1 (docs update only; no code changes)

## 1.1.0 — 2026-08-12

### Added
- Hyva templates for nutrition, schema (JSON-LD), steps, and recipe submission (`nutrition.phtml`, `schema.phtml`, `steps.phtml`, `submit.phtml`)
- Hyva template overrides for product page recipe list and tab (`product/recipes.phtml`, `product/recipes-tab.phtml`)
- Dedicated Hyva layout handles: `hyva_blue_recipe_index_index.xml`, `hyva_blue_recipe_index_view.xml`, `hyva_blue_recipe_index_submit.xml`
- `etc/frontend/` routes registration for Hyva-specific handles

### Improved
- `TemplateResolver`: converted `$templateMap` to typed `private const array TEMPLATE_MAP` (PHP 8.3)
- `TemplateResolver`: return type widened to `?string`; early-return guard skips non-Recipes templates without a map lookup
- `TemplateResolver`: expanded template map to cover all 13 Recipes templates that existed at the time (up from 7). It covers 15 today - see the README table, which is generated from the map.
- Unit tests updated for `TemplateResolver` and `View` block to match refactored plugin

## 1.0.3 — 2026-08-11

### Fixed
- Remove stray 0x01 control byte from all 8 phtml templates

## 1.0.2 — 2026-08-11

### Fixed
- Remove hardcoded version field from composer.json so git tags are authoritative

## 1.0.1 — 2026-08-11

### Fixed
- Add `declare(strict_types=1)` to all 8 phtml templates


## 1.0.0 — 2026-08-11

### Added
- Hyvä theme companion — replaces all Luma frontend templates with Tailwind CSS and Alpine.js equivalents
- Recipe listing, recipe detail, and writer profile page templates
- Featured Recipes widget template for Hyvä storefronts
- Plugin and Block overrides for Hyvä-compatible rendering
