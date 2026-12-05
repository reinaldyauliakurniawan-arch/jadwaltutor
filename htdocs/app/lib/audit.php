<?php
defined('APP') || exit;

const AUDIT_GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

/** Pelaku aksi saat ini; diisi auth.php (login) atau test. */
function audit_actor(?array $set = null): ?array
{
    static $actor = null;
    if ($set !== null) {
        $actor = $set;
    }
    return $actor;
}

/** JSON dengan kunci terurut, supaya hash sama setelah MySQL menormalkan kolom JSON. */
function canonical_json(?array $v): string
{
    if ($v === null) {
        return '';
    }
    $sort = function ($x) use (&$sort) {
        if (!is_array($x)) {
            return $x;
        }
        if (!array_is_list($x)) {
            ksort($x, SORT_STRING);
        }
        return array_map($sort, $x);
    };
    return json_encode($sort($v), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
}

function audit_hash(string $prev, string $createdAt, mixed $userId, string $action, string $entityType, mixed $entityId, string $summary, string $changesJson): string
{
    return hash('sha256', implode('|', [$prev, $createdAt, (string) $userId, $action, $entityType, (string) $entityId, $summary, $changesJson]));
}

/**
 * Satu-satunya penulis audit_logs. Selalu dalam transaksi yang sama dengan perubahannya.
 * $before/$after hanya berisi kolom yang berubah.
 */
function audit(string $action, string $entityType, ?string $entityId, string $summary, ?array $before, ?array $after, ?int $subjectTutorId): void
{
    tx(function () use ($action, $entityType, $entityId, $summary, $before, $after, $subjectTutorId) {
        $actor = audit_actor();
        $changes = ($before === null && $after === null) ? null : ['before' => $before, 'after' => $after];
        $json = canonical_json($changes);
        $summary = mb_substr($summary, 0, 255);
        $prev = val('SELECT hash FROM audit_logs ORDER BY id DESC LIMIT 1 FOR UPDATE') ?? AUDIT_GENESIS;
        $createdAt = date('Y-m-d H:i:s') . sprintf('.%03d', (int) (fmod(microtime(true), 1) * 1000));
        $userId = $actor['id'] ?? null;
        insert('audit_logs', [
            'user_id' => $userId,
            'user_name' => $actor['name'] ?? 'Sistem',
            'user_role' => $actor['role'] ?? '-',
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'subject_tutor_id' => $subjectTutorId,
            'summary' => $summary,
            'changes' => $changes === null ? null : $json,
            'ip' => substr($_SERVER['REMOTE_ADDR'] ?? 'cli', 0, 45),
            'user_agent' => substr($_SERVER['HTTP_USER_AGENT'] ?? 'cli', 0, 255),
            'prev_hash' => $prev,
            'hash' => audit_hash($prev, $createdAt, $userId, $action, $entityType, $entityId, $summary, $json),
            'created_at' => $createdAt,
        ]);
    });
}

/** Hanya kolom yang berbeda: [before, after]. */
function diff_cols(array $old, array $new): array
{
    $b = $a = [];
    foreach ($new as $k => $v) {
        if ((string) ($old[$k] ?? '') !== (string) ($v ?? '')) {
            $b[$k] = $old[$k] ?? null;
            $a[$k] = $v;
        }
    }
    return [$b, $a];
}

/** Hitung ulang rantai hash. Mengembalikan [jumlah entri, id pertama yang rusak atau null]. */
function audit_verify(): array
{
    $prev = AUDIT_GENESIS;
    $count = 0;
    $lastId = 0;
    do {
        $batch = rows('SELECT id, user_id, action, entity_type, entity_id, summary, changes, prev_hash, hash, created_at FROM audit_logs WHERE id > ? ORDER BY id LIMIT 2000', [$lastId]);
        foreach ($batch as $r) {
            $json = $r['changes'] === null ? '' : canonical_json(json_decode($r['changes'], true));
            $calc = audit_hash($prev, $r['created_at'], $r['user_id'], $r['action'], $r['entity_type'], $r['entity_id'], $r['summary'], $json);
            if ($r['prev_hash'] !== $prev || $r['hash'] !== $calc) {
                return [$count, (int) $r['id']];
            }
            $prev = $r['hash'];
            $lastId = (int) $r['id'];
            $count++;
        }
    } while ($batch);
    return [$count, null];
}
