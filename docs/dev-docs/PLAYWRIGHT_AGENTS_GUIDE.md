# Playwright Test Agents Guide - Scriptlog

**Version:** 2.0.0 | **Last Updated:** December 2026 | **Playwright:** ^1.63.0 (`@playwright/test` in the root `package.json`)

> This guide covers the agentic E2E workflow only: the planner, generator, and healer agents.
> For PHPUnit, PHPStan, and general CI, see [TESTING_GUIDE.md](TESTING_GUIDE.md).
> For routes, architecture, and the test account, see `AGENTS.md` and [DEVELOPER_GUIDE.md](DEVELOPER_GUIDE.md).

## Contents

1. [The three agents](#1-the-three-agents)
2. [Setup](#2-setup)
3. [Repository layout and conventions](#3-repository-layout-and-conventions)
4. [Planner workflow](#4-planner-workflow)
5. [Generator workflow](#5-generator-workflow)
6. [Healer workflow](#6-healer-workflow)
7. [Running the suites](#7-running-the-suites)
8. [Harness rules](#8-harness-rules)
9. [CI](#9-ci)
10. [Further reading](#10-further-reading)

---

## 1. The three agents

Playwright ships three test agents. You can use them independently or chain them: the planner writes a plan, the generator turns the plan into a test, and the healer fixes a failing test. Working in that order grows test coverage from a written request.

| Agent | Input | Output | Role |
|-------|-------|--------|------|
| planner | A clear request, the seed test (`e2e/seed.spec.ts`), and an optional product requirements document | A Markdown plan in `specs/` | Explores the app and writes a precise, human-readable test plan |
| generator | An approved Markdown plan from `specs/` | An executable spec in `e2e/` | Turns the plan into Playwright tests and checks selectors and assertions against the running app |
| healer | The name of a failing test | A passing test, or a skipped test when the feature itself is broken | Replays the failing steps, inspects the current UI, patches the locator, wait, or data, and re-runs until the test passes or a guardrail stops it |

The agents hand off work through files. The plan lives in `specs/`, the test lives in `e2e/`, and the healer writes fixes back to the same `.spec` file. Commit each plan and its generated test together.

---

## 2. Setup

### 2.1 Agent definitions

Agent definitions are versioned bundles of instructions and tool permissions. Regenerate them whenever Playwright is upgraded:

```bash
npx playwright init-agents --loop=opencode
```

Options:

| Flag | Purpose |
|------|---------|
| `--loop <provider>` | Agentic loop provider. Choices: `claude`, `codex`, `copilot`, `opencode`, `vscode`, `vscode-legacy`. |
| `-c, --config <file>` | Configuration file used to find the seed test's project. |
| `--project <project>` | Project used for the seed test. |
| `--prompts` | Include prompts in the generated definitions. |

The definitions are committed in this repository:

- `opencode.json` registers three subagents: `playwright-test-planner`, `playwright-test-generator`, and `playwright-test-healer`.
- `.opencode/prompts/` contains the prompt file for each agent.
- The `playwright-test` MCP server, started with `npx playwright run-test-mcp-server`, provides the browser and test tools the agents call.

Review the diff before committing regenerated definitions.

### 2.2 Seed test

`e2e/seed.spec.ts` is a minimal stub. The planner runs it first, so global setup, project dependencies, fixtures, and hooks execute before exploration starts.

---

## 3. Repository layout and conventions

| Item | In this repository | Note |
|------|--------------------|------|
| Test directory | `e2e/` | `testDir: './e2e'` in the configs; `tests/` is used by PHPUnit |
| Test plans | `specs/` | 23 plans plus a stub `README.md` |
| Seed test | `e2e/seed.spec.ts` | Used by the planner |
| Theme suites | `e2e/tastybites/`, `e2e/restoblog/` | Each theme suite has its own config and fixtures |

### 3.1 Playwright configs

The repository has six configs. Use the one that matches the suite you are working on.

| Config | Scope |
|--------|-------|
| `playwright.config.ts` | Default suite. Playwright checks `.ts` before `.js`, so a bare `npx playwright test` uses this config. |
| `playwright.config.js` | JavaScript variant of the default config. Pass it explicitly with `--config` if you need it. |
| `playwright.tastybites.config.ts` | TastyBites theme suite. Global setup flips `tbl_themes`. |
| `playwright.restoblog.config.js` | RestoBlog theme suite. Global setup flips `tbl_themes`. |
| `playwright.installer.config.ts` | Installer suite, with two throw-away application copies on ports 8097 and 8098. |
| `playwright.dispatcher-misconfig.config.ts` | Dispatcher misconfiguration suite on port 8096. |

---

## 4. Planner workflow

Prompt pattern: state the scenario, point at the seed, and attach a product requirements document if one exists.

> "Generate a plan for guest checkout."

Include `e2e/seed.spec.ts` in context, or mention the file name.

The planner runs the seed, explores the application, and writes a plan such as `specs/<feature>.md`. A useful plan contains:

- purpose and key files under test
- URL formats
- datasets and fixtures
- step-by-step scenarios with expected outcomes
- security, accessibility, and responsive expectations
- failure and recovery scenarios
- console and network expectations

Repo-specific inputs to give the planner:

- Test account: `administrator` / `4dMin(*)^` (see `AGENTS.md`), or the E2E credentials in `e2e/.env` (see `e2e/.env.example`; never commit real passwords).
- Target config: default, TastyBites, or RestoBlog.
- Permalink mode.
- Route table from `AGENTS.md`. The Dispatcher owns 404 handling through `validateContentExists()`, so plans should assert 404 responses at the HTTP level, never in template output. A slug mismatch also returns 404.

Reference example: `specs/posts.md` declares `Bootstrap: e2e/seed.spec.ts` and documents purpose, URL formats, fixtures, expected behaviours, and failure scenarios. New plans should follow that shape.

---

## 5. Generator workflow

Prompt pattern: point at the approved plan.

> "Generate tests from `specs/<feature>.md`."

Include the file in context or mention its name. The generator performs the scenarios live, verifies selectors and assertions against the running app, and writes the spec:

- Default suite: `e2e/<feature>.spec.ts`
- TastyBites suite: `e2e/tastybites/tb-*.spec.ts`
- RestoBlog suite: `e2e/restoblog/rb-*.spec.js`

Generated tests may contain errors at first. That is expected, and the healer fixes them.

---

## 6. Healer workflow

Prompt pattern: give the failing test name.

> "Heal `e2e/theme-protected.spec.ts`."

The healer replays the failing steps, inspects the current UI for equivalent elements and flows, and proposes a patch: a locator update, a wait adjustment, or a data fix. It re-runs the test until it passes. If the healer decides the feature itself is broken, it leaves the test skipped. Treat a skipped test as a bug report, not as a pass.

---

## 7. Running the suites

From the repository root:

```bash
npm run test:e2e                       # default suite, all configured browsers
npm run test:e2e:chromium              # default suite, Chromium only (fast loop)
npm run test:e2e:tb                   # TastyBites suite
npm run test:e2e:tb:chromium          # TastyBites suite, Chromium only
npm run test:e2e:tb:typecheck         # tsc --noEmit for the TypeScript suite
npm run test:e2e:install              # installer suite
npm run test:e2e:dispatcher-misconfig # dispatcher misconfiguration suite
npm run test:e2e:report               # open the last HTML report
```

Direct Playwright equivalents:

```bash
npx playwright test --project=chromium
npx playwright test --config=playwright.tastybites.config.ts --project=chromium
npx playwright test --config=playwright.restoblog.config.js
```

---

## 8. Harness rules

These constraints keep runs reproducible.

1. **Server and base URL.** The default and theme suites target `http://127.0.0.1:8099` and start the PHP built-in server with `e2e/router.php` (`reuseExistingServer: !process.env.CI`). The installer and dispatcher-misconfig suites start their own servers on ports 8097, 8098, and 8096 with `reuseExistingServer: false`.
2. **One run at a time.** Every config sets `workers: 1`. The suites share one development server, one E2E database, and a file-backed unlock rate limiter, and the theme suites flip `tbl_themes`. Parallel or overlapping runs give non-deterministic results. Never run two configs at the same time.
3. **Config scoping.** The default config ignores `**/tastybites/**`, `**/restoblog/**`, `**/installer/**`, and `**/dispatcher-misconfig/**`. RestoBlog is a premium theme, so its suite needs an active license and theme seed in the E2E database. Without them, every page falls back to the `blog` theme (see `TROUBLESHOOTING.md`, issue 42).
4. **CSRF.** Admin form tokens are single-use and expire after about 10 minutes. Missing, replayed, or double-submitted tokens get HTTP 400. Unknown extra POST fields get HTTP 413. Tests must fetch a fresh token for every submission.
5. **Authentication and authorization.** Unauthenticated admin access redirects to `admin/login.php`. An authenticated user without the required role gets 403. Login-gated scenarios need an administrator fixture; lower-privilege RBAC scenarios are skipped when no such fixture exists (see `specs/posts.md`).
6. **Test data.** Run against the dedicated E2E database (`blogware_e2e`), never a production database. Credentials come from `e2e/.env` or the per-run ephemeral fallback described in `e2e/.env.example`.
7. **Commits.** Use one Conventional Commit per plan and generated test, for example `test(e2e): add checkout specs` (`git add -A && git commit -m "type(scope): description"`).

---

## 9. CI

`.github/workflows/playwright.yml` runs on pushes and pull requests to `main` or `master`. It starts a MariaDB service, imports `e2e/blogware_e2e.sql`, copies `e2e/config.ci.php` to `config.php`, runs the default suite, and then runs the installer suite. The HTML report is uploaded as an artifact.

The agents are development tools and are not run in CI.

---

## 10. Further reading

- `plan/THEME_REMEDIATION_PLAN.md`: theme-specific planner, generator, and healer breakdown.
- `plan/TASTYBITES_E2E_TEST_PLAN.md`: TastyBites suite plan.
- [TESTING_GUIDE.md](TESTING_GUIDE.md): PHPUnit, PHPStan, smoke tests, BATS, and CI.
- [DEVELOPER_GUIDE.md](DEVELOPER_GUIDE.md): Section 25 covers search architecture, which is useful for search specs.
- `e2e/installer/README.md` and `e2e/dispatcher-misconfig/README.md`: suite-specific setup.
