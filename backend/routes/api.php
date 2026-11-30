<?php

use App\Http\Controllers\Api\V1\Admin;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\ImportController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PdfReportController;
use App\Http\Controllers\Api\V1\QuestionImageController;
use App\Http\Controllers\Api\V1\Student;
use App\Http\Controllers\Api\V1\Superadmin;
use App\Http\Controllers\Api\V1\Teacher;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1  (prefix: /api/v1, configured in bootstrap/app.php)
|--------------------------------------------------------------------------
| Contract: docs/openapi.yaml. Lists accept ?search, ?filter[key], ?sort=col|-col,
| ?page and ?per_page; every response is JSON.
*/

Route::get('/openapi.yaml', fn () => response()->file(base_path('docs/openapi.yaml'), ['Content-Type' => 'application/yaml']))
    ->name('api.openapi');

Route::prefix('auth')->name('auth.')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:5,1')->name('password.email');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
});

Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
    Route::prefix('auth')->name('auth.')->group(function () {
        Route::get('/me', [AuthController::class, 'me'])->name('me');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::put('/profile', [AuthController::class, 'updateProfile'])->name('profile');
        Route::put('/password', [AuthController::class, 'updatePassword'])->name('password');
    });

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read', [NotificationController::class, 'markRead'])->name('notifications.read');

    Route::prefix('superadmin')->name('superadmin.')->middleware('role:superadmin')->group(function () {
        Route::get('/dashboard', [Superadmin\PlatformController::class, 'dashboard'])->name('dashboard');
        Route::get('/analytics', [Superadmin\PlatformController::class, 'analytics'])->name('analytics');
        Route::get('/health', [Superadmin\PlatformController::class, 'health'])->name('health');
        Route::get('/audit-logs', [Superadmin\PlatformController::class, 'auditLogs'])->name('audit-logs');
        Route::get('/settings/{group}', [Superadmin\PlatformController::class, 'settings'])->whereIn('group', ['general', 'security'])->name('settings.show');
        Route::put('/settings/{group}', [Superadmin\PlatformController::class, 'updateSettings'])->whereIn('group', ['general', 'security'])->name('settings.update');

        Route::apiResource('institutions', Superadmin\InstitutionController::class);
        Route::get('/institutions/{institution}/domains', [Superadmin\InstitutionDomainController::class, 'index'])->name('institutions.domains.index');
        Route::post('/institutions/{institution}/domains', [Superadmin\InstitutionDomainController::class, 'store'])->name('institutions.domains.store');
        Route::patch('/institutions/{institution}/domains/{domain}', [Superadmin\InstitutionDomainController::class, 'update'])->name('institutions.domains.update');
        Route::delete('/institutions/{institution}/domains/{domain}', [Superadmin\InstitutionDomainController::class, 'destroy'])->name('institutions.domains.destroy');

        Route::apiResource('subscription-plans', Superadmin\SubscriptionPlanController::class);
        Route::apiResource('subscriptions', Superadmin\SubscriptionController::class)->only(['index', 'store', 'update']);
        Route::get('/users', [Superadmin\UserController::class, 'index'])->name('users.index');
        Route::post('/announcements', [NotificationController::class, 'announce'])->middleware('throttle:10,1')->name('announcements.store');
        Route::patch('/users/{user}', [Superadmin\UserController::class, 'update'])->name('users.update');
    });

    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::get('/dashboard', [Admin\InstitutionAdminController::class, 'dashboard'])->name('dashboard');
        Route::get('/settings', [Admin\InstitutionAdminController::class, 'settings'])->name('settings.show');
        Route::put('/settings', [Admin\InstitutionAdminController::class, 'updateSettings'])->name('settings.update');
        Route::get('/audit-logs', [Admin\InstitutionAdminController::class, 'auditLogs'])->name('audit-logs');
        Route::post('/announcements', [NotificationController::class, 'announce'])->middleware('throttle:10,1')->name('announcements.store');

        Route::get('/students/export', [Admin\StudentController::class, 'export'])->name('students.export');
        Route::get('/imports/{type}/template', [ImportController::class, 'template'])->whereIn('type', ['students', 'teachers', 'groups'])->name('imports.template');
        Route::post('/imports/{type}', [ImportController::class, 'store'])->whereIn('type', ['students', 'teachers', 'groups'])->name('imports.store');
        Route::get('/imports/{import}', [ImportController::class, 'show'])->whereNumber('import')->name('imports.show');
        Route::apiResource('students', Admin\StudentController::class);

        Route::apiResource('teachers', Admin\TeacherController::class);
        Route::post('/teachers/{teacher}/assignments', [Admin\TeacherController::class, 'assign'])->name('teachers.assign');
        Route::delete('/teachers/{teacher}/assignments/{assignment}', [Admin\TeacherController::class, 'unassign'])->name('teachers.unassign');

        Route::apiResource('directions', Admin\DirectionController::class)->parameters(['directions' => 'id']);
        Route::apiResource('subjects', Admin\SubjectController::class)->parameters(['subjects' => 'id']);
        Route::apiResource('groups', Admin\GroupController::class)->parameters(['groups' => 'id']);
        Route::apiResource('academic-years', Admin\AcademicYearController::class)->parameters(['academic-years' => 'id']);
        Route::apiResource('enrollments', Admin\EnrollmentController::class)->only(['index', 'store', 'destroy']);

        Route::get('/tests', [Admin\AssessmentController::class, 'tests'])->name('tests.index');
        Route::get('/tests/{test}', [Admin\AssessmentController::class, 'showTest'])->name('tests.show');
        Route::patch('/tests/{test}/status', [Admin\AssessmentController::class, 'updateTestStatus'])->name('tests.status');
        Route::get('/monitoring', [Admin\AssessmentController::class, 'monitoring'])->name('monitoring');
        Route::get('/results/export', [Admin\AssessmentController::class, 'exportResults'])->name('results.export');
        Route::get('/results', [Admin\AssessmentController::class, 'results'])->name('results.index');
        Route::get('/rankings', [Admin\AssessmentController::class, 'rankings'])->name('rankings');
        Route::get('/reports', [Admin\AssessmentController::class, 'reports'])->name('reports');
        Route::get('/reports/institution.pdf', [PdfReportController::class, 'institution'])->name('reports.institution-pdf');
        Route::get('/reports/groups/{group}.pdf', [PdfReportController::class, 'group'])->name('reports.group-pdf');
        Route::get('/reports/students/{student}.pdf', [PdfReportController::class, 'student'])->name('reports.student-pdf');
    });

    Route::prefix('teacher')->name('teacher.')->middleware('role:teacher')->group(function () {
        Route::get('/dashboard', [Teacher\WorkspaceController::class, 'dashboard'])->name('dashboard');
        Route::get('/subjects', [Teacher\WorkspaceController::class, 'subjects'])->name('subjects');
        Route::get('/groups', [Teacher\WorkspaceController::class, 'groups'])->name('groups');
        Route::get('/groups/{group}/students', [Teacher\WorkspaceController::class, 'groupStudents'])->name('groups.students');
        Route::get('/active-attempts', [Teacher\WorkspaceController::class, 'activeAttempts'])->name('active-attempts');
        Route::get('/results/export', [Teacher\WorkspaceController::class, 'exportResults'])->name('results.export');
        Route::get('/results', [Teacher\WorkspaceController::class, 'results'])->name('results');
        Route::get('/performance', [Teacher\WorkspaceController::class, 'studentPerformance'])->name('performance');
        Route::get('/rankings', [Teacher\WorkspaceController::class, 'rankings'])->name('rankings');
        Route::get('/tests/{test}/analytics', [Teacher\WorkspaceController::class, 'questionAnalytics'])->name('tests.analytics');
        Route::get('/tests/{test}/report.pdf', [PdfReportController::class, 'test'])->name('tests.report-pdf');
        Route::get('/reports/summary.pdf', [PdfReportController::class, 'teacher'])->name('reports.summary-pdf');

        Route::get('/imports/{type}/template', [ImportController::class, 'template'])->whereIn('type', ['questions'])->name('imports.template');
        Route::post('/imports/{type}', [ImportController::class, 'store'])->whereIn('type', ['questions'])->name('imports.store');
        Route::get('/imports/{import}', [ImportController::class, 'show'])->whereNumber('import')->name('imports.show');

        Route::apiResource('question-categories', Teacher\QuestionCategoryController::class)->except('show');
        Route::apiResource('questions', Teacher\QuestionController::class);
        Route::post('/questions/{question}/image', [QuestionImageController::class, 'store'])->middleware('throttle:30,1')->name('questions.image.store');
        Route::get('/questions/{question}/image', [QuestionImageController::class, 'showForTeacher'])->name('questions.image.show');
        Route::delete('/questions/{question}/image', [QuestionImageController::class, 'destroy'])->name('questions.image.destroy');
        Route::apiResource('tests', Teacher\TestController::class);
        Route::post('/tests/{test}/publish', [Teacher\TestController::class, 'publish'])->name('tests.publish');
        Route::post('/tests/{test}/close', [Teacher\TestController::class, 'close'])->name('tests.close');
        Route::post('/tests/{test}/assignments', [Teacher\TestController::class, 'assign'])->name('tests.assign');
        Route::delete('/tests/{test}/assignments/{assignment}', [Teacher\TestController::class, 'unassign'])->name('tests.unassign');
    });

    Route::prefix('student')->name('student.')->middleware('role:student')->group(function () {
        Route::get('/dashboard', [Student\PortalController::class, 'dashboard'])->name('dashboard');
        Route::get('/tests', [Student\PortalController::class, 'tests'])->name('tests');
        Route::post('/tests/{test}/attempts', [Student\AttemptController::class, 'store'])->name('attempts.store');
        Route::get('/attempts', [Student\PortalController::class, 'attempts'])->name('attempts.index');
        Route::get('/attempts/{attempt}', [Student\AttemptController::class, 'show'])->name('attempts.show');
        Route::put('/attempts/{attempt}/answers', [Student\AttemptController::class, 'answer'])->middleware('throttle:autosave')->name('attempts.answer');
        Route::get('/attempts/{attempt}/questions/{questionId}/image', [QuestionImageController::class, 'showForStudent'])->whereNumber('questionId')->name('attempts.question-image');
        Route::post('/attempts/{attempt}/submit', [Student\AttemptController::class, 'submit'])->name('attempts.submit');
        Route::get('/results', [Student\PortalController::class, 'results'])->name('results.index');
        Route::get('/results/{result}', [Student\PortalController::class, 'showResult'])->name('results.show');
        Route::get('/rankings', [Student\PortalController::class, 'rankings'])->name('rankings');
        Route::get('/notifications', [Student\PortalController::class, 'notifications'])->name('notifications');
        Route::post('/notifications/read', [Student\PortalController::class, 'markNotificationsRead'])->name('notifications.read');
    });
});
