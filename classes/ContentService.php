<?php
declare(strict_types=1);

final class ContentService
{
    private function choose(array $where,array $args): ?array
    {
        $filter=implode(' AND ',$where);
        $count=db()->prepare('SELECT COUNT(*) FROM game_contents WHERE '.$filter);$count->execute($args);
        $total=(int)$count->fetchColumn();if($total<1)return null;
        $offset=random_int(0,$total-1);
        $stmt=db()->prepare('SELECT * FROM game_contents WHERE '.$filter.' ORDER BY id LIMIT 1 OFFSET '.$offset);$stmt->execute($args);$row=$stmt->fetch();
        if(!$row&&$offset>0){$stmt=db()->prepare('SELECT * FROM game_contents WHERE '.$filter.' ORDER BY id LIMIT 1');$stmt->execute($args);$row=$stmt->fetch();}
        if($row)$row['data']=json_decode_array((string)$row['content_json']);
        return $row?:null;
    }

    public function random(string $game, string $type = '', string $level = '', array $excludeIds = []): ?array
    {
        $where = ['game_slug=?','is_active=1'];
        $args = [$game];
        if ($type !== '') { $where[]='content_type=?'; $args[]=$type; }
        if ($level !== '' && $level !== 'all' && $level !== 'mixed') { $where[]='(level=? OR level IS NULL OR level="")'; $args[]=$level; }
        if ($excludeIds) {
            $where[] = 'id NOT IN (' . implode(',', array_fill(0,count($excludeIds),'?')) . ')';
            array_push($args,...$excludeIds);
        }
        return $this->choose($where,$args);
    }

    public function randomSafe(string $game,string $type='',string $level='',array $excludeIds=[],bool $allowAdult=false): ?array
    {
        $where=['game_slug=?','is_active=1'];$args=[$game];if($type!==''){$where[]='content_type=?';$args[]=$type;}if($level!==''&&$level!=='all'&&$level!=='mixed'){$where[]='(level=? OR level IS NULL OR level="")';$args[]=$level;}if(!$allowAdult)$where[]='is_adult=0';if($excludeIds){$where[]='id NOT IN ('.implode(',',array_fill(0,count($excludeIds),'?')).')';array_push($args,...$excludeIds);}
        return $this->choose($where,$args);
    }

    public function list(string $game, string $type = ''): array
    {
        $sql = 'SELECT * FROM game_contents WHERE game_slug=?';
        $args = [$game];
        if ($type) { $sql .= ' AND content_type=?'; $args[]=$type; }
        $sql .= ' ORDER BY id DESC';
        $stmt = db()->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll();
    }

    public function randomSafeByCategory(string $game,string $type,string $level,string $category,array $excludeIds=[]): ?array
    {
        $where=['game_slug=?','content_type=?','is_active=1','is_adult=0'];
        $args=[$game,$type];
        if($level!==''&&$level!=='all'&&$level!=='mixed'){$where[]='(level=? OR level IS NULL OR level="")';$args[]=$level;}
        if($category!==''&&$category!=='all'){$where[]='JSON_UNQUOTE(JSON_EXTRACT(content_json,"$.category"))=?';$args[]=$category;}
        $excludeIds=array_values(array_unique(array_filter(array_map('intval',$excludeIds),static fn($id)=>$id>0)));
        if($excludeIds){$where[]='id NOT IN ('.implode(',',array_fill(0,count($excludeIds),'?')).')';array_push($args,...$excludeIds);}
        return $this->choose($where,$args);
    }
}
