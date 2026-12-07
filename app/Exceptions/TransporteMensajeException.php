<?php

namespace App\Exceptions;

use RuntimeException;

class TransporteMensajeException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly ?string $messageId = null,
        private readonly ?string $correlationId = null,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function messageId(): ?string
    {
        return $this->messageId;
    }

    public function correlationId(): ?string
    {
        return $this->correlationId;
    }
}
