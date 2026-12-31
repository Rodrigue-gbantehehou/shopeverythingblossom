<?php

namespace App\Exception;

final class OrderActionException extends \RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $httpStatus = 409)
    {
        parent::__construct($message);
    }
}
