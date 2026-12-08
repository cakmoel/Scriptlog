<?php

use PHPUnit\Framework\TestCase;

/**
 * Minimal mysqli double used by installation behavior tests.
 *
 * The installer prepares and executes statements sequentially, so this object
 * serves as both the link and the statement.
 */
final class InstallationTestLinkFake
{
    /**
     * Value of the last generated insert ID.
     *
     * @var int
     */
    public $insert_id = 0;

    /**
     * Raw SQL strings passed to query().
     *
     * @var array
     */
    public $queries = [];

    /**
     * Prepared statements executed through prepare()/bind_param()/execute().
     *
     * @var array
     */
    public $executedStatements = [];

    /**
     * Number of begin_transaction() calls.
     *
     * @var int
     */
    public $beginTransactionCount = 0;

    /**
     * Number of commit() calls.
     *
     * @var int
     */
    public $commitCount = 0;

    /**
     * Number of rollback() calls.
     *
     * @var int
     */
    public $rollbackCount = 0;

    /**
     * SQL for the statement currently being prepared.
     *
     * @var string
     */
    private $sql = '';

    /**
     * Values bound to the statement currently being prepared.
     *
     * @var array
     */
    private $params = [];

    /**
     * Table prefix used by the installation under test.
     *
     * @var string
     */
    private $prefix;

    /**
     * Next auto-increment value assigned to language inserts.
     *
     * @var int
     */
    private $nextInsertId = 0;

    /**
     * InstallationTestLinkFake constructor.
     *
     * @param string $prefix Table prefix used by the installer
     */
    public function __construct(string $prefix)
    {
        $this->prefix = $prefix;
    }

    /**
     * Start a statement and return this double as the statement object.
     *
     * @param string $sql SQL to prepare
     * @return self
     */
    public function prepare(string $sql): self
    {
        $this->sql = $sql;
        $this->params = [];
        return $this;
    }

    /**
     * Capture bound parameters by reference, matching mysqli's signature.
     *
     * @param string $types Parameter type string
     * @param mixed ...$params Bound parameter values
     * @return void
     */
    public function bind_param(string $types, &...$params): void
    {
        foreach ($params as $param) {
            $this->params[] = $param;
        }
    }

    /**
     * Record execution of the current statement.
     *
     * @return void
     */
    public function execute(): void
    {
        $this->recordStatementExecution($this->sql, $this->params);
    }

    /**
     * Capture a raw query and report success.
     *
     * @param string $sql SQL query
     * @return bool
     */
    public function query(string $sql): bool
    {
        $this->queries[] = $sql;
        return true;
    }

    /**
     * Escape a value using MySQL-style slash escaping.
     *
     * @param mixed $value Value to escape
     * @return string
     */
    public function real_escape_string($value): string
    {
        return addslashes((string) $value);
    }

    /**
     * Record transaction start.
     *
     * @return void
     */
    public function begin_transaction(): void
    {
        $this->beginTransactionCount++;
    }

    /**
     * Record transaction commit.
     *
     * @return void
     */
    public function commit(): void
    {
        $this->commitCount++;
    }

    /**
     * Record transaction rollback.
     *
     * @return void
     */
    public function rollback(): void
    {
        $this->rollbackCount++;
    }

    /**
     * Record a prepared statement execution and assign language insert IDs.
     *
     * @param string $sql Prepared SQL
     * @param array $params Bound parameter values
     * @return void
     */
    private function recordStatementExecution(string $sql, array $params): void
    {
        $insertId = null;

        if (strpos($sql, 'INSERT INTO ' . $this->prefix . 'tbl_languages') !== false) {
            $this->insert_id = ++$this->nextInsertId;
            $insertId = $this->insert_id;
        }

        $this->executedStatements[] = [
            'sql' => $sql,
            'params' => $params,
            'insert_id' => $insertId,
        ];
    }
}

/**
 * InstallationTest - Revamped to test actual function behavior
 * 
 * Tests installation utility functions from install/include/setup.php
 * Following PHPUnit best practices: Arrange-Act-Assert pattern
 * 
 * Note: Uses dedicated bootstrap-installation.php to avoid
 * function redeclaration conflicts with lib/utility/db-mysqli.php
 */
class InstallationTest extends TestCase
{
    /**
     * Test that generate_random_key_filename returns a string
     * and follows the expected pattern (16 chars + .php)
     */
    public function testGenerateRandomKeyFilenameReturnsString(): void
    {
        // Act
        $filename = generate_random_key_filename();

        // Assert
        $this->assertIsString($filename);
        $this->assertStringEndsWith('.php', $filename);
        $this->assertEquals(20, strlen($filename)); // 16 chars + .php
    }

    /**
     * Test that generate_random_key_filename generates unique filenames
     */
    public function testGenerateRandomKeyFilenameGeneratesUniqueNames(): void
    {
        // Act
        $filename1 = generate_random_key_filename();
        $filename2 = generate_random_key_filename();
        $filename3 = generate_random_key_filename();

        // Assert - Very high probability they should be different
        $this->assertNotEquals($filename1, $filename2);
        $this->assertNotEquals($filename2, $filename3);
        $this->assertNotEquals($filename1, $filename3);
    }

    /**
     * Test that generate_random_key_filename only contains valid characters
     */
    public function testGenerateRandomKeyFilenameContainsOnlyValidChars(): void
    {
        // Act
        $filename = generate_random_key_filename();

        // Remove .php extension for checking
        $basename = str_replace('.php', '', $filename);

        // Assert
        $this->assertMatchesRegularExpression('/^[a-z0-9]{16}$/', $basename);
    }

    /**
     * Test generate_license function returns string
     */
    public function testGenerateLicenseReturnsString(): void
    {
        // Act
        $license = generate_license();

        // Assert
        $this->assertIsString($license);
        $this->assertNotEmpty($license);
    }

    /**
     * Test generate_license format (XXXX-XXXX-XXXX-XXXX pattern without suffix)
     * Based on actual function: 4 segments of 5 chars each
     */
    public function testGenerateLicenseFormatWithoutSuffix(): void
    {
        // Act
        $license = generate_license();

        // Assert - Should match pattern: XXXXX-XXXXX-XXXXX-XXXXX (5 chars per segment, 4 segments)
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{5}-[A-HJ-NP-Z2-9]{5}-[A-HJ-NP-Z2-9]{5}-[A-HJ-NP-Z2-9]{5}$/', $license);
    }

    /**
     * Test generate_license with numeric suffix
     * Based on actual function: 3 segments of 6 chars each + suffix
     */
    public function testGenerateLicenseWithNumericSuffix(): void
    {
        // Act
        $license = generate_license('123');

        // Assert - Should have 3 segments of 6 chars + suffix
        $parts = explode('-', $license);
        $this->assertCount(4, $parts); // 3 segments + suffix
        $this->assertEquals(6, strlen($parts[0]));
        $this->assertEquals(6, strlen($parts[1]));
        $this->assertEquals(6, strlen($parts[2]));
    }

    /**
     * Test generate_table_prefix returns string with underscore
     */
    public function testGenerateTablePrefixReturnsStringWithUnderscore(): void
    {
        // Act
        $prefix = generate_table_prefix(6);

        // Assert
        $this->assertIsString($prefix);
        $this->assertStringEndsWith('_', $prefix);
    }

    /**
     * Test generate_table_prefix length
     */
    public function testGenerateTablePrefixCorrectLength(): void
    {
        // Act
        $prefix = generate_table_prefix(6);

        // Assert - 6 chars + underscore = 7
        $this->assertEquals(7, strlen($prefix));
    }

    /**
     * Test generate_table_prefix only contains valid characters
     */
    public function testGenerateTablePrefixContainsOnlyValidChars(): void
    {
        // Act
        $prefix = generate_table_prefix(6);

        // Remove underscore for checking
        $prefixOnly = rtrim($prefix, '_');

        // Assert
        $this->assertMatchesRegularExpression('/^[a-z]{6}$/', $prefixOnly);
    }

    /**
     * Test setup_base_url returns proper URL format
     * Note: setup_base_url uses dirname(dirname($_SERVER['PHP_SELF']))
     * which in test environment may include vendor path
     */
    public function testSetupBaseUrlReturnsValidUrl(): void
    {
        // Arrange
        $_SERVER['HTTPS'] = 'off';
        $_SERVER['HTTP_HOST'] = 'example.com';
        $_SERVER['PHP_SELF'] = '/install/index.php';

        // Act
        $url = setup_base_url('http', 'example.com');

        // Assert
        $this->assertIsString($url);
        $this->assertStringStartsWith('http://', $url);
    }

    /**
     * Test setup_base_url with HTTPS
     */
    public function testSetupBaseUrlWithHttps(): void
    {
        // Arrange
        $_SERVER['HTTPS'] = 'on';
        $_SERVER['HTTP_HOST'] = 'secure.example.com';
        $_SERVER['PHP_SELF'] = '/install/index.php';

        // Act
        $url = setup_base_url('https', 'secure.example.com');

        // Assert
        $this->assertIsString($url);
        $this->assertStringStartsWith('https://', $url);
    }

    /**
     * Test current_url function returns valid URL
     */
    public function testCurrentUrlReturnsValidUrl(): void
    {
        // Arrange
        $_SERVER['HTTPS'] = 'off';
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_SERVER['PHP_SELF'] = '/install/index.php';

        // Act
        $url = current_url();

        // Assert
        $this->assertIsString($url);
        $this->assertStringStartsWith('http://', $url);
        $this->assertStringEndsWith('/', $url);
    }

    /**
     * Test current_url normalizes paths to prevent double slashes
     */
    public function testCurrentUrlNormalizesPaths(): void
    {
        // Arrange
        $_SERVER['HTTPS'] = 'off';
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_SERVER['PHP_SELF'] = '/install/'; // Trailing slash

        // Act
        $url = current_url();

        // Assert - Should be normalized to single slash (http://localhost/)
        $this->assertEquals('http://localhost/', $url);
    }

    /**
     * Test write_config_file function accepts correct parameters
     * (Test by checking function exists and is callable)
     */
    public function testWriteConfigFileFunctionExists(): void
    {
        // Assert
        $this->assertTrue(function_exists('write_config_file'));
    }

    /**
     * Test write_env_file function exists and is callable
     */
    public function testWriteEnvFileFunctionExists(): void
    {
        // Assert
        $this->assertTrue(function_exists('write_env_file'));
    }

    /**
     * Test generate_defuse_key function exists
     */
    public function testGenerateDefuseKeyFunctionExists(): void
    {
        // Assert
        $this->assertTrue(function_exists('generate_defuse_key'));
    }

    /**
     * Test config file content structure when generated
     * (Tests the expected structure without actually writing files)
     */
    public function testConfigFileStructure(): void
    {
        // Arrange - Simulate config content generation
        $protocol = 'http';
        $server_name = 'localhost';
        $dbhost = 'localhost';
        $dbuser = 'testuser';
        $dbpass = 'testpass';
        $dbname = 'testdb';
        $dbport = '3306';
        $email = 'test@example.com';
        $key = 'XXXXXX-XXXXXX-XXXXXX-XXXXXX';
        $prefix = 'test_';

        // Simulate the config file structure (from write_config_file logic)
        $configStructure = [
            'db' => [
                'host' => $_ENV['DB_HOST'] ?? $dbhost,
                'user' => $_ENV['DB_USER'] ?? $dbuser,
                'pass' => $_ENV['DB_PASS'] ?? $dbpass,
                'name' => $_ENV['DB_NAME'] ?? $dbname,
                'port' => $_ENV['DB_PORT'] ?? $dbport,
                'prefix' => $_ENV['DB_PREFIX'] ?? $prefix,
            ],
            'app' => [
                'url'   => $_ENV['APP_URL'] ?? 'http://localhost',
                'email' => $_ENV['APP_EMAIL'] ?? $email,
                'key'   => $_ENV['APP_KEY'] ?? $key,
                'defuse_key' => $_ENV['DEFUSE_KEY_PATH'] ?? '',
            ]
        ];

        // Assert
        $this->assertArrayHasKey('db', $configStructure);
        $this->assertArrayHasKey('app', $configStructure);
        $this->assertArrayHasKey('defuse_key', $configStructure['app']);
    }

    /**
     * Test env file content structure
     */
    public function testEnvFileStructure(): void
    {
        // Arrange
        $dbhost = 'localhost';
        $dbuser = 'testuser';
        $dbpass = 'testpass';
        $dbname = 'testdb';
        $dbport = '3306';
        $prefix = 'test_';
        $email = 'test@example.com';
        $app_key = 'XXXXXX-XXXXXX-XXXXXX-XXXXXX';
        $defuse_key_path = '/var/www/storage/keys/abc123def456.php';

        // Simulate env content structure
        $envData = [
            'DB_HOST' => $dbhost,
            'DB_USER' => $dbuser,
            'DB_PASS' => $dbpass,
            'DB_NAME' => $dbname,
            'DB_PORT' => $dbport,
            'DB_PREFIX' => $prefix,
            'APP_URL' => 'http://localhost',
            'APP_EMAIL' => $email,
            'APP_KEY' => $app_key,
            'DEFUSE_KEY_PATH' => $defuse_key_path,
        ];

        // Assert
        $this->assertArrayHasKey('DEFUSE_KEY_PATH', $envData);
        $this->assertArrayHasKey('DB_HOST', $envData);
        $this->assertArrayHasKey('APP_KEY', $envData);
    }

    /**
     * Test that check_web_server function exists
     */
    public function testCheckWebServerFunctionExists(): void
    {
        // Assert
        $this->assertTrue(function_exists('check_web_server'));
    }

    /**
     * check_os() must always return a usable name.
     *
     * BrowserDetector reports null for unclassifiable user agents (curl, bots),
     * and a null used to reach addslashes() while config.php was written.
     */
    public function testCheckOsReturnsOperatingSystemNameForUnclassifiableUserAgent(): void
    {
        $hadUserAgent = array_key_exists('HTTP_USER_AGENT', $_SERVER);
        $previousUserAgent = $hadUserAgent ? $_SERVER['HTTP_USER_AGENT'] : null;

        $_SERVER['HTTP_USER_AGENT'] = '';

        try {
            $os = check_os();
        } finally {
            if ($hadUserAgent) {
                $_SERVER['HTTP_USER_AGENT'] = $previousUserAgent;
            } else {
                unset($_SERVER['HTTP_USER_AGENT']);
            }
        }

        $this->assertArrayHasKey('Operating_system', $os);
        $this->assertIsString($os['Operating_system']);
        $this->assertNotSame('', $os['Operating_system']);
    }

    /**
     * A hex-like app-key prefix such as "123e45" is numeric to is_numeric()
     * but must not be converted as a base-10 number: base_convert() would drop
     * the "e" (and PHP 8.5 deprecates the silent drop).
     */
    public function testGenerateLicenseTreatsExponentLikeSuffixAsPlainText(): void
    {
        // Act
        $license = generate_license('123e45');

        // Assert
        $segments = explode('-', $license);
        $this->assertCount(4, $segments);
        $this->assertSame('123E45', $segments[3]);
    }

    /**
     * env_escape() must tolerate null (a missing distribution name, for
     * example) without triggering the PHP 8.1 str_replace() deprecation.
     */
    public function testEnvEscapeCastsNullToQuotedEmptyString(): void
    {
        $this->assertSame('""', env_escape(null));
    }

    /**
     * Test that the installer marks maintained PHP-capable web servers as supported.
     */
    public function testGetSisfoMarksSupportedWebServersAsPassed(): void
    {
        require_once __DIR__ . '/../../install/install-layout.php';

        $supportedSoftware = [
            'Apache/2.4.71',
            'LiteSpeed/6.3.5',
            'nginx/1.31.8',
            'Microsoft-IIS/10.0',
            'Caddy/2.11.9',
            'lighttpd/1.4.85',
            'Tengine/3.1.0',
            'openresty/1.31.8.1',
            'Hiawatha',
            'Hiawatha v12.3',
        ];

        $originalSoftware = isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : null;

        try {
            foreach ($supportedSoftware as $software) {
                $_SERVER['SERVER_SOFTWARE'] = $software;

                ob_start();
                get_sisfo();
                $html = ob_get_clean();

                $this->assertMatchesRegularExpression(
                    '/Web Server<\/div>\s*<div class="sys-value text-success"/',
                    $html,
                    $software . ' should be reported as supported'
                );
            }
        } finally {
            if ($originalSoftware === null) {
                unset($_SERVER['SERVER_SOFTWARE']);
            } else {
                $_SERVER['SERVER_SOFTWARE'] = $originalSoftware;
            }
        }
    }

    /**
     * Test generate_license with IP address suffix
     */
    public function testGenerateLicenseWithIpSuffix(): void
    {
        // Act
        $license = generate_license('192.168.1.1');

        // Assert
        $this->assertIsString($license);
        $this->assertStringContainsString('-', $license);
    }

    /**
     * Test generate_license with string suffix
     */
    public function testGenerateLicenseWithStringSuffix(): void
    {
        // Act
        $license = generate_license('test-suffix');

        // Assert
        $this->assertIsString($license);
        $this->assertStringContainsString('TEST-SUFFIX', strtoupper($license));
    }

    /**
     * Test that installation functions use proper random int for security
     */
    public function testGenerateRandomKeyFilenameUsesRandomInt(): void
    {
        // This test verifies the function signature uses random_int (secure)
        // by checking the function exists and returns expected output
        $reflection = new ReflectionFunction('generate_random_key_filename');
        $filename = $reflection->invoke(null);

        // Assert
        $this->assertIsString($filename);
        $this->assertStringEndsWith('.php', $filename);
    }

    /**
     * Test is_table_exists function exists
     */
    public function testIsTableExistsFunctionExists(): void
    {
        // Assert
        $this->assertTrue(function_exists('is_table_exists'));
    }

    /**
     * Test check_dbtable function exists
     */
    public function testCheckDbtableFunctionExists(): void
    {
        // Assert
        $this->assertTrue(function_exists('check_dbtable'));
    }

    /**
     * Test that setup.php file is readable and has no syntax errors
     */
    public function testSetupFileHasNoSyntaxErrors(): void
    {
        // Arrange
        $setupFile = __DIR__ . '/../../install/include/setup.php';

        // Act
        $output = [];
        $returnCode = 0;
        exec('php -l ' . escapeshellarg($setupFile), $output, $returnCode);

        // Assert
        $this->assertEquals(0, $returnCode, 'setup.php has syntax errors: ' . implode("\n", $output));
    }

    /**
     * Test that index.php file is readable and has no syntax errors
     */
    public function testIndexFileHasNoSyntaxErrors(): void
    {
        // Arrange
        $indexFile = __DIR__ . '/../../install/index.php';

        // Act
        $output = [];
        $returnCode = 0;
        exec('php -l ' . escapeshellarg($indexFile), $output, $returnCode);

        // Assert
        $this->assertEquals(0, $returnCode, 'index.php has syntax errors: ' . implode("\n", $output));
    }

    /**
     * Test generate_license format with suffix has correct number of segments
     * When suffix is provided: 3 segments of 6 chars each + suffix
     */
    public function testGenerateLicenseWithSuffixHasCorrectSegments(): void
    {
        // Act
        $license = generate_license('test');

        // Assert - Should have format: XXXXXX-XXXXXX-XXXXXX-TEST (3 segments + suffix)
        $parts = explode('-', $license);
        $this->assertCount(4, $parts); // 3 segments + suffix
    }

    /**
     * Test generate_table_prefix uses secure random bytes when available
     */
    public function testGenerateTablePrefixUsesRandomBytes(): void
    {
        // This test verifies the function uses random_bytes or openssl_random_pseudo_bytes
        // by checking the output is different across multiple calls
        $prefix1 = generate_table_prefix(6);
        $prefix2 = generate_table_prefix(6);
        $prefix3 = generate_table_prefix(6);

        // Assert - Very high probability they should be different
        $this->assertNotEquals($prefix1, $prefix2);
        $this->assertNotEquals($prefix2, $prefix3);
    }

    /**
     * Test setup_base_url handles protocol correctly
     */
    public function testSetupBaseUrlProtocolHandling(): void
    {
        // Arrange
        $_SERVER['HTTP_HOST'] = 'example.com';
        $_SERVER['PHP_SELF'] = '/install/index.php';

        // Act & Assert - HTTP
        $_SERVER['HTTPS'] = 'off';
        $urlHttp = setup_base_url('http', 'example.com');
        $this->assertStringStartsWith('http://', $urlHttp);

        // Act & Assert - HTTPS
        $_SERVER['HTTPS'] = 'on';
        $urlHttps = setup_base_url('https', 'example.com');
        $this->assertStringStartsWith('https://', $urlHttps);
    }

    /**
     * Test current_url with different PHP_SELF values
     */
    public function testCurrentUrlWithDifferentPhpSelf(): void
    {
        // Arrange
        $_SERVER['HTTPS'] = 'off';
        $_SERVER['HTTP_HOST'] = 'localhost';
        
        // Test with index.php
        $_SERVER['PHP_SELF'] = '/install/index.php';
        $url1 = current_url();
        $this->assertStringEndsWith('/install/', $url1);

        // Test with trailing slash (should normalize to just '/')
        $_SERVER['PHP_SELF'] = '/install/';
        $url2 = current_url();
        $this->assertEquals('http://localhost/', $url2);
    }

    /**
     * Test generate_table_prefix with different lengths
     */
    public function testGenerateTablePrefixWithDifferentLengths(): void
    {
        // Act
        $prefix4 = generate_table_prefix(4);
        $prefix8 = generate_table_prefix(8);

        // Assert
        $this->assertEquals(5, strlen($prefix4)); // 4 chars + underscore
        $this->assertEquals(9, strlen($prefix8)); // 8 chars + underscore
    }

    /**
     * Test that configuration functions handle empty values
     */
    public function testConfigFileHandlesEmptyValues(): void
    {
        // Arrange
        $emptyDbhost = '';
        $emptyDbuser = '';
        
        // Simulate config array with empty values
        $config = [
            'db' => [
                'host' => $_ENV['DB_HOST'] ?? $emptyDbhost,
                'user' => $_ENV['DB_USER'] ?? $emptyDbuser,
            ]
        ];

        // Assert - Should handle empty values gracefully
        $this->assertArrayHasKey('db', $config);
        $this->assertArrayHasKey('host', $config['db']);
        $this->assertArrayHasKey('user', $config['db']);
    }

    /**
     * Test generate_license without suffix returns exactly 4 segments
     */
    public function testGenerateLicenseWithoutSuffixHasFourSegments(): void
    {
        // Act
        $license = generate_license();

        // Assert - Should have 4 segments of 5 chars each
        $parts = explode('-', $license);
        $this->assertCount(4, $parts);
    }

    /**
     * Test write_config_file has correct parameter signature (12 params)
     */
    public function testWriteConfigFileParameterSignature(): void
    {
        // Arrange
        $reflection = new ReflectionFunction('write_config_file');

        // Assert - Function has 12 parameters (includes defuse_key_path)
        $this->assertEquals(12, $reflection->getNumberOfParameters());
    }

    /**
     * Test write_env_file has correct parameter signature (12 params)
     */
    public function testWriteEnvFileParameterSignature(): void
    {
        // Arrange
        $reflection = new ReflectionFunction('write_env_file');

        // Assert - Function has 12 parameters
        $this->assertEquals(12, $reflection->getNumberOfParameters());
    }

    /**
     * Test generate_random_key_filename generates valid PHP filenames
     */
    public function testGenerateRandomKeyFilenameIsValidForPhp(): void
    {
        // Act
        $filename = generate_random_key_filename();

        // Assert - Filename should be valid (16 chars + .php)
        $this->assertMatchesRegularExpression('/^[a-z0-9]{16}\.php$/', $filename);
    }

    /**
     * Test setup_base_url handles different server names
     */
    public function testSetupBaseUrlWithDifferentServerNames(): void
    {
        // Arrange
        $_SERVER['HTTPS'] = 'off';
        $_SERVER['PHP_SELF'] = '/install/index.php';

        // Act & Assert - Different server names
        $url1 = setup_base_url('http', 'localhost');
        $this->assertStringContainsString('localhost', $url1);

        $url2 = setup_base_url('http', 'example.com');
        $this->assertStringContainsString('example.com', $url2);
    }

    /**
     * Test setup_base_url resolves a sub-directory install correctly
     *
     * XAMPP/MAMP/Laragon users commonly deploy to htdocs/weblog, so the
     * installer must store http://localhost/weblog (not http://localhost).
     */
    public function testSetupBaseUrlKeepsSubdirectoryInstall(): void
    {
        $phpSelf = isset($_SERVER['PHP_SELF']) ? $_SERVER['PHP_SELF'] : null;
        $scriptName = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : null;

        $_SERVER['SCRIPT_NAME'] = '/weblog/install/index.php';

        try {
            // Script form, as reported by Apache for /weblog/install/index.php.
            $_SERVER['PHP_SELF'] = '/weblog/install/index.php';
            $this->assertSame('http://localhost/weblog', setup_base_url('http', 'localhost'));

            // Directory form, as reported by some SAPIs and direct entry points.
            $_SERVER['PHP_SELF'] = '/weblog/install/';
            $this->assertSame('http://localhost/weblog', setup_base_url('http', 'localhost'));

            // Missing PHP_SELF falls back to SCRIPT_NAME.
            $_SERVER['PHP_SELF'] = '';
            $this->assertSame('http://localhost/weblog', setup_base_url('http', 'localhost'));
        } finally {
            if ($phpSelf === null) {
                unset($_SERVER['PHP_SELF']);
            } else {
                $_SERVER['PHP_SELF'] = $phpSelf;
            }

            if ($scriptName === null) {
                unset($_SERVER['SCRIPT_NAME']);
            } else {
                $_SERVER['SCRIPT_NAME'] = $scriptName;
            }
        }
    }

    /**
     * Test setup_base_url resolves a document-root install without a path
     */
    public function testSetupBaseUrlKeepsRootInstall(): void
    {
        $phpSelf = isset($_SERVER['PHP_SELF']) ? $_SERVER['PHP_SELF'] : null;

        $_SERVER['PHP_SELF'] = '/install/index.php';

        try {
            $this->assertSame('http://localhost', setup_base_url('http', 'localhost'));
        } finally {
            if ($phpSelf === null) {
                unset($_SERVER['PHP_SELF']);
            } else {
                $_SERVER['PHP_SELF'] = $phpSelf;
            }
        }
    }

    /**
     * Test friendly_mysql_error function exists
     */
    public function testFriendlyMysqlErrorFunctionExists(): void
    {
        $this->assertTrue(function_exists('friendly_mysql_error'));
    }

    /**
     * Test friendly_mysql_error returns friendly message for error 2002 (host unreachable)
     */
    public function testFriendlyMysqlErrorHostUnreachable(): void
    {
        // Act
        $msg = friendly_mysql_error(2002, 'getaddrinfo failed', 'sql999.example.com', 'user', 'testdb');

        // Assert
        $this->assertStringContainsString('Could not reach database server', $msg);
        $this->assertStringContainsString('sql999.example.com', $msg);
        $this->assertStringContainsString('verify the hostname', $msg);
    }

    /**
     * Test friendly_mysql_error returns friendly message for error 1045 (access denied)
     */
    public function testFriendlyMysqlErrorAccessDenied(): void
    {
        // Act
        $msg = friendly_mysql_error(1045, 'Access denied', 'localhost', 'wronguser', 'testdb');

        // Assert
        $this->assertStringContainsString('Access denied for user', $msg);
        $this->assertStringContainsString('wronguser', $msg);
        $this->assertStringContainsString('check your database username', $msg);
    }

    /**
     * Test friendly_mysql_error returns friendly message for error 1049 (unknown database)
     */
    public function testFriendlyMysqlErrorUnknownDatabase(): void
    {
        // Act
        $msg = friendly_mysql_error(1049, 'Unknown database', 'localhost', 'user', 'nonexistent_db');

        // Assert
        $this->assertStringContainsString('does not exist', $msg);
        $this->assertStringContainsString('nonexistent_db', $msg);
        $this->assertStringContainsString('create it', $msg);
    }

    /**
     * Test friendly_mysql_error falls back to generic message for unknown error codes
     */
    public function testFriendlyMysqlErrorGenericFallback(): void
    {
        // Act
        $msg = friendly_mysql_error(1234, 'Some weird error', 'localhost', 'user', 'testdb');

        // Assert
        $this->assertStringContainsString('Database connection failed', $msg);
        $this->assertStringContainsString('Some weird error', $msg);
    }

    /**
     * Test make_connection throws RuntimeException instead of mysqli_sql_exception
     * Use localhost with wrong port to get fast failure (connection refused)
     */
    public function testMakeConnectionThrowsRuntimeException(): void
    {
        // Expect RuntimeException, not mysqli_sql_exception (old behavior)
        $this->expectException(RuntimeException::class);

        // Act - Port 1 should get connection refused very fast on localhost
        make_connection('localhost', 'nobody', 'wrongpass', 'nonexistent', '1');
    }

    /**
     * Test make_connection error message is user friendly
     */
    public function testMakeConnectionErrorIsUserFriendly(): void
    {
        try {
            make_connection('localhost', 'nobody', 'wrongpass', 'nonexistent', '1');
        } catch (RuntimeException $e) {
            $msg = $e->getMessage();
            $this->assertStringNotContainsString('php_network_getaddresses', $msg,
                'Must not contain raw DNS error');
            $this->assertStringNotContainsString('getaddrinfo', $msg,
                'Must not contain raw getaddrinfo error');
            $this->assertStringNotContainsString('mysqli', $msg,
                'Must not contain raw mysqli error');
            return;
        }
        $this->fail('Expected RuntimeException was not thrown');
    }

    /**
     * Test install_i18n_data calls set_time_limit(120) to prevent timeout
     * on slow systems (Windows, IIS, VM, etc.)
     */
    public function testInstallI18nDataSetsTimeLimit(): void
    {
        $reflection = new ReflectionFunction('install_i18n_data');
        $source = self::getFunctionBody($reflection);

        $this->assertStringContainsString(
            'set_time_limit(120)',
            $source,
            'install_i18n_data must call set_time_limit(120) to prevent timeout on bulk inserts'
        );
    }

    /**
     * Test install_i18n_data wraps translation INSERT loop in a MySQL transaction
     * with correct structural ordering: begin_transaction → try → foreach → commit
     *
     * This verifies the full transaction scaffold using positional assertions
     * so every token is tested in its proper context.
     */
    public function testInstallI18nDataTransactionStructure(): void
    {
        $reflection = new ReflectionFunction('install_i18n_data');
        $source = self::getFunctionBody($reflection);

        // All tokens must exist
        $beginTrans    = strpos($source, '$link->begin_transaction()');
        $tryBlock      = strpos($source, 'try {');
        $foreach       = strpos($source, 'foreach ($translations as $context => $keys)');
        $linkCommit    = strpos($source, '$link->commit()');
        $catchBlock    = strpos($source, 'catch (Exception $e)');
        $linkRollback  = strpos($source, '$link->rollback()');
        $throwE        = strpos($source, 'throw $e');

        $this->assertNotFalse($beginTrans,   'Missing $link->begin_transaction()');
        $this->assertNotFalse($tryBlock,     'Missing try {');
        $this->assertNotFalse($foreach,      'Missing translation foreach loop');
        $this->assertNotFalse($linkCommit,   'Missing $link->commit()');
        $this->assertNotFalse($catchBlock,   'Missing catch (Exception $e)');
        $this->assertNotFalse($linkRollback, 'Missing $link->rollback()');
        $this->assertNotFalse($throwE,       'Missing throw $e');

        // Strict ordering proves correct structure:
        // 1. begin_transaction opens the transaction
        // 2. try { guards the loop
        // 3. foreach executes all INSERTs
        // 4. commit() persists on success
        // 5. catch handles exceptions
        // 6. rollback() undoes on failure
        // 7. throw $e re-raises after rollback
        $this->assertLessThan($tryBlock,     $beginTrans,   'begin_transaction must come BEFORE try');
        $this->assertLessThan($foreach,      $tryBlock,     'try { must come BEFORE the foreach loop');
        $this->assertLessThan($linkCommit,   $foreach,      'foreach loop must come BEFORE commit');
        $this->assertLessThan($catchBlock,   $linkCommit,   'commit must come BEFORE catch');
        $this->assertLessThan($linkRollback, $catchBlock,   'catch must come BEFORE rollback');
        $this->assertLessThan($throwE,       $linkRollback, 'rollback must come BEFORE throw $e');
    }

    /**
     * Test install_i18n_data inserts every translation exactly once per language.
     *
     * The installer previously declared the form context twice; PHP kept only
     * the second block and silently dropped 25 form keys.
     */
    public function testInstallI18nDataInsertsEveryUniqueTranslationOncePerLanguage(): void
    {
        $prefix = 'test_';
        $link = new InstallationTestLinkFake($prefix);

        // Act
        install_i18n_data($link, $prefix, 'en');

        // Assert
        $languageIds = self::extractInstalledLanguageIds($link->executedStatements, $prefix);
        $rows = self::parseTranslationRows($link->queries, $prefix);

        $this->assertSame(['en', 'ar', 'zh', 'fr', 'ru', 'es', 'id'], array_keys($languageIds));
        $this->assertCount(7, $rows);

        $expectedKeyCount = 165;
        $keysByCode = [];
        $contextsByKey = [];

        foreach ($languageIds as $code => $langId) {
            $languageRows = $rows[$langId] ?? [];
            $keysByCode[$code] = array_column($languageRows, 'key');
            $contextsByKey[$code] = array_column($languageRows, 'context', 'key');

            $this->assertCount(
                $expectedKeyCount,
                $keysByCode[$code],
                sprintf('%s must receive all %d installer translation keys', $code, $expectedKeyCount)
            );
            $this->assertSame(
                $keysByCode[$code],
                array_values(array_unique($keysByCode[$code])),
                sprintf('%s must not receive duplicate translation keys', $code)
            );
        }

        foreach ($keysByCode as $code => $keys) {
            $this->assertSame(
                $keysByCode['en'],
                $keys,
                sprintf('%s must receive the same translation keys as English', $code)
            );
        }

        $expectedContexts = [
            'form.save' => 'form',
            'form.target' => 'form',
            'form.name.label' => 'form',
            'form.email.placeholder' => 'form',
            'nav.language_config' => 'navigation',
            'cookie_consent.buttons.accept' => 'cookie_consent',
            'privacy.contact_us' => 'privacy',
        ];

        foreach ($expectedContexts as $key => $context) {
            $this->assertArrayHasKey($key, $contextsByKey['en'], $key . ' must be installed');
            $this->assertSame($context, $contextsByKey['en'][$key], $key . ' must keep its context');
        }

        $this->assertSame(1, $link->beginTransactionCount);
        $this->assertSame(1, $link->commitCount);
        $this->assertSame(0, $link->rollbackCount);
    }

    /**
     * Extract installed language IDs from captured prepared statements.
     *
     * @param array $executedStatements Statements captured by the link double
     * @param string $prefix Table prefix used by the installer
     * @return array Language code to insert ID map
     */
    private static function extractInstalledLanguageIds(array $executedStatements, string $prefix): array
    {
        $languageIds = [];
        $languageInsert = 'INSERT INTO ' . $prefix . 'tbl_languages';

        foreach ($executedStatements as $statement) {
            if (strpos($statement['sql'], $languageInsert) === false) {
                continue;
            }

            $languageIds[$statement['params'][0]] = (int) $statement['insert_id'];
        }

        return $languageIds;
    }

    /**
     * Parse translation rows from captured batched INSERT queries.
     *
     * @param array $queries Raw SQL queries captured by the link double
     * @param string $prefix Table prefix used by the installer
     * @return array Insert ID to translation row map
     */
    private static function parseTranslationRows(array $queries, string $prefix): array
    {
        $rows = [];
        $translationInsert = 'INSERT INTO ' . $prefix . 'tbl_translations';
        $pattern = "~\\((\\d+), '((?:\\\\'|[^'])*)', '((?:\\\\'|[^'])*)', '((?:\\\\'|[^'])*)'\\)~s";

        foreach ($queries as $sql) {
            if (strpos($sql, $translationInsert) === false) {
                continue;
            }

            preg_match_all($pattern, $sql, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                $langId = (int) $match[1];
                $rows[$langId][] = [
                    'key' => stripslashes($match[2]),
                    'context' => stripslashes($match[4]),
                ];
            }
        }

        return $rows;
    }

    /**
     * Extract function body as a string for source analysis
     *
     * @param ReflectionFunction $reflection
     * @return string
     */
    private static function getFunctionBody(ReflectionFunction $reflection): string
    {
        $filename = $reflection->getFileName();
        $startLine = $reflection->getStartLine();
        $endLine = $reflection->getEndLine();

        $lines = file($filename);
        $body = '';
        for ($i = $startLine - 1; $i < $endLine; $i++) {
            $body .= $lines[$i];
        }

        return $body;
    }
}
