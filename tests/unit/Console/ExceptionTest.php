<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Exception\ConsoleException;
use Scriptlog\Console\Exception\PermissionException;
use Scriptlog\Console\Exception\UnavailableException;
use Scriptlog\Console\Exception\UsageException;

/**
 * Tests for the CLI exception to exit-code mapping.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class ExceptionTest extends TestCase
{
    /**
     * @return void
     */
    public function testExceptionsMapToThePublicExitCodeContract(): void
    {
        $this->assertSame(1, (new ConsoleException('failed'))->exitCode());
        $this->assertSame(2, (new UsageException('bad usage'))->exitCode());
        $this->assertSame(3, (new PermissionException('refused'))->exitCode());
        $this->assertSame(69, (new UnavailableException('unavailable'))->exitCode());
    }
}
