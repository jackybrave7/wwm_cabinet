<?php
declare(strict_types=1);

namespace Wwm\Controllers\Admin;

use Wwm\Auth\Password;
use Wwm\Auth\Session;
use Wwm\Models\Access;
use Wwm\Models\EmailAutomation;
use Wwm\Models\EmailMessage;
use Wwm\Models\Payment;
use Wwm\Models\LessonOpen;
use Wwm\Models\User;
use Wwm\Models\EmailAutomationRun;
use Wwm\Services\EmailAutomationEnrollment;
use Wwm\Services\AccessPeriod;
use Wwm\Services\AdminAccess;
use Wwm\Services\AdminStudentListFilter;
use Wwm\Services\BroadcastAudience;
use Wwm\Models\EmailBroadcast;
use Wwm\Services\CourseCatalog;
use Wwm\Services\CourseWriter;
use Wwm\Services\AvoContactName;
use Wwm\Services\AvoEngagementSync;
use Wwm\Services\AvoClient;
use Wwm\Services\AvoContactTimeline;
use Wwm\Services\StudentAttribution;
use Wwm\Services\StudentLoginCredentialsMail;

final class AdminStudentController
{
    private const STUDENTS_PER_PAGE = 50;

    public function searchSuggest(): void
    {
        Session::requireAdminStudents();
        $q = trim((string)($_GET['q'] ?? ''));
        $items = mb_strlen($q) < 3
            ? []
            : User::searchSuggest(wwm_pdo(), $q, 12);

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['items' => $items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function automationAudiencePreview(): void
    {
        Session::requireSuperAdmin();
        $pdo = wwm_pdo();
        $audience = EmailBroadcast::normalizeAudience((string)($_GET['audience'] ?? 'filtered'));
        $filter = AdminStudentListFilter::fromBroadcastSource($_GET);
        $count = BroadcastAudience::countForBroadcast($pdo, $audience, $filter);

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['count' => $count], JSON_UNESCAPED_UNICODE);
    }

    public function index(): void
    {
        $userId = Session::requireAdminStudents();
        $user = User::findById(wwm_pdo(), $userId);
        $listFilter = AdminStudentListFilter::fromRequest();
        $search = $listFilter->search !== '' ? $listFilter->search : null;
        $page = max(1, (int)($_GET['page'] ?? 1));
        $pdo = wwm_pdo();
        $catalog = new CourseCatalog();

        $publishedCourses = [];
        foreach ($catalog->all() as $course) {
            if (!CourseWriter::isPublished($course)) {
                continue;
            }
            $publishedCourses[] = $course;
        }

        $pagination = User::paginateFiltered($pdo, $listFilter, $page, self::STUDENTS_PER_PAGE);
        $accessByUser = Access::groupedByUser($pdo);
        $openCountsByUser = LessonOpen::openCountsGrouped($pdo);
        $lastActivityByUser = LessonOpen::lastActivityGrouped($pdo);

        $students = [];
        foreach ($pagination['rows'] as $row) {
            $id = (int)$row['id'];
            $userAccessRows = $accessByUser[$id] ?? [];
            $stateMap = Access::stateMapFromRows($userAccessRows);
            $userOpenCounts = $openCountsByUser[$id] ?? [];
            $courseProgress = [];
            $totalOpened = 0;
            $totalLessons = 0;

            foreach ($publishedCourses as $course) {
                $slug = (string)$course['slug'];
                $state = $stateMap[$slug] ?? [
                    'has_paid' => false,
                    'has_demo' => false,
                    'demo_active' => false,
                    'paid_active' => false,
                ];
                $lessonCount = CourseWriter::lessonCount($course);
                $opened = (int)($userOpenCounts[$slug] ?? 0);
                if (!Access::adminProgressVisible($state, $opened)) {
                    continue;
                }

                $totalOpened += $opened;
                $totalLessons += $lessonCount;
                $courseProgress[] = [
                    'slug' => $slug,
                    'title' => (string)($course['title'] ?? $slug),
                    'opened' => $opened,
                    'total' => $lessonCount,
                    'access' => Access::adminCourseAccessLabel($state),
                ];
            }

            $students[] = [
                'user' => $row,
                'access_label' => Access::accessLabelFromStateMap($stateMap),
                'courses' => $courseProgress,
                'opened' => $totalOpened,
                'total' => $totalLessons,
                'last_activity' => $lastActivityByUser[$id] ?? null,
            ];
        }

        $totalStudents = (int)$pagination['total'];
        $totalPages = max(1, (int)ceil($totalStudents / self::STUDENTS_PER_PAGE));

        wwm_render_admin('students', [
            'pageTitle' => 'Students — Admin',
            'user' => $user,
            'adminNav' => 'students',
            'students' => $students,
            'search' => $listFilter->search,
            'listFilter' => $listFilter,
            'filterCourses' => $publishedCourses,
            'launchAutomations' => AdminAccess::canManageAdmins($user) ? EmailAutomation::listLaunchable($pdo) : [],
            'totalStudents' => $totalStudents,
            'page' => $page,
            'totalPages' => $totalPages,
            'message' => match (true) {
                isset($_GET['sync']) && ($_GET['sync'] ?? '') === 'names' => sprintf(
                    'Names from AVO: %d updated, %d already complete, %d without AVO contact, %d empty in AVO (of %d students).',
                    (int)($_GET['updated'] ?? 0),
                    (int)($_GET['unchanged'] ?? 0),
                    (int)($_GET['missing'] ?? 0),
                    (int)($_GET['empty'] ?? 0),
                    (int)($_GET['total'] ?? 0)
                ),
                isset($_GET['sync']) && ($_GET['sync'] ?? '') === 'utm' => sprintf(
                    'UTM from AVO: %d updated, %d already complete, %d without data in AVO (of %d students).',
                    (int)($_GET['updated'] ?? 0),
                    (int)($_GET['unchanged'] ?? 0),
                    (int)($_GET['empty'] ?? 0),
                    (int)($_GET['total'] ?? 0)
                ),
                isset($_GET['created']) => 'Student created.',
                isset($_GET['bulk_created']) => sprintf(
                    'Automation launch: %d new enrollments, %d already in active run, %d failed.',
                    (int)$_GET['bulk_created'],
                    (int)($_GET['bulk_active'] ?? 0),
                    (int)($_GET['bulk_failed'] ?? 0)
                ),
                default => null,
            },
            'error' => match ($_GET['error'] ?? '') {
                'exists' => 'A student with this email already exists.',
                'delete_self' => 'You cannot delete your own account.',
                'delete_admin' => 'Admin accounts cannot be deleted.',
                'csrf' => 'Session expired. Please try again.',
                'avo_disabled' => 'AVO integration is disabled in config.',
                'filter_required' => 'Set at least one audience filter condition before launch.',
                'bulk_none' => 'No students match the selected filters.',
                'bulk_limit' => 'Audience too large — narrow the filter.',
                'bulk_inactive' => 'Selected process is not active.',
                'bulk_archived' => 'Selected process is archived.',
                'not_found' => 'Process not found.',
                default => null,
            },
            'avo_enabled' => (new AvoClient())->isEnabled(),
        ]);
    }

    public function createForm(): void
    {
        $userId = Session::requireAdminStudents();
        $user = User::findById(wwm_pdo(), $userId);

        wwm_render_admin('student-create', [
            'pageTitle' => 'Add student — Admin',
            'user' => $user,
            'adminNav' => 'students',
            'error' => match ($_GET['error'] ?? '') {
                'csrf' => 'Session expired. Please try again.',
                default => null,
            },
        ]);
    }

    public function store(): void
    {
        Session::requireAdminStudents();

        if (!wwm_verify_csrf($_POST['csrf'] ?? null)) {
            wwm_redirect('/admin/students/new?error=csrf');
        }

        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $name = trim((string)($_POST['name'] ?? ''));
        $password = trim((string)($_POST['password'] ?? ''));

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->renderCreateForm('Please enter a valid email.');
            return;
        }

        $pdo = wwm_pdo();
        if (User::findByEmail($pdo, $email) !== null) {
            wwm_redirect('/admin/students?error=exists');
        }

        if ($password === '') {
            $password = trim((string)(wwm_config()['demo_default_password'] ?? ''));
        }
        if ($password === '') {
            $password = bin2hex(random_bytes(8));
        }

        $userId = User::create($pdo, $email, $password, $name);
        wwm_log('admin created student user_id=' . $userId);

        wwm_redirect('/admin/students/' . $userId . '?created=1');
    }

    public function viewCabinet(int $id): void
    {
        Session::requireAdminStudents();
        $student = User::findById(wwm_pdo(), $id);
        if ($student === null) {
            wwm_redirect('/admin/students');
        }

        Session::startStudentPreview($id);
        wwm_redirect('/');
    }

    public function exitStudentPreview(): void
    {
        Session::requireAdminStudents();
        $studentId = Session::studentPreviewId();
        Session::stopStudentPreview();
        wwm_redirect($studentId !== null ? '/admin/students/' . $studentId : '/admin/students');
    }

    public function show(int $id): void
    {
        $adminId = Session::requireAdminStudents();
        $admin = User::findById(wwm_pdo(), $adminId);
        $pdo = wwm_pdo();
        $student = User::findById($pdo, $id);

        if ($student === null) {
            http_response_code(404);
            wwm_render('error', ['pageTitle' => 'Not found', 'code' => 404, 'message' => 'Student not found.']);
            return;
        }

        $catalog = new CourseCatalog();
        $userAccessRows = Access::forUser($pdo, $id);
        $stateMap = Access::stateMapFromRows($userAccessRows);
        $grants = Access::grantsByCourseFromRows($userAccessRows);
        $opensByCourse = LessonOpen::groupedForUser($pdo, $id);
        $courseBlocks = [];
        $accessCourses = [];
        $totalOpened = 0;
        $totalLessons = 0;

        foreach ($catalog->all() as $course) {
            $slug = (string)$course['slug'];
            $demoGrant = $grants[$slug . ':demo'] ?? null;
            $paidGrant = $grants[$slug . ':paid'] ?? null;

            $accessCourses[] = [
                'course' => $course,
                'published' => CourseWriter::isPublished($course),
                'demo' => $this->grantView($demoGrant),
                'paid' => $this->grantView($paidGrant),
            ];

            $state = $stateMap[$slug] ?? [
                'has_paid' => false,
                'has_demo' => false,
                'demo_active' => false,
                'paid_active' => false,
            ];
            $opens = $opensByCourse[$slug] ?? [];
            if (!Access::adminProgressVisible($state, count($opens))) {
                continue;
            }

            $lessons = is_array($course['lessons'] ?? null) ? $course['lessons'] : [];
            $lessonRows = [];
            foreach ($lessons as $lesson) {
                if (!is_array($lesson)) {
                    continue;
                }
                $num = (int)($lesson['num'] ?? 0);
                $open = $opens[$num] ?? null;
                if ($open !== null) {
                    $totalOpened++;
                }
                $totalLessons++;
                $lessonRows[] = [
                    'num' => $num,
                    'title' => (string)($lesson['title'] ?? ''),
                    'opened' => $open !== null,
                    'first_opened_at' => $open['first_opened_at'] ?? null,
                    'last_opened_at' => $open['last_opened_at'] ?? null,
                ];
            }

            $courseBlocks[] = [
                'course' => $course,
                'access' => Access::adminCourseAccessLabel($state),
                'lessons' => $lessonRows,
                'opened' => count($opens),
                'total' => count($lessonRows),
            ];
        }

        $lastActivity = null;
        foreach ($opensByCourse as $courseOpens) {
            foreach ($courseOpens as $open) {
                $openedAt = (string)($open['last_opened_at'] ?? '');
                if ($openedAt !== '' && ($lastActivity === null || $openedAt > $lastActivity)) {
                    $lastActivity = $openedAt;
                }
            }
        }

        $avoClient = new AvoClient();
        $avoContactId = (int)($student['avo_contact_id'] ?? 0);
        if ($avoContactId <= 0 && $avoClient->isEnabled()) {
            $email = trim((string)($student['email'] ?? ''));
            if ($email !== '') {
                $found = $avoClient->findContactIdByEmail($email);
                if ($found !== null && $found > 0) {
                    $avoContactId = $found;
                }
            }
        }

        wwm_render_admin('student-view', [
            'pageTitle' => 'Student — ' . ($student['name'] ?: $student['email']),
            'user' => $admin,
            'adminNav' => 'students',
            'student' => $student,
            'access_label' => Access::accessLabelFromStateMap($stateMap),
            'access_courses' => $accessCourses,
            'access_periods' => AccessPeriod::presets(),
            'course_blocks' => $courseBlocks,
            'total_opened' => $totalOpened,
            'total_lessons' => $totalLessons,
            'last_activity' => $lastActivity,
            'avo_enabled' => $avoClient->isEnabled(),
            'avo_contact_id' => $avoContactId > 0 ? $avoContactId : null,
            'avo_logged_in_tagged' => !empty($student['avo_logged_in_tagged']),
            'avo_demo_opened_tagged' => !empty($student['avo_demo_opened_tagged']),
            'avo_has_logged_in_tag' => $avoContactId > 0 && $avoClient->tagId('logged_in') > 0
                ? $avoClient->contactHasTag($avoContactId, $avoClient->tagId('logged_in'))
                : null,
            'avo_has_demo_opened_tag' => $avoContactId > 0 && $avoClient->tagId('demo_opened') > 0
                ? $avoClient->contactHasTag($avoContactId, $avoClient->tagId('demo_opened'))
                : null,
            'email_messages' => EmailMessage::forUser($pdo, $id),
            'automation_runs' => EmailAutomationRun::listForUser($pdo, $id),
            'can_manage_automations' => is_array($admin) && AdminAccess::isSuperAdmin($admin),
            'payments' => Payment::forUser($pdo, $id),
            'message' => match ($_GET['created'] ?? '') {
                '1' => 'Student created.',
                'access' => 'Access updated.',
                'revoked' => 'Access removed.',
                'refund' => 'Payment marked as refunded. Paid access stays. The amount is left out of dashboard revenue.',
                'refund_revoked' => 'Payment marked as refunded. Paid access to that course is removed. The amount is left out of dashboard revenue.',
                'refund_cleared' => 'Refund mark removed. The payment counts in revenue again.',
                'avo' => 'AVO tags and UTM synced.',
                'avo_name' => 'Name updated from AVO.',
                'avo_name_utm' => 'Name, AVO tags, and UTM synced.',
                'avo_tags' => 'AVO tags synced. UTM could not be resolved from AVO API — check cabinet.log.',
                'automation_cancelled' => 'Student removed from the process. No further emails or delays.',
                'login_mail' => 'Sign-in details email sent.',
                default => null,
            },
            'error' => match ($_GET['error'] ?? '') {
                'csrf' => 'Session expired. Please try again.',
                'course' => 'Course not found.',
                'period' => 'Invalid access period or date.',
                'automation_cancel' => 'Could not remove from process: run not found or not active.',
                'login_mail' => 'Could not send email. Check SMTP and cabinet.log.',
                'refund' => 'Could not update this payment.',
                default => null,
            },
        ]);
    }

    public function sendLoginCredentials(int $id): void
    {
        Session::requireAdminStudents();

        if (!wwm_verify_csrf($_POST['csrf'] ?? null)) {
            wwm_redirect('/admin/students/' . $id . '?error=csrf');
        }

        $pdo = wwm_pdo();
        if (User::findById($pdo, $id) === null) {
            http_response_code(404);
            return;
        }

        $resetPassword = ($_POST['reset_password'] ?? '1') === '1';
        $plainPassword = null;
        if ($resetPassword) {
            $plainPassword = Password::generateReadable(8);
            User::updatePassword($pdo, $id, $plainPassword);
        }

        if (!StudentLoginCredentialsMail::send($pdo, $id, $plainPassword)) {
            wwm_redirect('/admin/students/' . $id . '?error=login_mail');
        }

        wwm_log(sprintf('admin sent login credentials user_id=%d reset=%s', $id, $resetPassword ? 'yes' : 'no'));
        wwm_redirect('/admin/students/' . $id . '?created=login_mail');
    }

    public function cancelAutomationRun(int $id, int $runId): void
    {
        Session::requireSuperAdmin();
        if (!wwm_verify_csrf($_POST['csrf'] ?? null)) {
            wwm_redirect('/admin/students/' . $id . '?error=csrf');
        }

        if (!EmailAutomationEnrollment::cancelRun($runId, null, $id)) {
            wwm_redirect('/admin/students/' . $id . '?error=automation_cancel');
        }

        wwm_redirect('/admin/students/' . $id . '?created=automation_cancelled');
    }

    public function grantAccess(int $id): void
    {
        Session::requireAdminStudents();

        if (!wwm_verify_csrf($_POST['csrf'] ?? null)) {
            wwm_redirect('/admin/students/' . $id . '?error=csrf');
        }

        $pdo = wwm_pdo();
        if (User::findById($pdo, $id) === null) {
            http_response_code(404);
            return;
        }

        $courseSlug = preg_replace('/[^a-z0-9\-]/', '', (string)($_POST['course_slug'] ?? '')) ?: '';
        $accessType = (string)($_POST['access_type'] ?? '');
        $period = (string)($_POST['period'] ?? '');
        $expiresDate = trim((string)($_POST['expires_date'] ?? ''));

        if ($courseSlug === '' || (new CourseCatalog())->getAdmin($courseSlug) === null) {
            wwm_redirect('/admin/students/' . $id . '?error=course');
        }

        if (!in_array($accessType, ['demo', 'paid'], true)) {
            wwm_redirect('/admin/students/' . $id . '?error=course');
        }

        try {
            $expiresAt = AccessPeriod::resolve($period, $expiresDate !== '' ? $expiresDate : null);
        } catch (\InvalidArgumentException) {
            wwm_redirect('/admin/students/' . $id . '?error=period');
        }

        if ($expiresAt === null) {
            Access::grantWithoutExpiry($pdo, $id, $courseSlug, $accessType, 'admin', 'manual');
        } else {
            Access::grant($pdo, $id, $courseSlug, $accessType, $expiresAt, 'admin', 'manual');
        }
        wwm_log(sprintf('admin grant access user_id=%d course=%s type=%s', $id, $courseSlug, $accessType));
        if ($accessType === 'demo') {
            EmailAutomationEnrollment::onDemoGranted($id, $courseSlug);
        } else {
            EmailAutomationEnrollment::onPaymentRecorded($id, $courseSlug, gmdate('c'));
        }

        wwm_redirect('/admin/students/' . $id . '?created=access');
    }

    public function revokeAccess(int $id): void
    {
        Session::requireAdminStudents();

        if (!wwm_verify_csrf($_POST['csrf'] ?? null)) {
            wwm_redirect('/admin/students/' . $id . '?error=csrf');
        }

        $pdo = wwm_pdo();
        if (User::findById($pdo, $id) === null) {
            http_response_code(404);
            return;
        }

        $courseSlug = preg_replace('/[^a-z0-9\-]/', '', (string)($_POST['course_slug'] ?? '')) ?: '';
        $accessType = (string)($_POST['access_type'] ?? '');

        if ($courseSlug === '' || !in_array($accessType, ['demo', 'paid'], true)) {
            wwm_redirect('/admin/students/' . $id . '?error=course');
        }

        Access::revoke($pdo, $id, $courseSlug, $accessType);
        wwm_log(sprintf('admin revoke access user_id=%d course=%s type=%s', $id, $courseSlug, $accessType));

        wwm_redirect('/admin/students/' . $id . '?created=revoked');
    }

    public function refundPayment(int $id, int $paymentId): void
    {
        Session::requireAdminStudents();

        if (!wwm_verify_csrf($_POST['csrf'] ?? null)) {
            wwm_redirect('/admin/students/' . $id . '?error=csrf');
        }

        $pdo = wwm_pdo();
        if (User::findById($pdo, $id) === null) {
            http_response_code(404);
            return;
        }

        $payment = Payment::findForUser($pdo, $paymentId, $id);
        if ($payment === null) {
            wwm_redirect('/admin/students/' . $id . '?error=refund');
        }

        $refunded = (string)($_POST['undo'] ?? '') !== '1';
        if (!Payment::setRefunded($pdo, $paymentId, $id, $refunded)) {
            wwm_redirect('/admin/students/' . $id . '?error=refund');
        }

        $courseSlug = preg_replace('/[^a-z0-9\-]/', '', (string)($payment['course_slug'] ?? '')) ?: '';
        $revokeAccess = $refunded && (string)($_POST['revoke_access'] ?? '') === '1' && $courseSlug !== '';
        if ($revokeAccess) {
            Access::revoke($pdo, $id, $courseSlug, 'paid');
        }

        wwm_log(sprintf(
            'admin %s payment user_id=%d payment_id=%d course=%s revoke_access=%s',
            $refunded ? 'refunded' : 'restored',
            $id,
            $paymentId,
            $courseSlug,
            $revokeAccess ? 'yes' : 'no'
        ));
        $created = 'refund_cleared';
        if ($refunded) {
            $created = $revokeAccess ? 'refund_revoked' : 'refund';
        }
        wwm_redirect('/admin/students/' . $id . '?created=' . $created);
    }

    public function destroy(int $id): void
    {
        $adminId = Session::requireAdminStudents();

        if (!wwm_verify_csrf($_POST['csrf'] ?? null)) {
            wwm_redirect('/admin/students/' . $id . '?error=csrf');
        }

        if ($id === $adminId) {
            wwm_redirect('/admin/students?error=delete_self');
        }

        $pdo = wwm_pdo();
        $student = User::findById($pdo, $id);
        if ($student === null) {
            wwm_redirect('/admin/students');
        }

        if (User::isAdmin($student)) {
            wwm_redirect('/admin/students?error=delete_admin');
        }

        User::delete($pdo, $id);
        wwm_log('admin deleted student user_id=' . $id);

        wwm_redirect('/admin/students');
    }

    /**
     * @param array<string, mixed>|null $grant
     * @return array{
     *   active: bool,
     *   label: string,
     *   expires_at: ?string,
     *   granted_at: ?string,
     *   source: ?string,
     *   avo_ordered_at: ?string,
     *   avo_paid_at: ?string
     * }
     */
    private function grantView(?array $grant): array
    {
        if ($grant === null) {
            return [
                'active' => false,
                'label' => 'None',
                'expires_at' => null,
                'granted_at' => null,
                'source' => null,
                'avo_ordered_at' => null,
                'avo_paid_at' => null,
            ];
        }

        $expiresAt = isset($grant['expires_at']) && is_string($grant['expires_at']) && $grant['expires_at'] !== ''
            ? $grant['expires_at']
            : null;
        $active = Access::isGrantActive($grant);

        if ($active && $expiresAt === null) {
            $label = 'Active · no expiry';
        } elseif ($active) {
            $label = 'Active until ' . gmdate('Y-m-d H:i', strtotime($expiresAt) ?: 0) . ' UTC';
        } elseif ($expiresAt !== null) {
            $label = 'Expired';
        } else {
            $label = 'Inactive';
        }

        $avoOrdered = isset($grant['avo_ordered_at']) && is_string($grant['avo_ordered_at']) && $grant['avo_ordered_at'] !== ''
            ? $grant['avo_ordered_at']
            : null;
        $avoPaid = isset($grant['avo_paid_at']) && is_string($grant['avo_paid_at']) && $grant['avo_paid_at'] !== ''
            ? $grant['avo_paid_at']
            : null;

        $grantedAt = isset($grant['granted_at']) && is_string($grant['granted_at']) && $grant['granted_at'] !== ''
            ? $grant['granted_at']
            : null;
        $source = isset($grant['source']) && is_string($grant['source']) && $grant['source'] !== ''
            ? $grant['source']
            : null;

        return [
            'active' => $active,
            'label' => $label,
            'expires_at' => $expiresAt,
            'granted_at' => $grantedAt,
            'source' => $source,
            'avo_ordered_at' => $avoOrdered,
            'avo_paid_at' => $avoPaid,
        ];
    }

    public function syncAllNamesFromAvo(): void
    {
        Session::requireAdminStudents();

        if (!wwm_verify_csrf($_POST['csrf'] ?? null)) {
            wwm_redirect('/admin/students?error=csrf');
        }

        @set_time_limit(300);

        $stats = AvoContactName::backfillAll(wwm_pdo());
        if (!empty($stats['disabled'])) {
            wwm_redirect('/admin/students?error=avo_disabled');
            return;
        }

        wwm_log(sprintf(
            'avo name backfill: total=%d updated=%d unchanged=%d missing=%d empty=%d',
            $stats['total'],
            $stats['updated'],
            $stats['unchanged'],
            $stats['missing_contact'],
            $stats['empty_name']
        ));

        wwm_redirect('/admin/students?' . http_build_query([
            'sync' => 'names',
            'updated' => $stats['updated'],
            'unchanged' => $stats['unchanged'],
            'missing' => $stats['missing_contact'],
            'empty' => $stats['empty_name'],
            'total' => $stats['total'],
        ]));
    }

    public function syncAllUtmFromAvo(): void
    {
        Session::requireAdminStudents();

        if (!wwm_verify_csrf($_POST['csrf'] ?? null)) {
            wwm_redirect('/admin/students?error=csrf');
        }

        @set_time_limit(600);

        $stats = StudentAttribution::backfillAllUtmFromAvo(wwm_pdo());
        if (!empty($stats['disabled'])) {
            wwm_redirect('/admin/students?error=avo_disabled');
            return;
        }

        wwm_log(sprintf(
            'avo utm backfill: total=%d updated=%d unchanged=%d empty=%d',
            $stats['total'],
            $stats['updated'],
            $stats['unchanged'],
            $stats['empty']
        ));

        wwm_redirect('/admin/students?' . http_build_query([
            'sync' => 'utm',
            'updated' => $stats['updated'],
            'unchanged' => $stats['unchanged'],
            'empty' => $stats['empty'],
            'total' => $stats['total'],
        ]));
    }

    public function resyncAvo(int $id): void
    {
        Session::requireAdminStudents();

        if (!wwm_verify_csrf($_POST['csrf'] ?? null)) {
            wwm_redirect('/admin/students/' . $id . '?error=csrf');
        }

        $student = User::findById(wwm_pdo(), $id);
        if ($student === null) {
            http_response_code(404);
            wwm_render('error', ['pageTitle' => 'Not found', 'code' => 404, 'message' => 'Student not found.']);
            return;
        }

        $pdo = wwm_pdo();
        AvoEngagementSync::resync($id);
        $nameSynced = AvoContactName::backfillFromAvo($pdo, $id);
        StudentAttribution::backfillUtmStatus($pdo, $id);

        $client = new AvoClient();
        if ($client->isEnabled()) {
            $refreshedForAvo = User::findById($pdo, $id);
            if ($refreshedForAvo !== null) {
                $contactId = (int)($refreshedForAvo['avo_contact_id'] ?? 0);
                if ($contactId <= 0) {
                    $found = $client->findContactIdByEmail((string)$refreshedForAvo['email']);
                    if ($found !== null && $found > 0) {
                        $contactId = $found;
                        User::setAvoFlags($pdo, $id, ['avo_contact_id' => $contactId]);
                    }
                }
                if ($contactId > 0) {
                    $contact = $client->findContactById($contactId);
                    $registered = AvoContactTimeline::registeredAtIso($contact);
                    if ($registered !== null) {
                        User::mergeAvoContactRegisteredAt($pdo, $id, $registered);
                    }
                }
            }
        }
        $refreshed = User::findById(wwm_pdo(), $id);
        $utmSynced = $refreshed !== null && StudentAttribution::utmFields($refreshed) !== [];
        $created = match (true) {
            $nameSynced && $utmSynced => 'avo_name_utm',
            $nameSynced => 'avo_name',
            $utmSynced => 'avo',
            default => 'avo_tags',
        };
        wwm_redirect('/admin/students/' . $id . '?created=' . $created);
    }

    private function renderCreateForm(string $error): void
    {
        $userId = Session::requireAdminStudents();
        $user = User::findById(wwm_pdo(), $userId);

        wwm_render_admin('student-create', [
            'pageTitle' => 'Add student — Admin',
            'user' => $user,
            'adminNav' => 'students',
            'error' => $error,
        ]);
    }
}
