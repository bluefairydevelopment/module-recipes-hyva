#!/usr/bin/env bash
#
# The pre-push hook's verdict path, seen to accept AND to refuse.
#
#   bash scripts/tests/test-pre-push-verdict.sh
#
# Adapted from module-mega-menu's scripts/tests/test-pre-push-verdict.sh for the hook this
# repository carries (ported from module-free-gift), which has no local fallback: a verdict that
# is not accepted is a REFUSAL, exit 1, with the reason and the instruction printed.
#
# WHY THIS FILE EXISTS. The accept path lets a tag be pushed without running any suite on this
# machine. A bug in it that wrongly accepts is invisible: the push succeeds, which is what it does
# when everything is right. The only way to know it still refuses is to make it refuse, on
# purpose, for each reason it claims to refuse for - and to see the one correct verdict accepted,
# or every refusal could be a hook that refuses everything.
#
# Run it on the test server, not on a developer machine. Needs a clone with at least two commits.

set -u

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
HOOK="$ROOT/.githooks/pre-push"
WORK="$(mktemp -d "${TMPDIR:-/tmp}/pre-push-verdict.XXXXXX")"
trap 'rm -rf "$WORK"' EXIT

[ -r "$HOOK" ] || { echo "no hook at $HOOK" >&2; exit 2; }

TAG_SHA="$(git -C "$ROOT" rev-parse HEAD)"
TAG_TREE="$(git -C "$ROOT" rev-parse 'HEAD^{tree}')"
OTHER_SHA="$(git -C "$ROOT" rev-parse HEAD~1)" || { echo "needs at least two commits" >&2; exit 2; }
OTHER_TREE="$(git -C "$ROOT" rev-parse 'HEAD~1^{tree}')"
[ "$TAG_TREE" != "$OTHER_TREE" ] || { echo "HEAD and HEAD~1 share a tree; the wrong-tree case would mean nothing" >&2; exit 2; }

INSTRUCTION="gate both pairs, then RIG_VERDICT=<file> git push origin <tag>"
pass=0; fail=0

# check <label> <want-exit> <want-substring> <stdin> [env assignments...]
# Drives the hook exactly as git does: remote name and URL as arguments, refspec lines on stdin.
check() {
    local label="$1" want_rc="$2" want_txt="$3" input="$4"; shift 4
    local out rc
    out=$(cd "$ROOT" && printf '%s\n' "$input" | env -u RIG_VERDICT "$@" bash "$HOOK" origin git@example.invalid:x/y.git 2>&1)
    rc=$?
    if [ "$rc" = "$want_rc" ] && printf '%s' "$out" | grep -qF -- "$want_txt" \
        && { [ "$want_rc" = 0 ] || printf '%s' "$out" | grep -qF -- "$INSTRUCTION"; }; then
        printf '  ok    %s\n' "$label"; pass=$((pass+1))
    else
        printf '  FAIL  %s\n        wanted exit %s containing %s\n        got exit %s: %s\n' \
            "$label" "$want_rc" "'$want_txt'" "$rc" "$(printf '%s' "$out" | tr '\n' ' ' | cut -c1-300)"
        fail=$((fail+1))
    fi
}

tag_line() { echo "refs/tags/v$2 $1 refs/tags/v$2 0000000000000000000000000000000000000000"; }
ONE_TAG="$(tag_line "$TAG_SHA" 9.9.9)"

mkverdict() {  # mkverdict <file> <tree> <both|os|ee|none|red|twotrees|bothred>
    { echo "rig-verdict 1"
      echo "tree $2"
      echo "repo module-recipes-hyva"
      echo "version 9.9.9"
      case "$3" in
        both) echo "verdict VERDICT GREEN (installs 249 248)"; echo "run 20261210-000000-1"
              echo "verdict VERDICT GREEN (installs 249c 248c)"; echo "run 20261210-000000-2" ;;
        os)   echo "verdict VERDICT GREEN (installs 249 248)"; echo "run 20261210-000000-1" ;;
        ee)   echo "verdict VERDICT GREEN (installs 249c 248c)"; echo "run 20261210-000000-2" ;;
        red)  echo "verdict VERDICT RED (installs 249 248)"; echo "run 20261210-000000-1"
              echo "verdict VERDICT GREEN (installs 249c 248c)"; echo "run 20261210-000000-2" ;;
        none) : ;;
        twotrees) echo "verdict VERDICT GREEN (installs 249 248)"; echo "run 20261210-000000-1"
              echo "verdict VERDICT GREEN (installs 249c 248c)"; echo "run 20261210-000000-2"
              echo "tree $OTHER_TREE" ;;
        bothred) echo "verdict VERDICT GREEN (installs 249 248)"; echo "run 20261210-000000-1"
              echo "verdict VERDICT GREEN (installs 249c 248c)"; echo "run 20261210-000000-2"
              echo "verdict VERDICT RED (installs 283 only - not a verdict)"; echo "run 20261210-000000-3" ;;
      esac
    } > "$1"
}

echo "pre-push verdict path"
echo "  hook     $HOOK"
echo "  tag sha  $TAG_SHA"
echo "  tag tree $TAG_TREE"
echo

# --- THE ONE CASE THAT MUST PASS --------------------------------------------------------------
mkverdict "$WORK/good" "$TAG_TREE" both
check "A1 a verdict for THIS tree with both pairs GREEN is accepted" \
    0 "recorded verdict accepted for tree $TAG_TREE" "$ONE_TAG" RIG_VERDICT="$WORK/good"

# --- EVERY WAY IT MUST REFUSE -----------------------------------------------------------------
check "A2 no verdict at all (RIG_VERDICT unset)" \
    1 "RIG_VERDICT is not set" "$ONE_TAG"

check "A3 a RIG_VERDICT naming a file that does not exist" \
    1 "cannot be read" "$ONE_TAG" RIG_VERDICT="$WORK/nope"

mkverdict "$WORK/wrongtree" "$OTHER_TREE" both
check "A4 a verdict for a DIFFERENT tree (the squash-merge trap)" \
    1 "does not vouch for what is being pushed" "$ONE_TAG" RIG_VERDICT="$WORK/wrongtree"

mkverdict "$WORK/os" "$TAG_TREE" os
check "A5 Open Source pair only" \
    1 "carries 1 GREEN pair(s)" "$ONE_TAG" RIG_VERDICT="$WORK/os"

mkverdict "$WORK/ee" "$TAG_TREE" ee
check "A6 Commerce pair only" \
    1 "carries 1 GREEN pair(s)" "$ONE_TAG" RIG_VERDICT="$WORK/ee"

mkverdict "$WORK/none" "$TAG_TREE" none
check "A7 right tree, no GREEN pair at all" \
    1 "carries 0 GREEN pair(s)" "$ONE_TAG" RIG_VERDICT="$WORK/none"

mkverdict "$WORK/red" "$TAG_TREE" red
check "A8 one pair RED, the other GREEN" \
    1 "carries 1 GREEN pair(s)" "$ONE_TAG" RIG_VERDICT="$WORK/red"

check "A9 two tags in one push, even with a good verdict for the first" \
    1 "2 tags are being pushed" "$ONE_TAG
$(tag_line "$OTHER_SHA" 9.9.8)" RIG_VERDICT="$WORK/good"

check "A10 a tag that is not a version" \
    1 "is not a version" "$(echo "refs/tags/nightly $TAG_SHA refs/tags/nightly 0000000000000000000000000000000000000000")" \
    RIG_VERDICT="$WORK/good"

# There is no local fallback to switch on: neither variable the old hooks read can turn a missing
# verdict into a pass.
check "A11 GATE_LOCAL=1 and MAGENTO_ROOT set, still no verdict: refused" \
    1 "RIG_VERDICT is not set" "$ONE_TAG" GATE_LOCAL=1 MAGENTO_ROOT=/nonexistent

# A tag pushed from a non-tag local ref: `git push origin HEAD:refs/tags/v9.9.9`. Git hands the hook
# the LOCAL ref as HEAD and the REMOTE ref as the tag, so a hook classifying by the local ref alone
# treats it as a branch push and never asks for a verdict.
check "A12 a tag pushed as HEAD:refs/tags/v9.9.9, no verdict: refused for the missing verdict" \
    1 "RIG_VERDICT is not set" "HEAD $TAG_SHA refs/tags/v9.9.9 0000000000000000000000000000000000000000"

mkverdict "$WORK/twotrees" "$TAG_TREE" twotrees
check "A13 a verdict for THIS tree that also names another tree" \
    1 "the verdict names 2 trees" "$ONE_TAG" RIG_VERDICT="$WORK/twotrees"

mkverdict "$WORK/bothred" "$TAG_TREE" bothred
check "A14 both pairs GREEN but a VERDICT RED line as well" \
    1 "records 1 VERDICT RED line(s)" "$ONE_TAG" RIG_VERDICT="$WORK/bothred"

echo
echo "  $pass passed, $fail failed, $((pass+fail)) cases"
[ "$fail" = 0 ] || exit 1
