<?php
declare(strict_types=1);

/**
 * Enforces the product rule that one account may participate in one active
 * room at a time. Call this from an existing transaction after the target
 * room has been locked. The caller performs game-specific disconnect repair
 * after commit for the returned room ids.
 */
final class SingleActiveRoomGuard
{
    /** @return list<int> */
    public static function leaveOthers(PDO $pdo, int $userId, int $keepRoomId): array
    {
        if ($userId < 1) return [];
        $stmt=$pdo->prepare(
            'SELECT rm.room_id,r.host_user_id,r.status
             FROM room_members rm
             JOIN rooms r ON r.id=rm.room_id
             WHERE rm.user_id=? AND rm.room_id<>? AND rm.left_at IS NULL
               AND rm.history_deleted_at IS NULL AND r.deleted_at IS NULL
               AND r.status IN("waiting","playing","paused")
             FOR UPDATE'
        );
        $stmt->execute([$userId,$keepRoomId]);
        $rows=$stmt->fetchAll();
        $left=[];
        foreach($rows as $row){
            $roomId=(int)$row['room_id'];
            RoomService::invalidate($roomId);
            $left[]=$roomId;
            $pdo->prepare('UPDATE room_members SET left_at=NOW(),is_ready=0 WHERE room_id=? AND user_id=? AND left_at IS NULL')->execute([$roomId,$userId]);
            if((int)$row['host_user_id']!==$userId){
                $pdo->prepare('UPDATE rooms SET state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([$roomId]);
                continue;
            }

            $candidate=$pdo->prepare(
                'SELECT user_id FROM room_members
                 WHERE room_id=? AND user_id<>? AND left_at IS NULL
                   AND history_deleted_at IS NULL AND room_role IN("assistant","player")
                 ORDER BY FIELD(room_role,"assistant","player"),joined_at,id LIMIT 1 FOR UPDATE'
            );
            $candidate->execute([$roomId,$userId]);
            $next=(int)$candidate->fetchColumn();
            if($next>0){
                $pdo->prepare('UPDATE room_members SET room_role="player" WHERE room_id=? AND room_role="host"')->execute([$roomId]);
                $pdo->prepare('UPDATE rooms SET host_user_id=?,next_host_user_id=NULL,state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([$next,$roomId]);
                $pdo->prepare('UPDATE room_members SET room_role="host",is_ready=0 WHERE room_id=? AND user_id=? AND left_at IS NULL')->execute([$roomId,$next]);
            }else{
                $pdo->prepare('UPDATE game_sessions SET status="cancelled",ended_at=NOW(),updated_at=NOW() WHERE room_id=? AND status IN("active","paused")')->execute([$roomId]);
                $pdo->prepare('UPDATE rooms SET status="closed",is_locked=1,ended_at=NOW(),state_version=state_version+1,updated_at=NOW() WHERE id=?')->execute([$roomId]);
            }
        }
        return $left;
    }
}
