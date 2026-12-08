<?php
/**
 * PhpRuntimeSecurityHardeningTest
 *
 * Production-hardening coverage for the PHP runtime security guard:
 *
 * 1. `PhpRuntimeSecurityGuard::renderUnavailable()` must return a generic 503
 *    without disclosing the PHP version, advisory text, file paths or traces.
 * 2. `scriptlog_apply_error_display_policy()` must keep PHP diagnostics visible
 *    in development but suppress them everywhere else, even when php.ini sets
 *    `display_errors=On`.
 *
 * @category Test
 * @license  MIT
 * @version  1.0.0
 */

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\PhpRuntimeSecurityGuard;

/**
 * Class PhpRuntimeSecurityHardeningTest
 */
class PhpRuntimeSecurityHardeningTest extends TestCase
{
    /**
     * Temporary files created by a test, removed on tearDown.
     *
     * @var array<int, string>
     */
    private $tempFiles = array();

    /**
     * Remove temporary files created by a test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }

        $this->tempFiles = array();

        parent::tearDown();
    }

    /**
     * Run a PHP snippet in a separate process and return its combined output.
     *
     * A separate process is required for both concerns: the 503 helper calls
     * exit(), and the display policy mutates process-wide INI state.
     *
     * @param string                $body PHP body (without the opening tag)
     * @param array<string, string> $env  Environment assignments for the child
     * @return array{0: string, 1: int} Combined output and exit code
     */
    private function runProbe(string $body, array $env = array()): array
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'scriptlog_hardening_' . bin2hex(random_bytes(8)) . '.php';
        file_put_contents($path, "<?php\n" . $body . "\n");
        $this->tempFiles[] = $path;

        $assignments = '';

        foreach ($env as $key => $value) {
            $assignments .= $key . '=' . escapeshellarg($value) . ' ';
        }

        $output = array();
        $exitCode = 0;

        exec(
            $assignments . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($path) . ' 2>&1',
            $output,
            $exitCode
        );

        return array(implode("\n", $output), $exitCode);
    }

    /**
     * PHP source that boots lib/common.php (and optionally the guard class).
     *
     * @param string $root      Repository root
     * @param bool   $withGuard Include the guard class
     * @return string
     */
    private function bootstrap(string $root, bool $withGuard = true): string
    {
        $code = 'require ' . var_export($root . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'common.php', true) . ";\n";

        if ($withGuard) {
            $code .= 'require ' . var_export($root . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'PhpRuntimeSecurityGuard.php', true) . ";\n";
        }

        return $code;
    }

    /**
     * The 503 helper must exist on the guard class.
     *
     * @return void
     */
    public function testRenderUnavailableIsAvailable(): void
    {
        $this->assertTrue(
            method_exists(PhpRuntimeSecurityGuard::class, 'renderUnavailable'),
            'PhpRuntimeSecurityGuard::renderUnavailable() must exist'
        );
    }

    /**
     * A browser request gets a generic text 503 and no diagnostic detail.
     *
     * @return void
     */
    public function testRenderUnavailableReturnsGenericText503(): void
    {
        $root = dirname(__DIR__, 2);

        $body = $this->bootstrap($root)
            . "register_shutdown_function(function () { echo '|status=' . http_response_code(); });\n"
            . "Scriptlog\\Core\\PhpRuntimeSecurityGuard::renderUnavailable();\n";

        list($output, $exitCode) = $this->runProbe($body);

        $this->assertSame(0, $exitCode, 'The 503 helper should exit cleanly. Output: ' . $output);
        $this->assertStringContainsString('Service temporarily unavailable.', $output);
        $this->assertStringContainsString('|status=503', $output);
        $this->assertStringNotContainsString(PHP_VERSION, $output, 'The PHP version must never reach the client.');
        $this->assertStringNotContainsString('Unsupported PHP runtime', $output);
        $this->assertStringNotContainsString('CVE', $output);
        $this->assertStringNotContainsString('PhpRuntimeSecurityGuard', $output);
    }

    /**
     * An API request gets a JSON 503 instead of a blank 500.
     *
     * @return void
     */
    public function testRenderUnavailableReturnsJsonForApi(): void
    {
        $root = dirname(__DIR__, 2);

        $body = $this->bootstrap($root)
            . "define('API_BASE_PATH', '/api/v1');\n"
            . "Scriptlog\\Core\\PhpRuntimeSecurityGuard::renderUnavailable();\n";

        list($output, $exitCode) = $this->runProbe($body);

        $this->assertSame(0, $exitCode);

        $decoded = json_decode(trim($output), true);

        $this->assertIsArray($decoded, 'API 503 body must be valid JSON. Output: ' . $output);
        $this->assertSame('service_unavailable', $decoded['error']);
        $this->assertArrayHasKey('message', $decoded);
        $this->assertStringNotContainsString(PHP_VERSION, $output);
        $this->assertStringNotContainsString('CVE', $output);
    }

    /**
     * The display policy helper must exist.
     *
     * @return void
     */
    public function testErrorDisplayPolicyIsAvailable(): void
    {
        $this->assertTrue(
            function_exists('scriptlog_apply_error_display_policy'),
            'scriptlog_apply_error_display_policy() must be declared in lib/utility/app-environment.php'
        );
    }

    /**
     * Development keeps display_errors exactly as the host configured it.
     *
     * @return void
     */
    public function testDevelopmentPolicyKeepsDisplayErrorsEnabled(): void
    {
        $previous = ini_get('display_errors');
        ini_set('display_errors', '1');

        try {
            $this->assertTrue(scriptlog_apply_error_display_policy(true));
            $this->assertTrue(
                scriptlog_is_truthy_environment_value(ini_get('display_errors')),
                'display_errors must stay on in development'
            );
        } finally {
            if ($previous !== false) {
                ini_set('display_errors', (string) $previous);
            }
        }
    }

    /**
     * Production disables client-facing diagnostics but keeps server logging.
     *
     * @return void
     */
    public function testProductionPolicyDisablesDisplayAndKeepsLogging(): void
    {
        $root = dirname(__DIR__, 2);

        $body = $this->bootstrap($root, false)
            . "ini_set('display_errors', '1');\n"
            . "ini_set('display_startup_errors', '1');\n"
            . "scriptlog_apply_error_display_policy(false);\n"
            . "echo 'display=' . (scriptlog_is_truthy_environment_value(ini_get('display_errors')) ? 'on' : 'off') . PHP_EOL;\n"
            . "echo 'startup=' . (scriptlog_is_truthy_environment_value(ini_get('display_startup_errors')) ? 'on' : 'off') . PHP_EOL;\n"
            . "echo 'log=' . (scriptlog_is_truthy_environment_value(ini_get('log_errors')) ? 'on' : 'off') . PHP_EOL;\n";

        list($output) = $this->runProbe($body);

        $this->assertStringContainsString('display=off', $output);
        $this->assertStringContainsString('startup=off', $output);
        $this->assertStringContainsString('log=on', $output);
    }

    /**
     * With no explicit argument the policy follows APP_DEVELOPMENT.
     *
     * @return void
     */
    public function testPolicyFollowsAppDevelopment(): void
    {
        $root = dirname(__DIR__, 2);

        $body = $this->bootstrap($root, false)
            . "ini_set('display_errors', '1');\n"
            . "scriptlog_apply_error_display_policy();\n"
            . "echo 'display=' . (scriptlog_is_truthy_environment_value(ini_get('display_errors')) ? 'on' : 'off') . PHP_EOL;\n";

        list($productionOutput) = $this->runProbe($body, array('APP_ENV' => 'production'));
        $this->assertStringContainsString('display=off', $productionOutput);

        list($localOutput) = $this->runProbe($body, array('APP_ENV' => 'local'));
        $this->assertStringContainsString('display=on', $localOutput);
    }

    /**
     * The strict-mode failure is catchable, keeps the version server-side, and
     * renders the generic 503 instead of the diagnostic message.
     *
     * @return void
     */
    public function testStrictModeFailureRendersGenericResponse(): void
    {
        $root = dirname(__DIR__, 2);

        $body = $this->bootstrap($root)
            . "try {\n"
            . "    Scriptlog\\Core\\PhpRuntimeSecurityGuard::enforce(null, '7.4.0');\n"
            . "    echo 'NO_EXCEPTION' . PHP_EOL;\n"
            . "} catch (\\RuntimeException \$e) {\n"
            . "    echo 'caught=' . (strpos(\$e->getMessage(), '7.4.0') !== false ? 'version' : 'noversion') . PHP_EOL;\n"
            . "    Scriptlog\\Core\\PhpRuntimeSecurityGuard::renderUnavailable();\n"
            . "}\n";

        list($output) = $this->runProbe($body, array('SCRIPTLOG_STRICT_PHP_SECURITY' => '1'));

        $this->assertStringContainsString('caught=version', $output, 'enforce() must throw with the version for server-side logging.');
        $this->assertStringContainsString('Service temporarily unavailable.', $output);
        $this->assertStringNotContainsString('7.4.0', $output, 'The version must not reach the client response.');
        $this->assertStringNotContainsString('Unsupported PHP runtime', $output);
    }

    /**
     * lib/main.php must wire the policy and the clean 503 catch.
     *
     * @return void
     */
    public function testMainPhpWiresHardening(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/lib/main.php');

        $this->assertIsString($source);
        $this->assertStringContainsString('scriptlog_apply_error_display_policy()', $source);
        $this->assertStringContainsString('PhpRuntimeSecurityGuard::enforce()', $source);
        $this->assertStringContainsString('PhpRuntimeSecurityGuard::renderUnavailable()', $source);
        $this->assertStringContainsString('catch (\\RuntimeException $e)', $source);
    }
}
