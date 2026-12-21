# Evaluation of `plan/CLI_IMPLEMENTATION_PLAN.md` Against the Codebase

**Audit date:** 21 December 2026
**Follow-up resolution:** 21 December 2026
**Target snapshot note:** This copy is synced into a repository that does not include the referenced `plan/` directory. The local CLI registers 39 commands (no `make:command` or `make:migration` scaffold commands) and has four commands wired directly to `NullAuditLog`.
**Scope:** Review of the CLI implementation in `bin/scriptlog`, `lib/console/`, `install/`, documentation, tests, and the current contents of `plan/CLI_IMPLEMENTATION_PLAN.md`.
**Verification performed in the initial audit (historical source snapshot):** Source inspection, targeted searches, CLI smoke commands, and the Console test subset (`tests/unit/Console` plus `tests/integration/Console`: 156 tests, 431 assertions, all passing). The full project test suite was not rerun during the initial review.
**Verification performed in this target snapshot (21 December 2026):** `php -d error_reporting='E_ALL' lib/vendor/bin/phpunit --no-coverage` (3,615 tests, 17,787 assertions, 0 failures/errors, 37 skipped, 59 risky), `php -d error_reporting='E_ALL' lib/vendor/bin/phpunit --no-coverage tests/unit/Console` (185 tests, 461 assertions, all passing), `composer phpstan` (exited 0), plus source inspection of the updated files and documentation. `composer compat` and `composer psalm` still report pre-existing findings elsewhere in this target repository.

## Resolution Update (21 December 2026)

The initial audit findings below were addressed in follow-up commits after the first review. This section summarizes the current implemented state; the original sections are retained as the historical audit snapshot and each affected section opens with a short update note.

Resolved:

- **Guard wiring:** `lib/console/Guard/GuardFactory.php` builds the guard chain, and `bin/scriptlog` attaches it to all 39 registered commands. Read-only commands receive `SapiGuard` and `AuditGuard`; mutating commands add `EnvironmentGuard`, `PermissionGuard`, `DryRunGuard`, and `AuditGuard`, with `ConfirmationGuard` attached to `post:delete`, `user:delete`, `user:ban`, and `user:anonymize`. `AbstractCommand::isConfirmed()` accepts interactive confirmation or `--force`. Commands that obtain their audit sink from `ServiceFactory::auditLog()` record through the lazy `DatabaseAuditLog` sink. Four commands wired directly to `NullAuditLog` (`about`, `doctor`, `cache:clear`, `install`) write no audit row.
- **Hidden password input:** `PasswordSource`, `PosixPasswordSource`, and `SecretReader` exist and are wired into `user:create`, `user:reset-password`, and `install`. POSIX terminals use `stty -echo` with echo restoration; non-TTY stdin reads one line; interactive Windows terminals refuse hidden input and direct users to `--password-file=`, `--db-pass-file=`, or `--admin-pass-file=`.
- **Database table synchronization:** `lib/core/Db.php::$knownTables` includes `tbl_cli_audit_log` and `tbl_migrations` (26 tables total), with a prefix test. `AGENTS.md`, `docs/dev-docs/DEVELOPER_GUIDE.md`, and `docs/dev-docs/DATABASE_SCHEMA_GUIDE.md` now document 26 tables.
- **Verbosity flags:** `Input::verbosityFromArgv()` handles `-q`/`--quiet`, `-v`, clustered `-vv`, `--verbose`, `--verbose=N`, and `--`. Tests cover these forms.
- **Windows terminal handling:** `Terminal` detects Windows VT-capable environments (Windows Terminal, ANSICON, ConEmu, `TERM_PROGRAM`, or `sapi_windows_vt100_support`) and falls back to undecorated output on legacy consoles. Tests cover the capability logic.
- **Cross-platform CI:** `.github/workflows/tests.yml` has a `console-cross-platform` job that runs `tests/unit/Console` and `php bin/scriptlog about --json` on Ubuntu, macOS, and Windows with PHP 8.1.
- **Plan and documentation reconciliation:** plan Sections 1, 20, 21, and 29 now match the implemented state, subject to the remaining caveats below. `docs/dev-docs/CLI_USAGE.md` documents guards, audit behavior, Windows invocation, verbosity, and prompt limits.

Remaining caveats and deferred items verified still present after the follow-up:

- `install/migrate-cli-audit-log.php` still uses `CREATE TABLE IF NOT EXISTS` without an `INFORMATION_SCHEMA` existence check and does not return a migration descriptor with `up`/`down` callbacks. `SchemaMigrationService` therefore treats it as a legacy non-reversible script, unlike `install/migrate-cli-migrations-tracking.php`.
- Section 18 deliverables (`storage:*`, `monitor:*`, `deploy:*`, PHAR packaging, and `scriptlog.cmd`/`.bat`/`.ps1` launchers) remain intentionally deferred to post-MVP and are not implemented. `php bin\scriptlog` is the documented Windows invocation.
- Interactive hidden password entry remains POSIX-only. A native Windows interactive terminal refuses the prompt and requires a secret file option.
- `SchemaMigrationService::runLegacyScript()` still executes legacy migrations through a shell command with `exec()`, and `KeyRotationService` still applies Unix `@chmod()` modes (`0600`, `0640`). There is no Windows ACL equivalent. The cross-platform CI job exercises Console unit tests and `about --json`, not DB-backed migration or key-rotation paths.
- Audit writes are best-effort: `AbstractCommand::recordAudit()` catches `Throwable` so a missing audit table or database write error does not mask the command result. Commands using `NullAuditLog` record no row.

## Summary Verdict

**Current verdict after the 21 December follow-up:** The MVP CLI implementation is complete for its documented scope, and the plan statuses match the implemented state subject to the remaining caveats in the Resolution Update. The kernel, command registry, output modes, 39 registered commands, guard chain, audit sink, hidden POSIX prompts, migrations, and console tests exist and run. The full PHPUnit suite and PHPStan passed; compat and Psalm still report pre-existing findings elsewhere in this target repository.

**Initial audit verdict (historical snapshot, retained below):** The CLI was substantially built, but the plan was not accurately complete for four reasons:

1. The safety guard chain was implemented as classes but was not attached to any command, so audit logging, production-environment refusal, permission checks, and interactive confirmations were inactive at runtime. This is now fixed.
2. Hidden password prompts, the planned `PasswordSource` port, and a Windows-specific terminal fallback were not implemented, even though the plan marked Phases 2 and 3 as complete. These are now implemented, with the Windows interactive prompt refusal documented.
3. The two new database tables were present in `install/include/dbtable.php` and fresh installs created them, but they were not synchronized into `lib/core/Db.php` table-prefix handling or the schema documentation. This is now fixed.
4. Section 18 is intentionally deferred to post-MVP, not a missing MVP deliverable, and its deliverables do not exist. This remains deferred by design and is labeled as such.

---

## 1. Has the plan been implemented correctly and accurately?

**Answer (initial audit; superseded by the update below):** Mostly implemented, but not fully or accurately completed.

**Update (21 December 2026):** All items listed as incorrect or incomplete below were addressed. Guards are wired through `GuardFactory`, `PasswordSource`/`SecretReader` and Windows terminal capability handling exist, verbosity parsing handles clustered and long flags, table and documentation synchronization is complete, and plan statuses are reconciled. The current Console unit suite passes with 185 tests and 461 assertions. See the Resolution Update for verification and remaining caveats, notably the legacy audit migration script and deferred Section 18 scope.

Implemented and verified:

- `bin/scriptlog` is a CLI-only entry point (`PHP_SAPI !== 'cli'` check) and registers 39 commands in `CommandRegistry`.
- The kernel classes exist: `Application`, `Input`, `Output`, `Terminal`, `TableRenderer`, `Command`, `AbstractCommand`, `CommandRegistry`, typed exceptions, and exit codes.
- The command tree in Section 6 is present, excluding the post-MVP `storage:*`, `monitor:*`, and `deploy:*` entries. This includes `user:*`, `post:*`, `config:*`, `plugin:*`, `theme:*`, `cache:clear`, `mail:test`, `lang:list`, `translations:*`, `key:rotate`, `db:*`, `install`, `import`, and `export`; `make:command` and `make:migration` are not present in this target snapshot.
- Smoke checks succeeded for `php bin/scriptlog help`, `--version`, `about`, `doctor --json --no-db`, and `post:list --help`.
- Console unit tests pass: 185 tests and 461 assertions in `tests/unit/Console`.

Incorrect or incomplete:

- **Guard wiring is missing.** `AbstractCommand::setGuards()` exists (`lib/console/AbstractCommand.php:33`) and `execute()` runs the guard loop (`lib/console/AbstractCommand.php:48-60`), but no command, `bin/scriptlog`, or `ServiceFactory` calls `setGuards()`. Searches found the six guard classes instantiated only in `tests/unit/Console/GuardTest.php`. `ServiceFactory.php` imports `DatabaseAuditLog` and the guard classes (lines 7-18), but does not use them.
  - `AuditGuard` never runs in production, so `tbl_cli_audit_log` is never written by CLI commands.
  - `EnvironmentGuard` never runs, so mutating commands do not require `--env=production` in production.
  - `PermissionGuard` never runs, so the OS-user allow-list is not enforced.
  - `ConfirmationGuard` never runs, so destructive commands never prompt for confirmation.
  - `DryRunGuard` is not attached; dry-run behavior is implemented independently inside commands.
- **Hidden prompts and `PasswordSource` are absent.** No `PasswordSource` interface or class exists, no `stty` usage exists, and `user:create`, `user:reset-password`, and `install` require password files (`--password-file`, `--admin-pass-file`, `--db-pass-file`). The plan and `docs/dev-docs/CLI_USAGE.md` describe hidden prompts as available or planned, but none are implemented.
- **Windows-specific terminal behavior is absent.** `Terminal` handles TTY detection, `NO_COLOR`, `TERM=dumb`, and `COLUMNS`, but contains no Windows VT-mode detection or fallback. `supportsColor()` can emit ANSI codes on a Windows TTY when `TERM` is unset and not `dumb`, unless the user passes `--no-ansi` or `--plain`.
- **Plan status text is internally inconsistent.** The plan header says Phases 0 through 6 are complete, while Sections 1, 20, and 21 still describe Phase 2 work as pending. Section 29 line 1433 is unchecked and says the audit migration is pending, although `install/migrate-cli-audit-log.php` exists. Section 29 line 1432 says "concrete guards still pending", which is ambiguous given that classes exist but are not wired.
- **Minor verbosity mismatch:** `Output::fromEnvironment()` recognizes only the literal `-v` token (`lib/console/Output.php:85`). `post:delete 1 -v` prints `[debug] Finished ...`, but `-vv` and `--verbose=2` do not, although the plan describes `-v`/`-vv` and `--verbose` behavior.
- **Table and documentation synchronization is incomplete** (see Question 2).

---

## 2. Does the implementation add new DB tables? If so, are they properly synchronized across the project and in `install/include/dbtable.php`?

**Answer (initial audit; synchronization gaps are resolved as noted in the update below):** Yes, two tables are added. They are correctly added to `install/include/dbtable.php` and fresh installs create them, but they are not fully synchronized across the project.

**Update (21 December 2026):** The synchronization gaps below are fixed. `Db::$knownTables` now includes both tables (26 entries total) and the schema documentation lists 26 tables. Runtime audit rows are written by commands that obtain their audit sink from `ServiceFactory::auditLog()`; four commands wired directly to `NullAuditLog` write no row. The migration-script adherence caveat for `install/migrate-cli-audit-log.php` remains, and audit write failures are caught so they do not mask command results.

New tables:

- `tbl_cli_audit_log` for CLI execution auditing.
- `tbl_migrations` for migration tracking.

What is synchronized:

- `install/include/dbtable.php` defines both tables at lines 344 and 356 and returns them from `get_table_definitions()` at lines 403-404.
- `install/include/dbtable.php` now contains 26 `CREATE TABLE` definitions, up from the documented 24.
- `install/include/setup.php` calls `get_table_definitions($prefix)` and creates both tables on fresh installs at lines 362-363.
- Upgrade scripts exist: `install/migrate-cli-audit-log.php` and `install/migrate-cli-migrations-tracking.php`.
- `install/migrate-cli-migrations-tracking.php` has the `PHP_SAPI !== 'cli'` guard (lines 17-20), an `INFORMATION_SCHEMA` existence check (lines 28-35), and reversible `up`/`down` callables.

What is not synchronized:

- **`lib/core/Db.php`:** `$knownTables` (lines 50-74) lists only the original 24 tables. It does not include `tbl_cli_audit_log` or `tbl_migrations`. Because `Db::applyTablePrefix()` rewrites only names present in `$knownTables` (lines 503-530), any unprefixed SQL passed through `Db::dbQuery()` or `Db::prepare()` that references these two tables will not have the configured table prefix applied. The CLI migration service currently works around this by passing fully prefixed names via `DbSchemaConnection::table()`, but the general database wrapper is out of sync.
- **Documentation:** `AGENTS.md` (lines 55 and 267), `docs/dev-docs/DEVELOPER_GUIDE.md` (line 1368 and the schema list around line 1390), and `docs/dev-docs/DATABASE_SCHEMA_GUIDE.md` (lines 24, 45, and 72) still state that there are 24 tables and do not document either new table.
- **Runtime audit use:** `tbl_cli_audit_log` is never written in normal CLI execution because `AuditGuard` is not attached to commands.
- **Minor plan adherence point:** `install/migrate-cli-audit-log.php` uses `CREATE TABLE IF NOT EXISTS` without an `INFORMATION_SCHEMA` check and does not return a migration descriptor, so the migration service treats it as a legacy, non-reversible script. The plan describes the migration scripts as following a check-then-apply pattern.

---

## 3. Why is the status for "Decision: Feasibility and Appropriateness" (Section 1) still "PARTLY IMPLEMENTED" and not completed?

**Initial audit finding (resolved; Section 1 is now `COMPLETE`):**

**Update (21 December 2026):** Section 1 status is now `COMPLETE`, the missing prompt and terminal items are implemented, and the plan header no longer conflicts with Sections 1, 20, and 21. The historical finding below describes the state before those changes. Interactive Windows terminals still refuse hidden prompts and require secret files.

Section 1 (plan line 74) said the status is `PARTLY IMPLEMENTED` because hidden prompts, a Windows-specific fallback, and the `PasswordSource` port were pending with the write commands in Phase 2.

At the time of the initial audit, that status was factually justified by the code:

- No `PasswordSource` port existed.
- No hidden password prompt existed; all password-bearing commands required secret files.
- `Terminal` had no Windows-specific fallback or VT-mode handling.
- Therefore the terminal-edge caveat stated in Section 1 was not satisfied.

The wording was also stale: the status said these items were "pending with the write commands in Phase 2", while the plan also marked Phase 2 and Phase 3 as complete and the write commands were registered without those features. The status remained `PARTLY IMPLEMENTED` because the promised items were not implemented, not because the status was accidentally left behind. The plan header's statement that "Phases 0 through 6 are complete" conflicted with the then-remaining Section 1, 20, and 21 gaps.

---

## 4. Does the implementation account for Windows, Linux, and macOS interoperability?

**Answer (initial audit; platform handling and CI gaps are updated below):** Partially. It uses portable PHP patterns in several places, but Windows coverage is incomplete and there is no cross-platform test matrix.

**Update (21 December 2026):** Windows ANSI/VT capability detection and legacy-console fallback are now implemented in `Terminal`. Hidden password input is implemented for POSIX and non-TTY stdin, with interactive Windows refusal documented, and a cross-platform CI job now runs Console unit tests and `php bin/scriptlog about --json` on Ubuntu, macOS, and Windows. Windows launcher wrappers remain deferred with Section 18. Shell-based legacy migration execution (`exec()`) and Unix `@chmod()` modes in key rotation remain platform caveats, and the CI job does not exercise DB-backed commands.

Portable elements found:

- The CLI is pure PHP with no runtime package dependency.
- `bin/scriptlog` uses `DIRECTORY_SEPARATOR` for path construction and documents `php bin/scriptlog <command>` as the portable invocation.
- `Terminal` uses `stream_isatty()` first and falls back to `posix_isatty()` only when needed (`lib/console/Terminal.php:170-175`).
- `AuditGuard` and `PermissionGuard` read `USER`, then fall back to `USERNAME` for Windows environments.
- Password file reads explicitly strip both CR and LF (`rtrim($password, "\r\n")`), handling Windows line endings.
- `FileCacheGateway` normalizes both slash types in its path prefix check.
- `install/migrate-cli-*.php` scripts use `PHP_SAPI !== 'cli'` guards and relative `__DIR__` paths.

Gaps and risks:

- **Windows ANSI/VT support is not implemented.** `Terminal::supportsColor()` checks only TTY state, `NO_COLOR`, and `TERM=dumb`. It does not detect Windows console capabilities or enable VT processing, and it does not provide a legacy-console fallback. `--no-ansi` and `--plain` work as manual workarounds.
- **No Windows launcher wrappers exist.** There are no first-party `.cmd`, `.bat`, or `.ps1` files for the CLI. `bin/scriptlog` starts with a Unix shebang and is stored in Git with mode `100644`, so Unix direct execution requires `chmod +x`, which `docs/dev-docs/CLI_USAGE.md` documents. On Windows, users must invoke `php bin\scriptlog`. Section 18 lists wrappers as post-MVP work.
- **Hidden password entry has no POSIX or Windows fallback.** The planned `PasswordSource` port and documented stdin fallback are absent, so password commands cannot be used interactively on any platform without creating a secret file.
- **Shell-dependent migration execution:** `SchemaMigrationService::runLegacyScript()` (lines 437-444) builds `cd <root> && <php> <script>` and calls `exec()`. This depends on `exec()` being enabled and on shell quoting behavior. Windows runs `exec()` through `cmd.exe`, where `escapeshellarg()` quoting differs, and there are no Windows tests for this path. This can also be disabled on shared hosting.
- **Unix permission calls:** `KeyRotationService` uses `@chmod()` with Unix mode values (lines 99, 183, 236). These are non-fatal on Windows but do not provide equivalent Windows ACL protection.
- **CI coverage:** `.github/workflows/tests.yml` runs on `ubuntu-latest` with PHP 8.1 only. No Windows or macOS test jobs exist, so interoperability is not continuously verified.
- No Linux-specific failures or macOS-specific incompatibilities were observed in the inspected code or in the local Linux test run.

---

## 5. Why has Section 18 (Post-MVP: Storage, Monitoring, Deployment, PHAR) not been completed correctly and accurately?

**Answer: Section 18 is explicitly deferred by design to post-MVP. It is not part of Phases 0 through 6, and none of its deliverables are implemented. This remains current after the follow-up.**

**Update (21 December 2026):** No Section 18 deliverables were added; the section remains intentionally deferred to post-MVP and is marked as such in the plan. The absence of Windows wrappers and PHAR packaging is therefore expected scope, not an MVP regression; `php bin\scriptlog` is documented for Windows.

Evidence:

- Section 18 status is `REVIEWED and deferred by design to post-MVP` (plan line 1039).
- Section 27 lists `storage:*`, `deploy:*`, and `monitor:*` as Non-Goals for the current scope (plan line 1378).
- The Section 6 command tree marks those commands as post-MVP (plan line 839).
- No first-party `monitor:*`, `storage:*`, or `deploy:*` commands exist in `lib/console/` or `bin/scriptlog`.
- No first-party PHAR build or wrapper files exist. A filesystem search found `.phar`, `.cmd`, `.bat`, and `.ps1` files only in third-party/vendor directories and `node_modules`, not in the CLI implementation.
- Specifically absent: `StoragePort`, `monitor:logs`, `monitor:check`, deploy template generation, a PHAR build process, and `scriptlog.cmd`/`.bat`/`.ps1` wrappers described in Section 18.

Therefore Section 18 was not unfinished by mistake; it was intentionally excluded from the MVP plan. Its deliverables remain unimplemented, and the plan now marks the section and its commands as deferred post-MVP scope rather than completed scope.

---

## 6. Why has Section 20 (Security Model) not been completed correctly and accurately?

**Answer (initial audit; guard wiring and audit use are resolved as noted in the update below):** Section 20 is marked `IN PROGRESS` and the implementation is genuinely incomplete. The main reason is that the guard chain exists only as unattached classes and the audit log is never written at runtime.

**Update (21 December 2026):** Guards are now wired through `GuardFactory` in `bin/scriptlog` for all 39 registered commands, Section 29 says the audit migration is shipped, and hidden prompts are implemented for POSIX and non-TTY input with a documented Windows refusal. Four commands wired directly to `NullAuditLog` write no audit row. The `install/migrate-cli-audit-log.php` migration-script caveat and best-effort audit write behavior remain as described in the Resolution Update.

What is present:

- `bin/scriptlog` refuses non-CLI execution via a `PHP_SAPI !== 'cli'` check.
- `bin/.htaccess` exists for HTTP denial. `.htaccess` also blocks `install/migrate-.*\.php$` (line 68).
- Secret values are not accepted as `--password=` or `--db-pass=` arguments; password file options are used instead, and `config:get` redacts sensitive keys unless `--reveal` is given.
- Guard classes exist: `SapiGuard`, `EnvironmentGuard`, `PermissionGuard`, `DryRunGuard`, `ConfirmationGuard`, and `AuditGuard`.
- `AuditLog` contract, `DatabaseAuditLog` adapter, and `NullAuditLog` adapter exist.
- `AbstractCommand` contains the guard loop and post-execution audit call (`lib/console/AbstractCommand.php:33-106`).

What prevents completion:

- **No guard is ever attached to a command.** Searches outside tests found no `setGuards()` call in `lib/console/Command/`, `bin/scriptlog`, or `ServiceFactory`. The six guards are instantiated only in `tests/unit/Console/GuardTest.php`. `ServiceFactory` imports guard and audit classes (lines 7-18), but never constructs them.
- As a result, `tbl_cli_audit_log` is created by the migration and installer but is never populated during normal CLI use.
- `EnvironmentGuard` never enforces the production acknowledgement requirement, despite Section 20 claiming it does.
- `PermissionGuard` never enforces an OS-user allow-list.
- `ConfirmationGuard` never runs, so destructive commands rely only on ad hoc `--force` checks inside their handlers.
- `SapiGuard` is not attached, though the entry point performs an equivalent inline check.
- Hidden prompts are absent, so the Section 20 row allowing a hidden prompt or `--password-file` is only half implemented.
- `ConfirmationGuard` prompts without hiding input, and even that prompt is unreachable because the guard is not wired.
- Section 29 line 1433 still says the audit migration is pending, even though the migration file exists, showing the security sign-off text is stale.
- `install/migrate-cli-audit-log.php` does not follow the plan's stated `INFORMATION_SCHEMA` check-then-apply pattern and lacks a migration descriptor for rollback tracking.

---

## 7. Why has Section 21 (Accessibility and Terminal UX) not been completed correctly and accurately?

**Answer (initial audit; prompt, confirmation, verbosity, and terminal gaps are resolved as noted in the update below):** Section 21 is marked `IN PROGRESS`. Most presentation features work, but the interactive prompt and confirmation requirements are missing, and terminal behavior on Windows and verbose output handling are incomplete.

**Update (21 December 2026):** Interactive confirmations are active for destructive commands, `--no-interaction` fails closed with exit code 3, hidden prompts exist with the documented Windows limitation, verbose flags now handle clustered and long forms, Windows terminal capability fallback is implemented, and plan Section 21 status is `COMPLETE`. See the Resolution Update for verification.

What works:

- `Output` supports plain text, JSON, and plain modes, and status prefixes (`OK`, `INFO`, `WARN`, `ERROR`) are always present.
- `NO_COLOR`, `TERM=dumb`, non-TTY output, `--no-ansi`, and `--plain` disable decoration.
- Tables use `mb_strwidth()` and respect terminal width when stdout is a TTY.
- `--json` and `--format=json` emit a versioned document; errors stay in that document when JSON is active and otherwise go to STDERR.
- Help lists commands alphabetically, `list` aliases `help`, `<command> --help` shows command usage, and unknown commands offer a `levenshtein()` suggestion.
- Exit codes 0, 1, 2, 3, and 69 are printed in the main help text.

What is incomplete:

- **No interactive confirmations exist.** `ConfirmationGuard` is implemented but never attached, so `--no-interaction` has no practical effect. For example, `post:delete 1` fails with a usage error asking for `--force` (exit 2), rather than prompting or using the guard's confirmation message and exit 3.
- **No hidden password prompts exist.** All password-bearing commands require password files, so the accessibility and security expectations around prompts are only partially met.
- **`--no-interaction` is parsed but effectively unused.** `Input::isInteractive()` exists (`lib/console/Input.php:177`) and `ConfirmationGuard` checks it, but no active code path reaches either check for registered commands.
- **Verbose flags are inconsistent with the plan.** `Output::fromEnvironment()` checks only the literal `-v` token (line 85). `-vv` and `--verbose=2` do not enable debug output; only `-v` does. The plan and docs describe `-v`/`-vv` and `--verbose` behavior.
- **Windows terminal behavior is not handled.** There is no Windows ANSI/VT capability check or legacy-console fallback beyond manual `--no-ansi`/`--plain`.
- **Stale status text:** Section 21 says prompts are pending with Phase 2, while Phase 2 is marked complete.

---

## Additional Observations

- `bin/scriptlog` registers 39 commands; `help` is handled by `Application` rather than the registry. The command tree matches the MVP portion of Section 6 except for the absent `make:*` scaffold commands.
- `docs/dev-docs/CLI_USAGE.md` line 232 says hidden prompts are available "where supported", but no implementation supports them. Its `--no-interaction` description also implies global fail-closed behavior that is not enforced outside the unwired `ConfirmationGuard`.
- `composer phpstan`, `composer psalm`, and `composer compat` were not run during the initial review. Only the Console PHPUnit subset and CLI smoke calls were executed.
- The report is based on the current working tree; no source files were modified during the initial review.
- **Update (21 December 2026):** `docs/dev-docs/CLI_USAGE.md` now describes the implemented prompt behavior, guard chain, audit sink limits, verbosity flags, and Windows invocation. `composer phpstan` passed along with the full PHPUnit suite during the follow-up; `composer compat` and `composer psalm` still report pre-existing findings elsewhere in this target repository. The initial observation about unwired guards no longer applies.

## Recommended Follow-Up

All five recommendations below were implemented in the follow-up; the remaining caveats are listed in the Resolution Update.

1. **Resolved:** Wire `EnvironmentGuard`, `PermissionGuard`, `ConfirmationGuard`, `DryRunGuard`, `SapiGuard`, and `AuditGuard` into the real command construction path in `bin/scriptlog` or `ServiceFactory`, with read-only commands receiving only the guards they need. (`GuardFactory` is now used for all 39 commands.)
2. **Resolved:** Implement `PasswordSource` with hidden POSIX input and a documented non-echoing fallback, then update `user:create`, `user:reset-password`, and `install` to use it when a password file is not supplied. (Windows interactive prompts refuse and direct users to secret files.)
3. **Resolved:** Add both new tables to `lib/core/Db.php::$knownTables` and update `AGENTS.md`, `DEVELOPER_GUIDE.md`, and `DATABASE_SCHEMA_GUIDE.md` to 26 tables.
4. **Resolved:** Add Windows-specific terminal capability handling and either Windows wrappers or explicit documentation of the `php bin\scriptlog` invocation; add cross-platform CI jobs. (Wrappers remain deferred with Section 18; the invocation is documented and the cross-platform CI job exists.)
5. **Resolved:** Reconcile the plan statuses in Sections 1, 20, 21, and 29 with the actual implemented state, and fix verbose flag handling for `-vv` and `--verbose`.
