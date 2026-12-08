<?php
/**
 * RandomPickerTest
 *
 * S6: the random post/page pickers must not use ORDER BY RAND() (full-table
 * scan). They fetch candidate IDs from a bounded recent window
 * (ORDER BY ID DESC LIMIT n, index-backed) and draw in PHP with random_int().
 */

use PHPUnit\Framework\TestCase;

class RandomPickerTest extends TestCase
{
    public function testNoOrderByRandInPickers()
    {
        $postModel = file_get_contents(APP_ROOT . 'lib/model/PostModel.php');
        $pageModel = file_get_contents(APP_ROOT . 'lib/model/PageModel.php');

        $this->assertSame(0, preg_match('/ORDER\s+BY\s+RAND\s*\(/i', $postModel));
        $this->assertSame(0, preg_match('/ORDER\s+BY\s+RAND\s*\(/i', $pageModel));
    }

    public function testPickersUseBoundedWindowAndPhpDraw()
    {
        $postModel = file_get_contents(APP_ROOT . 'lib/model/PostModel.php');
        $pageModel = file_get_contents(APP_ROOT . 'lib/model/PageModel.php');

        $this->assertStringContainsString('ORDER BY ID DESC LIMIT', $postModel);
        $this->assertStringContainsString('random_int(', $postModel);
        $this->assertStringContainsString('ORDER BY ID DESC LIMIT', $pageModel);
        $this->assertStringContainsString('random_int(', $pageModel);
    }
}
