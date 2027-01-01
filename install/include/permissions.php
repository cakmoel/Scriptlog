<?php

/**
 * File permissions.php
 *
 * Automatic permission preparation for the installer and runtime directories.
 *
 * The production ZIP ships canonical writable directories with mode 775. On
 * hosts where extraction, upload, or PHP execution use different users, the
 * installer attempts a safe repair limited to 0755/0775 and reports failures
 * with actionable guidance. It never applies world-writable (0777) modes.
 *
 * @category Installation file permissions.php
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 * @since    Since Release 1.17.0
 */

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * Canonical writable runtime directories.
 *
 * Keep this list in sync with RUNTIME_DIRS in build-release.sh. Paths are
 * relative to the application root and use forward slashes.
 *
 * @return string[]
 */
function installer_runtime_directories()
{
    return array(
        'admin/plugins',
        'public/cache',
        'public/cache/rate_limit',
        'public/log',
        'public/log/unlock_attempts',
        'public/files',
        'public/files/pictures',
        'public/files/pictures/large',
        'public/files/pictures/medium',
        'public/files/pictures/small',
        'public/files/audio',
        'public/files/video',
        'public/files/docs',
        'public/files/cache',
        'public/files/cache/dotenv',
        'public/files/cache/htmlpurifier',
        'public/files/cache/sanitize',
        'public/files/cache/scheduled',
        'public/files/cache/sessions',
        'public/files/cache/translations',
        'public/themes',
    );
}

/**
 * Whether a relative path is a canonical writable directory.
 *
 * Canonical runtime directories plus the application root (".") and the
 * installer folder ("install") are group-writable (0775): the installer
 * needs write access to the root for config.php/.env and to the installer
 * folder for purging install/index.php. All other directories are 0755.
 *
 * @param string $relative Relative directory path.
 * @return bool True if the directory is canonical writable (mode 0775).
 */
function installer_is_writable_relative($relative)
{
    return in_array($relative, installer_runtime_directories(), true)
        || $relative === '.'
        || $relative === 'install';
}

/**
 * Prepare a list of directories relative to an application root.
 *
 * Missing directories are created. Every directory is normalized to its
 * target mode (0755, or 0775 for canonical runtime directories plus the
 * application root and the installer folder). No directory is ever set to
 * 0777.
 *
 * @param string   $baseDir        Absolute application root path.
 * @param string[] $relativePaths  Relative directory paths; "." is baseDir.
 * @return array{base:string,created:string[],repaired:string[],ok:string[],failed:string[]}
 */
function installer_prepare_directories($baseDir, array $relativePaths)
{
    $base = rtrim((string) $baseDir, '/\\');
    $result = array(
        'base' => $base,
        'created' => array(),
        'repaired' => array(),
        'ok' => array(),
        'failed' => array(),
    );

    if ($base === '' || !is_dir($base)) {
        $result['failed'] = array_values($relativePaths);
        return $result;
    }

    foreach ($relativePaths as $relative) {
        $relative = (string) $relative;
        $path = $relative === '.'
            ? $base
            : $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);

        // Canonical runtime directories plus the application root and the
        // installer folder are group-writable (0775); every other directory
        // is 0755. Never use 0777.
        $targetMode = installer_is_writable_relative($relative) ? 0775 : 0755;

        $created = false;
        if (!is_dir($path)) {
            if (!@mkdir($path, $targetMode, true) && !is_dir($path)) {
                $result['failed'][] = $relative;
                continue;
            }
            $created = true;
        }

        $isWindows = (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN');

        $changed = false;
        $perms = @fileperms($path);
        if (!$isWindows && ($perms === false || ($perms & 0777) !== $targetMode)) {
            @chmod($path, $targetMode);
            $changed = true;
            clearstatcache(true, $path);
        }

        $perms = @fileperms($path);
        if ($isWindows) {
            // On Windows, chmod() cannot set Unix-style mode bits (0775/0755).
            // Writability is governed by NTFS ACLs, so rely on is_writable()
            // instead of the Unix permission-bit comparison.
            if (!is_dir($path) || !is_writable($path)) {
                $result['failed'][] = $relative;
                continue;
            }
        } else {
            if (!is_dir($path) || !is_writable($path)
                || $perms === false || ($perms & 0777) !== $targetMode
            ) {
                $result['failed'][] = $relative;
                continue;
            }
        }

        if ($created) {
            $result['created'][] = $relative;
            continue;
        }

        if ($changed) {
            $result['repaired'][] = $relative;
        } else {
            $result['ok'][] = $relative;
        }
    }

    return $result;
}

/**
 * Prepare the canonical runtime directories under an application root.
 *
 * @param string $baseDir Absolute application root path.
 * @return array{base:string,created:string[],repaired:string[],ok:string[],failed:string[]}
 */
function installer_prepare_runtime_directories($baseDir)
{
    return installer_prepare_directories($baseDir, installer_runtime_directories());
}

/**
 * Prepare runtime directories plus the application root and installer folder.
 *
 * The application root is needed to write config.php/.env and the installer
 * directory is needed to purge install/index.php after setup completes.
 *
 * @param string $baseDir Absolute application root path.
 * @return array{base:string,created:string[],repaired:string[],ok:string[],failed:string[]}
 */
function installer_prepare_application_permissions($baseDir)
{
    $paths = array_merge(array('.', 'install'), installer_runtime_directories());
    return installer_prepare_directories($baseDir, $paths);
}
