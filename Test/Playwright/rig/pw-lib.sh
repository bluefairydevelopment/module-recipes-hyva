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
