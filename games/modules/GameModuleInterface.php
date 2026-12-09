<?php
declare(strict_types=1);

interface GameModuleInterface
{
    public function start(array $room, array $players, array $settings, ContentService $content): array;
    public function view(array $state, array $room, array $players, array $viewer): array;
    public function action(string $action, array $payload, array $state, array $room, array $players, array $actor, ContentService $content): array;
}
