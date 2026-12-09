<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../includes/bootstrap.php';
if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
echo json_encode(AIJudgingQueue::process(3),JSON_UNESCAPED_UNICODE).PHP_EOL;
