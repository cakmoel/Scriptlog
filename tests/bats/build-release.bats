#!/usr/bin/env bats
#
# Run from the project root:   bats tests/
# Point at another copy:       SCRIPT=/path/to/build-release.sh bats tests/
#
# Every test works in its own temporary directory on a synthetic repository.
# Real git, php, zip, unzip and Composer are used; the fixture has no
# dependencies, so no package downloads are needed.

bats_require_minimum_version 1.5.0

setup_file() {
    export SCRIPT="${SCRIPT:-$BATS_TEST_DIRNAME/../../build-release.sh}"
    export COMPOSER_ALLOW_SUPERUSER=1
    export COMPOSER_HOME="$BATS_FILE_TMPDIR/composer-home"
    source "$BATS_TEST_DIRNAME/build-release-helper.bash"
    make_fixture_repo "$BATS_FILE_TMPDIR/template"
}

setup() {
    REPO="$BATS_TEST_TMPDIR/repo"
    cp -a "$BATS_FILE_TMPDIR/template" "$REPO"
    export TMPDIR="$BATS_TEST_TMPDIR/tmp"
    mkdir -p "$TMPDIR"
    OUT="$BATS_TEST_TMPDIR/out/release.zip"
    cd "$REPO"
}

# --- helpers --------------------------------------------------------------

load_script() {
    source "$SCRIPT"
    REPO_ROOT="$(pwd -P)"
}

stage_release() {
    load_script
    prepare_build_directory >/dev/null
    copy_production_files >/dev/null
    materialize_runtime_directories >/dev/null
}

# Build a staged release that passes final structure and archive validation.
prepared_release() {
    stage_release
    remove_build_only_files >/dev/null
    mkdir -p "$RELEASE_DIR/lib/vendor"
    touch "$RELEASE_DIR/lib/vendor/autoload.php"
    chmod 644 "$RELEASE_DIR/lib/vendor/autoload.php"
    validate_final_structure >/dev/null
}

build() { run bash "$SCRIPT" -o "$OUT" "$@"; }

commit_all() { git add -A && git commit -qm change; }

# --- arguments ------------------------------------------------------------

@test "sourcing runs nothing and changes no shell options" {
    before="$(set +o)"
    source "$SCRIPT"
    [ "$(set +o)" = "$before" ]
    [ ! -e dist ]
}

@test "build-release.sh is executable" {
    [ -x "$SCRIPT" ]
}

@test "--help exits 0 and lists options" {
    run bash "$SCRIPT" --help
    [ "$status" -eq 0 ]
    [[ "$output" == *"Usage:"* ]]
    [[ "$output" == *"-o, --output"* ]]
    [[ "$output" == *"-q, --quiet"* ]]
    [[ "$output" == *"--require-clean"* ]]
    [[ "$output" == *"-h, --help"* ]]
}

@test "unknown option is rejected" {
    run bash "$SCRIPT" --bogus
    [ "$status" -eq 1 ]
    [[ "$output" == *"Unknown option: --bogus"* ]]
}

@test "-o without a value is rejected" {
    run bash "$SCRIPT" -o
    [ "$status" -eq 1 ]
    [[ "$output" == *"Missing argument"* ]]
}

@test "empty --output= is rejected" {
    run bash "$SCRIPT" --output=
    [ "$status" -eq 1 ]
    [[ "$output" == *"cannot be empty"* ]]
}

@test "parse_args sets every flag" {
    load_script
    parse_args -q --require-clean --output x.zip
    [ "$QUIET" = true ]
    [ "$REQUIRE_CLEAN" = true ]
    [ "$OUTPUT_PATH" = x.zip ]
    [ "$OUTPUT_EXPLICIT" = true ]
}

@test "parse_args accepts long forms and keeps unset defaults" {
    load_script
    parse_args --quiet --output=long.zip
    [ "$QUIET" = true ]
    [ "$REQUIRE_CLEAN" = false ]
    [ "$OUTPUT_PATH" = long.zip ]
    [ "$OUTPUT_EXPLICIT" = true ]
}

# --- rules ----------------------------------------------------------------

@test "include_path accepts production paths" {
    load_script
    for p in index.php admin/a.php api/a.php install/index.php \
             lib/x/y.php public/index.php \
             public/cache/a public/cache/.htaccess public/log/a public/files/a \
             public/themes/blog/a.php composer-runtime.json composer-runtime.lock \
             patches/intervention-image-php84.patch; do
        include_path "$p" || { echo "rejected: $p"; return 1; }
    done
}

@test "include_path rejects everything else" {
    load_script
    for p in config.php .env .htaccess README.md tests/a.php docs/a.md \
             bin/preload.php bin/scriptlog bin/.htaccess composer.json composer.lock \
             lib/vendor lib/vendor/autoload.php lib/console/Placeholder.php \
             patches/other.patch \
             public/other.php public/themes/valdur/a.php \
             public/themes/blogx/a.php sub/index.php AGENTS.md package.json \
             deepshit.sh socrates-blade/README.md build-release.sh; do
        ! include_path "$p" || { echo "accepted: $p"; return 1; }
    done
}

@test "is_env_file flags real env files but not templates" {
    load_script
    is_env_file .env
    is_env_file lib/a/.env.production
    is_env_file .env.local
    ! is_env_file .env.example
    ! is_env_file .env.sample
    ! is_env_file .env.dist
    ! is_env_file env.sample.md
    ! is_env_file lib/environment.php
    ! is_env_file lib/foo.env
}

# --- output path ----------------------------------------------------------

@test "resolve_output_path: default is under the repository root" {
    load_script
    ORIG_PWD=/somewhere
    resolve_output_path
    [ "$OUTPUT_PATH" = "$REPO_ROOT/dist/scriptlog-release.zip" ]
}

@test "resolve_output_path: explicit relative path uses the caller's directory" {
    load_script
    ORIG_PWD="$REPO_ROOT/lib"
    parse_args -o rel.zip
    resolve_output_path
    [ "$OUTPUT_PATH" = "$REPO_ROOT/lib/rel.zip" ]
}

@test "resolve_output_path: --output= resolves relative to the caller's directory" {
    load_script
    ORIG_PWD="$REPO_ROOT/install"
    parse_args --output=rel.zip
    resolve_output_path
    [ "$OUTPUT_PATH" = "$REPO_ROOT/install/rel.zip" ]
}

@test "output without .zip suffix is refused and the file is untouched" {
    run bash "$SCRIPT" -o lib/main.php
    [ "$status" -eq 1 ]
    [[ "$output" == *"must end in .zip"* ]]
    [ "$(cat lib/main.php)" = "fixture lib/main.php" ]
}

@test "output path that is an existing directory is refused" {
    mkdir lib/out.zip
    run bash "$SCRIPT" -o lib/out.zip
    [ "$status" -eq 1 ]
    [[ "$output" == *"Output path is a directory: lib/out.zip"* ]]
}

@test "output over a tracked .zip is refused" {
    echo original > lib/data.zip
    commit_all
    run bash "$SCRIPT" -o lib/data.zip
    [ "$status" -eq 1 ]
    [[ "$output" == *"overwrite a tracked file"* ]]
    [ "$(cat lib/data.zip)" = original ]
}

# --- preflight ------------------------------------------------------------

@test "fails outside a Git repository" {
    cd "$BATS_TEST_TMPDIR"
    GIT_CEILING_DIRECTORIES="$BATS_TEST_TMPDIR" run bash "$SCRIPT"
    [ "$status" -eq 1 ]
    [[ "$output" == *"inside a Git repository"* ]]
}

@test "missing required file is reported" {
    rm robots.txt
    load_script
    run check_source_manifests
    [ "$status" -eq 1 ]
    [[ "$output" == *"missing: robots.txt"* ]]
}

@test "untracked required file is reported" {
    git rm -q --cached robots.txt
    load_script
    run check_source_manifests
    [ "$status" -eq 1 ]
    [[ "$output" == *"not tracked by Git: robots.txt"* ]]
}

@test "root .htaccess and README.md are not required source files" {
    rm .htaccess README.md
    load_script
    run check_source_manifests
    [ "$status" -eq 0 ]
}

@test "dirty tree warns by default and fails with --require-clean" {
    echo change >> index.php
    load_script
    run check_working_tree
    [ "$status" -eq 0 ]
    [[ "$output" == *"WILL be included"* ]]
    REQUIRE_CLEAN=true
    run check_working_tree
    [ "$status" -eq 1 ]
    [[ "$output" == *"uncommitted changes (--require-clean)"* ]]
}

@test "--require-clean fails before staging when a tracked file is modified" {
    echo change >> index.php
    build --require-clean
    [ "$status" -eq 1 ]
    [[ "$output" == *"uncommitted changes (--require-clean)"* ]]
    [ ! -e "$OUT" ]
}

@test "untracked files do not make the tree dirty" {
    echo untracked > lib/untracked.php
    load_script
    REQUIRE_CLEAN=true
    run check_working_tree
    [ "$status" -eq 0 ]
    [ -z "$output" ]
}

# --- staging --------------------------------------------------------------

@test "staging copies only allowlisted files" {
    stage_release
    [ -f "$RELEASE_DIR/lib/main.php" ]
    [ -f "$RELEASE_DIR/public/themes/blog/index.php" ]
    [ -f "$RELEASE_DIR/admin/plugins/hello-world/plugin.php" ]
    [ -f "$RELEASE_DIR/composer-runtime.json" ]
    [ -f "$RELEASE_DIR/composer-runtime.lock" ]
    [ -f "$RELEASE_DIR/patches/intervention-image-php84.patch" ]
    [ -f "$RELEASE_DIR/public/cache/.htaccess" ]
    [ ! -e "$RELEASE_DIR/.htaccess" ]
    [ ! -e "$RELEASE_DIR/README.md" ]
    [ ! -e "$RELEASE_DIR/bin" ]
    [ ! -e "$RELEASE_DIR/lib/console" ]
    [ ! -e "$RELEASE_DIR/composer.json" ]
    [ ! -e "$RELEASE_DIR/composer.lock" ]
    [ ! -e "$RELEASE_DIR/tests" ]
    [ ! -e "$RELEASE_DIR/docs" ]
    [ ! -e "$RELEASE_DIR/socrates-blade" ]
    [ ! -e "$RELEASE_DIR/bin/preload.php" ]
    [ ! -e "$RELEASE_DIR/public/themes/valdur" ]
    [ ! -e "$RELEASE_DIR/public/themes/valgus" ]
    [ ! -e "$RELEASE_DIR/public/themes/tastybites" ]
    [ ! -e "$RELEASE_DIR/public/themes/restoblog" ]
    [ ! -e "$RELEASE_DIR/AGENTS.md" ]
    [ ! -e "$RELEASE_DIR/package.json" ]
    [ ! -e "$RELEASE_DIR/deepshit.sh" ]
    [ ! -e "$RELEASE_DIR/config.php" ]
    [ ! -e "$RELEASE_DIR/.env" ]
    [ ! -e "$RELEASE_DIR/lib/vendor" ]
}

@test "staging materializes every canonical runtime directory" {
    stage_release
    for dir in admin/plugins public/cache public/cache/rate_limit \
               public/log public/log/unlock_attempts public/files \
               public/files/pictures public/files/pictures/large \
               public/files/pictures/medium public/files/pictures/small \
               public/files/audio public/files/video public/files/docs \
               public/files/cache public/files/cache/dotenv \
               public/files/cache/htmlpurifier public/files/cache/sanitize \
               public/files/cache/scheduled public/files/cache/sessions \
               public/files/cache/translations public/themes; do
        [ -d "$RELEASE_DIR/$dir" ] || { echo "missing: $dir"; return 1; }
    done
}

@test "untracked files are not staged" {
    echo secret > lib/untracked.php
    stage_release
    [ ! -e "$RELEASE_DIR/lib/untracked.php" ]
}

@test "file modes come from the Git index, not the working tree" {
    chmod 600 index.php
    chmod 700 install/index.php
    stage_release
    [ "$(stat -c %a "$RELEASE_DIR/index.php")" = 644 ]
    [ "$(stat -c %a "$RELEASE_DIR/install/index.php")" = 755 ]
}

@test "filenames with spaces and leading dashes are copied" {
    echo a > "lib/with space.php"
    echo b > lib/-dash.php
    git add -A
    stage_release
    [ -f "$RELEASE_DIR/lib/with space.php" ]
    [ -f "$RELEASE_DIR/lib/-dash.php" ]
}

@test "deleted tracked production file fails the build" {
    rm lib/main.php
    load_script
    prepare_build_directory >/dev/null
    run copy_production_files
    [ "$status" -eq 1 ]
    [[ "$output" == *"Tracked production file is missing or changed type: lib/main.php"* ]]
}

@test "tracked nested .env fails the build" {
    echo X=1 > lib/.env
    git add -f lib/.env
    build
    [ "$status" -eq 1 ]
    [[ "$output" == *"environment file must not ship: lib/.env"* ]]
    [ ! -e "$OUT" ]
}

@test "gitlink (submodule) inside an included directory is refused" {
    git update-index --add --cacheinfo "160000,$(git rev-parse HEAD),lib/sub"
    mkdir lib/sub
    echo private > lib/sub/private.txt
    build
    [ "$status" -eq 1 ]
    [[ "$output" == *"Submodules are not supported in the release: lib/sub"* ]]
}

@test "symlinked parent directory is refused" {
    mkdir "$BATS_TEST_TMPDIR/elsewhere"
    echo outside > "$BATS_TEST_TMPDIR/elsewhere/index.php"
    rm -r api
    ln -s "$BATS_TEST_TMPDIR/elsewhere" api
    build
    [ "$status" -eq 1 ]
    [[ "$output" == *"Parent directory is a symlink: api"* ]]
    [ ! -e "$OUT" ]
}

# --- symlinks -------------------------------------------------------------

@test "absolute symlink is refused (no outside content leaks)" {
    echo TOPSECRET > "$BATS_TEST_TMPDIR/secret"
    ln -s "$BATS_TEST_TMPDIR/secret" lib/leak
    commit_all
    build
    [ "$status" -eq 1 ]
    [[ "$output" == *"Absolute symlink in release: lib/leak"* ]]
    [ ! -e "$OUT" ]
}

@test "relative symlink escaping the release is refused" {
    stage_release
    touch "$BUILD_DIR/outside"
    ln -s ../../outside "$RELEASE_DIR/lib/escape"
    run validate_symlinks
    [ "$status" -eq 1 ]
    [[ "$output" == *"Symlink escapes the release: lib/escape"* ]]
}

@test "relative symlink to an excluded path is refused as broken" {
    ln -s ../tests/SomeTest.php lib/escape
    commit_all
    build
    [ "$status" -eq 1 ]
    [[ "$output" == *"Broken symlink in release: lib/escape"* ]]
    [ ! -e "$OUT" ]
}

@test "internal relative symlink is materialized as a regular file" {
    ln -s main.php lib/alias.php
    commit_all
    build
    [ "$status" -eq 0 ]
    unzip -Z "$OUT" lib/alias.php | grep -q '^-'
    unzip -q "$OUT" -d "$BATS_TEST_TMPDIR/extracted"
    [ ! -L "$BATS_TEST_TMPDIR/extracted/lib/alias.php" ]
    [ "$(cat "$BATS_TEST_TMPDIR/extracted/lib/alias.php")" = "fixture lib/main.php" ]
}

# --- validators -----------------------------------------------------------

@test "validate_exclusions: bin directory is forbidden" {
    stage_release
    mkdir -p "$RELEASE_DIR/bin"
    touch "$RELEASE_DIR/bin/scriptlog"
    run validate_exclusions
    [ "$status" -eq 1 ]
    [[ "$output" == *"Forbidden item found in release: bin"* ]]
}

@test "validate_exclusions: stray file in public/themes" {
    stage_release
    touch "$RELEASE_DIR/public/themes/stray"
    run validate_exclusions
    [ "$status" -eq 1 ]
    [[ "$output" == *"only the blog theme"* ]]
}

@test "validate_exclusions: config.php" {
    stage_release
    touch "$RELEASE_DIR/config.php"
    run validate_exclusions
    [ "$status" -eq 1 ]
    [[ "$output" == *"Forbidden item found in release: config.php"* ]]
}

@test "validate_exclusions: root dev files and socrates-blade" {
    stage_release
    for item in AGENTS.md package.json deepshit.sh .env composer.json composer.lock \
                .htaccess README.md; do
        touch "$RELEASE_DIR/$item"
        run validate_exclusions
        [ "$status" -eq 1 ]
        [[ "$output" == *"Forbidden item found in release: $item"* ]]
        rm "$RELEASE_DIR/$item"
    done
    mkdir "$RELEASE_DIR/socrates-blade"
    run validate_exclusions
    [ "$status" -eq 1 ]
    [[ "$output" == *"Forbidden item found in release: socrates-blade"* ]]
}

@test "validate_exclusions: nested environment file is refused" {
    stage_release
    touch "$RELEASE_DIR/lib/.env.production"
    run validate_exclusions
    [ "$status" -eq 1 ]
    [[ "$output" == *"Environment file in release: lib/.env.production"* ]]
}

@test "validate_exclusions: environment file inside vendor is refused" {
    stage_release
    mkdir -p "$RELEASE_DIR/lib/vendor/pkg"
    touch "$RELEASE_DIR/lib/vendor/pkg/.env"
    run validate_exclusions
    [ "$status" -eq 1 ]
    [[ "$output" == *"Environment file in release: lib/vendor/pkg/.env"* ]]
}

@test "validate_exclusions: git metadata inside vendor is refused" {
    stage_release
    mkdir -p "$RELEASE_DIR/lib/vendor/pkg/.git"
    run validate_exclusions
    [ "$status" -eq 1 ]
    [[ "$output" == *"Git metadata in release: lib/vendor/pkg/.git"* ]]
}

@test "manifest with require-dev is refused" {
    load_script
    echo '{"require-dev":{"a/b":"1"},"config":{"vendor-dir":"lib/vendor"}}' > m.json
    run check_composer_manifest m.json
    [ "$status" -eq 1 ]
    [[ "$output" == *"Production manifest contains require-dev entries."* ]]
    [[ "$output" == *"Production manifest validation failed."* ]]
}

@test "manifest with wrong vendor-dir is refused" {
    load_script
    echo '{"require":{}}' > m.json
    run check_composer_manifest m.json
    [ "$status" -eq 1 ]
    [[ "$output" == *'config.vendor-dir must be "lib/vendor".'* ]]
}

@test "missing manifest and invalid JSON are refused" {
    load_script
    run check_composer_manifest missing.json
    [ "$status" -eq 1 ]
    [[ "$output" == *"Production Composer manifest is missing."* ]]
    echo '{bad json' > bad.json
    run check_composer_manifest bad.json
    [ "$status" -eq 1 ]
    [[ "$output" == *"Production manifest validation failed."* ]]
}

@test "valid manifest is accepted" {
    load_script
    echo '{"require":{},"config":{"vendor-dir":"lib/vendor"}}' > m.json
    run check_composer_manifest m.json
    [ "$status" -eq 0 ]
    [ -z "$output" ]
}

@test "manifest_uses_patches detects each patch declaration" {
    load_script
    echo '{"require":{},"config":{"vendor-dir":"lib/vendor"}}' > plain.json
    echo '{"extra":{"patches":{"a/b":{"x":"y"}}}}' > patches.json
    echo '{"extra":{"patches-file":"p.json"}}' > patches-file.json
    echo '{"require":{"cweagans/composer-patches":"^1.0"}}' > plugin.json
    ! manifest_uses_patches plain.json
    manifest_uses_patches patches.json
    manifest_uses_patches patches-file.json
    manifest_uses_patches plugin.json
}

@test "manifest_uses_patches rejects malformed nested sections" {
    load_script
    echo '{"extra":"not-an-object","require":"not-an-object"}' > malformed.json
    ! manifest_uses_patches malformed.json
    echo '[]' > list.json
    ! manifest_uses_patches list.json
}

@test "validate_runtime_lock requires production-only lock metadata" {
    load_script
    RELEASE_DIR="$BATS_TEST_TMPDIR/r"
    mkdir -p "$RELEASE_DIR"
    run validate_runtime_lock
    [ "$status" -eq 1 ]
    [[ "$output" == *"lock file is missing"* ]]
    echo '{"packages":[],"packages-dev":[{"name":"dev/pkg"}]}' > "$RELEASE_DIR/composer-runtime.lock"
    run validate_runtime_lock
    [ "$status" -eq 1 ]
    [[ "$output" == *"development packages"* ]]
    echo '{"packages":[],"packages-dev":[]}' > "$RELEASE_DIR/composer-runtime.lock"
    run validate_runtime_lock
    [ "$status" -eq 0 ]
}

@test "root build with patches requires COMPOSER_ALLOW_SUPERUSER" {
    [ "$EUID" -eq 0 ] || skip "only meaningful as root"
    load_script
    echo '{"config":{"vendor-dir":"lib/vendor"},"extra":{"patches":{"a/b":{"x":"y"}}}}' > m.json
    COMPOSER_ALLOW_SUPERUSER='' run check_composer_manifest m.json
    [ "$status" -eq 1 ]
    [[ "$output" == *"patches will be skipped"* ]]
}

@test "validate_vendor refuses dev installs" {
    load_script
    RELEASE_DIR="$BATS_TEST_TMPDIR/r"
    mkdir -p "$RELEASE_DIR/lib/vendor/composer"
    touch "$RELEASE_DIR/lib/vendor/autoload.php"
    echo '{"packages":[],"dev":true}' > "$RELEASE_DIR/lib/vendor/composer/installed.json"
    run validate_vendor
    [ "$status" -eq 1 ]
    [[ "$output" == *"installed.json is invalid or lists development packages"* ]]
}

@test "validate_vendor refuses dev package names and accepts production metadata" {
    load_script
    RELEASE_DIR="$BATS_TEST_TMPDIR/r"
    mkdir -p "$RELEASE_DIR/lib/vendor/composer"
    touch "$RELEASE_DIR/lib/vendor/autoload.php"
    echo '{"packages":[],"dev":false,"dev-package-names":["a/b"]}' > "$RELEASE_DIR/lib/vendor/composer/installed.json"
    run validate_vendor
    [ "$status" -eq 1 ]
    [[ "$output" == *"lists development packages"* ]]
    echo '{"packages":[],"dev":false,"dev-package-names":[]}' > "$RELEASE_DIR/lib/vendor/composer/installed.json"
    run validate_vendor
    [ "$status" -eq 0 ]
}

@test "validate_vendor requires autoload and installed metadata" {
    load_script
    RELEASE_DIR="$BATS_TEST_TMPDIR/r"
    run validate_vendor
    [ "$status" -eq 1 ]
    [[ "$output" == *"autoload.php is missing"* ]]
    mkdir -p "$RELEASE_DIR/lib/vendor"
    touch "$RELEASE_DIR/lib/vendor/autoload.php"
    run validate_vendor
    [ "$status" -eq 1 ]
    [[ "$output" == *"installed package metadata is missing"* ]]
}

@test "validate_release_contents requires files and non-empty directories" {
    stage_release
    rm "$RELEASE_DIR/robots.txt"
    run validate_release_contents
    [ "$status" -eq 1 ]
    [[ "$output" == *"Release file missing: robots.txt"* ]]
    cp robots.txt "$RELEASE_DIR/robots.txt"
    rm -rf "$RELEASE_DIR/public/files"
    run validate_release_contents
    [ "$status" -eq 1 ]
    [[ "$output" == *"Release directory missing: public/files"* ]]
    mkdir "$RELEASE_DIR/public/files"
    run validate_release_contents
    [ "$status" -eq 1 ]
    [[ "$output" == *"Release directory is empty: public/files"* ]]
}

@test "validate_final_structure refuses build-only inputs" {
    stage_release
    run validate_final_structure
    [ "$status" -eq 1 ]
    [[ "$output" == *"Build-only item must not ship: patches"* ]]
    remove_build_only_files
    run validate_final_structure
    [ "$status" -eq 0 ]
    [ ! -e "$RELEASE_DIR/patches" ]
    [ ! -e "$RELEASE_DIR/composer-runtime.json" ]
    [ ! -e "$RELEASE_DIR/composer-runtime.lock" ]
}

@test "validate_final_structure sets runtime directories to 775 and others to 755" {
    prepared_release
    [ "$(stat -c %a "$RELEASE_DIR/public/log")" = 775 ]
    [ "$(stat -c %a "$RELEASE_DIR/public/files/pictures/large")" = 775 ]
    [ "$(stat -c %a "$RELEASE_DIR/admin/plugins")" = 775 ]
    [ "$(stat -c %a "$RELEASE_DIR/public/themes")" = 775 ]
    [ "$(stat -c %a "$RELEASE_DIR/lib")" = 755 ]
    [ "$(stat -c %a "$RELEASE_DIR/install")" = 755 ]
    [ "$(stat -c %a "$RELEASE_DIR/public/themes/blog")" = 755 ]
}

@test "validate_archive rejects a runtime directory with 755 mode" {
    prepared_release
    chmod 755 "$RELEASE_DIR/public/log"
    create_archive >/dev/null
    run validate_archive
    [ "$status" -eq 1 ]
    [[ "$output" == *"Unsafe ZIP entry mode: public/log/"* ]]
}

@test "validate_archive rejects a non-runtime directory with 775 mode" {
    prepared_release
    chmod 775 "$RELEASE_DIR/lib"
    create_archive >/dev/null
    run validate_archive
    [ "$status" -eq 1 ]
    [[ "$output" == *"Unsafe ZIP entry mode: lib/"* ]]
}

@test "validate_archive rejects a world-writable file" {
    prepared_release
    touch "$RELEASE_DIR/lib/world.php"
    chmod 777 "$RELEASE_DIR/lib/world.php"
    create_archive >/dev/null
    run validate_archive
    [ "$status" -eq 1 ]
    [[ "$output" == *"Unsafe ZIP entry mode: lib/world.php"* ]]
}

@test "validate_archive rejects a forbidden entry" {
    stage_release
    remove_build_only_files
    mkdir -p "$RELEASE_DIR/lib/vendor" "$RELEASE_DIR/docs"
    touch "$RELEASE_DIR/lib/vendor/autoload.php" "$RELEASE_DIR/docs/x"
    create_archive >/dev/null
    run validate_archive
    [ "$status" -eq 1 ]
    [[ "$output" == *"Forbidden archive entry: docs/"* ]]
}

@test "validate_archive rejects an unexpected root entry" {
    prepared_release
    echo stray > "$RELEASE_DIR/stray.txt"
    chmod 644 "$RELEASE_DIR/stray.txt"
    create_archive >/dev/null
    run validate_archive
    [ "$status" -eq 1 ]
    [[ "$output" == *"Unexpected archive entry: stray.txt"* ]]
}

@test "validate_archive rejects group-writable file modes" {
    prepared_release
    touch "$RELEASE_DIR/lib/group.php"
    chmod 664 "$RELEASE_DIR/lib/group.php"
    create_archive >/dev/null
    run validate_archive
    [ "$status" -eq 1 ]
    [[ "$output" == *"Unsafe ZIP entry mode: lib/group.php"* ]]
}

@test "validate_archive requires every production entry" {
    stage_release
    rm "$RELEASE_DIR/openapi.json"
    create_archive >/dev/null
    run validate_archive
    [ "$status" -eq 1 ]
    [[ "$output" == *"Required ZIP entry is missing: openapi.json"* ]]
}

# --- end to end -----------------------------------------------------------

@test "full build succeeds with the expected layout" {
    build
    [ "$status" -eq 0 ]
    entries="$(unzip -Z1 "$OUT")"
    grep -Fxq index.php <<<"$entries"
    grep -Fxq lib/vendor/autoload.php <<<"$entries"
    grep -Fxq public/themes/blog/index.php <<<"$entries"
    grep -Fxq public/cache/.htaccess <<<"$entries"
    run ! grep -Fxq .htaccess <<<"$entries"
    run ! grep -Fxq README.md <<<"$entries"
    run ! grep -Eq '^(\./|release/|tests/|docs/|config\.php$|README\.md$|\.htaccess$)|valdur|valgus|preload|\.env$|AGENTS\.md$|package\.json$|deepshit\.sh$|socrates-blade/|tastybites|restoblog' <<<"$entries"
    run ! grep -Eq '^(bin/|lib/console/|patches/|composer\.json$|composer\.lock$|composer-runtime\.json$|composer-runtime\.lock$)' <<<"$entries"
}

@test "extracted build preserves Git file modes without CLI" {
    build
    [ "$status" -eq 0 ]
    unzip -q "$OUT" -d "$BATS_TEST_TMPDIR/x"
    [ -x "$BATS_TEST_TMPDIR/x/install/index.php" ]
    [ ! -x "$BATS_TEST_TMPDIR/x/index.php" ]
    [ ! -e "$BATS_TEST_TMPDIR/x/bin" ]
}

@test "extracted build preserves 775 runtime directories and 755 other directories" {
    build
    [ "$status" -eq 0 ]
    unzip -q "$OUT" -d "$BATS_TEST_TMPDIR/x"
    [ "$(stat -c %a "$BATS_TEST_TMPDIR/x/public/log")" = 775 ]
    [ "$(stat -c %a "$BATS_TEST_TMPDIR/x/public/files/pictures/large")" = 775 ]
    [ "$(stat -c %a "$BATS_TEST_TMPDIR/x/public/themes")" = 775 ]
    [ "$(stat -c %a "$BATS_TEST_TMPDIR/x/install")" = 755 ]
    [ -z "$(find "$BATS_TEST_TMPDIR/x" -type d -perm 002 -print -quit)" ]
}

@test "--quiet prints one result line" {
    build --quiet
    [ "$status" -eq 0 ]
    [ "${#lines[@]}" -eq 1 ]
    [ "$output" = "[OK] Release built: $OUT" ]
}

@test "caller's COMPOSER, COMPOSER_VENDOR_DIR and ZIPOPT are ignored" {
    COMPOSER=/nonexistent COMPOSER_VENDOR_DIR=vendor ZIPOPT=-j build
    [ "$status" -eq 0 ]
    unzip -Z1 "$OUT" | grep -Fxq lib/vendor/autoload.php
}

@test "stale lock file fails and the previous archive survives" {
    mkdir -p "$(dirname "$OUT")"
    echo previous > "$OUT"
    sed -i 's/"require": {}/"require": {"ext-json": "*"}/' composer-runtime.json
    build
    [ "$status" -eq 1 ]
    [[ "$output" == *"out of sync"* ]]
    [ "$(cat "$OUT")" = previous ]
    [ -z "$(find "$TMPDIR" -maxdepth 1 -name 'scriptlog-release.*')" ]
}

@test "temporary files are removed after success and failure" {
    build
    [ "$status" -eq 0 ]
    [ -z "$(find "$TMPDIR" -maxdepth 1 -name 'scriptlog-release.*')" ]
    [ -z "$(find "$(dirname "$OUT")" -name '.scriptlog-release.*')" ]
    ln -s /etc/hostname lib/bad
    git add lib/bad
    build
    [ "$status" -eq 1 ]
    [ -z "$(find "$TMPDIR" -maxdepth 1 -name 'scriptlog-release.*')" ]
}
