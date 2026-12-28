<?php

namespace Scriptlog\Console\Service;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Exception\UnavailableException;
use Scriptlog\Console\Exception\UsageException;

/**
 * Headless installer service.
 *
 * Reuses installer functions from install/include/setup.php. The
 * write_config_file() function starts a PHP session as a documented side
 * effect; this service accepts that side effect explicitly.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Service
 * @license  MIT
 * @version  1.0
 */
class InstallService
{
    /** @var string */
    private $appRoot;

    /**
     * @param string $appRoot Application root path
     */
    public function __construct(string $appRoot)
    {
        $this->appRoot = rtrim($appRoot, DIRECTORY_SEPARATOR);
    }

    /**
     * Run headless installation.
     *
     * @param array<string, string> $options Install options
     * @param bool $dryRun Validate only, do not write
     * @return array{dry_run:bool,planned:array<string,mixed>,applied:array<int,string>}
     */
    public function install(array $options, bool $dryRun = false): array
    {
        $configPath = $this->appRoot . DIRECTORY_SEPARATOR . 'config.php';
        if (is_file($configPath)) {
            throw new \Scriptlog\Console\Exception\ConsoleException('config.php already exists. Remove or rename it before installing.', \Scriptlog\Console\ExitCode::FAILURE);
        }

        $this->requireSetupFiles();
        $normalized = $this->normalizeOptions($options);
        $this->validate($normalized, $dryRun);

        $planned = array(
            'db_host' => $normalized['db_host'],
            'db_name' => $normalized['db_name'],
            'db_user' => $normalized['db_user'],
            'db_port' => $normalized['db_port'],
            'admin_user' => $normalized['admin_user'],
            'admin_email' => $normalized['admin_email'],
            'app_url' => $normalized['app_url'],
            'prefix' => $normalized['prefix'],
        );

        if ($dryRun) {
            return array('dry_run' => true, 'planned' => $planned, 'applied' => array());
        }

        if (!function_exists('mysqli_connect') && !class_exists('mysqli')) {
            throw new UnavailableException('mysqli extension is required for installation.');
        }

        $link = $this->connect($normalized);
        $applied = array();

        try {
            if (!function_exists('installation_key')) {
                throw new UnavailableException('installation_key() is not available.');
            }
            $key = installation_key(32);
            $defuseKeyPath = $this->generateKeyPath();
            $planned['defuse_key_path'] = $defuseKeyPath;

            // Accept session side effect explicitly for write_config_file().
            if (session_status() === PHP_SESSION_NONE) {
                @session_start();
            }
            $_SESSION['install'] = true;
            $_SESSION['token'] = $key;

            if (!function_exists('install_database_table')) {
                throw new UnavailableException('install_database_table() is not available.');
            }
            install_database_table(
                $link,
                $normalized['protocol'],
                $normalized['server_host'],
                $normalized['admin_user'],
                $normalized['admin_pass'],
                $normalized['admin_email'],
                $key,
                $normalized['prefix'],
                'en',
                $defuseKeyPath,
                $normalized['db_host']
            );
            $applied[] = 'database_tables';

            if (!function_exists('write_config_file')) {
                throw new UnavailableException('write_config_file() is not available.');
            }
            $configResult = write_config_file(
                $normalized['protocol'],
                $normalized['server_host'],
                $normalized['db_host'],
                $normalized['db_pass'],
                $normalized['db_user'],
                $normalized['db_name'],
                $normalized['db_port'],
                $normalized['admin_email'],
                $key,
                false,
                $normalized['prefix'],
                $defuseKeyPath
            );
            if (!$configResult) {
                throw new \RuntimeException('Failed to create configuration files.');
            }
            $applied[] = 'config';

            if (!function_exists('generate_server_config')) {
                throw new UnavailableException('generate_server_config() is not available.');
            }
            $serverConfig = generate_server_config();
            $applied[] = 'server_config:' . $serverConfig;
        } finally {
            $link->close();
        }

        return array('dry_run' => false, 'planned' => $planned, 'applied' => $applied);
    }

    /**
     * @param array<string, string> $options
     * @return array<string, string>
     */
    private function normalizeOptions(array $options): array
    {
        $appUrl = trim((string) ($options['app_url'] ?? ''));
        $protocol = 'http';
        $serverHost = 'localhost';
        if ($appUrl !== '') {
            $parts = parse_url($appUrl);
            if (is_array($parts)) {
                $p = $parts['scheme'] ?? null;
                $h = $parts['host'] ?? null;
                if (is_string($p) && $p !== '') {
                    $protocol = strtolower($p);
                }
                if (is_string($h) && $h !== '') {
                    $serverHost = $h;
                }
                $portPart = $parts['port'] ?? null;
                if (is_int($portPart)) {
                    $serverHost .= ':' . (string) $portPart;
                }
            }
        }

        $prefix = trim((string) ($options['prefix'] ?? ''));
        if ($prefix === '') {
            $prefix = $this->defaultPrefix();
        }

        return array(
            'db_host' => trim((string) ($options['db_host'] ?? 'localhost')),
            'db_name' => trim((string) ($options['db_name'] ?? '')),
            'db_user' => trim((string) ($options['db_user'] ?? '')),
            'db_pass' => (string) ($options['db_pass'] ?? ''),
            'db_port' => trim((string) ($options['db_port'] ?? '3306')),
            'admin_user' => trim((string) ($options['admin_user'] ?? '')),
            'admin_pass' => (string) ($options['admin_pass'] ?? ''),
            'admin_email' => trim((string) ($options['admin_email'] ?? '')),
            'app_url' => $appUrl,
            'protocol' => $protocol,
            'server_host' => $serverHost,
            'prefix' => $prefix,
        );
    }

    /**
     * @param array<string, string> $options
     * @param bool $dryRun
     * @return void
     */
    private function validate(array $options, bool $dryRun): void
    {
        $required = array('db_name', 'db_user', 'admin_user', 'admin_email', 'app_url');
        foreach ($required as $key) {
            if (trim((string) ($options[$key] ?? '')) === '') {
                throw new UsageException('Missing required option: --' . str_replace('_', '-', $key));
            }
        }
        if (!$dryRun) {
            foreach (array('db_pass', 'admin_pass') as $key) {
                if ((string) ($options[$key] ?? '') === '') {
                    throw new UsageException('Missing required option: --' . str_replace('_', '-', $key) . '-file');
                }
            }
        }
        if (!filter_var($options['admin_email'], FILTER_VALIDATE_EMAIL)) {
            throw new UsageException('Invalid admin email address.');
        }

        $urlParts = parse_url($options['app_url']);
        $scheme = is_array($urlParts) && isset($urlParts['scheme']) ? strtolower($urlParts['scheme']) : '';
        $host = is_array($urlParts) && isset($urlParts['host']) ? $urlParts['host'] : '';
        if (filter_var($options['app_url'], FILTER_VALIDATE_URL) === false
            || !in_array($scheme, array('http', 'https'), true)
            || $host === '') {
            throw new UsageException('Invalid app URL. Use an absolute http or https URL with a host.');
        }

        $port = (string) ($options['db_port'] ?? '');
        $portValid = function_exists('installer_validate_database_port')
            ? installer_validate_database_port($port)
            : (preg_match('/^[0-9]+$/', $port) === 1 && (int) $port >= 1 && (int) $port <= 65535);
        if (!$portValid) {
            throw new UsageException('Invalid database port. Use a number between 1 and 65535.');
        }

        if (!preg_match('/^[a-zA-Z0-9]+_$/', $options['prefix'])) {
            throw new UsageException('Invalid prefix. Use alphanumeric characters ending with underscore.');
        }
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $options['admin_user'])) {
            throw new UsageException('Invalid admin username.');
        }
    }

    private function requireSetupFiles(): void
    {
        $setup = $this->appRoot . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'include' . DIRECTORY_SEPARATOR . 'setup.php';
        $dbtable = $this->appRoot . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'include' . DIRECTORY_SEPARATOR . 'dbtable.php';
        $check = $this->appRoot . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'include' . DIRECTORY_SEPARATOR . 'check-engine.php';
        if (!is_file($setup) || !is_file($dbtable)) {
            throw new UnavailableException('Installer files not found.');
        }
        if (is_file($check)) {
            require_once $check;
        }
        require_once $dbtable;
        require_once $setup;
    }

    /**
     * @param array<string, string> $options
     * @return \mysqli
     */
    private function connect(array $options): \mysqli
    {
        $host = (string) ($options['db_host'] ?? '');
        $user = (string) ($options['db_user'] ?? '');
        $pass = (string) ($options['db_pass'] ?? '');
        $name = (string) ($options['db_name'] ?? '');
        $port = (int) ($options['db_port'] ?? 3306);
        $link = @new \mysqli($host, $user, $pass, $name, $port);
        if ($link->connect_errno) {
            throw new \RuntimeException('Database connection failed: ' . $link->connect_error);
        }
        $link->set_charset('utf8mb4');
        return $link;
    }

    private function generateKeyPath(): string
    {
        try {
            if (!function_exists('generate_defuse_key')) {
                return $this->appRoot . '/lib/utility/.lts/lts.php';
            }
            $path = generate_defuse_key();
            return is_string($path) ? $path : '';
        } catch (\Throwable $e) {
            return $this->appRoot . '/lib/utility/.lts/lts.php';
        }
    }

    private function defaultPrefix(): string
    {
        if (function_exists('random_bytes')) {
            return substr(bin2hex(random_bytes(4)), 0, 6) . '_';
        }
        return 'sl' . substr(md5((string) microtime(true)), 0, 4) . '_';
    }
}
