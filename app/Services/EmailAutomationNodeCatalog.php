<?php
declare(strict_types=1);

namespace Wwm\Services;

use Wwm\Models\EmailAutomation;

final class EmailAutomationNodeCatalog
{
    /**
     * @return list<array{value: string, label: string}>
     */
    public static function courseOptionsForEditor(): array
    {
        $out = [];
        foreach ((new CourseCatalog())->all() as $course) {
            $slug = trim((string)($course['slug'] ?? ''));
            if ($slug === '') {
                continue;
            }
            $title = trim((string)($course['title'] ?? $slug));
            $out[] = [
                'value' => $slug,
                'label' => $title !== '' ? $title . ' (' . $slug . ')' : $slug,
            ];
        }
        usort($out, static fn (array $a, array $b): int => strcmp($a['label'], $b['label']));

        return $out;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function entryModeOptionsForEditor(): array
    {
        $labels = EmailAutomation::entryModeLabels();
        $out = [];
        foreach ($labels as $value => $label) {
            $out[] = ['value' => $value, 'label' => $label];
        }

        return $out;
    }

    /**
     * @return list<array{id: string, label: string, short: string, description: string, outputs: int, class: string}>
     */
    public static function palette(): array
    {
        return [
            [
                'id' => 'trigger',
                'label' => 'Start',
                'short' => 'Start',
                'description' => 'Entry point: who joins the sequence, and with which course (set in the block properties).',
                'outputs' => 1,
                'class' => 'automation-node--trigger',
            ],
            [
                'id' => 'grant_demo',
                'label' => 'Grant demo',
                'short' => 'Demo',
                'description' => 'Demo access for the course demo_hours. Demo is usually already granted via /api/demo — this block can be skipped.',
                'outputs' => 1,
                'class' => 'automation-node--grant',
            ],
            [
                'id' => 'delay',
                'label' => 'Pause',
                'short' => 'Pause',
                'description' => 'Wait for a duration, or until a date and time, then continue. Cron processes the queue.',
                'outputs' => 1,
                'class' => 'automation-node--delay',
            ],
            [
                'id' => 'wait_event',
                'label' => 'Wait for lesson',
                'short' => 'Wait',
                'description' => 'Wait until the demo lesson is opened, then pause. Top output — lesson opened, bottom — time ran out.',
                'outputs' => 2,
                'class' => 'automation-node--condition',
            ],
            [
                'id' => 'condition',
                'label' => 'Condition',
                'short' => 'Condition',
                'description' => 'Branch: top output is yes, bottom output is no.',
                'outputs' => 2,
                'class' => 'automation-node--condition',
            ],
            [
                'id' => 'send_template',
                'label' => 'Email',
                'short' => 'Email',
                'description' => 'A template from Emails. Cross-sell includes unsubscribe and List-Unsubscribe.',
                'outputs' => 1,
                'class' => 'automation-node--email',
            ],
            [
                'id' => 'notify_staff',
                'label' => 'Notify staff',
                'short' => 'Staff',
                'description' => 'A log line plus an email to the selected administrators (or staff_notify_email in config if nobody is selected).',
                'outputs' => 1,
                'class' => 'automation-node--staff',
            ],
            [
                'id' => 'end',
                'label' => 'End',
                'short' => 'End',
                'description' => 'Finish the run for this student. Each finished branch needs its own End.',
                'outputs' => 0,
                'class' => 'automation-node--end',
            ],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function conditionOptions(): array
    {
        return [
            [
                'value' => 'has_paid_any',
                'label' => 'Bought any course',
                'hint' => 'Full access to at least one course, no matter when it was bought.',
                'needs_course' => false,
            ],
            [
                'value' => 'has_paid_since_enroll',
                'label' => 'Bought any course after joining this process',
                'hint' => 'A payment dated after this person was enrolled here. An older purchase does not count.',
                'needs_course' => false,
            ],
            [
                'value' => 'has_paid_course',
                'label' => 'Bought this course',
                'hint' => 'Paid for the selected slug below.',
                'needs_course' => true,
            ],
            [
                'value' => 'has_active_demo',
                'label' => 'Active demo on the course',
                'hint' => 'The demo has not passed expires_at.',
                'needs_course' => true,
            ],
            [
                'value' => 'demo_lesson_opened',
                'label' => 'Opened the demo lesson',
                'hint' => 'AVO tag, or the lesson was opened in the cabinet.',
                'needs_course' => true,
            ],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function mailTemplates(): array
    {
        $out = [];
        foreach (EmailTemplateCatalog::all() as $meta) {
            $id = (string)($meta['id'] ?? '');
            if ($id === '' || $id === 'test' || empty($meta['has_html'])) {
                continue;
            }
            if (!in_array($id, [
                'demo',
                'reminder_demo_no_login',
                'reminder_demo_no_lesson',
                'reminder_demo_expiring',
                'sale_demo_discount_24h',
                'sale_demo_discount_3h',
                'sale_crosssell_50_offer',
                'sale_crosssell_50_reminder',
                'bf2026_announce',
                'bf2026_reminder',
                'bf2026_last_day',
                'bf2026_hours_left',
                'xmas2026_announce',
                'xmas2026_reminder',
                'xmas2026_two_days',
                'xmas2026_last_day',
            ], true)) {
                continue;
            }
            $out[] = [
                'value' => $id,
                'label' => (string)($meta['label'] ?? $id),
                'edit_url' => '/admin/emails/' . $id . '/edit',
                'kind' => MarketingEmailDelivery::isMarketingTemplate($id) ? 'marketing' : 'transactional',
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed>|null $automation row from email_automations
     * @return array<string, mixed>
     */
    public static function editorConfig(?array $automation = null): array
    {
        $automation ??= [];
        $entryMode = EmailAutomation::normalizeEntryMode((string)($automation['entry_mode'] ?? ''));
        $entryLabels = EmailAutomation::entryModeLabels();

        return [
            'palette' => self::palette(),
            'conditions' => self::conditionOptions(),
            'templates' => self::mailTemplates(),
            'courses' => self::courseOptionsForEditor(),
            'entry_modes' => self::entryModeOptionsForEditor(),
            'marketing_templates' => MarketingEmailDelivery::automationMarketingTemplateIds(),
            'staff_notify_default_email' => trim((string)(wwm_config()['staff_notify_email'] ?? '')),
            'staff_admins' => StaffNotifyRecipients::optionsForEditor(),
            'staff_notify_placeholders' => [
                '{{student_name}}',
                '{{student_email}}',
                '{{course_slug}}',
                '{{automation_title}}',
                '{{automation_slug}}',
                '{{step_label}}',
                '{{admin_student_url}}',
            ],
            'demo_email_edit_url' => '/admin/emails/demo/edit',
            'automation' => [
                'title' => (string)($automation['title'] ?? ''),
                'slug' => (string)($automation['slug'] ?? ''),
                'course_slug' => (string)($automation['course_slug'] ?? ''),
                'entry_mode' => $entryMode,
                'entry_mode_label' => $entryLabels[$entryMode] ?? $entryMode,
            ],
            'end_outcomes' => [
                ['value' => 'completed', 'label' => 'Completed'],
                ['value' => 'converted', 'label' => 'Converted (paid)'],
                ['value' => 'exited', 'label' => 'Left without buying'],
                ['value' => 'other', 'label' => 'Other'],
            ],
        ];
    }

    /**
     * Default data for a new node on canvas.
     *
     * @return array<string, mixed>
     */
    public static function defaultNodeData(string $type, string $nodeId, string $courseSlug): array
    {
        $label = $type;
        foreach (self::palette() as $item) {
            if ($item['id'] === $type) {
                $label = $item['label'];
                break;
            }
        }

        $data = [
            'node_id' => $nodeId,
            'type' => $type,
            'label' => $label,
        ];

        return match ($type) {
            'grant_demo' => $data + [
                'course_slug' => $courseSlug,
                'skip_if_paid' => true,
                'skip_if_demo_active' => true,
            ],
            'revoke_demo' => $data + ['course_slug' => $courseSlug],
            'delay' => $data + ['seconds' => 3600, 'delay_mode' => 'duration'],
            'wait_event' => $data + [
                'course_slug' => $courseSlug,
                'condition' => 'demo_lesson_opened',
                'timeout_seconds' => 86400,
                'then_delay_seconds' => 5400,
                'poll_seconds' => 900,
            ],
            'condition' => $data + ['condition' => 'has_paid_any', 'course_slug' => $courseSlug],
            'send_template' => $data + [
                'template' => 'reminder_demo_no_login',
                'course_slug' => $courseSlug,
                'skip_if_paid_course' => false,
            ],
            'notify_staff' => $data + [
                'staff_admin_ids' => [],
                'staff_recipients' => '',
                'notify_subject' => 'WWM automation: {{step_label}}',
                'notify_body' => "{{student_name}}\n{{student_email}}\n{{course_slug}}\n{{automation_title}}\n{{admin_student_url}}",
            ],
            'end' => $data + ['outcome' => 'completed'],
            'trigger' => $data + [
                'entry_mode' => EmailAutomation::ENTRY_DEMO_GRANT,
                'process_course_slug' => preg_replace('/[^a-z0-9\-]/', '', $courseSlug),
            ],
            default => $data,
        };
    }
}
