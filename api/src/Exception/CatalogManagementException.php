<?php

namespace App\Exception;

final class CatalogManagementException extends \RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $httpStatus = 422,
        public readonly ?string $field = null,
    ) {
        parent::__construct($message);
    }
}
