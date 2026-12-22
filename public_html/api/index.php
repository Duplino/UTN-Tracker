<?php

declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';

// Los avisos de PHP van al log, nunca a la respuesta: impresos antes del JSON lo rompen
// (la imagen php:8.2-apache no trae php.ini y por defecto los muestra).
ini_set('display_errors', '0');

use App\Auth\AuthController;
use App\Controllers\AdminController;
use App\Controllers\AccountController;
use App\Controllers\AdminMailController;
use App\Config\Database;
use App\Config\Env;
use App\Controllers\BootstrapController;
use App\Controllers\CareerController;
use App\Controllers\ClassScheduleController;
use App\Controllers\ElectivesController;
use App\Controllers\EnrollmentController;
use App\Controllers\EvaluationSchemeController;
use App\Controllers\EventController;
use App\Controllers\FeedbackController;
use App\Controllers\ExamDateController;
use App\Controllers\GuaraniExamDateController;
use App\Controllers\MailEventsController;
use App\Controllers\MailUnsubscribeController;
use App\Controllers\NotificationController;
use App\Controllers\PreferencesController;
use App\Controllers\PublicController;
use App\Controllers\SubjectRetakeController;
use App\Controllers\UserCareerController;
use App\Http\Request;
use App\Http\Router;

Env::load(__DIR__ . '/../../.env');

$pdo = Database::connection();
$request = new Request();
$router = new Router();

$auth = new AuthController($pdo);
$router->post('/api/auth/google', [$auth, 'google']);
$router->post('/api/auth/logout', [$auth, 'logout']);
$router->get('/api/auth/me', [$auth, 'me']);
$router->post('/api/auth/import-local', [$auth, 'importLocal']);
if (Env::get('MOCK_AUTH_ENABLED') === 'true') {
    $router->post('/api/auth/mock-login', [$auth, 'mockLogin']);
}

$bootstrap = new BootstrapController($pdo);
$router->get('/api/bootstrap', [$bootstrap, 'show']);

$schemes = new EvaluationSchemeController($pdo);
$router->get('/api/evaluation-schemes', [$schemes, 'index']);

$careers = new CareerController($pdo);
$router->get('/api/careers', [$careers, 'index']);
$router->get('/api/careers/{code}/curriculum', [$careers, 'curriculum']);

$userCareers = new UserCareerController($pdo);
$router->get('/api/user-careers', [$userCareers, 'index']);
$router->post('/api/user-careers', [$userCareers, 'enroll']);
$router->delete('/api/user-careers/{careerCode}', [$userCareers, 'unenroll']);
$router->patch('/api/user-careers/{careerCode}', [$userCareers, 'updateToggle']);

$enrollments = new EnrollmentController($pdo);
$router->get('/api/enrollments', [$enrollments, 'index']);
$router->post('/api/enrollments', [$enrollments, 'create']);
$router->patch('/api/enrollments/{subjectCode}', [$enrollments, 'updateSettings']);
$router->delete('/api/enrollments/{subjectCode}', [$enrollments, 'remove']);
$router->post('/api/enrollments/{subjectCode}/recursar', [$enrollments, 'recursar']);
$router->patch('/api/enrollments/{subjectCode}/override', [$enrollments, 'setOverride']);
$router->put('/api/enrollments/{subjectCode}/results', [$enrollments, 'saveResults']);

$retakes = new SubjectRetakeController($pdo);
$router->get('/api/subject-retakes', [$retakes, 'index']);
$router->patch('/api/subject-retakes/{subjectCode}', [$retakes, 'update']);

$examDates = new ExamDateController($pdo);
$router->get('/api/exam-dates', [$examDates, 'index']);
$router->post('/api/exam-dates', [$examDates, 'save']);
$router->delete('/api/exam-dates/{id}', [$examDates, 'remove']);

$guaraniExamDates = new GuaraniExamDateController($pdo);
$router->get('/api/guarani-exam-dates', [$guaraniExamDates, 'index']);

$classSchedule = new ClassScheduleController($pdo);
$router->get('/api/class-schedule', [$classSchedule, 'index']);
$router->put('/api/class-schedule', [$classSchedule, 'replaceAll']);
$router->put('/api/class-schedule/{subjectCode}', [$classSchedule, 'saveSubject']);

$electives = new ElectivesController($pdo);
$router->get('/api/electives', [$electives, 'index']);
$router->put('/api/electives/{careerCode}/{subjectCode}', [$electives, 'upsert']);
$router->delete('/api/electives/{careerCode}/{subjectCode}', [$electives, 'remove']);

$preferences = new PreferencesController($pdo);
$router->get('/api/preferences', [$preferences, 'show']);
$router->patch('/api/preferences', [$preferences, 'update']);

// Notificaciones: qué recordatorios llegan por mail y por push, y los dispositivos con push
$notifications = new NotificationController($pdo);
$router->get('/api/notifications', [$notifications, 'show']);
$router->patch('/api/notifications', [$notifications, 'update']);
$router->post('/api/push/subscriptions', [$notifications, 'subscribe']);
$router->delete('/api/push/subscriptions', [$notifications, 'unsubscribe']);
$router->post('/api/push/test', [$notifications, 'test']);

$account = new AccountController($pdo);
$router->get('/api/account/export', [$account, 'export']);
$router->delete('/api/account', [$account, 'delete']);

$public = new PublicController($pdo);
$router->get('/api/public/{identifier}', [$public, 'show']);
$router->get('/api/public/{identifier}/progress/{careerCode}', [$public, 'progress']);

$events = new EventController($pdo);
$router->post('/api/events', [$events, 'record']);

$feedback = new FeedbackController($pdo);
$router->post('/api/feedback', [$feedback, 'create']);

// Panel de superadmin: 404 para todos los que no están en SUPERADMIN_GOOGLE_SUBS.
$admin = new AdminController($pdo);
$router->get('/api/admin/overview', [$admin, 'overview']);
$router->get('/api/admin/users', [$admin, 'users']);
$router->get('/api/admin/users/{id}', [$admin, 'user']);
$router->get('/api/admin/wrapped-profiles', [$admin, 'wrappedProfiles']);
$router->post('/api/admin/guarani-fetch', [$admin, 'fetchGuarani']);
$router->get('/api/admin/feedback', [$feedback, 'adminIndex']);
$router->patch('/api/admin/feedback/{id}', [$feedback, 'adminUpdate']);
$adminMail = new AdminMailController($pdo);
$router->get('/api/admin/mail', [$adminMail, 'index']);
$router->get('/api/admin/mail/audience', [$adminMail, 'audience']);
$router->get('/api/admin/mail/users', [$adminMail, 'users']);
$router->post('/api/admin/mail/preview', [$adminMail, 'preview']);
$router->post('/api/admin/mail/test', [$adminMail, 'test']);
$router->post('/api/admin/mail/broadcast', [$adminMail, 'broadcast']);
$router->get('/api/admin/mail/{id}', [$adminMail, 'show']);
$router->post('/api/admin/mail/{id}/cancel', [$adminMail, 'cancel']);

// Baja de los mails (link al pie de cada mail): público, va firmado.
$unsubscribe = new MailUnsubscribeController($pdo);
$router->get('/api/mail/unsubscribe', [$unsubscribe, 'show']);
$router->post('/api/mail/unsubscribe', [$unsubscribe, 'confirm']);
$router->post('/api/mail/ses-events', [new MailEventsController($pdo), 'sns']);

$router->dispatch($request);
