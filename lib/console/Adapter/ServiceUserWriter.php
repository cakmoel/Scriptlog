<?php

namespace Scriptlog\Console\Adapter;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Contract\UserWriter;
use Scriptlog\Service\UserService;

/**
 * Adapts Scriptlog's UserService to the CLI UserWriter port.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Adapter
 * @license  MIT
 * @version  1.0
 */
final class ServiceUserWriter implements UserWriter
{
    /** @var UserService */
    private $userService;

    /**
     * @param UserService $userService User service
     */
    public function __construct(UserService $userService)
    {
        $this->userService = $userService;
    }

    /**
     * @param string $orderBy Sort column
     * @return array<int, array{id:int,login:string,email:string,level:string,banned:int}>
     */
    public function listUsers(string $orderBy = 'ID'): array
    {
        $rows = $this->userService->grabUsers($orderBy);
        $items = array();
        if (!is_array($rows)) {
            return $items;
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $items[] = array(
                'id' => (int) ($row['ID'] ?? 0),
                'login' => (string) ($row['user_login'] ?? ''),
                'email' => (string) ($row['user_email'] ?? ''),
                'level' => (string) ($row['user_level'] ?? ''),
                'banned' => (int) ($row['user_banned'] ?? 0),
            );
        }

        return $items;
    }

    /**
     * @param string $login Login name
     * @param string $email Email address
     * @param string $password Plain password
     * @param string $level User level
     * @param string $fullname Full name
     * @return int New user ID
     */
    public function createUser(string $login, string $email, string $password, string $level, string $fullname): int
    {
        $this->userService->setUserLogin($login);
        $this->userService->setUserEmail($email);
        $this->userService->setUserPass($password);
        $this->userService->setUserLevel($level);
        $this->userService->setUserFullname($fullname);

        return (int) $this->userService->addUser();
    }

    /**
     * @param int $userId User ID
     * @param string $password New plain password
     * @return void
     */
    public function resetPassword(int $userId, string $password): void
    {
        $this->userService->setUserId($userId);
        $this->userService->setUserPass($password);
        $this->userService->modifyUser();
    }

    /**
     * @param int $userId User ID
     * @param bool $banned Ban state
     * @return void
     */
    public function banUser(int $userId, bool $banned): void
    {
        $this->userService->setUserId($userId);
        $this->userService->setUserBanned($banned ? '1' : '0');
        $this->userService->modifyUser();
    }

    /**
     * @param int $userId User ID
     * @return void
     */
    public function deleteUser(int $userId): void
    {
        $this->userService->setUserId($userId);
        $this->userService->removeUser();
    }

    /**
     * @param int $userId User ID
     * @return void
     */
    public function anonymizeUser(int $userId): void
    {
        $this->userService->removeUserWithAnonymization($userId, null);
    }
}
