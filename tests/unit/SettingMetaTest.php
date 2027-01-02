<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\SettingMeta;

/**
 * Unit tests for SettingMeta.
 *
 * SettingMeta maps raw tbl_settings setting_name values to a human
 * readable label, a one-line description, secret/read-only flags and
 * task grouping for the admin settings templates.
 *
 * @coversDefaultClass Scriptlog\Core\SettingMeta
 */
class SettingMetaTest extends TestCase
{
    /**
     * meta() returns the label for a known setting.
     *
     * @return void
     */
    public function testMetaReturnsLabelForKnownSetting(): void
    {
        $meta = SettingMeta::meta('site_name');

        $this->assertNotNull($meta);
        $this->assertSame('Site Title', $meta['label']);
        $this->assertSame('Shown as the site title.', $meta['description']);
        $this->assertFalse($meta['secret']);
        $this->assertFalse($meta['readOnly']);
        $this->assertSame('Site identity', $meta['group']);
    }

    /**
     * meta() marks secrets as secret and read-only.
     *
     * @return void
     */
    public function testMetaMarksAppKeyAsSecretAndReadOnly(): void
    {
        $meta = SettingMeta::meta('app_key');

        $this->assertNotNull($meta);
        $this->assertTrue($meta['secret']);
        $this->assertTrue($meta['readOnly']);
    }

    /**
     * meta() returns null for an unknown setting name.
     *
     * @return void
     */
    public function testMetaReturnsNullForUnknownSetting(): void
    {
        $this->assertNull(SettingMeta::meta('not_a_real_setting'));
    }

    /**
     * sortByTask() drops unknown settings and orders rows by task group.
     *
     * @return void
     */
    public function testSortByTaskFiltersAndOrdersByGroup(): void
    {
        $settings = array(
            array('ID' => 1, 'setting_name' => 'app_key', 'setting_value' => 'x'),
            array('ID' => 2, 'setting_name' => 'app_url', 'setting_value' => 'http://x'),
            array('ID' => 3, 'setting_name' => 'site_name', 'setting_value' => 'Blog'),
            array('ID' => 4, 'setting_name' => 'site_tagline', 'setting_value' => 'A blog'),
            array('ID' => 5, 'setting_name' => 'site_description', 'setting_value' => 'desc'),
            array('ID' => 6, 'setting_name' => 'site_keywords', 'setting_value' => 'blog'),
            array('ID' => 7, 'setting_name' => 'site_email', 'setting_value' => 'a@b.c'),
            array('ID' => 8, 'setting_name' => 'mystery_key', 'setting_value' => 'x'),
        );

        $sorted = SettingMeta::sortByTask($settings);

        $this->assertSame(
            array('site_name', 'site_tagline', 'site_description', 'site_keywords', 'app_url', 'site_email', 'app_key'),
            array_map(function ($row) {
                return $row['setting_name'];
            }, $sorted)
        );
    }
}
