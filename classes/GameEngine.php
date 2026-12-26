<?php
declare(strict_types=1);

final class GameEngine
{
    private RoomService $rooms;
    private ContentService $content;

    public function __construct()
    {
        $this->rooms = new RoomService();
        $this->content = new ContentService();
    }

    public function module(string $slug): GameModuleInterface
    {
        $class = match ($slug) {
            'name_family'=>'NameFamilyGame', 'spy'=>'SpyGame', 'dowr'=>'DowrGame', 'pantomime'=>'PantomimeGame',
            'truth_dare'=>'TruthDareGame', 'mafia'=>'MafiaGame', 'twenty_questions'=>'TwentyQuestionsGame',
            'lip_reading'=>'LipReadingGame', 'complete_sentence'=>'CompleteSentenceGame',
            'guess_image'=>'GuessMediaGame', 'guess_song'=>'GuessMediaGame', 'guess_movie'=>'GuessMediaGame',
            'quiz'=>'QuizGame', default=>throw new RuntimeException('ماژول بازی پیدا نشد.'),
        };
        return new $class($slug);
    }

    private function repairOrphanedActiveRoom(int $roomId, array $room): bool
    {
        if (!in_array((string)($room['status']??''), ['playing','paused'], true)) return false;
        $st=db()->prepare('SELECT id FROM game_sessions WHERE room_id=? AND status IN("active","paused") ORDER BY id DESC LIMIT 1');
        $st->execute([$roomId]);
        if ($st->fetchColumn()) return false;
        RoomService::invalidate($roomId);
        db()->prepare('UPDATE rooms SET status="waiting",started_at=NULL,state_version=state_version+1,updated_at=NOW() WHERE id=? AND status IN("playing","paused")')->execute([$roomId]);
        db()->prepare('UPDATE room_members SET is_ready=0 WHERE room_id=? AND left_at IS NULL')->execute([$roomId]);
        $this->rooms->event($roomId,'وضعیت ناقص بازی شناسایی و اتاق برای شروع مجدد بازیابی شد.');
        app_log('orphaned active room repaired room='.$roomId,'game_state_repair');
        return true;
    }

    public function start(int $roomId, int $actorId): int
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM rooms WHERE id=? FOR UPDATE');
            $stmt->execute([$roomId]);
            $room = $stmt->fetch() ?: throw new RuntimeException('بازی پیدا نشد.');
            if ((int)$room['host_user_id'] !== $actorId) throw new RuntimeException('فقط میزبان می‌تواند بازی را شروع کند.');
            if (in_array($room['status'], ['playing','paused'], true)) {
                $session = $this->sessionByRoom($roomId, false);
                if ($session) {
                    $pdo->commit();RoomService::invalidate($roomId);
                    return (int)$session['id'];
                }
                // Legacy/partial-start recovery: an active room without an active session is invalid.
                $pdo->prepare('UPDATE rooms SET status="waiting",started_at=NULL,state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([$roomId]);
                $pdo->prepare('UPDATE room_members SET is_ready=0 WHERE room_id=? AND left_at IS NULL')->execute([$roomId]);
                $room['status']='waiting';
                app_log('start repaired active room without session room='.$roomId,'game_start_repair');
            }
            if ($room['status'] !== 'waiting') throw new RuntimeException('این بازی در وضعیت قابل شروع نیست.');

            $allMembers = $this->rooms->members($roomId);
            $participants = array_values(array_filter($allMembers, static fn($p) => in_array($p['room_role'],['host','assistant','player'],true)));
            if(array_filter($participants,static fn($p)=>(int)($p['is_connected']??1)===0))throw new RuntimeException('اتصال یکی از بازیکنان قطع است؛ منتظر بازگشت او بمانید یا او را از اتاق خارج کنید.');
            $meta = game_meta($room['game_slug']);
            $minimum=(int)($meta['min'] ?? 2);
            if (count($participants) < $minimum) {
                throw new RuntimeException('برای شروع «'.$meta['title'].'» حداقل '.fa_digits($minimum).' نفر لازم است. ظرفیت اتاق لازم نیست کامل باشد.');
            }
            $unready=array_values(array_filter($participants,static fn($p)=>(int)$p['is_ready']!==1));
            if($unready){
                $names=implode('، ',array_map(static fn($p)=>(string)$p['display_name'],$unready));
                throw new RuntimeException('شروع ممکن نیست؛ این افراد هنوز آماده نشده‌اند: '.$names);
            }

            $module = $this->module($room['game_slug']);
            $settings = json_decode_array($room['settings_json']);
            $state = $module->start($room,$allMembers,$settings,$this->content);
            $state['rules']=(string)($settings['rules']??game_default_rules($room['game_slug']));
            $state['started_by']=$actorId;
            $state['sound_event']='game_start';
            $stmt = $pdo->prepare('INSERT INTO game_sessions(room_id,game_slug,status,current_round,state_json,started_at,updated_at) VALUES(?,? ,"active",1,?,NOW(),NOW())');
            $stmt->execute([$roomId,$room['game_slug'],json_encode_db($state)]);
            $sessionId = (int)$pdo->lastInsertId();
            $insert = $pdo->prepare('INSERT INTO game_session_players(session_id,user_id,score,private_state_json,created_at,updated_at) VALUES(?,?,0,"{}",NOW(),NOW())');
            foreach ($participants as $p) {
                $insert->execute([$sessionId,$p['user_id']]);
                $pdo->prepare('UPDATE game_session_players SET snapshot_role=?,snapshot_team_id=? WHERE session_id=? AND user_id=?')->execute([$p['room_role'],$p['team_id']?:null,$sessionId,$p['user_id']]);
            }
            // Invariant: never expose room=playing until a readable session + non-empty state exists.
            $verify=$pdo->prepare('SELECT state_json,status FROM game_sessions WHERE id=? AND room_id=? LIMIT 1');
            $verify->execute([$sessionId,$roomId]);
            $created=$verify->fetch();
            $decoded=$created ? json_decode_array((string)$created['state_json']) : [];
            if(!$created || ($created['status']??'')!=='active' || !$decoded || empty($decoded['phase'])) {
                throw new RuntimeException('مرحله نخست بازی به‌درستی ساخته نشد؛ اتاق در حالت انتظار باقی ماند.');
            }
            $pdo->prepare('UPDATE rooms SET status="playing",started_at=NOW(),updated_at=NOW(),state_version=state_version+1 WHERE id=?')->execute([$roomId]);
            $this->rooms->event($roomId,'بازی شروع شد.');
            $pdo->commit();RoomService::invalidate($roomId);
            return $sessionId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public function sessionByRoom(int $roomId, bool $includeFinished=false): ?array
    {
        $statuses=$includeFinished?'("active","paused","finished")':'("active","paused")';
        $stmt = db()->prepare('SELECT * FROM game_sessions WHERE room_id=? AND status IN'.$statuses.' ORDER BY id DESC LIMIT 1');
        $stmt->execute([$roomId]);
        return $stmt->fetch() ?: null;
    }

    private function sessionRoster(int $sessionId,int $roomId): array
    {
        $st=db()->prepare('SELECT gsp.user_id,u.display_name,u.username,u.avatar_path,COALESCE(gsp.snapshot_role,"player") room_role,gsp.snapshot_team_id team_id,1 is_ready,IF(rm.id IS NOT NULL AND rm.left_at IS NULL AND rm.history_deleted_at IS NULL,1,0) is_connected,rm.left_at FROM game_session_players gsp JOIN users u ON u.id=gsp.user_id LEFT JOIN room_members rm ON rm.room_id=? AND rm.user_id=gsp.user_id WHERE gsp.session_id=? ORDER BY gsp.id');
        $st->execute([$roomId,$sessionId]);return $st->fetchAll();
    }

    private function assertTransition(string $game,string $phase,string $action,array $actor): void
    {
        if($action==='finish_game') return;
        $maps=[
          'name_family'=>['between'=>['start_round'],'playing'=>['submit','finish_signal','finish_round','timeout'],'review'=>['adjust_round_score','next_round']],
          'spy'=>['between'=>['start_round'],'roles'=>['start_discussion','timeout'],'discussion'=>['spy_guess','start_vote','timeout'],'voting'=>['vote','resolve_vote','timeout'],'result'=>['next_round']],
          'dowr'=>['between'=>['start_turn'],'playing'=>['correct','pass','end_turn','timeout'],'result'=>['start_turn']],
          'pantomime'=>['between'=>['start_turn'],'acting'=>['guess','mark_correct','pass','timeout'],'result'=>['start_turn']],
          'truth_dare'=>['ready'=>['spin'],'challenge'=>['complete','skip','timeout'],'result'=>['reset','spin']],
          'twenty_questions'=>['setup'=>['set_word'],'questions'=>['ask','answer','guess','timeout'],'result'=>['next_round']],
          'lip_reading'=>['between'=>['start_turn'],'guessing'=>['guess','mark_correct','pass','timeout'],'result'=>['start_turn']],
          'complete_sentence'=>['between'=>['start_round'],'writing'=>['submit','start_vote','timeout'],'voting'=>['vote','resolve','timeout'],'result'=>['start_round']],
          'guess_image'=>['between'=>['start_round'],'guessing'=>['guess','reveal','timeout'],'result'=>['start_round']],
          'guess_song'=>['between'=>['start_round'],'guessing'=>['guess','reveal','timeout'],'result'=>['start_round']],
          'guess_movie'=>['between'=>['start_round'],'guessing'=>['guess','reveal','timeout'],'result'=>['start_round']],
          'quiz'=>['between'=>['start_question'],'question'=>['answer','reveal','timeout'],'result'=>['start_question']],
          'mafia'=>['roles'=>['advance','timeout'],'night'=>['night_action','resolve_night','timeout'],'night_result'=>['advance','timeout'],'day'=>['advance','timeout'],'day_vote'=>['day_vote','resolve_day','timeout'],'day_manual'=>['manual_eliminate'],'day_result'=>['advance','timeout']],
        ];
        if(!in_array($action,$maps[$game][$phase]??[],true)) throw new RuntimeException('این عملیات در مرحله فعلی بازی مجاز نیست.');
        if(($actor['room_role']??'')==='spectator') throw new RuntimeException('تماشاگر اجازه اجرای اکشن بازی را ندارد.');
    }

    public function state(int $roomId, int $viewerId, bool $autoTick=true, ?array $verifiedMember=null): array
    {
        $room = $this->rooms->find($roomId) ?? throw new RuntimeException('بازی پیدا نشد.');
        // live_state already verified the same viewer's membership in this request.
        $member = $verifiedMember ?? $this->rooms->requireMember($roomId,$viewerId);
        $roomStatus=(string)$room['status'];
        $session=in_array($roomStatus,['playing','paused','ended'],true)?$this->sessionByRoom($roomId,$roomStatus==='ended'):null;
        if($autoTick&&$session&&$roomStatus!=='ended'&&$this->advanceExpired($roomId,$session)){
            $room=$this->rooms->find($roomId)??throw new RuntimeException('بازی پیدا نشد.');
            $roomStatus=(string)$room['status'];$session=$this->sessionByRoom($roomId,$roomStatus==='ended');
        }
        if (!$session || !in_array($session['status'],['active','paused','finished'],true)) {
            $repaired=$this->repairOrphanedActiveRoom($roomId,$room);
            return ['active'=>false,'room_status'=>$repaired?'waiting':$roomStatus,'repaired'=>$repaired];
        }
        // Views use the authenticated member's identity and role. Actions still load the session roster.
        if ((int)$member['user_id'] !== $viewerId || (int)$member['room_id'] !== $roomId) {
            throw new RuntimeException('عضویت اتاق معتبر نیست.');
        }
        $viewer = ['id'=>$viewerId, 'room_role'=>$member['room_role']];
        $state = json_decode_array($session['state_json']);
        $view = $this->module($room['game_slug'])->view($state,$room,[],$viewer);
        if(!empty($view['validation_pending'])&&time()-(int)($view['validation_queued_at']??0)>120){$view['validation_pending']=false;$view['validation_note']='کمک‌داوری در دسترس نبود؛ امتیاز اولیه و اصلاح انسانی معتبرند.';}
        return [
            'active'=>true,'session_id'=>(int)$session['id'],'game'=>$room['game_slug'],'status'=>$session['status'],
            'revision'=>(int)($session['revision']??1),
            'action_scope'=>GameActionGuard::scope($session,$state),
            'state'=>$view,'room_status'=>$room['status'],'member_role'=>$member['room_role'],
            'is_host'=>(int)$room['host_user_id']===$viewerId,'is_judge'=>$member['room_role']==='judge',
            'can_control'=>(int)$room['host_user_id']===$viewerId||$member['room_role']==='judge',
            'server_time'=>microtime(true),
        ];
    }

    public function act(int $roomId, int $actorId, string $action, array $payload): array
    {
        $payload = $this->prepareServerActionPayload($roomId, $actorId, $action, $payload);
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $roomStmt=$pdo->prepare('SELECT r.*,g.title game_title,g.icon game_icon,g.color game_color FROM rooms r JOIN games g ON g.slug=r.game_slug WHERE r.id=? AND r.deleted_at IS NULL LIMIT 1 FOR UPDATE');
            $roomStmt->execute([$roomId]);
            $room=$roomStmt->fetch()?:throw new RuntimeException('بازی پیدا نشد.');
            $member=$this->rooms->requireMember($roomId,$actorId);
            $stmt = $pdo->prepare('SELECT * FROM game_sessions WHERE room_id=? AND status IN("active","paused","finished") ORDER BY id DESC LIMIT 1 FOR UPDATE');
            $stmt->execute([$roomId]);
            $session = $stmt->fetch() ?: throw new RuntimeException('بازی هنوز شروع نشده یا پایان یافته است.');
            $players = $this->sessionRoster((int)$session['id'],$roomId);
            $actor = (new UserService())->find($actorId) ?? throw new RuntimeException('کاربر پیدا نشد.');
            $actor['room_role']=$member['room_role'];
            $state = json_decode_array($session['state_json']);
            $rid=(string)($payload['_request_id']??'');
            if(GameActionGuard::duplicate($pdo,(int)$session['id'],$actorId,$rid,$action)){
                $pdo->commit();RoomService::invalidate($roomId);return ['ok'=>true,'duplicate'=>true,'message'=>'این عملیات قبلاً ثبت شده است.','state'=>$this->safeStateResponse($roomId,$actorId)];
            }
            GameActionGuard::validate($session,$state,$payload,$action);
            if($session['status']==='finished')throw new RuntimeException('این بازی پایان یافته است.');
            if($session['status']==='paused')throw new RuntimeException('بازی متوقف است؛ ابتدا ادامه بازی را بزنید.');
            $deadline=(int)($state['deadline']??0);
            if($action!=='timeout'&&$deadline>0&&$deadline<=time())throw new RuntimeException('زمان این مرحله تمام شده است؛ وضعیت بازی را تازه کنید.');
            $oldPhase=(string)($state['phase']??'');
            if(in_array($action,['submit','answer','vote','ask','guess','night_action','day_vote','spy_guess','finish_signal','set_word'],true) && !array_key_exists((string)$actorId,$state['scores']??[]))throw new RuntimeException('شما بازیکن این جلسه نیستید.');
            $this->assertTransition((string)$room['game_slug'],$oldPhase,$action,$actor);
            if(in_array($action,['start_round','start_turn','start_question','spin'],true)){
                $connectedPlayers=array_values(array_filter($players,static fn($player)=>in_array($player['room_role'],['host','assistant','player'],true)&&(int)($player['is_connected']??0)===1));
                $minimum=(int)(game_meta((string)$room['game_slug'])['min']??2);
                if(count($connectedPlayers)<$minimum)throw new RuntimeException('برای ادامه این بازی حداقل '.fa_digits($minimum).' بازیکن متصل لازم است.');
            }
            GameActionGuard::record($pdo,(int)$session['id'],$actorId,$rid,$action);
            $oldScope=GameActionGuard::scope($session,$state);
            $result = $this->module($room['game_slug'])->action($action,$payload,$state,$room,$players,$actor,$this->content);
            $state = $result['state'] ?? $state;
            if($room['game_slug']==='name_family' && in_array($action,['finish_round','timeout'],true) && ($state['phase']??'')==='review' && ($state['word_validation_mode']??'local')==='ai_assist' && setting('ai_judging_queue_enabled','0')==='1' && setting('ai_enabled','0')==='1' && setting('ai_word_validation_enabled','0')==='1'){
                $jobId=AIJudgingQueue::enqueue((int)$session['id'],$roomId,(int)$session['revision']+1,$state);
                $state['validation_job_id']=$jobId;$state['validation_pending']=$jobId>0;$state['validation_queued_at']=time();
            }elseif($room['game_slug']==='name_family'){unset($state['validation_job_id']);$state['validation_pending']=false;}
            $newPhase=(string)($state['phase']??'');
            $state['_action_scope']=GameActionGuard::independent($action)&&$oldPhase===$newPhase?$oldScope:bin2hex(random_bytes(16));
            if($newPhase!==$oldPhase){
                $state['sound_event']=$newPhase==='finished'?'game_end':(in_array($newPhase,['result','review','day_result','night_result'],true)?'round_end':'round_start');
                $state['sound_nonce']=random_int(1,PHP_INT_MAX);
            }
            $status = ($newPhase === 'finished') ? 'finished' : 'active';
            $pdo->prepare('UPDATE game_sessions SET state_json=?,status=?,current_round=?,revision=revision+1,updated_at=NOW(),ended_at=IF(?="finished",NOW(),ended_at) WHERE id=?')->execute([
                json_encode_db($state),$status,(int)($state['round_no'] ?? 1),$status,$session['id']
            ]);
            if ($status === 'finished') {
                $this->persistRecords((int)$session['id'],$room,$state,$players);
                $pdo->prepare('UPDATE rooms SET status="ended",ended_at=NOW(),updated_at=NOW(),state_version=state_version+1 WHERE id=?')->execute([$roomId]);
                $this->rooms->event($roomId,'بازی پایان یافت.');
            } else {
                $this->rooms->touch($roomId);
            }
            $pdo->commit();RoomService::invalidate($roomId);
            return ['ok'=>true,'message'=>$result['message'] ?? 'انجام شد.','state'=>$this->safeStateResponse($roomId,$actorId)];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public function participantDisconnected(int $roomId,int $userId): void
    {
        $pdo=db();$pdo->beginTransaction();
        try{
            $roomStmt=$pdo->prepare('SELECT r.*,g.title game_title,g.icon game_icon,g.color game_color FROM rooms r JOIN games g ON g.slug=r.game_slug WHERE r.id=? AND r.deleted_at IS NULL LIMIT 1 FOR UPDATE');
            $roomStmt->execute([$roomId]);$room=$roomStmt->fetch();
            if(!$room){$pdo->commit();RoomService::invalidate($roomId);return;}
            $st=$pdo->prepare('SELECT * FROM game_sessions WHERE room_id=? AND status IN("active","paused") ORDER BY id DESC LIMIT 1 FOR UPDATE');
            $st->execute([$roomId]);$session=$st->fetch();
            if(!$session){$pdo->commit();RoomService::invalidate($roomId);return;}
            $chk=$pdo->prepare('SELECT 1 FROM game_session_players WHERE session_id=? AND user_id=?');$chk->execute([$session['id'],$userId]);
            if(!$chk->fetchColumn()){$pdo->commit();RoomService::invalidate($roomId);return;}
            $state=json_decode_array($session['state_json']);$game=(string)$session['game_slug'];
            $roster=$this->sessionRoster((int)$session['id'],$roomId);
            $connectedIds=array_values(array_map('intval',array_column(array_filter($roster,static fn($player)=>(int)($player['is_connected']??0)===1&&in_array($player['room_role'],['host','assistant','player'],true)),'user_id')));
            if($game==='mafia'){
                if(in_array($userId,array_map('intval',$state['alive']??[]),true)){
                    $state['alive']=array_values(array_filter($state['alive'],static fn($id)=>(int)$id!==$userId));
                    $state['dead']=array_values(array_unique(array_merge(array_map('intval',$state['dead']??[]),[$userId])));
                    $state['history'][]=['phase'=>'disconnect','user_id'=>$userId,'at'=>time()];
                }
                $module=$this->module('mafia');
                if(method_exists($module,'afterDeparture'))$module->afterDeparture($state,$userId);
            }elseif($game==='spy'){
                $module=$this->module('spy');
                if(method_exists($module,'afterDeparture'))$module->afterDeparture($state,$userId,$connectedIds);
            }elseif($game==='dowr'){
                $this->module('dowr')->afterDeparture($state,$userId);
            }elseif($game==='pantomime' && ($state['phase']??'')==='acting'
                && ((int)($state['performer']??0)===$userId
                    || (($state['mode']??'individual')==='team'&&(string)($state['teams'][(string)$userId]??'')===(string)($state['teams'][(string)(int)($state['performer']??0)]??'')))){
                $state['phase']='result';$state['deadline']=0;$state['history'][]=['disconnect_user'=>$userId,'at'=>time()];
            }elseif($game==='lip_reading' && (int)($state['performer']??0)===$userId && ($state['phase']??'')==='guessing'){
                $state['phase']='result';$state['deadline']=0;$state['history'][]=['disconnect_user'=>$userId,'at'=>time()];
            }elseif($game==='truth_dare' && (int)($state['current_player']??0)===$userId && ($state['phase']??'')==='challenge'){
                $state['phase']='result';$state['deadline']=0;$state['history'][]=['player'=>$userId,'result'=>'disconnected'];
            }elseif($game==='twenty_questions' && (int)($state['chooser']??0)===$userId && in_array($state['phase']??'',['setup','questions'],true)){
                $state['phase']='result';$state['deadline']=0;$state['winner']=0;$state['history'][]=['chooser'=>$userId,'secret'=>$state['secret']??'','result'=>'disconnected'];
            }elseif($game==='complete_sentence'){
                unset($state['submissions'][(string)$userId],$state['votes'][(string)$userId]);
                $state['votes']=array_filter($state['votes']??[],static fn($target)=>(int)$target!==$userId);
                foreach($state['vote_tokens']??[] as $token=>$owner)if((int)$owner===$userId)unset($state['vote_tokens'][$token]);
                $state['vote_order']=array_values(array_filter($state['vote_order']??[],static fn($token)=>isset($state['vote_tokens'][$token])));
            }
            $finished=($state['phase']??'')==='finished';
            $pdo->prepare('UPDATE game_sessions SET state_json=?,status=IF(?=1,"finished",status),revision=revision+1,updated_at=NOW(),ended_at=IF(?=1,NOW(),ended_at) WHERE id=?')->execute([json_encode_db($state),$finished?1:0,$finished?1:0,$session['id']]);
            if($finished){$roster=$this->sessionRoster((int)$session['id'],$roomId);$this->persistRecords((int)$session['id'],$room,$state,$roster);$pdo->prepare('UPDATE rooms SET status="ended",ended_at=NOW(),state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([$roomId]);}
            else{$pdo->prepare('UPDATE rooms SET state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([$roomId]);}
            $pdo->commit();RoomService::invalidate($roomId);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();app_log($e,'disconnect');}
    }

    public function pause(int $roomId,int $actorId,bool $pause): void
    {
        $pdo=db();$pdo->beginTransaction();
        try{
            $roomStmt=$pdo->prepare('SELECT * FROM rooms WHERE id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE');$roomStmt->execute([$roomId]);$room=$roomStmt->fetch()?:throw new RuntimeException('بازی پیدا نشد.');
            $memberStmt=$pdo->prepare('SELECT room_role FROM room_members WHERE room_id=? AND user_id=? AND left_at IS NULL AND history_deleted_at IS NULL LIMIT 1');$memberStmt->execute([$roomId,$actorId]);$role=(string)($memberStmt->fetchColumn()?:'');
            if((int)$room['host_user_id']!==$actorId&&$role!=='judge')throw new RuntimeException('فقط میزبان یا داور دسترسی دارد.');
            $stmt=$pdo->prepare('SELECT * FROM game_sessions WHERE room_id=? AND status IN("active","paused") ORDER BY id DESC LIMIT 1 FOR UPDATE');$stmt->execute([$roomId]);$session=$stmt->fetch()?:throw new RuntimeException('جلسه فعال پیدا نشد.');
            $state=json_decode_array($session['state_json']);
            if($pause){
                if($session['status']==='paused'){$pdo->commit();RoomService::invalidate($roomId);return;}
                $state['_paused_at']=time();
                $state['_paused_deadline']=(int)($state['deadline']??0);
                $state['_paused_remaining']=$state['_paused_deadline']>0?max(0,$state['_paused_deadline']-time()):0;
                $state['deadline']=0;
                $pdo->prepare('UPDATE game_sessions SET status="paused",state_json=?,revision=revision+1,updated_at=NOW() WHERE id=?')->execute([json_encode_db($state),$session['id']]);
                $pdo->prepare('UPDATE rooms SET status="paused",state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([$roomId]);
                $pdo->prepare('INSERT INTO room_events(room_id,message,created_at) VALUES(?,"بازی متوقف شد.",NOW())')->execute([$roomId]);
            }else{
                if($session['status']!=='paused'){$pdo->commit();RoomService::invalidate($roomId);return;}
                $remaining=(int)($state['_paused_remaining']??0);$hadDeadline=(int)($state['_paused_deadline']??0)>0;
                $state['deadline']=$hadDeadline?time()+$remaining:0;
                unset($state['_paused_at'],$state['_paused_deadline'],$state['_paused_remaining']);
                $pdo->prepare('UPDATE game_sessions SET status="active",state_json=?,revision=revision+1,updated_at=NOW() WHERE id=?')->execute([json_encode_db($state),$session['id']]);
                $pdo->prepare('UPDATE rooms SET status="playing",state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([$roomId]);
                $pdo->prepare('INSERT INTO room_events(room_id,message,created_at) VALUES(?,"بازی ادامه پیدا کرد.",NOW())')->execute([$roomId]);
            }
            $pdo->commit();RoomService::invalidate($roomId);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function moderate(int $roomId,int $actorId,string $action,array $payload): array
    {
        $pdo=db();$pdo->beginTransaction();
        try{
            $roomStmt=$pdo->prepare('SELECT r.*,g.title game_title,g.icon game_icon,g.color game_color FROM rooms r JOIN games g ON g.slug=r.game_slug WHERE r.id=? AND r.deleted_at IS NULL LIMIT 1 FOR UPDATE');$roomStmt->execute([$roomId]);$room=$roomStmt->fetch()?:throw new RuntimeException('بازی پیدا نشد.');
            $member=$this->rooms->requireMember($roomId,$actorId);
            if((int)$room['host_user_id']!==$actorId&&$member['room_role']!=='judge')throw new RuntimeException('فقط میزبان یا داور به کنترل نتیجه دسترسی دارد.');
            $stmt=$pdo->prepare('SELECT * FROM game_sessions WHERE room_id=? AND status IN("active","paused","finished") ORDER BY id DESC LIMIT 1 FOR UPDATE');$stmt->execute([$roomId]);$session=$stmt->fetch()?:throw new RuntimeException('جلسه بازی پیدا نشد.');
            $state=json_decode_array($session['state_json']);if($room['game_slug']==='name_family'){unset($state['validation_job_id']);$state['validation_pending']=false;}$target=(int)($payload['target']??0);$reason=clean_text((string)($payload['reason']??''),240);
            $rid=(string)($payload['_request_id']??'');$actionKey='judge:'.$action;
            if(GameActionGuard::duplicate($pdo,(int)$session['id'],$actorId,$rid,$actionKey)){
                $pdo->commit();RoomService::invalidate($roomId);return ['ok'=>true,'duplicate'=>true,'message'=>'این داوری قبلاً ثبت شده است.','state'=>$this->safeStateResponse($roomId,$actorId)];
            }
            GameActionGuard::validate($session,$state,$payload,$actionKey);
            GameActionGuard::record($pdo,(int)$session['id'],$actorId,$rid,$actionKey);
            $validTargets=array_map('intval',array_keys($state['scores']??[]));
            if($target && !in_array($target,$validTargets,true))throw new RuntimeException('بازیکن انتخاب‌شده عضو فعال این جلسه نیست.');
            if($action==='adjust_score'){
                $points=max(-100,min(100,(int)($payload['points']??0)));if(!$target||$points===0)throw new RuntimeException('بازیکن و مقدار امتیاز را مشخص کنید.');
                $state['scores'][(string)$target]=(int)($state['scores'][(string)$target]??0)+$points;
                $message='امتیاز بازیکن توسط '.role_title($member['room_role']).' '.($points>0?'+':'').$points.' تغییر کرد.';
            }elseif($action==='set_winner'){
                if(!$target)throw new RuntimeException('برنده را انتخاب کنید.');$state['manual_winner_user_id']=$target;$state['manual_winner_note']=$reason;$message='برنده بازی به‌صورت دستی تغییر کرد.';
            }elseif($action==='clear_winner'){
                unset($state['manual_winner_user_id'],$state['manual_winner_note']);$message='تغییر دستی برنده لغو شد.';
            }else throw new RuntimeException('عملیات داوری نامعتبر است.');
            $pdo->prepare('UPDATE game_sessions SET state_json=?,revision=revision+1,updated_at=NOW() WHERE id=?')->execute([json_encode_db($state),$session['id']]);
            if($action==='adjust_score')$pdo->prepare('UPDATE game_session_players SET score=?,updated_at=NOW() WHERE session_id=? AND user_id=?')->execute([(int)$state['scores'][(string)$target],$session['id'],$target]);
            $pdo->prepare('INSERT INTO game_adjustments(session_id,room_id,actor_user_id,target_user_id,action_type,points,reason,created_at) VALUES(?,?,?,?,?,?,?,NOW())')->execute([$session['id'],$roomId,$actorId,$target?:null,$action,$action==='adjust_score'?$points:null,$reason]);
            if($session['status']==='finished')$this->rebuildFinishedRecords((int)$session['id'],$room,$state);
            $pdo->prepare('INSERT INTO room_events(room_id,message,created_at) VALUES(?,?,NOW())')->execute([$roomId,clean_text($message,240)]);
            $pdo->prepare('UPDATE rooms SET state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([$roomId]);$pdo->commit();RoomService::invalidate($roomId);
            return ['ok'=>true,'message'=>$message,'state'=>$this->safeStateResponse($roomId,$actorId)];
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function advanceExpired(int $roomId,?array $knownSession=null): bool
    {
        $session=$knownSession??$this->sessionByRoom($roomId);
        if(!$session || ($session['status']??'')==='paused')return false;
        $state=json_decode_array($session['state_json']);$deadline=(int)($state['deadline']??0);
        if(!$deadline||$deadline>time())return false;
        $room=$this->rooms->find($roomId);if(!$room)return false;
        $controller=db()->prepare('SELECT user_id FROM room_members WHERE room_id=? AND left_at IS NULL AND history_deleted_at IS NULL AND (user_id=? OR room_role="judge") ORDER BY (user_id=?) DESC,id LIMIT 1');
        $controller->execute([$roomId,$room['host_user_id'],$room['host_user_id']]);$controllerId=(int)$controller->fetchColumn();
        if(!$controllerId){app_log('No active controller room='.$roomId,'game_timeout');return false;}
        try{
            $this->act($roomId,$controllerId,'timeout',[
                '_request_id'=>'timeout-'.$session['id'].'-'.$session['revision'],
                '_session_id'=>(int)$session['id'],'_expected_revision'=>(int)$session['revision'],
            ]);
            return true;
        }catch(Throwable $error){
            // A concurrent successful transition is expected; actual failures remain visible.
            $latest=$this->sessionByRoom($roomId,true);
            if(!$latest||(int)$latest['revision']===(int)$session['revision'])app_log($error,'game_timeout room='.$roomId);
        }
        return false;
    }

    private function persistRecords(int $sessionId, array $room, array $state, array $players): void
    {
        $scores = $state['scores'] ?? [];
        if (!$scores) return;
        $manualWinner=(int)($state['manual_winner_user_id']??0);
        $manualEnded=(($state['winner']??'')==='manual'||(($room['game_slug']??'')==='mafia'&&($state['winner']??'')===''))&&!$manualWinner;
        $dowrRanking=[];$dowrTeamRanks=[];$dowrPlayerRanks=[];
        if(($room['game_slug']??'')==='dowr'&&is_array($state['result_ranking']??null)){
            $dowrRanking=$state['result_ranking'];
            foreach($dowrRanking as $row){if(($row['type']??'')==='team')$dowrTeamRanks[(string)$row['id']]=(int)($row['rank']??0);else $dowrPlayerRanks[(string)$row['id']]=(int)($row['rank']??0);}
        }
        arsort($scores);$rank=0;$last=null;$i=0;
        $stmt = db()->prepare('INSERT INTO game_records(session_id,room_id,game_slug,user_id,score,rank_no,is_win,result_data,created_at) VALUES(?,?,?,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE score=VALUES(score),rank_no=VALUES(rank_no),is_win=VALUES(is_win),result_data=VALUES(result_data)');
        foreach ($scores as $uid=>$score) {
            $i++;if ($last === null || (int)$score < $last) $rank = $i;$last = (int)$score;
            $resolvedRank=$rank;
            if(!$manualWinner&&$dowrRanking){$team=(string)($state['teams'][(string)$uid]??'');$resolvedRank=$team!==''?($dowrTeamRanks[$team]??$rank):($dowrPlayerRanks[(string)$uid]??$rank);}
            $isWin=$manualEnded?0:($manualWinner?((int)$uid===$manualWinner?1:0):($resolvedRank===1?1:0));
            $rankNo=$manualWinner?((int)$uid===$manualWinner?1:max(2,$resolvedRank)):$resolvedRank;
            $stmt->execute([$sessionId,$room['id'],$room['game_slug'],(int)$uid,(int)$score,$rankNo,$isWin,json_encode_db(['rounds'=>$state['round_no'] ?? 1,'manual_winner'=>$manualWinner?:null,'ranking'=>$dowrRanking?:null])]);
            db()->prepare('UPDATE game_session_players SET score=?,updated_at=NOW() WHERE session_id=? AND user_id=?')->execute([(int)$score,$sessionId,(int)$uid]);
        }
    }

    private function rebuildFinishedRecords(int $sessionId,array $room,array $state): void
    {
        db()->prepare('DELETE FROM game_records WHERE session_id=?')->execute([$sessionId]);
        $this->persistRecords($sessionId,$room,$state,[]);
    }

    private function safeStateResponse(int $roomId,int $viewerId): array
    {
        try{return $this->state($roomId,$viewerId,false);}
        catch(Throwable $error){app_log($error,'post_action_state');return ['active'=>true,'refresh_required'=>true];}
    }

    /**
     * Remote validation runs before the transaction. The fingerprint makes a
     * result unusable if an answer changes before the locked update begins.
     */
    private function prepareServerActionPayload(int $roomId, int $actorId, string $action, array $payload): array
    {
        unset($payload['_server_validation']);
        if ($action !== 'finish_round') {
            return $payload;
        }

        // Never wait for AI in an action request. A fingerprinted job is queued under the game lock.
        return $payload;
    }

    public function applyQueuedValidation(array $job,array $validation,int $jobId): bool
    {
        $pdo=db();$pdo->beginTransaction();
        try{
            $st=$pdo->prepare('SELECT * FROM rooms WHERE id=? FOR UPDATE');$st->execute([(int)$job['room_id']]);$room=$st->fetch();
            if(!$room){$pdo->rollBack();return false;}
            $st=$pdo->prepare('SELECT * FROM game_sessions WHERE id=? AND room_id=? FOR UPDATE');$st->execute([(int)$job['session_id'],(int)$job['room_id']]);$session=$st->fetch();
            $state=$session?json_decode_array($session['state_json']):[];
            if(!$session||$session['status']!=='active'||($state['phase']??'')!=='review'||(int)($state['validation_job_id']??0)!==$jobId||(int)$session['revision']!==(int)$job['expected_revision']){$pdo->rollBack();return false;}
            $validator=new WordValidationService();
            if(!hash_equals((string)$job['fingerprint'],$validator->fingerprint((string)$state['letter'],$state['categories'],$state['submissions']))){$pdo->rollBack();return false;}
            // Remove this round's provisional points, then run the same scoring path exactly once.
            foreach($state['round_scores']??[] as $uid=>$row)$state['scores'][(string)$uid]-=(int)$row['total'];
            array_pop($state['history']);$state['phase']='playing';$state['first_bonus_applied']=0;
            $result=$this->module('name_family')->action('finish_round',['_server_validation'=>['fingerprint'=>$job['fingerprint'],'result'=>$validation]],$state,$room,$this->sessionRoster((int)$session['id'],(int)$room['id']),['id'=>(int)$room['host_user_id'],'room_role'=>'host'],$this->content);
            $state=$result['state'];unset($state['validation_job_id']);$state['validation_pending']=false;
            $pdo->prepare('UPDATE game_sessions SET state_json=?,revision=revision+1,updated_at=NOW() WHERE id=?')->execute([json_encode_db($state),$session['id']]);
            $this->rooms->touch((int)$room['id']);$pdo->commit();RoomService::invalidate((int)$room['id']);return true;
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}
