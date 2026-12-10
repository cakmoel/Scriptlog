<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\Db;
use Scriptlog\Dao\UserDao;
use Scriptlog\Service\ExportService;

/**
 * Unit tests for ExportService.
 *
 * The constructor only resolves the database from the Registry, so the test
 * injects a mocked Db through reflection and exercises the query-building and
 * normalisation helpers without touching a real database.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Service\ExportService
 */
class ExportServiceRegressionTest extends TestCase
{
    /**
     * Mocked database wrapper.
     *
     * @var Db&\PHPUnit\Framework\MockObject\MockObject
     */
    private $dbc;

    /**
     * Mocked user DAO.
     *
     * @var UserDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $userDao;

    /**
     * Service under test.
     *
     * @var ExportService
     */
    private $service;

    /**
     * Reflection handle for private members.
     *
     * @var ReflectionClass
     */
    private $reflection;

    /**
     * Build the service and inject a mocked database.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->dbc = $this->createMock(Db::class);
        $this->userDao = $this->createMock(UserDao::class);
        $this->service = new ExportService($this->userDao);
        $this->reflection = new ReflectionClass(ExportService::class);
        $this->reflection->getProperty('dbc')->setValue($this->service, $this->dbc);
    }

    /**
     * Invoke a non-public method on the service.
     *
     * @param string $method Method name
     * @param array $args Arguments
     * @return mixed
     */
    private function invoke(string $method, array $args = array())
    {
        $ref = $this->reflection->getMethod($method);
        if (PHP_VERSION_ID < 80100) {
            $ref->setAccessible(true);
        }

        return $ref->invokeArgs($this->service, $args);
    }

    /**
     * Destination constants keep their documented values.
     *
     * @return void
     */
    public function testDestinationConstants(): void
    {
        $this->assertSame('wordpress', ExportService::DESTINATION_WORDPRESS);
        $this->assertSame('ghost', ExportService::DESTINATION_GHOST);
        $this->assertSame('blogspot', ExportService::DESTINATION_BLOGSPOT);
        $this->assertSame('scriptlog', ExportService::DESTINATION_SCRIPTLOG);
    }

    /**
     * Export users are returned as a list.
     *
     * @return void
     */
    public function testGetExportUsersReturnsDaoRows(): void
    {
        $users = array(array('ID' => 1, 'user_login' => 'admin'));
        $this->userDao->expects($this->once())
            ->method('getUsers')
            ->with('ID', PDO::FETCH_ASSOC)
            ->willReturn($users);

        $this->assertSame($users, $this->service->getExportUsers());
    }

    /**
     * A falsy DAO result is normalised to an empty array.
     *
     * @return void
     */
    public function testGetExportUsersNormalisesEmptyResult(): void
    {
        $this->userDao->method('getUsers')->willReturn(false);

        $this->assertSame(array(), $this->service->getExportUsers());
    }

    /**
     * The author ID setter casts to int.
     *
     * @return void
     */
    public function testSetAuthorIdCastsToInt(): void
    {
        $this->service->setAuthorId('12');

        $this->assertSame(12, $this->reflection->getProperty('authorId')->getValue($this->service));
    }

    /**
     * Statistics start at zero and reset back to zero.
     *
     * @return void
     */
    public function testStatsStartZeroedAndReset(): void
    {
        $this->assertSame(array(
            'posts_exported' => 0,
            'pages_exported' => 0,
            'categories_exported' => 0,
            'comments_exported' => 0,
        ), $this->service->getStats());

        $this->reflection->getProperty('exportStats')->setValue($this->service, array(
            'posts_exported' => 4,
            'pages_exported' => 2,
            'categories_exported' => 1,
            'comments_exported' => 8,
        ));
        $this->service->resetStats();

        $this->assertSame(0, $this->service->getStats()['posts_exported']);
        $this->assertSame(0, $this->service->getStats()['comments_exported']);
    }

    /**
     * Comma-separated tags are trimmed, filtered, and split.
     *
     * @return void
     */
    public function testGetPostTagsParsesCommaSeparatedField(): void
    {
        $this->assertSame(
            array('php', 'mysql', 'testing'),
            array_values($this->invoke('getPostTags', array(' php, mysql ,, testing ')))
        );
    }

    /**
     * An empty tag field yields an empty array.
     *
     * @return void
     */
    public function testGetPostTagsReturnsEmptyForEmptyField(): void
    {
        $this->assertSame(array(), $this->invoke('getPostTags', array('')));
    }

    /**
     * Empty input is not sanitized.
     *
     * @return void
     */
    public function testSanitizeInputReturnsEmptyStringForEmptyInput(): void
    {
        $this->assertSame('', $this->invoke('sanitizeInput', array('')));
    }

    /**
     * Non-empty input is passed through the sanitizer.
     *
     * @return void
     */
    public function testSanitizeInputRemovesScriptMarkup(): void
    {
        $result = $this->invoke('sanitizeInput', array('<script>alert(1)</script>Hello'));

        $this->assertIsString($result);
        $this->assertStringNotContainsString('<script>', $result);
    }

    /**
     * Posts are filtered by author and status, and enriched per row.
     *
     * @return void
     */
    public function testGetPostsBuildsFilterAndEnrichesRows(): void
    {
        $postStmt = $this->createMock(PDOStatement::class);
        $postStmt->method('fetchAll')->willReturn(array(array(
            'ID' => 5,
            'post_tags' => 'php, sql',
            'post_author' => 3,
        )));
        $topicStmt = $this->createMock(PDOStatement::class);
        $topicStmt->method('fetchAll')->willReturn(array(array('ID' => 1, 'topic_title' => 'News')));
        $commentStmt = $this->createMock(PDOStatement::class);
        $commentStmt->method('fetchAll')->willReturn(array(array('ID' => 9)));

        $statements = array($postStmt, $topicStmt, $commentStmt);
        $captured = array();

        $this->dbc->method('dbQuery')->willReturnCallback(
            function (string $sql, array $args = array()) use (&$statements, &$captured): PDOStatement {
                $captured[] = array('sql' => $sql, 'args' => $args);
                return array_shift($statements);
            }
        );

        $posts = $this->invoke('getPosts', array(3));

        $this->assertCount(1, $posts);
        $this->assertSame(array('php', 'sql'), array_values($posts[0]['tags']));
        $this->assertSame(array(array('ID' => 1, 'topic_title' => 'News')), $posts[0]['categories']);
        $this->assertSame(array(array('ID' => 9)), $posts[0]['comments']);

        $this->assertStringContainsString('post_author = ?', $captured[0]['sql']);
        $this->assertStringContainsString('post_status = ?', $captured[0]['sql']);
        $this->assertSame(array(3, 'publish'), $captured[0]['args']);
        $this->assertSame(array(5), $captured[1]['args']);
        $this->assertSame(array(5), $captured[2]['args']);
    }

    /**
     * Without an author filter only the publish condition is applied.
     *
     * @return void
     */
    public function testGetPostsOmitsAuthorFilterWhenNull(): void
    {
        $stmt = $this->createMock(PDOStatement::class);
        $stmt->method('fetchAll')->willReturn(array());

        $captured = array();
        $this->dbc->method('dbQuery')->willReturnCallback(
            function (string $sql, array $args = array()) use (&$captured, $stmt): PDOStatement {
                $captured[] = array('sql' => $sql, 'args' => $args);
                return $stmt;
            }
        );

        $this->assertSame(array(), $this->invoke('getPosts'));

        $this->assertStringNotContainsString('post_author = ?', $captured[0]['sql']);
        $this->assertSame(array('publish'), $captured[0]['args']);
    }

    /**
     * Pages are filtered by type and status, then enriched.
     *
     * @return void
     */
    public function testGetPagesBuildsFilterAndEnrichesRows(): void
    {
        $pageStmt = $this->createMock(PDOStatement::class);
        $pageStmt->method('fetchAll')->willReturn(array(array('ID' => 7, 'post_tags' => '')));
        $emptyStmt = $this->createMock(PDOStatement::class);
        $emptyStmt->method('fetchAll')->willReturn(array());

        $statements = array($pageStmt, $emptyStmt, $emptyStmt);
        $captured = array();

        $this->dbc->method('dbQuery')->willReturnCallback(
            function (string $sql, array $args = array()) use (&$statements, &$captured): PDOStatement {
                $captured[] = array('sql' => $sql, 'args' => $args);
                return array_shift($statements);
            }
        );

        $pages = $this->invoke('getPages', array());

        $this->assertCount(1, $pages);
        $this->assertSame(array(), $pages[0]['tags']);
        $this->assertStringContainsString('post_type = ?', $captured[0]['sql']);
        $this->assertSame(array('page', 'publish'), $captured[0]['args']);
    }

    /**
     * Active categories are fetched ordered by title.
     *
     * @return void
     */
    public function testGetCategoriesQueriesActiveTopics(): void
    {
        $stmt = $this->createMock(PDOStatement::class);
        $stmt->method('fetchAll')->willReturn(array(array('ID' => 1, 'topic_title' => 'News')));
        $captured = array();

        $this->dbc->method('dbQuery')->willReturnCallback(
            function (string $sql, array $args = array()) use (&$captured, $stmt): PDOStatement {
                $captured[] = array('sql' => $sql, 'args' => $args);
                return $stmt;
            }
        );

        $this->assertSame(
            array(array('ID' => 1, 'topic_title' => 'News')),
            $this->invoke('getCategories')
        );
        $this->assertStringContainsString("topic_status = 'Y'", $captured[0]['sql']);
        $this->assertStringContainsString('ORDER BY topic_title', $captured[0]['sql']);
    }

    /**
     * Only approved comments for the post are fetched.
     *
     * @return void
     */
    public function testGetPostCommentsQueriesApprovedComments(): void
    {
        $stmt = $this->createMock(PDOStatement::class);
        $stmt->method('fetchAll')->willReturn(array(array('ID' => 2)));
        $captured = array();

        $this->dbc->method('dbQuery')->willReturnCallback(
            function (string $sql, array $args = array()) use (&$captured, $stmt): PDOStatement {
                $captured[] = array('sql' => $sql, 'args' => $args);
                return $stmt;
            }
        );

        $this->assertSame(array(array('ID' => 2)), $this->invoke('getPostComments', array(4)));
        $this->assertStringContainsString("comment_status = 'approved'", $captured[0]['sql']);
        $this->assertSame(array(4), $captured[0]['args']);
    }
}
