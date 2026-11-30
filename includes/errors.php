<?php

declare (strict_types=1);
/** Application failure translated into the existing response format by request handlers. */
class RequestFailure extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $errorCode, string $message)
    {
        $this->message = $message;
    }
}
final class DeletionConflictException extends DomainException
{
    public function __construct(private readonly array $conflict)
    {
        $this->message = (string) ($conflict['message'] ?? 'This record cannot be deleted while related records still exist.');
    }
    public function payload(): array
    {
        return ['ok' => false, 'code' => 'deletion_conflict'] + $this->conflict;
    }
}
final class ScanRejection extends DomainException
{
    public function __construct(string $message, public readonly string $reasonCode)
    {
        $this->message = $message;
    }
}
