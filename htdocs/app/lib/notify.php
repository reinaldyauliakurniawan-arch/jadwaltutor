<?php
defined('APP') || exit;

/** Kirim notifikasi dalam app ke beberapa user (duplikat & pelaku sendiri dibuang). */
function notify(array $userIds, string $title, string $body, ?string $url = null): void
{
    $self = audit_actor()['id'] ?? null;
    foreach (array_unique(array_filter($userIds)) as $uid) {
        if ((int) $uid === (int) $self) {
            continue;
        }
        insert('notifications', ['user_id' => $uid, 'title' => mb_substr($title, 0, 150), 'body' => mb_substr($body, 0, 500), 'url' => $url]);
    }
}

function admin_user_ids(): array
{
    return array_column(rows("SELECT id FROM users WHERE role = 'admin' AND is_active = 1"), 'id');
}

function tutor_user_id(?int $tutorId): ?int
{
    return $tutorId ? (int) val('SELECT user_id FROM tutors WHERE id = ?', [$tutorId]) : null;
}

/**
 * Aturan 6.8 untuk booking/Libur/Postpone: tutor bertindak -> semua admin;
 * admin bertindak atas seorang tutor -> tutor itu.
 */
function notify_booking_event(array $actor, ?int $tutorId, string $title, string $body, string $url): void
{
    if ($actor['role'] === 'tutor') {
        notify(admin_user_ids(), $title, $body, $url);
    } elseif ($tutorId) {
        notify([tutor_user_id($tutorId)], $title, $body, $url);
    }
}

function unread_count(int $userId): int
{
    return (int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$userId]);
}
