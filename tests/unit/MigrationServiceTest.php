<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\UserDao;
use Scriptlog\Service\MigrationService;

/**
 * Unit tests for MigrationService author lookups.
 *
 * getImportUsers() is a thin orchestration layer over UserDao. It must
 * delegate ordering and fetch mode to the DAO and normalize empty results
 * to an array, so this suite uses a mocked UserDao and asserts delegation
 * contracts without touching the database.
 *
 * @coversDefaultClass Scriptlog\Service\MigrationService
 */
class MigrationServiceTest extends TestCase
{
    /**
     * Mocked UserDao instance.
     *
     * @var UserDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $userDao;

    /**
     * Sanitizer instance.
     *
     * @var Sanitize
     */
    private $sanitizer;

    /**
     * Service under test.
     *
     * @var MigrationService
     */
    private $service;

    /**
     * Set up a fresh service with a mocked DAO for every test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->userDao = $this->createMock(UserDao::class);
        $this->sanitizer = new Sanitize();
        $this->service = new MigrationService($this->sanitizer, $this->userDao);
    }

    /**
     * getImportUsers() must request users ordered by ID as assoc rows.
     *
     * @return void
     */
    public function testGetImportUsersDelegatesToDao(): void
    {
        $rows = array(
            array('ID' => 1, 'user_login' => 'administrator'),
            array('ID' => 2, 'user_login' => 'editor'),
        );

        $this->userDao->expects($this->once())
            ->method('getUsers')
            ->with('ID', PDO::FETCH_ASSOC)
            ->willReturn($rows);

        $this->assertSame($rows, $this->service->getImportUsers());
    }

    /**
     * getImportUsers() must normalize a false DAO result to an empty array.
     *
     * @return void
     */
    public function testGetImportUsersNormalizesEmptyResult(): void
    {
        $this->userDao->expects($this->once())
            ->method('getUsers')
            ->with('ID', PDO::FETCH_ASSOC)
            ->willReturn(false);

        $this->assertSame(array(), $this->service->getImportUsers());
    }

    /**
     * getImportUsers() must always return an array.
     *
     * @return void
     */
    public function testGetImportUsersAlwaysReturnsArray(): void
    {
        $this->userDao->method('getUsers')->willReturn(false);

        $result = $this->service->getImportUsers();

        $this->assertIsArray($result);
    }
}
