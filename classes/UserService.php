<?php
declare(strict_types=1);

final class UserService
{
    public function find(int $id): ?array
    {
        $stmt = db()->prepare('SELECT * FROM users WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function search(string $query, int $excludeId = 0): array
    {
        $query = '%' . clean_text($query, 60) . '%';
        $stmt = db()->prepare('SELECT id,display_name,username,avatar_path,last_login_at FROM users WHERE id<>? AND status="active" AND (display_name LIKE ? OR username LIKE ?) ORDER BY last_login_at DESC LIMIT 30');
        $stmt->execute([$excludeId, $query, $query]);
        return $stmt->fetchAll();
    }

    public function updateProfile(int $id, array $data, ?array $avatarFile = null): void
    {
        $display = clean_text((string)($data['display_name'] ?? ''), 80);
        if (mb_strlen($display) < 2) throw new RuntimeException('نام نمایشی معتبر نیست.');
        $visibility = in_array($data['record_visibility'] ?? '', ['private','friends','public'], true) ? $data['record_visibility'] : 'friends';
        $avatar = '';
        if ($avatarFile && (($avatarFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE)) {
            $avatar = safe_uploaded_image($avatarFile);
        } else {
            $avatar = avatar_preset_path((string)($data['avatar_preset'] ?? '')) ?? '';
        }
        if ($avatar !== '') {
            db()->prepare('UPDATE users SET display_name=?, record_visibility=?, avatar_path=?, updated_at=NOW() WHERE id=?')->execute([$display,$visibility,$avatar,$id]);
        } else {
            db()->prepare('UPDATE users SET display_name=?, record_visibility=?, updated_at=NOW() WHERE id=?')->execute([$display,$visibility,$id]);
        }
    }

    /**
     * Revokes an account while retaining non-personal game history.
     * Active room ownership is transferred (or the room is closed) before the
     * account is anonymised, so foreign-key references remain valid.
     */
    public function anonymizeAccount(int $id, bool $allowAdministrativeAccount = false): void
    {
        if ($id < 1) throw new RuntimeException('کاربر نامعتبر است.');
        $user = $this->find($id) ?? throw new RuntimeException('کاربر پیدا نشد.');
        if (!$allowAdministrativeAccount && in_array((string)$user['role'], ['admin','super_admin'], true)) {
            throw new RuntimeException('حساب مدیریتی از این مسیر حذف نمی‌شود.');
        }

        $rooms = db()->prepare(
            'SELECT rm.room_id FROM room_members rm JOIN rooms r ON r.id=rm.room_id '
            .'WHERE rm.user_id=? AND rm.left_at IS NULL AND rm.history_deleted_at IS NULL '
            .'AND r.deleted_at IS NULL ORDER BY rm.room_id'
        );
        $rooms->execute([$id]);
        foreach (array_map('intval', $rooms->fetchAll(PDO::FETCH_COLUMN)) as $roomId) {
            try {
                (new RoomService())->leave($roomId, $id);
            } catch (Throwable $error) {
                // leave() may finish its room transaction and only then encounter
                // a defensive game-state repair error. Continue if membership is
                // already inactive; otherwise abort to avoid an orphaned host.
                $check = db()->prepare('SELECT left_at FROM room_members WHERE room_id=? AND user_id=? LIMIT 1');
                $check->execute([$roomId, $id]);
                if (!$check->fetchColumn()) throw $error;
                app_log($error, 'account_delete_room_cleanup');
            }
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT role,status FROM users WHERE id=? FOR UPDATE');
            $lock->execute([$id]);
            $locked = $lock->fetch() ?: throw new RuntimeException('کاربر پیدا نشد.');
            if (!$allowAdministrativeAccount && in_array((string)$locked['role'], ['admin','super_admin'], true)) {
                throw new RuntimeException('حساب مدیریتی از این مسیر حذف نمی‌شود.');
            }
            if ((string)$locked['status'] === 'deleted') {
                $pdo->commit();
                return;
            }

            $pdo->prepare('DELETE FROM private_messages WHERE sender_user_id=? OR receiver_user_id=?')->execute([$id,$id]);
            $pdo->prepare('DELETE FROM friendships WHERE user_id=? OR friend_user_id=?')->execute([$id,$id]);
            $pdo->prepare('DELETE FROM user_blocks WHERE blocker_user_id=? OR blocked_user_id=?')->execute([$id,$id]);
            $pdo->prepare('DELETE FROM notifications WHERE user_id=?')->execute([$id]);
            $pdo->prepare('DELETE FROM account_recovery_codes WHERE user_id=?')->execute([$id]);
            $pdo->prepare('DELETE FROM admin_assignments WHERE user_id=?')->execute([$id]);
            $pdo->prepare('UPDATE room_members SET display_name="کاربر حذف‌شده",ip_address=NULL,user_agent=NULL WHERE user_id=?')->execute([$id]);

            $anonymousUsername = 'deleted_'.$id.'_'.bin2hex(random_bytes(5));
            $pdo->prepare(
                'UPDATE users SET display_name="کاربر حذف‌شده",username=?,password_hash=NULL,'
                .'avatar_path="assets/avatars/v3/robot_orbit.svg",role="user",is_guest=0,status="deleted",'
                .'record_visibility="private",guest_records_visible=0,bio=NULL,must_change_password=0,'
                .'last_login_at=NULL,auth_version=auth_version+1,updated_at=NOW() WHERE id=?'
            )->execute([$anonymousUsername,$id]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    public function canViewRecords(int $viewerId, array $target): bool
    {
        if ($viewerId === (int)$target['id']) return true;
        if (!empty($target['is_guest']) && empty($target['guest_records_visible'])) return false;
        return match ((string)($target['record_visibility'] ?? 'private')) {
            'public' => true,
            'friends' => (new SocialService())->isFriend($viewerId, (int)$target['id']),
            default => false,
        };
    }

    public function stats(int $id): array
    {
        $stmt = db()->prepare('SELECT COUNT(*) games, COALESCE(SUM(score),0) total_score, COALESCE(SUM(is_win),0) wins FROM game_records WHERE user_id=? AND is_deleted=0');
        $stmt->execute([$id]);
        $stats = $stmt->fetch() ?: ['games'=>0,'total_score'=>0,'wins'=>0];
        $stmt = db()->prepare('SELECT COUNT(*) FROM friendships WHERE status="accepted" AND (user_id=? OR friend_user_id=?)');
        $stmt->execute([$id,$id]);
        $stats['friends'] = (int)$stmt->fetchColumn();
        $stmt = db()->prepare('SELECT COUNT(*) FROM room_members WHERE user_id=? AND room_role="spectator"');
        $stmt->execute([$id]);
        $stats['watched'] = (int)$stmt->fetchColumn();
        return $stats;
    }
}
