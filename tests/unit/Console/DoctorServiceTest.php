<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Service\DoctorService;

/**
 * Tests for DoctorService.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class DoctorServiceTest extends TestCase
{
    /** @var string */
    private $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/scriptlog-doctor-' . uniqid('', true);
        mkdir($this->root . '/public/cache', 0777, true);
        mkdir($this->root . '/public/log', 0777, true);
        mkdir($this->root . '/bin', 0777, true);
        file_put_contents($this->root . '/bin/.htaccess', "Require all denied\n");
        file_put_contents($this->root . '/config.php', "<?php\nreturn " . var_export(array(
            'db' => array('host' => 'localhost', 'port' => '3306', 'name' => 'blogware_test', 'user' => 'root', 'pass' => ''),
            'app' => array('key' => 'test-key', 'url' => 'https://example.com', 'defuse_key' => $this->root . '/storage/key.php'),
            'mail' => array('mail' => array('smtp_host' => 'smtp.example.com')),
        ), true) . ";\n");
        mkdir($this->root . '/storage', 0777, true);
        file_put_contents($this->root . '/storage/key.php', "<?php\nreturn 'key';\n");
        file_put_contents($this->root . '/.env', "APP_ENV=local\n");
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
    }

    public function testRunChecksIncludesExpectedChecks(): void
    {
        $service = new DoctorService($this->root);
        $results = $service->runChecks(true);
        $names = array();
        foreach ($results as $result) {
            $names[] = $result['check'];
        }

        $this->assertContains('Disk space', $names);
        $this->assertContains('Defuse key path', $names);
        $this->assertContains('HTTPS application URL', $names);
        $this->assertContains('SCRIPTLOG guards', $names);
        $this->assertContains('SMTP settings', $names);
        $this->assertContains('Permalink setting', $names);
    }

    public function testNoDbSkipsDatabaseConnectivity(): void
    {
        $service = new DoctorService($this->root);
        $results = $service->runChecks(true);
        foreach ($results as $result) {
            if ($result['check'] === 'Database connectivity') {
                $this->assertSame('WARN', $result['status']);
                $this->assertStringContainsString('skipped', strtolower($result['message']));
                return;
            }
        }
        $this->fail('Database connectivity check missing');
    }

    public function testDefuseKeyMissingIsWarning(): void
    {
        unlink($this->root . '/storage/key.php');
        $service = new DoctorService($this->root);
        $results = $service->runChecks(true);
        $found = null;
        foreach ($results as $result) {
            if ($result['check'] === 'Defuse key path') {
                $found = $result;
                break;
            }
        }
        $this->assertNotNull($found);
        $this->assertSame('WARN', $found['status']);
    }

    public function testHttpsCheckWarnsForHttpUrl(): void
    {
        file_put_contents($this->root . '/config.php', "<?php\nreturn " . var_export(array(
            'db' => array('host' => 'localhost', 'port' => '3306', 'name' => 'blogware_test', 'user' => 'root', 'pass' => ''),
            'app' => array('key' => 'test-key', 'url' => 'http://example.com', 'defuse_key' => $this->root . '/storage/key.php'),
        ), true) . ";\n");
        $service = new DoctorService($this->root);
        $results = $service->runChecks(true);
        foreach ($results as $result) {
            if ($result['check'] === 'HTTPS application URL') {
                $this->assertSame('WARN', $result['status']);
                return;
            }
        }
        $this->fail('HTTPS check missing');
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            if (file_exists($path)) {
                unlink($path);
            }
            return;
        }
        $items = scandir($path);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $this->removeTree($path . DIRECTORY_SEPARATOR . $item);
        }
        rmdir($path);
    }
}
