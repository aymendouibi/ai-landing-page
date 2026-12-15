<?php

namespace App\Services\Billing;

use Exception;

/**
 * A payment step that failed. The message is for logs; the status is what the
 * API answers with. 5xx means our side or the provider failed.
 */
class PaymentException extends Exception
{
    public function __construct(string $message, public readonly int $status = 502)
    {
        parent::__construct($message);
    }

    /** Safe text for the client: details of provider failures stay in the logs. */
    public function publicMessage(): string
    {
        return $this->status >= 500
            ? 'The payment service is unavailable right now. Please try again later.'
            : $this->getMessage();
    }
}
