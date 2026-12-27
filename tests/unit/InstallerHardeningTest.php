<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * InstallerHardeningTest
 *
 * Covers installer permission hardening and generated server security
 * templates: root .htaccess, generated Apache/Nginx/IIS configs, and the
 * Defuse key file mode/write failure handling.
 *
 * @category Tests
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 */
final class InstallerHardeningTest extends TestCase
{
    /**
     * Saved SERVER_SOFTWARE value.
     *
     * @var string|null
     */
    private $originalServerSoftware;

    /**
     * Temporary root directory for generated configs.
     *
     * @var string
     */
    private $tempDir;

    /**
     * Isolate server detection and generated files.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->originalServerSoftware = isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : null;
        $this->tempDir = sys_get_temp_dir() . '/installer_hardening_test_' . uniqid('', true);
        mkdir($this->tempDir, 0755, true);
    }

    /**
     * Restore server state and temp files.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        if ($this->originalServerSoftware === null) {
            unset($_SERVER['SERVER_SOFTWARE']);
        } else {
            $_SERVER['SERVER_SOFTWARE'] = $this->originalServerSoftware;
        }
        $this->removeTree($this->tempDir);
    }

    /**
     * The shipped root .htaccess denies CLI, internal and runtime paths.
     *
     * @return void
     */
    public function testRootHtaccessDeniesCliInternalAndRuntimePaths(): void
    {
        $content = file_get_contents(__DIR__ . '/../../.htaccess');
        $this->assertIsString($content);

        foreach ([
            'RewriteRule ^(lib)/ - [F,L]',
            'RewriteRule ^(bin)/ - [F,L]',
            'RewriteRule ^install/migrate-.*\\.php$ - [F,L]',
            'RewriteRule ^public/log/ - [F,L]',
            'RewriteRule ^public/cache/ - [F,L]',
            'RewriteRule ^public/files/cache/ - [F,L]',
        ] as $rule) {
            $this->assertStringContainsString($rule, $content);
        }
    }

    /**
     * Generated permalink rules deny runtime paths before public routing.
     *
     * @return void
     */
    public function testReadHtaccessConfigEmitsDeniesBeforePublicRouting(): void
    {
        $content = read_htaccess_config('yes');

        $denyPos = strpos($content, 'RewriteRule ^public/files/cache/ - [F,L]');
        $publicPos = strpos($content, 'RewriteRule ^public/.*$ index.php');
        $this->assertNotFalse($denyPos);
        $this->assertNotFalse($publicPos);
        $this->assertLessThan($publicPos, $denyPos, 'deny rules must precede public asset routing');
        $this->assertStringContainsString('RewriteRule ^(lib|bin)/ - [F,L]', $content);
    }

    /**
     * Apache fallback .htaccess includes runtime and CLI deny rules.
     *
     * @return void
     */
    public function testGenerateServerConfigApacheWritesHardenedFallbackHtaccess(): void
    {
        $_SERVER['SERVER_SOFTWARE'] = 'Apache/2.4.58';

        $result = generate_server_config($this->tempDir);

        $this->assertSame('.htaccess', $result['config_file']);
        $content = file_get_contents($this->tempDir . '/.htaccess');
        $this->assertIsString($content);
        foreach ([
            'RewriteRule ^(lib)/ - [F,L]',
            'RewriteRule ^(bin)/ - [F,L]',
            'RewriteRule ^public/log/ - [F,L]',
            'RewriteRule ^public/cache/ - [F,L]',
            'RewriteRule ^public/files/cache/ - [F,L]',
        ] as $rule) {
            $this->assertStringContainsString($rule, $content);
        }
    }

    /**
     * Existing operator .htaccess files are not overwritten.
     *
     * @return void
     */
    public function testGenerateServerConfigApachePreservesExistingHtaccess(): void
    {
        $_SERVER['SERVER_SOFTWARE'] = 'Apache/2.4.58';
        file_put_contents($this->tempDir . '/.htaccess', "# custom\n");

        generate_server_config($this->tempDir);

        $this->assertSame("# custom\n", file_get_contents($this->tempDir . '/.htaccess'));
    }

    /**
     * Nginx install config blocks CLI, internals, runtime and uploaded scripts.
     *
     * @return void
     */
    public function testGenerateServerConfigNginxDeniesSensitivePaths(): void
    {
        $_SERVER['SERVER_SOFTWARE'] = 'nginx/1.24.0';

        $result = generate_server_config($this->tempDir);

        $this->assertSame('nginx-rewrites.conf', $result['config_file']);
        $content = file_get_contents($this->tempDir . '/nginx-rewrites.conf');
        $this->assertIsString($content);
        $this->assertStringContainsString('location ~ ^/(bin|lib|vendor)/', $content);
        $this->assertStringContainsString('location ~ ^/(public/log|public/cache|public/files/cache)/', $content);
        $this->assertStringContainsString('location ~ ^/install/migrate-.*\\.php$', $content);
        $this->assertStringContainsString('location ~* ^/public/(files|cache)/.*\\.(php\\d?|phtml|phar)$', $content);
    }

    /**
     * IIS web.config blocks runtime directories and hides bin.
     *
     * @return void
     */
    public function testGenerateServerConfigIisDeniesSensitivePaths(): void
    {
        $_SERVER['SERVER_SOFTWARE'] = 'Microsoft-IIS/10.0';

        $result = generate_server_config($this->tempDir);

        $this->assertSame('web.config', $result['config_file']);
        $content = file_get_contents($this->tempDir . '/web.config');
        $this->assertIsString($content);
        $this->assertStringContainsString('<add segment="bin" />', $content);
        $this->assertStringContainsString('Block Sensitive Paths', $content);
        $this->assertStringContainsString(
            '<match url="^(bin|lib|public/log|public/cache|public/files/cache)(/|$)" />',
            $content
        );
    }

    /**
     * Defuse key generation writes a valid key file with mode 0640.
     *
     * @return void
     */
    public function testGenerateDefuseKeyWritesReadableKeyWith0640(): void
    {
        $keyDir = $this->tempDir . '/keys';
        $keyFile = generate_defuse_key($keyDir);

        $this->assertFileExists($keyFile);
        $this->assertStringStartsWith($keyDir . DIRECTORY_SEPARATOR, $keyFile);
        $this->assertSame(0640, fileperms($keyFile) & 0777);

        $key = require $keyFile;
        $this->assertIsString($key);
        $this->assertNotEmpty($key);
    }

    /**
     * Defuse key generation throws when the key directory cannot be used.
     *
     * @return void
     */
    public function testGenerateDefuseKeyThrowsOnUnwritableDirectory(): void
    {
        $blocker = $this->tempDir . '/blocker';
        file_put_contents($blocker, 'not a directory');

        $this->expectException(RuntimeException::class);
        generate_defuse_key($blocker);
    }

    /**
     * Recursively delete a directory tree, making entries writable first.
     *
     * @param string $path Directory path.
     * @return void
     */
    private function removeTree($path): void
    {
        if (!is_dir($path)) {
            if (is_file($path) || is_link($path)) {
                @unlink($path);
            }
            return;
        }

        @chmod($path, 0775);
        $items = scandir($path);
        if (is_array($items)) {
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                $child = $path . DIRECTORY_SEPARATOR . $item;
                if (is_dir($child) && !is_link($child)) {
                    $this->removeTree($child);
                } else {
                    @unlink($child);
                }
            }
        }
        @rmdir($path);
    }
}
