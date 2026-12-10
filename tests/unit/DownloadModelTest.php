<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\Db;
use Scriptlog\Core\Sanitize;
use Scriptlog\Model\DownloadModel;

/**
 * Unit tests for DownloadModel.
 *
 * The model is instantiated without its constructor and a mocked Db is
 * injected into the inherited protected property. Covers every query method,
 * the insert/update/delete branches, and the empty-result fallbacks.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Model\DownloadModel
 */
class DownloadModelTest extends TestCase
{
    /**
     * Mocked database wrapper.
     *
     * @var Db&\PHPUnit\Framework\MockObject\MockObject
     */
    private $dbc;

    /**
     * Model under test.
     *
     * @var DownloadModel
     */
    private $model;

    /**
     * Build the model and inject the mocked connection.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->dbc = $this->createMock(Db::class);

        $reflection = new ReflectionClass(DownloadModel::class);
        $this->model = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('dbc')->setValue($this->model, $this->dbc);
        $reflection->getProperty('prefix')->setValue($this->model, '');
    }

    /**
     * Make the next queries return the given rows.
     *
     * @param array $rows Rows for fetchAll()
     * @param array|null $row Row for fetch()
     * @return void
     */
    private function givenRows(array $rows, ?array $row = null): void
    {
        $stmt = $this->createMock(PDOStatement::class);
        $stmt->method('fetchAll')->willReturn($rows);
        $stmt->method('fetch')->willReturn($row === null ? false : $row);
        $this->dbc->method('dbQuery')->willReturn($stmt);
    }

    /**
     * The media download list is returned when present.
     *
     * @return void
     */
    public function testGetAllMediaDownloadReturnsRows(): void
    {
        $rows = array(array('ID' => 1, 'media_identifier' => 'abc'));
        $this->givenRows($rows);

        $this->assertSame($rows, $this->model->getAllMediaDownload());
    }

    /**
     * The media download list falls back to an empty array.
     *
     * @return void
     */
    public function testGetAllMediaDownloadReturnsEmptyArray(): void
    {
        $this->givenRows(array());

        $this->assertSame(array(), $this->model->getAllMediaDownload());
    }

    /**
     * A single media download row is returned.
     *
     * @return void
     */
    public function testGetMediaDownloadReturnsRow(): void
    {
        $row = array('ID' => 2, 'media_id' => 4);
        $this->givenRows(array(), $row);

        $sanitizer = $this->createMock(Sanitize::class);
        $sanitizer->method('strictSanitizer')->willReturnArgument(0);

        $this->assertSame($row, $this->model->getMediaDownload(4, $sanitizer));
    }

    /**
     * A missing media download row falls back to an empty array.
     *
     * @return void
     */
    public function testGetMediaDownloadReturnsEmptyArray(): void
    {
        $this->givenRows(array());

        $sanitizer = $this->createMock(Sanitize::class);
        $sanitizer->method('strictSanitizer')->willReturnArgument(0);

        $this->assertSame(array(), $this->model->getMediaDownload(4, $sanitizer));
    }

    /**
     * UUID identifiers are stripped of unsafe characters before binding.
     *
     * @return void
     */
    public function testGetMediaDownloadUrlSanitizesIdentifier(): void
    {
        $row = array('ID' => 3, 'media_identifier' => 'ab-12');
        $stmt = $this->createMock(PDOStatement::class);
        $stmt->method('fetch')->willReturn($row);

        $captured = array();
        $this->dbc->method('dbQuery')->willReturnCallback(
            function (string $sql, array $args = array()) use (&$captured, $stmt): PDOStatement {
                $captured = $args;
                return $stmt;
            }
        );

        $result = $this->model->getMediaDownloadURL('ab-12!!<script>', $this->createMock(Sanitize::class));

        $this->assertSame($row, $result);
        $this->assertSame(array('ab-12c'), $captured);
    }

    /**
     * Creating a download grant inserts a row with a timestamp.
     *
     * @return void
     */
    public function testCreateMediaDownloadInsertsRow(): void
    {
        $this->dbc->expects($this->once())
            ->method('dbInsert')
            ->with('tbl_media_download', $this->callback(function (array $data): bool {
                return $data['media_id'] === 4
                    && $data['media_identifier'] === 'uuid'
                    && $data['before_expired'] === 123
                    && $data['ip_address'] === '127.0.0.1'
                    && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $data['created_at']) === 1;
            }));

        $this->model->createMediaDownload(array(
            'media_id' => 4,
            'media_identifier' => 'uuid',
            'before_expired' => 123,
            'ip_address' => '127.0.0.1',
        ));
    }

    /**
     * Updating by media ID uses the sanitized ID in the where clause.
     *
     * @return void
     */
    public function testUpdateMediaDownloadByMediaId(): void
    {
        $sanitizer = $this->createMock(Sanitize::class);
        $sanitizer->method('sanitasi')->willReturnArgument(0);

        $this->dbc->expects($this->once())
            ->method('dbUpdate')
            ->with(
                'tbl_media_download',
                array('media_identifier' => 'uuid', 'before_expired' => 99, 'ip_address' => '10.0.0.1'),
                array('media_id' => 4)
            );

        $this->model->updateMediaDownload($sanitizer, array(
            'media_id' => 4,
            'media_identifier' => 'uuid',
            'before_expired' => 99,
            'ip_address' => '10.0.0.1',
        ), 4);
    }

    /**
     * Updating without a media ID falls back to the identifier and defaults.
     *
     * @return void
     */
    public function testUpdateMediaDownloadByIdentifierWithDefaults(): void
    {
        $sanitizer = $this->createMock(Sanitize::class);
        $sanitizer->method('sanitasi')->willReturnArgument(0);

        $this->dbc->expects($this->once())
            ->method('dbUpdate')
            ->with(
                'tbl_media_download',
                $this->callback(function (array $data): bool {
                    return $data['media_identifier'] === ''
                        && is_int($data['before_expired'])
                        && $data['ip_address'] === '';
                }),
                array('media_identifier' => 5)
            );

        $this->model->updateMediaDownload($sanitizer, array(), 5);
    }

    /**
     * Deleting reports whether a row was removed.
     *
     * @return void
     */
    public function testDeleteMediaDownloadReportsAffectedRows(): void
    {
        $this->dbc->method('dbDelete')->willReturn(1);
        $sanitizer = $this->createMock(Sanitize::class);
        $sanitizer->method('sanitasi')->willReturnArgument(0);

        $this->assertTrue($this->model->deleteMediaDownload(123, $sanitizer));
    }

    /**
     * Deleting a missing row reports false.
     *
     * @return void
     */
    public function testDeleteMediaDownloadReportsNoRows(): void
    {
        $this->dbc->method('dbDelete')->willReturn(0);
        $sanitizer = $this->createMock(Sanitize::class);
        $sanitizer->method('sanitasi')->willReturnArgument(0);

        $this->assertFalse($this->model->deleteMediaDownload(123, $sanitizer));
    }

    /**
     * The download count is cast to int.
     *
     * @return void
     */
    public function testGetDownloadCountByMedia(): void
    {
        $this->givenRows(array(), array('count' => '7'));

        $this->assertSame(7, $this->model->getDownloadCountByMedia(4));
    }

    /**
     * The download count defaults to zero when no row is found.
     *
     * @return void
     */
    public function testGetDownloadCountByMediaDefaultsToZero(): void
    {
        $this->givenRows(array());

        $this->assertSame(0, $this->model->getDownloadCountByMedia(4));
    }

    /**
     * History queries return rows or an empty array.
     *
     * @return void
     */
    public function testHistoryQueries(): void
    {
        $rows = array(array('ID' => 1));
        $this->givenRows($rows);

        $this->assertSame($rows, $this->model->getDownloadHistoryByMedia(4));
        $this->assertSame($rows, $this->model->getDownloadHistory(10));
        $this->assertSame($rows, $this->model->getRecentDownloads(5));
        $this->assertSame($rows, $this->model->getFileTypeDistribution());
    }

    /**
     * Creating a download log applies the documented defaults.
     *
     * @return void
     */
    public function testCreateDownloadLogAppliesDefaults(): void
    {
        $this->dbc->expects($this->once())
            ->method('dbInsert')
            ->with('tbl_download_log', array(
                'media_id' => 1,
                'media_identifier' => 'uuid',
                'ip_address' => '127.0.0.1',
                'user_agent' => '',
                'status' => 'success',
            ))
            ;

        $this->assertNull($this->model->createDownloadLog(array(
            'media_id' => 1,
            'media_identifier' => 'uuid',
            'ip_address' => '127.0.0.1',
        )));
    }
}
