#!/usr/bin/env bash
#
# Scriptlog Production ZIP Release Builder
#
# Creates a production ZIP archive from Git-tracked files.
#
#   - Explicit production allowlist; only the default "blog" theme.
#   - bin/ restricted to .htaccess and scriptlog.
#   - lib/vendor/ built from composer-runtime.json/.lock (no dev packages).
#   - File modes taken from the Git index (644/755); directories 755.
#   - Relative symlinks that stay inside the release are preserved;
#     any other symlink fails the build.
#   - config.php and .env files never ship.
#   - The ZIP is validated, then atomically moved into place.
#   - No wrapper directory inside the ZIP.
#
# Requirements: Linux with Bash 4.4+, GNU coreutils and findutils, Git,
# PHP 8.0+, Composer 2, zip, unzip.
#
# Usage: build-release.sh [-o PATH] [-q] [--require-clean]
# Run from anywhere inside the Scriptlog Git repository.
#
# File contents come from the WORKING TREE. Use --require-clean to refuse to
# build when tracked files have uncommitted changes.
#
# The script can be sourced (for tests) without running anything.

# ------------------------------------------------------------
# Configuration
# ------------------------------------------------------------

SCRIPT_NAME="${BASH_SOURCE[0]##*/}"
DEFAULT_OUTPUT="dist/scriptlog-release.zip"

OUTPUT_PATH="$DEFAULT_OUTPUT"
OUTPUT_EXPLICIT=false
QUIET=false
REQUIRE_CLEAN=false

ORIG_PWD=""
REPO_ROOT=""
BUILD_DIR=""
RELEASE_DIR=""
TEMP_ZIP=""
STAGING_ZIP=""
INCLUDED_COUNT=0

# Root-level files that ship. All of them are mandatory.
ROOT_FILES=(
    "index.php" ".htaccess" "robots.txt" "rss.php" "atom.php" "sitemap.php"
    "readme.html" "LICENSE.md" "README.md" "CHANGELOG.md" "composer.json"
    "composer.lock" "composer-runtime.json" "composer-runtime.lock"
    "config.sample.php" "env.sample.md" "comments-post.php"
    "fetch-comments.php" "terms-of-use.html" "openapi.json"
)

# Mandatory files below the root.
NESTED_REQUIRED_FILES=(
    "install/index.php" "admin/index.php" "admin/plugins/index.php"
    "api/index.php" "bin/.htaccess" "bin/scriptlog"
    "patches/intervention-image-php84.patch" "public/index.php"
    "public/cache/.htaccess" "public/cache/index.php"
    "public/cache/rate_limit/.htaccess" "public/log/.htaccess"
    "public/log/index.php" "public/log/unlock_attempts/.htaccess"
)

# Mandatory directories; each must contain at least one tracked file.
REQUIRED_DIRS=(
    "admin" "admin/plugins/hello-world" "api" "install" "lib" "patches"
    "public/cache" "public/log" "public/files" "public/themes/blog"
)

# Paths that must never appear in the release.
FORBIDDEN_PATHS=(
    ".git" ".github" ".agents" ".githooks" ".opencode" "QA" "assets"
    "benchmark" "codecity" "docs" "e2e" "plan" "prompts" "profiling" "report"
    "screenshots" "specs" "socrates-blade" "tests" "tmp" "ui-enhancement"
    "valdur-valgus" "vendor-bin" "vendor" "config.php" ".env"
    "AGENTS.md" "CODE_OF_CONDUCT.md" "CONTRIBUTING.md" "SECURITY.md"
    "cookies.txt" "htaccess.sample.md" "privacy-policy.html" ".gitignore"
    ".gitleaks.toml" ".php-cs-fixer.dist.php" "eslint.config.mjs"
    "generate-utility-list.php" "metrics-config.json" "normalize-response.sh"
    "package.json" "package-lock.json" "skills-lock.json" "opencode.json"
    "xdebug-check.php" "xdebug-mode.sh" "deepshit.sh" "load-test.sh"
    "siege-tui.sh" "slt.sh" "soak-test.sh" "spike-test.sh" "stress-test.sh"
    "k6-test.js"
    "bin/coverage-budget.php" "bin/coverage-merge.php"
    "bin/generate-composer-runtime.php" "bin/memory-check.sh"
    "bin/memory-profile.php" "bin/php-security-check.php" "bin/phpmetrics"
    "bin/preload.php" "public/themes/tastybites" "public/themes/restoblog"
    "public/themes/valdur" "public/themes/valgus"
)

# ------------------------------------------------------------
# Logging
# ------------------------------------------------------------

log()     { [[ "$QUIET" == true ]] || printf '[INFO] %s\n' "$*"; }
success() { [[ "$QUIET" == true ]] || printf '[OK] %s\n' "$*"; }
warn()    { printf '[WARNING] %s\n' "$*" >&2; }
die()     { printf '[ERROR] %s\n' "$*" >&2; exit 1; }

# ------------------------------------------------------------
# Traps
# ------------------------------------------------------------

cleanup() {
    local status=$?
    trap - ERR

    if [[ -n "$STAGING_ZIP" && -e "$STAGING_ZIP" ]]; then
        rm -f -- "$STAGING_ZIP"
    fi
    if [[ -n "$BUILD_DIR" && -d "$BUILD_DIR" ]]; then
        rm -rf -- "$BUILD_DIR"
    fi

    if (( status != 0 )); then
        printf '\n[ERROR] Release build failed (exit code: %s).\n' "$status" >&2
        printf '[INFO] Existing release archives have not been replaced.\n' >&2
    fi
}

on_error() {
    local status="$1" line="$2" command="$3"
    printf '\n[ERROR] Unexpected failure at line %s.\n' "$line" >&2
    printf '[ERROR] Command: %s\n' "$command" >&2
    exit "$status"
}

# ------------------------------------------------------------
# Arguments
# ------------------------------------------------------------

usage() {
    cat <<EOF
$SCRIPT_NAME - build a production-ready Scriptlog ZIP release.

Usage:
    $SCRIPT_NAME [OPTIONS]

Options:
    -o, --output PATH    Output .zip path. A relative PATH is resolved against
                         the current directory.
                         Default: <repository>/$DEFAULT_OUTPUT
    -q, --quiet          Print only warnings, errors and the result line.
        --require-clean  Fail if tracked files have uncommitted changes.
    -h, --help           Show this help.

Environment:
    COMPOSER_ALLOW_SUPERUSER=1   Required when building as root and the
                                 runtime manifest declares Composer patches.
EOF
}

parse_args() {
    while (($# > 0)); do
        case "$1" in
            -o|--output)
                (($# >= 2)) || die "Missing argument for $1."
                OUTPUT_PATH="$2"
                OUTPUT_EXPLICIT=true
                shift 2
                ;;
            --output=*)
                OUTPUT_PATH="${1#*=}"
                OUTPUT_EXPLICIT=true
                shift
                ;;
            -q|--quiet)      QUIET=true; shift ;;
            --require-clean) REQUIRE_CLEAN=true; shift ;;
            -h|--help)       usage; exit 0 ;;
            *)               die "Unknown option: $1. Use --help for usage." ;;
        esac
    done

    [[ -n "$OUTPUT_PATH" ]] || die "Output path cannot be empty."
}

# ------------------------------------------------------------
# Environment and repository
# ------------------------------------------------------------

# Remove caller settings that would silently change the build.
sanitize_environment() {
    unset ZIP ZIPOPT UNZIP UNZIPOPT ZIPINFO ZIPINFOOPT
    unset COMPOSER COMPOSER_VENDOR_DIR COMPOSER_BIN_DIR
    umask 022
}

check_dependencies() {
    local dependency composer_version

    if (( BASH_VERSINFO[0] < 4 ||
          (BASH_VERSINFO[0] == 4 && BASH_VERSINFO[1] < 4) )); then
        die "Bash 4.4 or newer is required."
    fi

    for dependency in git php composer zip unzip cp find realpath mktemp awk; do
        command -v "$dependency" >/dev/null 2>&1 ||
            die "Required command not found: $dependency"
    done

    # "cp --parents" and "realpath -m" are GNU extensions.
    [[ "$(cp --version 2>/dev/null)" == *"GNU coreutils"* ]] ||
        die "GNU coreutils is required (cp --parents, realpath -m)."

    php -r 'exit(PHP_VERSION_ID >= 80000 ? 0 : 1);' ||
        die "PHP 8.0 or newer is required."

    composer_version="$(composer --version --no-ansi 2>/dev/null)" ||
        die "Unable to execute Composer."

    log "PHP: $(php -r 'echo PHP_VERSION;')"
    log "Composer: $composer_version"
    success "All required dependencies are available."
}

find_repository() {
    local root

    root="$(git rev-parse --show-toplevel 2>/dev/null)" ||
        die "Run this script inside a Git repository."
    [[ -n "$root" && -d "$root" ]] ||
        die "Unable to determine repository root."

    cd "$root" || die "Unable to enter repository root."
    REPO_ROOT="$(pwd -P)"
    log "Repository: $REPO_ROOT"
}

# Turn OUTPUT_PATH into a safe absolute path, before the slow build starts.
resolve_output_path() {
    local base="$REPO_ROOT" path="$OUTPUT_PATH" relative

    [[ "$OUTPUT_EXPLICIT" == true ]] && base="$ORIG_PWD"
    [[ "$path" == /* ]] || path="$base/$path"

    [[ "${path,,}" == *.zip ]] || die "Output path must end in .zip: $OUTPUT_PATH"
    [[ ! -d "$path" ]] || die "Output path is a directory: $OUTPUT_PATH"

    # Resolve the parent only: an existing symlink at PATH is replaced, not followed.
    path="$(realpath -m -- "$(dirname -- "$path")")/$(basename -- "$path")" ||
        die "Unable to resolve output path."

    if [[ "$path" == "$REPO_ROOT"/* ]]; then
        relative="${path#"$REPO_ROOT"/}"
        if git ls-files --error-unmatch -- ":(literal)$relative" >/dev/null 2>&1; then
            die "Output would overwrite a tracked file: $relative"
        fi
    fi

    OUTPUT_PATH="$path"
}

check_source_manifests() {
    local item

    for item in "${ROOT_FILES[@]}" "${NESTED_REQUIRED_FILES[@]}"; do
        [[ -f "$REPO_ROOT/$item" ]] ||
            die "Required source file is missing: $item"
    done

    for item in "${REQUIRED_DIRS[@]}"; do
        [[ -d "$REPO_ROOT/$item" ]] ||
            die "Required source directory is missing: $item"
    done

    for item in "${ROOT_FILES[@]}" "${NESTED_REQUIRED_FILES[@]}" \
                "${REQUIRED_DIRS[@]}"; do
        git ls-files --error-unmatch -- ":(literal)$item" >/dev/null 2>&1 ||
            die "Required item is not tracked by Git: $item"
    done

    success "Required source files and manifests verified."
}

check_working_tree() {
    local changes

    changes="$(git status --porcelain --untracked-files=no)" ||
        die "Unable to read Git status."

    if [[ -n "$changes" ]]; then
        [[ "$REQUIRE_CLEAN" == false ]] ||
            die "Tracked files have uncommitted changes (--require-clean)."
        warn "Uncommitted changes to tracked files WILL be included."
    fi
}

# ------------------------------------------------------------
# Inclusion rules
# ------------------------------------------------------------

include_path() {
    local path="$1" root_file

    for root_file in "${ROOT_FILES[@]}"; do
        [[ "$path" == "$root_file" ]] && return 0
    done

    case "$path" in
        lib/vendor|lib/vendor/*)                return 1 ;;  # built by Composer
        admin/*|api/*|install/*|lib/*)          return 0 ;;
        patches/intervention-image-php84.patch) return 0 ;;
        bin/.htaccess|bin/scriptlog)            return 0 ;;
        public/index.php)                       return 0 ;;
        public/cache/*|public/log/*|public/files/*) return 0 ;;
        public/themes/blog/*)                   return 0 ;;
        *)                                      return 1 ;;
    esac
}

# True for real environment files; templates are allowed.
is_env_file() {
    case "${1##*/}" in
        .env.example|.env.sample|.env.dist) return 1 ;;
        .env|.env.*)                        return 0 ;;
        *)                                  return 1 ;;
    esac
}

# ------------------------------------------------------------
# Staging
# ------------------------------------------------------------

prepare_build_directory() {
    BUILD_DIR="$(mktemp -d "${TMPDIR:-/tmp}/scriptlog-release.XXXXXXXX")" ||
        die "Unable to create temporary build directory."
    BUILD_DIR="$(realpath -- "$BUILD_DIR")"
    RELEASE_DIR="$BUILD_DIR/release"
    TEMP_ZIP="$BUILD_DIR/scriptlog-release.zip"
    mkdir -p -- "$RELEASE_DIR"
    success "Clean release directory created."
}

copy_production_files() {
    local index="$BUILD_DIR/index.list"
    local entry meta path mode stage parent skipped=0
    local -a regular=() executable=()
    local -A checked_parents=()

    log "Reading tracked repository files..."

    # A file, not process substitution, so a Git failure is detected.
    git ls-files -s -z >"$index" || die "git ls-files failed."

    INCLUDED_COUNT=0

    while IFS= read -r -d '' entry; do
        meta="${entry%%$'\t'*}"
        path="${entry#*$'\t'}"
        mode="${meta%% *}"
        stage="${meta##* }"

        if ! include_path "$path"; then
            skipped=$((skipped + 1))
            continue
        fi

        [[ "$stage" == 0 ]] || die "Unmerged file in index: $path"
        ! is_env_file "$path" || die "Tracked environment file must not ship: $path"

        # A directory symlinked elsewhere would smuggle in outside files.
        if [[ "$path" == */* ]]; then
            parent="${path%/*}"
            if [[ -z "${checked_parents[$parent]+x}" ]]; then
                [[ "$(realpath -m -- "$REPO_ROOT/$parent")" == "$REPO_ROOT/$parent" ]] ||
                    die "Parent directory is a symlink: $parent"
                checked_parents[$parent]=1
            fi
        fi

        case "$mode" in
            100644|100755)
                [[ -f "$path" && ! -L "$path" ]] ||
                    die "Tracked production file is missing or changed type: $path"
                if [[ "$mode" == 100755 ]]; then
                    executable+=("$path")
                else
                    regular+=("$path")
                fi
                ;;
            120000)
                [[ -L "$path" ]] ||
                    die "Tracked symlink is missing or changed type: $path"
                ;;
            160000)
                die "Submodules are not supported in the release: $path"
                ;;
            *)
                die "Unsupported Git mode $mode: $path"
                ;;
        esac

        cp -a --parents -- "$path" "$RELEASE_DIR" ||
            die "Unable to copy production file: $path"

        INCLUDED_COUNT=$((INCLUDED_COUNT + 1))
    done <"$index"

    (( INCLUDED_COUNT > 0 )) || die "No production files were selected."

    (
        cd "$RELEASE_DIR" || exit 1
        if ((${#regular[@]})); then
            printf '%s\0' "${regular[@]}" | xargs -0 chmod 644 --
        fi
        if ((${#executable[@]})); then
            printf '%s\0' "${executable[@]}" | xargs -0 chmod 755 --
        fi
    ) || die "Unable to set file permissions."

    log "Included tracked files: $INCLUDED_COUNT"
    log "Excluded tracked files: $skipped"
    success "Production files copied."
}

# ------------------------------------------------------------
# Release validation
# ------------------------------------------------------------

validate_release_contents() {
    local item

    for item in "${ROOT_FILES[@]}" "${NESTED_REQUIRED_FILES[@]}"; do
        [[ -f "$RELEASE_DIR/$item" ]] || die "Release file missing: $item"
    done

    for item in "${REQUIRED_DIRS[@]}"; do
        [[ -d "$RELEASE_DIR/$item" ]] || die "Release directory missing: $item"
        [[ -n "$(find "$RELEASE_DIR/$item" -type f -print -quit)" ]] ||
            die "Release directory is empty: $item"
    done

    success "Required release contents verified."
}

validate_exclusions() {
    local item found

    for item in "${FORBIDDEN_PATHS[@]}"; do
        if [[ -e "$RELEASE_DIR/$item" || -L "$RELEASE_DIR/$item" ]]; then
            die "Forbidden item found in release: $item"
        fi
    done

    # bin/ holds exactly .htaccess and scriptlog, both regular files.
    found="$(find "$RELEASE_DIR/bin" -mindepth 1 -printf '%y %P\n' | LC_ALL=C sort)" ||
        die "Unable to inspect bin/."
    [[ "$found" == $'f .htaccess\nf scriptlog' ]] ||
        die "bin/ must contain exactly .htaccess and scriptlog."

    # public/themes/ holds the blog directory and nothing else.
    found="$(find "$RELEASE_DIR/public/themes" -mindepth 1 -maxdepth 1 -printf '%y %P\n')" ||
        die "Unable to inspect public/themes/."
    [[ "$found" == "d blog" ]] ||
        die "public/themes/ must contain only the blog theme."

    # Nested secrets and repositories, including inside vendor packages.
    found="$(find "$RELEASE_DIR" -name .git -print -quit)"
    [[ -z "$found" ]] || die "Git metadata in release: ${found#"$RELEASE_DIR"/}"

    while IFS= read -r -d '' item; do
        ! is_env_file "$item" ||
            die "Environment file in release: ${item#"$RELEASE_DIR"/}"
    done < <(find "$RELEASE_DIR" -path "$RELEASE_DIR/lib/vendor" -prune -o \
                 -name '.env*' -print0)

    success "Production exclusion rules verified."
}

validate_symlinks() {
    local link target resolved

    while IFS= read -r -d '' link; do
        target="$(readlink -- "$link")"
        [[ "$target" != /* ]] ||
            die "Absolute symlink in release: ${link#"$RELEASE_DIR"/}"
        resolved="$(realpath -e -- "$link" 2>/dev/null)" ||
            die "Broken symlink in release: ${link#"$RELEASE_DIR"/}"
        [[ "$resolved" == "$RELEASE_DIR"/* ]] ||
            die "Symlink escapes the release: ${link#"$RELEASE_DIR"/}"
    done < <(find "$RELEASE_DIR" -type l -print0)

    success "Symlinks verified."
}

# ------------------------------------------------------------
# Composer
# ------------------------------------------------------------

# True if the manifest declares patches or requires the patch plugin.
manifest_uses_patches() {
    # shellcheck disable=SC2016  # PHP code, not shell
    php -r '
        $d = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
        exit(!empty($d["extra"]["patches"]) || !empty($d["extra"]["patches-file"])
            || isset($d["require"]["cweagans/composer-patches"]) ? 0 : 1);
    ' "$1"
}

check_composer_manifest() {
    local manifest="$1" status=0

    [[ -f "$manifest" ]] || die "Production Composer manifest is missing."

    # shellcheck disable=SC2016  # PHP code, not shell
    php -r '
        $d = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
        if (!empty($d["require-dev"])) {
            fwrite(STDERR, "Production manifest contains require-dev entries.\n");
            exit(1);
        }
        if (($d["config"]["vendor-dir"] ?? "") !== "lib/vendor") {
            fwrite(STDERR, "config.vendor-dir must be \"lib/vendor\".\n");
            exit(1);
        }
    ' "$manifest" || die "Production manifest validation failed."

    # Without this, Composer (root, non-interactive) disables plugins and the
    # install succeeds with the patch NOT applied.
    manifest_uses_patches "$manifest" || status=$?
    if (( status == 0 && EUID == 0 )) && [[ "${COMPOSER_ALLOW_SUPERUSER:-}" != 1 ]]; then
        die "Running as root: set COMPOSER_ALLOW_SUPERUSER=1 or patches will be skipped. A non-root build is safer."
    fi
}

build_production_vendor() {
    local -a composer_args=(
        install
        --no-dev
        --prefer-dist
        --no-interaction
        --no-progress
        --optimize-autoloader
    )

    log "Installing production Composer dependencies..."

    [[ -f "$RELEASE_DIR/composer-runtime.lock" ]] ||
        die "Production Composer lock file is missing."
    [[ -f "$RELEASE_DIR/patches/intervention-image-php84.patch" ]] ||
        die "Composer patch is missing."
    check_composer_manifest "$RELEASE_DIR/composer-runtime.json"

    [[ "$QUIET" == true ]] && composer_args+=(--quiet)

    (
        cd "$RELEASE_DIR" || exit 1
        export COMPOSER="composer-runtime.json"
        # composer-patches 1.x only warns on a failed patch unless this is set.
        export COMPOSER_EXIT_ON_PATCH_FAILURE=1

        # Fails on an invalid manifest or an out-of-date lock file.
        composer validate --no-check-all --no-check-publish \
            --no-interaction --quiet ||
            { printf '[ERROR] composer-runtime.json/.lock are invalid or out of sync.\n' >&2; exit 1; }

        composer "${composer_args[@]}"
    ) || die "Production Composer installation failed."

    success "Production Composer dependencies installed."
}

validate_vendor() {
    [[ -f "$RELEASE_DIR/lib/vendor/autoload.php" ]] ||
        die "lib/vendor/autoload.php is missing."
    [[ -f "$RELEASE_DIR/lib/vendor/composer/installed.json" ]] ||
        die "Composer installed package metadata is missing."

    # shellcheck disable=SC2016  # PHP code, not shell
    php -r '
        $d = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($d) || ($d["dev"] ?? null) !== false
            || !empty($d["dev-package-names"])) {
            exit(1);
        }
    ' "$RELEASE_DIR/lib/vendor/composer/installed.json" ||
        die "installed.json is invalid or lists development packages."

    success "Bundled vendor directory verified."
}

validate_final_structure() {
    log "Checking final release structure..."

    # Composer can run scripts and plugins, so check everything again.
    validate_release_contents
    validate_exclusions
    validate_symlinks

    [[ -x "$RELEASE_DIR/bin/scriptlog" ]] ||
        die "bin/scriptlog is not executable (commit it with mode 755)."

    find "$RELEASE_DIR" -type d -exec chmod 755 {} + ||
        die "Unable to set directory permissions."

    success "Final release structure verified."
}

# ------------------------------------------------------------
# Archive
# ------------------------------------------------------------

create_archive() {
    log "Creating production ZIP archive..."

    [[ -d "$RELEASE_DIR" ]] || die "Release directory does not exist."

    # -y stores symlinks as symlinks instead of copying their targets.
    ( cd "$RELEASE_DIR" && zip -X -y -q -r "$TEMP_ZIP" . ) ||
        die "ZIP archive creation failed."

    [[ -s "$TEMP_ZIP" ]] || die "ZIP archive is missing or empty."
    success "ZIP archive created."
}

# Entry names in the ZIP have no "./" prefix; directories end in "/".
validate_archive() {
    local entries item bad

    log "Testing generated ZIP archive..."

    unzip -tqq "$TEMP_ZIP" >/dev/null || die "ZIP integrity verification failed."
    entries="$(unzip -Z1 "$TEMP_ZIP")" || die "Unable to read ZIP directory."

    for item in "${ROOT_FILES[@]}" "${NESTED_REQUIRED_FILES[@]}" \
                "lib/vendor/autoload.php" "public/themes/blog/"; do
        grep -Fxq -- "$item" <<<"$entries" ||
            die "Required ZIP entry is missing: $item"
    done

    bad="$(
        FORBIDDEN="$(printf '%s\n' "${FORBIDDEN_PATHS[@]}")" awk '
            BEGIN { n = split(ENVIRON["FORBIDDEN"], f, "\n") }
            /^\// || /(^|\/)\.\.(\/|$)/ { print; exit }
            { for (i = 1; i <= n; i++)
                  if ($0 == f[i] || index($0, f[i] "/") == 1) { print; exit } }
        ' <<<"$entries"
    )" || die "Unable to scan ZIP entries."

    [[ -z "$bad" ]] || die "Forbidden archive entry: $bad"

    success "ZIP integrity and contents verified."
}

publish_archive() {
    local directory
    directory="$(dirname -- "$OUTPUT_PATH")"

    mkdir -p -- "$directory" || die "Unable to create output directory."

    # Copy next to the destination first: a rename within one directory is
    # atomic, a move from /tmp to another filesystem is not.
    STAGING_ZIP="$(mktemp "$directory/.scriptlog-release.XXXXXXXX")" ||
        die "Unable to write to output directory."
    cp -- "$TEMP_ZIP" "$STAGING_ZIP" || die "Unable to copy release archive."
    chmod 644 -- "$STAGING_ZIP" || die "Unable to set archive permissions."
    mv -f -T -- "$STAGING_ZIP" "$OUTPUT_PATH" ||
        die "Unable to publish release archive."
    STAGING_ZIP=""

    success "Production release published."
}

print_report() {
    if [[ "$QUIET" == true ]]; then
        printf '[OK] Release built: %s\n' "$OUTPUT_PATH"
        return 0
    fi

    printf '\n============================================\n'
    printf ' SCRIPTLOG PRODUCTION RELEASE\n'
    printf '============================================\n\n'
    printf 'Repository:       %s\n' "$REPO_ROOT"
    printf 'Commit:           %s\n' "$(git -C "$REPO_ROOT" rev-parse --short HEAD 2>/dev/null || echo none)"
    printf 'Output:           %s\n' "$OUTPUT_PATH"
    printf 'Archive size:     %s\n' "$(du -h -- "$OUTPUT_PATH" | awk '{print $1}')"
    printf 'Tracked included: %s\n' "$INCLUDED_COUNT"

    printf '\nNext steps:\n'
    printf '  1. Upload the ZIP to your hosting account.\n'
    printf '  2. Extract its contents into the document root.\n'
    printf '  3. Configure writable directory permissions.\n'
    printf '  4. Open https://your-domain.com/install/\n'
    printf '  5. Complete installation and remove install/.\n\n'
    success "Scriptlog production release build completed."
}

# ------------------------------------------------------------
# Main
# ------------------------------------------------------------

main() {
    ORIG_PWD="$(pwd -P)"
    parse_args "$@"
    sanitize_environment

    check_dependencies
    find_repository
    resolve_output_path
    check_source_manifests
    check_working_tree
    prepare_build_directory
    copy_production_files
    validate_release_contents
    validate_exclusions
    validate_symlinks
    build_production_vendor
    validate_vendor
    validate_final_structure
    create_archive
    validate_archive
    publish_archive
    print_report
}

if [[ "${BASH_SOURCE[0]}" == "$0" ]]; then
    set -Eeuo pipefail
    IFS=$'\n\t'
    trap cleanup EXIT
    trap 'on_error "$?" "$LINENO" "$BASH_COMMAND"' ERR
    trap 'exit 130' INT
    trap 'exit 143' TERM
    main "$@"
fi
