<?php
declare(strict_types=1);

final class AIProviderException extends RuntimeException
{
    /** @param array<string,mixed> $diagnostics */
    public function __construct(
        string $message,
        public readonly string $provider,
        public readonly int $httpStatus=0,
        public readonly int $retryAfter=0,
        public readonly array $diagnostics=[]
    ) {
        parent::__construct($message,$httpStatus);
    }
}
