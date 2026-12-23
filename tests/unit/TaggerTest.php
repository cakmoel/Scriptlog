<?php
/**
 * TaggerTest
 *
 * Unit tests for lib/utility/tagger.php: pure helpers (slug, unique compact,
 * truncation) and the database-backed tag renderers for both rewrite modes.
 *
 * @category Tests
 */

use PHPUnit\Framework\TestCase;

class TaggerTest extends TestCase
{
    /**
     * Previous Registry connection.
     *
     * @var mixed
     */
    private $previousDbc;

    /**
     * Install fixture settings and tag rows.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->previousDbc = Registry::isKeySet('dbc') ? Registry::get('dbc') : null;

        $db = $this->createMock(Db::class);
        $db->method('dbSelect')->willReturn(array(
            array('setting_name' => 'app_url', 'setting_value' => 'https://example.com'),
            array('setting_name' => 'site_name', 'setting_value' => 'Test'),
            array('setting_name' => 'permalink_setting', 'setting_value' => '{"rewrite":"yes"}'),
        ));
        $db->method('dbQuery')->willReturnCallback(function ($sql) {
            if (strpos($sql, 'HAVING') !== false) {
                return $this->createMock(PDOStatement::class);
            }
            if (strpos($sql, 'DISTINCT LOWER(post_tags)') !== false) {
                $statement = $this->createMock(PDOStatement::class);
                $statement->method('fetch')->willReturnOnConsecutiveCalls(
                    array('postTags' => 'php, mysql'),
                    array('postTags' => 'php'),
                    false
                );

                return $statement;
            }

            return null;
        });

        Registry::set('dbc', $db);
        reset_app_settings_cache();
        reset_app_info_cache();
    }

    /**
     * Restore the connection and caches.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Registry::set('dbc', $this->previousDbc);
        reset_app_settings_cache();
        reset_app_info_cache();
    }

    /**
     * Slugs lowercase, collapse separators and drop punctuation.
     *
     * @return void
     */
    public function testTagSlug(): void
    {
        $this->assertSame('hello-world', tag_slug('Hello World!'));
        $this->assertSame('multiple-spaces', tag_slug('  Multiple   Spaces  '));
        $this->assertSame('already-slugged', tag_slug('already-slugged'));
        $this->assertSame('café-au-lait', tag_slug('Café au lait'));
        $this->assertSame('', tag_slug('!!!'));
    }

    /**
     * Duplicates are removed and keys are re-indexed.
     *
     * @return void
     */
    public function testArrayUniqueCompact(): void
    {
        $this->assertSame(array(0 => 'a', 1 => 'b'), array_unique_compact(array('a', 'b', 'a')));
        $this->assertSame(array(0 => 1, 1 => 2), array_unique_compact(array(1, 1, 2)));
        $this->assertSame(array(), array_unique_compact(array()));
    }

    /**
     * Multi-word tags are truncated to the word limit; single tags pass through.
     *
     * @return void
     */
    public function testTruncateTags(): void
    {
        $this->assertSame('hello, world', truncate_tags('hello world foo bar', 2));
        $this->assertSame('single', truncate_tags('single'));
    }

    /**
     * tag_query renders query-string tag links and handles an unavailable
     * statement.
     *
     * @return void
     */
    public function testTagQuery(): void
    {
        $html = tag_query();

        $this->assertStringContainsString('?tag=php', $html);
        $this->assertStringContainsString('?tag= mysql', $html);
        $this->assertSame(2, substr_count($html, '<li'));

        Registry::set('dbc', new class {
            public function dbQuery($sql)
            {
                return null;
            }
        });
        $this->assertSame(array(), tag_query());
    }

    /**
     * tag_path renders path-style tag links and handles an unavailable
     * statement.
     *
     * @return void
     */
    public function testTagPath(): void
    {
        $html = tag_path();

        $this->assertStringContainsString('/tag/php', $html);
        $this->assertStringContainsString('mysql', $html);
        $this->assertSame(2, substr_count($html, '<li'));

        Registry::set('dbc', new class {
            public function dbQuery($sql)
            {
                return null;
            }
        });
        $this->assertSame(array(), tag_path());
    }

    /**
     * outputting_tags picks the renderer from the rewrite setting.
     *
     * @return void
     */
    public function testOutputtingTagsDispatchesOnRewriteStatus(): void
    {
        $html = outputting_tags();
        $this->assertStringContainsString('/tag/php', $html);
    }
}
