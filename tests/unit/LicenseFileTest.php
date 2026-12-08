<?php

use PHPUnit\Framework\TestCase;

/**
 * LicenseFileTest - guards the repository's license metadata.
 *
 * GitHub detects every license-like file at the project root. Keeping a
 * single canonical license file prevents the repository from being reported
 * as dual-licensed when the files actually contain the same MIT text.
 */
class LicenseFileTest extends TestCase
{
    /**
     * Project root directory.
     */
    private const ROOT = __DIR__ . '/../..';

    /**
     * Cached result of the git availability probe.
     *
     * Null until probed, true when git can read this working tree.
     *
     * @var bool|null
     */
    private static $gitAvailable = null;

    /**
     * Filenames GitHub/licensee recognises as a root license document.
     */
    private const LICENSE_FILENAMES = [
        'LICENSE',
        'LICENSE.md',
        'LICENSE.txt',
        'license',
        'license.md',
        'license.txt',
        'LICENCE',
        'LICENCE.md',
        'LICENCE.txt',
        'licence',
        'licence.md',
        'licence.txt',
        'COPYING',
        'COPYING.md',
        'COPYING.txt',
    ];

    /**
     * The repository must expose exactly one root license document.
     */
    public function testRepositoryHasExactlyOneRootLicenseFile(): void
    {
        $found = [];

        foreach (self::LICENSE_FILENAMES as $filename) {
            if (!is_file(self::ROOT . '/' . $filename)) {
                continue;
            }

            // GitHub only sees tracked files. A git-ignored local copy (for
            // example license.txt matched by *.txt in .gitignore) is invisible
            // to license detection and must not count as a second license.
            if ($this->isIgnoredByGit($filename)) {
                continue;
            }

            $found[] = $filename;
        }

        $this->assertSame(
            ['LICENSE.md'],
            $found,
            'Expected exactly one canonical root license file (LICENSE.md).'
        );
    }

    /**
     * The canonical license document must still contain the MIT text.
     */
    public function testCanonicalLicenseFileContainsMitText(): void
    {
        $license = file_get_contents(self::ROOT . '/LICENSE.md');

        $this->assertIsString($license);
        $this->assertStringStartsWith('MIT License', $license);
        $this->assertStringContainsString(
            'Permission is hereby granted, free of charge, to any person obtaining a copy',
            $license
        );
        $this->assertStringContainsString(
            'THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND',
            $license
        );
    }

    /**
     * Determine whether git ignores a root license candidate.
     *
     * Returns false when git is unavailable (for example inside a source
     * archive), which keeps the strict filesystem scan as the fallback.
     *
     * @param string $filename License filename relative to the project root
     * @return bool
     */
    private function isIgnoredByGit(string $filename): bool
    {
        if (self::$gitAvailable === null) {
            self::$gitAvailable = $this->gitCanReadWorkingTree();
        }

        if (self::$gitAvailable === false) {
            return false;
        }

        $output = [];
        $exitCode = 1;

        @exec(
            'git -C ' . escapeshellarg(self::ROOT) . ' check-ignore -q -- ' . escapeshellarg($filename),
            $output,
            $exitCode
        );

        return $exitCode === 0;
    }

    /**
     * Probe whether git can read the project working tree.
     *
     * @return bool
     */
    private function gitCanReadWorkingTree(): bool
    {
        if (!function_exists('exec')) {
            return false;
        }

        $output = [];
        $exitCode = 1;

        @exec('git -C ' . escapeshellarg(self::ROOT) . ' rev-parse --is-inside-work-tree', $output, $exitCode);

        return $exitCode === 0 && isset($output[0]) && trim($output[0]) === 'true';
    }
}
