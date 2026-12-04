<?php

namespace Scriptlog\Dao;

use Scriptlog\Core\Dao;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * ApiIdempotencyDao
 *
 * Persists Idempotency-Key replay state for mutating API writes:
 * key -> request fingerprint -> recorded outcome (response code / body / resource).
 *
 * The table is created by install/migrate-api-idempotency.php.
 *
 * @category  Dao Class
 * @author    M.Noermoehammad
 * @license   MIT
 * @version   1.0
 * @since     Since Release 1.0
 *
 */
class ApiIdempotencyDao extends Dao
{
    /**
     * Compute a stable request fingerprint for idempotency replay comparison.
     *
     * Hashes the HTTP method plus a key-sorted JSON encoding of the request
     * payload, so semantically identical payloads (same fields, same values,
     * regardless of property order) produce the same fingerprint.
     *
     * @param string $method HTTP method of the write (POST/PUT/PATCH/DELETE)
     * @param array $payload Request payload to fingerprint
     * @return string SHA-256 hex fingerprint
     */
    public static function computeFingerprint($method, array $payload): string
    {
        $json = json_encode(
            self::canonicalize($payload),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );

        $input = strtoupper($method) . '|' . ($json === false ? '' : $json);

        // hash() is typed string|false; sha256 is always available, so the cast is safe.
        return (string)hash('sha256', $input);
    }

    /**
     * Recursively sort array keys so JSON encodings are canonical.
     *
     * @param mixed $value Value to canonicalize
     * @return mixed
     */
    private static function canonicalize($value)
    {
        if (!is_array($value)) {
            return $value;
        }

        $result = [];
        foreach ($value as $key => $item) {
            $result[$key] = self::canonicalize($item);
        }

        ksort($result);

        return $result;
    }

    /**
     * Find the stored idempotency replay state for a user/key pair.
     *
     * @param int $userId Owner scope of the key (user id, or 0 for anonymous writes)
     * @param string $idempotencyKey Normalized Idempotency-Key value
     * @return array|null Stored record or null when absent
     */
    public function findByUserAndKey(int $userId, string $idempotencyKey): ?array
    {
        $sql = "SELECT id, user_id, idempotency_key, request_fingerprint, response_code, response_body, resource_id, expires_at, created_at
            FROM tbl_api_idempotency
            WHERE user_id = ? AND idempotency_key = ?
            LIMIT 1";

        $this->setSQL($sql);

        $record = $this->findRow([$userId, $idempotencyKey]);

        return ($record === false || $record === null) ? null : $record;
    }

    /**
     * Persist a new idempotency replay state record.
     *
     * @param int $userId Owner scope of the key (user id, or 0 for anonymous writes)
     * @param string $idempotencyKey Normalized Idempotency-Key value
     * @param string $requestFingerprint Fingerprint of the originating request
     * @param int|null $expiresAt Epoch timestamp when the replay state expires
     * @return int Insert ID of the new record
     */
    public function createIdempotencyRecord(int $userId, string $idempotencyKey, string $requestFingerprint, ?int $expiresAt = null): int
    {
        $this->create('tbl_api_idempotency', [
            'user_id' => $userId,
            'idempotency_key' => $idempotencyKey,
            'request_fingerprint' => $requestFingerprint,
            'expires_at' => $expiresAt === null ? null : date('Y-m-d H:i:s', $expiresAt),
        ]);

        return (int)$this->lastId();
    }

    /**
     * Record the outcome of a replayed-or-completed write.
     *
     * @param int $recordId Idempotency record ID to update
     * @param int $responseCode HTTP status code of the recorded outcome
     * @param string|null $responseBody JSON encoded response body of the outcome
     * @param int|null $resourceId Resource ID the outcome refers to (null for deletes)
     * @param int|null $expiresAt Epoch timestamp when the replay state expires
     * @return void
     */
    public function updateIdempotencyOutcome(int $recordId, int $responseCode, ?string $responseBody, ?int $resourceId, ?int $expiresAt = null): void
    {
        $params = [
            'response_code' => $responseCode,
            'response_body' => $responseBody,
            'resource_id' => $resourceId,
            'expires_at' => $expiresAt,
        ];

        $this->dbc->dbUpdate('tbl_api_idempotency', $params, ['id' => $recordId]);
    }

    /**
     * Delete expired idempotency replay state records.
     *
     * @param int|null $now Epoch timestamp used for expiry cutoff (null uses database NOW())
     * @return int Number of expired records removed
     */
    public function cleanupExpired(?int $now = null): int
    {
        $cutoff = $now === null ? null : date('Y-m-d H:i:s', $now);

        $sql = "DELETE FROM tbl_api_idempotency
            WHERE expires_at IS NOT NULL AND expires_at < COALESCE(?, NOW())";

        $this->setSQL($sql);

        $stmt = $this->dbc->dbQuery($this->sql, [$cutoff]);

        return (int)$stmt->rowCount();
    }
}
