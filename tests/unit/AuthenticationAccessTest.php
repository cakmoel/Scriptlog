<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\ActionConst;
use Scriptlog\Core\Authentication;
use Scriptlog\Core\FormValidator;
use Scriptlog\Dao\UserDao;
use Scriptlog\Dao\UserTokenDao;

/**
 * Unit tests for Authentication.
 *
 * DAO collaborators are mocked and the session is populated directly, so the
 * access-control matrix and the user/token delegation methods run without a
 * database or a real login.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Core\Authentication
 */
class AuthenticationAccessTest extends TestCase
{
    /**
     * Session snapshot restored after each test.
     *
     * @var array
     */
    private $sessionSnapshot;

    /**
     * Cookie snapshot restored after each test.
     *
     * @var array
     */
    private $cookieSnapshot;

    /**
     * Previous error_log destination.
     *
     * @var string|false
     */
    private $errorLog;

    /**
     * Mocked user DAO.
     *
     * @var UserDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $userDao;

    /**
     * Mocked user token DAO.
     *
     * @var UserTokenDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $userToken;

    /**
     * Authenticator under test.
     *
     * @var Authentication
     */
    private $auth;

    /**
     * Prepare a clean session and the mocked collaborators.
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
        $this->sessionSnapshot = isset($_SESSION) ? $_SESSION : array();
        $this->cookieSnapshot = $_COOKIE;
        $_SESSION = array();
        $_COOKIE = array();

        $this->userDao = $this->createMock(UserDao::class);
        $this->userToken = $this->createMock(UserTokenDao::class);

        $this->auth = new Authentication($this->userDao, $this->userToken, $this->createMock(FormValidator::class));
    }

    /**
     * Restore the global state.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_SESSION = $this->sessionSnapshot;
        $_COOKIE = $this->cookieSnapshot;
        ini_set('error_log', (string) $this->errorLog);
    }

    /**
     * Populate the session as a logged-in user whose fingerprint matches.
     *
     * @param string $level User level
     * @return void
     */
    private function loginAs(string $level): void
    {
        $agent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
        $charset = isset($_SERVER['HTTP_ACCEPT_CHARSET']) ? $_SERVER['HTTP_ACCEPT_CHARSET'] : '';
        $encoding = isset($_SERVER['HTTP_ACCEPT_ENCODING']) ? $_SERVER['HTTP_ACCEPT_ENCODING'] : '';
        $language = isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) ? $_SERVER['HTTP_ACCEPT_LANGUAGE'] : '';

        $_SESSION['scriptlog_session_login'] = 'tester';
        $_SESSION['scriptlog_session_level'] = $level;
        $_SESSION['scriptlog_session_ip'] = get_ip_address();
        $_SESSION['scriptlog_session_agent'] = sha1($charset . $encoding . $language . $agent);
    }

    /**
     * Cookie constants keep their documented values.
     *
     * @return void
     */
    public function testConstants(): void
    {
        $this->assertSame(2592000, Authentication::COOKIE_EXPIRE);
        $this->assertSame('/', Authentication::COOKIE_PATH);
    }

    /**
     * User lookups are delegated to the DAO.
     *
     * @return void
     */
    public function testUserLookupsDelegateToDao(): void
    {
        $this->userDao->expects($this->once())->method('getUserByEmail')->with('a@example.com')->willReturn(array('ID' => 6));
        $this->userDao->expects($this->once())->method('getUserByLogin')->with('admin')->willReturn(array('ID' => 1));

        $this->assertSame(array('ID' => 6), $this->auth->findUserByEmail('a@example.com'));
        $this->assertSame(array('ID' => 1), $this->auth->findUserByLogin('admin'));
    }

    /**
     * Token lookups and mutations are delegated to the token DAO.
     *
     * @return void
     */
    public function testTokenOperationsDelegateToDao(): void
    {
        $this->userToken->expects($this->once())->method('getTokenByLogin')->with('admin', '0')->willReturn(array('ID' => 2));
        $this->userToken->expects($this->once())->method('updateTokenExpired')->with(2)->willReturn(true);
        $this->userToken->expects($this->once())->method('updateUserToken')->with(array('pwd_hash' => 'x'), 'admin')->willReturn(true);

        $this->assertSame(array('ID' => 2), $this->auth->findTokenByLogin('admin', '0'));
        $this->assertTrue($this->auth->markCookieAsExpired(2));
        $this->assertTrue($this->auth->renewPersistentLogin(array('pwd_hash' => 'x'), 'admin'));
    }

    /**
     * checkEmailExists() mirrors the DAO count.
     *
     * @return void
     */
    public function testCheckEmailExists(): void
    {
        $this->userDao->method('checkUserEmail')->willReturnCallback(function (string $email) {
            return $email === 'taken@example.com' ? 1 : 0;
        });

        $this->assertTrue($this->auth->checkEmailExists('taken@example.com'));
        $this->assertFalse($this->auth->checkEmailExists('free@example.com'));
    }

    /**
     * accessLevel() reads the session when no auth cookie is present.
     *
     * @return void
     */
    public function testAccessLevelFromSession(): void
    {
        $this->loginAs('editor');
        $this->assertSame('editor', $this->auth->accessLevel());

        $_SESSION = array();
        $this->assertFalse($this->auth->accessLevel());
    }

    /**
     * accessLevel() resolves the user from the auth cookie when present.
     *
     * @return void
     */
    public function testAccessLevelFromAuthCookie(): void
    {
        $_COOKIE['scriptlog_auth'] = 'encrypted';

        $reflection = new ReflectionClass(Authentication::class);
        $reflection->getProperty('session_cookies')->setValue($this->auth, 'admin');

        $this->userDao->method('getUserByLogin')->with('admin')->willReturn(array('user_level' => 'manager'));

        $this->assertSame('manager', $this->auth->accessLevel());
    }

    /**
     * accessLevel() returns false when the cookie does not resolve a user.
     *
     * @return void
     */
    public function testAccessLevelReturnsFalseForUnknownCookieUser(): void
    {
        $_COOKIE['scriptlog_auth'] = 'encrypted';

        $reflection = new ReflectionClass(Authentication::class);
        $reflection->getProperty('session_cookies')->setValue($this->auth, 'ghost');

        $this->userDao->method('getUserByLogin')->with('ghost')->willReturn(false);

        $this->assertFalse($this->auth->accessLevel());
    }

    /**
     * Administrators can reach every administrative area.
     *
     * @return void
     */
    public function testAdministratorHasFullAccess(): void
    {
        $this->loginAs('administrator');

        foreach (array(
            ActionConst::USERS,
            ActionConst::IMPORT,
            ActionConst::PRIVACY,
            ActionConst::WRITING,
            ActionConst::PLUGIN_MANAGE,
            ActionConst::PLUGINS,
            ActionConst::THEMES,
            ActionConst::CONFIGURATION,
            ActionConst::PAGES,
            ActionConst::NAVIGATION,
            ActionConst::TOPICS,
            ActionConst::COMMENTS,
            ActionConst::MEDIALIB,
            ActionConst::REPLY,
            ActionConst::POSTS,
            ActionConst::DASHBOARD,
        ) as $control) {
            $this->assertTrue($this->auth->userAccessControl($control), $control);
        }
    }

    /**
     * Managers cannot reach administrator-only areas.
     *
     * @return void
     */
    public function testManagerAccess(): void
    {
        $this->loginAs('manager');

        $this->assertTrue($this->auth->userAccessControl(ActionConst::PLUGINS));
        $this->assertTrue($this->auth->userAccessControl(ActionConst::THEMES));
        $this->assertTrue($this->auth->userAccessControl(ActionConst::TOPICS));
        $this->assertFalse($this->auth->userAccessControl(ActionConst::PLUGIN_MANAGE));
        $this->assertFalse($this->auth->userAccessControl(ActionConst::USERS));
        $this->assertTrue($this->auth->userAccessControl(ActionConst::COMMENTS));
    }

    /**
     * Editors manage posts and topics only.
     *
     * @return void
     */
    public function testEditorAccess(): void
    {
        $this->loginAs('editor');

        $this->assertTrue($this->auth->userAccessControl(ActionConst::TOPICS));
        $this->assertTrue($this->auth->userAccessControl(ActionConst::POSTS));
        $this->assertTrue($this->auth->userAccessControl(ActionConst::DASHBOARD));
        $this->assertFalse($this->auth->userAccessControl(ActionConst::COMMENTS));
        $this->assertFalse($this->auth->userAccessControl(ActionConst::CONFIGURATION));
    }

    /**
     * Authors can moderate comments, media and replies.
     *
     * @return void
     */
    public function testAuthorAccess(): void
    {
        $this->loginAs('author');

        $this->assertTrue($this->auth->userAccessControl(ActionConst::COMMENTS));
        $this->assertTrue($this->auth->userAccessControl(ActionConst::MEDIALIB));
        $this->assertTrue($this->auth->userAccessControl(ActionConst::REPLY));
        $this->assertTrue($this->auth->userAccessControl(ActionConst::POSTS));
        $this->assertFalse($this->auth->userAccessControl(ActionConst::TOPICS));
    }

    /**
     * Contributors only reach posts and the dashboard.
     *
     * @return void
     */
    public function testContributorAccess(): void
    {
        $this->loginAs('contributor');

        $this->assertTrue($this->auth->userAccessControl(ActionConst::POSTS));
        $this->assertTrue($this->auth->userAccessControl(ActionConst::DASHBOARD));
        $this->assertFalse($this->auth->userAccessControl(ActionConst::COMMENTS));
        $this->assertFalse($this->auth->userAccessControl(ActionConst::MEDIALIB));
    }

    /**
     * Subscribers and anonymous visitors only reach the dashboard, and the
     * unknown-control default is the dashboard rule.
     *
     * @return void
     */
    public function testSubscriberAndAnonymousAccess(): void
    {
        $this->loginAs('subscriber');

        $this->assertTrue($this->auth->userAccessControl(ActionConst::DASHBOARD));
        $this->assertTrue($this->auth->userAccessControl('unknown-control'));
        $this->assertFalse($this->auth->userAccessControl(ActionConst::POSTS));

        $_SESSION = array();
        $this->assertFalse($this->auth->userAccessControl(ActionConst::DASHBOARD));
    }
}
