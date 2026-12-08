<?php defined('SCRIPTLOG') || define('SCRIPTLOG', true);
/**
 * Plugin Security Test
 *
 * Covers Phase 2 of plan/RCE_REMEDIATION_OCTOBER2026_PLAN.md:
 *  - 2.4/2.5 administrator-only plugin mutation (PLUGIN_MANAGE ACL)
 *  - 2.6 plugin schema.sql statement allowlist
 *  - 2.7 plugin manifest integrity at activation
 *  - 2.9 plugin audit log
 *
 * @category Tests
 * @version 1.0
 */

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\ActionConst;
use Scriptlog\Core\Authentication;
use Scriptlog\Core\FormValidator;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\PluginDao;
use Scriptlog\Service\PluginService;

class PluginSecurityTest extends TestCase
{
    /**
     * Temporary directories removed during tearDown().
     *
     * @var array
     */
    private $tempDirs = array();

    protected function setUp(): void
    {
        if (!function_exists('remove_dir_recursive')) {
            require_once __DIR__ . '/../../lib/utility/remove-dir-recursive.php';
        }

        $_SESSION = array();
    }

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $dir) {
            if (is_dir($dir)) {
                remove_dir_recursive($dir);
            }
        }

        $this->tempDirs = array();
        $_SESSION = array();
    }

    // =========================================================================
    // ACL: plugin mutation is administrator-only
    // =========================================================================

    /**
     * A manager must not be able to mutate plugins (2.4/2.5).
     *
     * @return void
     */
    public function testManagerIsDeniedPluginManage()
    {
        $this->assertFalse(
            $this->checkAccessByLevel(ActionConst::PLUGIN_MANAGE, 'manager'),
            'manager must not be granted PLUGIN_MANAGE'
        );
    }

    /**
     * Every non-administrator role must be denied PLUGIN_MANAGE.
     *
     * @return void
     */
    public function testNonAdministratorRolesAreDeniedPluginManage()
    {
        $roles = array('manager', 'editor', 'author', 'contributor', 'subscriber', '', 'root');

        foreach ($roles as $role) {
            $this->assertFalse(
                $this->checkAccessByLevel(ActionConst::PLUGIN_MANAGE, $role),
                "Role '{$role}' must not be granted PLUGIN_MANAGE"
            );
        }
    }

    /**
     * An administrator must be granted PLUGIN_MANAGE (2.4/2.5).
     *
     * @return void
     */
    public function testAdministratorIsAllowedPluginManage()
    {
        $this->assertTrue(
            $this->checkAccessByLevel(ActionConst::PLUGIN_MANAGE, 'administrator'),
            'administrator must be granted PLUGIN_MANAGE'
        );
    }

    /**
     * Listing plugins stays available to managers; only mutation is restricted.
     *
     * @return void
     */
    public function testPluginListingRemainsAvailableToManager()
    {
        $this->assertTrue(
            $this->checkAccessByLevel(ActionConst::PLUGINS, 'manager'),
            'manager must keep read-only access to the plugin list'
        );
    }

    // =========================================================================
    // schema.sql validation
    // =========================================================================

    /**
     * Dangerous statements must never reach the database (2.6).
     *
     * @return void
     */
    public function testDangerousSqlStatementsAreRejected()
    {
        $dangerous = array(
            'DROP TABLE tbl_demo_notes',
            'TRUNCATE TABLE tbl_demo_notes',
            'DELETE FROM tbl_demo_notes',
            'UPDATE tbl_demo_notes SET note = "x"',
            'GRANT ALL PRIVILEGES ON *.* TO "evil"@"%"',
            'REVOKE ALL PRIVILEGES ON *.* FROM "evil"@"%"',
            'SET GLOBAL max_connections = 1',
            'RENAME TABLE tbl_demo_notes TO tbl_users',
            'CREATE USER "evil"@"%" IDENTIFIED BY "x"',
            'ALTER USER "root"@"localhost" IDENTIFIED BY "x"',
            'SELECT * FROM tbl_demo_notes INTO OUTFILE "/tmp/out"',
            "LOAD DATA INFILE '/tmp/in' INTO TABLE tbl_demo_notes",
            'LOAD_FILE("/etc/passwd")',
            'CALL evil_procedure()',
            'EXEC xp_cmdshell',
            'CREATE TABLE tbl_demo_notes (id INT); DROP TABLE tbl_users',
            'CREATE TABLE tbl_users (id INT)',
            'CREATE TABLE tbl_other_plugin_notes (id INT)',
            'INSERT INTO tbl_users (user_login) VALUES ("administrator")',
            'ALTER TABLE tbl_demo_notes DROP COLUMN note',
            'SELECT * FROM tbl_demo_notes',
            'CREATE TABLE tbl_demo_notes -- injected' . "\n" . '(id INT)',
            'CREATE TABLE tbl_demo_notes /* injected */ (id INT)',
            '',
            '   ',
            null,
        );

        foreach ($dangerous as $statement) {
            $label = is_string($statement) ? trim($statement) : gettype($statement);

            $this->assertFalse(
                validate_plugin_schema_sql($statement, 'demo'),
                "Statement must be rejected by the plugin schema validator: {$label}"
            );
        }
    }

    /**
     * A well-formed CREATE TABLE + INSERT pair owned by the plugin passes (2.6).
     *
     * @return void
     */
    public function testValidCreateTableAndInsertPairPasses()
    {
        $create = 'CREATE TABLE IF NOT EXISTS `tbl_demo_notes` ('
            . 'ID INT(11) UNSIGNED NOT NULL AUTO_INCREMENT, '
            . 'note TEXT DEFAULT NULL, '
            . 'created_at DATETIME DEFAULT NULL, '
            . 'PRIMARY KEY (ID)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';

        $insert = 'INSERT INTO tbl_demo_notes (note, created_at) VALUES ("hello", "2026-01-01 00:00:00")';

        $this->assertTrue(
            validate_plugin_schema_sql($create, 'demo'),
            'A CREATE TABLE on a table owned by the plugin must pass'
        );

        $this->assertTrue(
            validate_plugin_schema_sql($insert, 'demo'),
            'An INSERT into a table owned by the plugin must pass'
        );
    }

    /**
     * CREATE INDEX / ALTER TABLE ADD on an owned table stay allowed (2.6).
     *
     * @return void
     */
    public function testIndexAndAlterAddStatementsPass()
    {
        $this->assertTrue(
            validate_plugin_schema_sql('CREATE INDEX idx_demo_note ON tbl_demo_notes (note)', 'demo'),
            'CREATE INDEX on an owned table must pass'
        );

        $this->assertTrue(
            validate_plugin_schema_sql('ALTER TABLE tbl_demo_notes ADD COLUMN author VARCHAR(60) DEFAULT NULL', 'demo'),
            'ALTER TABLE ... ADD on an owned table must pass'
        );
    }

    // =========================================================================
    // Manifest integrity (2.7)
    // =========================================================================

    /**
     * The manifest hash is deterministic and independent of discovery order.
     *
     * @return void
     */
    public function testManifestHashIsDeterministic()
    {
        $dir = $this->createTempPluginFixture();

        $this->assertSame(
            plugin_manifest_hash($dir),
            plugin_manifest_hash($dir),
            'The same plugin directory must always hash to the same digest'
        );
    }

    /**
     * Only plugin.ini plus PHP files are covered by the manifest.
     *
     * @return void
     */
    public function testManifestIgnoresNonCodeFiles()
    {
        $dir = $this->createTempPluginFixture();
        $before = plugin_manifest_hash($dir);

        file_put_contents($dir . '/README.md', 'documentation');

        $this->assertSame(
            $before,
            plugin_manifest_hash($dir),
            'Non-PHP assets must not invalidate the manifest'
        );
    }

    /**
     * Editing a PHP file after install changes the digest (tamper detection).
     *
     * @return void
     */
    public function testManifestDetectsModifiedPhpFile()
    {
        $dir = $this->createTempPluginFixture();
        $recorded = plugin_manifest_hash($dir);

        $this->assertTrue(plugin_manifest_verify($dir, $recorded));

        file_put_contents($dir . '/functions.php', "<?php // injected payload\n");

        $this->assertFalse(
            plugin_manifest_verify($dir, $recorded),
            'A modified PHP file must invalidate the recorded manifest'
        );
    }

    /**
     * Adding or removing a PHP file after install changes the digest.
     *
     * @return void
     */
    public function testManifestDetectsAddedAndRemovedPhpFiles()
    {
        $dir = $this->createTempPluginFixture();
        $recorded = plugin_manifest_hash($dir);

        file_put_contents($dir . '/extra.php', "<?php // added\n");
        $this->assertFalse(plugin_manifest_verify($dir, $recorded));

        unlink($dir . '/extra.php');
        $this->assertTrue(plugin_manifest_verify($dir, $recorded));

        unlink($dir . '/functions.php');
        $this->assertFalse(
            plugin_manifest_verify($dir, $recorded),
            'A removed PHP file must invalidate the recorded manifest'
        );
    }

    /**
     * The manifest is verifiable only as a full sha256 hex digest.
     *
     * @return void
     */
    public function testManifestRequiresWellFormedDigest()
    {
        $dir = $this->createTempPluginFixture();

        $this->assertFalse(plugin_manifest_is_hash(null));
        $this->assertFalse(plugin_manifest_is_hash(''));
        $this->assertFalse(plugin_manifest_is_hash('abc123'));
        $this->assertFalse(plugin_manifest_is_hash(str_repeat('g', 64)));
        $this->assertTrue(plugin_manifest_is_hash(str_repeat('a', 64)));

        $this->assertFalse(
            plugin_manifest_verify($dir, 'not-a-hash'),
            'A malformed manifest must never verify'
        );
        $this->assertFalse(
            plugin_manifest_verify($dir, null),
            'A missing manifest must never verify'
        );
    }

    /**
     * A manifest mismatch blocks activation (2.7).
     *
     * @return void
     */
    public function testManifestMismatchBlocksActivation()
    {
        $this->requireWritablePluginRoot();

        $dirName = $this->createInstalledPluginDir();
        $service = $this->createPluginService();
        $recorded = plugin_manifest_hash(APP_PLUGIN . $dirName);

        $this->assertTrue(
            $service->isPluginManifestValid(array(
                'plugin_directory' => $dirName,
                'plugin_manifest' => $recorded,
            )),
            'An untouched plugin must pass the activation guard'
        );

        file_put_contents(APP_PLUGIN . $dirName . '/plugin.php', "<?php // injected payload\n");

        $this->assertFalse(
            $service->isPluginManifestValid(array(
                'plugin_directory' => $dirName,
                'plugin_manifest' => $recorded,
            )),
            'Activation must be refused when the plugin files changed after install'
        );
    }

    /**
     * A missing manifest blocks activation: pre-existing rows fail closed (2.7).
     *
     * @return void
     */
    public function testMissingManifestBlocksActivation()
    {
        $service = $this->createPluginService();

        $this->assertFalse(
            $service->isPluginManifestValid(array(
                'plugin_directory' => 'hello-world',
                'plugin_manifest' => null,
            )),
            'A plugin installed before the manifest existed must not be activated'
        );

        $this->assertFalse(
            $service->isPluginManifestValid(array(
                'plugin_directory' => '',
                'plugin_manifest' => str_repeat('a', 64),
            )),
            'A blank plugin directory must never verify'
        );

        $this->assertFalse(
            $service->isPluginManifestValid(array(
                'plugin_directory' => '..',
                'plugin_manifest' => str_repeat('a', 64),
            )),
            'A traversing plugin directory must never verify'
        );
    }

    /**
     * A malformed manifest submitted to the service is dropped, not stored.
     *
     * @return void
     */
    public function testServiceDropsMalformedManifest()
    {
        $service = $this->createPluginService();

        $service->setPluginManifest('not-a-sha256-digest');
        $this->assertNull(
            $this->readPrivateProperty($service, 'manifest'),
            'A malformed manifest must not be persisted'
        );

        $valid = str_repeat('b', 64);
        $service->setPluginManifest($valid);
        $this->assertSame(
            $valid,
            $this->readPrivateProperty($service, 'manifest'),
            'A well-formed manifest must be kept'
        );
    }

    // =========================================================================
    // Audit log (2.9)
    // =========================================================================

    /**
     * Activating a plugin appends a JSON audit line (2.9).
     *
     * @return void
     */
    public function testAuditLogLineIsWrittenOnActivation()
    {
        $logDir = $this->createTempDir();
        $manifest = str_repeat('c', 64);

        $written = plugin_audit_log('plugin_activated', array(
            'plugin_id' => 42,
            'plugin_name' => 'Demo Plugin',
            'plugin_directory' => 'demo-plugin',
            'plugin_manifest' => $manifest,
            'outcome' => 'activated',
        ), $logDir);

        $this->assertTrue($written, 'plugin_audit_log() must report a successful write');

        $logFile = $logDir . '/plugin-audit-' . date('Y-m-d') . '.jsonl';
        $this->assertFileExists($logFile);

        $lines = array_values(array_filter(explode(PHP_EOL, (string)file_get_contents($logFile))));
        $this->assertCount(1, $lines, 'Exactly one audit line must be appended');

        $entry = json_decode($lines[0], true);

        $this->assertIsArray($entry, 'Each audit line must be valid JSON');
        $this->assertArrayHasKey('timestamp', $entry);
        $this->assertArrayHasKey('user_agent', $entry);
        $this->assertSame('plugin_activated', $entry['action']);
        $this->assertSame(42, (int)$entry['context']['plugin_id']);
        $this->assertSame('Demo Plugin', $entry['context']['plugin_name']);
        $this->assertSame($manifest, $entry['context']['plugin_manifest']);
        $this->assertSame('activated', $entry['context']['outcome']);
    }

    /**
     * Rejected actions are logged with the refusal outcome (2.7 + 2.9).
     *
     * @return void
     */
    public function testAuditLogRecordsManifestRejection()
    {
        $logDir = $this->createTempDir();

        $this->assertTrue(plugin_audit_log('plugin_manifest_rejected', array(
            'plugin_id' => 7,
            'plugin_manifest' => null,
            'outcome' => 'activation_refused',
        ), $logDir));

        $logFile = $logDir . '/plugin-audit-' . date('Y-m-d') . '.jsonl';
        $entry = json_decode(trim((string)file_get_contents($logFile)), true);

        $this->assertSame('plugin_manifest_rejected', $entry['action']);
        $this->assertSame('activation_refused', $entry['context']['outcome']);
    }

    /**
     * An empty action is not logged at all.
     *
     * @return void
     */
    public function testAuditLogRefusesEmptyAction()
    {
        $logDir = $this->createTempDir();

        $this->assertFalse(plugin_audit_log('', array(), $logDir));
        $this->assertFileDoesNotExist($logDir . '/plugin-audit-' . date('Y-m-d') . '.jsonl');
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * Invoke the private Authentication::checkAccessByLevel() mapping.
     *
     * @param string $control Action constant name used by the switch
     * @param string $level   Role under test
     * @return bool
     */
    private function checkAccessByLevel($control, $level)
    {
        $reflection = new ReflectionClass(Authentication::class);
        $method = $reflection->getMethod('checkAccessByLevel');

        // setAccessible() is a no-op from PHP 8.1 and deprecated from 8.5.
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }

        $authentication = $reflection->newInstanceWithoutConstructor();

        return (bool)$method->invoke($authentication, $control, $level);
    }

    /**
     * Build a PluginService with inert collaborators.
     *
     * @return PluginService
     */
    private function createPluginService()
    {
        return new PluginService(
            $this->createMock(PluginDao::class),
            $this->createMock(FormValidator::class),
            $this->createMock(Sanitize::class)
        );
    }

    /**
     * Create and track a temporary directory.
     *
     * @return string Absolute path
     */
    private function createTempDir()
    {
        $dir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . uniqid('scriptlog_', true);
        mkdir($dir, 0755, true);
        $this->tempDirs[] = $dir;

        return $dir;
    }

    /**
     * Create a plugin-shaped directory in the system temp dir.
     *
     * Contains plugin.ini, two PHP files, a nested PHP file and a non-PHP asset.
     *
     * @return string Absolute path
     */
    private function createTempPluginFixture()
    {
        $dir = $this->createTempDir();

        file_put_contents($dir . '/plugin.ini', "[INFO]\nplugin_name = \"Demo Plugin\"\n");
        file_put_contents($dir . '/demo.php', "<?php // demo plugin\n");
        file_put_contents($dir . '/functions.php', "<?php // helper functions\n");
        file_put_contents($dir . '/screenshot.png', 'not-really-a-png');

        mkdir($dir . '/lib', 0755, true);
        file_put_contents($dir . '/lib/helper.php', "<?php // nested helper\n");

        return $dir;
    }

    /**
     * Create a unique plugin directory inside the real plugin root.
     *
     * Skips the test when the plugin root cannot be written (read-only deploy).
     *
     * @return void
     */
    private function requireWritablePluginRoot()
    {
        if (!is_writable(APP_PLUGIN)) {
            $this->markTestSkipped('Plugin directory is not writable: ' . APP_PLUGIN);
        }
    }

    /**
     * Create a tracked plugin fixture under APP_PLUGIN and return its basename.
     *
     * @return string Directory name
     */
    private function createInstalledPluginDir()
    {
        $dirName = uniqid('zz-manifest-test-', false);
        $dir = rtrim(APP_PLUGIN, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $dirName;

        mkdir($dir, 0755, true);
        $this->tempDirs[] = $dir;

        file_put_contents($dir . '/plugin.ini', "[INFO]\nplugin_name = \"ZZ Manifest Test\"\n");
        file_put_contents($dir . '/plugin.php', "<?php // plugin bootstrap\n");
        file_put_contents($dir . '/functions.php', "<?php // plugin helpers\n");

        return $dirName;
    }

    /**
     * Read a private/protected property value via reflection.
     *
     * @param object $object   Object under test
     * @param string $property Property name
     * @return mixed
     */
    private function readPrivateProperty($object, $property)
    {
        $ref = new ReflectionProperty(get_class($object), $property);

        // setAccessible() is a no-op from PHP 8.1 and deprecated from 8.5.
        if (PHP_VERSION_ID < 80100) {
            $ref->setAccessible(true);
        }

        return $ref->getValue($object);
    }
}
