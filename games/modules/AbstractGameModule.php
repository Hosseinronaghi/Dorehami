<?php
declare(strict_types=1);

abstract class AbstractGameModule implements GameModuleInterface
{
    protected function playerIds(array $players): array
    {
        return array_values(array_map('intval', array_column(array_filter($players, static fn($p) => in_array($p['room_role'], ['host','assistant','player'], true) && (!array_key_exists('is_connected',$p) || (int)$p['is_connected']===1)), 'user_id')));
    }

    protected function isHost(array $room, array $actor): bool
    {
        return (int)$room['host_user_id'] === (int)$actor['id'] || (($actor['room_role'] ?? '') === 'judge');
    }

    protected function requireHost(array $room, array $actor): void
    {
        if (!$this->isHost($room,$actor)) throw new RuntimeException('این عملیات فقط برای میزبان یا داور مجاز است.');
    }

    protected function requirePlayer(array $players, int $userId): array
    {
        foreach ($players as $p) {
            if ((int)$p['user_id'] === $userId && in_array($p['room_role'], ['host','assistant','player'], true)) return $p;
        }
        throw new RuntimeException('فقط بازیکنان می‌توانند این کار را انجام دهند.');
    }

    protected function nextPlayer(array $ids, int $current): int
    {
        if (!$ids) return 0;
        $index = array_search($current,$ids,true);
        if ($index === false) return $ids[0];
        return $ids[($index + 1) % count($ids)];
    }

    protected function shuffled(array $values): array
    {
        $copy = array_values($values);
        shuffle($copy);
        return $copy;
    }

    protected function addScore(array &$state, int $userId, int $points): void
    {
        $state['scores'][(string)$userId] = (int)($state['scores'][(string)$userId] ?? 0) + $points;
    }

    protected function playerName(array $players, int $userId): string
    {
        foreach ($players as $p) if ((int)$p['user_id'] === $userId) return $p['display_name'];
        return 'بازیکن';
    }

    protected function finishIfRounds(array &$state): bool
    {
        if ((int)($state['round_no'] ?? 1) >= (int)($state['max_rounds'] ?? 1)) {
            $state['phase'] = 'finished';
            $state['finished_at'] = time();
            return true;
        }
        return false;
    }
}
