<?php

use App\Http\Controllers\Api;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\GovController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

// ---- Publik
Route::get('/', [SiteController::class, 'home'])->name('landing');
Route::get('/produk', [SiteController::class, 'products']);
Route::get('/produk/{slug}', [SiteController::class, 'product'])->where('slug', '[a-z0-9-]+');
Route::get('/berita', [SiteController::class, 'news']);
Route::get('/berita/{slug}', [SiteController::class, 'article'])->where('slug', '[a-z0-9-]+');
Route::get('/kegiatan', [SiteController::class, 'reports']);
Route::get('/halaman/{slug}', [SiteController::class, 'infoPage'])->where('slug', '[a-z0-9-]+');
Route::get('/kontak', [SiteController::class, 'contact']);
Route::post('/kontak', [SiteController::class, 'submitContact'])->middleware('throttle:5,10');
Route::get('/media/{id}.{ext}', [SiteController::class, 'media'])->whereNumber('id')->where('ext', 'jpg|png|webp|gif');
Route::get('/sitemap.xml', [SiteController::class, 'sitemap']);
Route::get('/robots.txt', fn () => response("User-agent: *\nDisallow: /app/\nDisallow: /pemerintah/\nDisallow: /api/\nDisallow: /masuk\nDisallow: /daftar/\nDisallow: /hadir\nSitemap: ".rtrim(config('app.url'), '/')."/sitemap.xml\n", 200, ['Content-Type' => 'text/plain']));
Route::middleware('guest')->group(function () {
    Route::get('/masuk', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/masuk', [AuthController::class, 'login'])->middleware('throttle:10,1');
});
Route::middleware('auth')->group(function () {
    Route::get('/mfa', [AuthController::class, 'showMfa']);
    Route::post('/mfa', [AuthController::class, 'verifyMfa'])->middleware('throttle:20,1');
    Route::get('/mfa/atur', [AuthController::class, 'showSetup']);
    Route::post('/mfa/atur', [AuthController::class, 'confirmSetup'])->middleware('throttle:20,1');
    Route::post('/keluar', [AuthController::class, 'logout'])->name('logout');
});

Route::get('/daftar/{token}', [PublicController::class, 'registration'])->where('token', '[a-z0-9]{10,40}');
Route::get('/daftar/{token}/sekolah', [PublicController::class, 'searchSchool'])->middleware('throttle:60,1');
Route::post('/daftar/{token}', [PublicController::class, 'submit'])->middleware('throttle:10,1');
Route::post('/daftar/{token}/verifikasi', [PublicController::class, 'verify'])->middleware('throttle:20,1');
Route::get('/verifikasi', [PublicController::class, 'verifyForm']);
Route::get('/verifikasi/{code}', [PublicController::class, 'verifyCertificate'])->middleware('throttle:60,1');
Route::middleware(['auth', 'portal:teacher'])->group(function () {
    Route::get('/hadir', [PublicController::class, 'checkinPage']);
    Route::post('/hadir', [PublicController::class, 'checkin'])->middleware('throttle:30,1');
});

// ---- SPA
Route::middleware(['auth', 'portal:app'])->get('/app/{any?}', fn () => view('app'))->where('any', '.*');
Route::middleware(['auth', 'portal:gov'])->get('/pemerintah/{any?}', fn () => view('gov'))->where('any', '.*');
Route::middleware(['auth', 'portal:any', 'signed'])->get('/unduh/laporan/{id}', [ReportController::class, 'download'])->name('report.download');

// ---- JSON untuk SPA (sesi + CSRF)
Route::middleware(['auth', 'portal:any'])->prefix('api')->group(function () {
    Route::get('me', [Api\MeController::class, 'profile']);
    Route::get('inbox', [Api\MeController::class, 'inbox']);
    Route::post('inbox/{id}/read', [Api\MeController::class, 'readInbox'])->whereNumber('id');
    Route::post('inbox/read-all', [Api\MeController::class, 'readAll']);
    Route::put('me/password', [Api\MeController::class, 'password']);
    Route::put('me/preferences', [Api\MeController::class, 'preferences']);
    Route::get('me/tokens', [Api\MeController::class, 'tokens']);
    Route::post('me/tokens', [Api\MeController::class, 'createToken']);
    Route::delete('me/tokens/{id}', [Api\MeController::class, 'revokeToken'])->whereNumber('id');

    Route::get('reports', [ReportController::class, 'index']);
    Route::post('reports', [ReportController::class, 'store'])->middleware('throttle:20,1');
    Route::get('reports/{id}', [ReportController::class, 'show']);

    Route::get('tickets', [Api\CrmController::class, 'tickets']);
    Route::post('tickets', [Api\CrmController::class, 'openTicket'])->middleware('throttle:20,1');
    Route::get('tickets/{id}', [Api\CrmController::class, 'ticket'])->whereNumber('id');
    Route::post('tickets/{id}/reply', [Api\CrmController::class, 'replyTicket'])->whereNumber('id');
    Route::get('tickets/{id}/messages/{mid}/attachment', [Api\CrmController::class, 'attachment'])->whereNumber(['id', 'mid']);
    Route::get('tasks', [Api\CrmController::class, 'tasks']);
    Route::get('tasks/{id}', [Api\CrmController::class, 'task'])->whereNumber('id');
    Route::post('tasks/{id}/move', [Api\CrmController::class, 'moveTask'])->whereNumber('id');

    // Portal guru & Event Organizer
    Route::get('teacher/home', [Api\PortalController::class, 'teacherHome']);
    Route::post('teacher/participations/{pid}/survey', [Api\PortalController::class, 'submitSurvey'])->whereNumber('pid');
    Route::post('teacher/participations/{pid}/task', [Api\PortalController::class, 'submitTask'])->whereNumber('pid');
    Route::get('teacher/contents/export', [Api\PortalController::class, 'exportMyContents']);
    Route::get('certificates/{id}/pdf', [Api\PortalController::class, 'certificatePdf'])->whereNumber('id');
    Route::get('eo/workshops', [Api\PortalController::class, 'eoWorkshops']);
    Route::get('workshops/{id}/rooming', [Api\WorkshopController::class, 'rooming'])->whereNumber('id');
    Route::get('workshops/{id}/rooming/export', [Api\WorkshopController::class, 'exportRooming'])->whereNumber('id');

    // Government Portal (scope diturunkan di server)
    Route::middleware('portal:gov')->prefix('gov')->group(function () {
        Route::get('dashboard', [GovController::class, 'dashboard']);
        Route::get('maps', [GovController::class, 'maps']);
        Route::get('regions', [GovController::class, 'regions']);
        Route::get('schools', [GovController::class, 'schools']);
        Route::get('schools/{id}', [GovController::class, 'school'])->whereNumber('id');
        Route::get('teachers', [GovController::class, 'teachers']);
        Route::get('follow-ups', [GovController::class, 'followUps']);
        Route::post('follow-ups', [GovController::class, 'createFollowUp']);
        Route::post('follow-ups/{id}/move', [GovController::class, 'moveFollowUp'])->whereNumber('id');
        Route::get('assignees', [GovController::class, 'assignees']);
    });

    // Portal internal PT SEN
    Route::middleware('portal:internal')->group(function () {
        Route::get('dashboard', [Api\OpsController::class, 'dashboard']);

        Route::get('regions', [Api\MasterController::class, 'regions']);
        Route::post('regions/import', [Api\MasterController::class, 'importRegions']);
        Route::get('schools', [Api\MasterController::class, 'schools']);
        Route::post('schools', [Api\MasterController::class, 'saveSchool']);
        Route::get('schools/template', [Api\MasterController::class, 'schoolTemplate']);
        Route::post('schools/import', [Api\MasterController::class, 'importSchools'])->middleware('throttle:20,1');
        Route::get('schools/{id}', [Api\MasterController::class, 'school'])->whereNumber('id');
        Route::put('schools/{id}', [Api\MasterController::class, 'saveSchool'])->whereNumber('id');
        Route::post('schools/{id}/devices', [Api\MasterController::class, 'saveDevice'])->whereNumber('id');
        Route::put('schools/{id}/devices/{did}', [Api\MasterController::class, 'saveDevice'])->whereNumber(['id', 'did']);
        Route::post('schools/{id}/devices/{did}/credential', [Api\MasterController::class, 'deviceCredential'])->whereNumber(['id', 'did']);
        Route::post('schools/{id}/geocode', [Api\OpsController::class, 'geocode'])->whereNumber('id');
        Route::post('schools/{id}/location', [Api\OpsController::class, 'setLocation'])->whereNumber('id');
        Route::post('schools/{id}/location/reject', [Api\OpsController::class, 'rejectLocation'])->whereNumber('id');
        Route::get('school-requests', [Api\MasterController::class, 'schoolRequests']);
        Route::post('school-requests/{id}', [Api\MasterController::class, 'handleSchoolRequest'])->whereNumber('id');
        Route::get('organizations', [Api\MasterController::class, 'organizations']);
        Route::post('organizations', [Api\MasterController::class, 'saveOrganization']);
        Route::put('organizations/{id}', [Api\MasterController::class, 'saveOrganization'])->whereNumber('id');
        Route::get('teachers', [Api\MasterController::class, 'teachers']);
        Route::get('teachers/{id}', [Api\MasterController::class, 'teacher'])->whereNumber('id');
        Route::put('teachers/{id}', [Api\MasterController::class, 'updateTeacher'])->whereNumber('id');
        Route::post('teachers/{id}/placement', [Api\MasterController::class, 'placeTeacher'])->whereNumber('id');
        Route::get('identity-conflicts', [Api\MasterController::class, 'conflicts']);
        Route::post('identity-conflicts/{id}', [Api\MasterController::class, 'resolveConflict'])->whereNumber('id');

        Route::get('programs', [Api\WorkshopController::class, 'programs']);
        Route::post('programs', [Api\WorkshopController::class, 'saveProgram']);
        Route::get('programs/{id}', [Api\WorkshopController::class, 'program'])->whereNumber('id');
        Route::put('programs/{id}', [Api\WorkshopController::class, 'saveProgram'])->whereNumber('id');
        Route::put('programs/{id}/targets', [Api\WorkshopController::class, 'saveTargets'])->whereNumber('id');
        Route::get('organizers', [Api\WorkshopController::class, 'organizers']);
        Route::get('instructors', [Api\WorkshopController::class, 'instructors']);
        Route::post('instructors', [Api\WorkshopController::class, 'saveInstructor']);
        Route::put('instructors/{id}', [Api\WorkshopController::class, 'saveInstructor'])->whereNumber('id');

        Route::get('workshops', [Api\WorkshopController::class, 'index']);
        Route::post('workshops', [Api\WorkshopController::class, 'save']);
        Route::prefix('workshops/{id}')->whereNumber('id')->group(function () {
            Route::get('/', [Api\WorkshopController::class, 'show']);
            Route::put('/', [Api\WorkshopController::class, 'save']);
            Route::post('status', [Api\WorkshopController::class, 'transition']);
            Route::post('reconcile', [Api\WorkshopController::class, 'reconcile']);
            Route::put('policy', [Api\WorkshopController::class, 'savePolicy']);
            Route::get('sessions', [Api\WorkshopController::class, 'sessions']);
            Route::post('sessions', [Api\WorkshopController::class, 'saveSession']);
            Route::put('sessions/{sid}', [Api\WorkshopController::class, 'saveSession'])->whereNumber('sid');
            Route::delete('sessions/{sid}', [Api\WorkshopController::class, 'deleteSession'])->whereNumber('sid');
            Route::get('sessions/{sid}/qr', [Api\WorkshopController::class, 'sessionQr'])->whereNumber('sid');
            Route::get('participants', [Api\WorkshopController::class, 'participants']);
            Route::post('participants', [Api\WorkshopController::class, 'addParticipant']);
            Route::post('participants/import', [Api\WorkshopController::class, 'importParticipants']);
            Route::get('participants/export', [Api\WorkshopController::class, 'exportParticipants']);
            Route::post('participants/{pid}/verify', [Api\WorkshopController::class, 'verifyParticipant'])->whereNumber('pid');
            Route::post('participants/{pid}/status', [Api\WorkshopController::class, 'participantStatus'])->whereNumber('pid');
            Route::post('participants/{pid}/move', [Api\WorkshopController::class, 'moveParticipant'])->whereNumber('pid');
            Route::get('attendance', [Api\WorkshopController::class, 'attendance']);
            Route::post('attendance', [Api\WorkshopController::class, 'correctAttendance']);
            Route::get('results', [Api\WorkshopController::class, 'results']);
            Route::post('assessments', [Api\WorkshopController::class, 'saveAssessment']);
            Route::post('tasks', [Api\WorkshopController::class, 'saveTask']);
            Route::post('tasks/{tid}/review', [Api\WorkshopController::class, 'reviewTask'])->whereNumber('tid');
            Route::get('surveys', [Api\WorkshopController::class, 'surveys']);
            Route::post('certificates', [Api\WorkshopController::class, 'issueCertificates']);
            Route::post('rooms', [Api\WorkshopController::class, 'addRooms']);
            Route::post('rooming/allocate', [Api\WorkshopController::class, 'allocate']);
            Route::post('rooming/auto', [Api\WorkshopController::class, 'autoAllocate']);
            Route::delete('rooming/{aid}', [Api\WorkshopController::class, 'deallocate'])->whereNumber('aid');
            Route::get('costs', [Api\WorkshopController::class, 'costs']);
            Route::post('costs', [Api\WorkshopController::class, 'saveCost']);
            Route::post('costs/{cid}', [Api\WorkshopController::class, 'saveCost'])->whereNumber('cid');
            Route::post('costs/{cid}/status', [Api\WorkshopController::class, 'costStatus'])->whereNumber('cid');
            Route::get('costs/{cid}/document', [Api\WorkshopController::class, 'costDocument'])->whereNumber('cid');
        });
        Route::post('certificates/{cid}/revoke', [Api\WorkshopController::class, 'revokeCertificate'])->whereNumber('cid');

        Route::get('plans', [Api\CommerceController::class, 'plans']);
        Route::post('plans', [Api\CommerceController::class, 'savePlan']);
        Route::post('plans/{id}', [Api\CommerceController::class, 'savePlan'])->whereNumber('id');
        Route::get('contracts', [Api\CommerceController::class, 'contracts']);
        Route::post('contracts', [Api\CommerceController::class, 'createContract']);
        Route::get('contracts/{id}', [Api\CommerceController::class, 'contract'])->whereNumber('id');
        Route::post('contracts/{id}/activate', [Api\CommerceController::class, 'activate'])->whereNumber('id');
        Route::post('contracts/{id}/status', [Api\CommerceController::class, 'contractStatus'])->whereNumber('id');
        Route::post('contracts/{id}/renew', [Api\CommerceController::class, 'renew'])->whereNumber('id');
        Route::post('contracts/{id}/seats', [Api\CommerceController::class, 'addSeat'])->whereNumber('id');
        Route::post('contracts/{id}/seats/{sid}/transfer', [Api\CommerceController::class, 'transferSeat'])->whereNumber(['id', 'sid']);
        Route::post('contracts/{id}/seats/{sid}/end', [Api\CommerceController::class, 'endSeat'])->whereNumber(['id', 'sid']);
        Route::get('billing/summary', [Api\CommerceController::class, 'summary']);
        Route::get('invoices', [Api\CommerceController::class, 'invoices']);
        Route::post('invoices', [Api\CommerceController::class, 'createInvoice']);
        Route::get('invoices/{id}', [Api\CommerceController::class, 'invoice'])->whereNumber('id');
        Route::put('invoices/{id}', [Api\CommerceController::class, 'updateInvoice'])->whereNumber('id');
        Route::post('invoices/{id}/issue', [Api\CommerceController::class, 'issueInvoice'])->whereNumber('id');
        Route::post('invoices/{id}/void', [Api\CommerceController::class, 'voidInvoice'])->whereNumber('id');
        Route::post('invoices/{id}/credit', [Api\CommerceController::class, 'creditInvoice'])->whereNumber('id');
        Route::get('payments', [Api\CommerceController::class, 'payments']);
        Route::post('payments', [Api\CommerceController::class, 'recordPayment']);
        Route::post('payments/{id}/allocate', [Api\CommerceController::class, 'allocatePayment'])->whereNumber('id');
        Route::post('payments/{id}/reject', [Api\CommerceController::class, 'rejectPayment'])->whereNumber('id');
        Route::get('payments/{id}/proof', [Api\CommerceController::class, 'paymentProof'])->whereNumber('id');
        Route::get('webhooks', [Api\CommerceController::class, 'webhooks']);

        Route::get('map', [Api\OpsController::class, 'map']);
        Route::get('map/unmapped', [Api\OpsController::class, 'unmapped']);
        Route::get('map/log', [Api\OpsController::class, 'locationLog']);
        Route::get('activity', [Api\OpsController::class, 'activity']);
        Route::get('activity/events', [Api\OpsController::class, 'events']);
        Route::get('activity/dead-letters', [Api\OpsController::class, 'deadLetters']);
        Route::post('activity/dead-letters/{id}/replay', [Api\OpsController::class, 'replay'])->whereNumber('id');
        Route::post('activity/dead-letters/{id}/ignore', [Api\OpsController::class, 'ignoreDeadLetter'])->whereNumber('id');
        Route::get('activity/sync-logs', [Api\OpsController::class, 'syncLogs']);
        Route::get('devices', [Api\OpsController::class, 'devices']);
        Route::put('devices/{id}', [Api\OpsController::class, 'verifyDevice'])->whereNumber('id');
        Route::get('contents', [Api\OpsController::class, 'contents']);
        Route::put('contents/{id}', [Api\OpsController::class, 'excludeContent'])->whereNumber('id');
        Route::get('ifp', [Api\OpsController::class, 'ifp']);

        Route::get('alerts', [Api\CrmController::class, 'alerts']);
        Route::post('alerts/evaluate', [Api\CrmController::class, 'evaluate']);
        Route::post('alerts/{id}/validate', [Api\CrmController::class, 'validateAlert'])->whereNumber('id');
        Route::post('tasks', [Api\CrmController::class, 'createTask']);
        Route::get('assignees', [Api\CrmController::class, 'assignees']);

        Route::get('admin/users', [Api\AdminController::class, 'users']);
        Route::post('admin/users', [Api\AdminController::class, 'saveUser']);
        Route::put('admin/users/{id}', [Api\AdminController::class, 'saveUser'])->whereNumber('id');
        Route::post('admin/users/{id}/reset-mfa', [Api\AdminController::class, 'resetMfa'])->whereNumber('id');
        Route::get('admin/officials', [Api\AdminController::class, 'officials']);
        Route::post('admin/officials/{id}/assignments', [Api\AdminController::class, 'saveAssignment'])->whereNumber('id');
        Route::post('admin/assignments/{id}/revoke', [Api\AdminController::class, 'revokeAssignment'])->whereNumber('id');
        Route::get('admin/gov-organizations', [Api\AdminController::class, 'govOrganizations']);
        Route::get('admin/service-tokens', [Api\AdminController::class, 'serviceTokens']);
        Route::post('admin/service-tokens', [Api\AdminController::class, 'createServiceToken']);
        Route::delete('admin/service-tokens/{id}', [Api\AdminController::class, 'revokeServiceToken'])->whereNumber('id');
        Route::get('admin/agreements', [Api\AdminController::class, 'agreements']);
        Route::post('admin/agreements', [Api\AdminController::class, 'saveAgreement']);
        Route::put('admin/agreements/{id}', [Api\AdminController::class, 'saveAgreement'])->whereNumber('id');
        Route::get('admin/settings', [Api\AdminController::class, 'settings']);
        Route::put('admin/settings/{key}', [Api\AdminController::class, 'saveSettings']);
        Route::get('admin/audit', [Api\AdminController::class, 'audit']);

        // CMS situs publik
        Route::get('cms/overview', [Api\CmsController::class, 'overview']);
        Route::get('cms/products', [Api\CmsController::class, 'products']);
        Route::post('cms/products', [Api\CmsController::class, 'saveProduct']);
        Route::post('cms/products/sort', [Api\CmsController::class, 'sortProducts']);
        Route::get('cms/products/{id}', [Api\CmsController::class, 'product'])->whereNumber('id');
        Route::put('cms/products/{id}', [Api\CmsController::class, 'saveProduct'])->whereNumber('id');
        Route::delete('cms/products/{id}', [Api\CmsController::class, 'deleteProduct'])->whereNumber('id');
        Route::get('cms/posts', [Api\CmsController::class, 'posts']);
        Route::post('cms/posts', [Api\CmsController::class, 'savePost']);
        Route::get('cms/posts/{id}', [Api\CmsController::class, 'post'])->whereNumber('id');
        Route::put('cms/posts/{id}', [Api\CmsController::class, 'savePost'])->whereNumber('id');
        Route::delete('cms/posts/{id}', [Api\CmsController::class, 'deletePost'])->whereNumber('id');
        Route::post('cms/{type}/{id}/revisions/{rev}/restore', [Api\CmsController::class, 'restore'])->where('type', 'produk|post')->whereNumber(['id', 'rev']);
        Route::post('cms/preview', [Api\CmsController::class, 'preview'])->middleware('throttle:120,1');
        Route::get('cms/workshops', [Api\CmsController::class, 'workshops']);
        Route::get('cms/workshops/{id}/draft', [Api\CmsController::class, 'workshopDraft'])->whereNumber('id');
        Route::get('cms/media', [Api\CmsController::class, 'media']);
        Route::post('cms/media', [Api\CmsController::class, 'upload'])->middleware('throttle:60,1');
        Route::put('cms/media/{id}', [Api\CmsController::class, 'updateMedia'])->whereNumber('id');
        Route::get('cms/media/{id}/usage', [Api\CmsController::class, 'mediaUsage'])->whereNumber('id');
        Route::delete('cms/media/{id}', [Api\CmsController::class, 'deleteMedia'])->whereNumber('id');
        Route::get('cms/inquiries', [Api\CmsController::class, 'inquiries']);
        Route::put('cms/inquiries/{id}', [Api\CmsController::class, 'updateInquiry'])->whereNumber('id');
        Route::get('cms/site', [Api\CmsController::class, 'site']);
        Route::put('cms/site', [Api\CmsController::class, 'saveSite']);
    });
});
Route::middleware(['auth', 'portal:internal'])->get('/cetak/invoice/{id}', [Api\CommerceController::class, 'printInvoice'])->whereNumber('id');
