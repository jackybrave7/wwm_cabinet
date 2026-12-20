<?php
declare(strict_types=1);

namespace Wwm\Services;

final class EmailTemplateDrafts
{
    /**
     * @return array{subject: string, text: string, html: ?string}
     */
    public static function draft(string $id): array
    {
        return match ($id) {
            'demo' => [
                'subject' => '{{name}}, your free demo is ready — start {{course_title}} now',
                'text' => implode("\n", [
                    'Hello {{name}},',
                    '',
                    'Your demo access to "{{course_title}}" is ready.',
                    '',
                    'Open this one-time sign-in link (no password in the email):',
                    '{{login_url}}',
                    '',
                    'Demo access is active until {{expires_label}}.',
                    '',
                    'World Watercolor Masters',
                ]),
                'html' => self::layoutDraft(
                    'Your demo access',
                    implode('', [
                        self::paragraph('Hello {{name}},'),
                        self::paragraph('Your demo access to <span style="font-weight:700;">{{course_title}}</span> is ready.'),
                        self::paragraph('Demo access is active until <strong>{{expires_label}}</strong>.'),
                        self::button('{{login_url}}', 'Watch the demo lesson'),
                        self::courseLinkDraft(),
                        self::supportBlock(),
                    ])
                ),
            ],
            'paid' => [
                'subject' => 'Your course access — World Watercolor Masters',
                'text' => implode("\n", [
                    'Hello {{name}},',
                    '',
                    'Thank you for your purchase!',
                    '',
                    'Your full access to "{{course_title}}" is ready.',
                    '',
                    'Sign in with this one-time link (valid for 7 days):',
                    '{{login_url}}',
                    '',
                    'Forgot your password?',
                    '{{forgot_url}}',
                    '',
                    'Don\'t see the email? Check your Spam folder or write to support@worldwatercolormasters.art',
                    '',
                    'Questions? support@worldwatercolormasters.art',
                    '',
                    'Happy painting!',
                    'World Watercolor Masters',
                ]),
                'html' => self::layoutDraft(
                    'Your full course access',
                    implode('', [
                        self::paragraph('Hello {{name}},'),
                        self::paragraph(
                            'Thank you for your purchase! Your full access to <span style="font-weight:700;">{{course_title}}</span> is ready.'
                        ),
                        self::button('{{login_url}}', 'Sign in'),
                        self::paragraph(
                            'This sign-in link works once and stays valid for 7 days. '
                            . '<a href="{{forgot_url}}" style="color:#b81e16;text-decoration:underline;">Forgot password?</a>'
                        ),
                        self::paragraph(
                            'Don\'t see the email? Check your Spam folder or write to '
                            . '<a href="mailto:support@worldwatercolormasters.art" style="color:#b81e16;text-decoration:underline;">support@worldwatercolormasters.art</a>.'
                        ),
                        self::courseLinkDraft(),
                        self::supportBlock(),
                    ])
                ),
            ],
            'reminder_demo_no_login' => [
                'subject' => 'Your demo is waiting — World Watercolor Masters',
                'text' => implode("\n", [
                    'Hello {{name}},',
                    '',
                    'You requested demo access to "{{course_title}}", but you have not opened the demo lesson yet.',
                    '',
                    'Your demo is still active until {{expires_label}}. Sign in and watch the first lesson:',
                    '{{login_url}}',
                    '',
                    'Questions? support@worldwatercolormasters.art',
                    '',
                    'World Watercolor Masters',
                ]),
                'html' => self::layoutDraft(
                    'Your demo is waiting',
                    implode('', [
                        self::paragraph('Hello {{name}},'),
                        self::paragraph(
                            'You requested demo access to <span style="font-weight:700;">{{course_title}}</span>, '
                            . 'but you have not opened the demo lesson yet.'
                        ),
                        self::paragraph(
                            'Your demo is still active — sign in and take a few minutes to watch the first lesson while it is available.'
                        ),
                        self::button('{{login_url}}', 'Open my demo lesson'),
                        self::courseLinkDraft(),
                        self::supportBlock(),
                    ])
                ),
            ],
            'reminder_demo_no_lesson' => [
                // Kept for AVO / legacy samples; funnel uses reminder_demo_no_login only (flow_revision 4).
                'subject' => 'Your demo is waiting — {{course_title}}',
                'text' => implode("\n", [
                    'Hello {{name}},',
                    '',
                    'You requested demo access to "{{course_title}}", but it looks like you have not opened the lesson yet.',
                    '',
                    'Your demo is still active — take a few minutes to watch the first lesson:',
                    '{{login_url}}',
                    '',
                    'Manual sign-in:',
                    '{{base_url}}/login',
                    'Login: {{email}}',
                    'Password: {{password}}',
                    '',
                    'Questions? support@worldwatercolormasters.art',
                    '',
                    'World Watercolor Masters',
                ]),
                'html' => self::layoutDraft(
                    'Your demo lesson<br>is still waiting',
                    implode('', [
                        self::paragraph('Hello {{name}},'),
                        self::paragraph(
                            'You requested demo access to <span style="font-weight:700;">{{course_title}}</span>, '
                            . 'but it looks like you have not opened the lesson yet.'
                        ),
                        self::paragraph(
                            'Your demo is still active — take a few minutes to watch the first lesson while it is available.'
                        ),
                        self::button('{{login_url}}', 'Open my demo lesson'),
                        self::credentialsBoxDraft(false),
                        self::courseLinkDraft(),
                        self::supportBlock(),
                    ])
                ),
            ],
            'reminder_demo_expiring' => [
                'subject' => '{{expiring_subject}}',
                'text' => implode("\n", [
                    'Hello {{name}},',
                    '',
                    '{{expiring_line}}',
                    '',
                    'Demo access ends {{expires_label}}.',
                    '',
                    '{{login_url}}',
                    '',
                    'Questions? support@worldwatercolormasters.art',
                    '',
                    'World Watercolor Masters',
                ]),
                'html' => self::layoutDraft(
                    '{{expiring_heading}}',
                    implode('', [
                        self::paragraph('Hello {{name}},'),
                        self::paragraph('{{expiring_line}}'),
                        self::paragraph('Demo access ends <strong>{{expires_label}}</strong>.'),
                        self::button('{{login_url}}', 'Open the demo lesson'),
                        self::courseLinkDraft(),
                        self::supportBlock(),
                    ])
                ),
            ],
            'sale_demo_discount_24h' => [
                'subject' => '{{name}}, your exclusive 40% off ({{coupon_code}}) expires in 24 hours',
                'text' => implode("\n", [
                    'Hi {{name}},',
                    '',
                    '{{sale_intro}}',
                    '',
                    'We have reserved a 40% discount on full course access — just for you.',
                    '',
                    'Your coupon code: {{coupon_code}}',
                    'This offer expires {{coupon_expires_label}}.',
                    '',
                    'Get full access now:',
                    '{{buy_url}}',
                    '',
                    'Questions? support@worldwatercolormasters.art',
                    '',
                    'Happy painting!',
                    'World Watercolor Masters',
                ]),
                'html' => self::layoutDraft(
                    'Save 40% on<br>full course access',
                    implode('', [
                        self::paragraph('Hi {{name}},'),
                        self::paragraph('{{sale_intro}}'),
                        self::paragraph(
                            'We have reserved an exclusive <strong>40% discount</strong> on full course access — just for you.'
                        ),
                        self::couponBoxDraft('Expires {{coupon_expires_label}}'),
                        self::button('{{buy_url}}', 'Get Full Access Now & Save 40%'),
                        self::supportBlock(),
                    ])
                ),
            ],
            'sale_demo_discount_3h' => [
                'subject' => '{{name}}, final call: 40% off ({{coupon_code}}) — only 3 hours left',
                'text' => implode("\n", [
                    'Hi {{name}},',
                    '',
                    'This is your final reminder: your 40% discount on "{{course_title}}" expires {{coupon_expires_label}}.',
                    '',
                    'Your coupon code: {{coupon_code}}',
                    '',
                    'If you do not act now, you will miss:',
                    '- Full video course access with all lessons',
                    '- Step-by-step guidance from Elke Memmler',
                    '- Your reserved 40% discount',
                    '- Lifetime access to course materials',
                    '',
                    'Get instant access now:',
                    '{{buy_url}}',
                    '',
                    'Questions? support@worldwatercolormasters.art',
                    '',
                    'World Watercolor Masters',
                ]),
                'html' => self::layoutDraft(
                    'Only 3 hours left',
                    implode('', [
                        self::paragraph('Hi {{name}},'),
                        self::paragraph(
                            'This is your <strong>final reminder</strong>: your 40% discount on '
                            . '<span style="font-weight:700;">{{course_title}}</span> expires in <strong>3 hours</strong>.'
                        ),
                        self::couponBoxDraft('Use this code before time runs out'),
                        self::bulletList([
                            'Full video course access with all lessons',
                            'Step-by-step guidance from Elke Memmler',
                            'Your reserved 40% discount',
                            'Lifetime access to course materials',
                        ]),
                        self::button('{{buy_url}}', 'Get Instant Access & Save 40%'),
                        self::supportBlock(),
                    ])
                ),
            ],
            'sale_crosssell_50_offer' => [
                'subject' => '{{name}}, 50% off {{course_title}} — code {{coupon_code}} (48 hours)',
                'text' => implode("\n", [
                    'Hi {{name}},',
                    '',
                    'You might enjoy another course from our masters: "{{course_title}}".',
                    '',
                    'For the next 48 hours you have 50% off full access.',
                    '',
                    'Your coupon code: {{coupon_code}}',
                    '',
                    'Get the course:',
                    '{{buy_url}}',
                    '',
                    'Questions? support@worldwatercolormasters.art',
                    '',
                    'Unsubscribe from marketing emails: {{unsubscribe_url}}',
                    '',
                    'World Watercolor Masters',
                ]),
                'html' => self::layoutDraft(
                    '50% off for 48 hours',
                    implode('', [
                        self::paragraph('Hi {{name}},'),
                        self::paragraph(
                            'Discover <span style="font-weight:700;">{{course_title}}</span> — '
                            . 'a full video course from World Watercolor Masters.'
                        ),
                        self::paragraph(
                            'For the next <strong>48 hours</strong> you have an exclusive <strong>50% discount</strong> on full access.'
                        ),
                        self::couponBoxDraft('Valid 48 hours — use at checkout'),
                        self::button('{{buy_url}}', 'Get the course — save 50%'),
                        self::supportBlock(),
                        self::paragraph(
                            '<span style="font-size:12px;color:#666;">'
                            . '<a href="{{unsubscribe_url}}">Unsubscribe</a> from marketing emails.</span>'
                        ),
                    ])
                ),
            ],
            'sale_crosssell_50_reminder' => [
                'subject' => '{{name}}, last hours: 50% off {{course_title}} ({{coupon_code}})',
                'text' => implode("\n", [
                    'Hi {{name}},',
                    '',
                    'Your 50% discount on "{{course_title}}" ends in about 5 hours.',
                    '',
                    'Coupon code: {{coupon_code}}',
                    '',
                    '{{buy_url}}',
                    '',
                    'Unsubscribe: {{unsubscribe_url}}',
                    '',
                    'World Watercolor Masters',
                ]),
                'html' => self::layoutDraft(
                    '5 hours left on your 50% off',
                    implode('', [
                        self::paragraph('Hi {{name}},'),
                        self::paragraph(
                            'Quick reminder: your <strong>50% discount</strong> on '
                            . '<span style="font-weight:700;">{{course_title}}</span> '
                            . 'expires in about <strong>5 hours</strong>.'
                        ),
                        self::couponBoxDraft('Code expires soon'),
                        self::button('{{buy_url}}', 'Use {{coupon_code}} now'),
                        self::supportBlock(),
                        self::paragraph(
                            '<span style="font-size:12px;color:#666;">'
                            . '<a href="{{unsubscribe_url}}">Unsubscribe</a> from marketing emails.</span>'
                        ),
                    ])
                ),
            ],
            'bf2026_announce' => self::bfLetter(
                'Black Friday: 50% off every course',
                'Black Friday — 50% off',
                'Every course is half price. Open the one you want — the discount is already on that page. There is no coupon code.'
            ),
            'bf2026_reminder' => self::bfLetter(
                'In case you missed it: 50% off every course',
                'In case you missed it',
                'Yesterday we opened Black Friday. Every course is still half price, and the discount is on the course page. There is no coupon code.'
            ),
            'bf2026_last_day' => self::bfLetter(
                'Last day: 50% off every course',
                'Last day',
                'Today is the last day of Black Friday. Every course is half price on its own page. There is no coupon code.'
            ),
            'bf2026_hours_left' => self::bfLetter(
                'A few hours left: 50% off every course',
                'A few hours left',
                'Black Friday ends tonight. Every course is still half price on its own page. There is no coupon code.'
            ),
            'xmas2026_announce' => self::xmasLetter(
                'Christmas: 50% off every course',
                'A Christmas offer — 50% off',
                'For Christmas, every course is half price through December 24. Open the one you want — the discount is already on that page. There is no coupon code.'
            ),
            'xmas2026_reminder' => self::xmasLetter(
                'Still open: 50% off every course',
                'Still half price',
                'The Christmas offer is still open. Every course is half price on its own page, through December 24. There is no coupon code.'
            ),
            'xmas2026_two_days' => self::xmasLetter(
                'Two days left: 50% off every course',
                'Two days left',
                'Two days left. The Christmas offer ends on December 24, and every course is still half price on its own page. There is no coupon code.'
            ),
            'xmas2026_last_day' => self::xmasLetter(
                'Last day: 50% off every course',
                'Last day — December 24',
                'Today, December 24, is the last day. Every course is half price on its own page until the end of the day. There is no coupon code.'
            ),
            'magic' => [
                'subject' => 'Your sign-in link — World Watercolor Masters',
                'text' => implode("\n", [
                    'Hello {{name}},',
                    '',
                    'Open this link to sign in to your account:',
                    '{{magic_link}}',
                    '',
                    'The link is single-use and expires in {{magic_link_hours}} hours.',
                    '',
                    'If you did not request this, you can ignore this email.',
                    '',
                    'World Watercolor Masters',
                ]),
                'html' => null,
            ],
            'reset' => [
                'subject' => 'Reset your WWM password',
                'text' => implode("\n", [
                    'Hello {{name}},',
                    '',
                    'Open this link to set a new password. It works for 1 hour:',
                    '{{reset_link}}',
                    '',
                    'If you did not ask for this, you can ignore the email.',
                    '',
                    'World Watercolor Masters',
                ]),
                'html' => self::layoutDraft(
                    'Reset your password',
                    implode('', [
                        self::paragraph('Hello {{name}},'),
                        self::paragraph('Open this link to set a new password. It works for 1 hour and can be used once.'),
                        self::button('{{reset_link}}', 'Set a new password'),
                        self::paragraph('If you did not ask for this, you can ignore the email.'),
                    ])
                ),
            ],
            'login_credentials' => [
                'subject' => 'Your new WWM sign-in details',
                'text' => implode("\n", [
                    'Hello {{name}},',
                    '',
                    'A World Watercolor Masters administrator has reset your cabinet password — most likely because you asked for help signing in.',
                    'Your new sign-in details are below.',
                    '',
                    'Sign in (your email may be prefilled):',
                    '{{login_url}}',
                    '',
                    'Manual sign-in: {{base_url}}/login',
                    'Email: {{email}}',
                    '{{password_line}}',
                    '',
                    'Forgot or want to change your password?',
                    '- Not signed in: request a reset at {{forgot_url}}',
                    '- Step-by-step guide (screenshots): {{recover_help_url}}',
                    '- Already signed in: open Account → {{account_url}}',
                    '',
                    'Questions? support@worldwatercolormasters.art',
                    '',
                    'World Watercolor Masters',
                ]),
                'html' => self::adminLayoutDraft(
                    'Your sign-in details',
                    implode('', [
                        self::paragraph('Hello {{name}},'),
                        self::paragraph(
                            'A <strong>World Watercolor Masters</strong> administrator has reset your cabinet password '
                            . '— most likely because you asked for help signing in. '
                            . 'Use the <strong>new</strong> details below to sign in at '
                            . '<strong>my.worldwatercolormasters.art</strong>.'
                        ),
                        self::button('{{login_url}}', 'Sign in to your cabinet'),
                        self::studentLoginCredentialsBoxDraft(),
                        self::studentPasswordHelpDraft(),
                        self::supportBlock(),
                    ])
                ),
            ],
            'admin_invite' => [
                'subject' => 'Your administrator access — World Watercolor Masters',
                'text' => implode("\n", [
                    'Hello {{name}},',
                    '',
                    'You have been granted administrator access to the WWM student cabinet.',
                    '',
                    'Permissions: {{permissions_list}}',
                    '',
                    'Open the admin panel (sign-in may be prefilled):',
                    '{{login_url}}',
                    '',
                    'Manual sign-in: {{base_url}}/login',
                    'Email: {{email}}',
                    '{{password_line}}',
                    '',
                    'World Watercolor Masters',
                ]),
                'html' => self::adminLayoutDraft(
                    'Administrator access',
                    implode('', [
                        self::paragraph('Hello {{name}},'),
                        self::paragraph(
                            'You have been granted <strong>administrator access</strong> to the WWM cabinet.'
                        ),
                        self::paragraph('<strong>Permissions:</strong> {{permissions_list}}'),
                        self::button('{{login_url}}', 'Open admin panel'),
                        self::adminCredentialsBoxDraft(),
                        self::supportBlock(),
                    ])
                ),
            ],
            'v2_offer_open' => self::v2Letter(
                '{{name}}, 40% off {{course_title}} — code {{coupon_code}}',
                '40% off the full course',
                [
                    '{{sale_intro}}',
                    'The full course is 40% off for the next 24 hours. Your code is {{coupon_code}}.',
                    'Open the lesson first if you have not watched it yet. The price is the same either way.',
                ],
                'Get full access — 40% off',
                true
            ),
            'v2_value_story' => self::v2Letter(
                '{{name}}, what you paint in {{course_title}}',
                'Two paintings, from the first drawing',
                [
                    'Elke paints two pictures in this course, from the first light drawing to the last wash.',
                    'You watch how she chooses the colors, places the light, and builds the flower.',
                    'When you want the whole course, the code is still {{coupon_code}} (40% off).',
                ],
                'See the full course',
                true
            ),
            'v2_value_proof' => self::v2Letter(
                '{{name}}, a note before you decide',
                'If it is not what you expected',
                [
                    'If it is not what you expected — write to us within 30 days and we will refund every cent.',
                    'The materials for the paintings are listed inside the course, next to the lessons.',
                    'Your 40% code is {{coupon_code}}.',
                ],
                'Use code {{coupon_code}}',
                true
            ),
            'v2_offer_final' => self::v2Letter(
                '{{name}}, about 3 hours left on your 40% code',
                'About 3 hours left',
                [
                    'This is the last note about the 40% off {{course_title}}.',
                    'The code {{coupon_code}} ends in about 3 hours.',
                ],
                'Use the code now',
                true
            ),
            'v2_demo_reopen' => self::v2Letter(
                '{{name}}, your demo of {{course_title}} is open again',
                'Your demo is open again',
                [
                    'You can watch the demo lesson again. Take the time you need.',
                    'If you want the full course, the code {{coupon_code}} is 40% off.',
                ],
                'Watch the demo',
                false,
                '{{login_url}}'
            ),
            default => throw new \InvalidArgumentException('Unknown email template: ' . $id),
        };
    }

    /**
     * @param array<string, string> $vars
     */
    public static function finalizeHtml(?string $html, array $vars): ?string
    {
        if ($html === null || $html === '') {
            return $html;
        }

        if (trim((string)($vars['cover_url'] ?? '')) === '') {
            $html = (string)preg_replace('/<!-- cover:start -->.*?<!-- cover:end -->/s', '', $html);
        }
        if (trim((string)($vars['course_page_url'] ?? '')) === '') {
            $html = (string)preg_replace('/<!-- course-link:start -->.*?<!-- course-link:end -->/s', '', $html);
        }

        return $html;
    }

    private static function adminLayoutDraft(string $titleHtml, string $bodyHtml): string
    {
        $plainTitle = strip_tags(str_replace('<br>', ' ', $titleHtml));

        return '<!DOCTYPE html>'
            . '<html lang="en"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
            . '<title>' . $plainTitle . '</title>'
            . wwm_email_font_link_tag()
            . wwm_email_head_styles()
            . '</head>'
            . '<body style="margin:0;padding:0;background:#faf6f0;font-family:Arial,Helvetica,sans-serif;color:#0a0a0a;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#faf6f0;">'
            . '<tr><td align="center" style="padding:32px 16px;">'
            . '<table role="presentation" class="wrapper" width="600" cellpadding="0" cellspacing="0" border="0" '
            . 'style="width:600px;max-width:600px;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 12px 40px rgba(10,10,10,0.08);">'
            . self::logoRowDraft()
            . '<tr><td class="pad" style="padding:8px 40px 20px;background:#ffffff;">'
            . '<h1 class="email-title" style="' . wwm_email_title_inline_style() . '">'
            . $titleHtml . '</h1>'
            . '</td></tr>'
            . '<tr><td class="pad" style="padding:0 40px 24px;background:#ffffff;">' . $bodyHtml . '</td></tr>'
            . self::footerRow()
            . '</table></td></tr></table></body></html>';
    }

    private static function studentLoginCredentialsBoxDraft(): string
    {
        return '<!-- credentials:start -->'
            . '<div style="margin-top:8px;padding:20px 24px;background:#faf6f0;border-radius:8px;border:1px solid #e5e5e5;">'
            . '<p style="margin:0 0 12px;font-size:15px;font-weight:700;color:#1a110a;text-transform:uppercase;'
            . 'letter-spacing:0.04em;">Sign-in details</p>'
            . '<p style="margin:0 0 8px;font-size:16px;line-height:1.5;color:#2a2a2a;">'
            . '<strong>Email:</strong> {{email}}</p>'
            . '<p style="margin:0;font-size:16px;line-height:1.5;color:#2a2a2a;">{{password_line}}</p>'
            . '</div><!-- credentials:end -->';
    }

    private static function studentPasswordHelpDraft(): string
    {
        return '<div style="margin:20px 0 0;padding:16px 20px;background:#fff8f6;border-radius:8px;border:1px solid #f0d8d3;">'
            . '<p style="margin:0 0 10px;font-size:15px;font-weight:700;color:#1a110a;">Forgot or want to change your password?</p>'
            . '<p style="margin:0 0 8px;font-size:15px;line-height:1.55;color:#2a2a2a;">'
            . '<strong>Not signed in:</strong> request a reset at '
            . '<a href="{{forgot_url}}" style="color:#b81e16;text-decoration:underline;">{{forgot_url}}</a>. '
            . 'See our <a href="{{recover_help_url}}" style="color:#b81e16;text-decoration:underline;">step-by-step guide</a> '
            . 'with screenshots (spam folder, expired links, and more).</p>'
            . '<p style="margin:0;font-size:15px;line-height:1.55;color:#2a2a2a;">'
            . '<strong>Already signed in:</strong> open '
            . '<a href="{{account_url}}" style="color:#b81e16;text-decoration:underline;">Account</a> '
            . 'in the top menu and update your password anytime.</p>'
            . '</div>';
    }

    private static function adminCredentialsBoxDraft(): string
    {
        return '<!-- credentials:start -->'
            . '<div style="margin-top:8px;padding:20px 24px;background:#faf6f0;border-radius:8px;border:1px solid #e5e5e5;">'
            . '<p style="margin:0 0 12px;font-size:15px;font-weight:700;color:#1a110a;text-transform:uppercase;'
            . 'letter-spacing:0.04em;">Sign-in details</p>'
            . '<p style="margin:0 0 8px;font-size:16px;line-height:1.5;color:#2a2a2a;">'
            . '<strong>Email:</strong> {{email}}</p>'
            . '<p style="margin:0 0 8px;font-size:16px;line-height:1.5;color:#2a2a2a;">{{password_line}}</p>'
            . '<p style="margin:14px 0 0;font-size:14px;line-height:1.5;color:#6e6e6e;">'
            . 'Forgot your password? <a href="{{forgot_url}}" style="color:#b81e16;text-decoration:underline;">Reset it here</a>.</p>'
            . '</div><!-- credentials:end -->';
    }

    /**
     * @return array{subject: string, text: string, html: string}
     */
    private static function bfLetter(string $subject, string $heading, string $intro): array
    {
        $lines = ['Hi {{name}},', '', $intro, ''];
        $items = '';
        foreach (self::bfCourses() as $course) {
            $lines[] = $course['label'] . ' — ' . $course['price'];
            $lines[] = $course['url'];
            $lines[] = '';
            $items .= self::bfCourseRow($course);
        }
        $lines[] = 'Questions? support@worldwatercolormasters.art';
        $lines[] = '';
        $lines[] = 'World Watercolor Masters';

        $html = self::layoutDraft(
            $heading,
            implode('', [
                self::paragraph('Hi {{name}},'),
                self::paragraph(self::e($intro)),
                '<div style="margin:0 0 20px;padding:18px 20px;background:#000;border:2px solid #e8b84a;">'
                    . '<p style="margin:0 0 12px;font-size:13px;font-weight:800;letter-spacing:0.22em;text-transform:uppercase;color:#e8b84a;">Black Friday</p>'
                    . $items
                    . '</div>',
                self::supportBlock(),
            ])
        );
        $html = str_replace(
            [self::coverImageDraft(), self::subtitleDraft()],
            [self::bfBannerRow(), ''],
            $html
        );

        return [
            'subject' => $subject,
            'text' => implode("\n", $lines),
            'html' => $html,
        ];
    }

    /**
     * @return list<array{label: string, price: string, url: string, thumb: string, w: int, h: int}>
     */
    private static function bfCourses(): array
    {
        return [
            ['label' => 'Elke Memmler — Watercolor expressionism', 'price' => '$49.50 instead of $99', 'url' => 'https://worldwatercolormasters.art/elke-memmler', 'thumb' => 'elke.jpg', 'w' => 96, 'h' => 68],
            ['label' => 'Alvaro Castagnet — The Soul of Place', 'price' => '$49.50 instead of $99', 'url' => 'https://worldwatercolormasters.art/alvaro-castagnet', 'thumb' => 'alvaro.jpg', 'w' => 96, 'h' => 40],
            ['label' => 'Angus McEwan — Watercolor textures', 'price' => '$30 instead of $60', 'url' => 'https://worldwatercolormasters.art/angus-mcewan', 'thumb' => 'angus.jpg', 'w' => 96, 'h' => 81],
            ['label' => 'Alexander Votsmush — Watercolor worlds', 'price' => '$49.50 instead of $99', 'url' => 'https://worldwatercolormasters.art/votsmush', 'thumb' => 'votsmush.jpg', 'w' => 96, 'h' => 76],
            ['label' => 'La Fe — Watercolor roses', 'price' => '$49.50 instead of $99', 'url' => 'https://worldwatercolormasters.art/lafe', 'thumb' => 'lafe.jpg', 'w' => 96, 'h' => 112],
            ['label' => 'Nono Garcia — Glowing watercolors', 'price' => '$49.50 instead of $99', 'url' => 'https://worldwatercolormasters.art/nono-garcia', 'thumb' => 'nono.jpg', 'w' => 96, 'h' => 118],
        ];
    }

    /**
     * @return array{subject: string, text: string, html: string}
     */
    private static function xmasLetter(string $subject, string $heading, string $intro): array
    {
        $lines = ['Hi {{name}},', '', $intro, ''];
        $items = '';
        foreach (self::bfCourses() as $course) {
            $lines[] = $course['label'] . ' — ' . $course['price'];
            $lines[] = $course['url'];
            $lines[] = '';
            $items .= self::xmasCourseRow($course);
        }
        $saleUrl = 'https://worldwatercolormasters.art';
        $lines[] = 'Go to the sale';
        $lines[] = $saleUrl;
        $lines[] = '';
        $lines[] = 'Questions? support@worldwatercolormasters.art';
        $lines[] = '';
        $lines[] = 'World Watercolor Masters';

        $html = self::xmasLayout(
            $heading,
            implode('', [
                self::paragraph('Hi {{name}},'),
                self::paragraph(self::e($intro)),
                '<div style="margin:0 0 20px;padding:18px 20px;background:#1a3c34;border:2px solid #e4c27a;">'
                    . '<p style="margin:0 0 14px;font-size:13px;font-weight:800;letter-spacing:0.22em;text-transform:uppercase;color:#e4c27a;">&#10022; Christmas &#10022;</p>'
                    . $items
                    . '</div>',
                self::xmasSaleButton($saleUrl),
                self::supportBlock(),
            ])
        );

        return [
            'subject' => $subject,
            'text' => implode("\n", $lines),
            'html' => $html,
        ];
    }

    /**
     * Christmas letters use their own shell. Sent mail drops a cover row when
     * cover_url is empty, so the tree, ornaments, and reindeer stay outside that marker.
     */
    private static function xmasLayout(string $titleHtml, string $bodyHtml): string
    {
        $plainTitle = strip_tags(str_replace('<br>', ' ', $titleHtml));
        $banner = self::e(self::xmasAsset('banner.jpg'));
        $garland = self::e(self::xmasAsset('garland.jpg'));
        $headStyles = str_replace('background:#faf6f0;', 'background:#12352c;', wwm_email_head_styles());

        return '<!DOCTYPE html>'
            . '<html lang="en"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
            . '<title>' . $plainTitle . '</title>'
            . wwm_email_font_link_tag()
            . $headStyles
            . '</head>'
            . '<body style="margin:0;padding:0;background:#12352c;font-family:Arial,Helvetica,sans-serif;color:#0a0a0a;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#12352c;">'
            . '<tr><td align="center" style="padding:32px 16px;">'
            . '<table role="presentation" class="wrapper" width="600" cellpadding="0" cellspacing="0" border="0" '
            . 'style="width:600px;max-width:600px;background:#fff8ee;border-radius:12px;overflow:hidden;">'
            . '<tr><td style="padding:0;background:#12352c;line-height:0;">'
            . '<img src="' . $banner . '" width="600" height="338" alt="Christmas tree, ornaments, and a reindeer" '
            . 'style="display:block;width:100%;max-width:600px;height:auto;border:0;"></td></tr>'
            . '<tr><td style="padding:0;background:#12352c;line-height:0;">'
            . '<img src="' . $garland . '" width="600" height="103" alt="" '
            . 'style="display:block;width:100%;max-width:600px;height:auto;border:0;"></td></tr>'
            . '<tr><td class="pad" align="center" style="padding:20px 40px 4px;background:#fff8ee;width:100%;">'
            . wwm_email_logo_block_html()
            . '</td></tr>'
            . '<tr><td class="pad" style="padding:8px 40px 16px;background:#fff8ee;">'
            . '<h1 class="email-title" style="' . wwm_email_title_inline_style() . '">'
            . $titleHtml . '</h1>'
            . '<p style="margin:10px 0 0;font-size:15px;line-height:1.4;color:#8a6230;text-align:center;">50% off every course &middot; through December 24</p>'
            . '</td></tr>'
            . '<tr><td class="pad" style="padding:0 40px 24px;background:#fff8ee;">' . $bodyHtml . '</td></tr>'
            . '<tr><td class="pad" style="padding:24px 40px 32px;background:#0e241e;border-radius:0 0 12px 12px;">'
            . '<p style="margin:0 0 8px;font-size:15px;line-height:1.5;color:#f6f1e7;font-style:italic;">Happy painting!</p>'
            . '<p style="margin:0 0 4px;font-size:15px;line-height:1.5;color:#f6f1e7;">World Watercolor Masters</p>'
            . '<p style="margin:0;font-size:14px;line-height:1.5;color:#e4c27a;">'
            . '<a href="https://worldwatercolormasters.art" style="color:#e4c27a;text-decoration:underline;">'
            . 'worldwatercolormasters.art</a>'
            . ' · <a href="mailto:support@worldwatercolormasters.art" style="color:#e4c27a;text-decoration:underline;">'
            . 'support@worldwatercolormasters.art</a></p>'
            . '</td></tr>'
            . '</table></td></tr></table></body></html>';
    }

    /**
     * @param array{label: string, price: string, url: string, thumb: string, w: int, h: int} $course
     */
    private static function xmasCourseRow(array $course): string
    {
        $url = self::e($course['url']);
        $thumb = self::e(self::xmasAsset($course['thumb']));
        $w = 120;
        $h = 120;

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 14px;">'
            . '<tr>'
            . '<td width="' . ($w + 14) . '" valign="middle" style="width:' . ($w + 14) . 'px;padding:0 14px 0 0;">'
            . '<a href="' . $url . '" style="text-decoration:none;">'
            . '<img src="' . $thumb . '" width="' . $w . '" height="' . $h . '" alt="" '
            . 'style="display:block;width:' . $w . 'px;height:' . $h . 'px;border:0;">'
            . '</a></td>'
            . '<td valign="middle" style="font-size:16px;line-height:1.45;">'
            . '<a href="' . $url . '" style="color:#f0d48a;font-weight:700;text-decoration:underline;">'
            . self::e($course['label']) . '</a><br>'
            . '<span style="color:#f6f1e7;">' . self::e($course['price']) . '</span>'
            . '</td></tr></table>';
    }

    private static function bfAsset(string $file): string
    {
        return rtrim(wwm_base_url(), '/') . '/assets/email/bf2026/' . $file;
    }

    private static function xmasAsset(string $file): string
    {
        return rtrim(wwm_base_url(), '/') . '/assets/email/xmas2026/' . $file;
    }

    /** Wide closing button. The sale lives on the public homepage. */
    private static function xmasSaleButton(string $url): string
    {
        $href = self::e($url);

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 24px;">'
            . '<tr><td align="center" bgcolor="#e4c27a" style="background:#e4c27a;border-radius:8px;">'
            . '<a href="' . $href . '" target="_blank" '
            . 'style="display:block;padding:20px 24px;font-size:22px;line-height:1.2;font-weight:700;'
            . 'color:#1a3c34;text-decoration:none;font-family:Arial,Helvetica,sans-serif;">'
            . 'Go to the sale</a>'
            . '</td></tr></table>';
    }

    private static function bfBannerRow(): string
    {
        return '<!-- cover:start --><tr><td style="padding:0;background:#000;line-height:0;">'
            . '<img src="' . self::e(self::bfAsset('banner.jpg')) . '" width="600" height="300" alt="Black Friday, 50% off" '
            . 'style="display:block;width:100%;max-width:600px;height:auto;border:0;"></td></tr><!-- cover:end -->';
    }

    /**
     * @param array{label: string, price: string, url: string, thumb: string, w: int, h: int} $course
     */
    private static function bfCourseRow(array $course): string
    {
        $url = self::e($course['url']);
        $thumb = self::e(self::bfAsset($course['thumb']));
        $w = $course['w'];
        $h = $course['h'];

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 14px;">'
            . '<tr>'
            . '<td width="' . ($w + 14) . '" valign="middle" style="width:' . ($w + 14) . 'px;padding:0 14px 0 0;">'
            . '<a href="' . $url . '" style="text-decoration:none;">'
            . '<img src="' . $thumb . '" width="' . $w . '" height="' . $h . '" alt="" '
            . 'style="display:block;width:' . $w . 'px;height:auto;border:0;">'
            . '</a></td>'
            . '<td valign="middle" style="font-size:16px;line-height:1.45;">'
            . '<a href="' . $url . '" style="color:#e8b84a;font-weight:700;text-decoration:underline;">'
            . self::e($course['label']) . '</a><br>'
            . '<span style="color:#ffffff;">' . self::e($course['price']) . '</span>'
            . '</td></tr></table>';
    }

    private static function layoutDraft(string $titleHtml, string $bodyHtml): string
    {
        $plainTitle = strip_tags(str_replace('<br>', ' ', $titleHtml));

        return '<!DOCTYPE html>'
            . '<html lang="en"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
            . '<title>' . $plainTitle . '</title>'
            . wwm_email_font_link_tag()
            . wwm_email_head_styles()
            . '</head>'
            . '<body style="margin:0;padding:0;background:#faf6f0;font-family:Arial,Helvetica,sans-serif;color:#0a0a0a;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#faf6f0;">'
            . '<tr><td align="center" style="padding:32px 16px;">'
            . '<table role="presentation" class="wrapper" width="600" cellpadding="0" cellspacing="0" border="0" '
            . 'style="width:600px;max-width:600px;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 12px 40px rgba(10,10,10,0.08);">'
            . self::logoRowDraft()
            . '<tr><td class="pad" style="padding:8px 40px 20px;background:#ffffff;">'
            . '<h1 class="email-title" style="' . wwm_email_title_inline_style() . '">'
            . $titleHtml . '</h1>'
            . self::subtitleDraft()
            . '</td></tr>'
            . self::coverImageDraft()
            . '<tr><td class="pad" style="padding:0 40px 24px;background:#ffffff;">' . $bodyHtml . '</td></tr>'
            . self::footerRow()
            . '</table></td></tr></table></body></html>';
    }

    private static function logoRowDraft(): string
    {
        return wwm_email_logo_row_html();
    }

    private static function subtitleDraft(): string
    {
        return '<p style="margin:12px 0 0;font-size:15px;line-height:1.5;color:#6e6e6e;text-align:center;">'
            . '{{course_title}}</p>';
    }

    private static function coverImageDraft(): string
    {
        return '<!-- cover:start --><tr><td class="pad" style="padding:0 40px 24px;background:#ffffff;">'
            . '<img src="{{cover_url}}" width="520" alt="Course cover" '
            . 'style="width:100%;border-radius:8px;border:1px solid #e5e5e5;"></td></tr><!-- cover:end -->';
    }

    private static function credentialsBoxDraft(bool $showPasswordHint): string
    {
        $hint = $showPasswordHint
            ? '<p style="margin:14px 0 0;font-size:14px;line-height:1.5;color:#6e6e6e;">'
                . 'You can change your password anytime under Account after signing in.</p>'
            : '';

        return '<!-- credentials:start -->'
            . '<div style="margin-top:8px;padding:20px 24px;background:#faf6f0;border-radius:8px;border:1px solid #e5e5e5;">'
            . '<p style="margin:0 0 12px;font-size:15px;font-weight:700;color:#1a110a;text-transform:uppercase;'
            . 'letter-spacing:0.04em;">Sign-in details</p>'
            . '<p style="margin:0 0 8px;font-size:16px;line-height:1.5;color:#2a2a2a;">'
            . '<strong>Cabinet:</strong> <a href="{{base_url}}/login" target="_blank" style="color:#b81e16;text-decoration:underline;">'
            . 'Sign in to your cabinet</a></p>'
            . '<p style="margin:0 0 8px;font-size:16px;line-height:1.5;color:#2a2a2a;">'
            . '<strong>Email:</strong> {{email}}</p>'
            . '<p style="margin:0;font-size:16px;line-height:1.5;color:#2a2a2a;">'
            . '<strong>Password:</strong> {{password}}</p>'
            . $hint
            . '</div><!-- credentials:end -->';
    }

    private static function courseLinkDraft(): string
    {
        return '<!-- course-link:start -->'
            . self::spacer(8)
            . '<p style="margin:0 0 12px;font-size:16px;line-height:1.5;">'
            . '<a href="{{course_page_url}}" style="color:#b81e16;text-decoration:none;">'
            . 'Course description on the website →</a></p>'
            . '<!-- course-link:end -->';
    }

    private static function couponBoxDraft(string $note): string
    {
        return '<!-- coupon:start -->'
            . '<div style="margin:8px 0 20px;padding:20px 24px;text-align:center;background:#faf6f0;border-radius:8px;border:1px solid #e5e5e5;">'
            . '<p style="margin:0 0 8px;font-size:14px;line-height:1.4;color:#6e6e6e;text-transform:uppercase;'
            . 'letter-spacing:0.06em;">Your coupon code</p>'
            . '<p style="margin:0 0 8px;font-size:28px;line-height:1.2;font-weight:700;color:#e63027;'
            . 'letter-spacing:0.08em;">{{coupon_code}}</p>'
            . '<p style="margin:0;font-size:15px;line-height:1.5;color:#2a2a2a;">' . self::e($note) . '</p>'
            . '</div><!-- coupon:end -->';
    }

    /**
     * @param list<string> $items
     */
    private static function bulletList(array $items): string
    {
        $html = '<!-- benefits:start -->'
            . '<div style="margin:0 0 20px;padding:16px 20px;background:#fff8f6;border-radius:8px;border:1px solid #f0d8d3;">'
            . '<p style="margin:0 0 12px;font-size:15px;font-weight:700;color:#1a110a;">'
            . 'If you do not act now, you will miss:</p>';

        foreach ($items as $item) {
            $html .= '<p style="margin:0 0 10px;font-size:16px;line-height:1.5;color:#2a2a2a;">'
                . '<span style="color:#e63027;font-weight:700;padding-right:8px;">•</span>'
                . self::e($item) . '</p>';
        }

        return $html . '</div><!-- benefits:end -->';
    }

    private static function footerRow(): string
    {
        return '<tr><td class="pad" style="padding:24px 40px 32px;background:#1a110a;border-radius:0 0 12px 12px;">'
            . '<p style="margin:0 0 8px;font-size:15px;line-height:1.5;color:#faf6f0;font-style:italic;">Happy painting!</p>'
            . '<p style="margin:0 0 4px;font-size:15px;line-height:1.5;color:#faf6f0;">World Watercolor Masters</p>'
            . '<p style="margin:0;font-size:14px;line-height:1.5;color:#c8bdb3;">'
            . '<a href="https://worldwatercolormasters.art" style="color:#faf6f0;text-decoration:underline;">'
            . 'worldwatercolormasters.art</a>'
            . ' · <a href="mailto:support@worldwatercolormasters.art" style="color:#faf6f0;text-decoration:underline;">'
            . 'support@worldwatercolormasters.art</a></p>'
            . '</td></tr>';
    }

    /**
     * @param list<string> $lines
     * @return array{subject: string, text: string, html: ?string}
     */
    private static function v2Letter(
        string $subject,
        string $heading,
        array $lines,
        string $buttonLabel,
        bool $withCoupon,
        string $buttonUrl = '{{buy_url}}'
    ): array {
        $text = ['Hi {{name}},', ''];
        $html = [self::paragraph('Hi {{name}},')];
        foreach ($lines as $line) {
            $text[] = $line;
            $text[] = '';
            $html[] = self::paragraph($line);
        }
        if ($withCoupon) {
            $html[] = self::couponBoxDraft('Code {{coupon_code}}');
        }
        $text[] = $buttonUrl;
        $text[] = '';
        $text[] = 'World Watercolor Masters';
        $html[] = self::button($buttonUrl, $buttonLabel);
        $html[] = self::supportBlock();

        return [
            'subject' => $subject,
            'text' => implode("\n", $text),
            'html' => self::layoutDraft($heading, implode('', $html)),
        ];
    }

    private static function paragraph(string $html): string
    {
        return '<p style="margin:0 0 16px;font-size:17px;line-height:1.6;color:#2a2a2a;">' . $html . '</p>';
    }

    private static function spacer(int $px): string
    {
        return '<div style="height:' . $px . 'px;line-height:' . $px . 'px;font-size:0;">&nbsp;</div>';
    }

    private static function button(string $url, string $label): string
    {
        return wwm_email_button_html($url, $label);
    }

    private static function supportBlock(): string
    {
        return '<p style="margin:0;font-size:16px;line-height:1.5;color:#2a2a2a;">'
            . 'Questions? Email us at '
            . '<a href="mailto:support@worldwatercolormasters.art" style="color:#b81e16;text-decoration:none;">'
            . 'support@worldwatercolormasters.art</a></p>';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
