<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Controller\DownloadController;
use Scriptlog\Service\FrontService;
use Scriptlog\Core\Registry;
use Scriptlog\Core\ThemeRendererInterface;
use Scriptlog\Handler\ArchiveHandler;
use Scriptlog\Handler\BlogHandler;
use Scriptlog\Handler\CategoryHandler;
use Scriptlog\Handler\DownloadHandler;
use Scriptlog\Handler\HomeHandler;
use Scriptlog\Handler\PostHandler;
use Scriptlog\Handler\PrivacyHandler;
use Scriptlog\Handler\TagHandler;

/**
 * Unit tests for the front request handlers.
 *
 * The theme renderer is mocked, and the front service is placed in the
 * Registry only for the tests that need it (restored afterwards).
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Handler\PostHandler
 */
class FrontHandlersTest extends TestCase
{
    /**
     * Mocked theme renderer.
     *
     * @var ThemeRendererInterface&\PHPUnit\Framework\MockObject\MockObject
     */
    private $renderer;

    /**
     * Registry front-service snapshot.
     *
     * @var mixed
     */
    private $previousFrontService;

    /**
     * Download identifier snapshot.
     *
     * @var mixed
     */
    private $previousDownloadIdentifier;

    /**
     * Prepare the renderer mock and snapshot globals.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->renderer = $this->createMock(ThemeRendererInterface::class);
        $this->previousFrontService = Registry::isKeySet('frontService') ? Registry::get('frontService') : null;
        $this->previousDownloadIdentifier = isset($GLOBALS['download_identifier']) ? $GLOBALS['download_identifier'] : null;
    }

    /**
     * Restore globals.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Registry::set('frontService', $this->previousFrontService);
        $GLOBALS['download_identifier'] = $this->previousDownloadIdentifier;
    }

    /**
     * Handlers without validation render their template directly.
     *
     * @return void
     */
    public function testSimpleHandlersRenderTheirTemplate(): void
    {
        $cases = array(
            array('home', HomeHandler::class),
            array('blog', BlogHandler::class),
            array('privacy', PrivacyHandler::class),
            array('tag', TagHandler::class),
            array('archive', ArchiveHandler::class),
        );

        foreach ($cases as $case) {
            list($template, $handlerClass) = $case;

            $renderer = $this->createMock(ThemeRendererInterface::class);
            $renderer->expects($this->once())->method('render')->with($template);

            $handler = new $handlerClass($renderer);
            $handler->handle(array('value' => 'anything'));
        }
    }

    /**
     * A non-numeric post ID fails fast with a 404.
     *
     * @return void
     */
    public function testPostHandlerRejectsNonNumericId(): void
    {
        $this->renderer->expects($this->once())->method('render404');

        $handler = new PostHandler($this->renderer);
        $handler->handle(array('value' => 'abc'));
    }

    /**
     * A numeric post ID without a front service returns a 404.
     *
     * @return void
     */
    public function testPostHandlerRejectsNumericIdWithoutService(): void
    {
        Registry::set('frontService', null);
        $this->renderer->expects($this->once())->method('render404');

        $handler = new PostHandler($this->renderer);
        $handler->handle(array('value' => '5'));
    }

    /**
     * A missing post returns a 404.
     *
     * @return void
     */
    public function testPostHandlerRejectsMissingPost(): void
    {
        $frontService = $this->createMock(FrontService::class);
        $frontService->method('getSimplePost')->with(5)->willReturn(array());
        Registry::set('frontService', $frontService);

        $this->renderer->expects($this->once())->method('render404');

        $handler = new PostHandler($this->renderer);
        $handler->handle(array('value' => '5'));
    }

    /**
     * An existing post renders the single template.
     *
     * @return void
     */
    public function testPostHandlerRendersExistingPost(): void
    {
        $frontService = $this->createMock(FrontService::class);
        $frontService->method('getSimplePost')->with(5)->willReturn(array('ID' => 5));
        Registry::set('frontService', $frontService);

        $this->renderer->expects($this->once())->method('render')->with('single');

        $handler = new PostHandler($this->renderer);
        $handler->handle(array('value' => '5'));
    }

    /**
     * A non-numeric category ID fails fast with a 404.
     *
     * @return void
     */
    public function testCategoryHandlerRejectsNonNumericId(): void
    {
        $this->renderer->expects($this->once())->method('render404');

        $handler = new CategoryHandler($this->renderer);
        $handler->handle(array('value' => 'news'));
    }

    /**
     * A missing category returns a 404.
     *
     * @return void
     */
    public function testCategoryHandlerRejectsMissingCategory(): void
    {
        $frontService = $this->createMock(FrontService::class);
        $frontService->method('getSimpleTopic')->with(3)->willReturn(array());
        Registry::set('frontService', $frontService);

        $this->renderer->expects($this->once())->method('render404');

        $handler = new CategoryHandler($this->renderer);
        $handler->handle(array('value' => '3'));
    }

    /**
     * An existing category renders the category template.
     *
     * @return void
     */
    public function testCategoryHandlerRendersExistingCategory(): void
    {
        $frontService = $this->createMock(FrontService::class);
        $frontService->method('getSimpleTopic')->with(3)->willReturn(array('ID' => 3));
        Registry::set('frontService', $frontService);

        $this->renderer->expects($this->once())->method('render')->with('category');

        $handler = new CategoryHandler($this->renderer);
        $handler->handle(array('value' => '3'));
    }

    /**
     * The download page exposes the identifier to the template.
     *
     * @return void
     */
    public function testDownloadHandlerRendersDownloadPage(): void
    {
        $_SERVER['REQUEST_URI'] = '/download/abc-123';

        $this->renderer->expects($this->once())->method('render')->with('download');

        $handler = new DownloadHandler($this->renderer);
        $handler->handle(array('value' => 'abc-123'));

        $this->assertSame('abc-123', $GLOBALS['download_identifier']);
    }

    /**
     * File download requests are delegated to the download controller.
     *
     * @return void
     */
    public function testDownloadHandlerDelegatesFileRequests(): void
    {
        $_SERVER['REQUEST_URI'] = '/download/abc-123/file';

        $controller = $this->createMock(DownloadController::class);
        $controller->expects($this->once())->method('download')->with('abc-123');

        $this->renderer->expects($this->never())->method('render');

        $handler = new DownloadHandler($this->renderer, $controller);
        $handler->handle(array('value' => 'abc-123/file'));
    }
}
