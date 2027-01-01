<?php

namespace Scriptlog\Console\Service;

defined('SCRIPTLOG') || die('Direct access not permitted');

use PDO;
use Scriptlog\Console\Exception\UnavailableException;

/**
 * Rotates the Defuse key and re-encrypts protected post content.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Service
 * @license  MIT
 * @version  1.0
 */
final class KeyRotationService
{
    /** @var PDO */
    private $pdo;

    /** @var string */
    private $tablePrefix;

    /** @var string */
    private $keyPath;

    /** @var string */
    private $configPath;

    /** @var string */
    private $envPath;

    /**
     * @param PDO $pdo Database connection
     * @param string $tablePrefix Table prefix
     * @param string $keyPath Defuse key file path
     * @param string $configPath config.php path
     * @param string $envPath .env path
     */
    public function __construct(PDO $pdo, string $tablePrefix, string $keyPath, string $configPath, string $envPath)
    {
        $this->pdo = $pdo;
        $this->tablePrefix = $this->safeName($tablePrefix);
        $this->keyPath = $keyPath;
        $this->configPath = $configPath;
        $this->envPath = $envPath;
    }

    /**
     * @return array{protected_posts:int,key_path_configured:bool}
     */
    public function preview(): array
    {
        $rows = $this->protectedPosts();
        return array(
            'protected_posts' => count($rows),
            'key_path_configured' => is_file($this->keyPath) && is_readable($this->keyPath),
        );
    }

    /**
     * @return array{protected_posts:int,re_encrypted:int}
     */
    public function rotate(): array
    {
        if (!class_exists('\\Defuse\\Crypto\\Key')) {
            throw new UnavailableException('Defuse Crypto is not available.');
        }

        $oldKeyAscii = $this->readKeyFile($this->keyPath);
        $posts = $this->protectedPosts();
        $decrypted = array();

        foreach ($posts as $post) {
            $id = (int) ($post['ID'] ?? 0);
            $content = (string) ($post['post_content'] ?? '');
            $passphrase = (string) ($post['passphrase'] ?? '');
            if ($id < 1 || $content === '' || $passphrase === '') {
                continue;
            }
            $plain = $this->decryptWithKeyAscii($content, $passphrase, $oldKeyAscii);
            if ($plain === false) {
                throw new \RuntimeException('Failed to decrypt protected post ID ' . $id . '; rotation aborted.');
            }
            $decrypted[] = array('id' => $id, 'plain' => $plain, 'passphrase' => $passphrase);
        }

        $newKey = \Defuse\Crypto\Key::createNewRandomKey();
        $newKeyAscii = $newKey->saveToAsciiSafeString();
        $newKeyContents = $this->encodeKeyFile($this->keyPath, $newKeyAscii);

        $backupPath = $this->keyPath . '.bak.' . gmdate('YmdHis') . '.' . bin2hex(random_bytes(3));
        $backupWritten = @copy($this->keyPath, $backupPath);
        if ($backupWritten === false) {
            throw new \RuntimeException('Failed to back up existing key file before rotation.');
        }
        @chmod($backupPath, 0600);
        $oldKeyContents = file_get_contents($this->keyPath);
        if (!is_string($oldKeyContents) || trim($oldKeyContents) === '') {
            @unlink($backupPath);
            throw new UnavailableException('Defuse key file is empty: ' . $this->keyPath);
        }

        $prepared = array();
        foreach ($decrypted as $row) {
            $prepared[] = array(
                'id' => $row['id'],
                'cipher' => $this->encryptWithKeyAscii($row['plain'], $row['passphrase'], $newKeyAscii),
            );
        }

        $this->pdo->beginTransaction();
        try {
            $table = $this->tablePrefix . 'tbl_posts';
            $stmt = $this->pdo->prepare('UPDATE ' . $table . ' SET post_content = :content WHERE ID = :id');
            $reEncrypted = 0;
            foreach ($prepared as $row) {
                $stmt->execute(array(':content' => $row['cipher'], ':id' => $row['id']));
                $reEncrypted++;
            }
            $this->updateDefuseKeySetting($this->keyPath);
            $this->writeKeyFileAtomically($this->keyPath, $newKeyContents);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            try {
                $this->writeKeyFileAtomically($this->keyPath, $oldKeyContents);
            } catch (\Throwable $restoreError) {
                @copy($backupPath, $this->keyPath);
            }
            @unlink($backupPath);
            throw $e;
        }

        $this->updateConfigAndEnv($this->keyPath);
        @unlink($backupPath);

        return array('protected_posts' => count($posts), 're_encrypted' => $reEncrypted);
    }

    /**
     * @return array<int, array<string,mixed>>
     */
    private function protectedPosts(): array
    {
        $table = $this->tablePrefix . 'tbl_posts';
        $sql = 'SELECT ID, post_content, passphrase FROM ' . $table . " WHERE post_visibility = 'protected' AND post_content <> '' AND passphrase <> '' ORDER BY ID ASC";
        $stmt = $this->pdo->query($sql);
        if ($stmt === false) {
            return array();
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return $rows;
    }

    /**
     * @param string $path File path
     * @return string
     */
    private function readKeyFile(string $path): string
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new UnavailableException('Defuse key file is not readable: ' . $path);
        }
        $contents = file_get_contents($path);
        if (!is_string($contents) || trim($contents) === '') {
            throw new UnavailableException('Defuse key file is empty: ' . $path);
        }
        if (strtolower((string) pathinfo($path, PATHINFO_EXTENSION)) === 'php') {
            try {
                $keyAscii = require $path;
            } catch (\Throwable $e) {
                throw new UnavailableException('Failed to load Defuse key file: ' . $path);
            }
            if (!is_string($keyAscii) || trim($keyAscii) === '') {
                throw new UnavailableException('Defuse key file did not return a valid key: ' . $path);
            }
            return trim($keyAscii);
        }
        if (strpos(ltrim($contents), '<?php') === 0) {
            throw new UnavailableException('PHP key files must use a .php extension: ' . $path);
        }
        return trim($contents);
    }

    /**
     * Encode key material for the key file, preserving the PHP wrapper used by
     * the installer and ScriptlogCryptonize when the key file is a .php file.
     *
     * @param string $path File path
     * @param string $asciiKey Key material
     * @return string
     */
    private function encodeKeyFile(string $path, string $asciiKey): string
    {
        if (strtolower((string) pathinfo($path, PATHINFO_EXTENSION)) === 'php') {
            return "<?php\n// Encryption key rotated on " . date('Y-m-d H:i:s')
                . "\n// Do not delete or modify this file\nreturn '" . addslashes($asciiKey) . "';";
        }
        return $asciiKey;
    }

    /**
     * @param string $path File path
     * @param string $contents Full file contents
     * @return void
     */
    private function writeKeyFileAtomically(string $path, string $contents): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            throw new UnavailableException('Key directory does not exist: ' . $dir);
        }
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        $written = file_put_contents($tmp, $contents, LOCK_EX);
        if ($written === false) {
            @unlink($tmp);
            throw new \RuntimeException('Failed to write new key file.');
        }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException('Failed to atomically replace key file.');
        }
    }

    /**
     * @param string $keyPath Key path
     * @return void
     */
    private function updateDefuseKeySetting(string $keyPath): void
    {
        $table = $this->tablePrefix . 'tbl_settings';
        $stmt = $this->pdo->prepare('UPDATE ' . $table . " SET setting_value = :v WHERE setting_name = 'defuse_key_path'");
        $stmt->execute(array(':v' => $keyPath));
    }

    /**
     * @param string $keyPath Key path
     * @return void
     */
    private function updateConfigAndEnv(string $keyPath): void
    {
        $this->replaceInFile(
            $this->configPath,
            '/(\'defuse_key\'\s*=>\s*)(?:getenv\([^)]+\)|\$_ENV\[[^\]]+\]\s*\?\?\s*)?\'[^\']*\'/',
            static function (array $matches) use ($keyPath): string {
                return $matches[1] . var_export($keyPath, true);
            }
        );
        $this->replaceInFile(
            $this->envPath,
            '/^DEFUSE_KEY_PATH=.*$/m',
            function (array $_matches) use ($keyPath): string {
                return 'DEFUSE_KEY_PATH=' . $this->envEscape($keyPath);
            },
            'DEFUSE_KEY_PATH=' . $this->envEscape($keyPath)
        );
    }

    /**
     * @param string $path File path
     * @param string $pattern Regex pattern
     * @param callable $replacer Replacement callback
     * @param string $appendIfMissing Line to append when the pattern is absent
     * @return void
     */
    private function replaceInFile(string $path, string $pattern, callable $replacer, string $appendIfMissing = ''): void
    {
        if (!is_file($path) || !is_readable($path) || !is_writable($path)) {
            return;
        }
        $content = file_get_contents($path);
        if (!is_string($content)) {
            return;
        }
        $count = 0;
        $updated = preg_replace_callback($pattern, $replacer, $content, 1, $count);
        if (!is_string($updated)) {
            return;
        }
        if ($count === 0) {
            if ($appendIfMissing === '') {
                return;
            }
            $updated = rtrim($content) . "\n" . $appendIfMissing . "\n";
        }
        if ($updated === $content) {
            return;
        }
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        $written = file_put_contents($tmp, $updated, LOCK_EX);
        if ($written === false) {
            @unlink($tmp);
            return;
        }
        @chmod($tmp, 0640);
        @rename($tmp, $path) || @unlink($tmp);
    }

    /**
     * @param string $value Raw value
     * @return string
     */
    private function envEscape(string $value): string
    {
        if ($value === '') {
            return '""';
        }
        if (preg_match('/^[A-Za-z0-9_\.\/:@-]+$/', $value) === 1) {
            return $value;
        }
        return '"' . str_replace(array('\\', '"', '$', '`'), array('\\\\', '\\"', '\\$', '\\`'), $value) . '"';
    }

    /**
     * @param string $data Ciphertext
     * @param string $passphraseHex Passphrase hash stored in DB
     * @param string $defuseKeyAscii Defuse key ASCII
     * @return string|false
     */
    private function decryptWithKeyAscii(string $data, string $passphraseHex, string $defuseKeyAscii)
    {
        $derived = $this->derivedAesKey($defuseKeyAscii);
        $hmacKeys = $this->hmacCandidates($passphraseHex);
        if (empty($hmacKeys)) {
            return false;
        }
        foreach ($hmacKeys as $hmacKey) {
            $plain = $this->tryDecrypt($data, $hmacKey, $derived);
            if ($plain !== false) {
                return $plain;
            }
        }
        $appKey = $this->readAppKey();
        if ($appKey !== '') {
            foreach ($hmacKeys as $hmacKey) {
                $plain = $this->tryDecrypt($data, $hmacKey, $appKey);
                if ($plain !== false) {
                    return $plain;
                }
            }
        }
        return false;
    }

    /**
     * Return the candidate binary HMAC keys for a stored passphrase value.
     *
     * The current format stores a lowercase hex SHA-256 hash; older rows may
     * contain a base64 encoded key.
     *
     * @param string $passphrase Stored passphrase value
     * @return array<int,string>
     */
    private function hmacCandidates(string $passphrase): array
    {
        $keys = array();
        if ($passphrase !== '' && preg_match('/^(?:[0-9a-fA-F]{2})+$/', $passphrase) === 1) {
            $hex = hex2bin($passphrase);
            if (is_string($hex) && $hex !== '') {
                $keys[] = $hex;
            }
        }
        if ($passphrase !== '') {
            $legacy = base64_decode($passphrase, true);
            if (is_string($legacy) && $legacy !== '' && !in_array($legacy, $keys, true)) {
                $keys[] = $legacy;
            }
        }
        return $keys;
    }

    /**
     * Read the legacy app.key fallback from config.php for decrypting content
     * written before the Defuse-derived AES key was introduced.
     *
     * @return string
     */
    private function readAppKey(): string
    {
        if (!is_file($this->configPath) || !is_readable($this->configPath)) {
            return '';
        }
        $config = require $this->configPath;
        if (is_array($config) && isset($config['app']['key']) && is_string($config['app']['key'])) {
            return $config['app']['key'];
        }
        return '';
    }

    /**
     * @param string $data Plaintext
     * @param string $passphraseHex Passphrase hash stored in DB
     * @param string $defuseKeyAscii Defuse key ASCII
     * @return string
     */
    private function encryptWithKeyAscii(string $data, string $passphraseHex, string $defuseKeyAscii): string
    {
        $derived = $this->derivedAesKey($defuseKeyAscii);
        $hmacKeys = $this->hmacCandidates($passphraseHex);
        if (empty($hmacKeys)) {
            throw new \RuntimeException('Invalid passphrase encoding.');
        }
        $hmacKey = $hmacKeys[0];

        $cipherMethod = 'aes-256-cbc';
        $ivLength = openssl_cipher_iv_length($cipherMethod);
        $iv = random_bytes($ivLength);
        $ciphertext = openssl_encrypt($data, $cipherMethod, $derived, OPENSSL_RAW_DATA, $iv);
        if (!is_string($ciphertext)) {
            throw new \RuntimeException('Encryption failed.');
        }
        $hmac = hash_hmac('sha3-512', $ciphertext, $hmacKey, true);
        return base64_encode($iv . $hmac . $ciphertext);
    }

    /**
     * @param string $defuseKeyAscii Defuse key ASCII
     * @return string
     */
    private function derivedAesKey(string $defuseKeyAscii): string
    {
        $derived = hash_hkdf('sha256', $defuseKeyAscii, 32, 'encrypt-decrypt-v2');
        if (!is_string($derived)) {
            throw new \RuntimeException('Failed to derive encryption key.');
        }
        return $derived;
    }

    /**
     * @param string $data Encoded payload
     * @param string $hmacKey Binary HMAC key
     * @param string $aesKey Binary AES key
     * @return string|false
     */
    private function tryDecrypt(string $data, string $hmacKey, string $aesKey)
    {
        $decoded = base64_decode($data, true);
        if (!is_string($decoded)) {
            return false;
        }
        $cipherMethod = 'aes-256-cbc';
        $ivLength = openssl_cipher_iv_length($cipherMethod);
        if (strlen($decoded) < $ivLength + 64 + 1) {
            return false;
        }
        $iv = substr($decoded, 0, $ivLength);
        $storedHmac = substr($decoded, $ivLength, 64);
        $payload = substr($decoded, $ivLength + 64);
        $plain = openssl_decrypt($payload, $cipherMethod, $aesKey, OPENSSL_RAW_DATA, $iv);
        if (!is_string($plain)) {
            return false;
        }
        $expected = hash_hmac('sha3-512', $payload, $hmacKey, true);
        if (!hash_equals($storedHmac, $expected)) {
            return false;
        }
        return $plain;
    }

    /**
     * @param string $name Raw name
     * @return string
     */
    private function safeName(string $name): string
    {
        if ($name === '') {
            return '';
        }
        if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
            throw new \InvalidArgumentException('Invalid table prefix.');
        }
        return $name;
    }
}
