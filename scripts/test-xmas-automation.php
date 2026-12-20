<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

use Wwm\Models\EmailAutomation;
use Wwm\Services\AutomationDefinitionValidator;
use Wwm\Services\EmailTemplateCatalog;

$fail = 0;
$ok = static function (bool $cond, string $msg) use (&$fail): void {
    if ($cond) {
        echo "OK  $msg\n";
        return;
    }
    $fail++;
    echo "FAIL $msg\n";
};

$path = WWM_ROOT . '/data/automations/christmas-2026.json';
$def = json_decode((string)file_get_contents($path), true);
$ok(is_array($def), 'definition json');
$issues = is_array($def) ? AutomationDefinitionValidator::issues($def) : ['not array'];
$ok($issues === [], 'definition valid: ' . implode('; ', $issues));
$ok(($def['meta']['entry_mode'] ?? '') === 'manual', 'manual entry');

$until = [];
foreach ($def['nodes'] as $node) {
    if (($node['type'] ?? '') === 'delay') {
        $until[] = (string)($node['until'] ?? '');
    }
}
$ok($until === [
    '2026-12-18T10:00:00-05:00',
    '2026-12-20T10:00:00-05:00',
    '2026-12-22T10:00:00-05:00',
    '2026-12-24T10:00:00-05:00',
], 'four New York send times');

$templates = ['xmas2026_announce', 'xmas2026_reminder', 'xmas2026_two_days', 'xmas2026_last_day'];
foreach ($templates as $id) {
    $meta = EmailTemplateCatalog::find($id);
    $ok(is_array($meta), "template $id exists");
    $draft = \Wwm\Services\EmailTemplateDrafts::draft($id);
    $ok(str_contains($draft['text'], 'https://worldwatercolormasters.art/angus-mcewan'), "$id lists Angus");
    $ok(str_contains($draft['text'], '$30 instead of $60'), "$id has Angus half price");
    $ok(str_contains($draft['text'], 'December 24'), "$id names the last day");
    $ok(str_contains($draft['html'], 'Christmas'), "$id has a Christmas banner");
    $ok(str_contains($draft['html'], '/assets/email/xmas2026/ornaments.jpg'), "$id shows hanging ornaments at the top");
    $ok(str_contains($draft['html'], '/assets/email/xmas2026/trees.jpg'), "$id shows small trees in the footer");
    $ok(!str_contains($draft['html'], 'banner.jpg') && !str_contains($draft['html'], 'garland.jpg'), "$id does not use the heavy pictures");
    $ok(str_contains($draft['html'], 'background:#12352c'), "$id uses the pine Christmas background");
    $ok(!str_contains($draft['html'], '<!-- cover:start -->'), "$id decorations are not stored as a cover row");
    $ok(str_contains($draft['html'], '/assets/email/xmas2026/'), "$id uses the Christmas paintings");
    $ok(substr_count($draft['html'], 'width="120" height="120"') === 6, "$id has six equal squares");
    $ok(str_contains($draft['html'], 'href="https://worldwatercolormasters.art"') && str_contains($draft['html'], 'Go to the sale'), "$id ends with a sale button to the homepage");
    $ok(str_contains($draft['text'], "Go to the sale\nhttps://worldwatercolormasters.art"), "$id plain text links the sale button to the homepage");
    $ok(!str_contains($draft['text'], '{{coupon_code}}') && !str_contains($draft['text'], 'WWM5'), "$id has no coupon code");
    $ok(!str_contains(strtolower($draft['text'] . $draft['html']), 'new york'), "$id does not name New York");
    $ok(!str_contains(strtolower($draft['text'] . $draft['subject']), 'black friday'), "$id is not a Black Friday letter");
}

$sent = \Wwm\Services\EmailTemplateRenderer::render('xmas2026_announce', [
    'name' => 'Anna',
    'cover_url' => '',
    'course_title' => 'Elke Memmler',
]);
$ok(is_string($sent['html']) && str_contains($sent['html'], '/assets/email/xmas2026/ornaments.jpg'), 'sent letter keeps the hanging ornaments');
$ok(is_string($sent['html']) && str_contains($sent['html'], '/assets/email/xmas2026/trees.jpg'), 'sent letter keeps the small trees');

$pdo = wwm_pdo();
$row = EmailAutomation::findBySlug($pdo, 'christmas-2026');
$ok(is_array($row), 'process is seeded');
$ok(is_array($row) && (int)$row['is_active'] === 0, 'process is off');
$ok(is_array($row) && (string)$row['entry_mode'] === 'manual', 'seeded entry is manual');

if ($fail > 0) {
    echo "$fail failed\n";
    exit(1);
}
echo "All Christmas automation checks passed.\n";
