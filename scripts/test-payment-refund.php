<?php
declare(strict_types=1);

/**
 * A refunded payment stays on the student and is left out of revenue.
 *
 *   php scripts/test-payment-refund.php
 */
require dirname(__DIR__) . '/app/bootstrap.php';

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

$live = [
    'amount' => 100.0,
    'amount_original' => 69.3,
    'currency_original' => 'USD',
    'paid_at' => '2026-10-21T05:05:00+00:00',
];
$refunded = $live;
$refunded['refunded_at'] = '2026-11-06T10:00:00+00:00';
$refunded['amount_original'] = 40.0;
$agg = \Wwm\Models\Payment::aggregateRevenue([$live, $refunded]);
ok((int)$agg['payment_count'] === 1, 'refunded payment is not counted');
ok(abs((float)$agg['tilda_total'] - 69.3) < 0.001, 'refunded amount is left out of the total');

$pdo = wwm_pdo();
$email = 'refund-' . bin2hex(random_bytes(3)) . '@example.com';
$userId = \Wwm\Models\User::create($pdo, $email, 'Refund1', 'Buyer');
$account = 'avo-refund-' . bin2hex(random_bytes(3));
\Wwm\Models\Payment::upsert($pdo, [
    'user_id' => $userId,
    'avo_account_id' => $account,
    'course_slug' => 'la-fe',
    'id_goods' => null,
    'amount' => 100.0,
    'currency' => 'RUB',
    'source' => 'avo',
    'ordered_at' => '2026-10-21T05:00:00+00:00',
    'paid_at' => '2026-10-21T05:05:00+00:00',
    'utm_source' => null,
    'utm_medium' => null,
    'utm_campaign' => null,
    'utm_term' => null,
    'utm_content' => null,
    'ad_snapshot' => null,
    'avo_contact_id' => null,
    'amount_original' => 69.3,
    'currency_original' => 'USD',
]);
$rows = \Wwm\Models\Payment::forUser($pdo, $userId);
$paymentId = (int)($rows[0]['id'] ?? 0);
ok($paymentId > 0 && !\Wwm\Models\Payment::isRefunded($rows[0]), 'new payment is not refunded');
ok(\Wwm\Models\Payment::setRefunded($pdo, $paymentId, $userId, true), 'mark refund');
$rows = \Wwm\Models\Payment::forUser($pdo, $userId);
ok(\Wwm\Models\Payment::isRefunded($rows[0]), 'payment is refunded');
ok(!\Wwm\Models\Payment::setRefunded($pdo, $paymentId, $userId + 1, false), 'another student cannot clear the refund');

\Wwm\Models\Payment::upsert($pdo, [
    'user_id' => $userId,
    'avo_account_id' => $account,
    'course_slug' => 'la-fe',
    'id_goods' => null,
    'amount' => 100.0,
    'currency' => 'RUB',
    'source' => 'avo',
    'ordered_at' => '2026-10-21T05:00:00+00:00',
    'paid_at' => '2026-10-21T05:05:00+00:00',
    'utm_source' => null,
    'utm_medium' => null,
    'utm_campaign' => null,
    'utm_term' => null,
    'utm_content' => null,
    'ad_snapshot' => null,
    'avo_contact_id' => null,
    'amount_original' => 69.3,
    'currency_original' => 'USD',
]);
$rows = \Wwm\Models\Payment::forUser($pdo, $userId);
ok(\Wwm\Models\Payment::isRefunded($rows[0]), 'a later payment webhook keeps the refund mark');
ok(\Wwm\Models\Payment::setRefunded($pdo, $paymentId, $userId, false), 'undo refund');
$rows = \Wwm\Models\Payment::forUser($pdo, $userId);
ok(!\Wwm\Models\Payment::isRefunded($rows[0]), 'undo puts the payment back into revenue');

$owned = \Wwm\Models\Payment::findForUser($pdo, $paymentId, $userId);
ok(is_array($owned) && (string)$owned['course_slug'] === 'la-fe', 'refund looks up that student payment');
ok(\Wwm\Models\Payment::findForUser($pdo, $paymentId, $userId + 1) === null, 'another student cannot load the payment');

\Wwm\Models\Access::grant($pdo, $userId, 'la-fe', 'paid', null, 'admin');
\Wwm\Models\Access::grant($pdo, $userId, 'la-fe', 'demo', null, 'admin');
ok(\Wwm\Models\Access::findGrant($pdo, $userId, 'la-fe', 'paid') !== null, 'paid access is present before a refund');
ok(\Wwm\Models\Payment::setRefunded($pdo, $paymentId, $userId, true), 'mark refund while access stays');
ok(\Wwm\Models\Access::findGrant($pdo, $userId, 'la-fe', 'paid') !== null, 'keeping access does not delete the paid grant');
\Wwm\Models\Access::revoke($pdo, $userId, (string)$owned['course_slug'], 'paid');
ok(\Wwm\Models\Access::findGrant($pdo, $userId, 'la-fe', 'paid') === null, 'removing access on refund deletes paid access');
ok(\Wwm\Models\Access::findGrant($pdo, $userId, 'la-fe', 'demo') !== null, 'demo access stays when paid access is removed');

$pdo->prepare('DELETE FROM access WHERE user_id = ?')->execute([$userId]);
$pdo->prepare('DELETE FROM payments WHERE user_id = ?')->execute([$userId]);
$pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);

if ($failed > 0) {
    echo "{$failed} failed\n";
    exit(1);
}
echo "All payment refund checks passed.\n";
