<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', DB_HOST, DB_PORT, DB_NAME, DB_CHARSET);
    $profile=defined('APP_QUERY_PROFILE')&&APP_QUERY_PROFILE;
    if($profile)require_once __DIR__.'/../classes/ProfiledPDO.php';
    $class=$profile?ProfiledPDO::class:PDO::class;
    $pdo = new $class($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
    ]);
    if($profile)$pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS,[ProfiledPDOStatement::class,[$pdo]]);
    $pdo->exec("SET time_zone = '+03:30'");
    return $pdo;
}
