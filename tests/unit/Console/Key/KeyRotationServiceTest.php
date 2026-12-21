<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Service\KeyRotationService;

/**
 * Tests for KeyRotationService.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class KeyRotationServiceTest extends TestCase
{
    /** @var string */
    private $dir;

    /** @var string */
    private $keyFile;

    /** @var string */
    private $configFile;

    /** @var string */
    private $envFile;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/scriptlog-keyrotate-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0700, true);
        $this->keyFile = $this->dir . '/defuse.php';
        $this->configFile = $this->dir . '/config.php';
        $this->envFile = $this->dir . '/.env';
        file_put_contents(
            $this->configFile,
            "<?php\nreturn array('app' => array('key' => 'legacy-app-key', 'defuse_key' => \$_ENV['SL_TEST_KEY_PATH'] ?? " . var_export($this->keyFile, true) . "));\n"
        );
        file_put_contents($this->envFile, "DEFUSE_KEY_PATH=" . $this->keyFile . "\n");
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: array() as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
    }

    public function testPreviewCountsProtectedPosts(): void
    {
        $pdo = $this->pdo();
        $old = $this->makeKey($this->keyFile);
        $this->insertProtectedPost($pdo, 1, 'secret-content', $old);

        $svc = new KeyRotationService($pdo, '', $this->keyFile, $this->configFile, $this->envFile);
        $preview = $svc->preview();

        $this->assertSame(1, $preview['protected_posts']);
        $this->assertTrue($preview['key_path_configured']);
    }

    public function testRotateReencryptsAndSwapsKeyAtomically(): void
    {
        $pdo = $this->pdo();
        $oldAscii = $this->makeKey($this->keyFile);
        $passphrase = hash('sha256', 'post-password');
        $cipher = $this->encryptForTest('top-secret', $passphrase, $oldAscii);
        $this->insertProtectedPostRow($pdo, 1, $cipher, $passphrase);

        $svc = new KeyRotationService($pdo, '', $this->keyFile, $this->configFile, $this->envFile);
        $result = $svc->rotate();

        $this->assertSame(1, $result['protected_posts']);
        $this->assertSame(1, $result['re_encrypted']);

        $newFileContents = (string) file_get_contents($this->keyFile);
        $this->assertStringStartsWith('<?php', $newFileContents);
        $newAscii = require $this->keyFile;
        $this->assertIsString($newAscii);
        $this->assertNotSame($oldAscii, $newAscii);
        $this->assertStringNotContainsString($oldAscii, $newFileContents);

        $config = require $this->configFile;
        $this->assertSame($this->keyFile, $config['app']['defuse_key']);
        $this->assertSame('legacy-app-key', $config['app']['key']);
        $configContents = (string) file_get_contents($this->configFile);
        $this->assertStringNotContainsString('$_ENV', $configContents);
        $envContents = (string) file_get_contents($this->envFile);
        $envEscape = static function (string $value): string {
            if ($value === '') {
                return '""';
            }
            if (preg_match('/^[A-Za-z0-9_\.\/:@-]+$/', $value) === 1) {
                return $value;
            }
            return '"' . str_replace(array('\\', '"', '$', '`'), array('\\\\', '\\"', '\\$', '\\`'), $value) . '"';
        };
        $this->assertStringContainsString('DEFUSE_KEY_PATH=' . $envEscape($this->keyFile), $envContents);

        $row = $pdo->query("SELECT post_content, passphrase FROM tbl_posts WHERE ID = 1")->fetch(PDO::FETCH_ASSOC);
        $plain = $this->decryptForTest((string) $row['post_content'], (string) $row['passphrase'], $newAscii);
        $this->assertSame('top-secret', $plain);

        // old key must no longer decrypt
        $oldDecrypt = $this->decryptForTest((string) $row['post_content'], (string) $row['passphrase'], $oldAscii);
        $this->assertFalse($oldDecrypt);
    }

    public function testRotateReencryptsLegacyBase64Passphrase(): void
    {
        $pdo = $this->pdo();
        $oldAscii = $this->makeKey($this->keyFile);
        $legacyPassphrase = base64_encode(random_bytes(32));
        $hmacKey = base64_decode($legacyPassphrase);
        $this->assertIsString($hmacKey);
        $cipher = $this->encryptWithHmacKey('legacy-secret', $hmacKey, $oldAscii);
        $this->insertProtectedPostRow($pdo, 1, $cipher, $legacyPassphrase);

        $svc = new KeyRotationService($pdo, '', $this->keyFile, $this->configFile, $this->envFile);
        $result = $svc->rotate();

        $this->assertSame(1, $result['re_encrypted']);
        $newAscii = require $this->keyFile;
        $this->assertIsString($newAscii);
        $row = $pdo->query("SELECT post_content, passphrase FROM tbl_posts WHERE ID = 1")->fetch(PDO::FETCH_ASSOC);
        $this->assertSame('legacy-secret', $this->decryptWithHmacKey((string) $row['post_content'], $hmacKey, $newAscii));
    }

    public function testRotateAbortsWhenDecryptFails(): void
    {
        $pdo = $this->pdo();
        $this->makeKey($this->keyFile);
        $this->insertProtectedPostRow($pdo, 1, 'not-valid-ciphertext', hash('sha256', 'pw'));

        $svc = new KeyRotationService($pdo, '', $this->keyFile, $this->configFile, $this->envFile);
        $this->expectException(RuntimeException::class);
        $svc->rotate();
    }

    private function pdo(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE tbl_posts (ID INTEGER PRIMARY KEY, post_content TEXT, passphrase TEXT, post_visibility TEXT)');
        $pdo->exec("CREATE TABLE tbl_settings (ID INTEGER PRIMARY KEY AUTOINCREMENT, setting_name TEXT, setting_value TEXT)");
        $pdo->exec("INSERT INTO tbl_settings (setting_name, setting_value) VALUES ('defuse_key_path', '/old/path')");
        return $pdo;
    }

    private function makeKey(string $path): string
    {
        $key = \Defuse\Crypto\Key::createNewRandomKey();
        $ascii = $key->saveToAsciiSafeString();
        file_put_contents($path, "<?php\nreturn '" . addslashes($ascii) . "';");
        return $ascii;
    }

    private function insertProtectedPost(PDO $pdo, int $id, string $plain, string $keyAscii): void
    {
        $passphrase = hash('sha256', 'pw');
        $cipher = $this->encryptForTest($plain, $passphrase, $keyAscii);
        $this->insertProtectedPostRow($pdo, $id, $cipher, $passphrase);
    }

    private function insertProtectedPostRow(PDO $pdo, int $id, string $content, string $passphrase): void
    {
        $stmt = $pdo->prepare("INSERT INTO tbl_posts (ID, post_content, passphrase, post_visibility) VALUES (:id,:c,:p,'protected')");
        $stmt->execute(array(':id' => $id, ':c' => $content, ':p' => $passphrase));
    }

    private function encryptForTest(string $plain, string $passphraseHex, string $defuseKeyAscii): string
    {
        $hmacKey = hex2bin($passphraseHex);
        if (!is_string($hmacKey)) {
            throw new RuntimeException('Invalid hex passphrase for test.');
        }
        return $this->encryptWithHmacKey($plain, $hmacKey, $defuseKeyAscii);
    }

    private function encryptWithHmacKey(string $plain, string $hmacKey, string $defuseKeyAscii): string
    {
        $derived = hash_hkdf('sha256', $defuseKeyAscii, 32, 'encrypt-decrypt-v2');
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($plain, 'aes-256-cbc', $derived, OPENSSL_RAW_DATA, $iv);
        if (!is_string($cipher)) {
            throw new RuntimeException('Encryption failed in test.');
        }
        $hmac = hash_hmac('sha3-512', $cipher, $hmacKey, true);
        return base64_encode($iv . $hmac . $cipher);
    }

    private function decryptForTest(string $data, string $passphraseHex, string $defuseKeyAscii)
    {
        $hmacKey = hex2bin($passphraseHex);
        if (!is_string($hmacKey)) {
            return false;
        }
        return $this->decryptWithHmacKey($data, $hmacKey, $defuseKeyAscii);
    }

    private function decryptWithHmacKey(string $data, string $hmacKey, string $defuseKeyAscii)
    {
        $derived = hash_hkdf('sha256', $defuseKeyAscii, 32, 'encrypt-decrypt-v2');
        $decoded = base64_decode($data, true);
        if (!is_string($decoded)) { return false; }
        $iv = substr($decoded, 0, 16);
        $stored = substr($decoded, 16, 64);
        $payload = substr($decoded, 80);
        $plain = openssl_decrypt($payload, 'aes-256-cbc', $derived, OPENSSL_RAW_DATA, $iv);
        if (!is_string($plain)) { return false; }
        $expected = hash_hmac('sha3-512', $payload, $hmacKey, true);
        if (!hash_equals($stored, $expected)) { return false; }
        return $plain;
    }
}
