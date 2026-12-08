<?php defined('SCRIPTLOG') || define('SCRIPTLOG', true);
/**
 * ThemeService Test
 * 
 * Tests for theme business logic.
 * 
 * @category Tests
 * @version 1.0
 */

use PHPUnit\Framework\TestCase;

class ThemeServiceTest extends TestCase
{
    private $themeService;
    private $themeDaoMock;
    private $validatorMock;
    private $sanitizeMock;
    private $cacheVersionMock;

    protected function setUp(): void
    {
        $this->themeDaoMock = $this->createMock(\ThemeDao::class);
        $this->validatorMock = $this->createMock(\FormValidator::class);
        $this->sanitizeMock = $this->createMock(\Sanitize::class);
        $this->cacheVersionMock = $this->createMock(\Scriptlog\Service\CacheVersionInterface::class);

        $this->themeService = new \ThemeService(
            $this->themeDaoMock,
            $this->validatorMock,
            $this->sanitizeMock,
            $this->cacheVersionMock
        );
    }

    public function testSetThemeId(): void
    {
        $this->themeService->setThemeId(1);
        $this->assertTrue(true);
    }

    public function testSetThemeTitle(): void
    {
        $this->themeService->setThemeTitle('Test Theme');
        $this->assertTrue(true);
    }

    public function testSetThemeDescription(): void
    {
        $this->themeService->setThemeDescription('Test theme description');
        $this->assertTrue(true);
    }

    public function testSetThemeDesigner(): void
    {
        $this->themeService->setThemeDesigner('Test Designer');
        $this->assertTrue(true);
    }

    public function testSetThemeDirectory(): void
    {
        $this->themeService->setThemeDirectory('test-theme');
        $this->assertTrue(true);
    }

    /**
     * A path-like value must never be stored as a theme directory.
     *
     * @return void
     */
    public function testSetThemeDirectoryRejectsTraversalValue(): void
    {
        $this->themeService->setThemeDirectory('../../etc');

        $property = new \ReflectionProperty(\ThemeService::class, 'theme_directory');
        $property->setAccessible(true);

        $this->assertSame('', $property->getValue($this->themeService));
    }

    /**
     * A plain directory name is kept unchanged.
     *
     * @return void
     */
    public function testSetThemeDirectoryAcceptsPlainName(): void
    {
        $this->themeService->setThemeDirectory('valdur');

        $property = new \ReflectionProperty(\ThemeService::class, 'theme_directory');
        $property->setAccessible(true);

        $this->assertSame('valdur', $property->getValue($this->themeService));
    }

    /**
     * removeTheme() must refuse a stored directory that escapes the themes root.
     *
     * @return void
     */
    public function testRemoveThemeRejectsDirectoryOutsideThemesRoot(): void
    {
        $this->themeDaoMock->method('findTheme')
            ->willReturn(['ID' => 9, 'theme_directory' => '..']);

        $this->themeService->setThemeId(9);

        $this->expectException(\InvalidArgumentException::class);
        $this->themeService->removeTheme();
    }

    /**
     * removeTheme() still deletes the DB row when no directory is recorded.
     *
     * @return void
     */
    public function testRemoveThemeSkipsDirectoryDeletionWhenDirectoryIsEmpty(): void
    {
        $this->themeDaoMock->method('findTheme')
            ->willReturn(['ID' => 9, 'theme_directory' => '']);

        $this->themeDaoMock->expects($this->once())
            ->method('deleteTheme')
            ->willReturn(true);

        $this->themeService->setThemeId(9);

        $this->assertTrue($this->themeService->removeTheme());
    }

    public function testSetThemeStatus(): void
    {
        $this->themeService->setThemeStatus('Y');
        $this->assertTrue(true);
    }

    public function testGrabThemes(): void
    {
        $this->themeDaoMock->method('findThemes')->willReturn([]);
        $themes = $this->themeService->grabThemes();
        $this->assertIsArray($themes);
    }

    public function testGrabTheme(): void
    {
        $this->themeDaoMock->method('findTheme')->willReturn(['ID' => 1, 'theme_title' => 'Test Theme']);
        $theme = $this->themeService->grabTheme(1);
        $this->assertIsArray($theme);
    }

    public function testTotalThemes(): void
    {
        $this->themeDaoMock->method('totalThemeRecords')->willReturn(3);
        $total = $this->themeService->totalThemes();
        $this->assertEquals(3, $total);
    }

    public function testIsThemeExists(): void
    {
        $this->themeDaoMock->method('themeExists')->willReturn(true);
        $exists = $this->themeService->isThemeExists('Test Theme');
        $this->assertTrue($exists);
    }

    public function testActivateInstalledTheme(): void
    {
        $this->cacheVersionMock->expects($this->once())
            ->method('bumpWithin')
            ->willReturnCallback(function (callable $work) {
                return $work();
            });

        $this->themeDaoMock->expects($this->once())
            ->method('activateTheme')
            ->with(1, $this->sanitizeMock)
            ->willReturn(true);

        $this->themeService->setThemeId(1);
        $result = $this->themeService->activateInstalledTheme();
        $this->assertTrue($result);
    }

    public function testActivateInstalledThemeAbortsWhenCacheBumpFails(): void
    {
        $this->cacheVersionMock->expects($this->once())
            ->method('bumpWithin')
            ->willReturn(false);
        $this->themeDaoMock->expects($this->never())->method('activateTheme');

        $this->themeService->setThemeId(1);
        $this->assertFalse($this->themeService->activateInstalledTheme());
    }

    public function testActivateInstalledThemeFailsWhenThemeWriteFails(): void
    {
        $this->cacheVersionMock->expects($this->once())
            ->method('bumpWithin')
            ->willReturnCallback(function (callable $work) {
                $result = $work();

                return $result === false ? false : $result;
            });

        $this->themeDaoMock->expects($this->once())
            ->method('activateTheme')
            ->willReturn(false);

        $this->themeService->setThemeId(1);
        $this->assertFalse($this->themeService->activateInstalledTheme());
    }

    public function testDeactivateInstalledTheme(): void
    {
        $this->cacheVersionMock->expects($this->once())
            ->method('bumpWithin')
            ->willReturnCallback(function (callable $work) {
                return $work();
            });

        $this->themeDaoMock->expects($this->once())
            ->method('deactivateTheme')
            ->with(1, $this->sanitizeMock)
            ->willReturn(true);

        $this->themeService->setThemeId(1);
        $result = $this->themeService->deactivateInstalledTheme();
        $this->assertTrue($result);
    }
}
