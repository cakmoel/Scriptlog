<?php
/**
 * CoreExceptionTest
 *
 * Unit tests for the core exception classes that were stripped of the dead
 * `$code = $this->getCode();` assignment in the 1.10.1 cleanup:
 *
 *  - Scriptlog\Core\DbException      (extends \PDOException)
 *  - Scriptlog\Core\ModelException   (extends \Exception)
 *  - Scriptlog\Core\ProviderException (extends \Exception)
 *
 * The tests pin the observable constructor behaviour (message, code and
 * previous-exception propagation) so the removed assignment cannot silently
 * change it again.
 *
 * @category UnitTests
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 * @since    Since Release 1.10.1
 */

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\DbException;
use Scriptlog\Core\IDbThrowable;
use Scriptlog\Core\IModelThrowable;
use Scriptlog\Core\IProviderThrowable;
use Scriptlog\Core\ModelException;
use Scriptlog\Core\ProviderException;

/**
 * CoreExceptionTest
 *
 * @category UnitTests
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 * @since    Since Release 1.10.1
 */
class CoreExceptionTest extends TestCase
{
    /**
     * Exception classes under test, mapped to the marker interface each one
     * must implement.
     *
     * @return array<string, array{0: class-string, 1: class-string}>
     */
    public function exceptionProvider()
    {
        return [
            'DbException' => [DbException::class, IDbThrowable::class],
            'ModelException' => [ModelException::class, IModelThrowable::class],
            'ProviderException' => [ProviderException::class, IProviderThrowable::class],
        ];
    }

    /**
     * The classes extend the expected SPL exception type.
     *
     * @return void
     */
    public function testExceptionHierarchy()
    {
        $this->assertInstanceOf(\PDOException::class, new DbException('db failure'));
        $this->assertInstanceOf(\Exception::class, new ModelException('model failure'));
        $this->assertInstanceOf(\Exception::class, new ProviderException('provider failure'));
    }

    /**
     * Each exception implements its marker interface.
     *
     * @param class-string $class
     * @param class-string $interface
     * @return void
     *
     * @dataProvider exceptionProvider
     */
    public function testMarkerInterfaceIsImplemented($class, $interface)
    {
        $exception = new $class('failure');

        $this->assertInstanceOf($interface, $exception);
    }

    /**
     * The message passed to the constructor is preserved.
     *
     * @param class-string $class
     * @return void
     *
     * @dataProvider exceptionProvider
     */
    public function testMessageIsPreserved($class)
    {
        $exception = new $class('Something failed.');

        $this->assertSame('Something failed.', $exception->getMessage());
    }

    /**
     * A custom code must survive the constructor. This is the behaviour that
     * the removed `$code = $this->getCode();` assignment used to mask.
     *
     * @param class-string $class
     * @return void
     *
     * @dataProvider exceptionProvider
     */
    public function testCodeIsPreserved($class)
    {
        $exception = new $class('Something failed.', 42);

        $this->assertSame(42, $exception->getCode());
    }

    /**
     * The previous exception is preserved and returned by getPrevious().
     *
     * @param class-string $class
     * @return void
     *
     * @dataProvider exceptionProvider
     */
    public function testPreviousExceptionIsPreserved($class)
    {
        $previous = new \RuntimeException('root cause');

        $exception = new $class('Something failed.', 0, $previous);

        $this->assertSame($previous, $exception->getPrevious());
    }

    /**
     * An empty message triggers a fresh exception of the same class with an
     * "Unknown..." message, preserving the long-standing guard behaviour.
     *
     * @param class-string $class
     * @return void
     *
     * @dataProvider exceptionProvider
     */
    public function testEmptyMessageThrowsSameClass($class)
    {
        $this->expectException($class);
        $this->expectExceptionMessage('Unknown');

        new $class('');
    }

    /**
     * A null message behaves like an empty message for the untyped variants.
     *
     * @return void
     */
    public function testNullMessageThrowsModelException()
    {
        $this->expectException(ModelException::class);
        $this->expectExceptionMessage('Unknown');

        new ModelException(null);
    }

    /**
     * __toString() renders the class name, message, file/line and stack trace.
     *
     * @return void
     */
    public function testToStringContainsClassAndMessage()
    {
        $exception = new ModelException('Rendered message.');

        $string = (string)$exception;

        $this->assertStringContainsString(ModelException::class, $string);
        $this->assertStringContainsString('Rendered message.', $string);
        $this->assertStringContainsString('#0', $string);
    }
}
