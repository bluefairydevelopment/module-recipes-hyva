# shellcheck shell=bash
#
# pw-lib.sh - what hyva-serve.sh uses. The same file as module-recipes' Recipes/Test/Playwright/rig/pw-lib.sh
# (adapted from module-free-gift's, itself from module-mega-menu), with the Hyvä store's
# database name. Sourced, never run. Run ON the test rig.
#
#   pw_lock <owner text> <budget secs>   take the box's queue lock /tmp/bfd-test-queue.lock THE RIG'S WAY, through
#                                        the rig's own rig-lib.sh (acquire_lock: a FIFO ticket, stale-lock reclaim,
#                                        the box-side queue limit). Released at exit unless PW_KEEP_LOCK=1. Upload
#                                        $RIG_HOME/infra/aws/rig-lib.sh to $PW_ROOT/rig-lib.sh first (README step 1);
#                                        without it the scripts refuse.
#   pw_db_user <db>                      the sandbox database <db> and its user: the password in
#                                        ~/.config/bluefairy/db-<db>.pass (0600, 32 hex digits), the SQL on stdin
#                                        (a command line is visible in ps to every user).
#   pw_e2e_begin <repo-tree>             the run folder (Developer Handbook section 5): sets E2E_RUN_DIR (when unset)
#                                        to $PW_ROOT/e2e-runs/<UTC stamp>-<sha7>, creates it, records it in
#                                        $PW_ROOT/e2e-runs/LATEST, and notes the commit, tree and start time. The
#                                        commit comes from git when <repo-tree> is a checkout, else from the
#                                        .e2e-revision rig/upload.sh writes into the tree, once pw_verify_upload has
#                                        shown the tree is that snapshot (a tree that is not is refused).
#   pw_verify_upload <repo-tree>         an uploaded tree's tracked files, hashed on the box, are the recorded snapshot
#   pw_verify_tree <repo-tree>           what the caller runs before npm ci: a git checkout's top with no untracked file
#                                        under a Test/Playwright directory, or an upload pw_verify_upload accepts
#   pw_e2e_end <rc> <theme> <theme text> <store dir> <php> <tested text> <command text>
#                                        after the run: screenshots/ and the totals (run-folder.js), summary.txt
#                                        with <rc> - the suite's own exit status, which the caller reads with
#                                        `rc=$?` straight after Playwright, never through a pipe - and log.txt shown.
#                                        GREEN only when, besides Playwright's 0 and no failed test, the caller set
#                                        PW_E2E_STORE_CHECK=ok (the store's copies ARE the package archives of the
#                                        trees under test) and pw_run_folder_check set PW_E2E_RUNDIR_CHECK=0
#   pw_run_folder_check <playwright dir> [VAR=value ...]
#                                        after the suite: specs/99-one-run-folder.spec.js with E2E_RUN_DIR unset,
#                                        the one setting in which it can fail; log in run-folder-check.log
#   PW_RSYNC_EXCLUDES                    what a copy of /var/www/m<v> never takes: generated/, var/, pub/static,
#                                        pub/media (the store under test needs none of the served catalogue's
#                                        images), integration tmp, and the served install's secrets - app/etc/env.php
#                                        and auth.json. Composer in the copy uses the box user's own auth.json.

PW_RSYNC_EXCLUDES=(--exclude '/generated/' --exclude '/var/' --exclude '/pub/static/' --exclude '/pub/media/'
    --exclude '/dev/tests/integration/tmp/' --exclude '/app/etc/env.php' --exclude '/auth.json')

pw_lock() {
    local owner=$1 budget=$2 lib=${RIG_LIB:-${PW_ROOT:-$HOME/it-recipes-pw}/rig-lib.sh}
    if [ ! -f "$lib" ] || ! grep -q '^acquire_lock()' "$lib"; then
        echo "REFUSED: the rig's queue lock library is not at $lib (upload \$RIG_HOME/infra/aws/rig-lib.sh" >&2
        echo "there, README step 1): without it this would take the box lock outside the rig's FIFO queue" >&2
        return 2
    fi
    RUN=${PW_ROOT:-$HOME/it-recipes-pw}/runs/$(date +%Y%m%d-%H%M%S)-$$
    mkdir -p "$RUN" || return 1
    RIG_LOCK=/tmp/bfd-test-queue.lock
    RIG_OWNER=$owner
    RIG_BUDGET=$budget
    INSTALLS=("${PW_INSTALL:-pw}")
    # shellcheck source=/dev/null
    . "$lib" || return 1
    trap pw_unlock EXIT
    acquire_lock
    echo "pw_lock: holding $RIG_LOCK ($(cat "$RIG_LOCK/owner")); log $RUN"
}

pw_unlock() {
    [ "${PW_KEEP_LOCK:-0}" = 1 ] && return 0
    if declare -F release_lock > /dev/null; then release_lock; drop_ticket; fi
}

pw_db_user() {
    local db=$1 conf=$HOME/.config/bluefairy f pw
    [[ "$db" =~ ^pwh[0-9]+$ ]] || { echo "REFUSED: '$db' is not a throwaway Recipes Hyvä database name (pwh<v>)" >&2; return 2; }
    f=$conf/db-$db.pass
    [ -e "$f" ] && [ ! -s "$f" ] && { echo "REFUSED: $f is empty - delete it and the next setup creates a new one" >&2; return 1; }
    if [ ! -e "$f" ]; then
        ( umask 077; openssl rand -hex 16 > "$f.new" ) && [ -s "$f.new" ] && mv -f "$f.new" "$f" \
            || { echo "REFUSED: could not create $f" >&2; rm -f "$f.new"; return 1; }
    fi
    chmod 600 "$f" || return 1
    pw=$(cat "$f")
    printf '%s' "$pw" | grep -qE '^[0-9a-f]{32}$' || { echo "REFUSED: $f is not a 32-hex-digit password" >&2; return 1; }
    sudo mariadb <<SQL || return 1
CREATE DATABASE IF NOT EXISTS $db;
CREATE USER IF NOT EXISTS '$db'@'localhost' IDENTIFIED BY '$pw';
ALTER USER '$db'@'localhost' IDENTIFIED BY '$pw';
GRANT ALL ON $db.* TO '$db'@'localhost';
FLUSH PRIVILEGES;
SQL
    echo "sandbox database $db, password file $f"
}

# pw_verify_upload <repo-tree>: a tree uploaded without .git (rig/upload.sh) is exactly the snapshot its record names.
# <repo-tree>/.e2e-revision must give commit=, snapshot= and tracked= (the snapshot's git tree id), and
# <repo-tree>.e2e-tracked lists the snapshot's files (`git ls-tree -r`). Each listed file is hashed FROM THE UPLOADED
# TREE and the git tree id built from those hashes must be tracked=: a file of another commit or another worktree,
# Test/ included, a missing file or a different list, and the upload is refused (status 2). So is a file in the tree
# that the list does not name (a spec added after the upload would run untracked); node_modules, which npm ci
# writes, the folder Test/Playwright/e2e-runs, where a spec run without E2E_RUN_DIR writes its run folder, and the record
# .e2e-revision are the only exceptions.
pw_verify_upload() {
    local repo=$1 rev=$1/.e2e-revision list=$1.e2e-tracked commit snap tracked tmp got n=0 meta path mode type sha h want extra
    commit=$(sed -n 's/^commit=//p' "$rev" 2>/dev/null)
    snap=$(sed -n 's/^snapshot=//p' "$rev" 2>/dev/null)
    tracked=$(sed -n 's/^tracked=//p' "$rev" 2>/dev/null)
    if [ -z "$commit" ] || [ -z "$snap" ] || [ -z "$tracked" ]; then
        echo "REFUSED: $rev does not record commit=, snapshot= and tracked= (upload with rig/upload.sh, README section 1)" >&2
        return 2
    fi
    if [ ! -s "$list" ]; then
        echo "REFUSED: $list, the snapshot's file list, is missing or empty (upload with rig/upload.sh, README section 1)" >&2
        return 2
    fi
    tmp=$(mktemp -d) || return 1
    git init -q "$tmp/g" || { rm -rf "$tmp"; return 1; }
    while IFS=$'\t' read -r meta path; do
        read -r mode type sha <<< "$meta"
        case $mode in
            120000) h=$(readlink -n "$repo/$path" 2>/dev/null | git hash-object --stdin) ;;
            160000) h=$sha ;;
            *) h=$(git hash-object --no-filters "$repo/$path" 2>/dev/null) || h=$type-missing ;;
        esac
        printf '%s %s\t%s\n' "$mode" "$h" "$path"
        n=$((n + 1))
    done < "$list" > "$tmp/index-info"
    got=$(GIT_DIR=$tmp/g/.git git update-index --index-info < "$tmp/index-info" 2>/dev/null \
        && GIT_DIR=$tmp/g/.git git write-tree --missing-ok 2>/dev/null) || got=
    rm -rf "$tmp"
    if [ "$got" != "$tracked" ]; then
        echo "REFUSED: $repo is not snapshot $snap: its $n tracked files hash to tree ${got:-none (a listed file is missing)}, recorded tracked=$tracked (changed since rig/upload.sh ran; upload again, README section 1)" >&2
        return 2
    fi
    want=$(cut -f2- "$list" | LC_ALL=C sort)
    extra=$(set -o pipefail; cd "$repo" || exit 1
        find . \( -name node_modules -o -type d -path './Test/Playwright/e2e-runs' \) -prune -o \( -type f -o -type l \) -print \
        | sed 's#^\./##' | { grep -vxF .e2e-revision || true; } | LC_ALL=C sort \
        | LC_ALL=C comm -23 - <(printf '%s\n' "$want")) || {
        echo "REFUSED: could not list the files of $repo" >&2; return 2; }
    if [ -n "$extra" ]; then
        echo "REFUSED: $repo holds $(printf '%s\n' "$extra" | wc -l) file(s) that snapshot $snap does not, e.g. $(printf '%s\n' "$extra" | head -n 3 | tr '\n' ' ')(added since rig/upload.sh ran; upload again, README section 1; only node_modules, Test/Playwright/e2e-runs and .e2e-revision are not counted)" >&2
        return 2
    fi
    echo "upload: $repo is snapshot $snap of commit $commit ($n tracked files, tree $tracked, no other files)"
}

# pw_verify_tree <repo-tree>: the tree the specs run from holds only what the run record will name. A git checkout
# must be its own top (inside SOMEONE ELSE's checkout, that checkout's HEAD would be recorded) and must hold no
# untracked file under a Test/Playwright directory, Test/Playwright/e2e-runs aside: Playwright would run an untracked
# spec (an ignored one under specs/ too) that the recorded snapshot (`git stash create`, tracked files only) does not hold. A tree without .git must be
# the upload its record names (pw_verify_upload). Status 2 when refused. Called by the serve scripts before npm ci,
# and by pw_e2e_begin.
pw_verify_tree() {
    local repo=$1 top untracked
    top=$(git -C "$repo" rev-parse --show-toplevel 2>/dev/null) || top=
    if [ -n "$top" ] && [ "$(cd "$top" && pwd -P)" != "$(cd "$repo" && pwd -P)" ]; then
        echo "REFUSED: $repo is inside the git checkout $top but is not its top; record the tree with .e2e-revision" \
            "outside any checkout (README section 1)" >&2
        return 2
    fi
    if [ -n "$top" ] && git -C "$repo" rev-parse --verify -q HEAD > /dev/null 2>&1; then
        # Under specs/ an IGNORED file counts too: Playwright runs a spec whatever .gitignore says.
        untracked=$(set -o pipefail
            { git -C "$repo" ls-files --others --exclude-standard -- ':(glob)**/Test/Playwright/**' \
                ':(exclude,glob)**/Test/Playwright/e2e-runs/**' \
                && git -C "$repo" ls-files --others -- ':(glob)**/Test/Playwright/specs/**'; } | LC_ALL=C sort -u) || {
            echo "REFUSED: could not list the untracked files of $repo" >&2; return 2; }
        if [ -n "$untracked" ]; then
            echo "REFUSED: $repo holds $(printf '%s\n' "$untracked" | wc -l) untracked file(s) under Test/Playwright, e.g. $(printf '%s\n' "$untracked" | head -n 3 | tr '\n' ' ')(the run would test files its record does not name; commit or remove them)" >&2
            return 2
        fi
        return 0
    fi
    pw_verify_upload "$repo"
}

pw_e2e_begin() {
    local repo=$1 root=${PW_ROOT:-$HOME/it-recipes-pw} stamp
    E2E_COMMIT=unknown; E2E_TREE=unknown; E2E_WORKTREE="unknown (no git checkout and no .e2e-revision beside the tree)"
    E2E_SNAPSHOT=unknown; E2E_TESTED_TREE=unknown
    # A checkout with an untracked spec, or an upload that is not its recorded snapshot, is refused here.
    pw_verify_tree "$repo" > /dev/null || return $?
    if git -C "$repo" rev-parse --verify -q HEAD > /dev/null 2>&1; then
        E2E_COMMIT=$(git -C "$repo" rev-parse HEAD)
        E2E_TREE=$(git -C "$repo" rev-parse 'HEAD^{tree}')
        # Tracked files only: an untracked file is not part of the module (the archive and the store never see it).
        E2E_WORKTREE=$(git -C "$repo" status --porcelain --untracked-files=no | sed 's/^/  /')
        # The tracked files as they are now: `git stash create` (HEAD when nothing is edited), as rig/upload.sh takes it.
        E2E_SNAPSHOT=$(git -C "$repo" stash create 2>/dev/null)
        E2E_SNAPSHOT=${E2E_SNAPSHOT:-$E2E_COMMIT}
        E2E_TESTED_TREE=$(git -C "$repo" rev-parse "$E2E_SNAPSHOT^{tree}")
    else
        # An uploaded tree, which pw_verify_tree has shown is the snapshot its record names, file for file.
        E2E_COMMIT=$(sed -n 's/^commit=//p' "$repo/.e2e-revision")
        E2E_TREE=$(sed -n 's/^tree=//p' "$repo/.e2e-revision")
        E2E_WORKTREE=$(sed -n 's/^changed=/  /p' "$repo/.e2e-revision")
        E2E_SNAPSHOT=$(sed -n 's/^snapshot=//p' "$repo/.e2e-revision")
        E2E_TESTED_TREE=$(sed -n 's/^tracked=//p' "$repo/.e2e-revision")
    fi
    [ -n "$E2E_WORKTREE" ] || E2E_WORKTREE="clean (the tree is exactly the commit)"
    stamp=$(date -u +%Y%m%dT%H%M%SZ)
    E2E_STARTED=$(date -u +%Y-%m-%dT%H:%M:%SZ)
    E2E_RUN_DIR=${E2E_RUN_DIR:-$root/e2e-runs/$stamp-${E2E_COMMIT:0:7}}
    if [ -e "$E2E_RUN_DIR" ] && [ -n "$(ls -A "$E2E_RUN_DIR")" ]; then
        echo "REFUSED: run folder $E2E_RUN_DIR exists and is not empty" >&2
        return 2
    fi
    mkdir -p "$E2E_RUN_DIR" || return 1
    mkdir -p "$root/e2e-runs" && printf '%s\n' "$E2E_RUN_DIR" > "$root/e2e-runs/LATEST"
    export E2E_RUN_DIR
    echo "run folder: $E2E_RUN_DIR (log in log.txt; shown when the suite ends)"
}

pw_e2e_end() {
    local rc=$1 theme=$2 theme_text=$3 store=$4 php=$5 tested=$6 command=$7 here totals trc ver edition phpv pwv verdict
    here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
    totals=$(node "$here/run-folder.js" "$E2E_RUN_DIR" "$theme" 2>&1); trc=$?
    ver=$(cd "$store" && $php bin/magento --version 2>/dev/null)
    edition=$(python3 -c 'import json,sys;r=json.load(open(sys.argv[1])).get("require",{});print("Adobe Commerce" if "magento/product-enterprise-edition" in r else "Magento Open Source" if "magento/product-community-edition" in r else "unknown")' "$store/composer.json" 2>/dev/null)
    phpv=$($php -r 'echo PHP_VERSION;' 2>/dev/null)
    pwv=$(npx --no-install playwright --version 2>/dev/null)
    t() { printf '%s\n' "$totals" | sed -n "s/^$1=//p"; }
    # What the run tested must be what ships (PW_E2E_STORE_CHECK, set by the caller from pw_same_as_archive), and the
    # run-folder check must have run and passed (pw_run_folder_check). Unset is not ok: a caller that skipped either
    # gets a RED verdict, not a quiet GREEN.
    local storecheck=${PW_E2E_STORE_CHECK:-not checked} rdc=${PW_E2E_RUNDIR_CHECK:-not run}
    verdict=RED
    [ "$rc" = 0 ] && [ "$trc" = 0 ] && [ "$(t failed)" = 0 ] && [ "$storecheck" = ok ] && [ "$rdc" = 0 ] && verdict=GREEN
    # The calling script's own exit status, recorded here and exited with by the caller: Playwright's, or 1 when
    # Playwright said 0 but the verdict is RED (no results.json, nothing counted).
    PW_E2E_EXIT=$rc
    [ "$verdict" = GREEN ] || [ "$rc" != 0 ] || PW_E2E_EXIT=1
    {
        echo "Run folder:    $E2E_RUN_DIR"
        echo "Command:       $command"
        echo "Repository:    ${E2E_REPO_NAME:-unknown}"
        echo "Commit:        $E2E_COMMIT"
        echo "Git tree:      $E2E_TREE"
        echo "Snapshot:      $E2E_SNAPSHOT (the same as Commit when nothing was edited, else a git stash create of the edits)"
        echo "Tested tree:   $E2E_TESTED_TREE (the git tree of the snapshot: the files this run tested)"
        echo "Working tree against the commit:"
        printf '%s\n' "$E2E_WORKTREE" | sed 's/^/  /'
        echo "Tested:        $tested"
        echo "Install:       $ver, $edition, PHP $phpv ($store)"
        echo "Theme / view:  $theme_text"
        echo "Runner:        $pwv, node $(node --version), chromium"
        echo "Started (UTC): $E2E_STARTED"
        echo "Finished (UTC): $(date -u +%Y-%m-%dT%H:%M:%SZ)"
        echo "Exit status:   $rc (Playwright's own, read with rc=\$? straight after it, no pipe)"
        if [ "$trc" = 0 ]; then
            echo "Totals:        $(t passed) passed, $(t failed) failed, $(t flaky) flaky, $(t skipped) skipped, of $(t total) tests"
            echo "Screenshots:   $(t screenshots) in screenshots/"
            printf '%s\n' "$totals" | sed -n 's/^failed_test=/Failed:        /p'
            printf '%s\n' "$totals" | sed -n 's/^menu_clicks=/Menu clicks:   /p'
        else
            echo "Totals:        NONE - report/results.json is missing, unreadable or empty (run-folder.js rc=$trc):"
            printf '%s\n' "$totals" | sed 's/^/  /'
        fi
        echo "Store check:   $storecheck (the store's installed copies against the package archives of the trees under test; anything but ok is RED)"
        echo "Run-folder check: $rdc (specs/99-one-run-folder.spec.js with E2E_RUN_DIR unset, after the suite; log in run-folder-check.log; anything but 0 is RED)"
        echo "Verdict:       $verdict"
        echo "Script exit:   $PW_E2E_EXIT (the test command's own exit status: Playwright's, or 1 on a RED verdict)"
    } > "$E2E_RUN_DIR/summary.txt"
    # Playwright's own working folder: the screenshots are in screenshots/ and the HTML report holds its copies of
    # every attachment, so the run folder keeps only what the handbook lists.
    rm -rf "$E2E_RUN_DIR/test-results" "$E2E_RUN_DIR/.runner"
    cat "$E2E_RUN_DIR/log.txt"
    echo "----- $E2E_RUN_DIR/summary.txt"
    cat "$E2E_RUN_DIR/summary.txt"
    # The caller exits with $PW_E2E_EXIT, the status summary.txt records.
    [ "$verdict" = GREEN ]
}

# THE STORE GETS WHAT SHIPS, AND NOTHING ELSE. A merchant installs the package archive (`git archive`, which leaves out
# untracked files and whatever .gitattributes export-ignores); the store under test gets exactly that archive, so a
# file the tree holds but the archive does not - an untracked file, a test, .e2e-revision - can never reach the store
# while the run record calls the tree clean.
#
#   pw_package_archive <repo-tree> <sub|.> <out.tar>
#       <out.tar> becomes the package archive of <repo-tree> (of its <sub> directory, or of the root for "."):
#       in a git checkout, `git archive` of a snapshot of the tracked working tree (`git stash create`, so a tracked
#       edit is in it and an untracked file is not); in a tree uploaded without .git, the <repo-tree>.package.tar
#       rig/upload.sh made from the same snapshot, accepted only when the tree is that snapshot (pw_verify_upload) and
#       the archive's own commit id is snapshot=. Either way every file in it must be byte-identical to the same file
#       in the tree.
#   pw_place_package <archive.tar> <dir>   <dir> becomes exactly the archive's contents
#   pw_same_as_archive <archive.tar> <dir> prints whether <dir> holds exactly the archive's files; status 0 if so
pw_package_archive() {
    local repo=$1 sub=$2 out=$3 top snap src tmp bad n want got
    src=$repo; [ "$sub" = . ] || src=$repo/$sub
    top=$(git -C "$repo" rev-parse --show-toplevel 2>/dev/null) || top=
    if [ -n "$top" ] && [ "$(cd "$top" && pwd -P)" != "$(cd "$repo" && pwd -P)" ]; then
        echo "REFUSED: $repo is inside the git checkout $top but is not its top (README section 1)" >&2
        return 2
    fi
    mkdir -p "$(dirname "$out")" || return 1
    if [ -n "$top" ]; then
        snap=$(git -C "$repo" stash create) || return 1
        snap=${snap:-HEAD}
        if [ "$sub" = . ]; then
            git -C "$repo" archive --format=tar "$snap" > "$out" || return 1
        else
            git -C "$repo" archive --format=tar "$snap:$sub" > "$out" || return 1
        fi
    elif [ -s "$repo.package.tar" ]; then
        # BOUND TO THE RECORD. The comparison below only proves every file in the archive is in the tree; an archive
        # of an OLDER commit whose newer tree only ADDED files passes it. So the tree must be the recorded snapshot
        # (pw_verify_upload), and the archive must have been made from that snapshot: `git archive` writes the
        # commit it archived into the tar, read back with `git get-tar-commit-id`.
        pw_verify_upload "$repo" > /dev/null || return 2
        want=$(sed -n 's/^snapshot=//p' "$repo/.e2e-revision")
        got=$(git get-tar-commit-id < "$repo.package.tar" 2>/dev/null) || got=
        if [ "$got" != "$want" ]; then
            echo "REFUSED: $repo.package.tar was archived from ${got:-no commit (not a git archive of a commit)}, not snapshot $want: upload with rig/upload.sh (README section 1)" >&2
            return 2
        fi
        if [ "$sub" = . ]; then
            cp "$repo.package.tar" "$out" || return 1
        else
            # upload.sh archives <sub> of the commit (paths under <sub>/); the package is that directory's contents.
            tmp=$(mktemp -d) || return 1
            tar -xf "$repo.package.tar" -C "$tmp" "$sub" && tar -C "$tmp/$sub" -cf "$out" . || { rm -rf "$tmp"; return 1; }
            rm -rf "$tmp"
        fi
    else
        echo "REFUSED: $repo has no .git and there is no $repo.package.tar beside it (README section 1)" >&2
        return 2
    fi
    tmp=$(mktemp -d) || return 1
    tar -xf "$out" -C "$tmp" || { rm -rf "$tmp"; return 1; }
    n=$(cd "$tmp" && find . -type f | wc -l)
    bad=$(cd "$tmp" && find . -type f | while read -r f; do cmp -s "$f" "$src/$f" || printf ' %s' "${f#./}"; done)
    rm -rf "$tmp"
    if [ "$n" -lt 1 ] || [ -n "$bad" ]; then
        echo "REFUSED: the package archive for $src is not this tree's (files: $n; differ or missing in the tree:$bad)" >&2
        return 2
    fi
    echo "package archive: $out, $n files, each identical to $src"
}

pw_place_package() {
    rm -rf "${2:?}" && mkdir -p "$2" && tar -xf "$1" -C "$2"
}

# pw_run_folder_check <playwright dir> [VAR=value ...]: specs/99-one-run-folder.spec.js checks that Playwright's
# workers write into the folder the runner chose. Inside `test`, E2E_RUN_DIR is handed in and the spec skips itself (it
# could not fail there), so this runs it once more with E2E_RUN_DIR unset, the one setting where it can fail, with the
# suite's own VAR=value settings. Sets PW_E2E_RUNDIR_CHECK: 0 only when the spec ran and passed. Its log is
# run-folder-check.log in the run folder; the folder it stamps under <playwright dir>/e2e-runs is removed after.
pw_run_folder_check() {
    local dir=$1 log=$E2E_RUN_DIR/run-folder-check.log before d rc
    shift
    before=$(ls "$dir/e2e-runs" 2>/dev/null)
    ( cd "$dir" && env -u E2E_RUN_DIR -u E2E_RUN_DIR_STAMPED "$@" \
        npx --no-install playwright test specs/99-one-run-folder.spec.js --reporter=list ) > "$log" 2>&1
    rc=$?
    for d in $(ls "$dir/e2e-runs" 2>/dev/null); do
        printf '%s\n' "$before" | grep -qxF "$d" || rm -rf "${dir:?}/e2e-runs/${d:?}"
    done
    [ -n "$before" ] || rmdir "$dir/e2e-runs" 2>/dev/null
    # A skip exits 0 too: only "1 passed" is a pass.
    if [ "$rc" = 0 ] && ! grep -qE '(^|[^0-9])1 passed' "$log"; then
        rc="0 but the spec did not pass (skipped?)"
    fi
    PW_E2E_RUNDIR_CHECK=$rc
}

pw_same_as_archive() {
    local tmp r n
    tmp=$(mktemp -d) || { echo "WARNING: could not compare with the package archive"; return 1; }
    n=$(tar -tf "$1" | grep -vc '/$')
    if tar -xf "$1" -C "$tmp" && diff -rq "$tmp" "$2" > /dev/null 2>&1; then
        echo "identical to the package archive ($n files)"; r=0
    else
        echo "WARNING: DIFFERS from the package archive ($n files): $(diff -rq "$tmp" "$2" 2>&1 | head -3 | tr '\n' ';')"; r=1
    fi
    rm -rf "$tmp"
    return $r
}

# pw_stop_server <port>: the store's php -S on 127.0.0.1:<port> and nothing else. The pattern ends at the port, so
# 4249 never matches a server on 42490. No server running is not an error: setup and test call this under set -e.
pw_stop_server() {
    pkill -f -- "-S 127\.0\.0\.1:$1( |\$)" || true
    return 0
}

# pw_drop_indices <prefix>: the store's OpenSearch indices (setup:install's --opensearch-index-prefix), deleted ONE BY
# ONE BY NAME: listed by prefix, then a DELETE per exact name. A wildcard DELETE is refused by a cluster with
# action.destructive_requires_name set, and an exact name cannot reach an index the listing did not show. Status 1
# when the listing or any delete failed (PW_OPENSEARCH, default http://127.0.0.1:9200).
pw_drop_indices() {
    local os=${PW_OPENSEARCH:-http://127.0.0.1:9200} prefix=$1 names name failed=0
    names=$(curl -sf "$os/_cat/indices/${prefix}_*?h=index") || return 1
    for name in $names; do
        case "$name" in "${prefix}"_*) ;; *) failed=1; continue ;; esac
        curl -sf -X DELETE "$os/$name" > /dev/null || failed=1
    done
    return $failed
}

# pw_other_stores: every other throwaway store that may still use the shared scratch: a store copy in $PW_ROOT
# (rc<v>/, hyva<v>/) and any pwr<v> or pwh<v> database on the box (another session's, with its own PW_ROOT, counts).
# Run after the dropped store's own copy and database are gone. Prints them, space-separated; nothing when none.
pw_other_stores() {
    local root=${PW_ROOT:-$HOME/it-recipes-pw} d out= dbs
    for d in "$root"/rc[0-9]* "$root"/hyva[0-9]*; do
        case "$d" in *-packages) continue ;; esac
        [ -d "$d" ] && out="$out ${d##*/}"
    done
    # A database list that cannot be read is not an empty one: say so, which keeps the scratch.
    dbs=$(sudo mariadb -N <<< 'SHOW DATABASES') || { printf '%s' "$out unknown(the-database-list-could-not-be-read)" | xargs; return 0; }
    out="$out $(printf '%s\n' "$dbs" | grep -E '^pw[rh][0-9]+c?$' | tr '\n' ' ')"
    printf '%s' "$out" | xargs
}

# pw_drop_scratch: what setup and test leave in $PW_ROOT besides the store, and which every store there shares: the
# generated PHP, the Playwright browser build, and the lock logs under runs/ (all but the running command's own, $RUN).
# NOT while another store exists (pw_other_stores): it may be mid-setup or mid-run on them, so they are kept and the
# drop says so. KEPT ON PURPOSE: e2e-runs/ (the run folders, which the README copies to the Mac before anything is
# dropped), src/ (the uploaded trees) and rig-lib.sh. Remove $PW_ROOT itself once the run folders are on the Mac.
# Status 1 when a removal failed, so drop can name it.
pw_drop_scratch() {
    local root=${PW_ROOT:-$HOME/it-recipes-pw} d others failed=0
    others=$(pw_other_stores)
    if [ -n "$others" ]; then
        echo "kept the shared scratch (setup-install.php, make-product.php, ms-playwright, runs/): other stores exist: $others"
        return 0
    fi
    rm -f "$root/setup-install.php" "$root/make-product.php" || failed=1
    rm -rf "$root/ms-playwright" || failed=1
    for d in "$root"/runs/*; do
        if [ -e "$d" ] && [ "$d" != "${RUN:-}" ]; then
            rm -rf "$d" || failed=1
        fi
    done
    for d in "$root/setup-install.php" "$root/make-product.php" "$root/ms-playwright"; do
        [ -e "$d" ] && failed=1
    done
    return $failed
}
