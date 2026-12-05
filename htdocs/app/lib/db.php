<?php
defined('APP') || exit;

/** Pelanggaran aturan bisnis; membatalkan transaksi dan membawa semua pesan error. */
class Invalid extends Exception
{
    /** @param list<array{field:string,msg:string}>|list<string> $errors */
    public function __construct(public array $errors)
    {
        parent::__construct('invalid');
    }
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        $pdo->exec("SET time_zone = '+07:00'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute(array_values($params));
    return $st;
}

function rows(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function row(string $sql, array $params = []): ?array
{
    return q($sql, $params)->fetch() ?: null;
}

function val(string $sql, array $params = []): mixed
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

/** Placeholder "?,?,?" untuk klausa IN; daftar kosong diganti NULL supaya tidak cocok apa pun. */
function in_list(array $values): string
{
    return $values ? implode(',', array_fill(0, count($values), '?')) : 'NULL';
}

/** Jalankan $fn dalam satu transaksi; transaksi bersarang ikut transaksi luar. */
function tx(callable $fn): mixed
{
    $db = db();
    if ($db->inTransaction()) {
        return $fn($db);
    }
    $db->beginTransaction();
    try {
        $result = $fn($db);
        $db->commit();
        return $result;
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

function is_duplicate_key(PDOException $e): bool
{
    return ($e->errorInfo[1] ?? null) === 1062;
}

function insert(string $table, array $data): int
{
    $cols = array_keys($data);
    q('INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . in_list($cols) . ')', $data);
    return (int) db()->lastInsertId();
}
