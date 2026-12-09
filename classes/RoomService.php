<?php
declare(strict_types=1);

final class RoomService
{
    private static array $roomCache=[];

    public static function invalidate(int $id): void {unset(self::$roomCache[$id]);}
    public function create(int $userId, string $gameSlug, array $data): int
    {
        $meta = game_meta($gameSlug);
        if (!$meta) throw new RuntimeException('بازی انتخاب‌شده معتبر نیست.');
        $stmt = db()->prepare('SELECT is_active FROM games WHERE slug=? LIMIT 1');
        $stmt->execute([$gameSlug]);
        if ((int)$stmt->fetchColumn() !== 1) throw new RuntimeException('این بازی موقتاً غیرفعال است.');

        $name = clean_text((string)($data['room_name'] ?? ''), 90);
        if (mb_strlen($name) < 2) throw new RuntimeException('نام بازی را وارد کنید.');
        $max = max((int)$meta['min'], min((int)$meta['max'], (int)($data['max_players'] ?? $meta['max'])));
        $password = trim((string)($data['password'] ?? ''));
        $allowedRoomIcons = room_icon_catalog_for_game($gameSlug);
        $roomIcon = array_key_exists((string)($data['room_icon'] ?? ''), $allowedRoomIcons) ? (string)$data['room_icon'] : 'game_'.$gameSlug;
        $postedSettings = is_array($data['settings'] ?? null) ? $data['settings'] : [];
        $settings = normalize_game_room_settings($gameSlug,$postedSettings,$max);
        if(($settings['mode']??'individual')==='team'&&in_array($gameSlug,['dowr','pantomime'],true)){
            $max=max(4,$max);
            if($gameSlug==='dowr')$max=min($max,12);
        }
        $cap=GameCapabilities::for($gameSlug);
        $colors=['blue','red','green','yellow','violet','orange'];
        $postedTeams=is_array($data['team_names']??null)?$data['team_names']:[];
        $teams=[];
        if(!empty($cap['supports_teams'])){
            foreach(array_slice($postedTeams,0,6) as $i=>$teamName){
                $teamName=clean_text((string)$teamName,40);
                if($teamName!=='')$teams[]=['id'=>'team_'.($i+1),'name'=>$teamName,'color'=>$colors[$i]??'violet'];
            }
            if(count($teams)<2)$teams=[
                ['id'=>'team_1','name'=>'تیم آبی','color'=>'blue'],
                ['id'=>'team_2','name'=>'تیم قرمز','color'=>'red'],
            ];
        }
        $settings['_teams']=$teams;

        $token = random_token(18);
        $pdo=db();$pdo->beginTransaction();$left=[];
        try{
            $userLock=$pdo->prepare('SELECT id FROM users WHERE id=? AND status="active" FOR UPDATE');$userLock->execute([$userId]);
            if(!$userLock->fetchColumn())throw new RuntimeException('کاربر فعال پیدا نشد.');
            $roomId=0;
            for($attempt=0;$attempt<12;$attempt++){
                $code=random_numeric_code(6);
                try{
                    $stmt=$pdo->prepare('INSERT INTO rooms(room_code,invite_token,room_name,room_icon,game_slug,host_user_id,next_host_user_id,is_public,is_locked,password_hash,status,max_players,allow_spectators,spectators_can_chat,settings_json,state_version,created_at,updated_at) VALUES(?,?,?,?,?,?,NULL,?,0,?,"waiting",?,?,?,?,1,NOW(),NOW())');
                    $stmt->execute([$code,$token,$name,$roomIcon,$gameSlug,$userId,!empty($data['is_public'])?1:0,$password!==''?password_hash($password,PASSWORD_DEFAULT):null,$max,!empty($data['allow_spectators'])?1:0,!empty($data['spectators_can_chat'])?1:0,json_encode_db($settings)]);
                    $roomId=(int)$pdo->lastInsertId();break;
                }catch(PDOException $e){
                    if((int)($e->errorInfo[1]??0)!==1062||$attempt===11)throw $e;
                }
            }
            if($roomId<1)throw new RuntimeException('ساخت کد یکتای اتاق ممکن نشد. دوباره تلاش کنید.');
            $left=SingleActiveRoomGuard::leaveOthers($pdo,$userId,$roomId);
            $pdo->prepare('INSERT INTO room_members(room_id,user_id,display_name,room_role,team_id,is_ready,ip_address,user_agent,joined_at,last_seen_at) SELECT ?,id,display_name,"host",NULL,0,?,?,NOW(),NOW() FROM users WHERE id=?')->execute([$roomId,client_ip(),user_agent(),$userId]);
            $pdo->prepare('INSERT INTO room_events(room_id,message,created_at) VALUES(?,?,NOW())')->execute([$roomId,'بازی ساخته شد. میزبان نیز برای شروع باید «آماده‌ام» را فعال کند.']);
            $pdo->commit();RoomService::invalidate($roomId);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        $this->repairDepartedRooms($left,$userId);
        return $roomId;
    }

    public function find(int $id): ?array
    {
        if(!db()->inTransaction()&&array_key_exists($id,self::$roomCache))return self::$roomCache[$id];
        $stmt = db()->prepare('SELECT r.*,g.title game_title,g.icon game_icon,g.color game_color FROM rooms r JOIN games g ON g.slug=r.game_slug WHERE r.id=? AND r.deleted_at IS NULL LIMIT 1');
        $stmt->execute([$id]);
        $row=$stmt->fetch()?:null;
        if(!db()->inTransaction())self::$roomCache[$id]=$row;
        return $row;
    }

    public function byCodeOrInvite(string $value): ?array
    {
        $stmt = db()->prepare('SELECT r.*,g.title game_title,g.icon game_icon,g.color game_color FROM rooms r JOIN games g ON g.slug=r.game_slug WHERE (r.room_code=? OR r.invite_token=?) AND r.deleted_at IS NULL LIMIT 1');
        $stmt->execute([$value,$value]);
        return $stmt->fetch() ?: null;
    }

    public function currentRoom(int $userId): ?array
    {
        $stmt = db()->prepare('SELECT r.*,g.title game_title FROM room_members rm JOIN rooms r ON r.id=rm.room_id JOIN games g ON g.slug=r.game_slug WHERE rm.user_id=? AND rm.left_at IS NULL AND r.deleted_at IS NULL AND r.status IN("waiting","playing","paused") ORDER BY rm.id DESC LIMIT 1');
        $stmt->execute([$userId]);
        return $stmt->fetch() ?: null;
    }

    public function publicRooms(int $limit = 20, ?string $game = null): array
    {
        $sql = 'SELECT r.id,r.room_name,r.room_icon,r.game_slug,r.status,r.max_players,r.allow_spectators,r.is_locked,r.updated_at,
                       IF(r.password_hash IS NULL,0,1) needs_password,
                       g.title game_title,g.icon game_icon,g.color game_color,
                       COALESCE(SUM(CASE WHEN rm.room_role IN("host","assistant","player") THEN 1 ELSE 0 END),0) member_count,
                       COALESCE(SUM(CASE WHEN rm.room_role="spectator" THEN 1 ELSE 0 END),0) spectator_count
                FROM rooms r JOIN games g ON g.slug=r.game_slug
                LEFT JOIN room_members rm ON rm.room_id=r.id AND rm.left_at IS NULL AND rm.history_deleted_at IS NULL
                WHERE r.is_public=1 AND r.deleted_at IS NULL AND r.status IN("waiting","playing","paused")';
        $args = [];
        if ($game) { $sql .= ' AND r.game_slug=?'; $args[] = $game; }
        $sql .= ' GROUP BY r.id ORDER BY r.status="waiting" DESC,r.updated_at DESC LIMIT ' . (int)$limit;
        $stmt = db()->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll();
    }

    public function join(int $roomId, int $userId, string $password = '', bool $spectator = false, bool $viaInvite = false): void
    {
        $pdo=db();$pdo->beginTransaction();$left=[];
        try{
            $userStmt=$pdo->prepare('SELECT id,display_name FROM users WHERE id=? AND status="active" LIMIT 1 FOR UPDATE');$userStmt->execute([$userId]);
            $user=$userStmt->fetch()?:throw new RuntimeException('کاربر فعال پیدا نشد.');
            $stmt=$pdo->prepare('SELECT * FROM rooms WHERE id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE');$stmt->execute([$roomId]);
            $room=$stmt->fetch()?:throw new RuntimeException('بازی پیدا نشد.');
            $ban=$pdo->prepare('SELECT 1 FROM room_bans WHERE room_id=? AND user_id=?');$ban->execute([$roomId,$userId]);
            if($ban->fetchColumn())throw new RuntimeException('ورود دوباره به این اتاق پس از اخراج مجاز نیست.');
            if(in_array($room['status'],['closed','ended'],true))throw new RuntimeException('این بازی پایان یافته است.');
            $stmt=$pdo->prepare('SELECT * FROM room_members WHERE room_id=? AND user_id=? LIMIT 1 FOR UPDATE');$stmt->execute([$roomId,$userId]);$existing=$stmt->fetch();
            if((int)$room['is_locked']===1&&!$viaInvite&&!($existing&&!$existing['left_at']))throw new RuntimeException('ورود با کد به این بازی قفل شده است؛ از میزبان لینک دعوت بگیرید.');
            if($room['password_hash']&&!($existing&&!$existing['left_at'])&&!password_verify($password,$room['password_hash']))throw new RuntimeException('رمز بازی نادرست است.');
            $role=$spectator?'spectator':'player';$team=null;$reconnect=false;
            if(in_array($room['status'],['playing','paused'],true)){
                $gs=$pdo->prepare('SELECT gsp.snapshot_role,gsp.snapshot_team_id FROM game_sessions gs JOIN game_session_players gsp ON gsp.session_id=gs.id WHERE gs.room_id=? AND gsp.user_id=? ORDER BY gs.id DESC LIMIT 1');$gs->execute([$roomId,$userId]);$snap=$gs->fetch();
                if($snap){$role=(string)($snap['snapshot_role']?:'player');$team=$snap['snapshot_team_id']?:null;$reconnect=true;}
                else{$role='spectator';$spectator=true;}
            }
            // Host authority belongs to the room, never to a historical snapshot.
            if((int)$room['host_user_id']===$userId)$role='host';
            elseif($role==='host')$role='player';
            if($spectator&&!(int)$room['allow_spectators']&&!$reconnect)throw new RuntimeException('تماشاگر در این اتاق غیرفعال است.');
            if($role!=='spectator'&&!$reconnect&&!($existing&&!$existing['left_at'])){
                $capacity=$pdo->prepare('SELECT id FROM room_members WHERE room_id=? AND left_at IS NULL AND history_deleted_at IS NULL AND room_role IN("host","assistant","player") FOR UPDATE');$capacity->execute([$roomId]);
                if(count($capacity->fetchAll())>=(int)$room['max_players'])throw new RuntimeException('ظرفیت بازیکنان تکمیل است.');
            }
            $left=SingleActiveRoomGuard::leaveOthers($pdo,$userId,$roomId);
            if(!($existing&&!$existing['left_at'])){
                if($existing)$pdo->prepare('UPDATE room_members SET display_name=?,room_role=?,team_id=?,is_ready=IF(?=1,is_ready,0),left_at=NULL,history_deleted_at=NULL,history_deleted_by=NULL,ip_address=?,user_agent=?,joined_at=IF(?=1,joined_at,NOW()),last_seen_at=NOW() WHERE id=?')->execute([$user['display_name'],$role,$team,$reconnect?1:0,client_ip(),user_agent(),$reconnect?1:0,$existing['id']]);
                else $pdo->prepare('INSERT INTO room_members(room_id,user_id,display_name,room_role,team_id,is_ready,ip_address,user_agent,joined_at,last_seen_at) VALUES(?,?,?,?,?,0,?,?,NOW(),NOW())')->execute([$roomId,$userId,$user['display_name'],$role,$team,client_ip(),user_agent()]);
                $message=$user['display_name'].($reconnect?' دوباره به بازی متصل شد.':($role==='spectator'?' به عنوان تماشاگر وارد بازی شد.':' وارد بازی شد.'));
                $pdo->prepare('INSERT INTO room_events(room_id,message,created_at) VALUES(?,?,NOW())')->execute([$roomId,$message]);
            }
            $pdo->prepare('UPDATE rooms SET state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([$roomId]);
            $pdo->commit();RoomService::invalidate($roomId);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        $this->repairDepartedRooms($left,$userId);
    }

    public function members(int $roomId, bool $activeOnly = true): array
    {
        $sql = 'SELECT rm.id,rm.room_id,rm.user_id,rm.display_name,rm.room_role,rm.team_id,rm.is_ready,rm.joined_at,rm.last_seen_at,rm.left_at,IF(rm.left_at IS NULL AND rm.last_seen_at>DATE_SUB(NOW(),INTERVAL 75 SECOND),1,0) is_connected,u.avatar_path,u.username,u.status user_status FROM room_members rm JOIN users u ON u.id=rm.user_id WHERE rm.room_id=? AND rm.history_deleted_at IS NULL';
        if ($activeOnly) $sql .= ' AND rm.left_at IS NULL';
        $sql .= ' ORDER BY FIELD(rm.room_role,"host","judge","assistant","player","spectator"),rm.joined_at';
        $stmt = db()->prepare($sql);
        $stmt->execute([$roomId]);
        return $stmt->fetchAll();
    }

    public function member(int $roomId, int $userId): ?array
    {
        $stmt = db()->prepare('SELECT id,room_id,user_id,display_name,room_role,team_id,is_ready,joined_at,last_seen_at,left_at FROM room_members WHERE room_id=? AND user_id=? AND left_at IS NULL AND history_deleted_at IS NULL LIMIT 1');
        $stmt->execute([$roomId,$userId]);
        return $stmt->fetch() ?: null;
    }

    public function requireMember(int $roomId, int $userId): array
    {
        return $this->member($roomId,$userId) ?? throw new RuntimeException('شما عضو این بازی نیستید.');
    }

    public function isHost(array $room, int $userId): bool
    {
        return (int)$room['host_user_id'] === $userId;
    }

    public function isController(int $roomId, int $userId): bool
    {
        $room = $this->find($roomId);
        if (!$room) return false;
        if ($this->isHost($room,$userId)) return true;
        $member = $this->member($roomId,$userId);
        return ($member['room_role'] ?? '') === 'judge';
    }

    public function participantMembers(int $roomId): array
    {
        return array_values(array_filter($this->members($roomId), static fn($m) => in_array($m['room_role'],['host','assistant','player'],true)));
    }

    public function startReadiness(int $roomId): array
    {
        $participants = $this->participantMembers($roomId);
        $unready = array_values(array_filter($participants, static fn($m) => (int)$m['is_ready'] !== 1));
        return ['participants'=>$participants,'unready'=>$unready,'all_ready'=>count($participants)>0 && !$unready && !array_filter($participants,static fn($p)=>(int)($p['is_connected']??1)===0)];
    }

    public function closeRoom(int $roomId, int $hostId): void
    {
        $pdo=db();
        $pdo->beginTransaction();
        try {
            $st=$pdo->prepare('SELECT * FROM rooms WHERE id=? FOR UPDATE');
            $st->execute([$roomId]);
            $room=$st->fetch() ?: throw new RuntimeException('بازی پیدا نشد.');
            if (!$this->isHost($room,$hostId)) throw new RuntimeException('فقط میزبان می‌تواند اتاق را به‌طور کامل ببندد.');
            if (in_array($room['status'],['closed','ended'],true)) {
                $pdo->commit();RoomService::invalidate($roomId);
                return;
            }
            $pdo->prepare('UPDATE game_sessions SET status="cancelled",ended_at=NOW(),updated_at=NOW() WHERE room_id=? AND status IN("active","paused")')->execute([$roomId]);
            $pdo->prepare('UPDATE room_members SET is_ready=0 WHERE room_id=? AND left_at IS NULL')->execute([$roomId]);
            $pdo->prepare('UPDATE rooms SET status="closed",is_locked=1,ended_at=NOW(),updated_at=NOW(),state_version=state_version+1 WHERE id=?')->execute([$roomId]);
            $pdo->prepare('INSERT INTO room_events(room_id,message,created_at) VALUES(?,"اتاق توسط میزبان بسته شد.",NOW())')->execute([$roomId]);
            $pdo->commit();RoomService::invalidate($roomId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public function leave(int $roomId, int $userId, bool $onlyIfStale=false): void
    {
        $pdo=db();$pdo->beginTransaction();
        try{
            $userLock=$pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');$userLock->execute([$userId]);
            if(!$userLock->fetchColumn())throw new RuntimeException('کاربر پیدا نشد.');
            $st=$pdo->prepare('SELECT * FROM rooms WHERE id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId]);$room=$st->fetch()?:throw new RuntimeException('بازی پیدا نشد.');
            $st=$pdo->prepare('SELECT * FROM room_members WHERE room_id=? AND user_id=? AND left_at IS NULL AND history_deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId,$userId]);$member=$st->fetch()?:throw new RuntimeException('شما عضو این بازی نیستید.');
            if($onlyIfStale){$fresh=$pdo->prepare('SELECT 1 FROM room_members WHERE id=? AND last_seen_at>=DATE_SUB(NOW(),INTERVAL 5 MINUTE)');$fresh->execute([$member['id']]);if($fresh->fetchColumn()){$pdo->commit();return;}}
            $pdo->prepare('UPDATE room_members SET left_at=NOW(),is_ready=0 WHERE id=?')->execute([$member['id']]);
            if($this->isHost($room,$userId))$this->transferHostLocked($pdo,$roomId,$room,$userId);
            else $pdo->prepare('UPDATE rooms SET state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([$roomId]);
            $pdo->prepare('INSERT INTO room_events(room_id,message,created_at) VALUES(?,?,NOW())')->execute([$roomId,clean_text($member['display_name'].' از بازی خارج شد.',240)]);
            $pdo->commit();RoomService::invalidate($roomId);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        if(in_array($room['status'],['playing','paused'],true))(new GameEngine())->participantDisconnected($roomId,$userId);
    }

    public function leaveIfStale(int $roomId,int $userId): void{$this->leave($roomId,$userId,true);}

    private function transferHostLocked(PDO $pdo,int $roomId,array $room,int $departingUserId): void
    {
        $candidate = 0;
        if ((int)$room['next_host_user_id']) {
            $st=$pdo->prepare('SELECT user_id,room_role FROM room_members WHERE room_id=? AND user_id=? AND left_at IS NULL AND history_deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId,(int)$room['next_host_user_id']]);$m=$st->fetch();
            if($m&&in_array($m['room_role'],['assistant','player'],true))$candidate=(int)$m['user_id'];
        }
        if (!$candidate) {
            $stmt=$pdo->prepare('SELECT user_id FROM room_members WHERE room_id=? AND user_id<>? AND left_at IS NULL AND history_deleted_at IS NULL AND room_role IN("assistant","player") ORDER BY FIELD(room_role,"assistant","player"),joined_at,id LIMIT 1 FOR UPDATE');
            $stmt->execute([$roomId,$departingUserId]);
            $candidate = (int)$stmt->fetchColumn();
        }
        if ($candidate) {
            $pdo->prepare('UPDATE rooms SET host_user_id=?,next_host_user_id=NULL,updated_at=NOW(),state_version=state_version+1 WHERE id=?')->execute([$candidate,$roomId]);
            $pdo->prepare('UPDATE room_members SET room_role="player" WHERE room_id=? AND room_role="host"')->execute([$roomId]);
            $pdo->prepare('UPDATE room_members SET room_role="host",is_ready=0 WHERE room_id=? AND user_id=? AND left_at IS NULL')->execute([$roomId,$candidate]);
            $st=$pdo->prepare('SELECT display_name FROM users WHERE id=?');$st->execute([$candidate]);$name=(string)($st->fetchColumn()?:'بازیکن بعدی');
            $pdo->prepare('INSERT INTO room_events(room_id,message,created_at) VALUES(?,?,NOW())')->execute([$roomId,'مدیریت بازی به '.$name.' منتقل شد.']);
        } else {
            $pdo->prepare('UPDATE game_sessions SET status="cancelled",ended_at=NOW(),updated_at=NOW() WHERE room_id=? AND status IN("active","paused")')->execute([$roomId]);
            $pdo->prepare('UPDATE rooms SET status="closed",is_locked=1,ended_at=NOW(),updated_at=NOW(),state_version=state_version+1 WHERE id=?')->execute([$roomId]);
        }
    }

    public function updateMemberRole(int $roomId, int $hostId, int $targetId, string $role): void
    {
        if (!in_array($role,['judge','assistant','player','spectator'],true)) throw new RuntimeException('نقش نامعتبر است.');
        $pdo=db();$pdo->beginTransaction();
        try{
            $st=$pdo->prepare('SELECT * FROM rooms WHERE id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId]);$room=$st->fetch()?:throw new RuntimeException('بازی پیدا نشد.');
            if(!$this->isHost($room,$hostId))throw new RuntimeException('فقط میزبان دسترسی دارد.');
            if($room['status']!=='waiting')throw new RuntimeException('تغییر نقش پس از شروع بازی مجاز نیست.');
            if($targetId===(int)$room['host_user_id'])throw new RuntimeException('نقش میزبان از این بخش تغییر نمی‌کند.');
            $st=$pdo->prepare('SELECT * FROM room_members WHERE room_id=? AND user_id=? AND left_at IS NULL AND history_deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId,$targetId]);$target=$st->fetch()?:throw new RuntimeException('عضو اتاق پیدا نشد.');
            if(in_array($role,['assistant','player'],true)&&!in_array($target['room_role'],['host','assistant','player'],true))$this->assertCapacityLocked($pdo,$roomId,(int)$room['max_players']);
            $pdo->prepare('UPDATE room_members SET room_role=?,team_id=IF(? IN ("judge","spectator"),NULL,team_id),is_ready=0 WHERE id=?')->execute([$role,$role,$target['id']]);
            $pdo->prepare('UPDATE rooms SET state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([$roomId]);
            $pdo->prepare('INSERT INTO room_events(room_id,message,created_at) VALUES(?,?,NOW())')->execute([$roomId,$target['display_name'].' به نقش «'.role_title($role).'» تغییر یافت.']);
            $pdo->commit();RoomService::invalidate($roomId);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function kick(int $roomId, int $hostId, int $targetId): void
    {
        if($targetId<1||$targetId===$hostId)throw new RuntimeException('امکان اخراج این کاربر وجود ندارد.');
        $pdo=db();$pdo->beginTransaction();
        try{
            $userLock=$pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');$userLock->execute([$targetId]);
            if(!$userLock->fetchColumn())throw new RuntimeException('کاربر پیدا نشد.');
            $st=$pdo->prepare('SELECT * FROM rooms WHERE id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId]);$room=$st->fetch()?:throw new RuntimeException('بازی پیدا نشد.');
            if(!$this->isHost($room,$hostId))throw new RuntimeException('فقط میزبان می‌تواند بازیکن را خارج کند.');
            if(in_array($room['status'],['closed','ended'],true))throw new RuntimeException('این بازی پایان یافته است.');
            $st=$pdo->prepare('SELECT id,display_name FROM room_members WHERE room_id=? AND user_id=? AND left_at IS NULL AND history_deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId,$targetId]);$target=$st->fetch()?:throw new RuntimeException('عضو فعال پیدا نشد.');
            $pdo->prepare('UPDATE room_members SET left_at=NOW(),is_ready=0 WHERE id=?')->execute([$target['id']]);
            $pdo->prepare('INSERT INTO room_bans(room_id,user_id,banned_by,created_at) VALUES(?,?,?,NOW()) ON DUPLICATE KEY UPDATE banned_by=VALUES(banned_by)')->execute([$roomId,$targetId,$hostId]);
            $pdo->prepare('UPDATE room_role_requests SET status="rejected",updated_at=NOW() WHERE room_id=? AND user_id=? AND status="pending"')->execute([$roomId,$targetId]);
            $pdo->prepare('INSERT INTO room_events(room_id,message,created_at) VALUES(?,?,NOW())')->execute([$roomId,clean_text($target['display_name'].' توسط میزبان از بازی خارج شد.',240)]);
            $pdo->prepare('UPDATE rooms SET state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([$roomId]);
            $pdo->commit();RoomService::invalidate($roomId);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        if(in_array($room['status'],['playing','paused'],true))(new GameEngine())->participantDisconnected($roomId,$targetId);
    }

    public function warnUnready(int $roomId,int $hostId,int $targetId): void
    {
        if(!throttle('ready_warning_'.$roomId,3,60,$hostId,(string)$targetId))throw new RuntimeException('برای این بازیکن کمی بعد دوباره اخطار بفرستید.');
        $pdo=db();$pdo->beginTransaction();
        try{
            $st=$pdo->prepare('SELECT * FROM rooms WHERE id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId]);$room=$st->fetch()?:throw new RuntimeException('بازی پیدا نشد.');
            if(!$this->isHost($room,$hostId)||$room['status']!=='waiting')throw new RuntimeException('اخطار آمادگی فقط پیش از شروع و توسط میزبان ممکن است.');
            $st=$pdo->prepare('SELECT * FROM room_members WHERE room_id=? AND user_id=? AND left_at IS NULL AND history_deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId,$targetId]);$target=$st->fetch()?:throw new RuntimeException('بازیکن پیدا نشد.');
            if(!in_array($target['room_role'],['host','assistant','player'],true))throw new RuntimeException('این نقش در شمار آمادگی بازیکنان نیست.');
            if((int)$target['is_ready']===1)throw new RuntimeException('این بازیکن آماده است.');
            $pdo->prepare('INSERT INTO notifications(user_id,type,title,body,link,is_read,created_at) VALUES(?,"ready_warning","اخطار آمادگی",?, ?,0,NOW())')->execute([$targetId,'میزبان بازی «'.$room['room_name'].'» منتظر آماده‌شدن شماست.','room.php?id='.$roomId]);
            $pdo->prepare('INSERT INTO room_events(room_id,message,created_at) VALUES(?,?,NOW())')->execute([$roomId,clean_text('⚠ اخطار آمادگی برای '.$target['display_name'].' ارسال شد.',240)]);
            $pdo->prepare('UPDATE rooms SET state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([$roomId]);
            $pdo->commit();RoomService::invalidate($roomId);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function event(int $roomId, string $message): void
    {
        db()->prepare('INSERT INTO room_events(room_id,message,created_at) VALUES(?,?,NOW())')->execute([$roomId,clean_text($message,240)]);
    }

    public function touch(int $roomId): void
    {
        self::invalidate($roomId);
        db()->prepare('UPDATE rooms SET state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([$roomId]);
    }

    public function teams(array $room): array
    {
        $settings=json_decode_array($room['settings_json']??'{}');
        $teams=is_array($settings['_teams']??null)?$settings['_teams']:[];
        return array_values(array_filter($teams,static fn($t)=>is_array($t)&&!empty($t['id'])&&!empty($t['name'])));
    }

    public function setTeam(int $roomId, int $userId, ?string $teamId): void
    {
        $pdo=db();$pdo->beginTransaction();
        try{
            $st=$pdo->prepare('SELECT * FROM rooms WHERE id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId]);$room=$st->fetch()?:throw new RuntimeException('بازی پیدا نشد.');
            $cap=GameCapabilities::for((string)$room['game_slug']);
            if(empty($cap['supports_teams']))throw new RuntimeException('این بازی حالت تیمی ندارد.');
            $st=$pdo->prepare('SELECT * FROM room_members WHERE room_id=? AND user_id=? AND left_at IS NULL AND history_deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId,$userId]);$member=$st->fetch()?:throw new RuntimeException('شما عضو این بازی نیستید.');
            if($room['status']!=='waiting')throw new RuntimeException('انتخاب تیم فقط پیش از شروع بازی ممکن است.');
            if(in_array($member['room_role'],['spectator','judge'],true))throw new RuntimeException('این نقش نمی‌تواند تیم انتخاب کند.');
            $allowed=array_column($this->teams($room),'id');
            $teamId=($teamId!==null&&in_array($teamId,$allowed,true))?$teamId:null;
            $roomSettings=json_decode_array((string)($room['settings_json']??'{}'));
            $limit=((string)$room['game_slug']==='dowr'&&($roomSettings['mode']??'individual')==='team')?(int)($cap['team_size']??0):0;
            if($teamId!==null&&$limit>0){
                $st=$pdo->prepare('SELECT id FROM room_members WHERE room_id=? AND team_id=? AND user_id<>? AND left_at IS NULL AND history_deleted_at IS NULL AND room_role IN("host","assistant","player") FOR UPDATE');$st->execute([$roomId,$teamId,$userId]);
                if(count($st->fetchAll())>=$limit)throw new RuntimeException('ظرفیت این تیم تکمیل است.');
            }
            $pdo->prepare('UPDATE room_members SET team_id=?,is_ready=0,last_seen_at=NOW() WHERE id=?')->execute([$teamId,$member['id']]);
            $pdo->prepare('UPDATE rooms SET state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([$roomId]);
            $pdo->commit();RoomService::invalidate($roomId);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function updateTeams(int $roomId,int $hostId,array $names): void
    {
        $colors=['blue','red','green','yellow','violet','orange'];$teams=[];
        foreach(array_slice($names,0,6) as $i=>$name){$name=clean_text((string)$name,40);if($name==='')continue;$teams[]=['id'=>'team_'.($i+1),'name'=>$name,'color'=>$colors[$i]??'violet'];}
        if(count($teams)<2)throw new RuntimeException('حداقل دو نام تیم وارد کنید.');
        $pdo=db();$pdo->beginTransaction();
        try{
            $st=$pdo->prepare('SELECT * FROM rooms WHERE id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId]);$room=$st->fetch()?:throw new RuntimeException('بازی پیدا نشد.');
            if(!$this->isHost($room,$hostId)||$room['status']!=='waiting')throw new RuntimeException('نام تیم‌ها فقط پیش از شروع توسط میزبان تغییر می‌کند.');
            if(!GameCapabilities::supportsTeams((string)$room['game_slug']))throw new RuntimeException('این بازی حالت تیمی ندارد.');
            $settings=json_decode_array($room['settings_json']);$settings['_teams']=$teams;
            $pdo->prepare('UPDATE rooms SET settings_json=?,state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([json_encode_db($settings),$roomId]);
            $allowed=array_column($teams,'id');$placeholders=implode(',',array_fill(0,count($allowed),'?'));
            $pdo->prepare('UPDATE room_members SET team_id=NULL,is_ready=0 WHERE room_id=? AND team_id IS NOT NULL AND team_id NOT IN ('.$placeholders.')')->execute(array_merge([$roomId],$allowed));
            $pdo->prepare('INSERT INTO room_events(room_id,message,created_at) VALUES(?,"نام تیم‌ها بروزرسانی شد.",NOW())')->execute([$roomId]);
            $pdo->commit();RoomService::invalidate($roomId);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function setReady(int $roomId, int $userId, bool $ready): void
    {
        $pdo=db();$pdo->beginTransaction();
        try{
            $userLock=$pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');$userLock->execute([$userId]);
            if(!$userLock->fetchColumn())throw new RuntimeException('کاربر پیدا نشد.');
            $st=$pdo->prepare('SELECT * FROM rooms WHERE id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId]);$room=$st->fetch()?:throw new RuntimeException('بازی پیدا نشد.');
            $st=$pdo->prepare('SELECT * FROM room_members WHERE room_id=? AND user_id=? AND left_at IS NULL AND history_deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId,$userId]);$member=$st->fetch()?:throw new RuntimeException('شما عضو این بازی نیستید.');
            if($room['status']!=='waiting')throw new RuntimeException('وضعیت آمادگی فقط پیش از شروع قابل تغییر است.');
            if(in_array($member['room_role'],['spectator','judge'],true))throw new RuntimeException('تماشاگر و داور در شمار آمادگی بازیکنان نیستند.');
            $pdo->prepare('UPDATE room_members SET is_ready=?,last_seen_at=NOW() WHERE id=?')->execute([$ready?1:0,$member['id']]);
            $pdo->prepare('UPDATE rooms SET state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([$roomId]);
            $pdo->commit();RoomService::invalidate($roomId);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }


    public function restartRoom(int $roomId,int $hostId): void
    {
        $pdo=db();$pdo->beginTransaction();
        try{
            $st=$pdo->prepare('SELECT * FROM rooms WHERE id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId]);$room=$st->fetch()?:throw new RuntimeException('بازی پیدا نشد.');
            if(!$this->isHost($room,$hostId)) throw new RuntimeException('فقط میزبان می‌تواند بازی دوباره را آماده کند.');
            if($room['status']!=='ended') throw new RuntimeException('بازی هنوز به پایان نرسیده است.');
            $pdo->prepare('UPDATE rooms SET status="waiting",is_locked=0,started_at=NULL,ended_at=NULL,updated_at=NOW(),state_version=state_version+1 WHERE id=?')->execute([$roomId]);
            $pdo->prepare('UPDATE room_members SET is_ready=0,last_seen_at=NOW() WHERE room_id=? AND left_at IS NULL AND room_role IN ("host","assistant","player")')->execute([$roomId]);
            $pdo->prepare('INSERT INTO room_events(room_id,message,created_at) VALUES(?,"اتاق برای بازی دوباره آماده شد.",NOW())')->execute([$roomId]);
            $pdo->commit();RoomService::invalidate($roomId);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function setLock(int $roomId, int $hostId, bool $locked): void
    {
        $pdo=db();$pdo->beginTransaction();
        try{
            $st=$pdo->prepare('SELECT * FROM rooms WHERE id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId]);$room=$st->fetch()?:throw new RuntimeException('بازی پیدا نشد.');
            if(!$this->isHost($room,$hostId)||in_array($room['status'],['closed','ended'],true)) throw new RuntimeException('فقط میزبان اتاق فعال دسترسی دارد.');
            $pdo->prepare('UPDATE rooms SET is_locked=?,updated_at=NOW(),state_version=state_version+1 WHERE id=?')->execute([$locked?1:0,$roomId]);
            $pdo->prepare('INSERT INTO room_events(room_id,message,created_at) VALUES(?,?,NOW())')->execute([$roomId,$locked?'ورود با کد به بازی قفل شد؛ لینک دعوت همچنان معتبر است.':'قفل بازی باز شد.']);
            $pdo->commit();RoomService::invalidate($roomId);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function setNextHost(int $roomId,int $hostId,int $targetId): void
    {
        $pdo=db();$pdo->beginTransaction();
        try{
            if($targetId>0){$userLock=$pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');$userLock->execute([$targetId]);if(!$userLock->fetchColumn())throw new RuntimeException('بازیکن نامعتبر است.');}
            $st=$pdo->prepare('SELECT * FROM rooms WHERE id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId]);$room=$st->fetch()?:throw new RuntimeException('بازی پیدا نشد.');
            if(!$this->isHost($room,$hostId)||in_array($room['status'],['closed','ended'],true)) throw new RuntimeException('فقط میزبان اتاق فعال دسترسی دارد.');
            if($targetId===0){$pdo->prepare('UPDATE rooms SET next_host_user_id=NULL,updated_at=NOW(),state_version=state_version+1 WHERE id=?')->execute([$roomId]);$pdo->commit();RoomService::invalidate($roomId);return;}
            $st=$pdo->prepare('SELECT room_role FROM room_members WHERE room_id=? AND user_id=? AND left_at IS NULL AND history_deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId,$targetId]);$role=$st->fetchColumn();
            if(!in_array($role,['assistant','player'],true))throw new RuntimeException('بازیکن نامعتبر است.');
            $pdo->prepare('UPDATE rooms SET next_host_user_id=?,updated_at=NOW(),state_version=state_version+1 WHERE id=?')->execute([$targetId,$roomId]);
            $pdo->commit();RoomService::invalidate($roomId);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function updateSettings(int $roomId,int $hostId,array $input): void
    {
        $pdo=db();$pdo->beginTransaction();
        try{
            $st=$pdo->prepare('SELECT * FROM rooms WHERE id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId]);$room=$st->fetch()?:throw new RuntimeException('بازی پیدا نشد.');
            if(!$this->isHost($room,$hostId) || $room['status']!=='waiting') throw new RuntimeException('تنظیمات فقط پیش از شروع توسط میزبان قابل تغییر است.');
            $settings=json_decode_array($room['settings_json']);
            $normalized=normalize_game_room_settings((string)$room['game_slug'],$input,(int)$room['max_players']);
            $settings=array_replace($settings,$normalized);
            if($room['game_slug']==='dowr'&&($settings['mode']??'individual')==='team'){
                $participants=$pdo->prepare('SELECT COUNT(*) FROM room_members WHERE room_id=? AND left_at IS NULL AND history_deleted_at IS NULL AND room_role IN("host","assistant","player")');$participants->execute([$roomId]);
                if((int)$participants->fetchColumn()>12)throw new RuntimeException('حالت تیمی دور حداکثر ۱۲ بازیکن در شش تیم دونفره دارد؛ ابتدا تعداد بازیکنان را کم کنید.');
            }
            $pdo->prepare('UPDATE rooms SET settings_json=?,updated_at=NOW(),state_version=state_version+1 WHERE id=?')->execute([json_encode_db($settings),$roomId]);
            $pdo->prepare('UPDATE room_members SET is_ready=0 WHERE room_id=? AND left_at IS NULL AND room_role IN("host","assistant","player")')->execute([$roomId]);
            $pdo->prepare('INSERT INTO room_events(room_id,message,created_at) VALUES(?,"تنظیمات بازی بروزرسانی شد؛ بازیکنان دوباره آماده‌بودن را تأیید می‌کنند.",NOW())')->execute([$roomId]);
            $pdo->commit();RoomService::invalidate($roomId);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function requestPlayerRole(int $roomId,int $userId): void
    {
        $pdo=db();$pdo->beginTransaction();
        try{
            $st=$pdo->prepare('SELECT * FROM rooms WHERE id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId]);$room=$st->fetch()?:throw new RuntimeException('بازی پیدا نشد.');
            if($room['status']!=='waiting')throw new RuntimeException('تبدیل تماشاگر به بازیکن فقط پیش از شروع بازی ممکن است.');
            $st=$pdo->prepare('SELECT * FROM room_members WHERE room_id=? AND user_id=? AND left_at IS NULL AND history_deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId,$userId]);$member=$st->fetch()?:throw new RuntimeException('شما عضو این بازی نیستید.');
            if($member['room_role']!=='spectator')throw new RuntimeException('فقط تماشاگر می‌تواند درخواست بازیکن شدن بدهد.');
            $stmt=$pdo->prepare('SELECT id FROM room_role_requests WHERE room_id=? AND user_id=? AND status="pending" LIMIT 1 FOR UPDATE');$stmt->execute([$roomId,$userId]);
            if($stmt->fetch())throw new RuntimeException('درخواست شما قبلاً ثبت شده است.');
            $pdo->prepare('INSERT INTO room_role_requests(room_id,user_id,requested_role,status,created_at,updated_at) VALUES(?,? ,"player","pending",NOW(),NOW())')->execute([$roomId,$userId]);
            $pdo->prepare('INSERT INTO room_events(room_id,message,created_at) VALUES(?,?,NOW())')->execute([$roomId,clean_text($member['display_name'].' درخواست بازیکن شدن داد.',240)]);
            $pdo->prepare('UPDATE rooms SET state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([$roomId]);
            $pdo->commit();RoomService::invalidate($roomId);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function roleRequests(int $roomId): array
    {
        $stmt=db()->prepare('SELECT rr.id,rr.user_id,rr.requested_role,rr.status,rr.created_at,u.display_name,u.avatar_path,u.username FROM room_role_requests rr JOIN users u ON u.id=rr.user_id WHERE rr.room_id=? AND rr.status="pending" ORDER BY rr.id');$stmt->execute([$roomId]);return $stmt->fetchAll();
    }

    public function respondRoleRequest(int $roomId,int $hostId,int $requestId,bool $accept): void
    {
        $pdo=db();$pdo->beginTransaction();
        try{
            $st=$pdo->prepare('SELECT * FROM rooms WHERE id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE');$st->execute([$roomId]);$room=$st->fetch()?:throw new RuntimeException('بازی پیدا نشد.');
            if(!$this->isHost($room,$hostId))throw new RuntimeException('فقط میزبان دسترسی دارد.');
            if($room['status']!=='waiting')throw new RuntimeException('تغییر نقش فقط پیش از شروع بازی ممکن است.');
            $st=$pdo->prepare('SELECT * FROM room_role_requests WHERE id=? AND room_id=? AND status="pending" LIMIT 1 FOR UPDATE');$st->execute([$requestId,$roomId]);$req=$st->fetch()?:throw new RuntimeException('درخواست پیدا نشد.');
            if($accept){$this->assertCapacityLocked($pdo,$roomId,(int)$room['max_players']);$pdo->prepare('UPDATE room_members SET room_role="player",is_ready=0 WHERE room_id=? AND user_id=? AND left_at IS NULL')->execute([$roomId,$req['user_id']]);}
            $pdo->prepare('UPDATE room_role_requests SET status=?,updated_at=NOW() WHERE id=?')->execute([$accept?'accepted':'rejected',$requestId]);
            $pdo->prepare('UPDATE rooms SET state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([$roomId]);
            $pdo->commit();RoomService::invalidate($roomId);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    private function assertCapacityLocked(PDO $pdo,int $roomId,int $maxPlayers): void
    {
        $st=$pdo->prepare('SELECT id FROM room_members WHERE room_id=? AND left_at IS NULL AND history_deleted_at IS NULL AND room_role IN("host","assistant","player") FOR UPDATE');$st->execute([$roomId]);
        if(count($st->fetchAll())>=$maxPlayers)throw new RuntimeException('ظرفیت بازیکنان تکمیل است.');
    }

    /** @param list<int> $roomIds */
    private function repairDepartedRooms(array $roomIds,int $userId): void
    {
        foreach(array_values(array_unique(array_map('intval',$roomIds))) as $oldRoomId){
            if($oldRoomId<1)continue;
            try{
                (new GameEngine())->participantDisconnected($oldRoomId,$userId);
                $this->event($oldRoomId,'بازیکن برای ورود به اتاق دیگری از این اتاق خارج شد.');
            }catch(Throwable $e){app_log($e,'switch_room_disconnect');}
        }
    }
}
