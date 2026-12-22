#!/usr/bin/env bash
# upload.sh <name> <shell command...> - put this checkout on the rig in ONE step (README section 1). Run it from
# anywhere inside the checkout:
#
#   bash Test/Playwright/rig/upload.sh hyva $RIG_HOME/bin/rig ssh
#
# (bluefairy/module-recipes, the base module, is uploaded as "tree" with its own Recipes/Test/Playwright/rig/upload.sh.)
# <shell command...> is given one argument, a shell command line, and the upload on its stdin; `bash -c` writes on
# this machine instead. The command line is POSIX sh, so a POSIX login shell (sh, dash, bash, zsh) runs it; only the final check runs under bash.
# It starts in the home directory (`cd`), and under ${UPLOAD_DIR:-it-recipes-pw/src} (relative to that home directory,
# or absolute; letters, digits, . _ / and - only, not starting with -, no . or .. path segment) it writes:
#
#   <name>/                the tracked files of ONE snapshot of this checkout (`git stash create`, so a tracked edit
#                          is in it and an untracked file is not; HEAD when nothing is edited), Test/ included
#   <name>/.e2e-revision   commit= (HEAD), snapshot=, tree= (HEAD's git tree), tracked= (the snapshot's git tree) and
#                          a changed= line per edited file
#   <name>.e2e-tracked     `git ls-tree -r` of the snapshot: the paths and modes the rig hashes the tree against
#   <name>.package.tar     `git archive` of the snapshot (what a merchant installs); the archive carries the
#                          snapshot's commit id, which the rig compares with snapshot=
#
# All four come from the same snapshot in the same run, so they cannot be of different commits or worktrees, and the
# rig refuses any of them that is not (pw-lib.sh pw_verify_upload, pw_package_archive). The last step on the other
# side is pw_verify_upload itself, so an upload that does not hold exits non-zero. Runs on the developer's machine (git
# and tar only) or on the rig.
set -euo pipefail
PKG=
LIB=Test/Playwright/rig/pw-lib.sh
name=${1:-}
[ $# -ge 2 ] || { echo "usage: upload.sh <name> <shell command...>" >&2; exit 2; }
shift
case $name in '' | *[!A-Za-z0-9_-]*) echo "REFUSED: <name> is letters, digits, - and _ only" >&2; exit 2 ;; esac
# A path, relative to the home directory on the other side or absolute: nothing the remote shell would expand, no
# option-like leading -, and no . or .. segment that could leave the upload directory. A relative one is sent as ./<dir>.
dir=${UPLOAD_DIR:-it-recipes-pw/src}
case $dir in '' | *[!A-Za-z0-9._/-]*) echo "REFUSED: UPLOAD_DIR is letters, digits, . _ / and - only" >&2; exit 2 ;; esac
case $dir in -*) echo "REFUSED: UPLOAD_DIR does not start with -" >&2; exit 2 ;; esac
case /$dir/ in */./* | */../*) echo "REFUSED: UPLOAD_DIR has no . or .. path segment" >&2; exit 2 ;; esac
case $dir in /*) ;; *) dir=./$dir ;; esac
cd "$(git rev-parse --show-toplevel)"
snap=$(git stash create)
snap=${snap:-$(git rev-parse HEAD)}
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
mkdir "$tmp/$name"
{
    echo "commit=$(git rev-parse HEAD)"
    echo "snapshot=$snap"
    echo "tree=$(git rev-parse 'HEAD^{tree}')"
    echo "tracked=$(git rev-parse "$snap^{tree}")"
    git status --porcelain --untracked-files=no | sed 's/^/changed=/'
} > "$tmp/$name/.e2e-revision"
git -c core.quotePath=false ls-tree -r --full-tree "$snap" > "$tmp/$name.e2e-tracked"
git archive --format=tar "$snap" ${PKG:+"$PKG"} > "$tmp/$name.package.tar"
# The snapshot's files through a private index: the checkout's own index and working tree are not touched.
GIT_INDEX_FILE=$tmp/index git read-tree "$snap"
GIT_INDEX_FILE=$tmp/index git checkout-index -a --prefix="$tmp/$name/"
rm -f "$tmp/index"
# On the other side: each step on its own line and stopped on failure, so nothing is removed anywhere but in the
# upload directory; then the box checks the upload (pw_verify_upload, under bash: pw-lib.sh is bash) and the exit
# status says whether it holds.
COPYFILE_DISABLE=1 tar --no-xattrs -C "$tmp" -cf - "$name" "$name.e2e-tracked" "$name.package.tar" | "$@" "set -e
cd || exit 1
mkdir -p '$dir' || exit 1
cd '$dir' || exit 1
rm -rf '$name' '$name.e2e-tracked' '$name.package.tar' '.upload-$name'
mkdir '.upload-$name' || exit 1
tar -xf - -C '.upload-$name' || exit 1
mv '.upload-$name/$name' '.upload-$name/$name.e2e-tracked' '.upload-$name/$name.package.tar' . || exit 1
rmdir '.upload-$name' || exit 1
bash -c '. \"\$1\" && pw_verify_upload \"\$2\"' upload \"\$PWD/$name/$LIB\" \"\$PWD/$name\" || exit 1
echo \"uploaded \$PWD/$name: commit $(git rev-parse HEAD), snapshot $snap\""
