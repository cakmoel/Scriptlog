<?php

namespace Scriptlog\Console\Service;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Core\PhpRuntimeSecurityGuard;

/**
 * Read-only health and security checks for a Scriptlog installation.
 *
 * All checks are side-effect free and report status only; no credentials are
 * included in messages.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Service
 * @license  MIT
 * @version  1.0
 */
final class DoctorService
{
    /** @var string Application root path. */
    private $appRoot;

    /** @var array<int, string> Extensions required by Scriptlog. */
    private const REQUIRED_EXTENSIONS = array(
        'pdo', 'pdo_mysql', 'json', 'mbstring', 'iconv', 'curl', 'gd', 'fileinfo', 'openssl',
    );

    /**
     * @param string $appRoot Application root path
     */
    public function __construct(string $appRoot)
    {
        $this->appRoot = rtrim($appRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    }

    /**
     * Run all checks and return their results.
     *
     * @param bool $noDb Skip checks that require a database connection
     * @return array<int, array{check:string,status:string,message:string}>
     */
    public function runChecks(bool $noDb = false): array
    {
        $config = $this->loadConfig();

        $results = array();
        $results[] = $this->phpVersionCheck();
        $results[] = $this->extensionsCheck();
        $results[] = $this->runtimeCheck();
        $results[] = $this->fileCheck('config.php', 'Config file exists', false);
        $results[] = $this->fileCheck('.env', 'Environment file exists', true);
        $results[] = $this->writableCheck('public/cache', 'Page cache is writable');
        $results[] = $this->writableCheck('public/log', 'Log directory is writable');
        $results[] = $this->diskSpaceCheck();
        $results[] = $this->binDenyCheck();
        $results[] = $this->appKeyCheck($config);
        $results[] = $this->defuseKeyCheck($config);
        $results[] = $this->httpsUrlCheck($config);
        $results[] = $this->errorDisplayCheck();
        $results[] = $this->smtpCheck($config);
        $results[] = $this->htmlPurifierCheck();
        $results[] = $this->bcryptCheck();
        $results[] = $this->scriptlogGuardCheck();
        $results[] = $this->databaseCheck($config, $noDb);
        $results[] = $this->permalinkCheck($config, $noDb);
        $results[] = $this->rateLimitCheck($config, $noDb);

        return $results;
    }

    /**
     * Whether any check reported an error.
     *
     * @param array<int, array{check:string,status:string,message:string}> $results Check results
     * @return bool
     */
    public function hasFailures(array $results): bool
    {
        foreach ($results as $result) {
            if ($result['status'] === 'ERROR') {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{check:string,status:string,message:string}
     */
    private function phpVersionCheck(): array
    {
        $ok = PHP_VERSION_ID >= 70400;

        return array(
            'check' => 'PHP version',
            'status' => $ok ? 'OK' : 'ERROR',
            'message' => PHP_VERSION,
        );
    }

    /**
     * @return array{check:string,status:string,message:string}
     */
    private function extensionsCheck(): array
    {
        $missing = array();
        foreach (self::REQUIRED_EXTENSIONS as $extension) {
            if (!extension_loaded($extension)) {
                $missing[] = $extension;
            }
        }

        return array(
            'check' => 'Required extensions',
            'status' => $missing === array() ? 'OK' : 'ERROR',
            'message' => $missing === array() ? 'All present' : 'Missing: ' . implode(', ', $missing),
        );
    }

    /**
     * @return array{check:string,status:string,message:string}
     */
    private function runtimeCheck(): array
    {
        if (!class_exists(PhpRuntimeSecurityGuard::class)) {
            return array('check' => 'Patched runtime', 'status' => 'WARN', 'message' => 'Guard class unavailable');
        }

        $result = PhpRuntimeSecurityGuard::evaluate();
        $patched = !empty($result['patched']);

        return array(
            'check' => 'Patched runtime',
            'status' => $patched ? 'OK' : 'ERROR',
            'message' => $patched ? 'Patched for CVE-2026-109618/109619' : 'Affected PHP build',
        );
    }

    /**
     * @param string $relative Relative path
     * @param string $label Check label
     * @param bool $warning Whether absence is only a warning
     * @return array{check:string,status:string,message:string}
     */
    private function fileCheck(string $relative, string $label, bool $warning): array
    {
        $exists = file_exists($this->appRoot . $relative);

        return array(
            'check' => $label,
            'status' => $exists ? 'OK' : ($warning ? 'WARN' : 'ERROR'),
            'message' => $exists ? 'Present' : 'Missing: ' . $relative,
        );
    }

    /**
     * @param string $relative Relative directory path
     * @param string $label Check label
     * @return array{check:string,status:string,message:string}
     */
    private function writableCheck(string $relative, string $label): array
    {
        $path = $this->appRoot . $relative;
        $ok = is_dir($path) && is_writable($path);

        return array(
            'check' => $label,
            'status' => $ok ? 'OK' : 'WARN',
            'message' => $ok ? 'Writable' : 'Not writable: ' . $relative,
        );
    }

    /**
     * @return array{check:string,status:string,message:string}
     */
    private function binDenyCheck(): array
    {
        $binHtaccess = @file_get_contents($this->appRoot . 'bin' . DIRECTORY_SEPARATOR . '.htaccess');
        $rootHtaccess = @file_get_contents($this->appRoot . '.htaccess');
        $ok = (is_string($binHtaccess) && strpos($binHtaccess, 'Require all denied') !== false)
            || (is_string($rootHtaccess) && strpos($rootHtaccess, 'RewriteRule ^(bin)/ - [F,L]') !== false);

        return array(
            'check' => 'CLI web deny rule',
            'status' => $ok ? 'OK' : 'WARN',
            'message' => $ok ? 'bin/ is denied over HTTP' : 'Add bin/.htaccess deny rule',
        );
    }

    /**
     * @param array<string,mixed> $config Loaded configuration
     * @return array{check:string,status:string,message:string}
     */
    private function appKeyCheck(array $config): array
    {
        if ($config === array()) {
            return array('check' => 'Application key', 'status' => 'ERROR', 'message' => 'config.php is missing');
        }

        $key = $this->configValue($config, 'app', 'key');

        return array(
            'check' => 'Application key',
            'status' => $key === '' ? 'ERROR' : 'OK',
            'message' => $key === '' ? 'APP_KEY is empty' : 'Configured',
        );
    }

    /**
     * @return array{check:string,status:string,message:string}
     */
    private function errorDisplayCheck(): array
    {
        $environment = strtolower((string) getenv('APP_ENV'));
        $development = in_array($environment, array('local', 'development', 'dev', 'testing'), true)
            || filter_var(getenv('APP_DEBUG'), FILTER_VALIDATE_BOOLEAN);

        if ($development) {
            return array('check' => 'Production error display', 'status' => 'OK', 'message' => 'Development mode');
        }

        $display = (string) ini_get('display_errors');
        $off = $display === '' || $display === '0' || strtolower($display) === 'off';

        return array(
            'check' => 'Production error display',
            'status' => $off ? 'OK' : 'WARN',
            'message' => $off ? 'display_errors is off' : 'display_errors should be off in production',
        );
    }

    /**
     * @param array<string,mixed> $config Loaded configuration
     * @param bool $noDb Skip the actual connection
     * @return array{check:string,status:string,message:string}
     */
    private function databaseCheck(array $config, bool $noDb): array
    {
        if ($noDb) {
            return array('check' => 'Database connectivity', 'status' => 'WARN', 'message' => 'Skipped (--no-db)');
        }

        if ($config === array()) {
            return array('check' => 'Database connectivity', 'status' => 'ERROR', 'message' => 'config.php is missing');
        }

        $db = isset($config['db']) && is_array($config['db']) ? $config['db'] : array();
        $host = (string) ($db['host'] ?? 'localhost');
        $port = (string) ($db['port'] ?? '3306');
        $name = (string) ($db['name'] ?? '');

        if ($host === '' || $name === '') {
            return array('check' => 'Database connectivity', 'status' => 'ERROR', 'message' => 'Database settings are incomplete');
        }

        try {
            $dsn = 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $name . ';charset=utf8mb4';
            $pdo = new \PDO($dsn, (string) ($db['user'] ?? ''), (string) ($db['pass'] ?? ''), array(
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_TIMEOUT => 3,
            ));
            $pdo->query('SELECT 1');
            $status = 'OK';
            $message = 'Connected';
        } catch (\Throwable $exception) {
            $status = 'ERROR';
            $message = 'Connection failed';
        }

        return array('check' => 'Database connectivity', 'status' => $status, 'message' => $message);
    }

    /**
     * @return array{check:string,status:string,message:string}
     */
    private function diskSpaceCheck(): array
    {
        $free = @disk_free_space($this->appRoot);
        if ($free === false) {
            return array('check' => 'Disk space', 'status' => 'WARN', 'message' => 'Unable to determine free disk space');
        }

        $limit = 200.0 * 1024.0 * 1024.0;
        $mb = (int) floor($free / (1024.0 * 1024.0));

        return array(
            'check' => 'Disk space',
            'status' => $free >= $limit ? 'OK' : 'WARN',
            'message' => $mb . ' MB free',
        );
    }

    /**
     * @param array<string,mixed> $config Loaded configuration
     * @return array{check:string,status:string,message:string}
     */
    private function defuseKeyCheck(array $config): array
    {
        $path = $this->configValue($config, 'app', 'defuse_key');
        if ($path === '') {
            return array('check' => 'Defuse key path', 'status' => 'WARN', 'message' => 'Defuse key path is not configured');
        }

        $ok = is_file($path) && is_readable($path);

        return array(
            'check' => 'Defuse key path',
            'status' => $ok ? 'OK' : 'WARN',
            'message' => $ok ? 'Readable' : 'Missing or unreadable key file',
        );
    }

    /**
     * @param array<string,mixed> $config Loaded configuration
     * @return array{check:string,status:string,message:string}
     */
    private function httpsUrlCheck(array $config): array
    {
        $url = $this->configValue($config, 'app', 'url');
        if ($url === '') {
            return array('check' => 'HTTPS application URL', 'status' => 'WARN', 'message' => 'APP_URL is not configured');
        }

        $isHttps = strpos(strtolower($url), 'https://') === 0;
        $isLocal = preg_match('#^https?://(localhost|127\\.0\\.0\\.1|\\[::1\\])([/:]|$)#i', $url) === 1;

        return array(
            'check' => 'HTTPS application URL',
            'status' => ($isHttps || $isLocal) ? 'OK' : 'WARN',
            'message' => $isHttps ? 'HTTPS enabled' : ($isLocal ? 'Local URL (HTTPS not required)' : 'Use HTTPS for non-local URLs'),
        );
    }

    /**
     * @param array<string,mixed> $config Loaded configuration
     * @return array{check:string,status:string,message:string}
     */
    private function smtpCheck(array $config): array
    {
        $host = $this->configValue($config, 'mail', 'smtp_host');
        if ($host === '') {
            $mail = isset($config['mail']) && is_array($config['mail']) ? $config['mail'] : array();
            $smtp = isset($mail['smtp']) && is_array($mail['smtp']) ? $mail['smtp'] : array();
            $host = isset($smtp['host']) ? trim((string) $smtp['host']) : '';
        }

        return array(
            'check' => 'SMTP settings',
            'status' => $host === '' ? 'WARN' : 'OK',
            'message' => $host === '' ? 'SMTP host is not configured' : 'SMTP host configured',
        );
    }

    /**
     * @return array{check:string,status:string,message:string}
     */
    private function htmlPurifierCheck(): array
    {
        $path = $this->appRoot . 'lib/core/HTMLPurifier/HTMLPurifier.php';
        $ok = class_exists('HTMLPurifier', false) || is_file($path);

        return array(
            'check' => 'HTMLPurifier',
            'status' => $ok ? 'OK' : 'WARN',
            'message' => $ok ? 'Available' : 'HTMLPurifier not found',
        );
    }

    /**
     * @return array{check:string,status:string,message:string}
     */
    private function bcryptCheck(): array
    {
        $ok = defined('PASSWORD_BCRYPT');

        return array(
            'check' => 'Password hashing',
            'status' => $ok ? 'OK' : 'ERROR',
            'message' => $ok ? 'bcrypt available' : 'bcrypt unavailable',
        );
    }

    /**
     * @return array{check:string,status:string,message:string}
     */
    private function scriptlogGuardCheck(): array
    {
        $files = array(
            'lib/core/Dao.php',
            'lib/core/BaseApp.php',
            'lib/core/AppContext.php',
        );
        $missing = array();
        foreach ($files as $relative) {
            $contents = @file_get_contents($this->appRoot . $relative);
            if (!is_string($contents) || strpos($contents, "defined('SCRIPTLOG')") === false) {
                $missing[] = $relative;
            }
        }

        return array(
            'check' => 'SCRIPTLOG guards',
            'status' => $missing === array() ? 'OK' : 'WARN',
            'message' => $missing === array() ? 'Core guards present' : 'Missing guard in: ' . implode(', ', $missing),
        );
    }

    /**
     * @param array<string,mixed> $config Loaded configuration
     * @param bool $noDb Skip the actual query
     * @return array{check:string,status:string,message:string}
     */
    private function permalinkCheck(array $config, bool $noDb): array
    {
        if ($noDb) {
            return array('check' => 'Permalink setting', 'status' => 'WARN', 'message' => 'Skipped (--no-db)');
        }

        $value = $this->readSetting($config, 'permalink_setting');
        if ($value === null) {
            return array('check' => 'Permalink setting', 'status' => 'WARN', 'message' => 'Unable to read permalink_setting');
        }

        return array(
            'check' => 'Permalink setting',
            'status' => $value === '' ? 'WARN' : 'OK',
            'message' => $value === '' ? 'Permalink setting is empty' : 'Configured',
        );
    }

    /**
     * @param array<string,mixed> $config Loaded configuration
     * @param bool $noDb Skip the actual query
     * @return array{check:string,status:string,message:string}
     */
    private function rateLimitCheck(array $config, bool $noDb): array
    {
        if ($noDb) {
            return array('check' => 'API rate limit settings', 'status' => 'WARN', 'message' => 'Skipped (--no-db)');
        }

        $read = $this->readSetting($config, 'api_rate_limit_read');
        $write = $this->readSetting($config, 'api_rate_limit_write');
        if ($read === null && $write === null) {
            return array('check' => 'API rate limit settings', 'status' => 'WARN', 'message' => 'Unable to read rate limit settings');
        }

        $ok = ($read !== null && (int) $read > 0) && ($write !== null && (int) $write > 0);

        return array(
            'check' => 'API rate limit settings',
            'status' => $ok ? 'OK' : 'WARN',
            'message' => $ok ? 'Configured' : 'Rate limits should be positive integers',
        );
    }

    /**
     * @param array<string,mixed> $config Loaded configuration
     * @param string $section Top-level section
     * @param string $key Key name
     * @return string
     */
    private function configValue(array $config, string $section, string $key): string
    {
        $group = isset($config[$section]) && is_array($config[$section]) ? $config[$section] : array();
        $value = isset($group[$key]) ? $group[$key] : '';

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * @return array<string,mixed>
     */
    private function loadConfig(): array
    {
        $configFile = $this->appRoot . 'config.php';
        if (!is_readable($configFile)) {
            return array();
        }

        $config = require $configFile;

        return is_array($config) ? $config : array();
    }

    /**
     * @param array<string,mixed> $config Loaded configuration
     * @param string $name Setting name
     * @return string|null
     */
    private function readSetting(array $config, string $name): ?string
    {
        $db = isset($config['db']) && is_array($config['db']) ? $config['db'] : array();
        $host = (string) ($db['host'] ?? 'localhost');
        $port = (string) ($db['port'] ?? '3306');
        $database = (string) ($db['name'] ?? '');
        $prefix = (string) ($db['prefix'] ?? '');

        if ($host === '' || $database === '' || $name === '') {
            return null;
        }

        try {
            $dsn = 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $database . ';charset=utf8mb4';
            $pdo = new \PDO($dsn, (string) ($db['user'] ?? ''), (string) ($db['pass'] ?? ''), array(
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_TIMEOUT => 3,
            ));
            $table = $this->safeTableName($prefix . 'tbl_settings');
            $stmt = $pdo->prepare('SELECT setting_value FROM ' . $table . ' WHERE setting_name = :name LIMIT 1');
            $stmt->execute(array(':name' => $name));
            $value = $stmt->fetchColumn();
        } catch (\Throwable $exception) {
            return null;
        }

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param string $name Table name
     * @return string
     */
    private function safeTableName(string $name): string
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
            return 'tbl_settings';
        }

        return $name;
    }
}
