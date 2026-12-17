<?php
declare(strict_types=1);

namespace Wwm;

use PDO;

final class Database
{
    public const SCHEMA_VERSION = 36;

    public static function connect(string $path): PDO
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA busy_timeout = 5000');

        return $pdo;
    }

    public static function migrateIfNeeded(PDO $pdo): void
    {
        if (self::installedSchemaVersion($pdo) < self::SCHEMA_VERSION) {
            self::migrate($pdo);
        }
        self::persistSchemaVersion($pdo);
        self::seedPostPurchaseCrossSellAutomation($pdo);
        self::seedBlackFriday2026Automation($pdo);
        self::seedBlackFriday2026Buyers($pdo);
        self::seedChristmas2026Automation($pdo);
        self::ensureAutomationMailColumns($pdo);
        self::backfillAutomationMailLinksOnce($pdo);
        self::syncElkeDemoAutomationDefinitionIfNewer($pdo);
        self::seedElkeDemoV2Automation($pdo);
        self::dropPaidTemplateThatIncludesPassword($pdo);
    }

    /** Schema marker in SQLite survives FTP deploy (unlike data/.schema_version on some hosts). */
    public static function installedSchemaVersion(PDO $pdo): int
    {
        $versionFile = WWM_ROOT . '/data/.schema_version';
        $fromFile = is_readable($versionFile) ? (int)trim((string)file_get_contents($versionFile)) : 0;
        $fromDb = (int)$pdo->query('PRAGMA user_version')->fetchColumn();

        return max($fromFile, $fromDb);
    }

    public static function persistSchemaVersion(PDO $pdo): void
    {
        $target = self::SCHEMA_VERSION;
        if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() < $target) {
            $pdo->exec('PRAGMA user_version = ' . $target);
        }
        $versionFile = WWM_ROOT . '/data/.schema_version';
        if (!is_readable($versionFile) || (int)trim((string)file_get_contents($versionFile)) < $target) {
            @file_put_contents($versionFile, (string)$target);
        }
    }

    public static function migrate(PDO $pdo): void
    {
        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  email TEXT NOT NULL UNIQUE COLLATE NOCASE,
  password_hash TEXT,
  name TEXT DEFAULT '',
  created_at TEXT NOT NULL,
  last_login_at TEXT
);

CREATE TABLE IF NOT EXISTS access (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  course_slug TEXT NOT NULL,
  access_type TEXT NOT NULL CHECK (access_type IN ('demo', 'paid')),
  granted_at TEXT NOT NULL,
  expires_at TEXT,
  source TEXT,
  source_ref TEXT,
  UNIQUE(user_id, course_slug, access_type)
);

CREATE INDEX IF NOT EXISTS idx_access_user ON access(user_id);
CREATE INDEX IF NOT EXISTS idx_access_expires ON access(expires_at);

CREATE TABLE IF NOT EXISTS password_resets (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  token_hash TEXT NOT NULL UNIQUE,
  expires_at TEXT NOT NULL,
  used_at TEXT
);

CREATE TABLE IF NOT EXISTS processed_events (
  event_key TEXT PRIMARY KEY,
  payload TEXT,
  created_at TEXT NOT NULL
);
SQL);

        self::ensureColumn($pdo, 'users', 'is_admin', 'INTEGER NOT NULL DEFAULT 0');
        self::ensureColumn($pdo, 'users', 'admin_super', 'INTEGER NOT NULL DEFAULT 0');
        self::ensureColumn($pdo, 'users', 'admin_students', 'INTEGER NOT NULL DEFAULT 0');
        self::ensureColumn($pdo, 'users', 'admin_courses', 'INTEGER NOT NULL DEFAULT 0');
        $pdo->exec(
            'UPDATE users SET admin_students = 1, admin_courses = 1
             WHERE is_admin = 1 AND admin_super = 0 AND admin_students = 0 AND admin_courses = 0'
        );
        self::ensureColumn($pdo, 'users', 'signup_ip', 'TEXT');
        self::ensureColumn($pdo, 'users', 'signup_country', 'TEXT');
        self::ensureColumn($pdo, 'users', 'signup_city', 'TEXT');
        self::ensureColumn($pdo, 'users', 'utm_source', 'TEXT');
        self::ensureColumn($pdo, 'users', 'utm_medium', 'TEXT');
        self::ensureColumn($pdo, 'users', 'utm_campaign', 'TEXT');
        self::ensureColumn($pdo, 'users', 'utm_term', 'TEXT');
        self::ensureColumn($pdo, 'users', 'utm_content', 'TEXT');
        self::ensureColumn($pdo, 'users', 'last_ip', 'TEXT');
        self::ensureColumn($pdo, 'users', 'last_country', 'TEXT');
        self::ensureColumn($pdo, 'users', 'last_city', 'TEXT');
        self::ensureColumn($pdo, 'users', 'avo_contact_id', 'INTEGER');
        self::ensureColumn($pdo, 'users', 'avo_logged_in_tagged', 'INTEGER NOT NULL DEFAULT 0');
        self::ensureColumn($pdo, 'users', 'avo_demo_opened_tagged', 'INTEGER NOT NULL DEFAULT 0');
        self::ensureColumn($pdo, 'users', 'avo_ad_snapshot', 'TEXT');
        self::ensureColumn($pdo, 'users', 'avo_contact_registered_at', 'TEXT');
        self::ensureColumn($pdo, 'users', 'avo_first_order_at', 'TEXT');
        self::ensureColumn($pdo, 'access', 'avo_ordered_at', 'TEXT');
        self::ensureColumn($pdo, 'access', 'avo_paid_at', 'TEXT');
        self::ensureColumn($pdo, 'users', 'registration_source', 'TEXT NOT NULL DEFAULT \'\'');
        self::ensureColumn($pdo, 'users', 'meta_ads_json', 'TEXT');

        $pdo->exec(
            'UPDATE users SET registration_source = \'csv-import\' WHERE registration_source = \'\''
            . ' AND id IN (SELECT DISTINCT user_id FROM access WHERE source = \'csv-import\')'
        );
        $pdo->exec(
            'UPDATE users SET registration_source = \'avo-import\' WHERE registration_source = \'\''
            . ' AND id IN (SELECT DISTINCT user_id FROM access WHERE source = \'avo-import\')'
        );

        self::ensureColumn($pdo, 'users', 'admin_broadcasts', 'INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('UPDATE users SET admin_broadcasts = 1 WHERE admin_super = 1');

        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS email_suppressions (
  email TEXT NOT NULL PRIMARY KEY COLLATE NOCASE,
  user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
  source TEXT NOT NULL DEFAULT 'unsubscribe',
  created_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_email_suppressions_user ON email_suppressions(user_id);

CREATE TABLE IF NOT EXISTS email_broadcasts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  title TEXT NOT NULL DEFAULT '',
  subject TEXT NOT NULL,
  body_text TEXT NOT NULL,
  body_html TEXT NOT NULL DEFAULT '',
  audience TEXT NOT NULL DEFAULT 'all_students',
  status TEXT NOT NULL CHECK (status IN ('draft', 'scheduled', 'sending', 'sent', 'cancelled')),
  scheduled_at TEXT,
  started_at TEXT,
  completed_at TEXT,
  created_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
  recipients_total INTEGER NOT NULL DEFAULT 0,
  sent_count INTEGER NOT NULL DEFAULT 0,
  failed_count INTEGER NOT NULL DEFAULT 0,
  skipped_unsub_count INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_email_broadcasts_status ON email_broadcasts(status);
CREATE INDEX IF NOT EXISTS idx_email_broadcasts_scheduled ON email_broadcasts(scheduled_at);

CREATE TABLE IF NOT EXISTS broadcast_recipients (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  broadcast_id INTEGER NOT NULL REFERENCES email_broadcasts(id) ON DELETE CASCADE,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  email TEXT NOT NULL COLLATE NOCASE,
  status TEXT NOT NULL CHECK (status IN ('pending', 'sent', 'failed', 'skipped')),
  error_message TEXT,
  sent_at TEXT,
  UNIQUE(broadcast_id, user_id)
);

CREATE INDEX IF NOT EXISTS idx_broadcast_recipients_broadcast ON broadcast_recipients(broadcast_id);
CREATE INDEX IF NOT EXISTS idx_broadcast_recipients_pending ON broadcast_recipients(broadcast_id, status);
SQL);

        self::ensureColumn($pdo, 'email_broadcasts', 'audience_filter_json', 'TEXT NOT NULL DEFAULT \'\'');
        self::ensureColumn($pdo, 'email_messages', 'broadcast_id', 'INTEGER REFERENCES email_broadcasts(id) ON DELETE SET NULL');
        self::ensureColumn($pdo, 'email_messages', 'automation_id', 'INTEGER');
        self::ensureColumn($pdo, 'email_messages', 'automation_node_id', 'TEXT');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_email_messages_automation_node ON email_messages(automation_id, automation_node_id)');
        self::backfillAutomationMailLinks($pdo);
        self::ensureColumn($pdo, 'broadcast_recipients', 'email_message_id', 'INTEGER REFERENCES email_messages(id) ON DELETE SET NULL');
        self::ensureColumn($pdo, 'broadcast_recipients', 'claimed_at', 'TEXT');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_email_messages_broadcast ON email_messages(broadcast_id)');

        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS lesson_opens (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  course_slug TEXT NOT NULL,
  lesson_num INTEGER NOT NULL,
  first_opened_at TEXT NOT NULL,
  last_opened_at TEXT NOT NULL,
  UNIQUE(user_id, course_slug, lesson_num)
);

CREATE INDEX IF NOT EXISTS idx_lesson_opens_user ON lesson_opens(user_id);
CREATE INDEX IF NOT EXISTS idx_lesson_opens_course ON lesson_opens(course_slug);
CREATE INDEX IF NOT EXISTS idx_lesson_opens_user_course ON lesson_opens(user_id, course_slug);

CREATE TABLE IF NOT EXISTS lesson_progress (
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  course_slug TEXT NOT NULL,
  lesson_num INTEGER NOT NULL,
  last_opened_at TEXT,
  completed_at TEXT,
  PRIMARY KEY (user_id, course_slug, lesson_num)
);

CREATE INDEX IF NOT EXISTS idx_lesson_progress_resume
  ON lesson_progress(user_id, course_slug, last_opened_at);

CREATE TABLE IF NOT EXISTS login_links (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  token_hash TEXT NOT NULL UNIQUE,
  next_path TEXT NOT NULL DEFAULT '/',
  expires_at TEXT NOT NULL,
  used_at TEXT,
  created_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_login_links_user ON login_links(user_id);

CREATE TABLE IF NOT EXISTS email_messages (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
  to_email TEXT NOT NULL COLLATE NOCASE,
  email_type TEXT NOT NULL,
  subject TEXT NOT NULL,
  status TEXT NOT NULL CHECK (status IN ('pending', 'sent', 'failed')),
  error_message TEXT,
  sent_at TEXT NOT NULL,
  open_token TEXT NOT NULL UNIQUE,
  opened_at TEXT,
  open_count INTEGER NOT NULL DEFAULT 0
);

CREATE INDEX IF NOT EXISTS idx_email_messages_user ON email_messages(user_id);
CREATE INDEX IF NOT EXISTS idx_email_messages_sent ON email_messages(sent_at);

CREATE TABLE IF NOT EXISTS email_links (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  message_id INTEGER NOT NULL REFERENCES email_messages(id) ON DELETE CASCADE,
  token TEXT NOT NULL UNIQUE,
  target_url TEXT NOT NULL,
  link_label TEXT NOT NULL DEFAULT '',
  clicked_at TEXT,
  click_count INTEGER NOT NULL DEFAULT 0
);

CREATE INDEX IF NOT EXISTS idx_email_links_message ON email_links(message_id);

CREATE TABLE IF NOT EXISTS email_templates (
  template_id TEXT PRIMARY KEY,
  subject TEXT NOT NULL,
  body_text TEXT NOT NULL,
  body_html TEXT,
  updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS site_settings (
  setting_key TEXT PRIMARY KEY,
  setting_value TEXT NOT NULL DEFAULT '',
  updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS payments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  avo_account_id TEXT NOT NULL,
  course_slug TEXT NOT NULL,
  id_goods INTEGER,
  amount REAL,
  currency TEXT NOT NULL DEFAULT '',
  source TEXT NOT NULL DEFAULT 'avo',
  ordered_at TEXT,
  paid_at TEXT,
  utm_source TEXT,
  utm_medium TEXT,
  utm_campaign TEXT,
  utm_term TEXT,
  utm_content TEXT,
  ad_snapshot TEXT,
  avo_contact_id INTEGER,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  UNIQUE(avo_account_id, course_slug)
);

CREATE INDEX IF NOT EXISTS idx_payments_user ON payments(user_id);
CREATE INDEX IF NOT EXISTS idx_payments_paid_at ON payments(paid_at);

CREATE TABLE IF NOT EXISTS payment_external_keys (
  external_key TEXT PRIMARY KEY,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  course_slug TEXT NOT NULL,
  source TEXT NOT NULL DEFAULT 'tilda',
  created_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_payment_external_keys_user_course
  ON payment_external_keys(user_id, course_slug);

CREATE TABLE IF NOT EXISTS email_automations (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  slug TEXT NOT NULL UNIQUE,
  title TEXT NOT NULL,
  description TEXT NOT NULL DEFAULT '',
  course_slug TEXT NOT NULL DEFAULT '',
  is_active INTEGER NOT NULL DEFAULT 0,
  definition_json TEXT NOT NULL,
  avo_export_json TEXT,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_email_automations_course ON email_automations(course_slug);
CREATE INDEX IF NOT EXISTS idx_email_automations_active ON email_automations(is_active);

CREATE TABLE IF NOT EXISTS email_automation_runs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  automation_id INTEGER NOT NULL REFERENCES email_automations(id) ON DELETE CASCADE,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  course_slug TEXT NOT NULL,
  status TEXT NOT NULL CHECK (status IN ('active', 'completed', 'cancelled')),
  current_node_id TEXT NOT NULL,
  next_run_at TEXT,
  context_json TEXT NOT NULL DEFAULT '{}',
  enrolled_at TEXT NOT NULL,
  completed_at TEXT,
  updated_at TEXT NOT NULL,
  UNIQUE(automation_id, user_id)
);

CREATE INDEX IF NOT EXISTS idx_email_automation_runs_due ON email_automation_runs(status, next_run_at);
CREATE INDEX IF NOT EXISTS idx_email_automation_runs_user ON email_automation_runs(user_id);

CREATE TABLE IF NOT EXISTS email_automation_step_events (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  automation_id INTEGER NOT NULL REFERENCES email_automations(id) ON DELETE CASCADE,
  run_id INTEGER NOT NULL REFERENCES email_automation_runs(id) ON DELETE CASCADE,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  node_id TEXT NOT NULL,
  node_type TEXT NOT NULL DEFAULT '',
  branch TEXT,
  detail TEXT,
  created_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_automation_step_events_flow ON email_automation_step_events(automation_id, node_id);
CREATE INDEX IF NOT EXISTS idx_automation_step_events_run ON email_automation_step_events(run_id);

CREATE TABLE IF NOT EXISTS background_jobs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  job_type TEXT NOT NULL,
  payload_json TEXT NOT NULL DEFAULT '{}',
  status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'processing', 'done', 'failed')),
  attempts INTEGER NOT NULL DEFAULT 0,
  last_error TEXT,
  available_at TEXT NOT NULL,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_background_jobs_due
  ON background_jobs(status, available_at, id);
SQL);

        self::ensureColumn($pdo, 'email_automations', 'archived_at', 'TEXT');
        self::ensureColumn($pdo, 'email_automations', 'entry_mode', "TEXT NOT NULL DEFAULT 'demo_grant'");

        self::ensureColumn($pdo, 'payments', 'amount_original', 'REAL');
        self::ensureColumn($pdo, 'payments', 'currency_original', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn($pdo, 'payments', 'fx_rate', 'REAL');
        self::ensureColumn($pdo, 'payments', 'refunded_at', 'TEXT');
        \Wwm\Models\PaymentPricingPending::ensureTable($pdo);
        \Wwm\Models\BackgroundJob::ensureTable($pdo);

        self::seedEmailAutomations($pdo);
        self::seedPostPurchaseCrossSellAutomation($pdo);
        self::migrateEmailTemplatesLogo($pdo);

        $collapsed = \Wwm\Models\Payment::collapseAliasDuplicates($pdo);
        if ($collapsed > 0) {
            wwm_log('collapsed duplicate payment rows: ' . $collapsed);
        }

        $backfilled = self::backfillPaymentsFromPaidAccess($pdo);
        if ($backfilled > 0) {
            wwm_log('backfilled payments from paid access: ' . $backfilled);
        }
    }

    /**
     * One row in payments for each legacy paid grant that never recorded a sale.
     * Skips manual admin grants and any course the student already has a payment for.
     * Amount stays empty. Currency is blank because that column cannot be null.
     * Safe to run again: existing (user_id, course_slug) pairs are left alone.
     */
    public static function backfillPaymentsFromPaidAccess(PDO $pdo): int
    {
        $sql = <<<'SQL'
INSERT OR IGNORE INTO payments (
  user_id, avo_account_id, course_slug, amount, currency, source,
  ordered_at, paid_at, created_at, updated_at
)
SELECT
  a.user_id,
  CASE
    WHEN TRIM(COALESCE(a.source_ref, '')) != ''
     AND NOT EXISTS (
       SELECT 1 FROM payments existing
       WHERE existing.avo_account_id = TRIM(a.source_ref)
         AND existing.course_slug = a.course_slug
     )
    THEN TRIM(a.source_ref)
    ELSE 'access:' || a.id
  END,
  a.course_slug,
  NULL,
  '',
  'access-backfill',
  COALESCE(NULLIF(a.avo_ordered_at, ''), NULLIF(a.avo_paid_at, ''), a.granted_at),
  COALESCE(NULLIF(a.avo_paid_at, ''), NULLIF(a.avo_ordered_at, ''), a.granted_at),
  COALESCE(NULLIF(a.avo_paid_at, ''), NULLIF(a.avo_ordered_at, ''), a.granted_at),
  COALESCE(NULLIF(a.avo_paid_at, ''), NULLIF(a.avo_ordered_at, ''), a.granted_at)
FROM access a
WHERE a.access_type = 'paid'
  AND COALESCE(a.source, '') != 'admin'
  AND NOT EXISTS (
    SELECT 1 FROM payments p
    WHERE p.user_id = a.user_id AND p.course_slug = a.course_slug
  )
SQL;
        $inserted = $pdo->exec($sql);

        return $inserted === false ? 0 : $inserted;
    }

    /**
     * Push elke funnel definition when meta.flow_revision in the repo file is newer.
     * Keeps active runs on their current_node_id (node ids are preserved / only appended).
     * Preserves the admin-selected entry_mode from the automations row.
     */
    private static function syncElkeDemoAutomationDefinitionIfNewer(PDO $pdo): void
    {
        $path = WWM_ROOT . '/data/automations/elke-en-demo-subscription.v1.json';
        if (!is_readable($path)) {
            return;
        }
        $raw = file_get_contents($path);
        if ($raw === false || trim($raw) === '') {
            return;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return;
        }
        try {
            \Wwm\Services\AutomationDefinitionValidator::validate($decoded);
        } catch (\Throwable) {
            return;
        }

        $fileRev = (int)($decoded['meta']['flow_revision'] ?? 0);
        if ($fileRev < 1) {
            return;
        }

        $slug = 'elke-en-demo-subscription';
        $stmt = $pdo->prepare(
            'SELECT id, entry_mode, course_slug, definition_json FROM email_automations WHERE slug = ? LIMIT 1'
        );
        $stmt->execute([$slug]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return;
        }

        $current = json_decode((string)($row['definition_json'] ?? ''), true);
        $dbRev = is_array($current) ? (int)($current['meta']['flow_revision'] ?? 0) : 0;
        if ($dbRev >= $fileRev) {
            return;
        }

        $entryMode = \Wwm\Models\EmailAutomation::normalizeEntryMode((string)($row['entry_mode'] ?? ''));
        // Prefer cabinet demo form for this funnel once we ship flow_revision 2+.
        if ($fileRev >= 2 && $entryMode === \Wwm\Models\EmailAutomation::ENTRY_DEMO_GRANT) {
            $entryMode = \Wwm\Models\EmailAutomation::ENTRY_DEMO_FORM;
        }
        $courseSlug = preg_replace('/[^a-z0-9\-]/', '', (string)($row['course_slug'] ?? '')) ?: 'elke-en';

        if (!isset($decoded['meta']) || !is_array($decoded['meta'])) {
            $decoded['meta'] = [];
        }
        $decoded['meta']['entry_mode'] = $entryMode;
        $decoded['meta']['course_slug'] = $courseSlug;
        if (isset($decoded['nodes']['start']) && is_array($decoded['nodes']['start'])) {
            $decoded['nodes']['start']['entry_mode'] = $entryMode;
            $decoded['nodes']['start']['process_course_slug'] = $courseSlug;
        }

        $json = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false) {
            return;
        }

        $now = gmdate('c');
        $pdo->prepare(
            'UPDATE email_automations
             SET definition_json = ?, entry_mode = ?, course_slug = ?, title = ?, description = ?, updated_at = ?
             WHERE id = ?'
        )->execute([
            $json,
            $entryMode,
            $courseSlug,
            (string)($decoded['meta']['title'] ?? 'Elke demo funnel (subscription ENG)'),
            (string)($decoded['meta']['description'] ?? ''),
            $now,
            (int)$row['id'],
        ]);

        // flow_revision 4: second reminder removed — active runs on mail_still skip to wait_5h.
        if ($fileRev >= 4) {
            $pdo->prepare(
                "UPDATE email_automation_runs
                 SET current_node_id = 'wait_5h', updated_at = ?
                 WHERE automation_id = ? AND status = 'active' AND current_node_id = 'mail_still'"
            )->execute([$now, (int)$row['id']]);
        }

        wwm_log(sprintf(
            'elke demo automation synced flow_revision %d → %d (runs keep current_node_id)',
            $dbRev,
            $fileRev
        ));
    }

    private static function seedElkeDemoV2Automation(PDO $pdo): void
    {
        $slug = 'elke-en-demo-v2';
        $path = WWM_ROOT . '/data/automations/elke-en-demo-v2.json';
        if (!is_readable($path)) {
            return;
        }
        $definition = file_get_contents($path);
        if ($definition === false || trim($definition) === '') {
            return;
        }
        $decoded = json_decode($definition, true);
        if (!is_array($decoded)) {
            wwm_log('elke demo v2: invalid JSON');

            return;
        }
        try {
            \Wwm\Services\AutomationDefinitionValidator::validate($decoded);
        } catch (\Throwable $e) {
            wwm_log('elke demo v2: ' . $e->getMessage());

            return;
        }

        $fileRev = (int)($decoded['meta']['flow_revision'] ?? 0);
        $json = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false) {
            return;
        }

        $stmt = $pdo->prepare(
            'SELECT id, definition_json FROM email_automations WHERE slug = ? LIMIT 1'
        );
        $stmt->execute([$slug]);
        $row = $stmt->fetch();
        $now = gmdate('c');
        $title = (string)($decoded['meta']['title'] ?? 'Elke demo funnel v2');
        $description = (string)($decoded['meta']['description'] ?? '');

        if (!is_array($row)) {
            $pdo->prepare(
                'INSERT INTO email_automations (slug, title, description, course_slug, entry_mode, is_active, definition_json, avo_export_json, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, 0, ?, NULL, ?, ?)'
            )->execute([
                $slug,
                $title,
                $description,
                'elke-en',
                'demo_form',
                $json,
                $now,
                $now,
            ]);
            wwm_log('elke demo v2 automation created (inactive)');

            return;
        }

        $current = json_decode((string)($row['definition_json'] ?? ''), true);
        $dbRev = is_array($current) ? (int)($current['meta']['flow_revision'] ?? 0) : 0;
        if ($dbRev >= $fileRev) {
            return;
        }

        $pdo->prepare(
            'UPDATE email_automations
             SET definition_json = ?, title = ?, description = ?, updated_at = ?
             WHERE id = ?'
        )->execute([$json, $title, $description, $now, (int)$row['id']]);

        if ($fileRev >= 2) {
            $removed = [
                'wait_n1', 'gate_n1', 'mail_n1',
                'wait_n2', 'gate_n2', 'mail_n2',
                'wait_n3', 'gate_n3', 'mail_n3',
                'wait_n4', 'gate_n4', 'mail_n4',
                'wait_n5', 'gate_n5', 'mail_n5',
                'wait_n6', 'gate_n6', 'mail_n6',
                'staff_notify',
            ];
            $placeholders = implode(',', array_fill(0, count($removed), '?'));
            $pdo->prepare(
                "UPDATE email_automation_runs
                 SET status = 'completed', completed_at = ?, next_run_at = NULL, updated_at = ?
                 WHERE automation_id = ? AND status = 'active' AND current_node_id IN ($placeholders)"
            )->execute(array_merge([$now, $now, (int)$row['id']], $removed));
        }

        wwm_log(sprintf('elke demo v2 automation synced flow_revision %d → %d', $dbRev, $fileRev));
    }

    private static function seedPostPurchaseCrossSellAutomation(PDO $pdo): void
    {
        $path = WWM_ROOT . '/data/automations/post-purchase-cross-sell.v1.json';
        if (!is_readable($path)) {
            return;
        }

        $definition = file_get_contents($path);
        if ($definition === false || trim($definition) === '') {
            return;
        }

        $decoded = json_decode($definition, true);
        if (!is_array($decoded)) {
            wwm_log('post-purchase cross-sell: invalid JSON in ' . $path);

            return;
        }

        try {
            \Wwm\Services\AutomationDefinitionValidator::validate($decoded);
        } catch (\Throwable $e) {
            wwm_log('post-purchase cross-sell: definition validation failed: ' . $e->getMessage());

            return;
        }

        $slug = 'post-purchase-cross-sell';
        $title = 'Post-purchase cross-sell (Elke → La Fe → Alvaro → Angus)';
        $description = '30 days after any paid course: sequential 50% offers (WWM5, 48h) with 5h reminder; skips owned courses; marketing unsubscribe.';
        $now = gmdate('c');

        $stmt = $pdo->prepare('SELECT id FROM email_automations WHERE slug = ? LIMIT 1');
        $stmt->execute([$slug]);
        $existingId = $stmt->fetchColumn();

        if ($existingId) {
            $pdo->prepare(
                'UPDATE email_automations
                 SET title = ?, description = ?, course_slug = ?, entry_mode = ?, definition_json = ?, updated_at = ?
                 WHERE id = ?'
            )->execute([
                $title,
                $description,
                '',
                'payment_any',
                $definition,
                $now,
                (int)$existingId,
            ]);

            return;
        }

        $pdo->prepare(
            'INSERT INTO email_automations (slug, title, description, course_slug, entry_mode, is_active, definition_json, avo_export_json, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 0, ?, NULL, ?, ?)'
        )->execute([
            $slug,
            $title,
            $description,
            '',
            'payment_any',
            $definition,
            $now,
            $now,
        ]);
    }

    private static function seedBlackFriday2026Automation(PDO $pdo): void
    {
        $slug = 'black-friday-2026';
        $path = WWM_ROOT . '/data/automations/black-friday-2026.json';
        if (!is_readable($path)) {
            return;
        }
        $definition = file_get_contents($path);
        if ($definition === false || trim($definition) === '') {
            return;
        }
        $decoded = json_decode($definition, true);
        if (!is_array($decoded)) {
            wwm_log('black friday 2026: invalid JSON');

            return;
        }
        try {
            \Wwm\Services\AutomationDefinitionValidator::validate($decoded);
        } catch (\Throwable $e) {
            wwm_log('black friday 2026: ' . $e->getMessage());

            return;
        }

        $fileRev = (int)($decoded['meta']['flow_revision'] ?? 0);
        $json = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false) {
            return;
        }
        $title = (string)($decoded['meta']['title'] ?? 'Black Friday 2026');
        $description = (string)($decoded['meta']['description'] ?? '');
        $now = gmdate('c');

        $stmt = $pdo->prepare('SELECT id, definition_json FROM email_automations WHERE slug = ? LIMIT 1');
        $stmt->execute([$slug]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            $pdo->prepare(
                'INSERT INTO email_automations (slug, title, description, course_slug, entry_mode, is_active, definition_json, avo_export_json, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, 0, ?, NULL, ?, ?)'
            )->execute([$slug, $title, $description, '', 'manual', $json, $now, $now]);
            wwm_log('black friday 2026 automation created (inactive)');

            return;
        }

        $current = json_decode((string)($row['definition_json'] ?? ''), true);
        $dbRev = is_array($current) ? (int)($current['meta']['flow_revision'] ?? 0) : 0;
        if ($dbRev >= $fileRev) {
            return;
        }
        $pdo->prepare(
            'UPDATE email_automations
             SET definition_json = ?, title = ?, description = ?, entry_mode = ?, updated_at = ?
             WHERE id = ?'
        )->execute([$json, $title, $description, 'manual', $now, (int)$row['id']]);
        wwm_log(sprintf('black friday 2026 automation synced flow_revision %d → %d', $dbRev, $fileRev));
    }

    private static function seedChristmas2026Automation(PDO $pdo): void
    {
        $slug = 'christmas-2026';
        $path = WWM_ROOT . '/data/automations/christmas-2026.json';
        if (!is_readable($path)) {
            return;
        }
        $definition = file_get_contents($path);
        if ($definition === false || trim($definition) === '') {
            return;
        }
        $decoded = json_decode($definition, true);
        if (!is_array($decoded)) {
            wwm_log('christmas 2026: invalid JSON');

            return;
        }
        try {
            \Wwm\Services\AutomationDefinitionValidator::validate($decoded);
        } catch (\Throwable $e) {
            wwm_log('christmas 2026: ' . $e->getMessage());

            return;
        }

        $fileRev = (int)($decoded['meta']['flow_revision'] ?? 0);
        $json = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false) {
            return;
        }
        $title = (string)($decoded['meta']['title'] ?? 'Christmas 2026');
        $description = (string)($decoded['meta']['description'] ?? '');
        $now = gmdate('c');

        $stmt = $pdo->prepare('SELECT id, definition_json, is_active FROM email_automations WHERE slug = ? LIMIT 1');
        $stmt->execute([$slug]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            $pdo->prepare(
                'INSERT INTO email_automations (slug, title, description, course_slug, entry_mode, is_active, definition_json, avo_export_json, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, 0, ?, NULL, ?, ?)'
            )->execute([$slug, $title, $description, '', 'manual', $json, $now, $now]);
            wwm_log('christmas 2026 automation created (inactive)');

            return;
        }

        $current = json_decode((string)($row['definition_json'] ?? ''), true);
        $dbRev = is_array($current) ? (int)($current['meta']['flow_revision'] ?? 0) : 0;
        if ($dbRev >= $fileRev) {
            return;
        }
        $pdo->prepare(
            'UPDATE email_automations
             SET definition_json = ?, title = ?, description = ?, entry_mode = ?, updated_at = ?
             WHERE id = ?'
        )->execute([$json, $title, $description, 'manual', $now, (int)$row['id']]);
        wwm_log(sprintf('christmas 2026 automation synced flow_revision %d → %d', $dbRev, $fileRev));
    }

    private static function seedBlackFriday2026Buyers(PDO $pdo): void
    {
        $slug = 'black-friday-2026-buyers';
        $path = WWM_ROOT . '/data/automations/black-friday-2026-buyers.json';
        if (!is_readable($path)) {
            return;
        }
        $definition = file_get_contents($path);
        if ($definition === false || trim($definition) === '') {
            return;
        }
        $decoded = json_decode($definition, true);
        if (!is_array($decoded)) {
            wwm_log('black friday 2026 buyers: invalid JSON');

            return;
        }
        try {
            \Wwm\Services\AutomationDefinitionValidator::validate($decoded);
        } catch (\Throwable $e) {
            wwm_log('black friday 2026 buyers: ' . $e->getMessage());

            return;
        }

        $fileRev = (int)($decoded['meta']['flow_revision'] ?? 0);
        $json = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false) {
            return;
        }
        $title = (string)($decoded['meta']['title'] ?? 'Black Friday 2026 for buyers');
        $description = (string)($decoded['meta']['description'] ?? '');
        $now = gmdate('c');

        $stmt = $pdo->prepare('SELECT id, definition_json, is_active FROM email_automations WHERE slug = ? LIMIT 1');
        $stmt->execute([$slug]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            $pdo->prepare(
                'INSERT INTO email_automations (slug, title, description, course_slug, entry_mode, is_active, definition_json, avo_export_json, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, 0, ?, NULL, ?, ?)'
            )->execute([$slug, $title, $description, '', 'manual', $json, $now, $now]);
            wwm_log('black friday 2026 buyers automation created (inactive)');
        } else {
            $current = json_decode((string)($row['definition_json'] ?? ''), true);
            $dbRev = is_array($current) ? (int)($current['meta']['flow_revision'] ?? 0) : 0;
            if ($dbRev < $fileRev) {
                $pdo->prepare(
                    'UPDATE email_automations
                     SET definition_json = ?, title = ?, description = ?, entry_mode = ?, updated_at = ?
                     WHERE id = ?'
                )->execute([$json, $title, $description, 'manual', $now, (int)$row['id']]);
                wwm_log(sprintf('black friday 2026 buyers synced flow_revision %d → %d', $dbRev, $fileRev));
            }
        }

        self::backfillBlackFridayBuyers($pdo);
    }

    /**
     * Once: park people who left Black Friday 2026 because they already owned a course.
     * Someone who paid after that enrollment stays out.
     */
    private static function backfillBlackFridayBuyers(PDO $pdo): void
    {
        $marker = 'bf2026-buyers-backfill';
        $seen = $pdo->prepare('SELECT 1 FROM processed_events WHERE event_key = ?');
        $seen->execute([$marker]);
        if ($seen->fetchColumn()) {
            return;
        }

        $source = \Wwm\Models\EmailAutomation::findBySlug($pdo, 'black-friday-2026');
        $target = \Wwm\Models\EmailAutomation::findBySlug($pdo, 'black-friday-2026-buyers');
        if ($source === null || $target === null) {
            return;
        }

        $stmt = $pdo->prepare(
            'SELECT r.user_id, MIN(r.enrolled_at) AS enrolled_at, MIN(r.course_slug) AS course_slug
             FROM email_automation_runs r
             INNER JOIN email_automation_step_events e
               ON e.run_id = r.id AND e.node_id = \'end_paid\'
             WHERE r.automation_id = ?
             GROUP BY r.user_id'
        );
        $stmt->execute([(int)$source['id']]);
        $rows = $stmt->fetchAll() ?: [];
        $parked = 0;
        $kept = 0;
        $failed = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $userId = (int)($row['user_id'] ?? 0);
            $enrolledAt = (string)($row['enrolled_at'] ?? '');
            $enrolledTs = strtotime($enrolledAt);
            $boughtAfter = false;
            if ($enrolledTs !== false) {
                foreach (\Wwm\Models\Access::paidTimestamps($pdo, $userId) as $paidTs) {
                    if ($paidTs > $enrolledTs) {
                        $boughtAfter = true;
                        break;
                    }
                }
            }
            if ($boughtAfter) {
                $kept++;
                continue;
            }
            $course = preg_replace('/[^a-z0-9\-]/', '', (string)($row['course_slug'] ?? '')) ?: 'elke-en';
            try {
                $runId = \Wwm\Services\EmailAutomationEnrollment::parkAtStart($pdo, $target, $userId, $course);
                if ($runId !== null) {
                    $parked++;
                }
            } catch (\Throwable $e) {
                $failed++;
                wwm_log('black friday 2026 buyers park failed user=' . $userId . ' ' . $e->getMessage());
            }
        }

        if ($failed > 0) {
            wwm_log(sprintf('black friday 2026 buyers incomplete parked=%d failed=%d', $parked, $failed));

            return;
        }

        $pdo->prepare(
            'INSERT INTO processed_events (event_key, payload, created_at) VALUES (?, ?, ?)'
        )->execute([
            $marker,
            json_encode(['parked' => $parked, 'bought_after_enroll' => $kept], JSON_UNESCAPED_UNICODE),
            gmdate('c'),
        ]);
        wwm_log(sprintf('black friday 2026 buyers parked=%d already_bought_during=%d', $parked, $kept));
    }

    private static function seedEmailAutomations(PDO $pdo): void
    {
        $stmt = $pdo->query('SELECT COUNT(*) FROM email_automations');
        if ($stmt && (int)$stmt->fetchColumn() > 0) {
            return;
        }

        $path = WWM_ROOT . '/data/automations/elke-en-demo-subscription.v1.json';
        if (!is_readable($path)) {
            return;
        }

        $definition = file_get_contents($path);
        if ($definition === false || trim($definition) === '') {
            return;
        }

        $now = gmdate('c');
        $pdo->prepare(
            'INSERT INTO email_automations (slug, title, description, course_slug, is_active, definition_json, avo_export_json, created_at, updated_at)
             VALUES (?, ?, ?, ?, 0, ?, NULL, ?, ?)'
        )->execute([
            'elke-en-demo-subscription',
            'Elke demo funnel (subscription ENG)',
            'Cabinet automation migrated from AVO business process v.3',
            'elke-en',
            $definition,
            $now,
            $now,
        ]);
    }

    /**
     * A saved copy of the purchase letter can still print the password after the built-in draft stopped doing that.
     */
    private static function dropPaidTemplateThatIncludesPassword(PDO $pdo): void
    {
        $stmt = $pdo->prepare(
            'SELECT body_text, body_html FROM email_templates WHERE template_id = ? LIMIT 1'
        );
        $stmt->execute(['paid']);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return;
        }

        $blob = (string)($row['body_text'] ?? '') . "\n" . (string)($row['body_html'] ?? '');
        $exposesPassword = str_contains($blob, '{{password}}')
            || str_contains($blob, 'password=')
            || preg_match('/Password\s*:/i', $blob) === 1;
        if (!$exposesPassword) {
            return;
        }

        $pdo->prepare('DELETE FROM email_templates WHERE template_id = ?')->execute(['paid']);
        wwm_log('email template paid reset to built-in: stored copy included a password');
    }

    private static function migrateEmailTemplatesLogo(PDO $pdo): void
    {
        $stmt = $pdo->query('SELECT template_id, body_html FROM email_templates WHERE body_html IS NOT NULL');
        $rows = $stmt ? $stmt->fetchAll() : [];
        if ($rows === []) {
            return;
        }

        $update = $pdo->prepare(
            'UPDATE email_templates SET body_html = ?, updated_at = ? WHERE template_id = ?'
        );
        foreach ($rows as $row) {
            $html = (string)($row['body_html'] ?? '');
            $simulated = str_replace('{{logo_url}}', wwm_email_logo_url(), $html);
            $normalized = wwm_repair_email_html($simulated);
            if ($normalized === $html) {
                $normalized = wwm_repair_email_html($html);
            }
            if ($normalized === $html) {
                continue;
            }
            $update->execute([
                $normalized,
                gmdate('c'),
                (string)$row['template_id'],
            ]);
        }
    }

    private static function ensureAutomationMailColumns(PDO $pdo): void
    {
        self::ensureColumn($pdo, 'email_messages', 'automation_id', 'INTEGER');
        self::ensureColumn($pdo, 'email_messages', 'automation_node_id', 'TEXT');
        $pdo->exec(
            'CREATE INDEX IF NOT EXISTS idx_email_messages_automation_node ON email_messages(automation_id, automation_node_id)'
        );
    }

    /**
     * One pass after deploy. New letters store the block id as they are sent.
     */
    private static function backfillAutomationMailLinksOnce(PDO $pdo): void
    {
        $marker = 'automation-mail-link-backfill';
        $seen = $pdo->prepare('SELECT 1 FROM processed_events WHERE event_key = ?');
        $seen->execute([$marker]);
        if ($seen->fetchColumn()) {
            return;
        }

        self::backfillAutomationMailLinks($pdo);
        $pdo->prepare(
            'INSERT OR IGNORE INTO processed_events (event_key, payload, created_at) VALUES (?, ?, ?)'
        )->execute([$marker, '{}', gmdate('c')]);
    }

    /**
     * Tie already-sent automation letters to the step that sent them,
     * so the editor can show opens and clicks on that block.
     */
    private static function backfillAutomationMailLinks(PDO $pdo): void
    {
        $events = $pdo->query(
            "SELECT automation_id, user_id, node_id, detail, created_at
             FROM email_automation_step_events
             WHERE node_type = 'send_template' AND branch = 'sent'
               AND detail IS NOT NULL AND detail != ''
             ORDER BY created_at ASC, id ASC"
        );
        $rows = $events ? $events->fetchAll() : [];
        if ($rows === []) {
            return;
        }

        $find = $pdo->prepare(
            "SELECT id, sent_at FROM email_messages
             WHERE user_id = ? AND email_type = ? AND status = 'sent' AND automation_id IS NULL"
        );
        $claim = $pdo->prepare(
            'UPDATE email_messages SET automation_id = ?, automation_node_id = ? WHERE id = ? AND automation_id IS NULL'
        );

        foreach ($rows as $event) {
            $find->execute([(int)$event['user_id'], (string)$event['detail']]);
            $candidates = $find->fetchAll() ?: [];
            $eventTs = strtotime((string)$event['created_at']);
            $bestId = null;
            $bestDelta = null;
            foreach ($candidates as $message) {
                $sentTs = strtotime((string)($message['sent_at'] ?? ''));
                if ($eventTs === false || $sentTs === false) {
                    continue;
                }
                $delta = abs($sentTs - $eventTs);
                // Letters already sent before a block id was stored on the message.
                if ($delta > 3 * 86400) {
                    continue;
                }
                if ($bestDelta === null || $delta < $bestDelta) {
                    $bestDelta = $delta;
                    $bestId = (int)$message['id'];
                }
            }
            if ($bestId === null) {
                continue;
            }
            $claim->execute([(int)$event['automation_id'], (string)$event['node_id'], $bestId]);
        }
    }

    private static function ensureColumn(PDO $pdo, string $table, string $column, string $definition): void
    {
        $stmt = $pdo->query('PRAGMA table_info(' . $table . ')');
        $columns = $stmt ? $stmt->fetchAll() : [];
        foreach ($columns as $col) {
            if (($col['name'] ?? '') === $column) {
                return;
            }
        }
        $pdo->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' ' . $definition);
    }
}
