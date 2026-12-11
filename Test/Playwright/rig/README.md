# Hyvä browser check on a throwaway rig store

`specs/10-hyva-csp.spec.js` opens every storefront page this package renders - the recipe list, a recipe, the
writer list, a writer profile and the recipe submission form - on a Hyvä store, and requires 0 console errors, 0
page errors, 0 Alpine warnings and 0 Content Security Policy violations. A page where Alpine never ran is also free
of errors, so it also requires the components to work: the review form's own validation answers a blank submit,
and the submission form adds and removes ingredient and step rows.

It runs twice against the same store: once in `strict` mode (`Hyva/default-csp`, with an enforced policy whose
`script-src` allows neither `'unsafe-inline'` nor `'unsafe-eval'`, so Hyvä loads Alpine's CSP build) and once in
`plain` mode (`Hyva/default`, no policy). Each run checks the response headers match its mode.

Everything runs ON the test rig (never on a developer machine, never against a served, shared or live store).
`rig/hyva-serve.sh` copies `/var/www/m<v>` into `~/it-recipes-pw/hyva<v>`, replaces every `bluefairy/*` package with
`bluefairy/module-recipes` and this package from the trees you name (plus `bluefairy/module-csp-page-cache`, as the
served strict store has it: from its GitHub repository at the commit pinned in `CSP_PAGE_CACHE_REF`, checked and
recorded in each run's `summary.txt`; the base stores carry no `bluefairy/*`), installs it with the base module's demo
content into its own database `pwh<v>`, and builds both Hyvä themes' Tailwind CSS. The served install and its
database are only read. The box's queue lock is taken through the rig's own `rig-lib.sh`; no password is on a command
line.

| `<v>` | Copy of | Port (box loopback) |
| :--- | :--- | :--- |
| `249` | `/var/www/m249`, Open Source 2.4.9 | `5249` |
| `248` | `/var/www/m248`, Open Source 2.4.8-p5 | `5248` |

`$RIG_HOME` is your checkout of the test-rig tooling.

## 1. Upload both trees and the rig's lock library

From the root of each repository:

```
git ls-files -z | tar --no-xattrs --null -T - -czf - | $RIG_HOME/bin/rig ssh 'rm -rf ~/it-recipes-pw/src/hyva && mkdir -p ~/it-recipes-pw/src/hyva && tar -xzf - -C ~/it-recipes-pw/src/hyva'
```

and the same from `bluefairy/module-recipes` into `~/it-recipes-pw/src/tree`. Then, from each repository's root again,
record which commit each uploaded tree is (the trees on the box are not git checkouts, and each run's `summary.txt`
reports it), giving `src/hyva` or `src/tree`:

```
{ echo "commit=$(git rev-parse HEAD)"; echo "tree=$(git rev-parse 'HEAD^{tree}')"; git status --porcelain --untracked-files=no | sed 's/^/changed=/'; } | $RIG_HOME/bin/rig ssh 'cat > ~/it-recipes-pw/src/hyva/.e2e-revision'
```

and:

```
$RIG_HOME/bin/rig ssh 'cat > ~/it-recipes-pw/rig-lib.sh' < $RIG_HOME/infra/aws/rig-lib.sh
```

`bluefairy/module-csp-page-cache` is not on Private Packagist and the box has no GitHub credentials, so fetch the
pinned commit's tarball on the Mac (the commit is `CSP_PAGE_CACHE_REF` in `hyva-serve.sh`):

```
gh api repos/bluefairydevelopment/module-csp-page-cache/tarball/dd75784d343828dfd4a565fa895ca0ba570b4006 | $RIG_HOME/bin/rig ssh 'cat > ~/it-recipes-pw/src/csp-page-cache.tar.gz'
```

`setup` refuses a tarball that is not that commit, or whose content differs from the pinned sha256 of the uncompressed
tar (`CSP_PAGE_CACHE_TAR_SHA256`): the commit id is only a header, the sha256 is the content. To check an upload without
building anything:

```
$RIG_HOME/bin/rig ssh 'S=~/it-recipes-pw/src; bash $S/hyva/Test/Playwright/rig/hyva-serve.sh check-csp 249'
```

## 2. Build, start and check

```
$RIG_HOME/bin/rig ssh 'S=~/it-recipes-pw/src; bash $S/hyva/Test/Playwright/rig/hyva-serve.sh setup 249 $S/tree $S/hyva'
$RIG_HOME/bin/rig ssh 'S=~/it-recipes-pw/src; bash $S/hyva/Test/Playwright/rig/hyva-serve.sh start 249'
$RIG_HOME/bin/rig ssh 'S=~/it-recipes-pw/src; E2E_BASE_TREE=$S/tree bash $S/hyva/Test/Playwright/rig/hyva-serve.sh test 249 $S/hyva strict'
$RIG_HOME/bin/rig ssh 'S=~/it-recipes-pw/src; bash $S/hyva/Test/Playwright/rig/hyva-serve.sh mode 249 plain'
$RIG_HOME/bin/rig ssh 'S=~/it-recipes-pw/src; E2E_BASE_TREE=$S/tree bash $S/hyva/Test/Playwright/rig/hyva-serve.sh test 249 $S/hyva plain'
```

`setup` leaves the store in `strict` mode. To see the check fail first, upload a tree of a release from before the
strict-CSP fix (1.4.0) as `~/it-recipes-pw/src/hyva-old`, `setup` with it and `RECIPES_HYVA_VERSION=<its version>`,
and run the strict check: it must fail on CSP violations or Alpine warnings.

## 3. The run folders, copied back before the rig is stopped

Every `test` writes a run folder (Developer Handbook section 5, "Where E2E results and screenshots go") on the box,
at `$E2E_RUN_DIR` if you set it, else `~/it-recipes-pw/e2e-runs/<UTC stamp>-<sha7>/`; the last one's path is in
`~/it-recipes-pw/e2e-runs/LATEST`. One run is one mode, so strict and plain make two folders. Each holds:

| | |
| :--- | :--- |
| `summary.txt` | the command, commit and git tree, what was tested (the source trees, and says so), the install (Magento version, edition, PHP), the mode with the store view's theme and CSP rows, UTC start and finish, **Playwright's own exit status**, and passed, failed, flaky and skipped out of the total |
| `log.txt` | the full console output |
| `report/` | the HTML report (`open: 'never'`) and `results.json` |
| `screenshots/` | one per test (`screenshot: 'on'`, so a passing run has them too), named `<spec>-<step>-<theme>.png` (`hyva-strict` or `hyva-permissive`) by `run-folder.js` |

The exit status is read with `rc=$?` straight after Playwright, whose output goes to `log.txt`; `test` exits with it.
After each `test`, copy its folder to the Mac **before** stopping the rig (on the Mac):

```
RUN=$($RIG_HOME/bin/rig ssh 'cat ~/it-recipes-pw/e2e-runs/LATEST') && D=~/Sites/.worktrees/e2e-runs/recipes-hyva/$(basename "$RUN") && mkdir -p "$D" && $RIG_HOME/bin/rig ssh "tar -C '$RUN' -czf - ." | tar -xzf - -C "$D" && cat "$D/summary.txt"
```

## 4. Stop and remove

```
$RIG_HOME/bin/rig ssh 'S=~/it-recipes-pw/src; bash $S/hyva/Test/Playwright/rig/hyva-serve.sh drop 249'
```

`drop` takes the box lock, stops the store and removes everything `setup` and `test` made on the box: the database
`pwh<v>` and its user, its OpenSearch indices, both password files, the copy, the extracted csp-page-cache, the
generated PHP, the Playwright browser build (`ms-playwright`) and the lock logs. If any of those fails it says which and
exits 1. It keeps `e2e-runs/` (copy the run folders to the Mac first, section 3), `src/` and `rig-lib.sh`; once the run
folders are on the Mac, remove `~/it-recipes-pw` itself.

## 5. Two sessions on one box

Every name here is fixed by `<v>`: the copy `~/it-recipes-pw/hyva<v>`, the database and user `pwh<v>`, its OpenSearch
prefix, its password files and its port `5<v>`. Two sessions using the same `<v>` on one box share all of them, and one
session's `setup` or `drop` replaces or removes the other's store (the box lock only keeps them from running at the same
moment). Before using a `<v>`, read the rig register and take your turn. module-recipes' Luma store (`admin-serve.sh`,
`pwr<v>`) has the same rule.
