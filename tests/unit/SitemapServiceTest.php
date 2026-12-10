<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\SiteMapService;
use Scriptlog\Core\Sitemap;

/**
 * Unit tests for SiteMapService.
 *
 * Verifies that the root URL and every page are added to the sitemap and that
 * the index generation result is mapped onto the documented "0"/"1" strings.
 * The Sitemap collaborator is replaced with a mock so no XML is written.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Core\SiteMapService
 */
class SitemapServiceTest extends TestCase
{
    /**
     * Inject a mocked Sitemap and a fixed domain.
     *
     * @param Sitemap $sitemap Mocked sitemap
     * @return SiteMapService
     */
    private function makeService(Sitemap $sitemap): SiteMapService
    {
        $reflection = new ReflectionClass(SiteMapService::class);
        $service = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('sitemap')->setValue($service, $sitemap);
        $reflection->getProperty('domain')->setValue($service, 'https://example.test/');

        return $service;
    }

    /**
     * The constructor resolves the domain from settings and builds a Sitemap.
     *
     * @return void
     */
    public function testConstructorResolvesDomainAndSitemap(): void
    {
        $cache = &app_settings_cache();
        $previous = $cache;
        $cache = array('app_url' => 'https://example.test');

        try {
            $service = new SiteMapService();
            $reflection = new ReflectionClass($service);

            $this->assertSame(
                'https://example.test' . DIRECTORY_SEPARATOR,
                $reflection->getProperty('domain')->getValue($service)
            );
            $this->assertInstanceOf(Sitemap::class, $reflection->getProperty('sitemap')->getValue($service));
        } finally {
            $cache = $previous;
        }
    }

    /**
     * The root URL and each page are added, and a successful index write maps
     * to "1".
     *
     * @return void
     */
    public function testGenerateSitemapAddsRootAndPages(): void
    {
        $sitemap = $this->createMock(Sitemap::class);
        $calls = array();

        $sitemap->expects($this->exactly(3))
            ->method('addItem')
            ->willReturnCallback(function ($loc, $priority = Sitemap::DEFAULT_PRIORITY, $changefreq = null, $lastmod = null) use (&$calls, $sitemap) {
                $calls[] = array($loc, $priority, $changefreq, $lastmod);
                return $sitemap;
            });

        $sitemap->expects($this->once())
            ->method('createSitemapIndex')
            ->with('https://example.test/', 'Now')
            ->willReturn(null);

        $service = $this->makeService($sitemap);

        $pages = array(
            'https://example.test/post/1' => 'https://example.test/post/1',
            'https://example.test/post/2' => 'https://example.test/post/2',
        );

        $this->assertSame('1', $service->generateSitemap($pages));
        $this->assertSame(array('', '', ''), array_slice($calls[0], 0, 3));
        $this->assertSame('https://example.test/post/1', $calls[1][0]);
        $this->assertSame('https://example.test/post/2', $calls[2][0]);
    }

    /**
     * Null pages only add the root entry.
     *
     * @return void
     */
    public function testGenerateSitemapAcceptsNullPages(): void
    {
        $sitemap = $this->createMock(Sitemap::class);
        $sitemap->expects($this->once())->method('addItem')->with('', '', '');
        $sitemap->method('createSitemapIndex')->willReturn(null);

        $service = $this->makeService($sitemap);

        $this->assertSame('1', $service->generateSitemap(null));
    }

    /**
     * A non-empty index writer result maps to "0".
     *
     * @return void
     */
    public function testGenerateSitemapReturnsZeroWhenIndexIsNotEmpty(): void
    {
        $sitemap = $this->createMock(Sitemap::class);
        $sitemap->method('addItem')->willReturn($sitemap);
        $sitemap->method('createSitemapIndex')->willReturn('written');

        $service = $this->makeService($sitemap);

        $this->assertSame('0', $service->generateSitemap(array()));
    }
}
