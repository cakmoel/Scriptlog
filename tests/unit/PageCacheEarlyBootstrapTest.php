<?php
/**
 * PageCacheEarlyBootstrapTest
 *
 * Covers F11 (early page-cache serve): the guard that decides whether a
 * request may bypass the full bootstrap, the curated utility list, and a
 * subprocess test proving that lib/utility/page-cache-bootstrap.php serves a fresh
 * cache file with per-request CSP nonce and comment-form CSRF token refreshed.
 *
 * The guard is pure (constants + superglobals), so it can be exercised
 * in-process. The serve path exits the process, so it is asserted from a
 * child PHP process instead.
 *
 * @category Test
 * @license  MIT
 * @version  1.0.0
 */

use PHPUnit\Framework\TestCase;

/**
 * Class PageCacheEarlyBootstrapTest
 */
class PageCacheEarlyBootstrapTest extends TestCase
{
    /**
     * Original $_SERVER superglobal.
     *
     * @var array
     */
    private $originalServer;

    /**
     * Original $_GET superglobal.
     *
     * @var array
     */
    private $originalGet;

    /**
     * Original $_COOKIE superglobal.
     *
     * @var array
     */
    private $originalCookie;

    /**
     * Temporary files created by a test.
     *
     * @var array<int, string>
     */
    private $tempFiles = array();

    /**
     * Cache file created by the subprocess test (removed in tearDown).
     *
     * @var string|null
     */
    private $cacheFile = null;

    /**
     * Application root without trailing separator.
     *
     * @var string
     */
    private $appRoot;

    /**
     * Prepare a canonical anonymous front-controller GET request.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->appRoot = dirname(__DIR__, 2);

        $this->originalServer = $_SERVER;
        $this->originalGet = $_GET;
        $this->originalCookie = $_COOKIE;

        require_once $this->appRoot . '/lib/utility/page-cache-bootstrap.php';

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_SERVER['SCRIPT_FILENAME'] = $this->appRoot . '/index.php';
        unset($_SERVER['HTTP_HX_REQUEST'], $_SERVER['HTTPS']);
        $_GET = array();
        $_COOKIE = array();
    }

    /**
     * Restore superglobals and remove temporary files.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_SERVER = $this->originalServer;
        $_GET = $this->originalGet;
        $_COOKIE = $this->originalCookie;

        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        if (is_string($this->cacheFile) && is_file($this->cacheFile)) {
            @unlink($this->cacheFile);
        }
    }

    /**
     * A plain anonymous GET for the front controller may use the early path.
     *
     * @return void
     */
    public function testAppliesForAnonymousFrontControllerGet(): void
    {
        $this->assertTrue(scriptlog_page_cache_early_applies());
    }

    /**
     * Only GET requests are cacheable.
     *
     * @return void
     */
    public function testRejectsNonGetRequest(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';

        $this->assertFalse(scriptlog_page_cache_early_applies());
    }

    /**
     * HTMX fragment requests must never receive a stored full page.
     *
     * @return void
     */
    public function testRejectsHtmxRequest(): void
    {
        $_SERVER['HTTP_HX_REQUEST'] = 'true';

        $this->assertFalse(scriptlog_page_cache_early_applies());
    }

    /**
     * Search requests embed user input and must never be served cross-user.
     *
     * @param string $parameter Query-string parameter under test
     * @return void
     *
     * @dataProvider searchParameterProvider
     */
    public function testRejectsSearchQueryParameters(string $parameter): void
    {
        $_GET[$parameter] = 'anything';

        $this->assertFalse(scriptlog_page_cache_early_applies());
    }

    /**
     * Query-string parameters that mark a search/locale request.
     *
     * @return array<string, array<int, string>>
     */
    public function searchParameterProvider(): array
    {
        return array(
            'search' => array('search'),
            's' => array('s'),
            'q' => array('q'),
            'switch-lang' => array('switch-lang'),
        );
    }

    /**
     * The /search route is excluded as well as the query-string modes.
     *
     * @return void
     */
    public function testRejectsSearchPath(): void
    {
        $_SERVER['REQUEST_URI'] = '/search';

        $this->assertFalse(scriptlog_page_cache_early_applies());
    }

    /**
     * Any authenticated cookie marks the visitor as non-anonymous.
     *
     * @param string $cookie Authentication cookie name
     * @return void
     *
     * @dataProvider authCookieProvider
     */
    public function testRejectsAuthenticatedCookies(string $cookie): void
    {
        $_COOKIE[$cookie] = 'token';

        $this->assertFalse(scriptlog_page_cache_early_applies());
    }

    /**
     * Cookie names that identify an authenticated visitor.
     *
     * @return array<string, array<int, string>>
     */
    public function authCookieProvider(): array
    {
        return array(
            'remember-me' => array('scriptlog_auth'),
            'validator' => array('scriptlog_validator'),
            'selector' => array('scriptlog_selector'),
        );
    }

    /**
     * A persisted locale choice changes document language and translations.
     *
     * @return void
     */
    public function testRejectsLocaleCookie(): void
    {
        $_COOKIE['scriptlog_locale'] = 'es';

        $this->assertFalse(scriptlog_page_cache_early_applies());
    }

    /**
     * lib/main.php is shared by admin/, api/ and standalone scripts; only the
     * front controller participates in the page cache.
     *
     * @return void
     */
    public function testRejectsNonFrontControllerScript(): void
    {
        $_SERVER['SCRIPT_FILENAME'] = $this->appRoot . '/admin/login.php';

        $this->assertFalse(scriptlog_page_cache_early_applies());
    }

    /**
     * Admin, API and installer paths never use the public page cache.
     *
     * @param string $path Request path under test
     * @return void
     *
     * @dataProvider excludedPathProvider
     */
    public function testRejectsAdminApiInstallPaths(string $path): void
    {
        $_SERVER['REQUEST_URI'] = $path;

        $this->assertFalse(scriptlog_page_cache_early_applies());
    }

    /**
     * Request paths that must fall through to the full bootstrap.
     *
     * @return array<string, array<int, string>>
     */
    public function excludedPathProvider(): array
    {
        return array(
            'admin root' => array('/admin'),
            'admin script' => array('/admin/login.php'),
            'api root' => array('/api'),
            'api endpoint' => array('/api/v1/posts'),
            'installer' => array('/install/index.php'),
        );
    }

    /**
     * The curated utility list must only reference real files: a typo would
     * silently disable the optimisation (the guard falls back to full
     * bootstrap) rather than fail loudly.
     *
     * @return void
     */
    public function testUtilityListOnlyReferencesExistingFiles(): void
    {
        $utilityDirectory = $this->appRoot . '/lib/utility/';
        $files = scriptlog_page_cache_early_utilities();

        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $this->assertFileExists($utilityDirectory . $file);
        }
    }

    /**
     * In the test process all core utilities are loaded, so the dependency
     * guard must report ready.
     *
     * @return void
     */
    public function testDependenciesReadyInTestProcess(): void
    {
        $this->assertTrue(scriptlog_page_cache_early_dependencies_ready());
    }

    /**
     * Serve a stored page in a child process and prove the dynamic markup was
     * refreshed for the current request.
     *
     * A child process is required because page_cache_serve() exits, and because
     * the early path defines constants (CSP_NONCE, SCRIPTLOG) that are already
     * fixed in the PHPUnit process.
     *
     * @return void
     */
    public function testEarlyServeRefreshesNonceAndCsrf(): void
    {
        if (!function_exists('exec')) {
            $this->markTestSkipped('exec() is required for the subprocess test');
        }

        // The early path deliberately refuses to start without config.php
        // (APP_KEY, app URL). CI's database-free unit job does not materialize
        // one, so skip rather than assert the fallback path.
        if (!is_file($this->appRoot . '/config.php')) {
            $this->markTestSkipped('config.php is required for the early-cache subprocess');
        }

        $uri = '/?p=early-cache-test-' . bin2hex(random_bytes(6));
        $key = md5('http' . 'localhost' . $uri . '|g=7');
        $this->cacheFile = APP_CACHE_DIR . $key . '.html';

        $sessionPath = '/tmp/opencode/early-cache-sessions';
        if (!is_dir($sessionPath)) {
            @mkdir($sessionPath, 0755, true);
        }

        $probe = $this->writeProbe($this->buildProbeSource($uri));

        $output = array();
        $exitCode = 0;

        exec(
            'SESSION_SAVE_PATH=' . escapeshellarg($sessionPath) . ' '
            . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($probe) . ' 2>&1',
            $output,
            $exitCode
        );

        $result = implode("\n", $output);

        $this->assertSame(0, $exitCode, 'Child process failed: ' . $result);
        $this->assertStringNotContainsString('NOT_SERVED', $result, 'Early path did not serve the cache file: ' . $result);
        $this->assertStringNotContainsString('CACHED_NONCE_MARKER', $result, 'Cached CSP nonce was not refreshed');
        $this->assertStringNotContainsString('CACHED_CSRF_MARKER', $result, 'Cached CSRF token was not refreshed');
        $this->assertStringNotContainsString('Scriptlog Cache Generated', $result, 'Storage marker leaked into the served body');
        $this->assertMatchesRegularExpression('/nonce="[A-Za-z0-9+\/=]{20,}"/', $result);
        $this->assertMatchesRegularExpression('/name="csrf" value="[0-9a-f]{40,}"/', $result);
    }

    /**
     * Build the child PHP source for the early-serve probe.
     *
     * The child bootstraps only what lib/main.php provides before the early
     * serve (common constants, Composer, the alias map) and seeds the settings
     * memo so page_cache_ttl() never touches the database.
     *
     * @param string $uri Request URI used to compute the cache key
     * @return string PHP source without the opening tag
     */
    private function buildProbeSource(string $uri): string
    {
        $root = var_export($this->appRoot, true);
        $requestUri = var_export($uri, true);

        return <<<PHP
define('SCRIPTLOG_TEST_MODE', true);
error_reporting(E_ALL);
ini_set('display_errors', '1');

\$root = {$root};

\$_SERVER['REQUEST_METHOD'] = 'GET';
\$_SERVER['REQUEST_URI'] = {$requestUri};
\$_SERVER['HTTP_HOST'] = 'localhost';
\$_SERVER['SCRIPT_FILENAME'] = \$root . '/index.php';
unset(\$_SERVER['HTTP_HX_REQUEST'], \$_SERVER['HTTPS']);
\$_GET = array();
\$_COOKIE = array();

require \$root . '/lib/common.php';
require \$root . '/lib/vendor/autoload.php';

\$aliasMap = require \$root . '/lib/autoload-aliases-map.php';
spl_autoload_register(static function (\$className) use (\$aliasMap) {
    if (isset(\$aliasMap[\$className])) {
        class_alias(\$aliasMap[\$className], \$className);
    }
});

require \$root . '/lib/utility/app-settings.php';
\$settings = &app_settings_cache();
\$settings = array('cache_lifetime' => '3600', 'cache_generation' => '7');

require \$root . '/lib/utility/page-cache.php';

\$path = page_cache_path(page_cache_key());
\$html = '<!DOCTYPE html><html><head><script nonce="CACHED_NONCE_MARKER">x</script></head>'
    . '<body><form method="post"><input type="hidden" name="csrf" value="CACHED_CSRF_MARKER"></form></body></html>'
    . "\\n<!-- Scriptlog Cache Generated: probe -->";
file_put_contents(\$path, \$html);

require \$root . '/lib/utility/page-cache-bootstrap.php';

scriptlog_serve_page_cache_early(\$root);

echo "NOT_SERVED\\n";
echo 'CSP_NONCE_DEFINED=' . (defined('CSP_NONCE') ? 'yes' : 'no') . "\\n";
PHP;
    }

    /**
     * Persist probe source to a temporary file.
     *
     * @param string $body PHP body without the opening tag
     * @return string Absolute path
     */
    private function writeProbe(string $body): string
    {
        $directory = '/tmp/opencode';
        if (!is_dir($directory)) {
            $directory = sys_get_temp_dir();
        }

        $path = $directory . '/scriptlog_early_cache_probe_' . bin2hex(random_bytes(6)) . '.php';
        file_put_contents($path, "<?php\n" . $body . "\n");
        $this->tempFiles[] = $path;

        return $path;
    }
}
