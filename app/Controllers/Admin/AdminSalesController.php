<?php
declare(strict_types=1);

namespace Wwm\Controllers\Admin;

use Wwm\Auth\Session;
use Wwm\Models\Payment;
use Wwm\Models\User;
use Wwm\Services\CourseCatalog;

final class AdminSalesController
{
    private const PER_PAGE = 50;

    /** @var array<string, string> */
    public const SOURCE_OPTIONS = [
        '' => 'All sources',
        'avo' => 'AVO',
        'tilda' => 'Tilda',
        'avo-backfill' => 'AVO backfill',
        'access-backfill' => 'Access backfill',
    ];

    /** @var array<string, string> */
    public const STATUS_OPTIONS = [
        '' => 'All',
        'paid' => 'Paid only',
        'refunded' => 'Refunded only',
    ];

    public function index(): void
    {
        $adminId = Session::requireAdminStudents();
        $pdo = wwm_pdo();
        $user = User::findById($pdo, $adminId);
        $query = self::queryFromRequest();
        $where = self::where($query);
        $total = self::countRows($pdo, $where);
        $totalPages = max(1, (int)ceil($total / self::PER_PAGE));
        $page = min(max(1, (int)($_GET['page'] ?? 1)), $totalPages);
        $offset = ($page - 1) * self::PER_PAGE;

        $event = Payment::sqlEventAt('p');
        $stmt = $pdo->prepare(
            'SELECT p.*, u.name AS student_name, u.email AS student_email, ' . $event . ' AS paid_utc
             FROM payments p
             INNER JOIN users u ON u.id = p.user_id
             WHERE ' . $where['sql'] . '
             ' . self::orderBy($query) . '
             LIMIT ' . self::PER_PAGE . ' OFFSET ' . $offset
        );
        $stmt->execute($where['params']);
        $rows = $stmt->fetchAll() ?: [];

        $catalog = new CourseCatalog();
        $titles = [];
        foreach ($catalog->all() as $course) {
            $slug = (string)($course['slug'] ?? '');
            if ($slug !== '') {
                $titles[$slug] = (string)($course['title'] ?? $slug);
            }
        }

        wwm_render_admin('sales', [
            'title' => 'Sales — Admin',
            'adminNav' => 'sales',
            'user' => $user,
            'sales' => $rows,
            'courseTitles' => $titles,
            'courseOptions' => self::courseOptions($pdo, $titles),
            'query' => $query,
            'page' => $page,
            'totalPages' => $totalPages,
            'totalSales' => $total,
            'summary' => self::summary($pdo, $where),
        ]);
    }

    /**
     * @return array{
     *   q: string,
     *   paid_from: string,
     *   paid_to: string,
     *   course: string,
     *   source: string,
     *   status: string,
     *   sort: string,
     *   dir: string
     * }
     */
    public static function queryFromRequest(): array
    {
        $sort = (string)($_GET['sort'] ?? 'date');
        if (!in_array($sort, ['date', 'amount', 'course', 'student'], true)) {
            $sort = 'date';
        }
        $dir = (string)($_GET['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $source = (string)($_GET['source'] ?? '');
        if (!array_key_exists($source, self::SOURCE_OPTIONS)) {
            $source = '';
        }
        $status = (string)($_GET['status'] ?? '');
        if (!array_key_exists($status, self::STATUS_OPTIONS)) {
            $status = '';
        }

        return [
            'q' => trim((string)($_GET['q'] ?? '')),
            'paid_from' => self::date((string)($_GET['paid_from'] ?? '')),
            'paid_to' => self::date((string)($_GET['paid_to'] ?? '')),
            'course' => trim((string)($_GET['course'] ?? '')),
            'source' => $source,
            'status' => $status,
            'sort' => $sort,
            'dir' => $dir,
        ];
    }

    /**
     * @param array<string, string> $query
     * @return array<string, string>
     */
    public static function linkParams(array $query): array
    {
        $params = [];
        foreach (['q', 'paid_from', 'paid_to', 'course', 'source', 'status'] as $key) {
            if (($query[$key] ?? '') !== '') {
                $params[$key] = $query[$key];
            }
        }
        if (($query['sort'] ?? 'date') !== 'date') {
            $params['sort'] = $query['sort'];
        }
        if (($query['dir'] ?? 'desc') !== 'desc' || ($query['sort'] ?? 'date') !== 'date') {
            $params['dir'] = $query['dir'];
        }

        return $params;
    }

    /**
     * @param array<string, string> $query
     * @return array{sql: string, params: list<mixed>}
     */
    private static function where(array $query): array
    {
        $parts = ['1=1'];
        $params = [];

        if ($query['q'] !== '') {
            $parts[] = '(u.email LIKE ? OR u.name LIKE ? OR p.avo_account_id LIKE ?)';
            $like = '%' . $query['q'] . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $event = Payment::sqlEventAt('p');
        if ($query['paid_from'] !== '') {
            $parts[] = $event . ' >= datetime(?)';
            $params[] = $query['paid_from'] . 'T00:00:00+00:00';
        }
        if ($query['paid_to'] !== '') {
            $parts[] = $event . ' <= datetime(?)';
            $params[] = $query['paid_to'] . 'T23:59:59+00:00';
        }
        if ($query['course'] !== '') {
            $parts[] = 'p.course_slug = ?';
            $params[] = $query['course'];
        }
        if ($query['source'] !== '') {
            $parts[] = 'p.source = ?';
            $params[] = $query['source'];
        }
        if ($query['status'] === 'paid') {
            $parts[] = '(p.refunded_at IS NULL OR p.refunded_at = \'\')';
        } elseif ($query['status'] === 'refunded') {
            $parts[] = '(p.refunded_at IS NOT NULL AND p.refunded_at != \'\')';
        }

        return ['sql' => implode(' AND ', $parts), 'params' => $params];
    }

    /**
     * @param array{sql: string, params: list<mixed>} $where
     */
    private static function countRows(\PDO $pdo, array $where): int
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM payments p INNER JOIN users u ON u.id = p.user_id WHERE ' . $where['sql']
        );
        $stmt->execute($where['params']);

        return (int)$stmt->fetchColumn();
    }

    /**
     * @param array<string, string> $query
     */
    private static function orderBy(array $query): string
    {
        $dir = $query['dir'] === 'asc' ? 'ASC' : 'DESC';
        $event = Payment::sqlEventAt('p');

        return match ($query['sort']) {
            'amount' => 'ORDER BY (p.amount IS NULL AND p.amount_original IS NULL) ASC, COALESCE(p.amount, p.amount_original) ' . $dir . ', p.id DESC',
            'course' => 'ORDER BY p.course_slug ' . $dir . ', p.id DESC',
            'student' => 'ORDER BY LOWER(COALESCE(NULLIF(TRIM(u.name), \'\'), u.email)) ' . $dir . ', p.id DESC',
            default => 'ORDER BY ' . $event . ' ' . $dir . ', p.id DESC',
        };
    }

    /**
     * @param array{sql: string, params: list<mixed>} $where
     * @return array{paid_count: int, refunded_count: int, totals: list<string>}
     */
    private static function summary(\PDO $pdo, array $where): array
    {
        $stmt = $pdo->prepare(
            'SELECT p.amount, p.currency, p.amount_original, p.currency_original, p.refunded_at
             FROM payments p
             INNER JOIN users u ON u.id = p.user_id
             WHERE ' . $where['sql']
        );
        $stmt->execute($where['params']);
        $paid = 0;
        $refunded = 0;
        $sums = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (Payment::isRefunded($row)) {
                $refunded++;
                continue;
            }
            $paid++;
            $original = self::positive($row['amount_original'] ?? null);
            $originalCode = strtoupper(trim((string)($row['currency_original'] ?? '')));
            if ($original !== null && $originalCode !== '') {
                $sums[$originalCode] = ($sums[$originalCode] ?? 0.0) + $original;
                continue;
            }
            $amount = self::positive($row['amount'] ?? null);
            if ($amount === null) {
                continue;
            }
            $code = strtoupper(trim((string)($row['currency'] ?? '')));
            if ($code === '' || str_starts_with($code, 'ID:')) {
                $code = 'RUB';
            }
            $sums[$code] = ($sums[$code] ?? 0.0) + $amount;
        }
        ksort($sums);
        $totals = [];
        foreach ($sums as $code => $amount) {
            $totals[] = Payment::formatMoney($amount, $code);
        }

        return [
            'paid_count' => $paid,
            'refunded_count' => $refunded,
            'totals' => $totals,
        ];
    }

    /**
     * @param array<string, string> $titles
     * @return list<array{slug: string, title: string}>
     */
    private static function courseOptions(\PDO $pdo, array $titles): array
    {
        $slugs = $pdo->query('SELECT DISTINCT course_slug FROM payments WHERE course_slug != \'\' ORDER BY course_slug')->fetchAll() ?: [];
        $options = [];
        foreach ($slugs as $row) {
            if (!is_array($row)) {
                continue;
            }
            $slug = (string)($row['course_slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            $options[] = ['slug' => $slug, 'title' => $titles[$slug] ?? $slug];
        }
        usort($options, static fn(array $a, array $b): int => strcmp($a['title'], $b['title']));

        return $options;
    }

    private static function date(string $value): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : '';
    }

    private static function positive(mixed $value): ?float
    {
        if (!is_numeric($value)) {
            return null;
        }
        $amount = (float)$value;

        return $amount > 0 ? $amount : null;
    }
}
