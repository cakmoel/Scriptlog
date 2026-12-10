<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\DateGenerator;

/**
 * Unit tests for DateGenerator.
 *
 * Exercises every supported date/time input and output format, including
 * separator, compact, month-name, year-first and datetime variants, plus the
 * day/week/month arithmetic helpers.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Core\DateGenerator
 */
class DateGeneratorTest extends TestCase
{
    /**
     * Fresh generator in the default dmy format.
     *
     * @var DateGenerator
     */
    private $generator;

    /**
     * Create a fresh generator.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->generator = new DateGenerator();
    }

    /**
     * The constructor seeds the month names and default format.
     *
     * @return void
     */
    public function testConstructorDefaults(): void
    {
        $this->assertSame('dmy', $this->generator->date_format);
        $this->assertCount(12, $this->generator->monthalpha);
        $this->assertSame('Jan', $this->generator->monthalpha[1]);
        $this->assertSame('Dec', $this->generator->monthalpha[12]);
    }

    /**
     * A global date format overrides the default.
     *
     * @return void
     */
    public function testConstructorHonoursGlobalDateFormat(): void
    {
        $GLOBALS['date_format'] = 'mdy';

        try {
            $generator = new DateGenerator();
            $this->assertSame('mdy', $generator->date_format);
        } finally {
            unset($GLOBALS['date_format']);
        }
    }

    /**
     * formatDate renders every supported output format.
     *
     * @return void
     */
    public function testFormatDateVariants(): void
    {
        $cases = array(
            'dmy' => '01 Feb 2024',
            'mdy' => 'Feb 01 2024',
            'dd/mm/yyyy' => '01/02/2024',
            'dd.mm.yyyy' => '01.02.2024',
            'dd/mm/yy' => '01/02/24',
            'ymd' => '2024 Feb 01',
            'unknown' => '2024 Feb 01',
        );

        foreach ($cases as $format => $expected) {
            $this->generator->date_format = $format;
            $this->assertSame($expected, $this->generator->formatDate('01', '02', '2024'), $format);
        }
    }

    /**
     * Separator dates follow the configured day/month order.
     *
     * @return void
     */
    public function testGetInternalDateWithSeparators(): void
    {
        $this->assertSame('2024-02-01', $this->generator->getInternalDate('01/02/2024'));

        $this->generator->date_format = 'mdy';
        $this->assertSame('2024-01-02', $this->generator->getInternalDate('01/02/2024'));
    }

    /**
     * Month-name dates in day-first order are accepted.
     *
     * @return void
     */
    public function testGetInternalDateWithMonthName(): void
    {
        $this->assertSame('2024-01-05', $this->generator->getInternalDate('05-Jan-2024'));
        $this->assertSame('2024-01-05', $this->generator->getInternalDate('5Jan2024'));
    }

    /**
     * Year-first inputs are accepted with digits or a month name.
     *
     * @return void
     */
    public function testGetInternalDateYearFirst(): void
    {
        $this->assertSame('2024-01-05', $this->generator->getInternalDate('2024-01-05'));
        $this->assertSame('2024-01-05', $this->generator->getInternalDate('Jan 5 2024'));
        $this->assertSame('2024-01-05', $this->generator->getInternalDate('Jan052024'));
    }

    /**
     * Compact numeric dates follow the configured format.
     *
     * @return void
     */
    public function testGetInternalDateCompact(): void
    {
        $this->assertSame('2024-02-01', $this->generator->getInternalDate('01022024'));

        $this->generator->date_format = 'mdy';
        $this->assertSame('2024-01-02', $this->generator->getInternalDate('01022024'));

        $this->generator->date_format = 'ymd';
        $this->assertSame('2024-01-02', $this->generator->getInternalDate('20240102'));
    }

    /**
     * Year-first month-name input is accepted.
     *
     * @return void
     */
    public function testGetInternalDateYearAlpha(): void
    {
        $this->assertSame('2024-01-02', $this->generator->getInternalDate('2024-Jan-02'));
    }

    /**
     * Two-digit years are windowed around 1950/2050.
     *
     * @return void
     */
    public function testGetInternalDateExpandsShortYears(): void
    {
        $this->assertSame('2024-02-01', $this->generator->getInternalDate('01/02/24'));
        $this->assertSame('1999-02-01', $this->generator->getInternalDate('01/02/99'));
        $this->assertSame('2005-02-01', $this->generator->getInternalDate('01/02/5'));
        $this->assertSame('2123-02-01', $this->generator->getInternalDate('01/02/123'));
    }

    /**
     * Long input is truncated to its date portion.
     *
     * @return void
     */
    public function testGetInternalDateHandlesLongInput(): void
    {
        $this->assertSame('2024-02-01', $this->generator->getInternalDate('01/02/2024 garbage'));
    }

    /**
     * Invalid dates return false and record an error.
     *
     * @return void
     */
    public function testGetInternalDateRejectsInvalidInput(): void
    {
        $this->assertFalse($this->generator->getInternalDate('not a date'));
        $this->assertSame('This is not a valid date', $this->generator->getErrors());
    }

    /**
     * Every supported time input format is accepted.
     *
     * @return void
     */
    public function testGetInternalTimeVariants(): void
    {
        $this->assertSame('12:30:45', $this->generator->getInternalTime('12:30:45'));
        $this->assertSame('12:30:45', $this->generator->getInternalTime('123045'));
        $this->assertSame('12:30:00', $this->generator->getInternalTime('12:30'));
        $this->assertSame('12:30:00', $this->generator->getInternalTime('1230'));
        $this->assertSame('12:30:45', $this->generator->getInternalTime('12:30:45.123'));
    }

    /**
     * Out-of-range time components are rejected individually.
     *
     * @return void
     */
    public function testGetInternalTimeRejectsOutOfRangeComponents(): void
    {
        $this->assertFalse($this->generator->getInternalTime('24:00:00'));
        $this->assertSame('Invalid HOURS', $this->generator->getErrors());

        $this->assertFalse($this->generator->getInternalTime('12:60:00'));
        $this->assertSame('Invalid MINUTES', $this->generator->getErrors());

        $this->assertFalse($this->generator->getInternalTime('12:30:60'));
        $this->assertSame('Invalid SECONDS', $this->generator->getErrors());
    }

    /**
     * Unparseable time input is rejected.
     *
     * @return void
     */
    public function testGetInternalTimeRejectsGarbage(): void
    {
        $this->assertFalse($this->generator->getInternalTime('abc'));
        $this->assertSame('This is not a valid time', $this->generator->getErrors());
    }

    /**
     * A date and time separated by a space are combined.
     *
     * @return void
     */
    public function testGetInternalDateTimeCombinesParts(): void
    {
        $this->assertSame('2024-02-01 12:30:45', $this->generator->getInternalDateTime('01/02/2024 12:30:45'));
    }

    /**
     * Input without a space is rejected.
     *
     * @return void
     */
    public function testGetInternalDateTimeRejectsMissingTime(): void
    {
        $this->assertFalse($this->generator->getInternalDateTime('01/02/2024'));
    }

    /**
     * An invalid time portion rejects the whole datetime.
     *
     * @return void
     */
    public function testGetInternalDateTimeRejectsInvalidTime(): void
    {
        $this->assertFalse($this->generator->getInternalDateTime('01/02/2024 99:99:99'));
        $this->assertSame('This is not a valid datetime', $this->generator->getErrors());
    }

    /**
     * Internal dates are rendered in the external format.
     *
     * @return void
     */
    public function testGetExternalDateVariants(): void
    {
        $this->assertSame('01 Feb 2024', $this->generator->getExternalDate('20240201'));
        $this->assertSame('01 Feb 2024', $this->generator->getExternalDate('2024-02-01'));
        $this->assertSame('01 Feb 2024', $this->generator->getExternalDate('01-Feb-24'));
        $this->assertSame('', $this->generator->getExternalDate('00000000'));
        $this->assertSame('', $this->generator->getExternalDate('0000-00-00'));
    }

    /**
     * An 11-character input is returned unchanged.
     *
     * @return void
     */
    public function testGetExternalDateReturnsElevenCharInput(): void
    {
        $this->assertSame('01-Feb-2024', $this->generator->getExternalDate('01-Feb-2024'));
    }

    /**
     * Datetime input is reduced to its date portion.
     *
     * @return void
     */
    public function testGetExternalDateStripsTime(): void
    {
        $this->assertSame('01 Feb 2024', $this->generator->getExternalDate('2024-02-01 12:00:00'));
    }

    /**
     * Invalid internal dates return the input and record an error.
     *
     * @return void
     */
    public function testGetExternalDateRejectsInvalidInput(): void
    {
        $this->assertSame('abc', $this->generator->getExternalDate('abc'));
        $this->assertSame('This is not a valid date', $this->generator->getErrors());
    }

    /**
     * An impossible calendar date is rejected by the 8-digit parser.
     *
     * @return void
     */
    public function testGetExternalDateRejectsImpossibleDate(): void
    {
        $this->assertSame('20241301', $this->generator->getExternalDate('20241301'));
    }

    /**
     * verifyDate accepts valid values and fills leading zeroes.
     *
     * @return void
     */
    public function testVerifyDateAcceptsValidValues(): void
    {
        $this->assertSame('2024-02-01', $this->generator->verifyDate('1', '2', '2024'));
        $this->assertSame('2024-01-01', $this->generator->verifyDate('1', 'Jan', '2024'));
    }

    /**
     * verifyDate rejects an unknown month name.
     *
     * @return void
     */
    public function testVerifyDateRejectsUnknownMonthName(): void
    {
        $this->assertFalse($this->generator->verifyDate('1', 'Foo', '2024'));
        $this->assertSame('Month name is invalid', $this->generator->getErrors());
    }

    /**
     * verifyDate rejects impossible calendar dates.
     *
     * @return void
     */
    public function testVerifyDateRejectsImpossibleDate(): void
    {
        $this->assertFalse($this->generator->verifyDate('31', '2', '2024'));
        $this->assertSame('This is not a valid date', $this->generator->getErrors());
    }

    /**
     * verifyTime strips validation to valid ranges.
     *
     * @return void
     */
    public function testVerifyTime(): void
    {
        $this->assertSame('23:59:59', $this->generator->verifyTime('23', '59', '59'));
        $this->assertFalse($this->generator->verifyTime('24', '00', '00'));
    }

    /**
     * Days can be added and subtracted.
     *
     * @return void
     */
    public function testAddDays(): void
    {
        $this->assertSame('2024-01-11', $this->generator->addDays('2024-01-01', 10));
        $this->assertSame('2023-12-25', $this->generator->addDays('2024-01-01', -7));
    }

    /**
     * Weeks are converted to days.
     *
     * @return void
     */
    public function testAddWeeks(): void
    {
        $this->assertSame('2024-01-15', $this->generator->addWeeks('2024-01-01', 2));
    }

    /**
     * Months are added through the timestamp conversion.
     *
     * @return void
     */
    public function testAddMonths(): void
    {
        $this->assertSame('2024-02-15', $this->generator->addMonths('2024-01-15', 1));
        $this->assertSame('2024-12-15', $this->generator->addMonths('2024-01-15', 11));
    }
}
