<?php

use PHPUnit\Framework\TestCase;

/**
 * Tests that entry points declare their utility tier before bootstrapping.
 */
class EntryPointTierTest extends TestCase
{
    /**
     * Absolute application root.
     *
     * @return string
     */
    private function appRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * Assert an entry point declares the expected tier before requiring main.php.
     *
     * @param string $relativePath Path relative to application root.
     * @param string $expectedTier Expected tier name.
     * @return void
     */
    private function assertEntryPointTier(string $relativePath, string $expectedTier): void
    {
        $path = $this->appRoot() . '/' . $relativePath;
        $this->assertFileExists($path);
        $source = (string) file_get_contents($path);

        $define = "define('SCRIPTLOG_ENTRY_TIER', '" . $expectedTier . "')";
        $definePosition = strpos($source, $define);
        $mainPosition = strpos($source, 'lib/main.php');

        $this->assertNotFalse($definePosition, $relativePath . ' must declare ' . $expectedTier . ' tier');
        $this->assertNotFalse($mainPosition, $relativePath . ' must require lib/main.php');
        $this->assertLessThan(
            $mainPosition,
            $definePosition,
            $relativePath . ' must declare the tier before requiring lib/main.php'
        );
    }

    /**
     * Admin entry scripts must declare the admin tier before main.php.
     *
     * @return void
     */
    public function testAdminEntryPointsDeclareAdminTier(): void
    {
        $entries = [
            'admin/index.php',
            'admin/login.php',
            'admin/signup.php',
            'admin/activate-user.php',
            'admin/captcha-forgot-pwd.php',
            'admin/captcha-login.php',
            'admin/fetch-tags.php',
            'admin/media-upload.php',
            'admin/recover-password.php',
            'admin/reset-password.php',
        ];

        foreach ($entries as $entry) {
            $this->assertEntryPointTier($entry, 'admin');
        }
    }

    /**
     * The API front controller must declare the API tier before main.php.
     *
     * @return void
     */
    public function testApiEntryPointDeclaresApiTier(): void
    {
        $this->assertEntryPointTier('api/index.php', 'api');
    }

    /**
     * The console entry script must declare the CLI tier before bootstrap.
     *
     * @return void
     */
    public function testConsoleEntryPointDeclaresCliTier(): void
    {
        $path = $this->appRoot() . '/bin/scriptlog';
        $this->assertFileExists($path);
        $source = (string) file_get_contents($path);

        $definePosition = strpos($source, "define('SCRIPTLOG_ENTRY_TIER', 'cli')");
        $commonPosition = strpos($source, "'common.php'");

        $this->assertNotFalse($definePosition);
        $this->assertNotFalse($commonPosition);
        $this->assertLessThan($commonPosition, $definePosition);
    }
}
