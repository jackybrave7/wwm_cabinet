<?php
declare(strict_types=1);

namespace Wwm;

use Wwm\Controllers\AccountController;
use Wwm\Controllers\Admin\AdminDashboardApiController;
use Wwm\Controllers\Admin\AdminDashboardController;
use Wwm\Controllers\Admin\AdminCourseController;
use Wwm\Controllers\Admin\AdminLessonController;
use Wwm\Controllers\Admin\AdminBroadcastController;
use Wwm\Controllers\Admin\AdminMailController;
use Wwm\Controllers\Admin\AdminAutomationController;
use Wwm\Controllers\BroadcastUnsubscribeController;
use Wwm\Controllers\Admin\AdminSettingsController;
use Wwm\Controllers\Admin\AdminSalesController;
use Wwm\Controllers\Admin\AdminStudentController;
use Wwm\Controllers\Admin\AdminTeamController;
use Wwm\Controllers\Admin\AdminGuideController;
use Wwm\Auth\Session;
use Wwm\Models\User;
use Wwm\Services\AdminAccess;
use Wwm\Controllers\Api\AvoUtmDebugController;
use Wwm\Controllers\Api\DemoWebhookController;
use Wwm\Controllers\Api\EngagementController;
use Wwm\Controllers\Api\MailSamplesWebhookController;
use Wwm\Controllers\Api\MailWebhookController;
use Wwm\Controllers\Api\PaymentWebhookController;
use Wwm\Controllers\AuthController;
use Wwm\Controllers\CourseController;
use Wwm\Controllers\DemoLeadController;
use Wwm\Controllers\DashboardController;
use Wwm\Controllers\EmailTrackingController;
use Wwm\Controllers\LessonController;

final class Router
{
    public function dispatch(string $method, string $uri): void
    {
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $path = preg_replace('#/+#', '/', $path) ?? $path;
        $path = rtrim($path, '/') ?: '/';

        if ($method === 'GET' && $path === '/login') {
            (new AuthController())->showLogin();
            return;
        }
        if ($method === 'POST' && $path === '/login') {
            (new AuthController())->login();
            return;
        }
        if ($method === 'GET' && $path === '/auth/magic') {
            (new AuthController())->consumeMagicLink();
            return;
        }
        if ($method === 'POST' && $path === '/auth/magic/request') {
            (new AuthController())->requestMagicLink();
            return;
        }
        if ($method === 'GET' && $path === '/logout') {
            (new AuthController())->logout();
            return;
        }
        if ($method === 'GET' && $path === '/forgot') {
            (new AuthController())->showForgot();
            return;
        }
        if ($method === 'POST' && $path === '/forgot') {
            (new AuthController())->forgot();
            return;
        }
        if ($method === 'GET' && $path === '/help/recover-access') {
            (new AuthController())->showRecoverAccessHelp();
            return;
        }
        if ($method === 'GET' && $path === '/reset') {
            (new AuthController())->showReset();
            return;
        }
        if ($method === 'POST' && $path === '/reset') {
            (new AuthController())->reset();
            return;
        }
        if ($method === 'GET' && $path === '/api/health') {
            header('Content-Type: application/json; charset=utf-8');
            $health = ['ok' => true, 'service' => 'wwm-cabinet'];
            if (isset($_GET['avo_utm']) && $_GET['avo_utm'] === '1') {
                try {
                    $health['avo_utm_class'] = class_exists(\Wwm\Services\AvoUtmResolver::class);
                    $health['avo_utm_resolve'] = (new \Wwm\Services\AvoUtmResolver())->resolve(['email' => 'healthcheck@invalid.test']);
                } catch (\Throwable $e) {
                    $health['avo_utm_error'] = $e->getMessage();
                }
            }
            echo json_encode($health);
            return;
        }
        if ($method === 'OPTIONS' && preg_match('#^/demo/([a-z0-9\-]+)$#', $path, $m)) {
            (new DemoLeadController())->preflight($m[1]);
            return;
        }
        if ($method === 'GET' && preg_match('#^/demo/([a-z0-9\-]+)/embed\.js$#', $path, $m)) {
            (new DemoLeadController())->embedScript($m[1]);
            return;
        }
        if ($method === 'GET' && preg_match('#^/demo/([a-z0-9\-]+)$#', $path, $m)) {
            (new DemoLeadController())->show($m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/demo/([a-z0-9\-]+)$#', $path, $m)) {
            (new DemoLeadController())->submit($m[1]);
            return;
        }
        if (($method === 'POST' || $method === 'GET') && $path === '/api/demo') {
            (new DemoWebhookController())->grant();
            return;
        }
        if (($method === 'POST' || $method === 'GET') && $path === '/api/payment') {
            (new PaymentWebhookController())->grant();
            return;
        }
        if ($method === 'POST' && $path === '/api/payment/webhook') {
            (new PaymentWebhookController())->webhook();
            return;
        }
        if (($method === 'POST' || $method === 'GET') && $path === '/api/payment/pricing') {
            (new \Wwm\Controllers\Api\PaymentPricingWebhookController())->store();
            return;
        }
        if ($method === 'GET' && $path === '/api/engagement') {
            (new EngagementController())->show();
            return;
        }
        if (($method === 'POST' || $method === 'GET') && $path === '/api/mail') {
            (new MailWebhookController())->send();
            return;
        }
        if (($method === 'POST' || $method === 'GET') && $path === '/api/mail-samples') {
            (new MailSamplesWebhookController())->send();
            return;
        }
        if ($method === 'GET' && $path === '/api/avo-utm') {
            (new AvoUtmDebugController())->show();
            return;
        }
        if ($method === 'GET' && preg_match('#^/t/o/([a-f0-9]{32})$#', $path, $m)) {
            (new EmailTrackingController())->open($m[1]);
            return;
        }
        if ($method === 'GET' && preg_match('#^/t/c/([a-f0-9]{32})(?:/.*)?$#', $path, $m)) {
            (new EmailTrackingController())->click($m[1]);
            return;
        }

        if ($method === 'GET' && $path === '/admin') {
            $userId = Session::requireAdmin();
            $user = User::findById(wwm_pdo(), $userId);
            wwm_redirect(AdminAccess::defaultAdminPath(is_array($user) ? $user : []));
        }
        if ($method === 'GET' && $path === '/admin/dashboard') {
            (new AdminDashboardController())->index();
            return;
        }
        if ($method === 'GET' && $path === '/admin/api/dashboard/metrika') {
            (new AdminDashboardApiController())->metrika();
            return;
        }
        if ($method === 'GET' && $path === '/admin/courses') {
            (new AdminCourseController())->index();
            return;
        }
        if ($method === 'GET' && $path === '/admin/courses/new') {
            (new AdminCourseController())->createForm();
            return;
        }
        if ($method === 'POST' && $path === '/admin/courses') {
            (new AdminCourseController())->store();
            return;
        }
        if ($method === 'GET' && preg_match('#^/admin/courses/([a-z0-9\-]+)$#', $path, $m)) {
            (new AdminCourseController())->edit($m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/courses/([a-z0-9\-]+)$#', $path, $m)) {
            (new AdminCourseController())->update($m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/courses/([a-z0-9\-]+)/sections$#', $path, $m)) {
            (new AdminCourseController())->storeSection($m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/courses/([a-z0-9\-]+)/sections/(\d+)/delete$#', $path, $m)) {
            (new AdminCourseController())->destroySection($m[1], (int)$m[2]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/courses/([a-z0-9\-]+)/lessons/(\d+)/delete$#', $path, $m)) {
            (new AdminLessonController())->destroy($m[1], (int)$m[2]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/courses/([a-z0-9\-]+)/lessons$#', $path, $m)) {
            (new AdminLessonController())->store($m[1]);
            return;
        }
        if ($method === 'GET' && preg_match('#^/admin/courses/([a-z0-9\-]+)/lessons/(\d+)$#', $path, $m)) {
            (new AdminLessonController())->edit($m[1], (int)$m[2]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/courses/([a-z0-9\-]+)/lessons/(\d+)$#', $path, $m)) {
            (new AdminLessonController())->update($m[1], (int)$m[2]);
            return;
        }
        if ($method === 'GET' && $path === '/admin/sales') {
            (new AdminSalesController())->index();
            return;
        }
        if ($method === 'GET' && $path === '/admin/students/search') {
            (new AdminStudentController())->searchSuggest();
            return;
        }
        if ($method === 'GET' && $path === '/admin/students/automation-audience-preview') {
            (new AdminStudentController())->automationAudiencePreview();
            return;
        }
        if ($method === 'GET' && $path === '/admin/students') {
            (new AdminStudentController())->index();
            return;
        }
        if ($method === 'GET' && $path === '/admin/students/new') {
            (new AdminStudentController())->createForm();
            return;
        }
        if ($method === 'POST' && $path === '/admin/students') {
            (new AdminStudentController())->store();
            return;
        }
        if ($method === 'GET' && preg_match('#^/admin/students/(\d+)/view-cabinet$#', $path, $m)) {
            (new AdminStudentController())->viewCabinet((int)$m[1]);
            return;
        }
        if ($method === 'GET' && $path === '/admin/student-preview/exit') {
            (new AdminStudentController())->exitStudentPreview();
            return;
        }
        if ($method === 'GET' && preg_match('#^/admin/students/(\d+)$#', $path, $m)) {
            (new AdminStudentController())->show((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/students/(\d+)/automation-runs/(\d+)/cancel$#', $path, $m)) {
            (new AdminStudentController())->cancelAutomationRun((int)$m[1], (int)$m[2]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/students/(\d+)/send-login-credentials$#', $path, $m)) {
            (new AdminStudentController())->sendLoginCredentials((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/students/(\d+)/access$#', $path, $m)) {
            (new AdminStudentController())->grantAccess((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/students/(\d+)/access/revoke$#', $path, $m)) {
            (new AdminStudentController())->revokeAccess((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/students/(\d+)/payments/(\d+)/refund$#', $path, $m)) {
            (new AdminStudentController())->refundPayment((int)$m[1], (int)$m[2]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/students/(\d+)/delete$#', $path, $m)) {
            (new AdminStudentController())->destroy((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/students/(\d+)/avo-sync$#', $path, $m)) {
            (new AdminStudentController())->resyncAvo((int)$m[1]);
            return;
        }
        if ($method === 'POST' && $path === '/admin/students/avo-sync-names') {
            (new AdminStudentController())->syncAllNamesFromAvo();
            return;
        }
        if ($method === 'POST' && $path === '/admin/students/avo-sync-utm') {
            (new AdminStudentController())->syncAllUtmFromAvo();
            return;
        }

        if ($method === 'GET' && $path === '/admin/admins') {
            (new AdminTeamController())->index();
            return;
        }
        if ($method === 'GET' && $path === '/admin/admins/new') {
            (new AdminTeamController())->createForm();
            return;
        }
        if ($method === 'POST' && $path === '/admin/admins') {
            (new AdminTeamController())->store();
            return;
        }
        if ($method === 'GET' && preg_match('#^/admin/admins/(\d+)$#', $path, $m)) {
            (new AdminTeamController())->edit((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/admins/(\d+)$#', $path, $m)) {
            (new AdminTeamController())->update((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/admins/(\d+)/revoke$#', $path, $m)) {
            (new AdminTeamController())->revoke((int)$m[1]);
            return;
        }

        if ($method === 'GET' && $path === '/admin/mail-test') {
            (new AdminMailController())->test();
            return;
        }
        if ($method === 'GET' && $path === '/admin/emails') {
            (new AdminMailController())->index();
            return;
        }
        if ($method === 'GET' && preg_match('#^/admin/emails/([a-z0-9_]+)$#', $path, $m)) {
            (new AdminMailController())->preview($m[1]);
            return;
        }
        if ($method === 'GET' && preg_match('#^/admin/emails/([a-z0-9_]+)/edit$#', $path, $m)) {
            (new AdminMailController())->edit($m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/emails/([a-z0-9_]+)/edit$#', $path, $m)) {
            (new AdminMailController())->save($m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/emails/([a-z0-9_]+)/save$#', $path, $m)) {
            (new AdminMailController())->save($m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/emails/([a-z0-9_]+)/test-send$#', $path, $m)) {
            (new AdminMailController())->sendTest($m[1]);
            return;
        }
        if ($method === 'POST' && $path === '/admin/emails/save') {
            (new AdminMailController())->saveLegacy();
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/emails/([a-z0-9_]+)$#', $path, $m)) {
            (new AdminMailController())->update($m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/emails/([a-z0-9_]+)/reset$#', $path, $m)) {
            (new AdminMailController())->reset($m[1]);
            return;
        }

        if ($method === 'GET' && $path === '/admin/guide') {
            (new AdminGuideController())->index();
            return;
        }

        if ($method === 'GET' && $path === '/admin/automations') {
            (new AdminAutomationController())->index();
            return;
        }
        if ($method === 'POST' && $path === '/admin/automations/run') {
            (new AdminAutomationController())->runNow();
            return;
        }
        if ($method === 'POST' && $path === '/admin/automations/create') {
            (new AdminAutomationController())->create();
            return;
        }
        if ($method === 'GET' && preg_match('#^/admin/automations/(\d+)/step-events$#', $path, $m)) {
            (new AdminAutomationController())->stepEvents((int)$m[1]);
            return;
        }
        if ($method === 'GET' && preg_match('#^/admin/automations/(\d+)/edit$#', $path, $m)) {
            (new AdminAutomationController())->edit((int)$m[1]);
            return;
        }
        if ($method === 'GET' && preg_match('#^/admin/automations/(\d+)$#', $path, $m)) {
            (new AdminAutomationController())->edit((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/automations/(\d+)/enroll$#', $path, $m)) {
            (new AdminAutomationController())->enrollStudent((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/automations/(\d+)/runs/(\d+)/cancel$#', $path, $m)) {
            (new AdminAutomationController())->cancelRun((int)$m[1], (int)$m[2]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/automations/(\d+)/runs/(\d+)/advance$#', $path, $m)) {
            (new AdminAutomationController())->advanceRun((int)$m[1], (int)$m[2]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/automations/(\d+)/test-send$#', $path, $m)) {
            (new AdminAutomationController())->testSend((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/automations/(\d+)/enroll-audience$#', $path, $m)) {
            (new AdminAutomationController())->enrollAudience((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/automations/(\d+)/duplicate$#', $path, $m)) {
            (new AdminAutomationController())->duplicate((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/automations/(\d+)/archive$#', $path, $m)) {
            (new AdminAutomationController())->archive((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/automations/(\d+)/unarchive$#', $path, $m)) {
            (new AdminAutomationController())->unarchive((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/automations/(\d+)/delete$#', $path, $m)) {
            (new AdminAutomationController())->delete((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/automations/(\d+)$#', $path, $m)) {
            (new AdminAutomationController())->save((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/automations/(\d+)/import-avo$#', $path, $m)) {
            (new AdminAutomationController())->importAvo((int)$m[1]);
            return;
        }

        if ($method === 'GET' && $path === '/admin/broadcasts/audience-preview') {
            (new AdminBroadcastController())->audiencePreview();
            return;
        }
        if ($method === 'POST' && $path === '/admin/broadcasts/upload-image') {
            (new AdminBroadcastController())->uploadImage();
            return;
        }
        if ($method === 'GET' && $path === '/admin/broadcasts') {
            (new AdminBroadcastController())->index();
            return;
        }
        if ($method === 'GET' && $path === '/admin/broadcasts/new') {
            (new AdminBroadcastController())->createForm();
            return;
        }
        if ($method === 'POST' && $path === '/admin/broadcasts') {
            (new AdminBroadcastController())->store();
            return;
        }
        if ($method === 'GET' && preg_match('#^/admin/broadcasts/(\d+)$#', $path, $m)) {
            (new AdminBroadcastController())->show((int)$m[1]);
            return;
        }
        if ($method === 'GET' && preg_match('#^/admin/broadcasts/(\d+)/edit$#', $path, $m)) {
            (new AdminBroadcastController())->edit((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/broadcasts/(\d+)$#', $path, $m)) {
            (new AdminBroadcastController())->update((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/broadcasts/(\d+)/send$#', $path, $m)) {
            (new AdminBroadcastController())->send((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/broadcasts/(\d+)/cancel$#', $path, $m)) {
            (new AdminBroadcastController())->cancel((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/broadcasts/(\d+)/test$#', $path, $m)) {
            (new AdminBroadcastController())->testSend((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/broadcasts/(\d+)/copy$#', $path, $m)) {
            (new AdminBroadcastController())->duplicate((int)$m[1]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/admin/broadcasts/(\d+)/delete$#', $path, $m)) {
            (new AdminBroadcastController())->destroy((int)$m[1]);
            return;
        }

        if ($method === 'GET' && $path === '/email/unsubscribe') {
            (new BroadcastUnsubscribeController())->show();
            return;
        }
        if ($method === 'POST' && $path === '/email/unsubscribe') {
            (new BroadcastUnsubscribeController())->confirm();
            return;
        }

        if ($method === 'GET' && $path === '/admin/settings') {
            (new AdminSettingsController())->index();
            return;
        }
        if ($method === 'POST' && $path === '/admin/settings') {
            (new AdminSettingsController())->update();
            return;
        }

        if ($method === 'GET' && $path === '/') {
            (new DashboardController())->index();
            return;
        }
        if ($method === 'GET' && $path === '/account') {
            (new AccountController())->show();
            return;
        }
        if ($method === 'POST' && $path === '/account/profile') {
            (new AccountController())->updateProfile();
            return;
        }
        if ($method === 'POST' && $path === '/account/password') {
            (new AccountController())->updatePassword();
            return;
        }

        if ($method === 'GET' && preg_match('#^/c/([a-z0-9\-]+)$#', $path, $m)) {
            (new CourseController())->show($m[1]);
            return;
        }

        if ($method === 'GET' && preg_match('#^/c/([a-z0-9\-]+)/(\d+)$#', $path, $m)) {
            (new LessonController())->show($m[1], (int)$m[2]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/c/([a-z0-9\-]+)/(\d+)/viewed$#', $path, $m)) {
            (new LessonController())->markViewed($m[1], (int)$m[2]);
            return;
        }
        if ($method === 'POST' && preg_match('#^/c/([a-z0-9\-]+)/(\d+)/done$#', $path, $m)) {
            (new LessonController())->markDone($m[1], (int)$m[2]);
            return;
        }

        http_response_code(404);
        wwm_render('error', [
            'pageTitle' => 'Not found',
            'code' => 404,
            'message' => 'Page not found',
        ]);
    }
}
