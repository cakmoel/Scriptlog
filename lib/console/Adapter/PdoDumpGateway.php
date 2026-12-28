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

    /**
     * {@inheritDoc}
     *
     * @see Scriptlog\Console\Contract\DbDumpGateway::dump()
     */
    public function dump(string $output, bool $gzip = false): array
    {
        $useGzip = $gzip || strtolower((string) pathinfo($output, PATHINFO_EXTENSION)) === 'gz';
        if ($useGzip && !function_exists('gzopen')) {
            throw new UnavailableException('Gzip output requires the zlib extension.');
        }
        $dir = dirname($output);
        if (!is_dir($dir)) {
            throw new UnavailableException('Output directory does not exist: ' . $dir);
        }
        $this->driver->dump($this->tables, $output, $useGzip);
        @chmod($output, 0600);
        return array('output' => $output, 'tables' => count($this->tables), 'driver' => $this->driver->describe());
    }

    /**
     * {@inheritDoc}
     *
     * @see Scriptlog\Console\Contract\DbDumpGateway::restore()
     */
    public function restore(string $file): array
    {
        $this->driver->restore($file);
        return array('file' => $file, 'driver' => $this->driver->describe());
    }

    /**
     * {@inheritDoc}
     *
     * @see Scriptlog\Console\Contract\DbDumpGateway::describe()
     */
    public function describe(): string
    {
        return $this->driver->describe();
    }
}
