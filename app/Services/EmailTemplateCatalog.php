<?php
declare(strict_types=1);

namespace Wwm\Services;

final class EmailTemplateCatalog
{
    /**
     * @return list<array{
     *   id: string,
     *   label: string,
     *   category: string,
     *   description: string,
     *   trigger: string,
     *   has_html: bool,
     *   webhook: bool
     * }>
     */
    public static function all(): array
    {
        return [
            [
                'id' => 'demo',
                'label' => 'Demo access',
                'category' => 'Access',
                'description' => 'Sent when demo access is granted via /api/demo.',
                'trigger' => 'AVO webhook → /api/demo',
                'has_html' => true,
                'webhook' => true,
            ],
            [
                'id' => 'paid',
                'label' => 'Paid access',
                'category' => 'Access',
                'description' => 'Sent after payment when cabinet grants full course access.',
                'trigger' => 'AVO webhook → /api/payment',
                'has_html' => true,
                'webhook' => true,
            ],
            [
                'id' => 'reminder_demo_no_login',
                'label' => 'Demo reminder — no login',
                'category' => 'Reminder',
                'description' => 'Student received demo access but has not signed in yet.',
                'trigger' => 'AVO BP → /api/mail?template=reminder_demo_no_login',
                'has_html' => true,
                'webhook' => true,
            ],
            [
                'id' => 'reminder_demo_no_lesson',
                'label' => 'Demo reminder — no lesson',
                'category' => 'Reminder',
                'description' => 'Student signed in but has not opened the demo lesson.',
                'trigger' => 'AVO BP → /api/mail?template=reminder_demo_no_lesson',
                'has_html' => true,
                'webhook' => true,
            ],
            [
                'id' => 'reminder_demo_expiring',
                'label' => 'Demo reminder — expiring',
                'category' => 'Reminder',
                'description' => 'Demo access is about to expire.',
                'trigger' => 'AVO BP → /api/mail?template=reminder_demo_expiring',
                'has_html' => true,
                'webhook' => true,
            ],
            [
                'id' => 'sale_demo_discount_24h',
                'label' => 'Sale — 40% off (24h)',
                'category' => 'Sales',
                'description' => 'Special 40% discount offer after demo — expires in 24 hours.',
                'trigger' => 'AVO BP → /api/mail?template=sale_demo_discount_24h',
                'has_html' => true,
                'webhook' => true,
            ],
            [
                'id' => 'sale_demo_discount_3h',
                'label' => 'Sale — final reminder (3h)',
                'category' => 'Sales',
                'description' => 'Final reminder that the 40% discount expires in 3 hours.',
                'trigger' => 'AVO BP → /api/mail?template=sale_demo_discount_3h',
                'has_html' => true,
                'webhook' => true,
            ],
            [
                'id' => 'sale_crosssell_50_offer',
                'label' => 'Cross-sell — 50% off (2 days)',
                'category' => 'Sales',
                'description' => 'Post-purchase cross-sell offer (promo WWM5, 48 hours). Used by cabinet automations only.',
                'trigger' => 'Email automation → send_template',
                'has_html' => true,
                'webhook' => false,
            ],
            [
                'id' => 'sale_crosssell_50_reminder',
                'label' => 'Cross-sell — 50% reminder (5h left)',
                'category' => 'Sales',
                'description' => 'Reminder 5 hours before cross-sell promo expires. Cabinet automations only.',
                'trigger' => 'Email automation → send_template',
                'has_html' => true,
                'webhook' => false,
            ],
            [
                'id' => 'bf2026_announce',
                'label' => 'Black Friday — announcement',
                'category' => 'Sales',
                'description' => 'Nov 25, 10:00 New York. Catalog of every course at half price. No coupon.',
                'trigger' => 'Automation black-friday-2026',
                'has_html' => true,
                'webhook' => false,
            ],
            [
                'id' => 'bf2026_reminder',
                'label' => 'Black Friday — reminder',
                'category' => 'Sales',
                'description' => 'Nov 26, 10:00 New York. In case the first letter was missed.',
                'trigger' => 'Automation black-friday-2026',
                'has_html' => true,
                'webhook' => false,
            ],
            [
                'id' => 'bf2026_last_day',
                'label' => 'Black Friday — last day',
                'category' => 'Sales',
                'description' => 'Nov 27, 10:00 New York. Last day of the sale.',
                'trigger' => 'Automation black-friday-2026',
                'has_html' => true,
                'webhook' => false,
            ],
            [
                'id' => 'bf2026_hours_left',
                'label' => 'Black Friday — a few hours left',
                'category' => 'Sales',
                'description' => 'Nov 27, 18:00 New York. A few hours left.',
                'trigger' => 'Automation black-friday-2026',
                'has_html' => true,
                'webhook' => false,
            ],
            [
                'id' => 'xmas2026_announce',
                'label' => 'Christmas — announcement',
                'category' => 'Sales',
                'description' => 'Dec 18, 10:00 New York. Catalog of every course at half price. No coupon.',
                'trigger' => 'Automation christmas-2026',
                'has_html' => true,
                'webhook' => false,
            ],
            [
                'id' => 'xmas2026_reminder',
                'label' => 'Christmas — still open',
                'category' => 'Sales',
                'description' => 'Dec 20, 10:00 New York. The offer is still open through December 24.',
                'trigger' => 'Automation christmas-2026',
                'has_html' => true,
                'webhook' => false,
            ],
            [
                'id' => 'xmas2026_two_days',
                'label' => 'Christmas — two days left',
                'category' => 'Sales',
                'description' => 'Dec 22, 10:00 New York. Two days left.',
                'trigger' => 'Automation christmas-2026',
                'has_html' => true,
                'webhook' => false,
            ],
            [
                'id' => 'xmas2026_last_day',
                'label' => 'Christmas — last day',
                'category' => 'Sales',
                'description' => 'Dec 24, 10:00 New York. Last day of the offer.',
                'trigger' => 'Automation christmas-2026',
                'has_html' => true,
                'webhook' => false,
            ],
            [
                'id' => 'magic',
                'label' => 'Sign-in link',
                'category' => 'Account',
                'description' => 'One-time magic link from the login page.',
                'trigger' => 'Student requests link on /login',
                'has_html' => false,
                'webhook' => false,
            ],
            [
                'id' => 'reset',
                'label' => 'Password reset',
                'category' => 'Account',
                'description' => 'Password reset link from /forgot.',
                'trigger' => 'Student requests reset on /forgot',
                'has_html' => false,
                'webhook' => false,
            ],
            [
                'id' => 'admin_invite',
                'label' => 'Administrator invite',
                'category' => 'Account',
                'description' => 'Sent when a super admin grants cabinet administrator access.',
                'trigger' => 'Super admin → Administrators → Add / update',
                'has_html' => true,
                'webhook' => false,
            ],
            [
                'id' => 'login_credentials',
                'label' => 'Student sign-in details',
                'category' => 'Account',
                'description' => 'Cabinet login email with password help and recover-access guide.',
                'trigger' => 'Admin → Student profile → Send sign-in details',
                'has_html' => true,
                'webhook' => false,
            ],
            [
                'id' => 'v2_offer_open',
                'label' => 'V2 — 40% offer',
                'category' => 'Sales',
                'description' => 'Elke demo v2. 40% with SPECWWM4 for 24 hours.',
                'trigger' => 'Automation elke-en-demo-v2',
                'has_html' => true,
                'webhook' => false,
            ],
            [
                'id' => 'v2_value_story',
                'label' => 'V2 — course story',
                'category' => 'Sales',
                'description' => 'Elke demo v2. What the course contains.',
                'trigger' => 'Automation elke-en-demo-v2',
                'has_html' => true,
                'webhook' => false,
            ],
            [
                'id' => 'v2_value_proof',
                'label' => 'V2 — guarantee',
                'category' => 'Sales',
                'description' => 'Elke demo v2. 30-day refund and materials.',
                'trigger' => 'Automation elke-en-demo-v2',
                'has_html' => true,
                'webhook' => false,
            ],
            [
                'id' => 'v2_offer_final',
                'label' => 'V2 — 3 hours left',
                'category' => 'Sales',
                'description' => 'Elke demo v2. Last note, about 3 hours left on the code.',
                'trigger' => 'Automation elke-en-demo-v2',
                'has_html' => true,
                'webhook' => false,
            ],
            [
                'id' => 'v2_demo_reopen',
                'label' => 'V2 — demo open again',
                'category' => 'Sales',
                'description' => 'Elke demo v2. Demo access opened again, soft 40% mention.',
                'trigger' => 'Automation elke-en-demo-v2',
                'has_html' => true,
                'webhook' => false,
            ],
            [
                'id' => 'test',
                'label' => 'SMTP test',
                'category' => 'System',
                'description' => 'Plain-text smoke test from /admin/mail-test.',
                'trigger' => 'Admin mail test',
                'has_html' => false,
                'webhook' => false,
            ],
        ];
    }

    /**
     * @return array{id: string, label: string, category: string, description: string, trigger: string, has_html: bool, webhook: bool}|null
     */
    public static function find(string $id): ?array
    {
        foreach (self::all() as $template) {
            if ($template['id'] === $id) {
                return $template;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public static function webhookTemplateIds(): array
    {
        $ids = [];
        foreach (self::all() as $template) {
            if ($template['webhook']) {
                $ids[] = $template['id'];
            }
        }

        return $ids;
    }

    /**
     * @return list<string>
     */
    public static function variables(string $id): array
    {
        $common = ['{{name}}', '{{email}}', '{{base_url}}', '{{login_url}}', '{{password}}'];
        $course = ['{{course_title}}', '{{cover_url}}', '{{logo_url}}', '{{course_page_url}}', '{{expires_label}}'];

        return match ($id) {
            'demo', 'reminder_demo_expiring'
                => array_merge($common, $course),
            'paid' => array_merge(
                ['{{name}}', '{{email}}', '{{base_url}}', '{{login_url}}', '{{forgot_url}}'],
                ['{{course_title}}', '{{cover_url}}', '{{logo_url}}', '{{course_page_url}}']
            ),
            'reminder_demo_no_login', 'reminder_demo_no_lesson'
                => array_merge($common, array_diff($course, ['{{expires_label}}'])),
            'sale_demo_discount_24h', 'sale_demo_discount_3h',
            'sale_crosssell_50_offer', 'sale_crosssell_50_reminder',
            'bf2026_announce', 'bf2026_reminder', 'bf2026_last_day', 'bf2026_hours_left',
            'xmas2026_announce', 'xmas2026_reminder', 'xmas2026_two_days', 'xmas2026_last_day',
            'v2_offer_open', 'v2_value_story', 'v2_value_proof', 'v2_offer_final', 'v2_demo_reopen'
                => ['{{name}}', '{{course_title}}', '{{cover_url}}', '{{logo_url}}', '{{buy_url}}', '{{coupon_code}}', '{{unsubscribe_url}}'],
            'magic' => ['{{name}}', '{{magic_link}}', '{{magic_link_hours}}'],
            'reset' => ['{{reset_link}}'],
            'admin_invite' => [
                '{{name}}',
                '{{email}}',
                '{{base_url}}',
                '{{login_url}}',
                '{{password}}',
                '{{password_line}}',
                '{{permissions_list}}',
                '{{forgot_url}}',
            ],
            'login_credentials' => [
                '{{name}}',
                '{{email}}',
                '{{base_url}}',
                '{{login_url}}',
                '{{password}}',
                '{{password_line}}',
                '{{forgot_url}}',
                '{{recover_help_url}}',
                '{{account_url}}',
            ],
            'test' => ['{{base_url}}'],
            default => $common,
        };
    }

    /**
     * @param array<string, scalar|null> $context
     * @return array{subject: string, text: string, html: ?string}
     */
    public static function builtInMessage(string $id, array $context): array
    {
        if ($id === 'test') {
            return [
                'subject' => 'WWM Cabinet test email',
                'text' => "This is a test message from WWM Cabinet.\n\nIf you received it, SMTP is working.\n",
                'html' => null,
            ];
        }

        $vars = self::contextToVars($id, $context);
        $draft = EmailTemplateDrafts::draft($id);

        $message = [
            'subject' => EmailTemplateRenderer::applyVars($draft['subject'], $vars),
            'text' => EmailTemplateRenderer::applyVars($draft['text'], $vars),
            'html' => $draft['html'] !== null
                ? EmailTemplateRenderer::applyVarsHtml($draft['html'], $vars)
                : null,
        ];

        $message['html'] = EmailTemplateDrafts::finalizeHtml($message['html'], $vars);
        if ($message['html'] !== null) {
            $message['html'] = wwm_email_ensure_cover_row(
                wwm_repair_email_html($message['html']),
                $vars['cover_url'] ?? ''
            );
        }

        return $message;
    }

    /**
     * @param array<string, scalar|null> $context
     * @return array<string, string>
     */
    private static function contextToVars(string $id, array $context): array
    {
        $name = trim((string)($context['name'] ?? ''));
        $email = (string)($context['email'] ?? '');
        $courseTitle = (string)($context['course_title'] ?? '');
        $coverUrl = isset($context['cover_url']) ? trim((string)$context['cover_url']) : '';
        $coursePageUrl = isset($context['course_page_url']) ? trim((string)$context['course_page_url']) : '';
        $loginUrl = (string)($context['login_url'] ?? wwm_base_url() . '/login');
        $password = trim((string)($context['password'] ?? ''));
        $expiresLabel = (string)($context['expires_label'] ?? '');
        $buyUrl = trim((string)($context['buy_url'] ?? $context['course_page_url'] ?? ''));
        $couponCode = trim((string)($context['coupon_code'] ?? ''));
        if ($couponCode === '') {
            $couponCode = in_array($id, ['sale_crosssell_50_offer', 'sale_crosssell_50_reminder'], true)
                ? MarketingEmailDelivery::crosssellCouponCode()
                : 'SPECWWM4';
        }
        $magicLink = (string)($context['magic_link'] ?? wwm_base_url() . '/auth/magic?token=sample');
        $resetLink = (string)($context['reset_link'] ?? wwm_base_url() . '/reset?token=sample');

        if ($password === '' && in_array($id, ['demo', 'reminder_demo_no_login', 'reminder_demo_no_lesson', 'reminder_demo_expiring'], true)) {
            $password = '';
        }
        $permissionsList = trim((string)($context['permissions_list'] ?? ''));
        $passwordLine = trim((string)($context['password_line'] ?? ''));
        $forgotUrl = trim((string)($context['forgot_url'] ?? wwm_base_url() . '/forgot'));
        if ($passwordLine === '' && $id === 'admin_invite') {
            $passwordLine = 'Use your existing account password.';
        }
        if ($passwordLine === '' && $id === 'login_credentials') {
            $passwordLine = $password !== ''
                ? 'Password: ' . $password
                : 'Password: use the reset link below if you forgot it.';
        }
        if ($permissionsList === '' && $id === 'admin_invite') {
            $permissionsList = 'Administrator';
        }
        $recoverHelpUrl = trim((string)($context['recover_help_url'] ?? wwm_base_url() . '/help/recover-access'));
        $accountUrl = trim((string)($context['account_url'] ?? wwm_base_url() . '/account'));
        if ($expiresLabel === '' && in_array($id, ['demo'], true)) {
            $expiresLabel = gmdate('M j, Y H:i', time() + 48 * 3600) . ' UTC';
        }
        if ($expiresLabel === '' && $id === 'reminder_demo_expiring') {
            $expiresLabel = gmdate('M j, Y H:i', time() + 12 * 3600) . ' UTC';
        }

        return EmailTemplateRenderer::normalizeVars([
            'name' => $name,
            'email' => $email,
            'course_title' => $courseTitle,
            'cover_url' => $coverUrl,
            'logo_url' => wwm_email_logo_url_for_template($id),
            'course_page_url' => $coursePageUrl,
            'login_url' => $loginUrl,
            'password' => $password,
            'expires_label' => $expiresLabel,
            'buy_url' => $buyUrl,
            'coupon_code' => $couponCode,
            'coupon_expires_label' => (string)($context['coupon_expires_label'] ?? 'in 24 hours'),
            'sale_intro' => (string)($context['sale_intro'] ?? ('Your demo of ' . $courseTitle . ' is still here.')),
            'expiring_subject' => (string)($context['expiring_subject'] ?? 'Your demo ends soon'),
            'expiring_heading' => (string)($context['expiring_heading'] ?? 'Your demo ends soon'),
            'expiring_line' => (string)($context['expiring_line'] ?? 'Your demo access will not last much longer.'),
            'magic_link' => $magicLink,
            'reset_link' => $resetLink,
            'magic_link_hours' => (string)max(1, (int)(\Wwm\Models\LoginLink::ttlSeconds() / 3600)),
            'permissions_list' => $permissionsList,
            'password_line' => $passwordLine,
            'forgot_url' => $forgotUrl,
            'recover_help_url' => $recoverHelpUrl,
            'account_url' => $accountUrl,
        ]);
    }

    /**
     * @return array{subject: string, text: string, html: ?string}
     */
    public static function preview(string $id): array
    {
        return EmailTemplateRenderer::render($id, self::sampleContext($id));
    }

    /**
     * @return array{subject: string, text: string, html: ?string}
     */
    public static function placeholderDraft(string $id): array
    {
        if ($id === 'test') {
            return [
                'subject' => 'WWM Cabinet test email',
                'text' => "This is a test message from WWM Cabinet.\n\nIf you received it, SMTP is working.\n",
                'html' => null,
            ];
        }

        return EmailTemplateDrafts::draft($id);
    }

    /**
     * @return array{
     *   name: string,
     *   email: string,
     *   course_title: string,
     *   cover_url: string,
     *   logo_url: string,
     *   course_page_url: string,
     *   login_url: string,
     *   expires_label: string,
     *   password: string,
     *   magic_link: string,
     *   reset_link: string,
     *   buy_url: string,
     *   coupon_code: string
     * }
     */
    public static function sampleContext(?string $templateId = null): array
    {
        $catalog = new CourseCatalog();
        $course = $catalog->getAdmin('elke-en') ?? $catalog->getAdmin('alvaro') ?? [];
        $courseTitle = (string)($course['title'] ?? 'Elke Memmler\'s video course \'Watercolor Expressionism\'');
        $coverUrl = wwm_email_sample_cover_url();
        $coursePageUrl = trim((string)($course['buy_url'] ?? ''));
        if ($coursePageUrl !== '' && !str_starts_with($coursePageUrl, 'https://')) {
            $coursePageUrl = 'https://worldwatercolormasters.art/elke-memmler';
        }
        $password = trim((string)(wwm_config()['demo_default_password'] ?? ''));
        if ($password === '') {
            $password = 'sample-password';
        }
        $isCrossSell = in_array($templateId, ['sale_crosssell_50_offer', 'sale_crosssell_50_reminder'], true);
        $couponCode = $isCrossSell ? MarketingEmailDelivery::crosssellCouponCode() : 'SPECWWM4';
        if ($isCrossSell && $coursePageUrl !== '' && str_starts_with($coursePageUrl, 'https://')) {
            $sep = str_contains($coursePageUrl, '?') ? '&' : '?';
            $coursePageUrl .= $sep . http_build_query([
                'promo' => $couponCode,
                'utm_source' => 'email',
                'utm_campaign' => 'cross-sell',
            ], '', '&', PHP_QUERY_RFC3986);
        }

        $loginUrl = $templateId === 'paid'
            ? wwm_base_url() . '/auth/magic?token=sample-token-for-preview'
            : wwm_login_url('student@example.com', $password, '/c/elke-en/1');

        return [
            'name' => 'Alexandra',
            'email' => 'student@example.com',
            'course_title' => $courseTitle,
            'cover_url' => $coverUrl,
            'logo_url' => wwm_email_logo_url_for_template($templateId ?? ''),
            'course_page_url' => $coursePageUrl ?? '',
            'login_url' => $loginUrl,
            'expires_label' => gmdate('M j, Y H:i', time() + 12 * 3600) . ' UTC',
            'password' => $password,
            'magic_link' => wwm_base_url() . '/auth/magic?token=sample-token-for-preview',
            'reset_link' => wwm_base_url() . '/reset?token=sample-token-for-preview',
            'buy_url' => $coursePageUrl ?? '',
            'coupon_code' => $couponCode,
        ];
    }
}
