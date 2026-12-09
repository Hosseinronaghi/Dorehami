<?php
declare(strict_types=1);

/** SQL script reader for bundled MySQL statements (no DELIMITER procedures). */
final class SqlScript
{
    public static function statements(string $sql): array
    {
        $sql = preg_replace('/^\xEF\xBB\xBF/', '', $sql) ?? $sql;
        $out=[]; $buffer=''; $quote=null; $line=false; $block=false; $length=strlen($sql);
        for($i=0;$i<$length;$i++){
            $ch=$sql[$i]; $next=$sql[$i+1]??'';
            if($line){if($ch==="\n"){$line=false;$buffer.="\n";}continue;}
            if($block){if($ch==='*'&&$next==='/'){$block=false;$buffer.=' ';$i++;}continue;}
            if($quote!==null){
                $buffer.=$ch;
                if($ch==='\\'&&$quote!=='`'&&$i+1<$length){$buffer.=$sql[++$i];continue;}
                if($ch===$quote){if($next===$quote){$buffer.=$sql[++$i];}else{$quote=null;}}
                continue;
            }
            if($ch==="'"||$ch==='"'||$ch==='`'){$quote=$ch;$buffer.=$ch;continue;}
            if($ch==='#'||($ch==='-'&&$next==='-'&&ctype_space($sql[$i+2]??' '))){$line=true;continue;}
            if($ch==='/'&&$next==='*'){$block=true;$i++;continue;}
            if($ch===';'){if(trim($buffer)!=='')$out[]=trim($buffer);$buffer='';continue;}
            $buffer.=$ch;
        }
        if($quote!==null||$block)throw new RuntimeException('فایل SQL دارای رشته یا توضیح بسته‌نشده است.');
        if(trim($buffer)!=='')$out[]=trim($buffer);
        return $out;
    }

    public static function run(PDO $pdo,string $file): int
    {
        $sql=file_get_contents($file);
        if($sql===false||trim($sql)==='')throw new RuntimeException('فایل SQL خواندنی نیست: '.basename($file));
        $statements=self::statements($sql);
        foreach($statements as $index=>$statement){
            try{
                $pdo->exec($statement);
                foreach($pdo->query('SHOW WARNINGS')->fetchAll(PDO::FETCH_ASSOC) as $warning){
                    if(($warning['Level']??'')==='Warning'&&(int)($warning['Code']??0)!==1062)throw new RuntimeException('هشدار دیتابیس در ورود SQL: '.(int)$warning['Code']);
                }
            }
            catch(Throwable $error){if(function_exists('app_log'))app_log($error,'sql_script '.basename($file).' statement='.($index+1));throw new RuntimeException('اجرای '.basename($file).' در دستور '.($index+1).' ناموفق بود.',0,$error);}
        }
        return count($statements);
    }
}
