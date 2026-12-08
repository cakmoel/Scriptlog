<?php
/**
 * SubdirectoryRuntimeTest
 *
 * Regression tests for the sub-directory runtime fixes that follow the
 * installer fix in plan/SUBDIRECTORY_INSTALL_FIX_PLAN.md. An install under
 * http://localhost/weblog/ must keep the /weblog prefix when the application
 * redirects after a locale change, when it sends a not-yet-installed request
 * to the installer, and when it builds query-string URLs.
 *
 * @category UnitTests
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 * @since    Since Release 1.10.1
 */

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\Util;

/**
 * SubdirectoryRuntimeTest
 *
 * @category UnitTests
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 * @since    Since Release 1.10.1
 */
class SubdirectoryRuntimeTest extends TestCase
{
    /**
     * Saved $_SERVER values so each test leaves the environment untouched.
     *
     * @var array<string, mixed>
     */
    private $serverBackup = [];

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $this->serverBackup = $_SERVER;
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;

        parent::tearDown();
    }

    /**
     * Invoke LocaleController::resolveRedirect() for the current environment.
     *
     * @param string $redirect Raw redirect value.
     * @return string
     */
    private function resolveLocaleRedirect(string $redirect): string
    {
        $controller = new \Scriptlog\Controller\LocaleController();
        $method = new \ReflectionMethod($controller, 'resolveRedirect');

        return (string)$method->invoke($controller, $redirect);
    }

    /**
     * Read a repository file relative to the project root.
     *
     * @param string $relativePath Path relative to the project root.
     * @return string
     */
    private function readSource(string $relativePath): string
    {
        $path = realpath(__DIR__ . '/../../' . $relativePath);

        $this->assertNotFalse($path, $relativePath . ' must exist');

        return (string)file_get_contents($path);
    }

    /**
     * A post-switch redirect that carries the install base must be reduced to
     * a path relative to the front controller.
     *
     * @return void
     */
    public function testLocaleRedirectStripsInstallBasePath()
    {
        $appDir = basename(rtrim(APP_ROOT, '/\\'));
        $basePath = '/' . $appDir;
        $_SERVER['DOCUMENT_ROOT'] = dirname(APP_ROOT);
        $_SERVER['SCRIPT_NAME'] = $basePath . '/index.php';

        $this->assertSame('blog', $this->resolveLocaleRedirect($basePath . '/blog'));
        $this->assertSame('', $this->resolveLocaleRedirect($basePath));
        $this->assertSame('', $this->resolveLocaleRedirect($basePath . '/'));
    }

    /**
     * Query strings on the redirect target must survive normalisation.
     *
     * @return void
     */
    public function testLocaleRedirectKeepsQueryString()
    {
        $appDir = basename(rtrim(APP_ROOT, '/\\'));
        $basePath = '/' . $appDir;
        $_SERVER['DOCUMENT_ROOT'] = dirname(APP_ROOT);
        $_SERVER['SCRIPT_NAME'] = $basePath . '/index.php';

        $this->assertSame('blog?page=2', $this->resolveLocaleRedirect($basePath . '/blog?page=2'));
    }

    /**
     * A root install must keep root-relative redirects as-is.
     *
     * @return void
     */
    public function testLocaleRedirectForRootInstall()
    {
        $_SERVER['DOCUMENT_ROOT'] = APP_ROOT;
        $_SERVER['SCRIPT_NAME'] = '/index.php';

        $this->assertSame('blog', $this->resolveLocaleRedirect('/blog'));
    }

    /**
     * External redirect targets must collapse to the installation home.
     *
     * @return void
     */
    public function testLocaleRedirectRejectsExternalTargets()
    {
        $appDir = basename(rtrim(APP_ROOT, '/\\'));
        $_SERVER['DOCUMENT_ROOT'] = dirname(APP_ROOT);
        $_SERVER['SCRIPT_NAME'] = '/' . $appDir . '/index.php';

        $this->assertSame('', $this->resolveLocaleRedirect('https://evil.example/x'));
        $this->assertSame('', $this->resolveLocaleRedirect('//evil.example/x'));
        $this->assertSame('', $this->resolveLocaleRedirect('\\\\evil.example'));
        $this->assertSame('', $this->resolveLocaleRedirect(''));
    }

    /**
     * Removing the language parameter must preserve the install base path.
     *
     * @return void
     */
    public function testRemoveQueryArgKeepsSubdirectoryBasePath()
    {
        $this->assertSame(
            '/weblog/admin/index.php?load=dashboard',
            Util::remove_query_arg('lang', '/weblog/admin/index.php?load=dashboard&lang=fr')
        );

        $this->assertSame(
            '/weblog/admin/index.php?load=dashboard',
            Util::remove_query_arg('lang', '/weblog/admin/index.php?lang=fr&load=dashboard')
        );
    }

    /**
     * Removing the only query parameter must not leave a dangling question mark.
     *
     * @return void
     */
    public function testRemoveQueryArgDropsEmptyQueryString()
    {
        $this->assertSame(
            '/weblog/admin/index.php',
            Util::remove_query_arg('lang', '/weblog/admin/index.php?lang=fr')
        );
    }

    /**
     * A root install must keep working exactly as before.
     *
     * @return void
     */
    public function testRemoveQueryArgKeepsRootInstallPath()
    {
        $this->assertSame(
            '/admin/index.php?load=dashboard',
            Util::remove_query_arg('lang', '/admin/index.php?load=dashboard&lang=fr')
        );
    }

    /**
     * add_query_arg() exercises Util::http_build_url(), which used to resolve
     * strip flags against the missing utilphp\util class and fatal instead of
     * returning a URL.
     *
     * @return void
     */
    public function testAddQueryArgBuildsUrlWithoutFatal()
    {
        $this->assertSame(
            '/weblog/admin/index.php?load=dashboard&lang=fr',
            Util::add_query_arg('lang', 'fr', '/weblog/admin/index.php?load=dashboard')
        );
    }

    /**
     * admin/index.php must not re-prefix /admin/ onto a sub-directory URL.
     *
     * @return void
     */
    public function testAdminLanguageSwitchDoesNotPrefixAdminAgain()
    {
        $source = $this->readSource('admin/index.php');

        $this->assertStringContainsString(
            "Util::remove_query_arg('lang'",
            $source,
            'admin/index.php should remove the lang parameter with Util::remove_query_arg()'
        );

        $this->assertStringNotContainsString(
            "'/admin/' . ltrim(",
            $source,
            'admin/index.php must not prepend /admin/ to an already-based URL'
        );
    }

    /**
     * The installer redirect must use the resolved install base path instead of
     * dirname(dirname($_SERVER["PHP_SELF"])), which drops the sub-directory.
     *
     * @return void
     */
    public function testInstallRedirectUsesResolvedBasePath()
    {
        $source = $this->readSource('lib/main.php');

        $this->assertStringContainsString(
            'APP_HOSTNAME . $basePath . \'/install\'',
            $source,
            'lib/main.php must build the installer redirect from $basePath'
        );

        $this->assertStringNotContainsString(
            'dirname(dirname(',
            $source,
            'lib/main.php must not derive the install base from dirname(dirname(...))'
        );
    }

    /**
     * The early-404 allow-list must accept index.php and /locale, both of which
     * are valid front-controller entry points.
     *
     * @return void
     */
    public function testEarlyNotFoundListAcceptsIndexAndLocale()
    {
        $source = $this->readSource('lib/main.php');

        $this->assertStringContainsString(
            "'/^\\/index\\.php\\/?$/i'",
            $source,
            'lib/main.php early-404 patterns must allow /index.php'
        );

        $this->assertStringContainsString(
            "'/^\\/locale\\/?$/D'",
            $source,
            'lib/main.php early-404 patterns must allow /locale'
        );
    }

    /**
     * Every shipped rewrite configuration must forward /locale to index.php,
     * otherwise the route the router and whitelist already support is a 404.
     *
     * @return void
     */
    public function testLocaleRouteIsRewrittenToFrontController()
    {
        $files = [
            '.htaccess',
            'htaccess.sample.md',
            'install/include/setup.php',
            'lib/utility/write-htaccess.php',
        ];

        foreach ($files as $file) {
            $this->assertStringContainsString(
                '|locale|download|',
                $this->readSource($file),
                $file . ' must rewrite the /locale route to index.php'
            );
        }
    }
}
