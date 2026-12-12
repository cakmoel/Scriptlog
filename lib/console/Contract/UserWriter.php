<?php

namespace Scriptlog\Console\Contract;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * @psalm-api
 * Port for user management operations used by the CLI.
 *
 * @category Console
 * @package  Scriptlog\Console\Contract
 * @license  MIT
 * @version  1.0
 */
interface UserWriter
{
    /**
     * @param string $orderBy Sort column
     * @return array<int, array{id:int,login:string,email:string,level:string,banned:int}>
     */
    public function listUsers(string $orderBy = 'ID'): array;

    /**
     * @param string $login Login name
     * @param string $email Email address
     * @param string $password Plain password
     * @param string $level User level
     * @param string $fullname Full name
     * @return int New user ID
     */
    public function createUser(string $login, string $email, string $password, string $level, string $fullname): int;

    /**
     * @param int $userId User ID
     * @param string $password New plain password
     * @return void
     */
    public function resetPassword(int $userId, string $password): void;

    /**
     * @param int $userId User ID
     * @param bool $banned Ban state
     * @return void
     */
    public function banUser(int $userId, bool $banned): void;

    /**
     * @param int $userId User ID
     * @return void
     */
    public function deleteUser(int $userId): void;

    /**
     * @param int $userId User ID
     * @return void
     */
    public function anonymizeUser(int $userId): void;
}
