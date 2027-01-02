<?php

/**
 * Enables the repository pre-commit hooks.
 *
 * Sets `git config core.hooksPath .githooks` when the repository has a
 * .githooks directory. Runs silently (exit code 0) when it does not,
 * so it is safe to call from a Composer post-install script.
 */

$projectRoot = dirname(__DIR__);

if (!is_dir($projectRoot . '/.githooks')) {
    exit(0);
}

chdir($projectRoot);
exec('git config core.hooksPath .githooks');
