<?php
declare(strict_types=1);
final class AITaskSchemas
{
    public const VERSION='3.0.0';
    public static function schema(string $task): array
    {
        return match($task) {
          'name_family_validate'=>['type'=>'object','required'=>['valid','confidence','reason'],'properties'=>['valid'=>['type'=>'boolean'],'confidence'=>['type'=>'number'],'reason'=>['type'=>'string'],'normalized'=>['type'=>'string']]],
          'chat_moderation'=>['type'=>'object','required'=>['allowed','confidence'],'properties'=>['allowed'=>['type'=>'boolean'],'confidence'=>['type'=>'number'],'category'=>['type'=>'string'],'reason'=>['type'=>'string']]],
          'content_generate'=>['type'=>'object','required'=>['items'],'properties'=>['items'=>['type'=>'array','items'=>['type'=>'string']]]],
          default=>['type'=>'object'],
        };
    }
}
