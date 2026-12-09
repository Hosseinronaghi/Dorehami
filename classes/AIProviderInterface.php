<?php
declare(strict_types=1);

interface AIProviderInterface
{
    public function id(): string;
    public function model(): string;
    public function isConfigured(): bool;
    /** @return array{data:array<string,mixed>,latency_ms:int,http_status:int,request_id:string} */
    public function json(string $system,string $user,int $timeout=10): array;
}
