# Memory Profiling Guide

How to measure real, peak, idle and per-file memory usage of Scriptlog with
`bin/memory-profile.php`.

**Version:** 1.0 | **Last Updated:** December 2026

---

## Table of Contents

1. [What this measures](#1-what-this-measures)
2. [Quick start](#2-quick-start)
3. [Options](#3-options)
4. [How it works](#4-how-it-works)
5. [Reading the output](#5-reading-the-output)
6. [Attributing RAM to the codebase](#6-attributing-ram-to-the-codebase)
7. [Interpreting the numbers](#7-interpreting-the-numbers)
8. [Requirements and limitations](#8-requirements-and-limitations)
9. [Relationship to the other performance tools](#9-relationship-to-the-other-performance-tools)
10. [File reference](#10-file-reference)
11. [Verification](#11-verification)
12. [SPX profiling](#12-spx-profiling-optional)

---

## 1. What this measures

| Metric | Source | Answers |
|--------|--------|---------|
| Idle memory | Snapshot before any application file loads | What does a bare PHP CLI process cost? |
| PHP heap used | `memory_get_usage(false)` | Bytes actively used by PHP data |
| PHP heap allocated | `memory_get_usage(true)` | Bytes taken from the OS in 2 MB chunks |
| PHP heap peak | `memory_get_peak_usage(true)` | Allocator high-water mark |
| Process RSS | `/proc/self/status` `VmRSS` | Resident memory actually in RAM |
| Process peak RSS | `VmHWM` and `getrusage()` | Real OS-level peak |
| RSS breakdown | `RssAnon`, `RssFile`, `RssShmem` | Heap vs file-backed (OPcache, mmap) pages |
| Compiled RAM per file | `opcache_get_status(true)` | RAM held by each compiled PHP file |
| Runtime per-file peak | Xdebug trace `Memory` column | Heap growth while an include or function runs |

The PHP allocator alone under-reports real usage: OPcache, shared libraries and
copy-on-write pages live outside it. That is why every report contains both the
PHP heap numbers and the OS RSS/VmHWM numbers.

## 2. Quick start

```bash
# Default: measure the home route once.
php bin/memory-profile.php

# Every documented front-end route, console summary.
php bin/memory-profile.php --all-routes

# Deep attribution with Xdebug function traces.
php bin/memory-profile.php --all-routes --trace

# Full compiled-code map of the entire first-party codebase.
php bin/memory-profile.php --compile-all

# Machine-readable output.
php bin/memory-profile.php --all-routes --json > build/memory/report.json
```

Artifacts are written to `build/memory/` (git-ignored):

| File | Contents |
|------|----------|
| `memory-latest.json` | Complete machine-readable report of the last run |
| `memory-latest.md` | Human-readable report of the last run |
| `memory-<timestamp>.json/.md` | Timestamped copies |
| `route-*.json` | Raw per-route child measurements |
| `traces-*/` | Xdebug `.xt.gz` traces (`--trace` only) |

When OPcache is installed but `opcache.enable_cli` is off, the script
re-executes itself once with `-d opcache.enable_cli=1` so compiled-memory data
is always available. `opcache.enable_cli` is `PHP_INI_SYSTEM` and cannot be
changed at runtime; the re-exec is guarded by `SCRIPTLOG_MEMORY_REEXEC=1`.

## 3. Options

| Option | Meaning |
|--------|---------|
| `--route=/path` | Measure one route; repeatable |
| `--routes=/a,/b` | Comma-separated routes |
| `--all-routes` | Measure the documented front-end set (home, blog, search, single post, category, tag, archive, privacy, 404) |
| `--trace` | Enable Xdebug function tracing for per-file/per-function attribution |
| `--compile-all` | Compile every first-party file into OPcache and map the full compiled codebase (opt-in: fills the OPcache segment) |
| `--json` | Print the JSON report to stdout |
| `--markdown` | Print the Markdown report to stdout |
| `--out=DIR` | Output directory (default `build/memory`) |
| `--top=N` | Rows per top list (default 20, `0` = all) |
| `--include-vendor` | Include `lib/vendor` in scans and top lists |
| `--help` | Usage |

Routes use the same URL shape the site serves: `/`, `/blog`, `/search?q=test`,
`/?p=1`, `/?cat=1`, `/?tag=php`, `/?a=202607`, `/?privacy`.

## 4. How it works

Each route is measured in its **own child PHP process** so nothing leaks between
routes:

```
idle snapshot         (before any application file is loaded)
  -> require lib/main.php
  -> bootstrap snapshot
  -> $app->dispatcher->dispatch()
  -> dispatch snapshot + OPcache script map
  -> JSON result written by a shutdown handler
```

The parent process never bootstraps the application; it only starts children
and renders their results. The child sets the same `$_SERVER`/`$_GET` values a
web request would have, buffers and discards the HTTP output, and records the
result even when the route calls `exit()`/`die()` early (the 404 short-circuit
in `lib/main.php` does exactly that).

With `--trace`, the child additionally runs under:

```
xdebug.mode=trace
xdebug.start_with_request=yes
xdebug.trace_format=1
xdebug.collect_params=0
xdebug.collect_return=1
xdebug.use_compression=1
```

Xdebug records `memory_get_usage()` for every function entry and exit. The
parser (`Scriptlog\Core\XdebugMemoryTrace`) turns that stream into per-include
and per-function peaks, and a token-based symbol map resolves
`Class->method` / `Class::method` names to their declaring file.

## 5. Reading the output

```
IDLE PROCESS
PHP heap 2.00 MiB allocated / 486.48 KiB used | peak 2.00 MiB | RSS 45.81 MiB | VmHWM 45.81 MiB

REQUEST FOOTPRINT (per route, isolated process)
Route                      Boot growth  Request growth  Peak heap  Peak RSS  Output
home                       +4.00 MiB    +654.21 KiB     8.00 MiB   59.45 MiB 27.78 KiB
```

| Column | Meaning |
|--------|---------|
| Boot growth | Growth of **allocated** PHP heap from idle to the end of `lib/main.php` |
| Request growth | Growth of **used** PHP heap during dispatch (route work) |
| Peak heap | `memory_get_peak_usage(true)` for the process |
| Peak RSS | `VmHWM` - the real process high-water mark |
| Output | Bytes rendered by the route |

### Why boot growth is a round 4.00 MiB

The Zend allocator obtains memory from the OS in 2 MiB chunks. Bootstrap loads
hundreds of files, so allocated memory grows by two chunks (4 MiB) even though
used memory is only a fraction of that. `memory_get_usage(true)` is the honest
"PHP footprint" number; `memory_get_usage(false)` is the honest "live data"
number. Both are reported.

### Why Peak RSS is much larger than Peak heap

`VmHWM` includes the PHP binary, shared libraries, Xdebug, and the OPcache
mappings. Compare a route's Peak RSS against the idle RSS (the first number in
the idle line) to get the application-attributable resident growth.

## 6. Attributing RAM to the codebase

Three complementary maps answer "which part of this codebase uses RAM":

### 6.1 Compiled-code map (OPcache)

`opcache_get_status(true)['scripts'][path]['memory_consumption']` is the
shared-memory cost of each compiled file. Grouped by architectural area:

- per request (union across measured routes): what a live request really
  compiles;
- `--compile-all`: every first-party file, whether or not a request loads it.

OPcache memory is shared between FPM workers that use the same segment, so it
is paid once per pool, not once per request.

### 6.2 Runtime per-file map (Xdebug trace)

For every `require`/`include` record, the trace carries the included path and
its memory. The report shows the peak heap growth while that include runs.
Peaks are **inclusive of nested includes**, so the root `lib/main.php` row is
always the largest; rank the leaves (templates, utilities, models) for
attribution.

### 6.3 Function map (Xdebug trace)

Per-function peak growth, with the declaring file resolved from the symbol
map. This is where framework costs such as `Bootstrap::initialize` or
`ThemeRenderer->renderContent` become visible.

The measurement harness itself (`bin/memory-profile.php`,
`lib/core/MemoryProfiler.php`, `lib/core/XdebugMemoryTrace.php`) is excluded
from the application totals; its OPcache cost is reported separately in the
`harness` section of the JSON and in the report notes.

## 7. Interpreting the numbers

- **Idle** is a bare CLI process with the loaded extensions. On a host where
  Xdebug is a `zend_extension`, idle RSS includes Xdebug.
- **Xdebug changes absolute heap numbers.** `xdebug.mode=develop` (the default)
  and `trace` mode produce different allocator peaks (8 MiB vs 6 MiB observed
  on the reference host). Compare runs made with the same mode. Use
  `XDEBUG_MODE=off php bin/memory-profile.php ...` for a production-like
  baseline.
- **FPM differs from CLI.** CLI has `opcache.enable_cli` and no request
  lifecycle; an FPM worker is long-lived and its OPcache is shared. Use this
  tool for code-level attribution and pair it with the web-server metrics for
  capacity planning.
- **Peak heap excludes OPcache and shared libraries**, which are counted in
  RSS/VmHWM only.
- **One route is not the site.** Use `--all-routes` before quoting numbers.

## 8. Requirements and limitations

| Requirement | Notes |
|-------------|-------|
| PHP CLI | The tool refuses to run under a web SAPI |
| `config.php` | Needed to bootstrap the application |
| OPcache extension | Recommended; the re-exec enables it for CLI |
| Xdebug extension | Required only for `--trace` |
| Linux `/proc` | RSS/VmHWM/breakdown come from `/proc/self/status`; on other OSes only `getrusage()` is used |
| Database | The dispatcher may query the database, exactly like a real request |

The tool measures a **request in the CLI SAPI**, not an FPM worker. It does not
modify application code, write application files, or send real HTTP requests.

## 9. Relationship to the other performance tools

| Tool | Focus |
|------|-------|
| `bin/memory-profile.php` | Memory: idle, RSS, peak, per-file/per-function attribution |
| `deepshit.sh` | Wall-clock profiling and load testing against the live site |
| `lib/core/Ubench.php` | Micro-benchmark of one callable (time + `memory_get_{usage,peak_usage}`) |
| SPX (`--spx`, `--spx-full`) | Per-function time/memory/RSS profiles with timeline and flamegraph in a web UI |
| `bin/phpmetrics` / PHPMetrics | Static code metrics |
| `stress-test.sh`, `load-test.sh`, `soak-test.sh` | Load and longevity behaviour |

Use memory profiling when the question is "what consumes RAM and where", and
deepshit/load tests when the question is "how fast is it under traffic".

## 10. File reference

| File | Purpose |
|------|---------|
| `bin/memory-profile.php` | CLI entry point, child runner, renderers |
| `lib/core/MemoryProfiler.php` | Process/OS snapshots, path classification, inventory, OPcache maps |
| `lib/core/XdebugMemoryTrace.php` | Xdebug trace parsing, symbol map |
| `tests/unit/MemoryProfilerTest.php` | Unit tests for `MemoryProfiler` |
| `tests/unit/XdebugMemoryTraceTest.php` | Unit tests for `XdebugMemoryTrace` |
| `tests/unit/MemoryProfileCliTest.php` | CLI contract tests for `bin/memory-profile.php` |
| `tests/bats/memory-check.bats` | BATS tests for `bin/memory-check.sh` |
| `plan/MEMORY_PROFILING_PLAN.md` | Design and scope |
| `report/MEMORY_USAGE_ASSESSMENT.md` | Measured assessment of this codebase |

## 11. Verification

```bash
php -l bin/memory-profile.php
php -d error_reporting=E_ALL lib/vendor/bin/phpunit --no-coverage tests/unit/MemoryProfilerTest.php
php -d error_reporting=E_ALL lib/vendor/bin/phpunit --no-coverage tests/unit/XdebugMemoryTraceTest.php
composer compat
composer phpstan
composer psalm
```

## 12. SPX profiling (optional)

SPX is a PHP profiling extension with a built-in web UI (timeline, flat
profile, flamegraph). The memory scripts can capture SPX data per route:

```bash
./bin/memory-check.sh --standard --spx       # flat profile per route in the report
./bin/memory-check.sh --standard --spx-full  # full reports for the SPX web UI
```

Or directly:

```bash
php bin/memory-profile.php --all-routes --spx
php bin/memory-profile.php --all-routes --spx-full
```

SPX is auto-detected from `$SPX_EXTENSION` (path to `spx.so`),
`build/spx/spx.so`, or the running PHP when `extension=spx` is configured.
Reports and SPX data are written to `build/memory/spx/`.

Full reports open in the SPX web UI:

```
/?SPX_KEY=<spx.http_key>&SPX_UI_URI=/report.html&key=<report key>
```

SPX adds instrumentation overhead, so time/memory numbers from `--spx` runs
include that overhead; use plain runs for baseline figures.

### 12.1 Local setup (no root)

```bash
git clone --branch release/latest https://github.com/NoiseByNorthwest/php-spx.git
cd php-spx
phpize8.5
./configure --with-php-config=/usr/bin/php-config8.5
make
cp modules/spx.so /path/to/project/build/spx/spx.so
```

Verify:

```bash
PHP_INI_SCAN_DIR=$PWD/build/spx/conf.d php -m | grep -i spx
```

### 12.2 System-wide setup (CLI + FPM, requires root)

```bash
sudo cp build/spx/spx.so /usr/lib/php/20250925/spx.so

sudo tee /etc/php/8.5/cli/conf.d/30-spx.ini >/dev/null <<'INI'
extension=spx.so
spx.data_dir=/tmp/spx
INI

sudo tee /etc/php/8.5/fpm/conf.d/30-spx.ini >/dev/null <<'INI'
extension=spx.so
spx.data_dir=/tmp/spx
spx.http_enabled=1
spx.http_key=dev
spx.http_ip_whitelist=127.0.0.1
INI

# Install the web UI assets at the compiled-in default. Check the exact path:
#   php-fpm8.5 -i | grep spx.http_ui_assets_dir
# If you prefer another location, set spx.http_ui_assets_dir in the FPM ini.
sudo mkdir -p /usr/share/misc/php-spx/assets
sudo cp -r build/spx/web-ui /usr/share/misc/php-spx/assets/
sudo install -d -o www-data -g www-data -m 0770 /tmp/spx
echo 'process.dumpable = yes' | sudo tee -a /etc/php/8.5/fpm/pool.d/www.conf
sudo systemctl restart php8.5-fpm
```

Then open `https://<your host>/?SPX_KEY=dev&SPX_UI_URI=/` from a whitelisted
IP. The SPX web UI exposes profile data and can be abused for DoS, so keep
the IP whitelist and secret key, and never enable it on production.

### 12.3 Profiling a web request

The scripts can profile real HTTP requests for you:

```bash
./bin/memory-check.sh --web              # quick set over HTTP
./bin/memory-check.sh --web --standard   # all front-end routes
./bin/memory-check.sh --web --route=/?p=1
```

Or directly:

```bash
php bin/memory-profile.php --web --all-routes
php bin/memory-profile.php --web --all-routes --web-url=https://example.test
```

Web mode sends the `SPX_ENABLED=1; SPX_KEY=<key>` cookies, collects the new
reports from the FPM data directory, and writes
`build/memory/web-spx-latest.md` and `.json`. It reads the base URL from
`app.url` in `config.php` by default. Useful options: `--web-url`,
`--spx-key`, `--spx-data-dir`, `--web-timeout`.

For a single request, the equivalent manual call is:

```bash
curl -skS --resolve blogware.site:443:127.0.0.1 \
  --cookie "SPX_ENABLED=1; SPX_KEY=dev" \
  "https://blogware.site/<endpoint>"
```

For example `/?p=1`, `/blog`, `/?cat=1`, `/search?q=php` or `/?privacy`.
The report is written to the `spx.data_dir` configured for FPM (`/tmp/spx` in
the example above) and then appears in the web UI at
`https://blogware.site/?SPX_KEY=dev&SPX_UI_URI=/`.

Notes:

- `SPX_KEY` must match `spx.http_key`, and the client IP must be in
  `spx.http_ip_whitelist`.
- Admin and API endpoints also need an authenticated session cookie.
- Paths that Apache serves without running PHP (for example a nonexistent
  path with no rewrite rule) produce no report. Use a PHP-handled URL such
  as `/?p=99999` to profile a 404 response.

