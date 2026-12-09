<?php
declare(strict_types=1);

/** Opt-in staging metrics; never captures SQL text, parameters, or credentials. */
final class ProfiledPDO extends PDO
{
    public int $queryCount=0;
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false
    {
        $this->queryCount++;
        return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$fetchModeArgs);
    }
    public function exec(string $statement): int|false{$this->queryCount++;return parent::exec($statement);}
}
final class ProfiledPDOStatement extends PDOStatement
{
    protected function __construct(private ProfiledPDO $owner){}
    public function execute(?array $params=null): bool{$this->owner->queryCount++;return parent::execute($params);}
}
