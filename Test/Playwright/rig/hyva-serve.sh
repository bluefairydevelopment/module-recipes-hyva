#!/usr/bin/env bash
#
# hyva-serve.sh - a THROWAWAY Hyvä storefront with bluefairy/module-recipes and this package placed from their trees,
# for the strict-CSP and plain-Hyvä browser checks (../specs/10-hyva-csp.spec.js). Adapted from module-free-gift's
# Test/Playwright/rig/hyva-serve.sh (itself from module-mega-menu's). Run ON the test rig; README.md beside this
# script has the procedure.
#
#   hyva-serve.sh setup <v> <base-tree> <hyva-tree>
#                                          copy /var/www/m<v> to $PW_ROOT/hyva<v>, remove every bluefairy/* package,
#                                          install bluefairy/module-recipes from the PACKAGE ARCHIVE of
#                                          <base-tree>/Recipes and this package from the package archive of
#                                          <hyva-tree> (pw-lib.sh pw_package_archive: what git archive ships, so no
#                                          untracked or export-ignored file reaches the store; extracted under
#                                          $PW_ROOT/hyva<v>-packages), with the base module's demo content, setup:install into
#                                          the sandbox database pwh<v>, guest submissions and reviews on, reindex, build both
#                                          Hyvä themes' Tailwind CSS, then `mode strict`
#   hyva-serve.sh mode <v> strict|plain    strict: store view "default" on Hyva/default-csp with the three strict
#                                          CSP rows (report_only 0, scripts/inline 0, scripts/eval 0); plain:
#                                          Hyva/default and no CSP rows
#   hyva-serve.sh start|stop <v>           php -S on 127.0.0.1:5<v> (loopback only)
#   hyva-serve.sh test <v> <hyva-tree> strict|plain [playwright args]
#                                          npm ci and run ../specs against the store in that mode, under the box lock,
#                                          into a run folder (Developer Handbook section 5): $E2E_RUN_DIR, else
#                                          $PW_ROOT/e2e-runs/<UTC stamp>-<sha7> (path in $PW_ROOT/e2e-runs/LATEST) with
#                                          summary.txt, log.txt, report/ (HTML + results.json) and screenshots/;
#                                          E2E_BASE_TREE=<base-tree> also records the base module's tree
#   hyva-serve.sh check-csp <v>            check the uploaded csp-page-cache tarball against its pinned commit and
#                                          tar sha256, and nothing else
#   hyva-serve.sh drop <v>                 under the box lock, stop; drop the database pwh<v>, its user and its
#                                          OpenSearch indices one by one by name (PW_OPENSEARCH, default
#                                          http://127.0.0.1:9200), both password files, the copy and its package
#                                          archives, the extracted csp-page-cache, and the shared scratch
#                                          pw_drop_scratch lists (ms-playwright among it) unless another store still
#                                          exists; exit 1 naming whatever it could not remove. Keeps e2e-runs/, src/
#                                          and rig-lib.sh
#
# <v> is 249 or 248. Never writes /var/www/m<v> (rsync only reads it) or its database. The box's queue lock is
# taken through the rig's own rig-lib.sh, uploaded to $PW_ROOT/rig-lib.sh; no password reaches a command line.
# $PW_ROOT defaults to ~/it-recipes-pw. RECIPES_VERSION and RECIPES_HYVA_VERSION are the versions the path
# repositories give the two packages (defaults 1.5.0 and 1.5.1).
set -u
cmd=${1:-}; v=${2:-}
usage() {
    echo "usage: hyva-serve.sh setup <249|248> <base-tree> <hyva-tree> | mode <249|248> strict|plain" >&2
    echo "       hyva-serve.sh test <249|248> <hyva-tree> strict|plain | start|stop|check-csp|drop <249|248>" >&2
    exit 2
}
case "$v" in 249|248) ;; *) usage ;; esac
ROOT=${PW_ROOT:-$HOME/it-recipes-pw}
C=$ROOT/hyva$v
# The package archives this store is installed from and checked against (pw_package_archive), dropped with it.
PKGS=$C-packages
DB=pwh$v
CONF=$HOME/.config/bluefairy
P=php$(cat "$CONF/php-m$v")
VER=${RECIPES_VERSION:-1.5.0}
HVER=${RECIPES_HYVA_VERSION:-1.5.1}
PORT=5$v
HERE=$(cd "$(dirname "$0")" && pwd)
STRICT_PATHS="csp/mode/storefront/report_only csp/policies/storefront/scripts/inline csp/policies/storefront/scripts/eval"
export COMPOSER_MEMORY_LIMIT=-1

# shellcheck source=pw-lib.sh
. "$HERE/pw-lib.sh"

# setup:install WITHOUT a password on any command line: this PHP (written at run time, the same installer as
# module-recipes' admin-serve.sh) reads the sandbox database password from its 0600 file, makes the admin password,
# keeps it in the 0600 file PW_ADMIN_PASS_FILE names, and runs Magento's CLI in-process.
write_installer() {
    cat > "$ROOT/setup-install.php" <<'PHP'
<?php
declare(strict_types=1);
[, $root, $passFile] = $argv;
$options = array_slice($argv, 3);
foreach ($options as $option) {
    if (preg_match('/^--(db|admin)-password/', $option) === 1) {
        fwrite(STDERR, "REFUSED: pass no password option\n");
        exit(2);
    }
}
if (!is_file($passFile) || (fileperms($passFile) & 0077) !== 0) {
    fwrite(STDERR, "REFUSED: $passFile is missing or readable by others\n");
    exit(2);
}
$dbPassword = trim((string) file_get_contents($passFile));
if (preg_match('/^[0-9a-f]{32}\z/', $dbPassword) !== 1) {
    fwrite(STDERR, "REFUSED: $passFile is not a 32-hex-digit password\n");
    exit(2);
}
$adminPassword = 'Pw' . bin2hex(random_bytes(12)) . '7';
$adminPassFile = (string) getenv('PW_ADMIN_PASS_FILE');
if ($adminPassFile === '') {
    fwrite(STDERR, "REFUSED: PW_ADMIN_PASS_FILE is not set\n");
    exit(2);
}
$old = umask(077);
$written = file_put_contents($adminPassFile . '.new', $adminPassword) === strlen($adminPassword)
    && rename($adminPassFile . '.new', $adminPassFile);
umask($old);
if (!$written || (fileperms($adminPassFile) & 0077) !== 0) {
    fwrite(STDERR, "REFUSED: could not write $adminPassFile as a 0600 file\n");
    exit(2);
}
$_SERVER['argv'] = $argv = array_merge(
    ['bin/magento', 'setup:install'],
    $options,
    ['--db-password=' . $dbPassword, '--admin-password=' . $adminPassword]
);
$_SERVER['argc'] = $argc = count($argv);
unset($dbPassword, $adminPassword);
chdir($root);
require $root . '/app/bootstrap.php';
try {
    set_error_handler([new \Magento\Framework\App\ErrorHandler(), 'handler']);
    $application = new \Magento\Framework\Console\Cli('Magento CLI');
    $application->run();
} catch (\Throwable $e) {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(\Magento\Framework\Console\Cli::RETURN_FAILURE);
}
PHP
}

# packages <base-tree> <hyva-tree>: both packages' archives (pw-lib.sh pw_package_archive: what git archive ships, so
# no untracked or export-ignored file reaches the store), extracted under $PKGS for the path repositories.
packages() {
    pw_package_archive "$1" Recipes "$PKGS/module-recipes.tar" || return 1
    pw_package_archive "$2" . "$PKGS/module-recipes-hyva.tar" || return 1
    pw_place_package "$PKGS/module-recipes.tar" "$PKGS/module-recipes" || return 1
    pw_place_package "$PKGS/module-recipes-hyva.tar" "$PKGS/module-recipes-hyva" || return 1
}

# placed: the store's vendor copies are exactly the two archives.
placed() {
    echo "vendor/bluefairy/module-recipes: $(pw_same_as_archive "$PKGS/module-recipes.tar" vendor/bluefairy/module-recipes)"
    echo "vendor/bluefairy/module-recipes-hyva: $(pw_same_as_archive "$PKGS/module-recipes-hyva.tar" vendor/bluefairy/module-recipes-hyva)"
    pw_same_as_archive "$PKGS/module-recipes.tar" vendor/bluefairy/module-recipes > /dev/null || return 1
    pw_same_as_archive "$PKGS/module-recipes-hyva.tar" vendor/bluefairy/module-recipes-hyva > /dev/null || return 1
    $P -d memory_limit=-1 /usr/local/bin/composer dump-autoload --no-interaction
}

flush() {
    rm -rf generated/code/* generated/metadata/* pub/static/frontend var/view_preprocessed var/cache var/page_cache
    $P bin/magento cache:flush > /dev/null
}

tailwind() {  # both themes, so `mode` can switch without a rebuild
    local t
    $P bin/magento hyva:config:generate || return 1
    for t in magento2-default-theme-csp magento2-default-theme; do
        ( cd "vendor/hyva-themes/$t/web/tailwind" && npm ci --no-audit --no-fund && npm run build ) || return 1
    done
}

# bluefairy/module-csp-page-cache keeps the CSP script hashes with pages in Magento's built-in page cache; without it
# every inline script on a cached page is refused under strict CSP, Hyvä's own included. It used to be copied out of
# the served install's vendor/, but the base stores are clean (no bluefairy/* since 2026-12-10, and they stay so).
# It is not on Private Packagist and the box has no GitHub credentials, so it comes from its GitHub repository as a
# tarball of a PINNED commit (the package has no tagged release), fetched on the Mac and uploaded beside the trees
# (README.md, section 1). The commit is read back out of the tarball itself (git get-tar-commit-id: GitHub builds
# tarballs with git archive, which records it) and must be CSP_PAGE_CACHE_REF. The commit id is only a header, so
# the CONTENT is pinned too: the sha256 of the uncompressed tar (git archive's tar is fixed for a commit; GitHub's gzip
# layer is not promised to be). Then it is installed through a path repository, like the two Recipes packages, and
# recorded in each run's summary.txt. `check-csp <v>` runs the two checks alone. To move the pin, change both values
# together, after reading the new commit's diff.
#
# THE PINS ARE CONSTANTS, not environment defaults: an override in the environment would install another commit while
# the record still read "as pinned". Only the tarball's PATH can be given (CSP_PAGE_CACHE_TARBALL).
readonly CSP_PAGE_CACHE_REF=dd75784d343828dfd4a565fa895ca0ba570b4006
readonly CSP_PAGE_CACHE_TAR_SHA256=59305ef32ac07b8036b315df068518e2d8625bdaca19b40adf24160a6f0d2819
CSP_PAGE_CACHE_TARBALL=${CSP_PAGE_CACHE_TARBALL:-$ROOT/src/csp-page-cache.tar.gz}
CSP_SRC=$ROOT/csp-page-cache-m$v

# csp_page_cache_verify: the uploaded tarball is the pinned commit, byte for byte. Prints why when it is not.
#
# DECOMPRESSED ONCE, to $CSP_SRC.tar, and every check reads that file, and csp_page_cache extracts from it: what was
# checked is what gets installed, whatever the .gz on disk does in between. On success sets CSP_VERIFIED_COMMIT and
# CSP_VERIFIED_SHA256 and leaves $CSP_SRC.tar for the caller; on a refusal removes it.
csp_page_cache_verify() {
    local got sum tar=$CSP_SRC.tar
    CSP_VERIFIED_COMMIT=; CSP_VERIFIED_SHA256=
    [ -f "$CSP_PAGE_CACHE_TARBALL" ] || { echo "no $CSP_PAGE_CACHE_TARBALL: upload it first (README.md, section 1)" >&2; return 1; }
    rm -f "$tar"
    gzip -dc "$CSP_PAGE_CACHE_TARBALL" > "$tar" 2>/dev/null \
        || { echo "REFUSED: $CSP_PAGE_CACHE_TARBALL is not a gzip file" >&2; rm -f "$tar"; return 1; }
    # || got= : a file that is not a git archive makes get-tar-commit-id fail, and under setup's set -e that would end
    # the script before the refusal below could say why.
    got=$(git get-tar-commit-id < "$tar") || got=
    [ "$got" = "$CSP_PAGE_CACHE_REF" ] \
        || { echo "REFUSED: $CSP_PAGE_CACHE_TARBALL is commit ${got:-unknown (no git archive commit id)}, not $CSP_PAGE_CACHE_REF" >&2; rm -f "$tar"; return 1; }
    sum=$(sha256sum < "$tar" | cut -d' ' -f1) || sum=
    [ "$sum" = "$CSP_PAGE_CACHE_TAR_SHA256" ] \
        || { echo "REFUSED: $CSP_PAGE_CACHE_TARBALL carries commit $got but its content is sha256 ${sum:-unknown}, not the pinned $CSP_PAGE_CACHE_TAR_SHA256" >&2; rm -f "$tar"; return 1; }
    CSP_VERIFIED_COMMIT=$got; CSP_VERIFIED_SHA256=$sum
    echo "csp-page-cache tarball: commit $got, tar sha256 $sum (both as pinned)"
}

csp_page_cache() {
    csp_page_cache_verify || return 1
    rm -rf "$CSP_SRC" && mkdir -p "$CSP_SRC" || return 1
    tar -xf "$CSP_SRC.tar" -C "$CSP_SRC" --strip-components=1 || return 1
    rm -f "$CSP_SRC.tar"
    # What was verified, for summary.txt: written only here, after both checks passed.
    printf 'commit=%s\nsha256=%s\n' "$CSP_VERIFIED_COMMIT" "$CSP_VERIFIED_SHA256" > "$CSP_SRC.commit" || return 1
    $P -d memory_limit=-1 /usr/local/bin/composer config repositories.module-csp-page-cache \
        "{\"type\":\"path\",\"url\":\"$CSP_SRC\",\"options\":{\"symlink\":false,\"versions\":{\"bluefairy/module-csp-page-cache\":\"1.0.0\"}}}" || return 1
    $P -d memory_limit=-1 /usr/local/bin/composer require --no-interaction "bluefairy/module-csp-page-cache:1.0.0" || return 1
    diff -rq "$CSP_SRC" vendor/bluefairy/module-csp-page-cache || return 1
    echo "bluefairy/module-csp-page-cache: $(csp_page_cache_installed)"
}

# What the copy holds, for summary.txt: the commit and tar sha256 that csp_page_cache verified (read back from
# $CSP_SRC.commit, not from the pins), and whether vendor/ still matches the extraction.
csp_page_cache_installed() {
    local commit sum checked
    [ -s "$CSP_SRC.commit" ] || { echo "not installed by this script"; return 0; }
    commit=$(sed -n 's/^commit=//p' "$CSP_SRC.commit")
    sum=$(sed -n 's/^sha256=//p' "$CSP_SRC.commit")
    [ -n "$commit" ] || commit="unknown (no commit line in $CSP_SRC.commit)"
    if [ -n "$sum" ]; then
        checked="tarball commit id and tar sha256 $sum checked"
    else
        checked="sha256 not checked"
    fi
    if diff -rq "$CSP_SRC" "$C/vendor/bluefairy/module-csp-page-cache" > /dev/null 2>&1; then
        echo "1.0.0 from github.com/bluefairydevelopment/module-csp-page-cache at commit $commit ($checked), identical to the store's vendor copy"
    else
        echo "WARNING: the store's vendor copy DIFFERS from github.com/bluefairydevelopment/module-csp-page-cache at commit $commit ($checked)"
    fi
}

theme_id() {
    sudo mariadb -N -e "SELECT theme_id FROM $DB.theme WHERE theme_path='$1' AND area='frontend'"
}

set_mode() {
    local mode=$1 theme p sid
    case "$mode" in
    strict)
        theme=$(theme_id Hyva/default-csp); [ -n "$theme" ] || return 1
        $P bin/magento config:set --scope=stores --scope-code=default design/theme/theme_id "$theme" || return 1
        # Store-scope rows in the sandbox database (config:set refuses these paths: no system.xml field).
        sid=$(sudo mariadb -N -e "SELECT store_id FROM $DB.store WHERE code='default'"); [ -n "$sid" ] || return 1
        for p in $STRICT_PATHS; do
            sudo mariadb "$DB" <<< "INSERT INTO core_config_data (scope, scope_id, path, value) VALUES ('stores', $sid, '$p', '0') ON DUPLICATE KEY UPDATE value = '0';" || return 1
        done
        ;;
    plain)
        theme=$(theme_id Hyva/default); [ -n "$theme" ] || return 1
        $P bin/magento config:set --scope=stores --scope-code=default design/theme/theme_id "$theme" || return 1
        # The sandbox database only (never a served one): no CSP rows at any scope.
        sudo mariadb "$DB" <<< "DELETE FROM core_config_data WHERE path LIKE 'csp/%';" || return 1
        ;;
    *) usage ;;
    esac
    flush
    echo "mode $mode: theme $theme; csp rows:"
    sudo mariadb -N "$DB" <<< "SELECT scope, scope_id, path, value FROM core_config_data WHERE path LIKE 'csp/%' ORDER BY path;"
}

case "$cmd" in
setup)
    BASE=${3:-}; HYVA=${4:-}
    [ -f "$BASE/Recipes/registration.php" ] || { echo "$BASE is not a module-recipes tree" >&2; usage; }
    grep -q "BlueFairy_RecipesHyva" "$HYVA/registration.php" 2>/dev/null || { echo "$HYVA is not a module-recipes-hyva tree" >&2; usage; }
    PW_INSTALL=m$v pw_lock "recipes hyva-serve setup | m$v" 3600 || exit $?
    set -e
    pw_stop_server "$PORT"
    mkdir -p "$C"
    rsync -a --delete "${PW_RSYNC_EXCLUDES[@]}" "/var/www/m$v/" "$C/"
    mkdir -p "$C/generated" "$C/var/log" "$C/pub/static" "$C/pub/media"
    rm -f "${C:?}/app/etc/env.php" "${C:?}/app/etc/config.php" "${C:?}/auth.json"
    # The module's demo content (its README, "Optional: sample content"), asked for the way a merchant asks: the
    # flag is in env.php before the patches run. setup:install merges into an existing env.php.
    printf '%s\n' '<?php' "return ['bluefairy_recipes' => ['install_demo_content' => 1]];" > "$C/app/etc/env.php"
    cd "$C"
    pk=$(python3 -c 'import json;print(" ".join(k for k in json.load(open("composer.json")).get("require",{}) if k.startswith("bluefairy/")))')
    echo "removing: $pk"
    [ -z "$pk" ] || $P -d memory_limit=-1 /usr/local/bin/composer remove --no-interaction $pk
    packages "$BASE" "$HYVA"
    $P -d memory_limit=-1 /usr/local/bin/composer config repositories.module-recipes \
        "{\"type\":\"path\",\"url\":\"$PKGS/module-recipes\",\"options\":{\"symlink\":false,\"versions\":{\"bluefairy/module-recipes\":\"$VER\"}}}"
    $P -d memory_limit=-1 /usr/local/bin/composer config repositories.module-recipes-hyva \
        "{\"type\":\"path\",\"url\":\"$PKGS/module-recipes-hyva\",\"options\":{\"symlink\":false,\"versions\":{\"bluefairy/module-recipes-hyva\":\"$HVER\"}}}"
    # The theme the served store has, at its version. Asking for it again would move it alone, away from the theme
    # module it is locked with, and composer refuses that once a newer theme is out.
    theme=
    [ -d vendor/hyva-themes/magento2-default-theme ] || theme="hyva-themes/magento2-default-theme:^1.5"
    $P -d memory_limit=-1 /usr/local/bin/composer require --no-interaction \
        "bluefairy/module-recipes:$VER" "bluefairy/module-recipes-hyva:$HVER" $theme
    placed
    csp_page_cache
    pw_db_user "$DB"
    sudo mariadb <<< "DROP DATABASE IF EXISTS $DB; CREATE DATABASE $DB;"
    write_installer
    PW_ADMIN_PASS_FILE="$CONF/$DB-admin.pass" $P -d memory_limit=-1 "$ROOT/setup-install.php" "$C" "$CONF/db-$DB.pass" \
        --no-interaction --db-host=localhost --db-name="$DB" --db-user="$DB" \
        --base-url="http://127.0.0.1:$PORT/" --backend-frontname=admin \
        --admin-user=rchyva --admin-email=rchyva@example.invalid \
        --admin-firstname=Recipes --admin-lastname=Hyva \
        --search-engine=opensearch --opensearch-host=127.0.0.1 --opensearch-port=9200 \
        --opensearch-index-prefix="$DB" --cleanup-database
    grep -q "'dbname' => '$DB'" app/etc/env.php
    $P -d memory_limit=-1 bin/magento deploy:mode:set developer --skip-compilation
    $P bin/magento config:set web/seo/use_rewrites 1
    $P bin/magento config:set blue_recipes/recipe_submissions/allow_guest_submissions 1
    $P bin/magento config:set blue_recipes/recipe_reviews/allow_guest_reviews 1
    # The copy-link button (specs/30) is off by default.
    $P bin/magento config:set blue_recipes/recipe_list/instagram_share_enabled 1
    $P bin/magento module:status BlueFairy_Recipes BlueFairy_RecipesHyva BlueFairy_CspPageCache
    n=$(sudo mariadb -N "$DB" <<< "SELECT COUNT(*) FROM blue_recipe WHERE is_enabled = 1")
    [ "$n" -gt 0 ] || { echo "no enabled demo recipe was installed: the pages under test would be empty" >&2; exit 1; }
    echo "demo content: $n enabled recipes"
    $P -d memory_limit=-1 bin/magento indexer:reindex > /dev/null
    $P bin/magento cache:enable > /dev/null
    tailwind
    set_mode strict
    echo "setup ok: $C, database $DB"
    ;;
mode)
    cd "$C" || exit 1
    set_mode "${3:-}" || exit 1
    ;;
start)
    cd "$C" || exit 1
    if ss -ltn "sport = :$PORT" | grep -q LISTEN; then echo "127.0.0.1:$PORT is already in use" >&2; exit 1; fi
    rm -rf pub/static/frontend var/view_preprocessed var/page_cache
    $P bin/magento cache:flush > /dev/null
    PHP_CLI_SERVER_WORKERS=4 setsid -f $P -d memory_limit=-1 -S "127.0.0.1:$PORT" -t pub phpserver/router.php \
        > "$C/var/log/php-server.log" 2>&1 < /dev/null
    sleep 2
    curl -s -o /dev/null -w "recipes %{http_code}\n" --max-time 300 "http://127.0.0.1:$PORT/recipes"
    ;;
stop)
    pw_stop_server "$PORT"; echo stopped
    ;;
test)
    HYVA=${3:-}; MODE=${4:-}
    [ -f "$HYVA/Test/Playwright/playwright.config.js" ] || usage
    case "$MODE" in strict|plain) ;; *) usage ;; esac
    shift 4
    PW_INSTALL=m$v pw_lock "recipes hyva playwright $MODE | m$v" 1800 || exit $?
    # Before npm ci reads the tree's package-lock.json: an uploaded tree must be the snapshot its record names, and a
    # checkout must hold no untracked spec (pw_verify_tree), or nothing from it is installed or run. The run folder and
    # LATEST are written only after npm ci and the browser install succeed (pw_e2e_begin, below).
    HYVA=$(cd "$HYVA" && pwd -P) || exit 1
    [ -z "${E2E_BASE_TREE:-}" ] || E2E_BASE_TREE=$(cd "$E2E_BASE_TREE" && pwd -P) || exit 1
    pw_verify_tree "$HYVA" || exit $?
    cd "$HYVA/Test/Playwright" || exit 1
    npm ci --no-audit --no-fund > /dev/null || exit 1
    # The browser build THIS Playwright version needs, into the throwaway root (the box's ~/.cache holds another
    # version's build, and a run without its own fails at launch with no page and no screenshot: M2MAP-1090).
    export PLAYWRIGHT_BROWSERS_PATH=${PLAYWRIGHT_BROWSERS_PATH:-$ROOT/ms-playwright}
    npx --no-install playwright install chromium > /dev/null || exit 1
    pw_e2e_begin "$HYVA" || exit $?
    # What the store view "default" really is, from the store's database: its theme and its CSP rows.
    theme=$(sudo mariadb -N "$DB" <<< "SELECT t.theme_path FROM theme t JOIN core_config_data c ON c.value = t.theme_id
        WHERE c.path = 'design/theme/theme_id' AND c.scope = 'stores'
        AND c.scope_id = (SELECT store_id FROM store WHERE code = 'default')")
    csp=$(sudo mariadb -N "$DB" <<< "SELECT CONCAT(path, '=', value) FROM core_config_data WHERE path LIKE 'csp/%'
        ORDER BY path" | tr '\n' ' ')
    if [ "$MODE" = strict ]; then label=hyva-strict; name="Hyva strict CSP"; else label=hyva-permissive; name="Hyva permissive (no CSP)"; fi
    # The store's installed copies against the package archives of the trees under test: what a merchant would
    # install from them, so an untracked or export-ignored file in a tree cannot pass as tested.
    # Anything not shown to be what ships makes the verdict RED (PW_E2E_STORE_CHECK): a copy that differs from its
    # archive, a tree with no verified archive, a base module whose tree was not named, a csp-page-cache that is not
    # the verified extraction.
    same() {  # same <tree> <sub|.> <name> <vendor dir>: sets SAME_TEXT; status 0 when the copy is the archive
        local out
        if out=$(pw_package_archive "$1" "$2" "$PKGS/tested-$3.tar" 2>&1); then
            if out=$(pw_same_as_archive "$PKGS/tested-$3.tar" "$4"); then
                SAME_TEXT="the store's copy is $out"; return 0
            fi
            SAME_TEXT="the store's copy is $out"; return 1
        fi
        SAME_TEXT="WARNING: no package archive of the tree, so the store's copy is unverified: $out"; return 1
    }
    bad=
    same "$HYVA" . hyva "$C/vendor/bluefairy/module-recipes-hyva" || bad="$bad module-recipes-hyva"
    tested="the package archive of $HYVA (git archive of its tracked files; bluefairy/module-recipes-hyva $HVER): $SAME_TEXT"
    if [ -n "${E2E_BASE_TREE:-}" ]; then
        base_rev=$(sed -n 's/^commit=//p' "$E2E_BASE_TREE/.e2e-revision" 2>/dev/null)
        same "$E2E_BASE_TREE" Recipes base "$C/vendor/bluefairy/module-recipes" || bad="$bad module-recipes"
        tested="$tested; bluefairy/module-recipes $VER, the package archive of $E2E_BASE_TREE/Recipes at ${base_rev:-an unrecorded commit}: $SAME_TEXT"
    else
        bad="$bad module-recipes(no-E2E_BASE_TREE)"
        tested="$tested; WARNING: bluefairy/module-recipes is unverified, the copy placed at setup (set E2E_BASE_TREE to check it)"
    fi
    csp_text=$(csp_page_cache_installed)
    case "$csp_text" in
        *sha256\ not\ checked*) bad="$bad module-csp-page-cache(sha256-not-checked)" ;;
        1.0.0\ from\ *identical\ to\ the\ store\'s\ vendor\ copy) ;;
        *) bad="$bad module-csp-page-cache" ;;
    esac
    tested="$tested; bluefairy/module-csp-page-cache $csp_text"
    if [ -z "$bad" ]; then PW_E2E_STORE_CHECK=ok; else PW_E2E_STORE_CHECK="FAILED:$bad"; fi
    export PW_E2E_STORE_CHECK
    # The suite's exit status is read with rc=$? straight after Playwright: its output goes to log.txt, not through
    # a pipe (a pipeline's status is the last command's).
    BFD_HYVA_CSP_BASE_URL="http://127.0.0.1:$PORT" RECIPES_CSP_MODE="$MODE" npx playwright test "$@" > "$E2E_RUN_DIR/log.txt" 2>&1
    rc=$?
    pw_run_folder_check "$HYVA/Test/Playwright" BFD_HYVA_CSP_BASE_URL="http://127.0.0.1:$PORT" RECIPES_CSP_MODE="$MODE"
    PW_E2E_EXIT=1
    E2E_REPO_NAME="module-recipes-hyva (bluefairy/module-recipes-hyva $HVER)" pw_e2e_end "$rc" "$label" \
        "$name: ${theme:-unknown} on store view default, CSP rows: ${csp:-none}; m$v copy, developer mode" \
        "$C" "$P" "$tested" \
        "hyva-serve.sh test $v $HYVA $MODE${*:+ $*}  ->  npx playwright test${*:+ $*} (in $HYVA/Test/Playwright, PW_ROOT=$ROOT)"
    # The status summary.txt records as "Script exit": Playwright's, or 1 when it said 0 but the verdict is RED.
    exit "$PW_E2E_EXIT"
    ;;
check-csp)
    # The uploaded csp-page-cache tarball against the pins, without building anything (setup runs the same checks).
    set -e
    csp_page_cache_verify
    rm -f "$CSP_SRC.tar"
    ;;
drop)
    # The lock FIRST: another command holding it may be using this store.
    PW_INSTALL=m$v pw_lock "recipes hyva-serve drop | m$v" 600 || exit $?
    pw_stop_server "$PORT"
    # Everything setup and test made: the database, its user, its OpenSearch indices (pwh<v>_), both password files,
    # the copy, the extracted csp-page-cache and pw_drop_scratch's list. Each step's status is read; a drop that could
    # not remove something says so and exits non-zero.
    failed=
    sudo mariadb <<< "DROP DATABASE IF EXISTS $DB; DROP USER IF EXISTS '$DB'@'localhost';" || failed="$failed database-and-user"
    pw_drop_indices "$DB" || failed="$failed opensearch-indices"
    rm -rf "${C:?}" "${PKGS:?}" "${CSP_SRC:?}" "$CSP_SRC.commit" "$CSP_SRC.tar" || failed="$failed copy"
    rm -f "${CONF:?}/db-${DB:?}.pass" "${CONF:?}/${DB:?}-admin.pass" || failed="$failed password-files"
    pw_drop_scratch || failed="$failed scratch"
    if [ -n "$failed" ]; then
        echo "drop INCOMPLETE for $DB, could not remove:$failed" >&2
        exit 1
    fi
    echo "dropped $C, database and user $DB, its indices, package archives and password files (the shared scratch as said above); kept $ROOT/e2e-runs, $ROOT/src and $ROOT/rig-lib.sh"
    ;;
*)
    usage
    ;;
esac
