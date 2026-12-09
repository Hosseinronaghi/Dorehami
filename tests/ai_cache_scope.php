<?php
declare(strict_types=1);
if(PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__).'/classes/AICache.php';
$c=new AICache();
$a=$c->key('sys','prompt','groq','model-a','judge','v1');
$b=$c->key('sys','prompt','openrouter','model-a','judge','v1');
$d=$c->key('sys','prompt','groq','model-b','judge','v1');
$e=$c->key('sys','prompt','groq','model-a','chat','v1');
$f=$c->key('sys','prompt','groq','model-a','judge','v2');
if(count(array_unique([$a,$b,$d,$e,$f]))!==5)throw new RuntimeException('Cache keys must isolate provider, model, task and schema');
echo "PASS — provider/model/task/schema cache isolation\n";
