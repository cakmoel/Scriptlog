#!/usr/bin/env node
/**
 * Prepare one Playwright installer target.
 *
 * The installer suite needs two independent application copies served at
 * different base paths:
 *
 *   root  -> .playwright-installer/root        served at /          (:8097)
 *   sub   -> .playwright-installer/sub/weblog  served at /weblog/   (:8098)
 *
 * For the requested target this script:
 *
 *   1. copies the working tree into the scratch directory (rsync when
 *      available, a filtered fs.cpSync otherwise), skipping .git, node_modules,
 *      test tooling and other non-runtime directories;
 *   2. removes config.php, .env, .htaccess and runtime state so the copy is an
 *      uninstalled drop - the same state as a fresh upload to a web host;
 *   3. drops and recreates the target database.
 *
 * The copy is recreated on every run on purpose: the suite must exercise the
 * code currently checked out, not a stale snapshot from an earlier run.
 *
 * Usage: node e2e/installer/prepare.mjs <root|sub>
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
 * Files/directories removed after the copy so the tree looks uninstalled.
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

const TARGETS = {
  root: {
    appRoot: path.join(scratchRoot, 'root'),
    database: 'blogware_e2e_install_root',
  },
  sub: {
    appRoot: path.join(scratchRoot, 'sub', 'weblog'),
    database: 'blogware_e2e_install_sub',
  },
};

const targetName = (process.argv[2] || '').trim();

if (!Object.prototype.hasOwnProperty.call(TARGETS, targetName)) {
  console.error(`prepare: expected target "root" or "sub", got "${targetName}".`);
  process.exit(1);
}

const target = TARGETS[targetName];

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

console.log(`prepare: building ${targetName} install copy at ${target.appRoot}`);

fs.mkdirSync(target.appRoot, { recursive: true });

if (!copyWithRsync(target.appRoot)) {
  console.log('prepare: rsync unavailable, falling back to a Node copy.');
  copyWithNode(target.appRoot);
}

for (const relative of UNINSTALLED_PATHS) {
  fs.rmSync(path.join(target.appRoot, relative), { force: true, recursive: true });
}

for (const relative of RUNTIME_PATHS) {
  emptyDirectory(path.join(target.appRoot, relative));
}

const php = process.env.SCRIPTLOG_E2E_PHP || 'php';
const resetResult = spawnSync(php, [path.join(scriptDir, 'reset-db.php'), target.database], {
  stdio: 'inherit',
  env: process.env,
});

if (resetResult.error) {
  console.error(`prepare: could not run ${php}: ${resetResult.error.message}`);
  process.exit(1);
}

if (resetResult.status !== 0) {
  process.exit(resetResult.status || 1);
}

console.log(`prepare: ${targetName} target ready (database ${target.database}).`);
