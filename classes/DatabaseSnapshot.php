<?php
declare(strict_types=1);

/** Consistent InnoDB data snapshot, intended for manual recovery into a spare DB. */
final class DatabaseSnapshot
{
    public static function create(PDO $pdo,string $directory): string
    {
        if($pdo->inTransaction())throw new RuntimeException('پشتیبان‌گیری داخل تراکنش دیگری مجاز نیست.');
        if(!is_dir($directory)&&!mkdir($directory,0750,true)&&!is_dir($directory))throw new RuntimeException('پوشه پشتیبان دیتابیس ساخته نشد.');
        $file=$directory.'/database-before-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(6)).'.sql';
        $handle=fopen($file,'xb');
        if(!$handle)throw new RuntimeException('فایل پشتیبان دیتابیس ساخته نشد.');
        chmod($file,0600);
        $write=static function(string $sql) use($handle):void {
            $length=strlen($sql);$offset=0;
            while($offset<$length){$written=fwrite($handle,substr($sql,$offset));if(!$written)throw new RuntimeException('نوشتن پشتیبان دیتابیس ناموفق بود.');$offset+=$written;}
        };
        try{
            $tables=$pdo->query("SHOW FULL TABLES WHERE Table_type='BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
            $unsafe=$pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' AND ENGINE<>'InnoDB' LIMIT 1")->fetchColumn();
            if($unsafe!==false)throw new RuntimeException('برای پشتیبان سازگار، جدول '.$unsafe.' باید InnoDB باشد؛ از ابزار هاست Backup بگیرید و موتور جدول را بررسی کنید.');
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
            $write("-- OPG database snapshot; restore into an empty database.\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
            foreach($tables as $table){
                $name='`'.str_replace('`','``',(string)$table[0]).'`';
                $definition=$pdo->query('SHOW CREATE TABLE '.$name)->fetch(PDO::FETCH_NUM);
                $write($definition[1].";\n");
                $columnsInfo=$pdo->query('SHOW FULL COLUMNS FROM '.$name)->fetchAll(PDO::FETCH_ASSOC);
                $writable=array_values(array_filter($columnsInfo,static fn($column)=>!str_contains((string)$column['Extra'],'GENERATED')));
                $names=array_map(static fn($column)=>'`'.str_replace('`','``',(string)$column['Field']).'`',$writable);
                $primary=array_filter($columnsInfo,static fn($column)=>$column['Key']==='PRI');
                $order=$primary?' ORDER BY '.implode(',',array_map(static fn($column)=>'`'.str_replace('`','``',(string)$column['Field']).'`',$primary)):'';
                // Bounded pages within the same consistent snapshot.
                $offset=0;
                do{
                    $rows=$pdo->query('SELECT '.implode(',',$names).' FROM '.$name.$order.' LIMIT 100 OFFSET '.$offset)->fetchAll(PDO::FETCH_ASSOC);
                    foreach($rows as $row){
                        $columns=array_map(static fn($key)=>'`'.str_replace('`','``',(string)$key).'`',array_keys($row));
                        $values=array_map(static fn($value)=>$value===null?'NULL':$pdo->quote((string)$value),array_values($row));
                        $write('INSERT INTO '.$name.'('.implode(',',$columns).') VALUES('.implode(',',$values).");\n");
                    }
                    $offset+=count($rows);
                }while(count($rows)===100);
            }
            $write("SET FOREIGN_KEY_CHECKS=1;\n-- SNAPSHOT COMPLETE\n");
            if(!fflush($handle))throw new RuntimeException('ذخیره پشتیبان کامل نشد.');
            $pdo->commit();fclose($handle);
            return basename($file);
        }catch(Throwable $error){
            if($pdo->inTransaction())$pdo->rollBack();fclose($handle);@unlink($file);throw $error;
        }
    }
}
