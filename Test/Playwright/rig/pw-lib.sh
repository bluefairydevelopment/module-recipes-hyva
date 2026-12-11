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
#                                        .e2e-revision file the README's upload step writes beside the tree.
#   pw_e2e_end <rc> <theme> <theme text> <store dir> <php> <tested text> <command text>
#                                        after the run: screenshots/ and the totals (run-folder.js), summary.txt
#                                        with <rc> - the suite's own exit status, which the caller reads with
#                                        `rc=$?` straight after Playwright, never through a pipe - and log.txt shown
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

pw_e2e_begin() {
    local repo=$1 root=${PW_ROOT:-$HOME/it-recipes-pw} stamp top
    E2E_COMMIT=unknown; E2E_TREE=unknown; E2E_WORKTREE="unknown (no git checkout and no .e2e-revision beside the tree)"
    top=$(git -C "$repo" rev-parse --show-toplevel 2>/dev/null) || top=
    if [ -n "$top" ] && [ "$(cd "$top" && pwd -P)" != "$(cd "$repo" && pwd -P)" ]; then
        # Inside SOMEONE ELSE's checkout (an uploaded tree under a git working copy): its HEAD is not this tree's
        # commit, and recording it would name the wrong code.
        echo "REFUSED: $repo is inside the git checkout $top but is not its top; record the tree with .e2e-revision" \
            "outside any checkout (README section 1)" >&2
        return 2
    fi
    if [ -n "$top" ] && git -C "$repo" rev-parse --verify -q HEAD > /dev/null 2>&1; then
        E2E_COMMIT=$(git -C "$repo" rev-parse HEAD)
        E2E_TREE=$(git -C "$repo" rev-parse 'HEAD^{tree}')
        # Tracked files only: an untracked file is not part of the module (the archive and the store never see it).
        E2E_WORKTREE=$(git -C "$repo" status --porcelain --untracked-files=no | sed 's/^/  /')
    elif [ -f "$repo/.e2e-revision" ]; then
        E2E_COMMIT=$(sed -n 's/^commit=//p' "$repo/.e2e-revision")
        E2E_TREE=$(sed -n 's/^tree=//p' "$repo/.e2e-revision")
        E2E_WORKTREE=$(sed -n 's/^changed=/  /p' "$repo/.e2e-revision")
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
    verdict=RED
    [ "$rc" = 0 ] && [ "$trc" = 0 ] && [ "$(t failed)" = 0 ] && verdict=GREEN
    {
        echo "Run folder:    $E2E_RUN_DIR"
        echo "Command:       $command"
        echo "Repository:    ${E2E_REPO_NAME:-unknown}"
        echo "Commit:        $E2E_COMMIT"
        echo "Git tree:      $E2E_TREE"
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
        else
            echo "Totals:        NONE - report/results.json is missing, unreadable or empty (run-folder.js rc=$trc):"
            printf '%s\n' "$totals" | sed 's/^/  /'
        fi
        echo "Verdict:       $verdict"
    } > "$E2E_RUN_DIR/summary.txt"
    # Playwright's own working folder: the screenshots are in screenshots/ and the HTML report holds its copies of
    # every attachment, so the run folder keeps only what the handbook lists.
    rm -rf "$E2E_RUN_DIR/test-results" "$E2E_RUN_DIR/.runner"
    cat "$E2E_RUN_DIR/log.txt"
    echo "----- $E2E_RUN_DIR/summary.txt"
    cat "$E2E_RUN_DIR/summary.txt"
    # The caller exits non-zero on a RED verdict even when Playwright returned 0 (no results, nothing counted).
    [ "$verdict" = GREEN ]
}

# pw_stop_server <port>: the store's php -S on 127.0.0.1:<port> and nothing else. The pattern ends at the port, so
# 4249 never matches a server on 42490. No server running is not an error: setup and test call this under set -e.
pw_stop_server() {
    pkill -f -- "-S 127\.0\.0\.1:$1( |\$)" || true
    return 0
}

# pw_drop_scratch: what setup and test leave in $PW_ROOT besides the store: the generated PHP, the Playwright browser
# build, and the lock logs under runs/ (all but the running command's own, $RUN). KEPT ON PURPOSE: e2e-runs/ (the run
# folders, which the README copies to the Mac before anything is dropped), src/ (the uploaded trees) and rig-lib.sh.
# Remove $PW_ROOT itself once the run folders are on the Mac.
pw_drop_scratch() {
    local root=${PW_ROOT:-$HOME/it-recipes-pw} d
    rm -f "$root/setup-install.php" "$root/make-product.php"
    rm -rf "$root/ms-playwright"
    for d in "$root"/runs/*; do
        [ -e "$d" ] && [ "$d" != "${RUN:-}" ] && rm -rf "$d"
    done
    return 0
}
