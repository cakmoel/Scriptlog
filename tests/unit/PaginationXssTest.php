<?php
/**
 * PaginationXssTest
 *
 * H4: navPage() interpolates request values into href attributes. Even
 * though it currently has no callers, the sink must stay escaped so a
 * future caller cannot introduce reflected XSS.
 */

use PHPUnit\Framework\TestCase;

class PaginationXssTest extends TestCase
{
    /** @var array */
    private $savedServer;

    /** @var array */
    private $savedGet;

    protected function setUp(): void
    {
        $this->savedServer = $_SERVER;
        $this->savedGet = $_GET;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        $_GET = $this->savedGet;
    }

    public function testNavPageEscapesRequestValues()
    {
        $_SERVER['PHP_SELF'] = '/admin/index.php"><svg onload=alert(1)>';
        $_GET['load'] = 'posts"><svg onload=alert(2)>';
        $_GET['module'] = 'x"><svg onload=alert(3)>';

        $pagination = new Pagination();
        $html = $pagination->navPage(2, 10);

        $this->assertStringNotContainsString('"><svg', $html);
        $this->assertStringNotContainsString('$_GET', $html);
        $this->assertStringContainsString('&quot;&gt;&lt;svg', $html);
    }

    public function testNavPageRendersNumericLinks()
    {
        $_SERVER['PHP_SELF'] = '/admin/index.php';
        $_GET['load'] = 'posts';
        $_GET['module'] = 'posts';

        $pagination = new Pagination();
        $html = $pagination->navPage(2, 10);

        $this->assertStringContainsString('order=1', $html);
        $this->assertStringContainsString('order=3', $html);
    }
}
