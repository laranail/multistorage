<?php

namespace Simtabi\Laranail\MultiStorage\Exceptions;

use Exception;

class MultiStorageException extends Exception
{
    /**
     * Construct the exception.
     *
     * @param string $message The Exception message to throw.
     * @param int $code The Exception code.
     * @param \Exception|null $previous The previous exception used for the exception chaining.
     */
    public function __construct($message = "", $code = 0, ?Exception $previous = null)
    {
        // You can implement any custom logic here, if needed
        parent::__construct($message, $code, $previous);
    }

    /**
     * Custom string representation of the exception.
     *
     * Here, you can customize how the exception is converted to a string, potentially including additional
     * information such as timestamps, user IDs, etc., for better debugging.
     *
     * @return string
     */
    public function __toString()
    {
        return __CLASS__ . ": [{$this->code}]: {$this->message}\n";
    }

    /**
     * Additional custom methods can be defined here.
     * For example, you might want methods for logging the exception or for providing user-friendly error messages.
     */
}