<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\LogError;

/**
 * LogErrorFatalErrorTypeTest
 *
 * Covers LogError::isFatalErrorType(), the guard used by the production
 * shutdown handler in lib/utility/whoops-error.php. Only fatal errors may be
 * promoted to an exception at shutdown; promoting warnings (for example an
 * unwritable cache file) turned successful API requests into 301 redirects.
 *
 * @category Unit Test
 * @author   M.Noermoehammad
 * @license  MIT
 */
class LogErrorFatalErrorTypeTest extends TestCase
{
    /**
     * Error types that must be treated as fatal.
     *
     * @return array<string, array<int, int>>
     */
    public function fatalTypeProvider(): array
    {
        return [
            'E_ERROR' => [E_ERROR],
            'E_PARSE' => [E_PARSE],
            'E_CORE_ERROR' => [E_CORE_ERROR],
            'E_COMPILE_ERROR' => [E_COMPILE_ERROR],
            'E_USER_ERROR' => [E_USER_ERROR],
            'E_RECOVERABLE_ERROR' => [E_RECOVERABLE_ERROR],
        ];
    }

    /**
     * Error types that must never be promoted to an exception at shutdown.
     *
     * @return array<string, array<int, int>>
     */
    public function nonFatalTypeProvider(): array
    {
        return [
            'E_WARNING' => [E_WARNING],
            'E_NOTICE' => [E_NOTICE],
            'E_USER_WARNING' => [E_USER_WARNING],
            'E_USER_NOTICE' => [E_USER_NOTICE],
            'E_DEPRECATED' => [E_DEPRECATED],
            'E_USER_DEPRECATED' => [E_USER_DEPRECATED],
            'E_STRICT' => [2048],
        ];
    }

    /**
     * @dataProvider fatalTypeProvider
     * @param int $type PHP error type constant
     * @return void
     */
    public function testFatalErrorTypesAreRecognised($type)
    {
        $this->assertTrue(LogError::isFatalErrorType($type));
    }

    /**
     * @dataProvider nonFatalTypeProvider
     * @param int $type PHP error type constant
     * @return void
     */
    public function testNonFatalErrorTypesAreIgnored($type)
    {
        $this->assertFalse(LogError::isFatalErrorType($type));
    }

    /**
     * Numeric strings and floats must be normalised before comparison.
     *
     * @return void
     */
    public function testCastsNumericInput()
    {
        $this->assertTrue(LogError::isFatalErrorType((string) E_ERROR));
        $this->assertFalse(LogError::isFatalErrorType((string) E_WARNING));
    }
}
