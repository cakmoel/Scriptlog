#!/usr/bin/env bats
#
# BATS suite for bin/memory-check.sh, the beginner-friendly wrapper around
# bin/memory-profile.php.
#
# Run:   bats tests/bats/memory-check.bats
#
# The script has no guardable main, so every test drives it black-box. A
# sandbox copy of the script runs against a sandbox root (fake config.php and
# memory-profile.php) with a `php` double first on PATH that records its argv.
# Nothing bootstraps the real application and nothing touches the real host.

setup() {
    REPO_ROOT="$(cd "$BATS_TEST_DIRNAME/../.." && pwd)"

    SANDBOX="$BATS_TEST_TMPDIR/app"
    SANDBOX_BIN="$SANDBOX/bin"
    mkdir -p "$SANDBOX_BIN"

    cp "$REPO_ROOT/bin/memory-check.sh" "$SANDBOX_BIN/memory-check.sh"
    chmod +x "$SANDBOX_BIN/memory-check.sh"
    : > "$SANDBOX_BIN/memory-profile.php"
    printf '<?php return array();\n' > "$SANDBOX/config.php"

    SCRIPT="$SANDBOX_BIN/memory-check.sh"
    PROFILE="$SANDBOX_BIN/memory-profile.php"
    OUT="$SANDBOX/build/memory"

    STUB_DIR="$BATS_TEST_TMPDIR/stub"
    mkdir -p "$STUB_DIR"
    PHP_STUB_LOG="$BATS_TEST_TMPDIR/php.log"
    export PHP_STUB_LOG

    cat > "$STUB_DIR/php" <<'STUB'
#!/usr/bin/env bash
printf '%s\n' "$*" >> "$PHP_STUB_LOG"
if [ "${1:-}" = "-r" ]; then
    printf '8.5.13-stub\n'
    exit 0
fi
exit "${PHP_STUB_EXIT:-0}"
STUB
    chmod +x "$STUB_DIR/php"
    export PATH="$STUB_DIR:$PATH"
}

# Last argument line recorded by the php double (the profiler invocation).
last_php_args() {
    tail -n 1 "$PHP_STUB_LOG"
}

@test "--help exits 0, documents every mode, and runs no PHP" {
    run "$SCRIPT" --help
    [ "$status" -eq 0 ]
    [[ "$output" == *"--quick"* ]]
    [[ "$output" == *"--standard"* ]]
    [[ "$output" == *"--deep"* ]]
    [[ "$output" == *"--spx-full"* ]]
    [[ "$output" == *"--web"* ]]
    [ ! -e "$PHP_STUB_LOG" ]
}

@test "the script is committed executable and passes bash syntax check" {
    [ -x "$REPO_ROOT/bin/memory-check.sh" ]
    run bash -n "$REPO_ROOT/bin/memory-check.sh"
    [ "$status" -eq 0 ]
}

@test "default mode composes the quick route set" {
    run "$SCRIPT"
    [ "$status" -eq 0 ]
    [ "$(last_php_args)" = "$PROFILE --out=$OUT --route=/ --route=/?p=1 --route=/?p=99999" ]
}

@test "--quick is the same as the default" {
    run "$SCRIPT" --quick
    [ "$status" -eq 0 ]
    [ "$(last_php_args)" = "$PROFILE --out=$OUT --route=/ --route=/?p=1 --route=/?p=99999" ]
}

@test "--standard passes --all-routes" {
    run "$SCRIPT" --standard
    [ "$status" -eq 0 ]
    [ "$(last_php_args)" = "$PROFILE --out=$OUT --all-routes" ]
}

@test "--deep passes --all-routes --trace" {
    run "$SCRIPT" --deep
    [ "$status" -eq 0 ]
    [ "$(last_php_args)" = "$PROFILE --out=$OUT --all-routes --trace" ]
}

@test "--spx appends the SPX flag to the selected mode" {
    run "$SCRIPT" --standard --spx
    [ "$status" -eq 0 ]
    [ "$(last_php_args)" = "$PROFILE --out=$OUT --all-routes --spx" ]
}

@test "--spx-full appends the full-report flag" {
    run "$SCRIPT" --spx-full
    [ "$status" -eq 0 ]
    [ "$(last_php_args)" = "$PROFILE --out=$OUT --route=/ --route=/?p=1 --route=/?p=99999 --spx-full" ]
}

@test "--web alone reuses the quick routes over HTTP" {
    run "$SCRIPT" --web
    [ "$status" -eq 0 ]
    [ "$(last_php_args)" = "$PROFILE --out=$OUT --route=/ --route=/?p=1 --route=/?p=99999 --web" ]
}

@test "--web --standard profiles every route over HTTP" {
    run "$SCRIPT" --web --standard
    [ "$status" -eq 0 ]
    [ "$(last_php_args)" = "$PROFILE --out=$OUT --all-routes --web" ]
}

@test "--web with an explicit route does not add --all-routes" {
    run "$SCRIPT" --web --route=/blog
    [ "$status" -eq 0 ]
    [ "$(last_php_args)" = "$PROFILE --out=$OUT --route=/blog --web" ]
}

@test "passthrough options replace the default route set" {
    run "$SCRIPT" --route=/ --route=/blog --json
    [ "$status" -eq 0 ]
    [ "$(last_php_args)" = "$PROFILE --out=$OUT --route=/ --route=/blog --json" ]
}

@test "web options are forwarded and default to all routes" {
    run "$SCRIPT" --web --web-url=http://example.test --spx-key=secret --spx-data-dir=/tmp/spx-test
    [ "$status" -eq 0 ]
    [ "$(last_php_args)" = "$PROFILE --out=$OUT --web-url=http://example.test --spx-key=secret --spx-data-dir=/tmp/spx-test --web --all-routes" ]
}

@test "the profiler exit code is propagated" {
    export PHP_STUB_EXIT=2
    run "$SCRIPT"
    [ "$status" -eq 2 ]
    [[ "$output" == *"Completed with errors (exit code 2)"* ]]
}

@test "web mode reports the web artifacts" {
    run "$SCRIPT" --web
    [ "$status" -eq 0 ]
    [[ "$output" == *"web-spx-latest.md"* ]]
    [[ "$output" == *"web-spx-latest.json"* ]]
    [[ "$output" != *"memory-latest.md"* ]]
}

@test "non-web mode reports the memory artifacts" {
    run "$SCRIPT"
    [ "$status" -eq 0 ]
    [[ "$output" == *"memory-latest.md"* ]]
    [[ "$output" == *"memory-latest.json"* ]]
}

@test "runs from any working directory" {
    cd "$BATS_TEST_TMPDIR"
    run "$SCRIPT"
    [ "$status" -eq 0 ]
    [ "$(last_php_args)" = "$PROFILE --out=$OUT --route=/ --route=/?p=1 --route=/?p=99999" ]
}

@test "a missing PHP binary exits 1 with an install hint" {
    export PHP_BIN=/nonexistent/php
    run "$SCRIPT"
    [ "$status" -eq 1 ]
    [[ "$output" == *"PHP not found"* ]]
    [[ "$output" == *"PHP_BIN="* ]]
}

@test "a missing memory-profile.php exits 1" {
    rm -f "$PROFILE"
    run "$SCRIPT"
    [ "$status" -eq 1 ]
    [[ "$output" == *"missing $PROFILE"* ]]
}

@test "a missing config.php exits 1" {
    rm -f "$SANDBOX/config.php"
    run "$SCRIPT"
    [ "$status" -eq 1 ]
    [[ "$output" == *"config.php is missing"* ]]
}
