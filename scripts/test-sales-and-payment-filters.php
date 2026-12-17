<?php
declare(strict_types=1);

/**
 * Legacy paid access becomes a payment row, and payment-period filters combine.
 *
 *   php scripts/test-sales-and-payment-filters.php
 */
require dirname(__DIR__) . '/app/bootstrap.php';

use Wwm\Database;
use Wwm\Services\AdminStudentListFilter;

$failed = 0;

function ok(bool $cond, string $label): void
{
    global $failed;
    if ($cond) {
        echo "[ok] {$label}\n";
        return;
    }
    $failed++;
    echo "[FAIL] {$label}\n";
}

$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wwm-sales-' . bin2hex(random_bytes(4)) . '.sqlite';
$pdo = Database::connect($tmp);
$pdo->exec(<<<'SQL'
CREATE TABLE users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  email TEXT NOT NULL,
  name TEXT DEFAULT '',
  created_at TEXT NOT NULL
);
CREATE TABLE access (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  course_slug TEXT NOT NULL,
  access_type TEXT NOT NULL,
  granted_at TEXT NOT NULL,
  expires_at TEXT,
  source TEXT,
  source_ref TEXT,
  avo_ordered_at TEXT,
  avo_paid_at TEXT
);
CREATE TABLE payments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  avo_account_id TEXT NOT NULL,
  course_slug TEXT NOT NULL,
  amount REAL,
  currency TEXT NOT NULL DEFAULT '',
  source TEXT NOT NULL DEFAULT 'avo',
  ordered_at TEXT,
  paid_at TEXT,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  refunded_at TEXT,
  UNIQUE(avo_account_id, course_slug)
);
SQL);

$insertUser = $pdo->prepare('INSERT INTO users (email, name, created_at) VALUES (?, ?, ?)');
$insertAccess = $pdo->prepare(
    'INSERT INTO access (user_id, course_slug, access_type, granted_at, expires_at, source, source_ref, avo_ordered_at, avo_paid_at)
     VALUES (?, ?, \'paid\', ?, NULL, ?, ?, ?, ?)'
);
$now = '2026-12-01T00:00:00+00:00';

$insertUser->execute(['legacy@example.com', 'Legacy', $now]);
$legacyId = (int)$pdo->lastInsertId();
$insertAccess->execute([$legacyId, 'alvaro', '2026-08-01T00:00:00+00:00', 'avo', 'INV-LEGACY', '2026-08-01T00:00:00+00:00', '2026-08-02T00:00:00+00:00']);

$insertUser->execute(['admin-grant@example.com', 'Admin', $now]);
$adminId = (int)$pdo->lastInsertId();
$insertAccess->execute([$adminId, 'alvaro', '2026-08-01T00:00:00+00:00', 'admin', 'manual', null, null]);

$insertUser->execute(['blank-ref@example.com', 'Blank', $now]);
$blankId = (int)$pdo->lastInsertId();
$insertAccess->execute([$blankId, 'la-fe', '2026-07-01T00:00:00+00:00', 'csv', '', null, null]);

$insertUser->execute(['already@example.com', 'Already', $now]);
$alreadyId = (int)$pdo->lastInsertId();
$pdo->prepare(
    'INSERT INTO payments (user_id, avo_account_id, course_slug, amount, currency, source, paid_at, created_at, updated_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
)->execute([$alreadyId, 'tilda-existing', 'elke-en', 49.5, 'USD', 'tilda', '2026-06-01T00:00:00+00:00', $now, $now]);
$insertAccess->execute([$alreadyId, 'elke-en', '2026-06-01T00:00:00+00:00', 'avo', 'INV-OTHER', '2026-06-01T00:00:00+00:00', '2026-06-01T00:00:00+00:00']);

$inserted = Database::backfillPaymentsFromPaidAccess($pdo);
ok($inserted === 2, 'backfill inserts the two legacy grants');

$legacy = $pdo->query('SELECT * FROM payments WHERE user_id = ' . $legacyId)->fetch();
ok(is_array($legacy) && (string)$legacy['avo_account_id'] === 'INV-LEGACY', 'order id comes from source_ref');
ok(is_array($legacy) && (string)$legacy['source'] === 'access-backfill', 'source is access-backfill');
ok(is_array($legacy) && $legacy['amount'] === null, 'legacy amount stays empty');
ok(is_array($legacy) && (string)$legacy['paid_at'] === '2026-08-02T00:00:00+00:00', 'paid_at prefers avo_paid_at');
ok(is_array($legacy) && (string)$legacy['ordered_at'] === '2026-08-01T00:00:00+00:00', 'ordered_at prefers avo_ordered_at');

$adminPayments = (int)$pdo->query('SELECT COUNT(*) FROM payments WHERE user_id = ' . $adminId)->fetchColumn();
ok($adminPayments === 0, 'admin grants are not sales');

$blank = $pdo->query('SELECT avo_account_id FROM payments WHERE user_id = ' . $blankId)->fetch();
$blankAccessId = (int)$pdo->query(
    'SELECT id FROM access WHERE user_id = ' . $blankId . ' AND course_slug = \'la-fe\''
)->fetchColumn();
ok(is_array($blank) && (string)$blank['avo_account_id'] === 'access:' . $blankAccessId, 'empty source_ref uses access id');

$alreadyRows = $pdo->query('SELECT source FROM payments WHERE user_id = ' . $alreadyId)->fetchAll();
ok(count($alreadyRows) === 1 && (string)$alreadyRows[0]['source'] === 'tilda', 'existing course payment is not duplicated');

$again = Database::backfillPaymentsFromPaidAccess($pdo);
ok($again === 0, 'backfill is idempotent');

$makeBuyer = static function (PDO $pdo, string $email, string $paidAt, bool $refunded = false) use ($now): void {
    $pdo->prepare('INSERT INTO users (email, name, created_at) VALUES (?, ?, ?)')->execute([$email, $email, $now]);
    $userId = (int)$pdo->lastInsertId();
    $pdo->prepare(
        'INSERT INTO payments (user_id, avo_account_id, course_slug, amount, currency, source, paid_at, refunded_at, created_at, updated_at)
         VALUES (?, ?, ?, 10, \'USD\', \'tilda\', ?, ?, ?, ?)'
    )->execute([
        $userId,
        'order-' . $email,
        'angus',
        $paidAt,
        $refunded ? '2026-12-02T00:00:00+00:00' : null,
        $now,
        $now,
    ]);
};

$makeBuyer($pdo, 'sep@example.com', '2026-09-15T10:00:00+00:00');
$makeBuyer($pdo, 'sep-edge@example.com', '2026-09-30T23:00:00+00:00');
$makeBuyer($pdo, 'sep-refund@example.com', '2026-09-01T12:00:00+00:00', true);
$makeBuyer($pdo, 'oct@example.com', '2026-10-15T10:00:00+00:00');
$makeBuyer($pdo, 'dec@example.com', '2026-12-01T10:00:00+00:00');
$makeBuyer($pdo, 'offset@example.com', '2026-09-30T23:30:00-05:00');

$pdo->prepare('INSERT INTO users (email, name, created_at) VALUES (?, ?, ?)')->execute(['both@example.com', 'Both', $now]);
$bothId = (int)$pdo->lastInsertId();
$pay = $pdo->prepare(
    'INSERT INTO payments (user_id, avo_account_id, course_slug, amount, currency, source, paid_at, created_at, updated_at)
     VALUES (?, ?, ?, 10, \'USD\', \'tilda\', ?, ?, ?)'
);
$pay->execute([$bothId, 'both-sep', 'angus', '2026-09-15T10:00:00+00:00', $now, $now]);
$pay->execute([$bothId, 'both-oct', 'la-fe', '2026-10-05T10:00:00+00:00', $now, $now]);

$filter = AdminStudentListFilter::fromArray([
    'paid_to' => '2026-09-30',
    'not_paid_from' => '2026-10-01',
    'not_paid_to' => '2026-11-30',
]);
$where = $filter->sqlWhere();
$stmt = $pdo->prepare('SELECT u.email FROM users u WHERE ' . $where['where'] . ' ORDER BY u.email');
$stmt->execute($where['params']);
$emails = array_map(static fn(array $row): string => (string)$row['email'], $stmt->fetchAll() ?: []);
sort($emails);
ok($emails === [
    'already@example.com',
    'blank-ref@example.com',
    'legacy@example.com',
    'sep-edge@example.com',
    'sep-refund@example.com',
    'sep@example.com',
], 'period filter keeps pre-October buyers without an Oct–Nov payment');

$round = AdminStudentListFilter::fromBroadcastSource([
    'bf_paid_from' => '2026-01-02',
    'bf_paid_to' => '2026-09-30',
    'bf_not_paid_from' => '2026-10-01',
    'bf_not_paid_to' => '2026-11-30',
    'paid_from' => '1999-01-01',
]);
$stored = $round->toStorageArray();
$restored = AdminStudentListFilter::fromArray($stored);
$params = $restored->queryParams();
ok($params['paid_from'] === '2026-01-02', 'bf_paid_from wins and survives storage');
ok($params['paid_to'] === '2026-09-30', 'paid_to round-trips');
ok($params['not_paid_from'] === '2026-10-01', 'not_paid_from round-trips');
ok($params['not_paid_to'] === '2026-11-30', 'not_paid_to round-trips');

$fallback = AdminStudentListFilter::fromBroadcastSource(['paid_from' => '2026-03-04']);
ok($fallback->paidFrom === '2026-03-04', 'unprefixed paid_from is the fallback');
ok(AdminStudentListFilter::fromArray(['paid_to' => '2026-9-30'])->paidTo === '', 'dates must be YYYY-MM-DD');

$pdo = null;
@unlink($tmp);

if ($failed > 0) {
    echo $failed . " failed\n";
    exit(1);
}
echo "All sales and payment-filter checks passed.\n";
