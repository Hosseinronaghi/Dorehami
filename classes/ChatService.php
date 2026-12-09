<?php
declare(strict_types=1);

final class ChatService
{
    private function mafiaContext(int $roomId,int $userId): array
    {
        $stmt=db()->prepare('SELECT gs.id,gs.state_json FROM game_sessions gs WHERE gs.room_id=? AND gs.game_slug="mafia" AND gs.status="active" ORDER BY gs.id DESC LIMIT 1');$stmt->execute([$roomId]);$session=$stmt->fetch();
        if(!$session)return ['night'=>false,'role'=>''];$state=json_decode_array((string)$session['state_json']);return ['night'=>($state['phase']??'')==='night','role'=>$state['roles'][(string)$userId]??'','session_id'=>(int)$session['id'],'alive'=>in_array($userId,array_map('intval',$state['alive']??[]),true),'enabled'=>(int)($state['mafia_chat']??0)===1];
    }

    public function sendRoom(int $roomId, int $userId, string $message): int
    {
        $roomService = new RoomService();
        $member = $roomService->requireMember($roomId,$userId);
        $room = $roomService->find($roomId) ?? throw new RuntimeException('بازی پیدا نشد.');
        if ($member['room_role'] === 'spectator' && !(int)$room['spectators_can_chat']) throw new RuntimeException('چت تماشاگران غیرفعال است.');
        if (!throttle('room_chat_' . $roomId, 8, 15,$userId)) throw new RuntimeException('پیام‌ها را کمی آهسته‌تر ارسال کنید.');
        $scope='room';$mafiaSession=null;
        if($room['game_slug']==='mafia'){
            $ctx=$this->mafiaContext($roomId,$userId);
            if(($ctx['role']??'')!==''&&!($ctx['alive']??false))throw new RuntimeException('بازیکن حذف‌شده تا پایان بازی نمی‌تواند پیام بفرستد.');
            if($ctx['night']){
                if($ctx['role']==='mafia' && $ctx['enabled'] && $ctx['alive']){$scope='mafia';$mafiaSession=$ctx['session_id'];}
                else throw new RuntimeException('در شب فقط اعضای مافیا می‌توانند در چت مخفی پیام بدهند.');
            }
        }
        $message = ai_moderate_text(filter_bad_words(clean_text($message,500)));
        if ($message === '') throw new RuntimeException('پیام خالی است.');
        $stmt = db()->prepare('INSERT INTO room_messages(room_id,user_id,message,scope,mafia_session_id,is_deleted,created_at) VALUES(?,?,?,?,?,0,NOW())');
        $stmt->execute([$roomId,$userId,$message,$scope,$mafiaSession]);
        $messageId=(int)db()->lastInsertId();
        db()->prepare('UPDATE room_members SET last_seen_at=NOW() WHERE room_id=? AND user_id=? AND left_at IS NULL')->execute([$roomId,$userId]);
        return $messageId;
    }

    public function roomMessages(int $roomId, int $viewerId, int $after = 0, ?array $verifiedRoom = null, ?array $verifiedGame = null): array
    {
        // When called by live_state.php the user membership and game view have
        // already been verified, so do not repeat the same membership/session queries.
        if ($verifiedRoom === null) {
            (new RoomService())->requireMember($roomId,$viewerId);
            $room=(new RoomService())->find($roomId);
        } else {
            $room=$verifiedRoom;
        }
        $allowMafia=false;$mafiaSession=0;
        if(($room['game_slug']??'')==='mafia'){
            if ($verifiedGame !== null) {
                $mafiaSession=(int)($verifiedGame['session_id']??0);
                $allowMafia=($verifiedGame['active']??false)===true
                    && ($verifiedGame['status']??'')==='active'
                    && ($verifiedGame['state']['private_role']??'')==='mafia';
            } else {
                $ctx=$this->mafiaContext($roomId,$viewerId);
                $allowMafia=($ctx['role']??'')==='mafia';$mafiaSession=(int)($ctx['session_id']??0);
            }
        }
        $sql='SELECT m.id,m.message,m.scope,m.created_at,u.id user_id,u.display_name,u.avatar_path,rm.room_role FROM room_messages m JOIN users u ON u.id=m.user_id LEFT JOIN room_members rm ON rm.room_id=m.room_id AND rm.user_id=m.user_id WHERE m.room_id=? AND m.id>? AND m.is_deleted=0 AND (m.scope="room"';
        if($allowMafia&&$mafiaSession>0)$sql.=' OR (m.scope="mafia" AND m.mafia_session_id='.(int)$mafiaSession.')';$sql.=') ORDER BY m.id ASC LIMIT 100';
        $stmt=db()->prepare($sql);$stmt->execute([$roomId,$after]);return $stmt->fetchAll();
    }

    public function sendPrivate(int $sender, int $receiver, string $message): int
    {
        if ($sender === $receiver) throw new RuntimeException('گیرنده نامعتبر است.');
        if (!throttle('private_chat', 12, 20,$sender)) throw new RuntimeException('پیام‌ها را کمی آهسته‌تر ارسال کنید.');
        $social=new SocialService();if(!$social->isFriend($sender,$receiver))throw new RuntimeException('پیام خصوصی فقط بین دوستان فعال است.');if(users_blocked($sender,$receiver))throw new RuntimeException('ارسال پیام بین این دو کاربر مسدود است.');
        $message = ai_moderate_text(filter_bad_words(clean_text($message,1000)));
        if ($message === '') throw new RuntimeException('پیام خالی است.');
        $stmt = db()->prepare('INSERT INTO private_messages(sender_user_id,receiver_user_id,message,is_read,created_at) VALUES(?,?,?,0,NOW())');
        $stmt->execute([$sender,$receiver,$message]);
        return (int)db()->lastInsertId();
    }

    public function conversation(int $a, int $b, int $after = 0): array
    {
        if(!(new SocialService())->isFriend($a,$b))throw new RuntimeException('گفت‌وگوی خصوصی فقط بین دوستان فعال است.');
        if(users_blocked($a,$b))throw new RuntimeException('این گفتگو مسدود شده است.');
        $after=max(0,$after);
        $stmt = db()->prepare('SELECT pm.id,pm.sender_user_id,pm.receiver_user_id,pm.message,pm.is_read,pm.created_at,u.display_name,u.avatar_path FROM private_messages pm JOIN users u ON u.id=pm.sender_user_id WHERE pm.id>? AND ((sender_user_id=? AND receiver_user_id=?) OR (sender_user_id=? AND receiver_user_id=?)) ORDER BY pm.id ASC LIMIT 150');
        $stmt->execute([$after,$a,$b,$b,$a]);
        $messages=$stmt->fetchAll();
        $unread=array_values(array_map(static fn($row)=>(int)$row['id'],array_filter($messages,static fn($row)=>(int)$row['receiver_user_id']===$a && (int)$row['is_read']===0)));
        if($unread){$marks=implode(',',array_fill(0,count($unread),'?'));$read=db()->prepare('UPDATE private_messages SET is_read=1 WHERE receiver_user_id=? AND id IN ('.$marks.')');$read->execute(array_merge([$a],$unread));foreach($messages as &$message){if(in_array((int)$message['id'],$unread,true))$message['is_read']=1;}unset($message);}
        return $messages;
    }
}
