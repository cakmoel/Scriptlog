# Scriptlog CLI Usage

The CLI is a thin, dependency-free front controller for the same application as
the web front controllers. It reuses the existing `Service` and `DAO` layers and
adds no Composer runtime package.

## Running it

The portable invocation works on every installation, including deployments
where the repository does not preserve the executable bit:

```bash
php bin/scriptlog <command> [options]
```

On Unix systems you can also make the entry point executable once and call it
directly:

```bash
chmod +x bin/scriptlog
./bin/scriptlog <command> [options]
```

`bin/` is denied over HTTP by `bin/.htaccess` (and by the generated nginx
config on fresh installs). The entry point also refuses to run unless
`PHP_SAPI === 'cli'`.

## Available commands

| Command | Purpose |
|---------|---------|
| `about` | Show version and runtime information |
| `doctor` | Run read-only health and security checks |
| `post:list` | List published posts with `LIMIT`/`OFFSET` pagination |
| `help` | List all commands |
| `list` | Alias for `help` |
| `help <command>` | Show one command's usage |
| `<command> --help` | Show one command's usage |

Additional commands are added in phases described in
`plan/CLI_IMPLEMENTATION_PLAN.md`.

## Global options

| Option | Meaning |
|--------|---------|
| `--help`, `-h` | Show help |
| `--version` | Show the CLI name and version |
| `--json` | Emit one versioned JSON document on STDOUT |
| `--format=text\|plain\|json` | Output mode; `json` is an alias for `--json` |
| `--no-ansi` | Disable colours |
| `--plain` | Disable colours and decoration for screen readers and logs |
| `--no-interaction`, `-n` | Never prompt; commands fail closed instead of blocking |
| `-q`, `--quiet` | Suppress normal output |
| `-v` | Add timing and diagnostics to STDERR |

`--json` remains the canonical machine-readable switch; `--format=json` is
accepted for symmetry. Combining `--json` with `--format=text` or
`--format=plain` is a usage error.

`NO_COLOR` and `TERM=dumb` also disable colours, and colours are disabled
automatically when STDOUT is not a terminal. Status text always includes a
plain `OK`, `INFO`, `WARN` or `ERROR` prefix. When STDOUT is a terminal, tables
shrink to the detected width and truncate long cells with `...`; piped output
is never truncated.

## `post:list` options

| Option | Default | Meaning |
|--------|---------|---------|
| `--page=N` | `1` | One-based page number |
| `--limit=N` | `20` | Page size, 1 to 100 |
| `--author=N` | none | Filter by author ID |

Examples:

```bash
php bin/scriptlog post:list --limit=10 --page=2
php bin/scriptlog post:list --author=1 --json
php bin/scriptlog doctor --json
php bin/scriptlog doctor --format=json
php bin/scriptlog help post:list
php bin/scriptlog list
```

## Exit codes

| Code | Meaning |
|------|---------|
| 0 | Success |
| 1 | Runtime failure |
| 2 | Usage or validation error |
| 3 | Permission or environment refusal |
| 69 | Unavailable (missing config, autoloader or database) |

## JSON contract

`--json` (or `--format=json`) emits one object with `schema`
(`scriptlog-cli/1`), `command`, `data` and `errors`. Each error entry has a
stable `type` (`usage`, `permission`, `unavailable`, `console`, `runtime`) and
a human-readable `message`. Errors stay in the same document so scripts only
parse one stream. The schema version is bumped when the shape changes.

## Errors

Commands raise typed exceptions (`UsageException`, `PermissionException`,
`UnavailableException`). The kernel prints one message on STDERR and maps the
type to exit code 2, 3 or 69; unexpected failures map to 1. With `--json`, the
same information stays on STDOUT inside the `errors` array instead.

## Security notes

- Secrets are never passed as command-line arguments because `ps` and shell
  history expose them. Future write commands use prompts, files or env vars.
- Diagnostics go to STDERR; data goes to STDOUT.
- Stack traces are only printed with `-v`.
