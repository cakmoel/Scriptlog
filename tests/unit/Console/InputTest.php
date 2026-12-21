<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Input;

/**
 * Tests for the pure argv parser.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class InputTest extends TestCase
{
    /**
     * @return void
     */
    public function testParsesCommandArgumentsAndOptions(): void
    {
        $input = Input::fromArgv(array(
            'scriptlog', 'post:list', '42', '--limit=5', '--json', '-vq', '--', '--literal',
        ));

        $this->assertSame('post:list', $input->command());
        $this->assertSame('42', $input->argument(0));
        $this->assertSame('5', $input->option('limit'));
        $this->assertTrue($input->hasOption('json'));
        $this->assertTrue($input->hasOption('v'));
        $this->assertTrue($input->hasOption('q'));
        $this->assertSame('--literal', $input->argument(1));
    }

    /**
     * @return void
     */
    public function testFlagsReturnDefaultOptionValue(): void
    {
        $input = Input::fromArgv(array('scriptlog', 'doctor', '--force'));

        $this->assertTrue($input->hasOption('force'));
        $this->assertNull($input->option('force'));
        $this->assertSame('fallback', $input->option('missing', 'fallback'));
    }

    /**
     * @return void
     */
    public function testVerbosityHonoursQuietAndVerbose(): void
    {
        $quiet = Input::fromArgv(array('scriptlog', 'about', '-q'));
        $verbose = Input::fromArgv(array('scriptlog', 'about', '-v'));
        $normal = Input::fromArgv(array('scriptlog', 'about'));

        $this->assertSame(0, $quiet->verbosity());
        $this->assertSame(2, $verbose->verbosity());
        $this->assertSame(1, $normal->verbosity());
    }

    /**
     * @return void
     */
    public function testVerbositySupportsClusteredAndLongVerboseFlags(): void
    {
        $this->assertSame(2, Input::fromArgv(array('scriptlog', 'about', '-v'))->verbosity());
        $this->assertSame(3, Input::fromArgv(array('scriptlog', 'about', '-vv'))->verbosity());
        $this->assertSame(2, Input::fromArgv(array('scriptlog', 'about', '--verbose'))->verbosity());
        $this->assertSame(3, Input::fromArgv(array('scriptlog', 'about', '--verbose=2'))->verbosity());
        $this->assertSame(1, Input::fromArgv(array('scriptlog', 'about', '--verbose=0'))->verbosity());
        $this->assertSame(0, Input::fromArgv(array('scriptlog', 'about', '-vv', '-q'))->verbosity());
        $this->assertSame(1, Input::fromArgv(array('scriptlog', 'about', '--', '-vv'))->verbosity());
    }

    /**
     * @return void
     */
    public function testJsonSupportsBothSpellings(): void
    {
        $this->assertTrue(Input::fromArgv(array('scriptlog', 'about', '--json'))->wantsJson());
        $this->assertTrue(Input::fromArgv(array('scriptlog', 'about', '--format=json'))->wantsJson());
        $this->assertFalse(Input::fromArgv(array('scriptlog', 'about'))->wantsJson());
        $this->assertFalse(Input::fromArgv(array('scriptlog', 'about', '--format=text'))->wantsJson());
    }

    /**
     * @return void
     */
    public function testPlainSupportsBothSpellings(): void
    {
        $this->assertTrue(Input::fromArgv(array('scriptlog', 'about', '--plain'))->isPlain());
        $this->assertTrue(Input::fromArgv(array('scriptlog', 'about', '--format=plain'))->isPlain());
        $this->assertFalse(Input::fromArgv(array('scriptlog', 'about'))->isPlain());
    }

    /**
     * @return void
     */
    public function testInteractiveCanBeDisabled(): void
    {
        $this->assertTrue(Input::fromArgv(array('scriptlog', 'about'))->isInteractive());
        $this->assertFalse(Input::fromArgv(array('scriptlog', 'about', '--no-interaction'))->isInteractive());
        $this->assertFalse(Input::fromArgv(array('scriptlog', 'about', '-n'))->isInteractive());
    }
}
