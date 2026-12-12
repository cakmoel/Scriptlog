<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\DoctorCommand;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * Tests for DoctorCommand.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class DoctorCommandTest extends TestCase
{
    /**
     * @return void
     */
    public function testUsageMentionsNoDb(): void
    {
        $command = new DoctorCommand(__DIR__ . '/../../..');

        $this->assertStringContainsString('--no-db', $command->usage());
    }

    /**
     * @return void
     */
    public function testNoDbOptionProducesJsonWithoutDbProbeFailure(): void
    {
        $root = sys_get_temp_dir() . '/scriptlog-doctor-cmd-' . uniqid('', true);
        mkdir($root . '/public/cache', 0777, true);
        mkdir($root . '/public/log', 0777, true);
        mkdir($root . '/bin', 0777, true);
        file_put_contents($root . '/bin/.htaccess', "Require all denied\n");
        file_put_contents($root . '/config.php', "<?php\nreturn " . var_export(array(
            'db' => array('host' => '127.0.0.1', 'port' => '65000', 'name' => 'nope', 'user' => 'nope', 'pass' => 'nope'),
            'app' => array('key' => 'test-key', 'url' => 'https://example.com', 'defuse_key' => $root . '/missing-key.php'),
        ), true) . ";\n");
        file_put_contents($root . '/.env', "APP_ENV=local\n");

        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $command = new DoctorCommand($root);
        $input = Input::fromArgv(array('scriptlog', 'doctor', '--json', '--no-db'));
        $code = $command->execute($input, new Output($out, $err, false, 1));
        rewind($out);
        $payload = json_decode(stream_get_contents($out), true);

        $this->assertIsArray($payload);
        $this->assertSame('doctor', $payload['command']);
        $this->assertIsArray($payload['data']['checks']);
        $db = null;
        foreach ($payload['data']['checks'] as $check) {
            if ($check['check'] === 'Database connectivity') {
                $db = $check;
                break;
            }
        }
        $this->assertNotNull($db);
        $this->assertSame('WARN', $db['status']);

        // The exit code mirrors the aggregate result: SUCCESS only when no
        // check reported ERROR. Host-specific checks (extensions, patched
        // runtime) may legitimately fail on a given runner, so derive the
        // expectation from the payload instead of pinning it to 0.
        $hasFailure = false;
        foreach ($payload['data']['checks'] as $check) {
            if (($check['status'] ?? '') === 'ERROR') {
                $hasFailure = true;
                break;
            }
        }
        $this->assertSame($hasFailure ? 1 : 0, $code);

        $this->removeTree($root);
    }

    /**
     * @param string $path Path to remove
     * @return void
     */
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
