<?php

namespace Scriptlog\Console\Adapter;

use Scriptlog\Console\Contract\CacheGateway;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Filesystem cache gateway.
 *
 * Clears page, translation, scheduled and rate-limit cache files under
 * confined, allow-listed directories. `public/log/` is never touched. Every
 * target path is canonicalised with `realpath()` and verified to live inside
 * its allow-listed base directory before any file is removed.
 *
 * @psalm-api
 */
final class FileCacheGateway implements CacheGateway
{
    /** @var array<string,string> Cache family => base directory */
    private $families = array();

    /**
     * @param string $appRoot Application root path
     */
    public function __construct(string $appRoot)
    {
        $this->families = array(
            'page' => rtrim($appRoot, '\\/') . '/public/cache/',
            'translation' => rtrim($appRoot, '\\/') . '/public/files/cache/translations/',
            'scheduled' => rtrim($appRoot, '\\/') . '/public/files/cache/scheduled/',
            'rate-limit' => rtrim($appRoot, '\\/') . '/public/cache/rate_limit/',
        );
    }

    /**
     * @return array<int, string>
     */
    public function clear(string $cache = 'all'): array
    {
        $families = $this->resolveFamilies($cache);
        $cleared = array();

        foreach ($families as $base) {
            if (!is_dir($base)) {
                continue;
            }
            $iterator = new \DirectoryIterator($base);
            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->isDot() || $this->isProtected($file->getFilename())) {
                    continue;
                }
                $path = $file->getPathname();
                if ($this->isInside($path, $base) && @unlink($path) === true) {
                    $cleared[] = $path;
                }
            }
        }

        return $cleared;
    }

    /**
     * @return array<int, string>
     */
    public function dryRun(string $cache = 'all'): array
    {
        $families = $this->resolveFamilies($cache);
        $candidates = array();

        foreach ($families as $base) {
            if (!is_dir($base)) {
                continue;
            }
            $iterator = new \DirectoryIterator($base);
            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->isDot() || $this->isProtected($file->getFilename())) {
                    continue;
                }
                $path = $file->getPathname();
                if ($this->isInside($path, $base)) {
                    $candidates[] = $path;
                }
            }
        }

        sort($candidates);

        return $candidates;
    }

    /**
     * @param string $cache Cache family
     * @return array<string,string>
     * @throws \InvalidArgumentException
     */
    private function resolveFamilies(string $cache): array
    {
        $lower = strtolower($cache);

        if ($lower === 'all') {
            $all = $this->families;
            unset($all['rate-limit']);
            return $all;
        }

        if (isset($this->families[$lower])) {
            return array($lower => $this->families[$lower]);
        }

        throw new \InvalidArgumentException('Unknown cache family: ' . $cache);
    }

    /**
     * Whether a cache-directory entry must never be deleted or listed.
     *
     * Dotfiles include security guards such as `.htaccess`; directory index
     * and placeholder files are deployment assets rather than cache entries.
     *
     * @param string $filename Entry basename
     * @return bool
     */
    private function isProtected(string $filename): bool
    {
        if ($filename === '' || $filename[0] === '.') {
            return true;
        }

        return in_array(strtolower($filename), array('index.php', 'index.html'), true);
    }

    /**
     * Confirm that $path lives inside $base after canonicalisation.
     *
     * @param string $path Candidate file path
     * @param string $base Allow-listed base directory
     * @return bool
     */
    private function isInside(string $path, string $base): bool
    {
        $real = @realpath($path);
        $realBase = @realpath($base);
        if ($real === false || $realBase === false) {
            return false;
        }

        return strpos($real, rtrim($realBase, '\\/') . DIRECTORY_SEPARATOR) === 0;
    }
}
