<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * GetWebserverConfigFilenameTest
 *
 * Covers lib/utility/get-webserver-config-filename.php.
 *
 * @category class
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 */
final class GetWebserverConfigFilenameTest extends TestCase
{
    /**
     * Web servers listed as supported inside get_sisfo()
     * (install/install-layout.php) mapped to the config file ScriptLog
     * generates for them.
     *
     * @var array<string, string>
     */
    private const SUPPORTED_SERVERS = [
        'Apache'       => '.htaccess',
        'LiteSpeed'    => '.htaccess',
        'nginx'        => 'nginx-rewrites.conf',
        'Microsoft-IIS' => 'web.config',
        'Caddy'        => '.htaccess',
        'lighttpd'     => '.htaccess',
        'Hiawatha'     => '.htaccess',
        'Tengine'      => '.htaccess',
        'openresty'    => '.htaccess',
    ];

    public function testFunctionExists(): void
    {
        $this->assertTrue(function_exists('get_webserver_config_filename'));
    }

    public function testNginxReturnsNginxConfig(): void
    {
        $this->assertSame('nginx-rewrites.conf', get_webserver_config_filename('Nginx'));
        $this->assertSame('nginx-rewrites.conf', get_webserver_config_filename('nginx'));
    }

    public function testApacheAndLiteSpeedReturnHtaccess(): void
    {
        $this->assertSame('.htaccess', get_webserver_config_filename('Apache'));
        $this->assertSame('.htaccess', get_webserver_config_filename('LiteSpeed'));
    }

    public function testIisReturnsWebConfig(): void
    {
        $this->assertSame('web.config', get_webserver_config_filename('Microsoft-IIS'));
        $this->assertSame('web.config', get_webserver_config_filename('IIS'));
    }

    public function testUnknownServerFallsBackToHtaccess(): void
    {
        $this->assertSame('.htaccess', get_webserver_config_filename('Caddy'));
        $this->assertSame('.htaccess', get_webserver_config_filename('Hiawatha v10.11'));
        $this->assertSame('.htaccess', get_webserver_config_filename(''));
        $this->assertSame('.htaccess', get_webserver_config_filename('totally-unknown'));
    }

    /**
     * check_web_server() (install/include/check-engine.php) reports the raw
     * SERVER_SOFTWARE token, which is often lowercase ("nginx"), while
     * detect_web_server() returns normalized names ("Nginx"). Both must map
     * to the same file.
     */
    public function testMatchingIsCaseInsensitive(): void
    {
        foreach (['Nginx', 'NGINX', 'nginx', 'nGiNx'] as $variant) {
            $this->assertSame(
                'nginx-rewrites.conf',
                get_webserver_config_filename($variant),
                "variant $variant must resolve to the nginx config"
            );
        }
    }

    /**
     * Every web server declared supported in get_sisfo() must resolve to a
     * real ScriptLog config filename, keeping the three lists aligned.
     *
     * @dataProvider supportedServerProvider
     */
    public function testSupportedServersMapToExpectedConfig(string $server, string $expected): void
    {
        $this->assertSame($expected, get_webserver_config_filename($server));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public function supportedServerProvider(): array
    {
        $cases = [];
        foreach (self::SUPPORTED_SERVERS as $server => $expected) {
            $cases[$server] = [$server, $expected];
        }

        return $cases;
    }
}
