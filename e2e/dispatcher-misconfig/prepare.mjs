#!/usr/bin/env node
/**
 * Prepare the dispatcher-misconfiguration Playwright fixture.
 *
 * This reproduces the production failure mode where `config.php` exists but the
 * configured database/prefix does not contain an initialized Scriptlog schema.
 * The app must fail closed with the self-contained 503 dispatcher-unavailable
 * page (not a redirect loop / fatal).
 *
 * The script:
 *   1. copies the working tree into .playwright-installer/dispatcher-misconfig
 *      (rsync when available, filtered fs.cpSync otherwise), excluding VCS,
 *      tests, node_modules and other non-runtime directories;
 *   2. removes runtime state and any copied config/.env so the copy is clean;
 *   3. writes a deliberately mismatched config.php + .env that point at an
 *      existing but EMPTY database/prefix;
 *   4. drops and recreates that empty database.
 *
 * The copy is recreated on every run so the spec exercises the checked-out code.
 *
 * Usage: node e2e/dispatcher-misconfig/prepare.mjs
 *
 * @category E2E Fixture
 * @package  Scriptlog
 * @license  MIT
 */

import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const scriptDir = path.dirname(fileURLToPath(import.meta.url));
const repoRoot = path.resolve(scriptDir, '..', '..');
const scratchRoot = path.join(repoRoot, '.playwright-installer');
const appRoot = path.join(scratchRoot, 'dispatcher-misconfig');

const DB_HOST = process.env.SCRIPTLOG_E2E_DB_HOST || '127.0.0.1';
const DB_PORT = process.env.SCRIPTLOG_E2E_DB_PORT || '3306';
const DB_USER = process.env.SCRIPTLOG_E2E_DB_USER || 'blogwareuser';
const DB_PASS = process.env.SCRIPTLOG_E2E_DB_PASS || 'userblogware';
const DB_NAME = process.env.SCRIPTLOG_E2E_DB_MISCONFIG_NAME || 'blogware_e2e_dispatcher_misconfig';
const DB_PREFIX = process.env.SCRIPTLOG_E2E_DB_MISCONFIG_PREFIX || 'mis_';
const APP_URL = process.env.SCRIPTLOG_E2E_MISCONFIG_BASE_URL || 'http://127.0.0.1:8096';
const PHP_BIN = process.env.SCRIPTLOG_E2E_PHP || 'php';

/**
 * Entries that are never part of a deployed install.
 */
const EXCLUDED_TOP_LEVEL = [
  '.git',
  '.gitattributes',
  '.github',
  '.playwright-installer',
  '.aider.tags.cache.v4',
  'node_modules',
  'playwright-report',
  'test-results',
  'codecity',
  'vendor-bin',
  'socrates-blade',
  'experiment',
  'build',
  'profiling',
  'report',
  'legacy',
  'docs',
  'tests',
  'specs',
  'e2e',
  'plan',
  'tmp',
];

/**
 * Files removed after the copy so we can write a controlled misconfigured pair.
 */
const UNINSTALLED_PATHS = ['config.php', '.env', '.htaccess'];

/**
 * Runtime state cleared after the copy.
 */
const RUNTIME_PATHS = [
  'public/cache',
  'public/log',
  'public/files/cache/sessions',
];

/**
 * Copy the working tree with rsync when it is installed.
 *
 * @param {string} destination Absolute destination directory.
 * @returns {boolean} True when rsync performed the copy.
 */
function copyWithRsync(destination) {
  const args = ['-a', '--delete'];

  for (const entry of EXCLUDED_TOP_LEVEL) {
    args.push(`--exclude=/${entry}`);
  }

  args.push(
    '--exclude=/config.php',
    '--exclude=/.env',
    '--exclude=/.htaccess',
    '--exclude=/public/cache/*',
    '--exclude=/public/log/*',
    '--exclude=/public/files/cache/sessions/*',
  );

  args.push(`${repoRoot}/`, `${destination}/`);

  const result = spawnSync('rsync', args, { stdio: 'inherit' });

  if (result.error) {
    return false;
  }

  if (result.status !== 0) {
    console.error('prepare: rsync failed.');
    process.exit(1);
  }

  return true;
}

/**
 * Recursive copy fallback for hosts without rsync.
 *
 * @param {string} destination Absolute destination directory.
 * @returns {void}
 */
function copyWithNode(destination) {
  const excluded = new Set(EXCLUDED_TOP_LEVEL);

  fs.rmSync(destination, { recursive: true, force: true });

  fs.cpSync(repoRoot, destination, {
    recursive: true,
    dereference: false,
    filter(source) {
      const relative = path.relative(repoRoot, source);

      if (relative === '') {
        return true;
      }

      const normalized = relative.split(path.sep).join('/');
      const segments = normalized.split('/');

      if (excluded.has(segments[0])) {
        return false;
      }

      if (normalized === 'config.php' || normalized === '.env' || normalized === '.htaccess') {
        return false;
      }

      if (
        normalized.startsWith('public/cache/') ||
        normalized.startsWith('public/log/') ||
        normalized.startsWith('public/files/cache/sessions/')
      ) {
        return false;
      }

      return true;
    },
  });
}

/**
 * Empty a directory but keep the directory itself.
 *
 * @param {string} directory Absolute directory path.
 * @returns {void}
 */
function emptyDirectory(directory) {
  if (!fs.existsSync(directory)) {
    return;
  }

  for (const entry of fs.readdirSync(directory)) {
    if (entry === '.gitkeep' || entry === '.gitignore' || entry === 'index.html') {
      continue;
    }

    fs.rmSync(path.join(directory, entry), { recursive: true, force: true });
  }
}

/**
 * Quote a PHP single-quoted string literal value.
 *
 * @param {string} value Raw value.
 * @returns {string} Escaped PHP string body.
 */
function phpQuote(value) {
  return String(value).replace(/\\/g, '\\\\').replace(/'/g, "\\'");
}

console.log(`prepare: building dispatcher-misconfig copy at ${appRoot}`);

fs.mkdirSync(appRoot, { recursive: true });

if (!copyWithRsync(appRoot)) {
  console.log('prepare: rsync unavailable, falling back to a Node copy.');
  copyWithNode(appRoot);
}

for (const relative of UNINSTALLED_PATHS) {
  fs.rmSync(path.join(appRoot, relative), { force: true, recursive: true });
}

for (const relative of RUNTIME_PATHS) {
  emptyDirectory(path.join(appRoot, relative));
}

const configPhp = `<?php
// E2E fixture: intentionally points at an EMPTY database/prefix so bootstrap
// cannot initialize the dispatcher. Used only by the dispatcher-misconfig
// Playwright suite; never a production configuration.
return [

    'db' => [

        'host' => '${phpQuote(DB_HOST)}',
        'user' => '${phpQuote(DB_USER)}',
        'pass' => '${phpQuote(DB_PASS)}',
        'name' => '${phpQuote(DB_NAME)}',
        'port' => '${phpQuote(DB_PORT)}',
        'prefix' => '${phpQuote(DB_PREFIX)}'
    ],

    'app' => [

        'url'   => '${phpQuote(APP_URL)}',
        'email' => 'admin@blogware.site',
        'key'   => 'F5R5TE-WL7VSG-KKAZRH-377C04',
        'defuse_key' => 'lib/utility/.lts/lts.php'
    ],

    'mail' => [
        'smtp' => [
            'host' => '',
            'port' => 587,
            'encryption' => 'tls',
            'username' => '',
            'password' => '',
        ],
        'from' => [
            'email' => 'noreply@blogware.site',
            'name' => 'Blogware'
        ]
    ],

    'os' => [

        'system_software' => 'Linux',
        'distrib_name'    => 'Ubuntu'
    ],

    'api' => [
        'allowed_origins' => ''
    ],

];
`;

const envFile = `# E2E fixture: intentionally mismatched/empty-schema DB for dispatcher-misconfig suite.
DB_HOST=${DB_HOST}
DB_USER=${DB_USER}
DB_PASS=${DB_PASS}
DB_NAME=${DB_NAME}
DB_PORT=${DB_PORT}
DB_PREFIX=${DB_PREFIX}
APP_URL=${APP_URL}
APP_KEY=F5R5TE-WL7VSG-KKAZRH-377C04
APP_EMAIL=admin@blogware.site
APP_ENV=local
DEFUSE_KEY_PATH=lib/utility/.lts/lts.php
`;

fs.writeFileSync(path.join(appRoot, 'config.php'), configPhp, { mode: 0o644 });
fs.writeFileSync(path.join(appRoot, '.env'), envFile, { mode: 0o644 });

// Playwright's webServer readiness check treats only 200-403 as "ready".
// Every application request in this fixture deliberately answers 503, so the
// check must target a plain static file instead of the front controller.
fs.writeFileSync(path.join(appRoot, 'e2e-health.txt'), 'ok\n', { mode: 0o644 });

const reset = spawnSync(PHP_BIN, [path.join(repoRoot, 'e2e', 'installer', 'reset-db.php'), DB_NAME], {
  stdio: 'inherit',
  env: {
    ...process.env,
    SCRIPTLOG_E2E_DB_HOST: DB_HOST,
    SCRIPTLOG_E2E_DB_PORT: DB_PORT,
    SCRIPTLOG_E2E_DB_USER: DB_USER,
    SCRIPTLOG_E2E_DB_PASS: DB_PASS,
  },
});

if (reset.status !== 0) {
  console.error('prepare: database reset failed.');
  process.exit(reset.status ?? 1);
}

console.log(`prepare: ${DB_NAME} is empty and config points at prefix "${DB_PREFIX}" (no schema).`);
