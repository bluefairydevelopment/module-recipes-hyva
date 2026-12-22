#!/usr/bin/env bash
#
# The rig's upload checks, seen to accept AND to refuse: Test/Playwright/rig/upload.sh (its UPLOAD_DIR rule, where it
# writes, and the check it runs on the other side) and pw-lib.sh's pw_verify_upload and pw_verify_tree.
#
#   bash scripts/tests/test-pw-verify-upload.sh
#
# WHY THIS FILE EXISTS. Each of these checks says "nothing else is in the tree" or "this path is safe". A check that
# has stopped refusing looks exactly like one with nothing to refuse: the upload succeeds and the run is recorded as
# tested. The only way to know each still refuses is to make it refuse, on purpose, for each reason it claims, and to
# see the clean case accepted, or every refusal could be a check that refuses everything.
#
# It builds a small git repository in a temporary folder with this package's layout and the real upload.sh and
# pw-lib.sh, uploads it with `bash -c` into a temporary HOME, then plants and edits files in the upload and in the
# checkout. The same file, with PFX=Recipes/, is module-recipes' scripts/tests/test-pw-verify-upload.sh.
#
# Run it on the test server, not on a developer machine. Needs bash, dash, git and tar.

set -u

# Inside a git hook (the release gate runs the unit suite in one), GIT_DIR, GIT_WORK_TREE and GIT_INDEX_FILE name the
# REAL repository: the scratch repository below must not inherit them. GIT_EXEC_PATH stays.
for v in $(compgen -e); do case $v in GIT_EXEC_PATH) ;; GIT_*) unset "$v" ;; esac; done

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
PFX=
RIG_REL="${PFX}Test/Playwright/rig"
RIG="$ROOT/$RIG_REL"
SERVE=$(ls "$RIG"/*-serve.sh)
WORK="$(mktemp -d "${TMPDIR:-/tmp}/pw-verify-upload.XXXXXX")"
trap 'rm -rf "$WORK"' EXIT

[ -r "$RIG/pw-lib.sh" ] && [ -r "$RIG/upload.sh" ] || { echo "no pw-lib.sh or upload.sh in $RIG" >&2; exit 2; }

pass=0; fail=0

# check <label> <want-exit> <want-substring, or - for none> <got-exit> <output>
check() {
    local label="$1" want_rc="$2" want_txt="$3" rc="$4" out="$5"
    if [ "$rc" = "$want_rc" ] && { [ "$want_txt" = - ] || printf '%s' "$out" | grep -qF -- "$want_txt"; }; then
        printf '  ok    %s\n' "$label"; pass=$((pass+1))
    else
        printf '  FAIL  %s\n        wanted exit %s containing %s\n        got exit %s: %s\n' \
            "$label" "$want_rc" "'$want_txt'" "$rc" "$(printf '%s' "$out" | tr '\n' ' ' | cut -c1-300)"
        fail=$((fail+1))
    fi
}

# truth <label> <command...>: a fact about the file system after a step.
truth() {
    local label="$1"; shift
    if "$@"; then
        printf '  ok    %s\n' "$label"; pass=$((pass+1))
    else
        printf '  FAIL  %s\n        not true: %s\n' "$label" "$*"; fail=$((fail+1))
    fi
}

# --- A checkout with this package's layout ------------------------------------------------------------------------
REPO="$WORK/repo"
mkdir -p "$REPO/$RIG_REL" "$REPO/${PFX}Test/Playwright/specs" "$REPO/${PFX}etc"
cp "$RIG/pw-lib.sh" "$RIG/upload.sh" "$REPO/$RIG_REL/"
cp "$ROOT/${PFX}Test/Playwright/.gitignore" "$REPO/${PFX}Test/Playwright/.gitignore"
echo "test('a', () => {});" > "$REPO/${PFX}Test/Playwright/specs/a.spec.js"
echo '<config/>' > "$REPO/${PFX}etc/module.xml"
echo 'readme' > "$REPO/${PFX}README.md"
ln -s README.md "$REPO/${PFX}link"
git -C "$REPO" init -q || exit 2
git -C "$REPO" add -A || exit 2
git -C "$REPO" -c user.name=test -c user.email=test@example.invalid commit -q -m one || exit 2

# upload <cwd> <name> [UPLOAD_DIR]: upload.sh with `bash -c` as the other side and $WORK/home as its home.
upload() {
    local cwd="$1" name="$2"
    if [ $# -ge 3 ]; then
        (cd "$cwd" && HOME="$WORK/home" UPLOAD_DIR="$3" bash "$REPO/$RIG_REL/upload.sh" "$name" bash -c) 2>&1
    else
        (cd "$cwd" && HOME="$WORK/home" bash "$REPO/$RIG_REL/upload.sh" "$name" bash -c) 2>&1
    fi
}

# lib <function> <args...>: one pw-lib.sh function in a subshell, with the real pw-lib.sh.
lib() {
    (unset E2E_RUN_DIR; PW_ROOT="$WORK/pw"; . "$RIG/pw-lib.sh" && "$@") 2>&1
}

echo "rig upload checks"
echo "  rig      $RIG"
echo "  work     $WORK"
echo

# --- upload.sh: where it writes -----------------------------------------------------------------------------------
mkdir -p "$WORK/home"
out=$(upload "$REPO/${PFX}Test" t x/y); rc=$?
check "U1 an upload with UPLOAD_DIR=x/y, run from inside the checkout, holds" 0 "uploaded $WORK/home/x/y/t" "$rc" "$out"
truth "U2 it lands under the home directory (x/y/t/.e2e-revision)" test -f "$WORK/home/x/y/t/.e2e-revision"
truth "U3 it does not land inside the checkout the command ran from" test ! -e "$REPO/x"
out=$(upload "$REPO" abs "$WORK/abs"); rc=$?
check "U4 an absolute UPLOAD_DIR is used as it is" 0 "uploaded $WORK/abs/abs" "$rc" "$out"
out=$(cd "$REPO" && HOME="$WORK/home" UPLOAD_DIR=d bash "$REPO/$RIG_REL/upload.sh" t dash -c 2>&1); rc=$?
check "U5 with dash as the login shell the upload holds (only the check needs bash)" 0 "uploaded $WORK/home/d/t" "$rc" "$out"

# --- upload.sh: UPLOAD_DIR values it must refuse, writing nothing -------------------------------------------------
n=6
for bad in 'a b' '$(x)' '-' '-x' '.' '..' 'a/../b' './x' 'a/./b' 'x/..'; do
    before=$(cd "$WORK/home" && find . | LC_ALL=C sort)
    out=$(upload "$REPO" t "$bad"); rc=$?
    check "U$n UPLOAD_DIR '$bad' is refused" 2 "REFUSED: UPLOAD_DIR" "$rc" "$out"
    n=$((n+1))
    truth "U$n UPLOAD_DIR '$bad' writes nothing" test "$before" = "$(cd "$WORK/home" && find . | LC_ALL=C sort)"
    n=$((n+1))
done

# --- upload.sh: a <name> it must refuse (it goes into the other side's rm -rf) -------------------------------------
n=1
before=$(cd "$WORK/home" && find . | LC_ALL=C sort)
for bad in 'a/b' '..' 'a b' ''; do
    out=$(upload "$REPO" "$bad"); rc=$?
    check "N$n the name '$bad' is refused" 2 "REFUSED: <name>" "$rc" "$out"
    n=$((n+1))
done
truth "N5 and nothing is written" test "$before" = "$(cd "$WORK/home" && find . | LC_ALL=C sort)"

# --- pw_verify_upload on the uploaded tree ------------------------------------------------------------------------
T="$WORK/home/x/y/t"
out=$(lib pw_verify_upload "$T"); rc=$?
check "V1 the tree as uploaded is accepted" 0 "is snapshot" "$rc" "$out"

echo "test('x', () => {});" > "$T/${PFX}Test/Playwright/specs/x.spec.js"
out=$(lib pw_verify_upload "$T"); rc=$?
check "V2 a spec planted after the upload is refused" 2 "${PFX}Test/Playwright/specs/x.spec.js" "$rc" "$out"
check "V3 the refusal names what is not counted, e2e-runs included" 2 "Test/Playwright/e2e-runs" "$rc" "$out"
rm -f "$T/${PFX}Test/Playwright/specs/x.spec.js"

mkdir -p "$T/node_modules" "$T/${PFX}Test/Playwright/node_modules/p"
echo a > "$T/node_modules/a"
echo a > "$T/${PFX}Test/Playwright/node_modules/p/a"
out=$(lib pw_verify_upload "$T"); rc=$?
check "V4 node_modules/a and .e2e-revision present: accepted" 0 "is snapshot" "$rc" "$out"

mkdir -p "$T/${PFX}Test/Playwright/e2e-runs/20261211T000000Z-0000000"
echo s > "$T/${PFX}Test/Playwright/e2e-runs/20261211T000000Z-0000000/summary.txt"
out=$(lib pw_verify_upload "$T"); rc=$?
check "V5 a run folder in Test/Playwright/e2e-runs: accepted" 0 "is snapshot" "$rc" "$out"

mkdir -p "$T/e2e-runs"
echo s > "$T/e2e-runs/summary.txt"
out=$(lib pw_verify_upload "$T"); rc=$?
check "V6 an e2e-runs folder anywhere else is refused (the exception is that one path)" 2 "e2e-runs/summary.txt" "$rc" "$out"
rm -rf "$T/e2e-runs"
mkdir -p "$T/deep/Test/Playwright/e2e-runs"
echo s > "$T/deep/Test/Playwright/e2e-runs/x.spec.js"
out=$(lib pw_verify_upload "$T"); rc=$?
check "V11 a Test/Playwright/e2e-runs folder deeper in the tree is refused" 2 "deep/Test/Playwright/e2e-runs/x.spec.js" "$rc" "$out"
rm -rf "$T/deep"

echo edited >> "$T/${PFX}README.md"
out=$(lib pw_verify_upload "$T"); rc=$?
check "V7 an edited tracked file is refused" 2 "is not snapshot" "$rc" "$out"
echo readme > "$T/${PFX}README.md"
out=$(lib pw_verify_upload "$T"); rc=$?
check "V8 the same file restored: accepted again" 0 "is snapshot" "$rc" "$out"

mv "$T/${PFX}etc/module.xml" "$WORK/module.xml.away"
out=$(lib pw_verify_upload "$T"); rc=$?
check "V9 a missing tracked file is refused" 2 "a listed file is missing" "$rc" "$out"
mv "$WORK/module.xml.away" "$T/${PFX}etc/module.xml"

rm -f "$T/${PFX}link"; ln -s etc "$T/${PFX}link"
out=$(lib pw_verify_upload "$T"); rc=$?
check "V10 a symlink pointing elsewhere is refused" 2 "is not snapshot" "$rc" "$out"
rm -f "$T/${PFX}link"; ln -s README.md "$T/${PFX}link"

# --- pw_verify_upload without a complete record --------------------------------------------------------------------
mv "$T/.e2e-revision" "$WORK/revision.away"
out=$(lib pw_verify_upload "$T"); rc=$?
check "R1 no .e2e-revision: refused" 2 "does not record commit=" "$rc" "$out"
n=2
for key in commit snapshot tracked; do
    grep -v "^$key=" "$WORK/revision.away" > "$T/.e2e-revision"
    out=$(lib pw_verify_upload "$T"); rc=$?
    check "R$n a record without $key=: refused" 2 "does not record commit=" "$rc" "$out"
    n=$((n+1))
done
mv "$WORK/revision.away" "$T/.e2e-revision"
mv "$T.e2e-tracked" "$WORK/tracked.away"
out=$(lib pw_verify_upload "$T"); rc=$?
check "R5 no file list: refused" 2 "is missing or empty" "$rc" "$out"
: > "$T.e2e-tracked"
out=$(lib pw_verify_upload "$T"); rc=$?
check "R6 an empty file list: refused" 2 "is missing or empty" "$rc" "$out"
mv "$WORK/tracked.away" "$T.e2e-tracked"
out=$(lib pw_verify_upload "$T"); rc=$?
check "R7 record and list restored: accepted again" 0 "is snapshot" "$rc" "$out"

# --- pw_verify_tree and pw_e2e_begin on the checkout itself -------------------------------------------------------
out=$(lib pw_verify_tree "$REPO"); rc=$?
check "G1 the clean checkout is accepted" 0 - "$rc" "$out"

echo "test('u', () => {});" > "$REPO/${PFX}Test/Playwright/specs/u.spec.js"
out=$(lib pw_verify_tree "$REPO"); rc=$?
check "G2 an untracked spec under Test/Playwright is refused" 2 "${PFX}Test/Playwright/specs/u.spec.js" "$rc" "$out"
out=$(lib pw_e2e_begin "$REPO"); rc=$?
check "G3 pw_e2e_begin refuses it too" 2 "untracked" "$rc" "$out"
truth "G4 and writes no run folder" test ! -e "$WORK/pw/e2e-runs"
rm -f "$REPO/${PFX}Test/Playwright/specs/u.spec.js"

mkdir -p "$REPO/${PFX}Test/Playwright/specs/report"
echo "test('i', () => {});" > "$REPO/${PFX}Test/Playwright/specs/report/i.spec.js"
out=$(lib pw_verify_tree "$REPO"); rc=$?
check "G9 a spec that .gitignore hides is refused" 2 "${PFX}Test/Playwright/specs/report/i.spec.js" "$rc" "$out"
rm -rf "$REPO/${PFX}Test/Playwright/specs/report"

mkdir -p "$REPO/${PFX}Test/Playwright/e2e-runs/r" "$REPO/${PFX}Test/Playwright/node_modules/p"
echo s > "$REPO/${PFX}Test/Playwright/e2e-runs/r/summary.txt"
echo a > "$REPO/${PFX}Test/Playwright/node_modules/p/a"
echo n > "$REPO/notes.txt"
out=$(lib pw_verify_tree "$REPO"); rc=$?
check "G5 e2e-runs, node_modules (ignored) and an untracked file outside Test/Playwright: accepted" 0 - "$rc" "$out"

out=$(lib pw_verify_tree "$REPO/${PFX}Test"); rc=$?
check "G6 a folder inside the checkout that is not its top is refused" 2 "is not its top" "$rc" "$out"

out=$(lib pw_e2e_begin "$REPO"); rc=$?
check "G7 pw_e2e_begin on the clean checkout writes its run folder" 0 "run folder: $WORK/pw/e2e-runs/" "$rc" "$out"
truth "G8 and records it in LATEST" test -s "$WORK/pw/e2e-runs/LATEST"

mkdir -p "$WORK/used"; echo old > "$WORK/used/summary.txt"
out=$( (PW_ROOT="$WORK/pw"; E2E_RUN_DIR="$WORK/used"; . "$RIG/pw-lib.sh" && pw_e2e_begin "$REPO") 2>&1); rc=$?
check "G10 a run folder that already holds a run is refused" 2 "exists and is not empty" "$rc" "$out"

# --- the serve script's test command: verify, then npm ci, then the run folder -------------------------------------
# Read from the script, because running it needs a store: a failed npm ci must leave no run folder and no LATEST.
# Every such line is listed, and one that does not stop the script when it fails (|| exit) is marked.
order=$(sed -n '/^test)/,/^    ;;/p' "$SERVE" | grep -E '^    (pw_verify_tree|npm ci|npx --no-install playwright install|pw_e2e_begin)' \
    | sed -E -e '/\|\| exit (1|\$\?)$/!s/^ *([a-z_0-9]+).*/\1 GOES ON/' -e 's/^ *(pw_verify_tree|npm ci|npx --no-install playwright install|pw_e2e_begin).*\|\|.*/\1/' \
    | tr '\n' ',')
truth "O1 $(basename "$SERVE") test: verify the tree, npm ci, the browser, then the run folder" \
    test "$order" = "pw_verify_tree,npm ci,npx --no-install playwright install,pw_e2e_begin,"

echo
echo "  $pass passed, $fail failed, $((pass+fail)) cases"
[ "$fail" = 0 ] || exit 1
