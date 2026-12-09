<?php
declare(strict_types=1);
/** Backward-compatible facade. New code should use AIManager directly. */
final class AIService
{
    private AIManager $manager;
    public function __construct(){ $this->manager=new AIManager(); }
    public function isConfigured(): bool{return $this->manager->isConfigured();}
    /** @return array<string,mixed> */
    public function json(string $system,string $user,int $timeout=10): array{return $this->manager->json($system,$user,$timeout,'legacy');}
    /** @return array{ok:bool,message:string,provider?:string,data?:array<string,mixed>} */
    public function test(): array{return $this->manager->test();}
}
