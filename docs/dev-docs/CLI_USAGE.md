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

On Windows, invoke the entry point through PHP from Command Prompt or
PowerShell:

```powershell
php bin\scriptlog <command> [options]
```

The MVP does not ship `.cmd`, `.bat`, or `.ps1` launcher wrappers; the
`php bin\scriptlog` form is the supported Windows invocation and also works on
Linux and macOS. `bin/` is denied over HTTP by `bin/.htaccess` (and by the
generated nginx config on fresh installs). The entry point also refuses to run
unless `PHP_SAPI === 'cli'`.

## Available commands

| Command | Purpose |
|---------|---------|
| `about` | Show version and runtime information |
| `doctor` | Run read-only health and security checks |
| `post:list` | List published posts with `LIMIT`/`OFFSET` pagination |
| `post:show` | Show a post by ID |
| `post:create` | Create a post from `--title` and `--content-file` |
| `post:update` | Update a post by ID |
| `post:delete` | Delete a post by ID (`--dry-run`, `--force`) |
| `user:list` | List users |
| `user:create` | Create a user (`--password-file`, or hidden prompt when interactive) |
| `user:delete` | Delete a user (`--dry-run`, `--force`) |
| `user:reset-password` | Reset a user password (`--password-file`, or hidden prompt when interactive) |
| `user:ban` | Ban/unban a user (`--on`/`--off`, `--force`) |
| `user:anonymize` | Anonymize a user for GDPR-safe deletion (`--force`) |
| `config:get` | Get a configuration value (secrets redacted unless `--reveal`) |
| `config:set` | Set a configuration value |
| `config:list` | List configuration values (secrets redacted by default) |
| `plugin:list` | List plugins |
| `plugin:activate` | Activate a plugin |
| `plugin:deactivate` | Deactivate a plugin |
| `theme:list` | List themes |
| `theme:activate` | Activate a theme |
| `theme:deactivate` | Deactivate a theme |
| `cache:clear` | Clear cache files (`--cache=all|page|translation|scheduled|rate-limit`, `--dry-run`; `all` excludes rate-limit state) |
| `mail:test` | Send a test email (`--to=` required) |
| `lang:list` | List languages |
| `translations:export` | Export translations for a language code |
| `translations:import` | Import translations from a JSON file |
| `translations:cache` | Regenerate translation cache for a language code |
| `key:rotate` | Rotate Defuse key and re-encrypt protected posts (dry-run by default; `--force` to apply) |
| `db:backup` | Backup database to SQL or `.sql.gz` via pure PDO driver (`--gzip`, dry-run by default; `--force` to write) |
| `db:restore` | Restore database from a `.sql` or `.gz` file (dry-run by default; `--force` to apply) |
| `db:migrate` | Run pending install/migrate-*.php scripts (`--dry-run`, `--step=N`) |
| `db:migrate:rollback` | Roll back migrations from the latest batch (`--dry-run`, `--step=N`) |
| `db:migrate:status` | Show discovered/applied migration status |
| `db:migrate:create` | Scaffold a new `install/migrate-<name>.php` script |
| `db:seed` | Seed default i18n, privacy policy and settings data (guarded against duplication; `--dry-run`) |
| `install` | Run headless installation (`--db-pass-file` / `--admin-pass-file`, or hidden prompts when interactive; `--dry-run` validates only) |
| `import` | Import content (`--source=wordpress|ghost|blogspot|scriptlog`, dry-run by default; `--force` to apply) |
| `export` | Export content (`--format=wordpress|ghost|blogspot|scriptlog`, writes to `--output` or default file) |
| `help` | List all commands |
| `list` | Alias for `help` |
| `help <command>` | Show one command's usage |
| `<command> --help` | Show one command's usage |

Commands not listed here are not implemented by the current CLI. Planned
commands are tracked in `plan/CLI_IMPLEMENTATION_PLAN.md`.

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
| `-v`, `-vv`, `--verbose`, `--verbose=N` | Add timing and diagnostics to STDERR; clustered `-vv` and numeric levels increase detail |
| `--dry-run` | Preview a mutating operation without changing files/data (supported by mutating commands) |
| `--force` | Confirm/apply a mutating or destructive operation where required |
| `--env=production` | Acknowledge a mutating command when `APP_DEVELOPMENT` is false |

`--json` remains the canonical machine-readable switch; `--format=json` is
accepted for symmetry. Combining `--json` with `--format=text` or
`--format=plain` is a usage error.

`NO_COLOR` and `TERM=dumb` also disable colours, and colours are disabled
automatically when STDOUT is not a terminal. On Windows, modern terminals
(Windows Terminal, ANSICON, ConEmu, or a Windows 10+ console where PHP can
enable VT mode) receive ANSI output; a legacy console automatically falls
back to undecorated text instead of printing raw escape codes. `--no-ansi` and
`--plain` always disable decoration. Status text always includes a plain `OK`,
`INFO`, `WARN` or `ERROR` prefix. When STDOUT is a terminal, tables shrink to
the detected width and truncate long cells with `...`; piped output is never
truncated.

## Command notes

### Doctor

```bash
php bin/scriptlog doctor
php bin/scriptlog doctor --no-db
php bin/scriptlog doctor --json
```

`doctor` is read-only. `--no-db` skips database-dependent checks.

### Posts

```bash
php bin/scriptlog post:list --limit=10 --page=2
php bin/scriptlog post:show 1 --json
php bin/scriptlog post:create --title="Hello" --content-file=/path/body.html --status=publish
php bin/scriptlog post:update 1 --title="Updated" --content-file=/path/body.html
php bin/scriptlog post:delete 1 --dry-run
php bin/scriptlog post:delete 1 --force
```

`post:list` shows published posts. `--limit` accepts 1-100 and defaults to 20.

### Users

```bash
php bin/scriptlog user:list --json
php bin/scriptlog user:create --login=alice --email=alice@example.com --level=editor --password-file=/path/pass.txt
php bin/scriptlog user:reset-password 5 --password-file=/path/pass.txt
php bin/scriptlog user:ban 5 --on --force
php bin/scriptlog user:anonymize 5 --force
php bin/scriptlog user:delete 5 --dry-run
```

Passwords are read from `--password-file=` when given, or from a hidden prompt
when the command is interactive. Secret files are preferred in automation; do
not pass secrets as argv. On a POSIX terminal the prompt disables echo with
`stty -echo` and restores it afterwards. When stdin is not a TTY (a pipe or
redirected file), one line is read without terminal echo. A native Windows
interactive terminal has no hidden-input fallback yet, so the command refuses
the prompt and directs you to `--password-file=` instead of displaying the
secret. `install` accepts `--db-pass-file=` and `--admin-pass-file=` with the
same behavior. With `--no-interaction`, missing secret files are a usage error.

### Config, plugins, themes, cache

```bash
php bin/scriptlog config:list --json
php bin/scriptlog config:get smtp_password        # redacted by default
php bin/scriptlog config:get smtp_password --reveal
php bin/scriptlog config:set site_name "My Site"

php bin/scriptlog plugin:list
php bin/scriptlog plugin:activate plugin-name
php bin/scriptlog theme:list
php bin/scriptlog theme:activate theme-name

php bin/scriptlog cache:clear --dry-run
php bin/scriptlog cache:clear --cache=page --force
php bin/scriptlog cache:clear --cache=rate-limit --force
```

`config:get`/`config:list` redact secret-like keys by default.

`plugin:activate` runs the same manifest-integrity, schema-validation, boot and
audit checks as the admin panel, and exits non-zero when any check fails.
`theme:activate` uses the license-aware activation path: free themes activate
normally, while premium themes fail closed because the CLI has no `--license=`
option yet. Use the admin panel to activate a premium theme.
`cache:clear` never deletes dotfiles (such as `.htaccess`) or `index.php` /
`index.html` placeholders in cache directories.

### Mail, languages, translations

```bash
php bin/scriptlog mail:test --to=admin@example.com
php bin/scriptlog lang:list --json
php bin/scriptlog translations:export en --output=/tmp/en.json
php bin/scriptlog translations:import en /tmp/en.json
php bin/scriptlog translations:cache en
```

`translations:export --output=PATH` writes a JSON key/value map that can be fed
straight back to `translations:import`. Imported maps must use valid dot-notation
keys and non-empty string values; malformed files are rejected with a usage
error before any writes. `--dry-run` validates the file and reports the count
without importing.

### Key rotation (Phase 4)

```bash
php bin/scriptlog key:rotate --dry-run
php bin/scriptlog key:rotate --force
```

`key:rotate` is dry-run by default. It does not print key material. On apply (`--force`) it rotates the Defuse key and re-encrypts protected post content through the existing Scriptlog crypto primitives.

### Database backup/restore (Phase 4)

```bash
php bin/scriptlog db:backup --dry-run
php bin/scriptlog db:backup --output=public/files/scriptlog.sql --force
php bin/scriptlog db:backup --gzip --force
php bin/scriptlog db:restore public/files/scriptlog.sql --dry-run
php bin/scriptlog db:restore public/files/scriptlog.sql --force
```

`db:backup` uses a pure-PDO driver by default and is dry-run unless `--force` is passed; `--gzip` writes gzip output (the default filename uses `.sql.gz`). `db:restore` accepts `.sql` or `.gz` paths, requires the file to live inside the allowed `public/files/` directory, validates/canonicalizes the path, and is dry-run unless `--force` is passed.

### Import/export (Phase 4)

```bash
php bin/scriptlog import /path/export.json --source=scriptlog --dry-run
php bin/scriptlog import /path/export.xml --source=wordpress --force
php bin/scriptlog export --format=scriptlog --output=/tmp/export.json
```

`import` previews with `MigrationService::previewImport()` during dry-run and imports via the verified `MigrationService` source-specific methods on `--force`. All four sources, including `scriptlog`, support previews. A failed preview or import exits with code `1`; an unsupported source or unreadable/invalid file is a usage error (exit `2`). `export` uses the verified `ExportService` methods and writes to the selected output path.

### Headless installation

```bash
php bin/scriptlog install --db-host=localhost --db-name=blogware --db-user=root \
  --db-pass-file=/path/db.pass --admin-user=administrator \
  --admin-email=admin@example.com --admin-pass-file=/path/admin.pass \
  --app-url=https://example.com --dry-run
```

`--dry-run` validates the options without connecting, writing files or creating
tables. `--app-url` must be an absolute `http` or `https` URL with a host, and
`--db-port` must be between `1` and `65535`. Installation refuses to run when
`config.php` already exists. Without `--dry-run`, passwords come from the
secret files or hidden prompts.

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
  history expose them. Use `--password-file=`, `--db-pass-file=`,
  `--admin-pass-file=`, or a hidden POSIX prompt. Interactive Windows
  terminals must use a secret file option.
- Diagnostics go to STDERR; data goes to STDOUT.
- Stack traces and timing diagnostics are only printed at verbose level `-v` or
  higher (`-vv`, `--verbose`, `--verbose=N`).
- All commands run the SAPI guard. Commands that obtain their audit sink from
  `ServiceFactory::auditLog()` record an audit row in `tbl_cli_audit_log`
  (arguments are redacted for secret-like option names) through the lazy
  `DatabaseAuditLog` adapter. Six commands are wired directly to `NullAuditLog`
  (`about`, `doctor`, `cache:clear`, `install`, `make:command`,
  `make:migration`) and do not write a row. Audit
  writes are best-effort: a missing table or database write failure does not
  change the command exit code.
- Mutating commands also run the environment, permission, and dry-run guards.
  In production (`APP_DEVELOPMENT=false`) they require `--env=production`. Set
  `CLI_ADMIN_USERS` in the environment or `.env` to a comma-separated allow-list
  of OS user names to restrict mutations; empty means the shell boundary is
  trusted.
- Destructive commands (`post:delete`, `user:delete`, `user:ban`,
  `user:anonymize`) prompt for one-line confirmation unless `--force` is given
  or `--dry-run` is active. `--no-interaction` fails closed with exit code 3
  rather than assuming yes.
- Read-only commands receive only the SAPI and audit guards, so they remain
  available when production mutation guards are active.
- Mutating commands are designed to be dry-run-first and require explicit
  confirmation/force where appropriate.
