<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Dao\UserDao;
use Scriptlog\Service\ExportService;

/**
 * Unit tests for ExportService author lookups.
 *
 * getExportUsers() is a thin orchestration layer over UserDao. It must
 * delegate ordering and fetch mode to the DAO and normalize empty results
 * to an array, so this suite uses a mocked UserDao and asserts delegation
 * contracts without touching the database.
 *
 * @coversDefaultClass Scriptlog\Service\ExportService
 */
class ExportServiceTest extends TestCase
{
    /**
     * Mocked UserDao instance.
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
        $this->service = new ExportService($this->userDao);
    }

    /**
     * getExportUsers() must request users ordered by ID as assoc rows.
     *
     * @return void
     */
    public function testGetExportUsersDelegatesToDao(): void
    {
        $rows = array(
            array('ID' => 1, 'user_login' => 'administrator'),
            array('ID' => 2, 'user_login' => 'editor'),
        );

        $this->userDao->expects($this->once())
            ->method('getUsers')
            ->with('ID', PDO::FETCH_ASSOC)
            ->willReturn($rows);

        $this->assertSame($rows, $this->service->getExportUsers());
    }

    /**
     * getExportUsers() must normalize a false DAO result to an empty array.
     *
     * @return void
     */
    public function testGetExportUsersNormalizesEmptyResult(): void
    {
        $this->userDao->expects($this->once())
            ->method('getUsers')
            ->with('ID', PDO::FETCH_ASSOC)
            ->willReturn(false);

        $this->assertSame(array(), $this->service->getExportUsers());
    }

    /**
     * getExportUsers() must always return an array.
     *
     * @return void
     */
    public function testGetExportUsersAlwaysReturnsArray(): void
    {
        $this->userDao->method('getUsers')->willReturn(false);

        $result = $this->service->getExportUsers();

        $this->assertIsArray($result);
    }
}
