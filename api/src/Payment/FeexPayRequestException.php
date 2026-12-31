<?php

namespace App\Payment;

/**
 * A FeexPay payment request that was not accepted.
 * definitive = no transaction exists for this idempotency key, so the attempt may be closed.
 * serverError = FeexPay answered 5xx: the key was not consumed, replaying the same request is safe.
 * Otherwise (timeout, 409, 429...) the outcome is unknown and the attempt must stay pending.
 */
final class FeexPayRequestException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $definitive,
        public readonly bool $serverError = false,
        public readonly string $failureCode = 'unknown',
        /** FeexPay's own reason, without personal data, for the log and the order page of the admin. */
        public readonly ?string $detail = null,
    ) {
        parent::__construct($message);
    }
}
