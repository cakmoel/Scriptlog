<?php

/**
 * Behaviour parity between the legacy query-string delivery methods and the
 * FrontRequestHandler implementations registered by Bootstrap.
 *
 * The handler path only runs when a ThemeRenderer exists, so every delta with
 * the legacy path is a production behaviour change. This suite pins the three
 * deltas found in plan/THEME_RENDERER_WIRING_FIX_PLAN.md §4:
 *
 *  - non-numeric IDs must 404 cheaply, without a database round-trip;
 *  - a missing record must 404;
 *  - an existing record must render the same template as the legacy path.
 *
 * It also guards against key drift between the legacy `switch` and the handler
 * registry, and pins the `download_identifier` global that the download
 * template reads.
 *
 * @category Tests
 * @package  Scriptlog\Tests\Unit\Handlers
 */

use PHPUnit\Framework\TestCase;
use Scriptlog\Controller\DownloadController;
use Scriptlog\Core\ThemeRendererInterface;
use Scriptlog\Handler\CategoryHandler;
use Scriptlog\Handler\DownloadHandler;
use Scriptlog\Handler\PageHandler;
use Scriptlog\Handler\PostHandler;
use Scriptlog\Service\FrontService;

require_once __DIR__ . '/../../bootstrap.php';

class HandlerParityTest extends TestCase
{
    /**
     * Registry keys touched by these tests, restored after each case.
     *
     * @var array<string, mixed>
     */
    private $registrySnapshot = [];

    /**
     * Capture the registry state and clear request superglobals.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->registrySnapshot = [
            'frontService'     => Registry::get('frontService'),
            'handlerRegistry'  => Registry::get('handlerRegistry'),
            'downloadController' => Registry::get('downloadController'),
        ];

        unset($_SERVER['REQUEST_URI']);
        unset($GLOBALS['download_identifier']);
    }

    /**
     * Restore the registry and remove the globals set by the handlers.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        foreach ($this->registrySnapshot as $key => $value) {
            Registry::set($key, $value);
        }

        unset($_SERVER['REQUEST_URI']);
        unset($GLOBALS['download_identifier']);

        parent::tearDown();
    }

    /**
     * Register a mocked FrontService so handlers resolve it.
     *
     * @param FrontService $service Mocked service.
     * @return void
     */
    private function installFrontService(FrontService $service): void
    {
        Registry::set('frontService', $service);
    }

    /**
     * The three handlers that must reject non-numeric IDs before querying.
     *
     * @return array<string, array{0: class-string, 1: string, 2: string}>
     */
    public function numericHandlerProvider(): array
    {
        return [
            'post' => [PostHandler::class, 'getSimplePost', 'single'],
            'page' => [PageHandler::class, 'getSimplePage', 'page'],
            'category' => [CategoryHandler::class, 'getSimpleTopic', 'category'],
        ];
    }

    /**
     * A non-numeric ID cannot match an integer primary key, so the handler
     * must 404 without touching the service (the legacy S7 guard).
     *
     * @param class-string $handlerClass Handler under test.
     * @param string       $serviceMethod Service method that must not run.
     * @param string       $template     Template the success path renders.
     * @return void
     *
     * @dataProvider numericHandlerProvider
     */
    public function testNonNumericIdRenders404WithoutQuerying(string $handlerClass, string $serviceMethod, string $template): void
    {
        $service = $this->createMock(FrontService::class);
        $service->expects($this->never())->method($serviceMethod);
        $this->installFrontService($service);

        $renderer = $this->createMock(ThemeRendererInterface::class);
        $renderer->expects($this->once())->method('render404');
        $renderer->expects($this->never())->method('render');

        $handler = new $handlerClass($renderer);
        $handler->handle(['key' => 'p', 'value' => 'abc']);
    }

    /**
     * A numeric ID that matches no record must 404.
     *
     * @param class-string $handlerClass Handler under test.
     * @param string       $serviceMethod Service method returning no record.
     * @param string       $template     Template the success path renders.
     * @return void
     *
     * @dataProvider numericHandlerProvider
     */
    public function testMissingRecordRenders404(string $handlerClass, string $serviceMethod, string $template): void
    {
        $service = $this->createMock(FrontService::class);
        $service->method($serviceMethod)->willReturn([]);
        $this->installFrontService($service);

        $renderer = $this->createMock(ThemeRendererInterface::class);
        $renderer->expects($this->once())->method('render404');
        $renderer->expects($this->never())->method('render');

        $handler = new $handlerClass($renderer);
        $handler->handle(['key' => 'p', 'value' => '42']);
    }

    /**
     * A numeric ID that matches a record must render the legacy template.
     *
     * @param class-string $handlerClass Handler under test.
     * @param string       $serviceMethod Service method returning a record.
     * @param string       $template     Expected template name.
     * @return void
     *
     * @dataProvider numericHandlerProvider
     */
    public function testExistingRecordRendersTemplate(string $handlerClass, string $serviceMethod, string $template): void
    {
        $service = $this->createMock(FrontService::class);
        $service->method($serviceMethod)->willReturn(['ID' => 42]);
        $this->installFrontService($service);

        $renderer = $this->createMock(ThemeRendererInterface::class);
        $renderer->expects($this->once())->method('render')->with($template);
        $renderer->expects($this->never())->method('render404');

        $handler = new $handlerClass($renderer);
        $handler->handle(['key' => 'p', 'value' => '42']);
    }

    /**
     * Invoke the private Bootstrap::registerHandlers() seam.
     *
     * @param ThemeRendererInterface|null $renderer Theme renderer.
     * @param DownloadController|null     $controller Download controller.
     * @return void
     */
    private function invokeRegisterHandlers($renderer, $controller): void
    {
        $method = new ReflectionMethod('Bootstrap', 'registerHandlers');

        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }

        $method->invoke(null, $renderer, $controller);
    }

    /**
     * Extract the query-string keys handled by the legacy switch.
     *
     * @return array<int, string>
     */
    private function legacyQueryStringKeys(): array
    {
        $source = file_get_contents(APP_ROOT . 'lib/core/HandleRequest.php');
        $this->assertIsString($source);

        preg_match_all("/case '([a-z]+)':/", $source, $matches);

        $keys = array_values(array_unique($matches[1]));
        // 'q' (search) is intentionally handler-less, and 'default' is not a
        // case label but the fallback branch.
        $keys = array_values(array_diff($keys, ['q']));

        sort($keys);

        return $keys;
    }

    /**
     * Every legacy key except 'q' must have a registered handler, and the
     * registry must not invent keys the legacy path cannot serve.
     *
     * @return void
     */
    public function testRegistryKeysMatchLegacyQueryStringKeys(): void
    {
        $renderer = $this->createMock(ThemeRendererInterface::class);
        $controller = $this->createMock(DownloadController::class);

        $this->invokeRegisterHandlers($renderer, $controller);

        $registry = Registry::get('handlerRegistry');
        $this->assertInstanceOf(HandlerRegistry::class, $registry);

        $registered = [];
        foreach (['p', 'pg', 'cat', 'tag', 'a', 'blog', 'privacy', 'download'] as $key) {
            if ($registry->has($key)) {
                $registered[] = $key;
            }
        }
        sort($registered);

        $this->assertSame($this->legacyQueryStringKeys(), $registered);
    }

    /**
     * The download handler must publish the identifier the template reads,
     * and must not register without a controller.
     *
     * @return void
     */
    public function testDownloadHandlerExposesIdentifierGlobal(): void
    {
        $renderer = $this->createMock(ThemeRendererInterface::class);
        $renderer->expects($this->once())->method('render')->with('download');

        $handler = new DownloadHandler($renderer, null);
        $handler->handle(['key' => 'download', 'value' => 'abc123']);

        $this->assertSame('abc123', $GLOBALS['download_identifier']);
    }

    /**
     * Without a download controller the registry must not advertise the key;
     * this documents the optional wiring in Bootstrap::registerHandlers().
     *
     * @return void
     */
    public function testDownloadKeyAbsentWithoutController(): void
    {
        $renderer = $this->createMock(ThemeRendererInterface::class);

        $this->invokeRegisterHandlers($renderer, null);

        $registry = Registry::get('handlerRegistry');
        $this->assertInstanceOf(HandlerRegistry::class, $registry);
        $this->assertFalse($registry->has('download'));
    }

    /**
     * Without a renderer the registry must stay untouched so the legacy path
     * keeps running (no database / CLI bootstrap).
     *
     * @return void
     */
    public function testRegisterHandlersIsNoOpWithoutRenderer(): void
    {
        Registry::set('handlerRegistry', null);

        $this->invokeRegisterHandlers(null, null);

        $this->assertNull(Registry::get('handlerRegistry'));
    }
}
