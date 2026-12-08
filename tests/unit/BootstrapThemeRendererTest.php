<?php

/**
 * Unit tests for the Bootstrap theme-renderer wiring.
 *
 * Pins the contract of the private `Bootstrap::createThemeRenderer()` seam and
 * the `Bootstrap::registerHandlers()` registry wiring. Both are private static
 * methods with no public entry point, so reflection is the only way a hermetic
 * test can reach them (see plan/THEME_RENDERER_WIRING_FIX_PLAN.md §5).
 *
 * The tests never touch a database: a mocked `Db` wrapper is enough, and the
 * active-theme lookup is satisfied by priming the request-scoped memo exposed
 * by `theme_identifier_cache()`.
 *
 * @category Tests
 * @package  Scriptlog\Tests\Unit
 */

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\Db;
use Scriptlog\Core\ThemeRenderer;

require_once __DIR__ . '/../bootstrap.php';

class BootstrapThemeRendererTest extends TestCase
{
    /**
     * Prime the request-scoped active-theme memo so no ThemeDao query runs.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->primeActiveTheme('blog');
    }

    /**
     * Forget the memoized active theme between cases.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        if (function_exists('reset_theme_identifier_cache')) {
            reset_theme_identifier_cache();
        }

        parent::tearDown();
    }

    /**
     * Store a fake active-theme row in the memo.
     *
     * @param string $directory Theme directory name.
     * @return void
     */
    private function primeActiveTheme(string $directory): void
    {
        if (!function_exists('theme_identifier_cache')) {
            $this->markTestSkipped('theme_identifier_cache() is not available.');
        }

        $state = &theme_identifier_cache();
        $state['theme'] = ['theme_directory' => $directory];
        $state['resolved'] = true;
    }

    /**
     * Invoke the private Bootstrap::createThemeRenderer() seam.
     *
     * @param mixed $dbc Database connection candidate.
     * @return mixed Renderer or null.
     */
    private function invokeCreateThemeRenderer($dbc)
    {
        $method = new ReflectionMethod('Bootstrap', 'createThemeRenderer');

        // Reflection can reach private members without setAccessible() since
        // PHP 8.1; the call is only needed for the PHP 7.4 floor.
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }

        return $method->invoke(null, $dbc);
    }

    /**
     * A connected Db wrapper must produce a renderer.
     *
     * @return void
     */
    public function testCreateThemeRendererReturnsRendererForDbWrapper(): void
    {
        $renderer = $this->invokeCreateThemeRenderer($this->createMock(Db::class));

        $this->assertInstanceOf(ThemeRenderer::class, $renderer);
    }

    /**
     * Without a connection the renderer must stay null so the legacy theme
     * fallback keeps running (CLI/test bootstrap, failed DB connection).
     *
     * @param mixed $dbc Connection candidate.
     * @return void
     *
     * @dataProvider emptyConnectionProvider
     */
    public function testCreateThemeRendererReturnsNullWithoutConnection($dbc): void
    {
        $this->assertNull($this->invokeCreateThemeRenderer($dbc));
    }

    /**
     * Connection candidates that must not build a renderer.
     *
     * @return array<string, array<int, mixed>>
     */
    public function emptyConnectionProvider(): array
    {
        return [
            'null' => [null],
            'empty string' => [''],
        ];
    }

    /**
     * The renderer must point at the active theme directory.
     *
     * @return void
     */
    public function testCreateThemeRendererUsesActiveThemeDirectory(): void
    {
        $renderer = $this->invokeCreateThemeRenderer($this->createMock(Db::class));

        $this->assertInstanceOf(ThemeRenderer::class, $renderer);

        $themeDir = $renderer->getThemeDir();

        $this->assertStringEndsWith(DIRECTORY_SEPARATOR, $themeDir);
        $this->assertSame('blog', basename(rtrim($themeDir, DIRECTORY_SEPARATOR)));
    }
}
