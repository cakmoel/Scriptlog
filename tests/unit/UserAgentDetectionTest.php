<?php
/**
 * UserAgentDetectionTest
 *
 * Unit tests for the user-agent helpers in lib/utility/get-os.php
 * (get_os, get_operating_system, get_linux_distro) and
 * lib/utility/get-browser-name.php (get_browser_name).
 *
 * @category Tests
 */

use PHPUnit\Framework\TestCase;

class UserAgentDetectionTest extends TestCase
{
    /**
     * Snapshot of $_SERVER.
     *
     * @var array
     */
    private $serverSnapshot;

    /**
     * Snapshot superglobals.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->serverSnapshot = $_SERVER;
    }

    /**
     * Restore superglobals.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_SERVER = $this->serverSnapshot;
    }

    /**
     * Detect the OS from a user agent.
     *
     * @param string $agent User agent
     * @return array{0: string, 1: string} get_os() and get_operating_system()
     */
    private function detect($agent)
    {
        $_SERVER['HTTP_USER_AGENT'] = $agent;

        return array(get_os(), get_operating_system());
    }

    /**
     * Windows, Mac and Linux agents map to their OS names.
     *
     * @return void
     */
    public function testOperatingSystemDetection(): void
    {
        $this->assertSame('Windows 10', $this->detect('Mozilla/5.0 (Windows NT 10.0; Win64; x64)')[0]);
        $this->assertSame('Mac OS X', $this->detect('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)')[0]);
        $this->assertSame('Ubuntu', $this->detect('Mozilla/5.0 (X11; Ubuntu; Linux x86_64)')[0]);
        $this->assertSame('Android', $this->detect('Mozilla/5.0 (Linux; Android 13)')[0]);
        $this->assertSame('iPhone', $this->detect('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0)')[0]);

        $this->assertSame('Windows', $this->detect('Mozilla/5.0 (Windows NT 10.0; Win64; x64)')[1]);
        $this->assertSame('Mac', $this->detect('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)')[1]);
        $this->assertSame('Linux', $this->detect('Mozilla/5.0 (X11; Ubuntu; Linux x86_64)')[1]);
    }

    /**
     * Without a user agent the platform itself is reported.
     *
     * @return void
     */
    public function testOperatingSystemWithoutUserAgent(): void
    {
        unset($_SERVER['HTTP_USER_AGENT']);

        $this->assertSame(php_uname('s'), get_os());
        $this->assertSame(php_uname('s'), get_operating_system());
    }

    /**
     * get_linux_distro reads the real /etc/*-release files on Linux.
     *
     * @return void
     */
    public function testLinuxDistro(): void
    {
        if (strtolower(substr(PHP_OS, 0, 5)) !== 'linux') {
            $this->markTestSkipped('Linux only');
        }

        $vars = get_linux_distro();

        $this->assertIsArray($vars);
        $this->assertNotEmpty($vars);
        $this->assertArrayHasKey('ID', $vars);
    }

    /**
     * Browser names, versions and platforms are parsed from the agent.
     *
     * @return void
     */
    public function testBrowserNameDetection(): void
    {
        $chrome = $this->browserFor('Mozilla/5.0 (Windows NT 10.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');
        $this->assertSame('Chrome', $chrome['name']);
        $this->assertSame('windows', $chrome['platform']);
        $this->assertSame('120.0.0.0', $chrome['version']);

        $firefox = $this->browserFor('Mozilla/5.0 (X11; Linux x86_64; rv:109.0) Gecko/20100101 Firefox/115.0');
        $this->assertSame('Mozilla Firefox', $firefox['name']);
        $this->assertSame('linux', $firefox['platform']);
        $this->assertSame('115.0', $firefox['version']);

        $safari = $this->browserFor('Mozilla/5.0 (Macintosh; Intel Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15');
        $this->assertSame('Apple Safari', $safari['name']);
        $this->assertSame('mac', $safari['platform']);
        $this->assertSame('17.0', $safari['version']);

        $ie = $this->browserFor('Mozilla/5.0 (compatible; MSIE 10.0; Windows NT 6.1; Trident/6.0)');
        $this->assertSame('Internet Explorer', $ie['name']);
        $this->assertSame('10.0', $ie['version']);

        $opera = $this->browserFor('Opera/9.80 (Windows NT 6.0) Presto/2.12.388 Version/12.14');
        $this->assertSame('Opera', $opera['name']);

        $netscape = $this->browserFor('Mozilla/5.0 (Windows; U; WinNT4.0) Netscape/7.1');
        $this->assertSame('Netscape', $netscape['name']);
    }

    /**
     * Run get_browser_name() against a user agent.
     *
     * @param string $agent User agent
     * @return array
     */
    private function browserFor($agent)
    {
        $_SERVER['HTTP_USER_AGENT'] = $agent;

        return get_browser_name();
    }

    /**
     * An unrecognised agent reports Unknown and a "?" version.
     *
     * @return void
     */
    public function testBrowserNameUnknown(): void
    {
        $unknown = $this->browserFor('curl other/');

        $this->assertSame('Unknown', $unknown['name']);
        $this->assertSame('Unknown', $unknown['platform']);
        $this->assertSame('?', $unknown['version']);
    }

}
