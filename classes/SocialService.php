<?php
declare(strict_types=1);

final class SocialService
{
    public function request(int $from, int $to): void
    {
        if ($from === $to) throw new RuntimeException('درخواست نامعتبر است.');if(!throttle('friend_request',8,3600,$from))throw new RuntimeException('تعداد درخواست دوستی بیش از حد است.');if(users_blocked($from,$to))throw new RuntimeException('امکان ارسال درخواست به این کاربر وجود ندارد.');
        $stmt = db()->prepare('SELECT id,status FROM friendships WHERE (user_id=? AND friend_user_id=?) OR (user_id=? AND friend_user_id=?) LIMIT 1');
        $stmt->execute([$from,$to,$to,$from]);
        if ($stmt->fetch()) throw new RuntimeException('قبلاً درخواست یا رابطه دوستی ثبت شده است.');
        db()->prepare('INSERT INTO friendships(user_id,friend_user_id,status,created_at,updated_at) VALUES(?,?,"pending",NOW(),NOW())')->execute([$from,$to]);
    }

    public function respond(int $friendshipId, int $userId, string $status): void
    {
        if (!in_array($status,['accepted','rejected','blocked'],true)) throw new RuntimeException('وضعیت نامعتبر است.');
        $stmt = db()->prepare('UPDATE friendships SET status=?,updated_at=NOW() WHERE id=? AND friend_user_id=?');
        $stmt->execute([$status,$friendshipId,$userId]);
        if (!$stmt->rowCount()) throw new RuntimeException('درخواست پیدا نشد.');
    }

    public function friends(int $userId): array
    {
        $stmt = db()->prepare('SELECT f.id friendship_id,u.id,u.display_name,u.username,u.avatar_path,u.last_login_at FROM friendships f JOIN users u ON u.id=IF(f.user_id=?,f.friend_user_id,f.user_id) WHERE f.status="accepted" AND (f.user_id=? OR f.friend_user_id=?) ORDER BY u.last_login_at DESC');
        $stmt->execute([$userId,$userId,$userId]);
        return $stmt->fetchAll();
    }

    public function pending(int $userId): array
    {
        $stmt = db()->prepare('SELECT f.id friendship_id,u.id,u.display_name,u.username,u.avatar_path FROM friendships f JOIN users u ON u.id=f.user_id WHERE f.friend_user_id=? AND f.status="pending" ORDER BY f.id DESC');
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public function block(int $actor,int $target): void
    {
        if($actor===$target)throw new RuntimeException('درخواست نامعتبر است.');db()->prepare('INSERT IGNORE INTO user_blocks(blocker_user_id,blocked_user_id,created_at) VALUES(?,?,NOW())')->execute([$actor,$target]);db()->prepare('UPDATE friendships SET status="blocked",updated_at=NOW() WHERE (user_id=? AND friend_user_id=?) OR (user_id=? AND friend_user_id=?)')->execute([$actor,$target,$target,$actor]);
    }

    public function unblock(int $actor,int $target): void{db()->prepare('DELETE FROM user_blocks WHERE blocker_user_id=? AND blocked_user_id=?')->execute([$actor,$target]);}

    public function isFriend(int $firstUserId, int $secondUserId): bool
    {
        if ($firstUserId === $secondUserId) return true;
        $stmt = db()->prepare('SELECT 1 FROM friendships WHERE status="accepted" AND ((user_id=? AND friend_user_id=?) OR (user_id=? AND friend_user_id=?)) LIMIT 1');
        $stmt->execute([$firstUserId,$secondUserId,$secondUserId,$firstUserId]);
        return (bool)$stmt->fetchColumn();
    }
}
