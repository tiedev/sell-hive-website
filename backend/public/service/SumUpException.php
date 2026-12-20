<?php

/** error of a request to SumUp: code like READER_OFFLINE, READER_BUSY, not_configured, unreachable; HTTP status */
class SumUpException extends RuntimeException
{
    private string $errorCode;
    private int $status;

    public function __construct(string $message, string $errorCode, int $status, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->errorCode = $errorCode;
        $this->status = $status;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getStatus(): int
    {
        return $this->status;
    }
}
