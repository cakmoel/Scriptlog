<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * WriteNginxConfigTest
 *
 * Covers lib/utility/write-nginx-config.php:
 *   read_nginx_config_template()  - rendered Nginx server-block body
 *   write_nginx_config()          - privileged atomic file writer
 *
 * @category class
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  2.0
 */
final class WriteNginxConfigTest extends TestCase
{
    public function testReadNginxConfigTemplateExists(): void
    {
        $this->assertTrue(function_exists('read_nginx_config_template'));
    }

    public function testReadNginxConfigTemplateReturnsNonEmptyString(): void
    {
        $content = read_nginx_config_template('yes');
        $this->assertIsString($content);
        $this->assertNotEmpty($content);
    }

    public function testTemplateEmitsHttpAndHttpsListeners(): void
    {
        $content = read_nginx_config_template('yes');
        $this->assertStringContainsString('listen 80;', $content);
        $this->assertStringContainsString('listen [::]:80;', $content);
        $this->assertStringContainsString('listen 443 ssl http2;', $content);
        $this->assertStringContainsString('listen [::]:443 ssl http2;', $content);
    }

    public function testServerNameIsParameterizedAndNotHardcoded(): void
    {
        $default = read_nginx_config_template('yes');
        $this->assertStringContainsString('server_name _;', $default);

        $custom = read_nginx_config_template('yes', 'tastybites.scriptlog.my.id');
        $this->assertStringContainsString('server_name tastybites.scriptlog.my.id;', $custom);

        $other = read_nginx_config_template('yes', 'example.com');
        $this->assertStringContainsString('server_name example.com;', $other);
        $this->assertNotSame($custom, $other);

        # The CloudPanel example domain must not be baked into the template.
        $this->assertStringNotContainsString('tastybites.scriptlog.my.id', $default);
    }

    public function testTemplateSubstitutesSslAndPhpFpm(): void
    {
        $content = read_nginx_config_template(
            'yes',
            'example.com',
            '/var/www/html',
            'ssl_certificate_key /etc/ssl/example.key;',
            'ssl_certificate /etc/ssl/example.crt;',
            '9001'
        );

        $this->assertStringContainsString('ssl_certificate_key /etc/ssl/example.key;', $content);
        $this->assertStringContainsString('ssl_certificate /etc/ssl/example.crt;', $content);
        $this->assertStringContainsString('fastcgi_pass 127.0.0.1:9001;', $content);
        $this->assertStringContainsString('root /var/www/html;', $content);
    }

    public function testTemplateDefaultsPhpFpmPortTo9000(): void
    {
        $content = read_nginx_config_template('yes');
        $this->assertStringContainsString('fastcgi_pass 127.0.0.1:9000;', $content);
    }

    public function testTemplateForcesHttpsAndSendsSecurityHeaders(): void
    {
        $content = read_nginx_config_template('yes');

        $this->assertStringContainsString('if ($scheme != "https") {', $content);
        $this->assertStringContainsString('return 301 https://$host$request_uri;', $content);
        $this->assertStringContainsString('add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;', $content);
        $this->assertStringContainsString('add_header X-Content-Type-Options "nosniff" always;', $content);
        $this->assertStringContainsString('add_header Permissions-Policy ', $content);
    }

    public function testTemplateBlocksSensitivePaths(): void
    {
        $content = read_nginx_config_template('yes');

        $this->assertStringContainsString('deny all;', $content);
        # ACME / Let's Encrypt must stay reachable.
        $this->assertStringContainsString('location ^~ /.well-known/ {', $content);
        # Hidden files, except .well-known.
        $this->assertStringContainsString('location ~ /\.(?!well-known(?:/|$)) {', $content);
        # Framework/vendor trees and sensitive app files.
        $this->assertStringContainsString('location ~ ^/(bin|lib|vendor)/ {', $content);
        $this->assertStringContainsString('location ~* /(config\\.php|composer\\.(json|lock)|package(-lock)?\\.json)$ {', $content);
        # No PHP execution in upload/cache directories.
        $this->assertStringContainsString('location ~* ^/public/(files|cache)/.*\\.(php\\d?|phtml|phar)$ {', $content);
    }

    public function testTemplateCachesStaticAssets(): void
    {
        $content = read_nginx_config_template('yes');

        $this->assertStringContainsString('expires max;', $content);
        $this->assertStringContainsString('access_log off;', $content);
        $this->assertStringContainsString('add_header Access-Control-Allow-Origin "*";', $content);
    }

    public function testTemplateRoutesToFrontControllerAndApi(): void
    {
        $content = read_nginx_config_template('yes');

        $this->assertStringContainsString('try_files $uri $uri/ /index.php?$query_string;', $content);
        $this->assertStringContainsString('try_files $uri $uri/ /api/index.php?$query_string;', $content);
        $this->assertStringContainsString('fastcgi_param HTTPS "on";', $content);
        $this->assertStringContainsString('fastcgi_param SERVER_PORT 443;', $content);
    }

    public function testTemplateWorksWithPermalinksDisabled(): void
    {
        $content = read_nginx_config_template('no');
        $this->assertIsString($content);
        $this->assertNotEmpty($content);
        $this->assertStringContainsString('try_files $uri $uri/ /index.php?$query_string;', $content);
    }

    public function testHttp3Toggle(): void
    {
        $withQuic = read_nginx_config_template('yes', 'example.com', '', '', '', '9000', '', true, true);
        $this->assertStringContainsString('listen 443 quic;', $withQuic);
        $this->assertStringContainsString('listen [::]:443 quic;', $withQuic);

        $withoutQuic = read_nginx_config_template('yes', 'example.com', '', '', '', '9000', '', true, false);
        $this->assertStringNotContainsString('quic', $withoutQuic);
    }

    public function testWriteNginxConfigExists(): void
    {
        $this->assertTrue(function_exists('write_nginx_config'));
        $this->assertTrue(is_callable('write_nginx_config'));
    }

    /**
     * The test environment has no authenticated admin session, so
     * user_privilege() resolves to false and the writer must refuse.
     * Auth state leaked by earlier tests is cleared first so the result
     * is deterministic regardless of suite order.
     */
    public function testWriteNginxConfigRequiresPrivilege(): void
    {
        unset($_COOKIE['scriptlog_auth']);
        $_SESSION = [];

        $this->expectException(\Exception::class);
        write_nginx_config('yes', 'subscriber', 'listen 80;');
    }
}
