<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\IServiceThrowable;
use Scriptlog\Core\IThrowable;
use Scriptlog\Core\ServiceException;

/**
 * ServiceExceptionTest - guards the service exception contract.
 *
 * The constructor previously discarded the caller-supplied code and threw from
 * inside itself for an empty message; these tests pin the corrected behaviour.
 */
class ServiceExceptionTest extends TestCase
{
    /**
     * Message, code and the throwable interfaces must be preserved.
     */
    public function testPreservesMessageAndCode(): void
    {
        $exception = new ServiceException('Language not found', 404);

        $this->assertSame('Language not found', $exception->getMessage());
        $this->assertSame(404, $exception->getCode());
        $this->assertInstanceOf(IServiceThrowable::class, $exception);
        $this->assertInstanceOf(IThrowable::class, $exception);
    }

    /**
     * A previous throwable must remain reachable through getPrevious().
     */
    public function testPreservesPreviousThrowable(): void
    {
        $previous = new \RuntimeException('root cause', 7);
        $exception = new ServiceException('wrapped', 500, $previous);

        $this->assertSame($previous, $exception->getPrevious());
        $this->assertSame(500, $exception->getCode());
    }

    /**
     * An empty message must not throw from the constructor and must yield a readable fallback.
     */
    public function testEmptyMessageUsesFallbackWithoutThrowing(): void
    {
        $exception = new ServiceException();

        $this->assertSame('Unknown ' . ServiceException::class, $exception->getMessage());
        $this->assertSame(0, $exception->getCode());
    }

    /**
     * __toString() must include the class, message and source location.
     */
    public function testToStringDescribesTheException(): void
    {
        $exception = new ServiceException('boom', 422);

        $rendered = (string) $exception;

        $this->assertStringContainsString(ServiceException::class . '(422)', $rendered);
        $this->assertStringContainsString('boom', $rendered);
        $this->assertStringContainsString(__FILE__, $rendered);
    }
}
