<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Controller\LocaleController;

/**
 * Unit tests for LocaleController.
 *
 * switch() ends in a redirect (or sends headers), so the redirect-target
 * resolution - where all the open-redirect hardening lives - is exercised
 * directly through reflection.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Controller\LocaleController
 */
class LocaleControllerTest extends TestCase
{
    /**
     * Controller under test.
     *
     * @var LocaleController
     */
    private $controller;

    /**
     * Reflection handle on resolveRedirect().
     *
     * @var ReflectionMethod
     */
    private $resolveRedirect;

    /**
     * Prepare the controller and reflected method.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->controller = new LocaleController();
        $this->resolveRedirect = new ReflectionMethod(LocaleController::class, 'resolveRedirect');
        if (PHP_VERSION_ID < 80100) {
            $this->resolveRedirect->setAccessible(true);
        }
    }

    /**
     * Resolve a raw redirect value.
     *
     * @param string $redirect Raw value
     * @return string
     */
    private function resolve(string $redirect): string
    {
        return $this->resolveRedirect->invoke($this->controller, $redirect);
    }

    /**
     * Empty and whitespace-only values resolve to an empty path.
     *
     * @return void
     */
    public function testEmptyRedirectsResolveToEmptyString(): void
    {
        $this->assertSame('', $this->resolve(''));
        $this->assertSame('', $this->resolve("  \t\n"));
    }

    /**
     * Absolute and protocol-relative URLs are rejected (no open redirect).
     *
     * @return void
     */
    public function testExternalRedirectsAreRejected(): void
    {
        $this->assertSame('', $this->resolve('https://evil.example'));
        $this->assertSame('', $this->resolve('//evil.example'));
        $this->assertSame('', $this->resolve('javascript://evil'));
    }

    /**
     * Backslash paths are rejected.
     *
     * @return void
     */
    public function testBackslashRedirectsAreRejected(): void
    {
        $this->assertSame('', $this->resolve('\\\\evil.example'));
    }

    /**
     * Site-relative paths are kept and stripped of the leading slash.
     *
     * @return void
     */
    public function testRelativePathsAreKept(): void
    {
        $this->assertSame('relative/path', $this->resolve('relative/path'));
        $this->assertSame('blog?page=2', $this->resolve('/blog?page=2'));
        $this->assertSame('', $this->resolve('/'));
    }

    /**
     * The query string survives while the path is normalised.
     *
     * @return void
     */
    public function testQueryStringIsPreserved(): void
    {
        $this->assertSame('?x=1', $this->resolve('?x=1'));
        $this->assertSame('index.php/post/1?x=y', $this->resolve('/index.php/post/1?x=y'));
    }
}
