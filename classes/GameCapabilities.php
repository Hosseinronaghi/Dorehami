<?php
declare(strict_types=1);
final class GameCapabilities
{
    private const MAP = [
      'name_family'=>['supports_teams'=>false,'requires_teams'=>false,'team_size'=>null],
      'spy'=>['supports_teams'=>false,'requires_teams'=>false,'team_size'=>null],
      'pantomime'=>['supports_teams'=>true,'requires_teams'=>false,'team_size'=>null],
      'truth_dare'=>['supports_teams'=>false,'requires_teams'=>false,'team_size'=>null],
      'mafia'=>['supports_teams'=>false,'requires_teams'=>false,'team_size'=>null],
      'twenty_questions'=>['supports_teams'=>false,'requires_teams'=>false,'team_size'=>null],
      'lip_reading'=>['supports_teams'=>false,'requires_teams'=>false,'team_size'=>null],
      'complete_sentence'=>['supports_teams'=>false,'requires_teams'=>false,'team_size'=>null],
      'guess_image'=>['supports_teams'=>false,'requires_teams'=>false,'team_size'=>null],
      'guess_song'=>['supports_teams'=>false,'requires_teams'=>false,'team_size'=>null],
      'guess_movie'=>['supports_teams'=>false,'requires_teams'=>false,'team_size'=>null],
      'quiz'=>['supports_teams'=>false,'requires_teams'=>false,'team_size'=>null],
      'dowr'=>['supports_teams'=>true,'requires_teams'=>false,'team_size'=>2],
    ];
    public static function for(string $slug): array { return self::MAP[$slug] ?? ['supports_teams'=>false,'requires_teams'=>false,'team_size'=>null]; }
    public static function supportsTeams(string $slug): bool { return (bool)(self::for($slug)['supports_teams'] ?? false); }
    public static function requiresTeams(string $slug): bool { return (bool)(self::for($slug)['requires_teams'] ?? false); }
    public static function teamSize(string $slug): ?int { $v=self::for($slug)['team_size'] ?? null; return $v===null?null:(int)$v; }
}
