<?php

namespace Scriptlog\Console\Adapter;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Contract\DbDumpGateway;
use Scriptlog\Console\Exception\UnavailableException;
use Scriptlog\Console\Service\DatabaseDumpDriver;

/**
 * Adapter exposing a DatabaseDumpDriver as DbDumpGateway.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Adapter
 * @license  MIT
 * @version  1.0
 */
final class PdoDumpGateway implements DbDumpGateway
{
    /** @var DatabaseDumpDriver */
    private $driver;

    /** @var array<int,string> */
    private $tables;

    /**
     * @param DatabaseDumpDriver $driver Dump driver
     * @param array<int,string> $tables Table names
     */
    public function __construct(DatabaseDumpDriver $driver, array $tables)
    {
        $this->driver = $driver;
        $this->tables = array_values($tables);
    }

    public function dump(string $output, bool $gzip = false): array
    {
        $dir = dirname($output);
        if (!is_dir($dir)) {
            throw new UnavailableException('Output directory does not exist: ' . $dir);
        }
        if ($gzip) {
            $this->dumpGzip($output, $dir);
        } else {
            $this->driver->dump($this->tables, $output);
            @chmod($output, 0600);
        }
        return array('output' => $output, 'tables' => count($this->tables), 'driver' => $this->driver->describe());
    }

    /**
     * @param string $output Final gzip path
     * @param string $dir Output directory
     * @return void
     */
    private function dumpGzip(string $output, string $dir): void
    {
        if (!function_exists('gzopen')) {
            throw new UnavailableException('Gzip support is not available in this PHP build.');
        }
        $tmpSql = tempnam($dir, '.scriptlog-dump-');
        $tmpGz = tempnam($dir, '.scriptlog-gz-');
        if ($tmpSql === false || $tmpGz === false) {
            if (is_string($tmpSql)) {
                @unlink($tmpSql);
            }
            if (is_string($tmpGz)) {
                @unlink($tmpGz);
            }
            throw new \RuntimeException('Cannot create temporary backup file in ' . $dir);
        }
        try {
            $this->driver->dump($this->tables, $tmpSql);
            $in = @fopen($tmpSql, 'rb');
            if ($in === false) {
                throw new \RuntimeException('Cannot read temporary dump file.');
            }
            $out = @gzopen($tmpGz, 'wb9');
            if ($out === false) {
                fclose($in);
                throw new \RuntimeException('Cannot open gzip output: ' . $output);
            }
            try {
                while (!feof($in)) {
                    $chunk = fread($in, 65536);
                    if ($chunk === false) {
                        throw new \RuntimeException('Failed to read temporary dump file.');
                    }
                    if ($chunk !== '' && gzwrite($out, $chunk) === false) {
                        throw new \RuntimeException('Failed to write gzip backup.');
                    }
                }
            } finally {
                fclose($in);
                gzclose($out);
            }
            if (!@rename($tmpGz, $output)) {
                throw new \RuntimeException('Cannot move gzip backup into place: ' . $output);
            }
        } finally {
            @unlink($tmpSql);
            if (is_file($tmpGz)) {
                @unlink($tmpGz);
            }
        }
    }

    public function restore(string $file): array
    {
        $this->driver->restore($file);
        return array('file' => $file, 'driver' => $this->driver->describe());
    }

    public function describe(): string
    {
        return $this->driver->describe();
    }
}
