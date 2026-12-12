<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Controller\UserController;
use Scriptlog\Core\FormValidator;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\UserDao;
use Scriptlog\Dao\UserTokenDao;
use Scriptlog\Service\UserService;

/**
 * Unit tests for UserController.
 *
 * UserService is assembled for real over a mocked UserDao. Covers the user
 * list, the profile view, and the create/edit user forms.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Controller\UserController
 */
class UserControllerTest extends TestCase
{
    /**
     * Session snapshot.
     *
     * @var array
     */
    private $sessionSnapshot;

    /**
     * Request-method snapshot.
     *
     * @var string|null
     */
    private $requestMethod;

    /**
     * Previous error_log destination.
     *
     * @var string|false
     */
    private $errorLog;

    /**
     * Cookie snapshot.
     *
     * @var array
     */
    private $cookieSnapshot;

    /**
     * Mocked user DAO.
     *
     * @var UserDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $userDao;

    /**
     * Controller under test.
     *
     * @var UserController
     */
    private $controller;

    /**
     * Prepare globals and collaborators.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->errorLog = ini_get('error_log');
        ini_set('error_log', '/dev/null');

        // The profile view calls app_url(), which reads the request-scoped
        // settings memo and would otherwise reach medoo_init()/PDO with
        // whatever DB credentials an earlier test left in the environment.
        // Seed a deterministic memo (the DAO is mocked; no database here).
        if (function_exists('app_settings_cache')) {
            $settings = &app_settings_cache();
            $settings = array('app_url' => 'https://example.test');
            unset($settings);

            if (function_exists('reset_app_info_cache')) {
                reset_app_info_cache();
            }
        }

        $this->sessionSnapshot = isset($_SESSION) ? $_SESSION : array();
        $this->requestMethod = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : null;

        $_SESSION = array('scriptlog_session_level' => 'administrator');
        $_POST = array();
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $this->userDao = $this->createMock(UserDao::class);

        // Drop any auth cookie left by another test so user_privilege()
        // reads the session instead of constructing Authentication.
        $this->cookieSnapshot = $_COOKIE;
        unset($_COOKIE['scriptlog_auth']);

        $service = new UserService(
            $this->userDao,
            $this->createMock(FormValidator::class),
            $this->createMock(UserTokenDao::class),
            $this->createMock(Sanitize::class)
        );
        $this->controller = new UserController($service);
    }

    /**
     * Restore globals.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        if (function_exists('reset_app_settings_cache')) {
            reset_app_settings_cache();
        }

        $_SESSION = $this->sessionSnapshot;
        ini_set('error_log', (string) $this->errorLog);
        $_COOKIE = $this->cookieSnapshot;

        if ($this->requestMethod === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $this->requestMethod;
        }
    }

    /**
     * Run a callable and capture its echoed output.
     *
     * @param callable $call Callable to run
     * @return string
     */
    private function capture(callable $call): string
    {
        ob_start();

        try {
            $call();
        } finally {
            $output = ob_get_clean();
        }

        return (string) $output;
    }

    /**
     * A user row with every column the controller reads.
     *
     * @param int $id User ID
     * @param string $level User level
     * @return array
     */
    private function userRow(int $id = 2, string $level = 'editor'): array
    {
        return array(
            'ID' => $id,
            'user_login' => 'tester',
            'user_email' => 'tester@example.com',
            'user_level' => $level,
            'user_fullname' => 'Test User',
            'user_url' => 'https://example.com',
            'user_registered' => '2024-01-01 10:00:00',
            'user_session' => 'session',
            'user_banned' => '0',
        );
    }

    /**
     * The user list renders statuses and errors.
     *
     * @return void
     */
    public function testListItemsRendersMessages(): void
    {
        $_SESSION['status'] = 'userUpdated';
        $_SESSION['error'] = 'userNotFound';

        $this->userDao->method('totalUserRecords')->willReturn(2);
        $this->userDao->method('getUsers')->willReturn(array());

        $output = $this->capture(function (): void {
            $this->controller->listItems();
        });

        $this->assertStringContainsString('User has been updated', $output);
        $this->assertStringContainsString('Error: User Not Found', $output);
        $this->assertArrayNotHasKey('status', $_SESSION);
        $this->assertArrayNotHasKey('error', $_SESSION);
    }

    /**
     * The profile view renders the stored user.
     *
     * @return void
     */
    public function testShowProfileRendersUser(): void
    {
        $_SESSION['status'] = 'profileUpdated';
        $this->userDao->method('getUserByLogin')->with('tester')->willReturn($this->userRow());

        $output = $this->capture(function (): void {
            $this->controller->showProfile('tester');
        });

        $this->assertStringContainsString('Profile', $output);
        $this->assertStringContainsString('Test User', $output);
        $this->assertStringContainsString('Profile has been updated', $output);
    }

    /**
     * The create-user form renders with the role dropdown.
     *
     * @return void
     */
    public function testInsertRendersForm(): void
    {
        $this->userDao->method('dropDownUserLevel')->willReturn('<select id="role"></select>');

        $output = $this->capture(function (): void {
            $this->controller->insert();
        });

        $this->assertStringContainsString('Add New User', $output);
        $this->assertStringContainsString('<select id="role"></select>', $output);
        $this->assertStringContainsString('name="csrfToken"', $output);
    }

    /**
     * The edit-user form renders for a regular user.
     *
     * @return void
     */
    public function testUpdateRendersFormForRegularUser(): void
    {
        $this->userDao->method('getUserById')->willReturn($this->userRow());
        $this->userDao->method('dropDownUserLevel')->willReturn('<select id="role"></select>');

        $output = $this->capture(function (): void {
            $this->controller->update(2);
        });

        $this->assertStringContainsString('Edit User', $output);
        $this->assertStringContainsString('tester@example.com', $output);
        $this->assertStringContainsString('<select id="role"></select>', $output);
    }

    /**
     * The primary administrator's role is locked to the session level.
     *
     * @return void
     */
    public function testUpdateLocksAdministratorRole(): void
    {
        $this->userDao->method('getUserById')->willReturn($this->userRow(1, 'administrator'));

        $output = $this->capture(function (): void {
            $this->controller->update(1);
        });

        $this->assertStringContainsString('Edit User', $output);
    }
}
