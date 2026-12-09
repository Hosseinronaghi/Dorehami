<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(getenv('OPG_RESTORE_CONFIRM')!=='EMPTY_DATABASE')throw new RuntimeException('Set OPG_RESTORE_CONFIRM=EMPTY_DATABASE and use a NEW empty database.');
$file=$argv[1]??'';
if(!is_file($file)||!is_readable($file))throw new RuntimeException('Readable snapshot file required.');
$handle=fopen($file,'rb');$head=fread($handle,100);fseek($handle,max(0,filesize($file)-40));$tail=stream_get_contents($handle);fclose($handle);
if(!str_starts_with($head,'-- OPG database snapshot;')||!str_ends_with($tail,"-- SNAPSHOT COMPLETE\n"))throw new RuntimeException('Snapshot is incomplete or is not an OPG snapshot.');
$dsn=(string)getenv('OPG_RESTORE_DSN');
if(!str_starts_with($dsn,'mysql:')||!str_contains($dsn,'dbname='))throw new RuntimeException('OPG_RESTORE_DSN must explicitly name a MySQL database.');
$pdo=new PDO($dsn,(string)getenv('OPG_RESTORE_USER'),(string)getenv('OPG_RESTORE_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
if($pdo->query('SHOW TABLES')->fetch())throw new RuntimeException('Restore refused: destination database must be EMPTY.');
require dirname(__DIR__).'/classes/SqlScript.php';
SqlScript::run($pdo,$file);
echo "Snapshot restored to the empty destination. Verify it before switching config/local.php.\n";
