<?php
use Wwm\Controllers\Admin\AdminSalesController;
use Wwm\Models\Payment;

/** @var list<array<string, mixed>> $sales */
/** @var array<string, string> $courseTitles */
/** @var list<array{slug: string, title: string}> $courseOptions */
/** @var array<string, string> $query */
/** @var array{paid_count: int, refunded_count: int, totals: list<string>} $summary */

$sales = is_array($sales ?? null) ? $sales : [];
$courseTitles = is_array($courseTitles ?? null) ? $courseTitles : [];
$courseOptions = is_array($courseOptions ?? null) ? $courseOptions : [];
$query = is_array($query ?? null) ? $query : AdminSalesController::queryFromRequest();
$summary = is_array($summary ?? null) ? $summary : ['paid_count' => 0, 'refunded_count' => 0, 'totals' => []];
$linkParams = AdminSalesController::linkParams($query);

$formatPaid = static function (string $utc): string {
    $utc = trim($utc);
    if ($utc === '') {
        return '—';
    }
    try {
        $dt = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    } catch (Throwable) {
        return $utc;
    }

    return $dt->format('M j, Y H:i');
};

$sortHref = static function (string $column) use ($query, $linkParams): string {
    $params = $linkParams;
    $params['sort'] = $column;
    $current = (string)($query['sort'] ?? 'date');
    $dir = (string)($query['dir'] ?? 'desc');
    if ($current === $column) {
        $params['dir'] = $dir === 'asc' ? 'desc' : 'asc';
    } else {
        $params['dir'] = $column === 'student' || $column === 'course' ? 'asc' : 'desc';
    }

    return '/admin/sales?' . http_build_query($params);
};
$sortMark = static function (string $column) use ($query): string {
    if ((string)($query['sort'] ?? 'date') !== $column) {
        return '';
    }

    return (string)($query['dir'] ?? 'desc') === 'asc' ? ' ↑' : ' ↓';
};
$filtersOn = $linkParams !== [] && (
    ($query['q'] ?? '') !== ''
    || ($query['paid_from'] ?? '') !== ''
    || ($query['paid_to'] ?? '') !== ''
    || ($query['course'] ?? '') !== ''
    || ($query['source'] ?? '') !== ''
    || ($query['status'] ?? '') !== ''
);
?>
<div class="admin-topbar">
  <div>
    <p class="badge badge-admin">Administrator</p>
    <h1 class="page-title page-title-sm">Sales</h1>
  </div>
</div>

<div class="admin-stats">
  <div class="admin-stat-card">
    <span class="admin-stat-label">Paid</span>
    <strong class="admin-stat-value"><?= (int)($summary['paid_count'] ?? 0) ?></strong>
  </div>
  <div class="admin-stat-card">
    <span class="admin-stat-label">Refunded</span>
    <strong class="admin-stat-value"><?= (int)($summary['refunded_count'] ?? 0) ?></strong>
  </div>
  <div class="admin-stat-card">
    <span class="admin-stat-label">Total (paid, refunds excluded)</span>
    <strong class="admin-stat-value" style="font-size:1.05rem"><?= ($summary['totals'] ?? []) === [] ? '—' : wwm_escape(implode(' · ', $summary['totals'])) ?></strong>
  </div>
</div>

<details class="admin-card admin-expander admin-filter-panel" id="sales-filters"<?= $filtersOn ? ' open' : '' ?>>
  <summary class="admin-expander-summary">
    <span class="admin-expander-summary-text">
      <h2>Filter sales</h2>
      <span class="field-hint">Dates are UTC calendar days and include the whole day.</span>
    </span>
    <span class="admin-expander-chevron" aria-hidden="true">▼</span>
  </summary>
  <div class="admin-expander-body">
    <form method="get" action="/admin/sales" class="admin-filter-form">
      <div class="admin-filter-grid">
        <label class="field">
          <span>Search</span>
          <input type="search" name="q" value="<?= wwm_escape((string)($query['q'] ?? '')) ?>" placeholder="Name, email, or order ID" autocomplete="off">
        </label>
        <label class="field">
          <span>Paid from (UTC)</span>
          <input type="date" name="paid_from" value="<?= wwm_escape((string)($query['paid_from'] ?? '')) ?>">
        </label>
        <label class="field">
          <span>Paid to (UTC)</span>
          <input type="date" name="paid_to" value="<?= wwm_escape((string)($query['paid_to'] ?? '')) ?>">
        </label>
        <label class="field">
          <span>Course</span>
          <select name="course">
            <option value="">Any course</option>
            <?php foreach ($courseOptions as $course): ?>
              <option value="<?= wwm_escape($course['slug']) ?>"<?= (string)($query['course'] ?? '') === $course['slug'] ? ' selected' : '' ?>><?= wwm_escape($course['title']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">
          <span>Source</span>
          <select name="source">
            <?php foreach (AdminSalesController::SOURCE_OPTIONS as $value => $label): ?>
              <option value="<?= wwm_escape($value) ?>"<?= (string)($query['source'] ?? '') === $value ? ' selected' : '' ?>><?= wwm_escape($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">
          <span>Status</span>
          <select name="status">
            <?php foreach (AdminSalesController::STATUS_OPTIONS as $value => $label): ?>
              <option value="<?= wwm_escape($value) ?>"<?= (string)($query['status'] ?? '') === $value ? ' selected' : '' ?>><?= wwm_escape($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
      <div class="admin-filter-actions">
        <button type="submit" class="btn btn-primary btn-sm">Apply filters</button>
        <a href="/admin/sales" class="btn btn-ghost btn-sm">Clear all</a>
      </div>
    </form>
  </div>
</details>

<div class="admin-card">
  <table class="admin-table">
    <thead>
      <tr>
        <th class="admin-sort-th"><a href="<?= wwm_escape($sortHref('date')) ?>">Paid date (UTC)<?= $sortMark('date') ?></a></th>
        <th class="admin-sort-th"><a href="<?= wwm_escape($sortHref('student')) ?>">Student<?= $sortMark('student') ?></a></th>
        <th class="admin-sort-th"><a href="<?= wwm_escape($sortHref('course')) ?>">Course<?= $sortMark('course') ?></a></th>
        <th class="admin-sort-th"><a href="<?= wwm_escape($sortHref('amount')) ?>">Amount<?= $sortMark('amount') ?></a></th>
        <th>Order ID</th>
        <th>Source</th>
        <th>UTM</th>
        <th>Status</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($sales === []): ?>
        <tr><td colspan="8" style="color:var(--mute)">No sales found.</td></tr>
      <?php endif; ?>
      <?php foreach ($sales as $row): ?>
        <?php
          $userId = (int)($row['user_id'] ?? 0);
          $name = trim((string)($row['student_name'] ?? ''));
          $email = (string)($row['student_email'] ?? '');
          $slug = (string)($row['course_slug'] ?? '');
          $amount = Payment::amountDisplayLines($row);
          $refunded = Payment::isRefunded($row);
          $utmSource = trim((string)($row['utm_source'] ?? ''));
          $utmCampaign = trim((string)($row['utm_campaign'] ?? ''));
          $utm = $utmSource;
          if ($utmCampaign !== '') {
              $utm = $utm === '' ? $utmCampaign : $utm . ' / ' . $utmCampaign;
          }
        ?>
        <tr>
          <td class="admin-meta-cell"><?= wwm_escape($formatPaid((string)($row['paid_utc'] ?? ''))) ?></td>
          <td>
            <a href="/admin/students/<?= $userId ?>" class="admin-student-link"><strong><?= wwm_escape($name !== '' ? $name : $email) ?></strong></a><br>
            <span style="color:var(--mute);font-size:0.85rem"><?= wwm_escape($email) ?></span>
          </td>
          <td><?= wwm_escape($courseTitles[$slug] ?? $slug) ?></td>
          <td>
            <?= wwm_escape($amount['primary']) ?><?= !empty($amount['estimated']) ? ' est.' : '' ?>
            <?php if ($amount['secondary'] !== null): ?>
              <br><span style="color:var(--mute);font-size:0.85rem"><?= wwm_escape($amount['secondary']) ?></span>
            <?php endif; ?>
          </td>
          <td class="admin-meta-cell"><?= wwm_escape((string)($row['avo_account_id'] ?? '')) ?></td>
          <td class="admin-meta-cell"><?= wwm_escape((string)($row['source'] ?? '')) ?></td>
          <td class="admin-meta-cell"><?= $utm === '' ? '—' : wwm_escape($utm) ?></td>
          <td><span class="badge <?= $refunded ? 'badge-draft' : 'badge-paid' ?>" style="margin:0"><?= $refunded ? 'Refunded' : 'Paid' ?></span></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <?php if (($totalPages ?? 1) > 1): ?>
    <?php
      $currentPage = (int)($page ?? 1);
      $pageUrl = static function (int $p) use ($linkParams): string {
          $params = $linkParams;
          $params['page'] = $p;

          return '/admin/sales?' . http_build_query($params);
      };
    ?>
    <div class="admin-pagination">
      <?php if ($currentPage > 1): ?>
        <a href="<?= wwm_escape($pageUrl($currentPage - 1)) ?>" class="btn btn-ghost btn-sm">← Prev</a>
      <?php endif; ?>
      <span class="field-hint">Page <?= $currentPage ?> of <?= (int)$totalPages ?></span>
      <?php if ($currentPage < (int)$totalPages): ?>
        <a href="<?= wwm_escape($pageUrl($currentPage + 1)) ?>" class="btn btn-ghost btn-sm">Next →</a>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>
