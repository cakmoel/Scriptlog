<?php

namespace Scriptlog\Core;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * Exception raised by application services.
 *
 * Implements IServiceThrowable so callers can depend on the project's throwable
 * contract rather than on a concrete framework exception.
 *
 * @category  Core Class
 * @link      https://secure.php.net/manual/en/language.exceptions.php#91159
 * @see       https://www.php.net/manual/en/language.exceptions.extending.php
 * @version   1.0
 * @since     Since Release 1.0
 */
class ServiceException extends \Exception implements IServiceThrowable
{
    /**
     * Create a service exception.
     *
     * @param string|null     $message  Exception message; falls back to the class name when empty
     * @param int             $code     Exception code forwarded to \Exception
     * @param \Throwable|null $previous Previous throwable, if any
     */
    public function __construct($message = null, $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct(
            $message ?: 'Unknown ' . get_class($this),
            (int) $code,
            $previous
        );
    }

    /**
     * Return a string representation of this exception.
     *
     * @return string Exception class, message, source location and stack trace
     */
    public function __toString(): string
    {
        return get_class($this) . "({$this->getCode()}) '{$this->message}' in {$this->getFile()}({$this->getLine()})\n"
            . "{$this->getTraceAsString()}";
    }
}
