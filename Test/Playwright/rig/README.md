# Hyvä browser check on a throwaway rig store

`specs/10-hyva-csp.spec.js` opens every storefront page this package renders - the recipe list, a recipe, the
writer list, a writer profile and the recipe submission form - on a Hyvä store, and requires 0 console errors, 0
page errors, 0 Alpine warnings and 0 Content Security Policy violations. A page where Alpine never ran is also free
of errors, so it also requires the components to work: the review form's own validation answers a blank submit,
and the submission form adds and removes ingredient and step rows.

`specs/30-hyva-shopper-sees.spec.js` checks what the shopper sees: the message and the cart icon's number after an
add to cart (also from a page the full page cache stored for another visitor), an accepted and a refused review, a
shared address that answers 200, and where the focus is after a row is removed or the share sheet is closed.

It runs twice against the same store: once in `strict` mode (`Hyva/default-csp`, with an enforced policy whose
`script-src` allows neither `'unsafe-inline'` nor `'unsafe-eval'`, so Hyvä loads Alpine's CSP build) and once in
`plain` mode (`Hyva/default`, no policy). Each run checks the response headers match its mode.

Everything runs ON the test rig (never on a developer machine, never against a served, shared or live store).
`rig/hyva-serve.sh` copies `/var/www/m<v>` into `~/it-recipes-pw/hyva<v>`, replaces every `bluefairy/*` package with
`bluefairy/module-recipes` and this package from the package archives of the trees you name (what `git archive`
ships, so an untracked or export-ignored file in a tree never reaches the store; plus `bluefairy/module-csp-page-cache`, as the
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

One command from inside each checkout: this repository as `hyva`, and `bluefairy/module-recipes` (the base module) as
`tree` with its own copy of the script:

```
bash Test/Playwright/rig/upload.sh hyva $RIG_HOME/bin/rig ssh
bash Recipes/Test/Playwright/rig/upload.sh tree $RIG_HOME/bin/rig ssh
```

`upload.sh` takes ONE snapshot of the checkout (`git stash create`, so a tracked edit is in it and an untracked file is
not; `HEAD` when nothing is edited) and uploads, in one stream, everything the box needs from it:

| | |
| :--- | :--- |
| `src/<name>/` | the snapshot's tracked files, `Test/` included |
| `src/<name>/.e2e-revision` | `commit=` (HEAD), `snapshot=`, `tree=` (HEAD's git tree), `tracked=` (the snapshot's git tree) and a `changed=` line per edited file; each run's `summary.txt` reports the commit and the changes |
| `src/<name>.e2e-tracked` | `git ls-tree -r` of the snapshot: the paths and modes the box hashes the tree against |
| `src/<name>.package.tar` | the package a merchant would receive: `git archive` of the snapshot (of `Recipes/` for the base module), which leaves out whatever `.gitattributes` export-ignores and carries the snapshot's commit id |

Nothing is run on a tree until the box has checked all of it: every listed file is hashed from the uploaded tree, and
the git tree built from those hashes must be `tracked=`, so a file of another commit or another worktree (a test too),
a missing file or a stale list is refused; a file in the tree that the list does not name (a spec added on the box) is
refused too, `node_modules`, `Test/Playwright/e2e-runs` and `.e2e-revision` excepted; and the archive's commit id
(`git get-tar-commit-id`) must be `snapshot=`, so an archive left from an earlier upload is refused even when the newer
tree only added files. `upload.sh` runs that check on the box as its last step, under `bash` whatever the login shell
is, and exits non-zero if it fails; `test` runs it again (`pw_verify_tree`) before `npm ci`. `summary.txt` reports
`Snapshot:` and `Tested tree:` (the snapshot's git tree). `UPLOAD_DIR` (default `it-recipes-pw/src`, under the box
user's home, also with `bash -c`) may hold only letters, digits, `.`, `_`, `/` and `-`, may not start with `-`, and
may have no `.` or `..` path segment. `setup` also refuses
an archive in which any file differs from the same file in the uploaded tree, installs the store from the two
archives, and checks the store's copies are exactly them; every `test` records it again. Run `upload.sh` again
whenever a checkout changes. A tree that is itself a git checkout needs none of this: the scripts make the archive
there the same way, and `test` refuses one with an untracked file under `Test/Playwright` (`e2e-runs` aside; an ignored file under `specs/` counts).
`scripts/tests/test-pw-verify-upload.sh` drives these checks and `upload.sh`, and must show each refusal refusing.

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
tar (`CSP_PAGE_CACHE_TAR_SHA256`): the commit id is only a header, the sha256 is the content. It decompresses the
tarball once, checks both on that one tar, and extracts from that same file. Both pins are `readonly` constants in
`hyva-serve.sh`, not settings: to move to another commit, change them there (only the tarball's path,
`CSP_PAGE_CACHE_TARBALL`, can be given). `setup` writes the verified commit and sha256 beside the extracted copy, and
each run's `summary.txt` prints them (or "sha256 not checked" for a copy that has none). To check an upload without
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
| `summary.txt` | the command, commit and git tree, what was tested (the package archives of the trees, and whether the store's copies are exactly them), the csp-page-cache commit and sha256, the install (Magento version, edition, PHP), the mode with the store view's theme and CSP rows, UTC start and finish, **Playwright's own exit status**, passed, failed, flaky and skipped out of the total, the verdict, and **the script's own exit status** |
| `log.txt` | the full console output |
| `run-folder-check.log` | the output of spec 99, run after the suite with `E2E_RUN_DIR` unset |
| `report/` | the HTML report (`open: 'never'`) and `results.json` |
| `screenshots/` | one per test (`screenshot: 'on'`, so a passing run has them too), named `<spec>-<step>-<theme>.png` (`hyva-strict` or `hyva-permissive`) by `run-folder.js` |

The exit status is read with `rc=$?` straight after Playwright, whose output goes to `log.txt`. The verdict is GREEN
only when Playwright exited 0, nothing failed, the **store check** is `ok` and the **run-folder check** is 0. The store
check is not `ok` when either package's copy in the store differs from its archive, when the base tree has no verified
archive (`E2E_BASE_TREE` not given, or its archive refused), or when the csp-page-cache record has no sha256. `test`
exits with Playwright's status, or with 1 when Playwright said 0 but the verdict is RED, and `summary.txt` records that
as "Script exit". After each `test`, copy its folder to the Mac **before** stopping the rig
(on the Mac):

```
RUN=$($RIG_HOME/bin/rig ssh 'cat ~/it-recipes-pw/e2e-runs/LATEST') && D=~/Sites/.worktrees/e2e-runs/recipes-hyva/$(basename "$RUN") && mkdir -p "$D" && $RIG_HOME/bin/rig ssh "tar -C '$RUN' -czf - ." | tar -xzf - -C "$D" && cat "$D/summary.txt"
```

`specs/99-one-run-folder.spec.js` checks that Playwright's workers write into the run folder the runner chose. Inside
the suite `test` hands every process the folder through `E2E_RUN_DIR`, where the check could not fail, so there it is
**skipped** (it counts as one skipped test). After the suite, `test` runs it once more with `E2E_RUN_DIR` unset, where
it can fail, and records its exit as the run-folder check (a skip there counts as a failure); its output is
`run-folder-check.log`, and the folder it stamps in the tree is removed.

## 4. Stop and remove

```
$RIG_HOME/bin/rig ssh 'S=~/it-recipes-pw/src; bash $S/hyva/Test/Playwright/rig/hyva-serve.sh drop 249'
```

`drop` takes the box lock, stops the store and removes everything `setup` and `test` made for it: the database
`pwh<v>` and its user, its OpenSearch indices (listed by prefix, then deleted one by one by name), both password files,
the copy and its package archives (`hyva<v>-packages`), and the extracted csp-page-cache with its record. The scratch
every store in `~/it-recipes-pw` shares (the generated PHP, the Playwright browser build `ms-playwright` and the lock
logs) goes too, unless another store still exists (an `rc<v>` or `hyva<v>` copy here, or any `pwr`/`pwh` database on
the box); then `drop` keeps it and says which stores it saw. If any removal fails it says which and exits 1. It keeps `e2e-runs/` (copy the run folders to the Mac first, section 3), `src/` and `rig-lib.sh`; once the run
folders are on the Mac, remove `~/it-recipes-pw` itself.

## 5. Two sessions on one box

Every name here is fixed by `<v>`: the copy `~/it-recipes-pw/hyva<v>`, the database and user `pwh<v>`, its OpenSearch
prefix, its password files and its port `5<v>`. Two sessions using the same `<v>` on one box share all of them, and one
session's `setup` or `drop` replaces or removes the other's store (the box lock only keeps them from running at the same
moment). Before using a `<v>`, read the rig register and take your turn. module-recipes' Luma store (`admin-serve.sh`,
`pwr<v>`) has the same rule.
