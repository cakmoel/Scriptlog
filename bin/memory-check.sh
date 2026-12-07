#!/usr/bin/env bash
set -euo pipefail

# Scriptlog / Blogware memory measurement (beginner -> advanced).
# Runs bin/memory-profile.php with safe defaults and prints the report location.
#
# Usage:
#   ./bin/memory-check.sh            # beginner: quick measurement (3 routes)
#   ./bin/memory-check.sh --quick    # same as default
#   ./bin/memory-check.sh --standard # all front-end routes
#   ./bin/memory-check.sh --deep     # all routes + Xdebug trace (slow, advanced)
#   ./bin/memory-check.sh --spx      # add an SPX flat profile per route
#   ./bin/memory-check.sh --spx-full # store full SPX reports for the SPX web UI
#   ./bin/memory-check.sh --web      # profile real HTTP requests with SPX
#   ./bin/memory-check.sh --help     # this help
#   ./bin/memory-check.sh [any bin/memory-profile.php options...]

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

PHP_BIN="${PHP_BIN:-php}"
PROFILE_PHP="$ROOT_DIR/bin/memory-profile.php"
OUT_DIR="$ROOT_DIR/build/memory"
MODE="quick"
PASSTHRU=()
SPX_FLAGS=()
WEB=0

usage() {
  cat <<'USAGE'
Scriptlog memory measurement
============================

Easy modes (pick one):
  ./bin/memory-check.sh            Quick check (default): home, single post, 404
  ./bin/memory-check.sh --quick    Same as default
  ./bin/memory-check.sh --standard All documented front-end routes
  ./bin/memory-check.sh --deep     All routes + Xdebug trace (advanced, slower)

SPX modifiers (combine with any mode):
  --spx        Capture an SPX flat profile per route (needs the SPX extension)
  --spx-full   Store full SPX reports openable in the SPX web UI
               Example: ./bin/memory-check.sh --standard --spx

Web mode (real HTTP requests, no manual curl):
  --web        Send SPX-profiled requests to the running site and collect
               the reports from the FPM data directory
               Example: ./bin/memory-check.sh --web
  --web-url=URL       Base URL (default: app.url from config.php)
  --spx-key=KEY       SPX key cookie (default: $SPX_KEY or "dev")
  --spx-data-dir=DIR  SPX data directory written by FPM (default: /tmp/spx)

Advanced:
  Any other arguments are passed directly to bin/memory-profile.php.
  Examples:
    ./bin/memory-check.sh --route=/ --route=/blog
    ./bin/memory-check.sh --all-routes --trace --json
    ./bin/memory-check.sh --standard --spx-full
    PHP_BIN=/usr/bin/php8.3 ./bin/memory-check.sh --standard

Output:
  Human report:  build/memory/memory-latest.md
  JSON report:   build/memory/memory-latest.json
  Raw routes:    build/memory/route-*.json
  SPX data:      build/memory/spx/

Notes:
  - Run from anywhere; the script uses the project root automatically.
  - "VmHWM / peak RSS" is the real process high-water mark.
  - "PHP heap peak" is PHP's allocator peak (lower than real RSS).
  - --deep needs Xdebug loaded and can take much longer.
  - SPX is auto-detected from build/spx/spx.so or $SPX_EXTENSION.
USAGE
}

for arg in "$@"; do
  case "$arg" in
    -h|--help)
      usage
      exit 0
      ;;
    --quick)
      MODE="quick"
      ;;
    --standard)
      MODE="standard"
      ;;
    --deep)
      MODE="deep"
      ;;
    --spx)
      SPX_FLAGS+=(--spx)
      ;;
    --spx-full)
      SPX_FLAGS+=(--spx-full)
      ;;
    --web)
      WEB=1
      ;;
    *)
      PASSTHRU+=("$arg")
      ;;
  esac
done

if ! command -v "$PHP_BIN" >/dev/null 2>&1; then
  echo "Error: PHP not found (looked for '$PHP_BIN')." >&2
  echo "Install PHP or run with PHP_BIN=/path/to/php ./bin/memory-check.sh" >&2
  exit 1
fi

if [ ! -f "$PROFILE_PHP" ]; then
  echo "Error: missing $PROFILE_PHP" >&2
  exit 1
fi

if [ ! -f "$ROOT_DIR/config.php" ]; then
  echo "Error: config.php is missing. Configure the application first." >&2
  exit 1
fi

echo "Scriptlog memory measurement"
echo "Project: $ROOT_DIR"
echo "PHP:     $("$PHP_BIN" -r 'echo PHP_VERSION;') ($PHP_BIN)"
echo "Mode:    $MODE"
echo

CMD=("$PHP_BIN" "$PROFILE_PHP" "--out=$OUT_DIR")

if [ ${#PASSTHRU[@]} -gt 0 ]; then
  # Advanced/passthrough: user controls the options.
  CMD+=("${PASSTHRU[@]}")
else
  case "$MODE" in
    quick)
      CMD+=(--route=/ --route=/?p=1 --route=/?p=99999)
      ;;
    standard)
      CMD+=(--all-routes)
      ;;
    deep)
      CMD+=(--all-routes --trace)
      ;;
  esac
fi

# SPX modifiers apply on top of the selected mode.
if [ ${#SPX_FLAGS[@]} -gt 0 ]; then
  CMD+=("${SPX_FLAGS[@]}")
fi

# Web mode always runs over HTTP; add the default route set unless the user
# already selected routes explicitly.
if [ "$WEB" -eq 1 ]; then
  CMD+=(--web)
  has_routes=0

  for arg in "${CMD[@]}"; do
    case "$arg" in
      --route|--route=*|--routes|--routes=*|--all-routes)
        has_routes=1
        ;;
    esac
  done

  if [ "$has_routes" -eq 0 ]; then
    CMD+=(--all-routes)
  fi
fi

echo "Running: ${CMD[*]}"
echo
set +e
"${CMD[@]}"
STATUS=$?
set -e

echo
if [ $STATUS -eq 0 ]; then
  echo "Done."
else
  echo "Completed with errors (exit code $STATUS). See output above." >&2
fi

if [ "$WEB" -eq 1 ]; then
  echo "Report (Markdown): $OUT_DIR/web-spx-latest.md"
  echo "Report (JSON):     $OUT_DIR/web-spx-latest.json"
else
  echo "Report (Markdown): $OUT_DIR/memory-latest.md"
  echo "Report (JSON):     $OUT_DIR/memory-latest.json"
fi

echo
if [ "$WEB" -eq 1 ]; then
  echo "Tip: open the SPX web UI and pick a report from the list."
else
  echo "Tip: open the Markdown report, or re-run with --deep for per-file attribution."
  echo "     SPX reports live in $OUT_DIR/spx and open in the SPX web UI."
fi
exit $STATUS
