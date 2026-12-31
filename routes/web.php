<?php

use App\Http\Controllers\Admin\CallFreezeController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\MfaController;
use App\Http\Controllers\Auth\MfaSetupController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Billing\BillingAccountController;
use App\Http\Controllers\Billing\InvoiceController;
use App\Http\Controllers\Billing\RateTableController;
use App\Http\Controllers\Billing\UsageReportController;
use App\Http\Controllers\CRM\ContactController;
use App\Http\Controllers\CRM\TicketController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Install\WizardController;
use App\Http\Controllers\PBX\CallQueueController;
use App\Http\Controllers\PBX\CallRecordController;
use App\Http\Controllers\PBX\BrowserRegistrationController;
use App\Http\Controllers\PBX\ConsultationController;
use App\Http\Controllers\PBX\DidController;
use App\Http\Controllers\PBX\ExtensionController;
use App\Http\Controllers\PBX\IvrController;
use App\Http\Controllers\PBX\RingGroupController;
use App\Http\Controllers\PBX\RouteController;
use App\Http\Controllers\PBX\TrunkController;
use App\Http\Controllers\PBX\SharedVoicemailController;
use App\Http\Controllers\PBX\VoicemailController;
use App\Http\Controllers\PBX\SipProfileController;
use App\Http\Controllers\PBX\NumberTranslationController;
use App\Http\Controllers\PBX\DeviceProvisionController;
use App\Http\Controllers\PBX\DialplanRuleController;
use App\Http\Controllers\PBX\BlacklistController;
use App\Http\Controllers\PBX\BusinessHoursController;
use App\Http\Controllers\PBX\MohController;
use App\Http\Controllers\PBX\CallAgentController;
use App\Http\Controllers\PBX\FeatureCodeController;
use App\Http\Controllers\Provision\ProvisionController;
use App\Http\Controllers\Server\OperationsController;
use App\Http\Controllers\Server\ServerController;
use App\Http\Controllers\SMS\SmsController;
use App\Http\Controllers\Settings\EmailController;
use App\Http\Controllers\Settings\LocaleController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\OrganizationController;
use App\Http\Controllers\Settings\UserController;
use App\Http\Middleware\AuthenticateBrowserSession;
use App\Http\Middleware\RequireLocalPbx;
use Illuminate\Support\Facades\Route;

// ── Setup Wizard (pre-install) ────────────────────────────────────────────
Route::prefix('setup')->name('install.')->middleware([\App\Http\Middleware\ProtectSetup::class, 'throttle:45,1'])->group(function () {
    Route::get('/', [WizardController::class, 'index'])->name('index');
    Route::post('/readiness', [WizardController::class, 'readiness'])->name('readiness');
    Route::post('/connection/{service}', [WizardController::class, 'connection'])
        ->whereIn('service', ['database', 'redis', 'freeswitch'])->name('connection');
    Route::post('/complete', [WizardController::class, 'complete'])->name('complete');
});

// ── Auth (accessible before install too) ─────────────────────────────────
Route::middleware(['installed'])->group(function () {
    Route::get('/login',  [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:8,1,login:')->name('login.post');
    Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

    // MFA
    Route::get('/mfa',  [MfaController::class, 'show'])->middleware(['auth', AuthenticateBrowserSession::class])->name('mfa');
    Route::post('/mfa', [MfaController::class, 'verify'])->middleware(['auth', AuthenticateBrowserSession::class, 'throttle:6,1,mfa-verify:'])->name('mfa.verify');

    // Password reset
    Route::get('/forgot-password',         [PasswordResetController::class, 'showForgotForm'])->name('password.request');
    Route::post('/forgot-password',        [PasswordResetController::class, 'sendResetLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}',  [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password',         [PasswordResetController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
});

// ── Authenticated application ─────────────────────────────────────────────
Route::middleware(['installed', 'auth', AuthenticateBrowserSession::class, \App\Http\Middleware\RequireVerifiedSession::class])->group(function () {

    Route::prefix('shared-voicemail')->middleware([RequireLocalPbx::class, 'throttle:60,1,shared-voicemail:'])->group(function () {
        Route::get('/{box?}', [SharedVoicemailController::class, 'index'])->whereUuid('box')->name('shared.voicemail');
        Route::get('/{box}/{msg}/audio', [SharedVoicemailController::class, 'audio'])->whereUuid(['box', 'msg']);
        Route::patch('/{box}/{msg}/folder', [SharedVoicemailController::class, 'folder'])->whereUuid(['box', 'msg']);
    });

    Route::get('/profile', [ProfileController::class, 'index'])->name('profile');
    Route::patch('/profile', [ProfileController::class, 'update'])->middleware('throttle:12,1,profile:')->name('profile.update');
    Route::patch('/profile/password', [ProfileController::class, 'changePassword'])
        ->middleware('throttle:6,1,profile-password:')->name('profile.password');
    Route::get('/profile/avatar', [ProfileController::class, 'avatar'])->name('profile.avatar');
    Route::post('/profile/avatar', [ProfileController::class, 'saveAvatar'])
        ->middleware('throttle:6,1,profile-avatar:')->name('profile.avatar.save');
    Route::patch('/profile/session-policy', [ProfileController::class, 'sessionPolicy'])
        ->middleware('throttle:4,1,owner-session-policy:')->name('profile.session-policy');
    Route::delete('/profile/sessions/{session}', [ProfileController::class, 'revoke'])
        ->whereUuid('session')->middleware('throttle:12,1,account-session:')->name('profile.sessions.revoke');
    Route::get('/settings/clock', [OperationsController::class, 'clock'])->middleware('throttle:30,1,server-clock:')->name('settings.clock');
    Route::patch('/settings/preferences/locale', [LocaleController::class, 'update'])->name('settings.locale');

    // Dashboard
    Route::get('/', fn() => redirect()->route('dashboard'));
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/metrics', [DashboardController::class, 'metrics'])->name('dashboard.metrics');
    Route::post('/rtc/registration', BrowserRegistrationController::class)
        ->middleware([RequireLocalPbx::class, 'throttle:12,1'])->name('rtc.registration');
    Route::get('/rtc/browser', [BrowserRegistrationController::class, 'show'])
        ->middleware(RequireLocalPbx::class)->name('rtc.browser');

    Route::middleware('nexvary.admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\GuideController::class, 'index'])->name('index');
        Route::post('/contacts', [\App\Http\Controllers\Admin\GuideController::class, 'storeContact'])->name('contacts.store');
        Route::post('/select-tenant', [\App\Http\Controllers\Admin\GuideController::class, 'selectTenant'])->name('select_tenant');
        Route::post('/{module}/draft', [\App\Http\Controllers\Admin\ConfigurationController::class, 'store'])->name('draft.store');

        // Emergency Call Freeze
        Route::get('/call-freeze',                           [CallFreezeController::class, 'index'])->name('call_freeze');
        Route::post('/call-freeze/tenant',                   [CallFreezeController::class, 'activateTenant'])->middleware(\App\Http\Middleware\RequireOutboundManagement::class)->name('call_freeze.tenant');
        Route::post('/call-freeze/gateway',                  [CallFreezeController::class, 'activateGateway'])->middleware(\App\Http\Middleware\RequireOutboundManagement::class)->name('call_freeze.gateway');
        Route::post('/call-freeze/{freeze}/deactivate',      [CallFreezeController::class, 'deactivate'])->whereUuid('freeze')->middleware(\App\Http\Middleware\RequireOutboundManagement::class)->name('call_freeze.deactivate');

        Route::patch('/fraud-protection/policy', [\App\Http\Controllers\Admin\OutboundPolicyController::class, 'update'])
            ->middleware(\App\Http\Middleware\RequireOutboundManagement::class)->name('fraud_protection.policy');

        Route::get('/maintenance/export', [\App\Http\Controllers\Admin\GuideController::class, 'exportDiagnostics'])
            ->middleware('throttle:6,1,diagnostics-export:')->name('diagnostics.export');
        Route::patch('/security/retention', [\App\Http\Controllers\Admin\AuditRetentionController::class, 'update'])
            ->middleware('throttle:6,1,audit-retention:')->name('audit.retention');
        Route::get('/security/export', [\App\Http\Controllers\Admin\GuideController::class, 'exportAudit'])
            ->middleware('throttle:6,1,audit-export:')->name('audit.export');

        Route::get('/{module}', [\App\Http\Controllers\Admin\GuideController::class, 'show'])->name('show');
    });

    Route::middleware(['nexvary.admin', RequireLocalPbx::class])->group(function () {
        Route::get('/pbx/sip-center', [\App\Http\Controllers\PBX\SipCenterController::class, 'index'])->name('pbx.sip-center');
        Route::patch('/pbx/sip-center/{trunk}/policy', [\App\Http\Controllers\PBX\SipCenterController::class, 'policy'])->name('pbx.sip-policy');
        Route::post('/pbx/sip-center/admission', [\App\Http\Controllers\Admin\OutboundPolicyController::class, 'activate'])
            ->middleware([\App\Http\Middleware\RequireOutboundManagement::class, 'throttle:10,1'])->name('pbx.sip-activate');
        Route::post('/pbx/sip-center/test-number', [\App\Http\Controllers\PBX\SipCenterController::class, 'testNumber'])
            ->middleware('throttle:30,1')->name('pbx.sip-test');
    });

    // ── PBX ───────────────────────────────────────────────────────────────

    Route::prefix('pbx')->name('pbx.')->middleware(['nexvary.admin', \App\Http\Middleware\RequireGatewayManagement::class])->group(function () {
        Route::resource('trunks', TrunkController::class);
        Route::post('trunks/{trunk}/reload',     [TrunkController::class, 'reload'])->name('trunks.reload');
        Route::post('trunks/{trunk}/activate',   [TrunkController::class, 'activate'])->name('trunks.activate');
        Route::post('trunks/{trunk}/deactivate', [TrunkController::class, 'deactivate'])->name('trunks.deactivate');
        Route::get('trunks/{trunk}/health',      [TrunkController::class, 'health'])->name('trunks.health');
        Route::get('trunks/presets/all',         [TrunkController::class, 'presets'])->name('trunks.presets');
    });

    Route::prefix('pbx')->name('pbx.')->middleware(['nexvary.admin', \App\Http\Middleware\RequireGatewayManagement::class])->group(function () {
        // DIDs
        Route::resource('dids', DidController::class);

        // Inbound & Outbound Routes
        Route::prefix('inbound-routes')->name('inbound_routes.')->group(function () {
            Route::get('/',          [RouteController::class, 'index'])->name('index');
            Route::get('/create',    [RouteController::class, 'create'])->name('create');
            Route::post('/',         [RouteController::class, 'store'])->name('store');
            Route::get('/{id}',      [RouteController::class, 'show'])->name('show');
            Route::get('/{id}/edit', [RouteController::class, 'edit'])->name('edit');
            Route::patch('/{id}',    [RouteController::class, 'update'])->name('update');
            Route::delete('/{id}',   [RouteController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('outbound-routes')->name('outbound_routes.')->middleware(\App\Http\Middleware\RequireOutboundManagement::class)->group(function () {
            Route::get('/',          [RouteController::class, 'index'])->name('index');
            Route::get('/create',    [RouteController::class, 'create'])->name('create');
            Route::post('/',         [RouteController::class, 'store'])->name('store');
            Route::get('/{id}',      [RouteController::class, 'show'])->name('show');
            Route::get('/{id}/edit', [RouteController::class, 'edit'])->name('edit');
            Route::patch('/{id}',    [RouteController::class, 'update'])->name('update');
            Route::delete('/{id}',   [RouteController::class, 'destroy'])->name('destroy');
        });
    });

    Route::prefix('pbx')->name('pbx.')->middleware(['nexvary.admin', RequireLocalPbx::class])->group(function () {
        Route::get('/fax', [\App\Http\Controllers\PBX\FaxController::class, 'index'])->name('fax.index');
        Route::post('/fax/contacts', [\App\Http\Controllers\PBX\FaxOutboxController::class, 'saveContacts'])
            ->middleware('throttle:20,1,pbx-fax-contacts:')->name('fax.contacts.save');
        Route::delete('/fax/contacts/{contact}', [\App\Http\Controllers\PBX\FaxOutboxController::class, 'removeContact'])
            ->whereUuid('contact')->name('fax.contacts.remove');
        Route::post('/fax/drafts', [\App\Http\Controllers\PBX\FaxOutboxController::class, 'draft'])
            ->middleware('throttle:6,1,pbx-fax-draft:')->name('fax.drafts.store');
        Route::get('/fax/drafts/{draft}', [\App\Http\Controllers\PBX\FaxOutboxController::class, 'retrieve'])
            ->whereUuid('draft')->name('fax.drafts.retrieve');
        Route::delete('/fax/drafts/{draft}', [\App\Http\Controllers\PBX\FaxOutboxController::class, 'discard'])
            ->whereUuid('draft')->name('fax.drafts.discard');
        Route::get('/fax/outbox', [\App\Http\Controllers\PBX\FaxOutboxController::class, 'index'])->name('fax.outbox');
        Route::post('/fax/outbox', [\App\Http\Controllers\PBX\FaxOutboxController::class, 'store'])
            ->middleware('throttle:6,1,pbx-fax-outbox:')->name('fax.outbox.store');
        Route::post('/fax/outbox/{job}/retry', [\App\Http\Controllers\PBX\FaxOutboxController::class, 'retry'])
            ->whereUuid('job')->middleware('throttle:6,1,pbx-fax-outbox:')->name('fax.outbox.retry');
        Route::post('/fax', [\App\Http\Controllers\PBX\FaxController::class, 'store'])
            ->middleware('throttle:6,1,pbx-fax-inbox:')->name('fax.store');
        Route::get('/fax/{inbox}', [\App\Http\Controllers\PBX\FaxController::class, 'show'])
            ->whereUuid('inbox')->name('fax.show');
        Route::patch('/fax/{inbox}', [\App\Http\Controllers\PBX\FaxController::class, 'update'])
            ->whereUuid('inbox')->middleware('throttle:6,1,pbx-fax-inbox:')->name('fax.update');
        Route::patch('/fax/{inbox}/email', [\App\Http\Controllers\PBX\FaxController::class, 'email'])
            ->whereUuid('inbox')->middleware('throttle:6,1,pbx-fax-email:')->name('fax.email');
        Route::get('/fax/{inbox}/{receipt}/download', [\App\Http\Controllers\PBX\FaxController::class, 'download'])
            ->whereUuid(['inbox', 'receipt'])->middleware('throttle:24,1,pbx-fax-download:')->name('fax.download');
        Route::get('/fax/{inbox}/{receipt}/pdf', [\App\Http\Controllers\PBX\FaxController::class, 'downloadPdf'])
            ->whereUuid(['inbox', 'receipt'])->middleware('throttle:12,1,pbx-fax-pdf:')->name('fax.pdf');
        Route::get('/announcements', [\App\Http\Controllers\PBX\AnnouncementController::class, 'index'])->name('announcements.index');
        Route::post('/announcements', [\App\Http\Controllers\PBX\AnnouncementController::class, 'store'])
            ->middleware('throttle:6,1,pbx-announcement-upload:')->name('announcements.store');
        Route::get('/announcements/{announcement}/audio', [\App\Http\Controllers\PBX\AnnouncementController::class, 'audio'])
            ->whereUuid('announcement')->middleware('throttle:45,1,pbx-announcement-audio:')->name('announcements.audio');
        Route::get('/conference', [\App\Http\Controllers\PBX\ConferenceController::class, 'index'])->name('conference.index');
        Route::patch('/conference', [\App\Http\Controllers\PBX\ConferenceController::class, 'update'])
            ->middleware('throttle:6,1,pbx-conference:')->name('conference.update');
        Route::get('/flows', function (\Illuminate\Http\Request $request) {
            \App\Support\TenantContext::id($request, __('pbx_flow.tenant'));

            return inertia('PBX/Flows/Index', ['publicationCodeRequired' => (bool) $request->user()->mfa_enabled]);
        })->name('flows.index');
        Route::prefix('flow-data')->name('flow-data.')->middleware('throttle:60,1,pbx-flow-data:')->group(function () {
            $flows = \App\Http\Controllers\PBX\FlowController::class;
            Route::get('/', [$flows, 'index'])->name('index');
            Route::post('/', [$flows, 'store'])->name('store');
            Route::get('/resources', [$flows, 'resources'])->name('resources');
            Route::get('/{flow}', [$flows, 'show'])->whereUuid('flow')->name('show');
            Route::patch('/{flow}', [$flows, 'update'])->whereUuid('flow')->name('update');
            Route::post('/{flow}/preview', [$flows, 'preview'])->whereUuid('flow')->name('preview');
            Route::post('/{flow}/publication', [$flows, 'publish'])->whereUuid('flow')->middleware('throttle:6,1,pbx-flow-publication:')->name('publish');
            Route::get('/{flow}/revisions', [$flows, 'revisions'])->whereUuid('flow')->name('revisions');
            Route::post('/{flow}/revisions', [$flows, 'checkpoint'])->whereUuid('flow')->name('checkpoint');
            Route::get('/{flow}/revisions/{version}', [$flows, 'revision'])->whereUuid('flow')->where('version', '[1-9][0-9]{0,9}')->name('revision');
        });

        // Extensions
        Route::resource('extensions', ExtensionController::class);
        Route::post('extensions/{extension}/enabled', [ExtensionController::class, 'setEnabled'])->name('extensions.enabled');
        Route::post('extensions/{extension}/dnd',     [ExtensionController::class, 'setDnd'])->name('extensions.dnd');
        Route::post('extensions/{extension}/forward', [ExtensionController::class, 'setForward'])->name('extensions.forward');
        Route::get('extensions/{extension}/status',   [ExtensionController::class, 'status'])->name('extensions.status');

        // IVR
        Route::resource('ivr', IvrController::class);

        // Call Queues
        Route::get('queues/{queue}/snapshot', [CallQueueController::class, 'snapshot'])
            ->whereUuid('queue')->middleware('throttle:20,1')->name('queues.snapshot');
        Route::get('queues/{queue}/history', [CallQueueController::class, 'history'])
            ->whereUuid('queue')->middleware('throttle:12,1')->name('queues.history');
        Route::get('queues/{queue}/report', [CallQueueController::class, 'report'])->whereUuid('queue')->name('queues.report');
        Route::post('queues/{queue}/callbacks', [CallQueueController::class, 'schedule'])->whereUuid('queue')->name('queues.schedule');
        Route::patch('queues/{queue}/callbacks/{callback}/claim', [CallQueueController::class, 'claim'])
            ->whereUuid(['queue', 'callback'])->middleware('throttle:30,1')->name('queues.claim');
        Route::patch('queues/{queue}/callbacks/{callback}', [CallQueueController::class, 'complete'])
            ->whereUuid('queue')->whereUuid('callback')->name('queues.complete');
        Route::resource('queues', CallQueueController::class);
        Route::patch('queues/{queue}/agents/{agent}/availability', [CallQueueController::class, 'setAgentAvailability'])
            ->whereUuid('queue')->whereUuid('agent')->name('queues.agent-availability');

        // Ring Groups
        Route::resource('ring-groups', RingGroupController::class)->parameters(['ring-groups' => 'ringGroup']);

        // Voicemail
        Route::get('/voicemail',              [VoicemailController::class, 'index'])->name('voicemail.index');
        Route::get('/voicemail/{box}',        [VoicemailController::class, 'show'])->whereUuid('box')->name('voicemail.show');
        Route::post('/voicemail/{box}/{msg}/forward', [SharedVoicemailController::class, 'forward'])
            ->whereUuid(['box', 'msg'])->middleware('throttle:12,1,pbx-voicemail-forward:')->name('voicemail.forward');
        Route::patch('/voicemail/{box}/share', [SharedVoicemailController::class, 'share'])->whereUuid('box')
            ->middleware('throttle:12,1,pbx-voicemail-share:')->name('voicemail.share');
        Route::post('/voicemail/{box}/pin', [VoicemailController::class, 'rotatePin'])->whereUuid('box')
            ->middleware('throttle:3,5,pbx-voicemail-pin:')->name('voicemail.pin');
        Route::patch('/voicemail/{box}/policy', [VoicemailController::class, 'policy'])->whereUuid('box')
            ->middleware('throttle:6,1,pbx-voicemail-policy:')->name('voicemail.policy');
        Route::patch('/voicemail/{box}/email', [VoicemailController::class, 'email'])->whereUuid('box')
            ->middleware('throttle:6,1,pbx-voicemail-email:')->name('voicemail.email');
        Route::get('/voicemail/{box}/{msg}/audio', [VoicemailController::class, 'audio'])->whereUuid(['box', 'msg'])
            ->middleware('throttle:45,1,pbx-voicemail-audio:')->name('voicemail.audio');
        Route::patch('/voicemail/{box}/{msg}/folder', [VoicemailController::class, 'folder'])->whereUuid(['box', 'msg'])
            ->middleware('throttle:24,1,pbx-voicemail-folder:')->name('voicemail.folder');
        Route::patch('/voicemail/{box}/{msg}/read', [VoicemailController::class, 'read'])->whereUuid(['box', 'msg'])
            ->middleware('throttle:24,1,pbx-voicemail-read:')->name('voicemail.read');
        Route::delete('/voicemail/{box}/{msg}', [VoicemailController::class, 'destroy'])->whereUuid(['box', 'msg'])
            ->middleware('throttle:12,1,pbx-voicemail-delete:')->name('voicemail.destroy');

        // SIP Profiles
        Route::resource('sip-profiles', SipProfileController::class)->parameters(['sip-profiles' => 'sipProfile']);
        Route::post('sip-profiles/{sipProfile}/activate',   [SipProfileController::class, 'activate'])->name('sip_profiles.activate');
        Route::post('sip-profiles/{sipProfile}/deactivate', [SipProfileController::class, 'deactivate'])->name('sip_profiles.deactivate');
        Route::get('sip-profiles/{sipProfile}/status',      [SipProfileController::class, 'status'])->name('sip_profiles.status');

        // Number Translations
        Route::resource('number-translations', NumberTranslationController::class)->parameters(['number-translations' => 'numberTranslation']);

        // Device Provisioning
        Route::resource('device-provisions', DeviceProvisionController::class)->parameters(['device-provisions' => 'deviceProvision']);
        Route::post('device-provisions/{deviceProvision}/regenerate-token', [DeviceProvisionController::class, 'regenerateToken'])->name('device-provisions.regenerate');

        // Dialplan Rules
        Route::resource('dialplan-rules', DialplanRuleController::class)->parameters(['dialplan-rules' => 'dialplanRule']);

        // ── Blacklist ───────────────────────────────────────────────────────────
        Route::resource('blacklist', BlacklistController::class)->parameters(['blacklist' => 'entry']);

        // ── Business Hours & Day/Night ──────────────────────────────────────────
        Route::resource('business-hours', BusinessHoursController::class)->except('show')->parameters(['business-hours' => 'businessHour']);
        Route::post('business-hours/day-night', [BusinessHoursController::class, 'storeDayNight'])->name('business-hours.store-day-night');
        Route::patch('business-hours/day-night/{dayNightMode}', [BusinessHoursController::class, 'updateDayNight'])->name('business-hours.update-day-night');
        Route::post('business-hours/day-night/{dayNightMode}/toggle', [BusinessHoursController::class, 'toggleDayNight'])->name('business-hours.toggle-day-night');
        Route::delete('business-hours/day-night/{dayNightMode}', [BusinessHoursController::class, 'destroyDayNight'])->name('business-hours.destroy-day-night');

        // ── Music on Hold ───────────────────────────────────────────────────────
        Route::get('moh', [MohController::class, 'index'])->name('moh.index');
        Route::post('moh', [MohController::class, 'store'])->name('moh.store');
        Route::patch('moh/{moh}', [MohController::class, 'update'])->name('moh.update');
        Route::delete('moh/{moh}', [MohController::class, 'destroy'])->name('moh.destroy');

        // ── Feature Codes ───────────────────────────────────────────────────────
        Route::get('feature-codes', [FeatureCodeController::class, 'index'])->name('feature-codes.index');

        // -- Call Agents
        Route::resource('agents', CallAgentController::class);
        Route::post('agents/{agent}/set-status', [CallAgentController::class, 'setStatus'])->name('agents.set-status');
    });

    // ── Call Center ───────────────────────────────────────────────────────

    Route::prefix('call-center')->name('call_center.')->group(function () {
        Route::get('/live',       [CallRecordController::class, 'live'])->middleware(RequireLocalPbx::class)->name('live');
        Route::get('/live/snapshot', [CallRecordController::class, 'liveSnapshot'])
            ->middleware([RequireLocalPbx::class, 'throttle:60,1,web-live-snapshot:'])->name('live.snapshot');
        Route::delete('/live/{uuid}', [CallRecordController::class, 'hangup'])->middleware([RequireLocalPbx::class, 'nexvary.admin'])->name('hangup');
        Route::prefix('live')->middleware([RequireLocalPbx::class, 'nexvary.admin', 'throttle:45,1'])->group(function () {
            Route::post('/{uuid}/consultations', [ConsultationController::class, 'start'])->whereUuid('uuid')->name('consultation.start');
            Route::get('/consultations/{consultation}', [ConsultationController::class, 'status'])->whereUuid('consultation')->name('consultation.status');
            Route::post('/consultations/{consultation}/cancel', [ConsultationController::class, 'cancel'])->whereUuid('consultation')->name('consultation.cancel');
            Route::post('/consultations/{consultation}/complete', [ConsultationController::class, 'complete'])->whereUuid('consultation')->name('consultation.complete');
        });
        Route::get('/records/export', [CallRecordController::class, 'export'])->name('records.export');
        Route::get('/records',   [CallRecordController::class, 'index'])->name('records');
        Route::get('/recordings',[CallRecordController::class, 'recordings'])->name('recordings');
        Route::post('/recordings/archive', [CallRecordController::class, 'recordingArchive'])
            ->middleware(['nexvary.admin', 'throttle:4,1,recording-archive:'])->name('recordings.archive');
        Route::get('/recordings/{record}/media', [CallRecordController::class, 'recordingMedia'])
            ->middleware('nexvary.admin')->whereUuid('record')->name('recordings.media');
        Route::patch('/recordings/retention', [CallRecordController::class, 'updateRecordingRetention'])
            ->middleware('nexvary.admin')->name('recordings.retention');
        Route::patch('/recordings/quota', [CallRecordController::class, 'updateRecordingQuota'])
            ->middleware([RequireLocalPbx::class, 'nexvary.admin', 'throttle:15,1'])->name('recordings.quota');
        Route::post('/recordings/consent', [CallRecordController::class, 'updateRecordingConsent'])
            ->middleware([RequireLocalPbx::class, 'nexvary.admin', 'throttle:15,1'])->name('recordings.consent');
        Route::patch('/recordings/{record}/hold', [CallRecordController::class, 'recordingHold'])
            ->middleware(['nexvary.admin', 'throttle:20,1'])->whereUuid('record')->name('recordings.hold');
        Route::delete('/recordings/{record}', [CallRecordController::class, 'deleteRecording'])
            ->middleware(['nexvary.admin', 'throttle:30,1'])->whereUuid('record')->name('recordings.delete');
    });

    Route::redirect('/reports', '/call-center/records')->name('reports');
    Route::get('/email', [EmailController::class, 'index'])->middleware('nexvary.admin')->name('email');
    Route::put('/email', [EmailController::class, 'configure'])->middleware(['nexvary.admin', 'throttle:4,1,owner-email-config:'])->name('email.configure');
    Route::put('/email/notifications', [EmailController::class, 'notifications'])->middleware(['nexvary.admin', 'throttle:4,1,owner-pbx-notifications:'])->name('email.notifications');
    Route::post('/email/mailbox', [EmailController::class, 'mailbox'])->middleware(['nexvary.admin', 'throttle:5,1,owner-mailbox:'])->name('email.mailbox');
    Route::post('/email/test', [EmailController::class, 'test'])->middleware(['nexvary.admin', 'throttle:3,1,owner-email-test:'])->name('email.test');

    // ── SMS ───────────────────────────────────────────────────────────────

    Route::prefix('sms')->name('sms.')->group(function () {
        Route::get('/',                      [SmsController::class, 'index'])->name('index');
        Route::post('/preview', [SmsController::class, 'preview'])->middleware('throttle:30,1,sms-preview:')->name('preview');
        Route::post('/new',                  [SmsController::class, 'compose'])->name('compose');
        Route::get('/{conversation}',         [SmsController::class, 'show'])->whereUuid('conversation')->name('show');
        Route::post('/{conversation}',        [SmsController::class, 'send'])->whereUuid('conversation')->name('send');
    });

    // ── CRM ───────────────────────────────────────────────────────────────

    Route::prefix('crm')->name('crm.')->group(function () {
        Route::get('/contacts/export', [ContactController::class, 'export'])->name('contacts.export');
        Route::post('/contacts/import', [ContactController::class, 'import'])->name('contacts.import');
        Route::resource('contacts', ContactController::class);
        Route::resource('tickets', TicketController::class);
        Route::patch('tickets/{ticket}/assign', [TicketController::class, 'assign'])->name('tickets.assign');
        Route::patch('tickets/{ticket}/status', [TicketController::class, 'changeStatus'])->name('tickets.status');
        Route::post('tickets/{ticket}/replies', [TicketController::class, 'reply'])->name('tickets.replies.store');
    });

    // ── Billing ───────────────────────────────────────────────────────────

    Route::prefix('billing')->name('billing.')->middleware('nexvary.admin')->group(function () {
        Route::resource('accounts', BillingAccountController::class);
        Route::get('/accounts/{account}/statement', [BillingAccountController::class, 'statement'])
            ->whereUuid('account')->name('accounts.statement');
        Route::post('/accounts/{account}/usage/{entry}/refund', [BillingAccountController::class, 'refund'])
            ->whereUuid(['account', 'entry'])->middleware('throttle:20,1')->name('accounts.refund');
        Route::post('/accounts/{account}/adjustments/{entry}/reverse', [BillingAccountController::class, 'reverse'])
            ->whereUuid(['account', 'entry'])->middleware('throttle:20,1')->name('accounts.reverse');
        Route::post('/accounts/{account}/adjustments', [BillingAccountController::class, 'adjust'])
            ->whereUuid('account')->name('accounts.adjust');
        Route::patch('/accounts/{account}/extensions', [BillingAccountController::class, 'assignExtension'])
            ->whereUuid('account')->name('accounts.extensions');
        Route::get('/tariff-archives/{archive}', [RateTableController::class, 'archive'])
            ->whereUuid('archive')->middleware('throttle:20,1')->name('rates.archive');
        Route::post('/tariff-archives/{archive}/restore', [RateTableController::class, 'restore'])
            ->whereUuid('archive')->middleware('throttle:5,1')->name('rates.restore');
        Route::resource('rates', RateTableController::class);
        Route::post('/rates/{rate}/csv', [RateTableController::class, 'import'])
            ->whereUuid('rate')->middleware('throttle:10,1')->name('rates.import');
        Route::get('/rates/{rate}/csv', [RateTableController::class, 'export'])
            ->whereUuid('rate')->middleware('throttle:20,1')->name('rates.export');
        Route::patch('/accounts/{account}/invoice-tax', [InvoiceController::class, 'tax'])
            ->whereUuid('account')->middleware('throttle:20,1')->name('invoices.tax');
        Route::patch('/accounts/{account}/monthly-drafts', [InvoiceController::class, 'schedule'])
            ->whereUuid('account')->middleware('throttle:20,1')->name('invoices.schedule');
        Route::get('/invoices/{invoice}/csv', [InvoiceController::class, 'csv'])
            ->whereUuid('invoice')->middleware('throttle:15,1')->name('invoices.csv');
        Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices');
        Route::post('/invoices', [InvoiceController::class, 'draft'])->name('invoices.draft');
        Route::post('/invoices/{invoice}/credits/{refund}', [InvoiceController::class, 'credit'])
            ->whereUuid(['invoice', 'refund'])->middleware('throttle:20,1')->name('invoices.credit');
        Route::post('/invoices/{invoice}/receipts', [InvoiceController::class, 'receipt'])
            ->whereUuid('invoice')->middleware('throttle:20,1')->name('invoices.receipt');
        Route::post('/invoices/{invoice}/issue', [InvoiceController::class, 'issue'])
            ->whereUuid('invoice')->middleware('throttle:20,1')->name('invoices.issue');
        Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->whereUuid('invoice')->name('invoices.show');
        Route::get('/reports',  UsageReportController::class)->name('reports');
    });

    Route::middleware('nexvary.admin')->group(function () {
        Route::get('/voice-ai', [\App\Http\Controllers\Settings\VoiceAiController::class, 'index'])->name('voice-ai');
        Route::patch('/voice-ai', [\App\Http\Controllers\Settings\VoiceAiController::class, 'update'])
            ->middleware('throttle:6,1,voice-ai-policy:')->name('voice-ai.update');
    });

    // ── Server / Settings ─────────────────────────────────────────────────

    Route::prefix('settings')->name('settings.')->middleware('nexvary.admin')->group(function () {
        Route::get('/operations', [OperationsController::class, 'index'])->name('operations');
        Route::post('/operations/diagnostics', [OperationsController::class, 'diagnostics'])->middleware('throttle:12,1,owner-diagnostics:')->name('operations.diagnostics');
        Route::get('/operations/releases', [OperationsController::class, 'releases'])->middleware('throttle:8,1,owner-releases:')->name('operations.releases');
        Route::get('/operations/managed', [OperationsController::class, 'managedStatus'])->middleware('throttle:30,1,managed-operations:')->name('operations.managed.status');
        Route::post('/operations/managed', [OperationsController::class, 'runManaged'])->middleware('throttle:4,1,managed-operations-run:')->name('operations.managed.run');
        Route::get('/server', [ServerController::class, 'index'])->name('server');
        Route::post('/server/freeswitch/restart', [ServerController::class, 'restartFreeswitch'])->middleware(RequireLocalPbx::class)->name('server.fs_restart');
        Route::get('/organization', [OrganizationController::class, 'index'])->name('organization');
        Route::post('/organization', [ServerController::class, 'saveOrganization'])->name('organization.save');
        Route::post('/organization/tenants', [OrganizationController::class, 'store'])->name('organization.tenants.store');
        Route::patch('/organization/tenants/{tenant}', [OrganizationController::class, 'rename'])->whereUuid('tenant')->name('organization.tenants.rename');
        Route::post('/organization/tenants/{tenant}/lifecycle', [OrganizationController::class, 'lifecycle'])
            ->whereUuid('tenant')->middleware('throttle:20,1')->name('organization.tenants.lifecycle');
        Route::get('/security', [\App\Http\Controllers\Admin\GuideController::class, 'show'])
            ->defaults('module', 'security')->name('security');
        Route::get('/users', [UserController::class, 'index'])->name('users');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::patch('/users/{user}/membership', [UserController::class, 'updateMembership'])->whereUuid('user')->name('users.membership');
        Route::post('/users/groups', [UserController::class, 'storeGroup'])->name('users.groups.store');
        Route::patch('/users/groups/{group}', [UserController::class, 'updateGroup'])->whereUuid('group')->name('users.groups.update');
        Route::delete('/users/groups/{group}', [UserController::class, 'destroyGroup'])->whereUuid('group')->name('users.groups.destroy');
        Route::get('/integrations', [ServerController::class, 'integrations'])->name('integrations');
        Route::get('/backup',        fn() => inertia('Settings/Backup'))->name('backup');
        // Mobile device pairing — generates a one-time QR pairing token (web session auth)
        // GET renders the Inertia pairing page (generates token + server-side QR SVG)
        Route::get('/devices/pair', [\App\Http\Controllers\API\MobileController::class, 'renderPairingPage'])
             ->name('devices.pair.page');
        Route::put('/devices/phone-organization', [\App\Http\Controllers\API\PhoneController::class, 'selectOrganization'])
            ->middleware('throttle:5,1,phone-organization:')->name('devices.phone-organization');
        // POST kept for direct AJAX callers
        Route::post('/devices/pair', [\App\Http\Controllers\API\MobileController::class, 'generatePairingToken'])
             ->name('devices.pair');
        Route::post('/devices/pair/console', [\App\Http\Controllers\API\MobileController::class, 'generateConsolePairingToken'])
             ->middleware('throttle:6,1')->name('devices.pair.console');
        Route::post('/devices/pair/extensions', [\App\Http\Controllers\API\MobileController::class, 'generateExtensionPairingToken'])
             ->middleware([RequireLocalPbx::class, 'throttle:6,1'])->name('devices.pair.extensions');
        Route::post('/devices/pair/trunks', [\App\Http\Controllers\API\MobileController::class, 'generateTrunkPairingToken'])
             ->middleware([RequireLocalPbx::class, 'throttle:6,1'])->name('devices.pair.trunks');
        Route::post('/devices/pair/organizations', [\App\Http\Controllers\API\MobileController::class, 'generateOrganizationPairingToken'])
             ->middleware('throttle:6,1')->name('devices.pair.organizations');
        Route::post('/devices/pair/devices', [\App\Http\Controllers\API\MobileController::class, 'generateDeviceManagementPairingToken'])
             ->middleware('throttle:6,1,mobile-device-pairing:')->name('devices.pair.devices');
        Route::post('/devices/pair/ring-groups', [\App\Http\Controllers\API\MobileController::class, 'generateRingGroupPairingToken'])
             ->middleware([RequireLocalPbx::class, 'throttle:6,1'])->name('devices.pair.ring-groups');
        Route::post('/devices/pair/ivr', [\App\Http\Controllers\API\MobileController::class, 'generateIvrPairingToken'])
             ->middleware([RequireLocalPbx::class, 'throttle:6,1'])->name('devices.pair.ivr');
        Route::post('/devices/pair/sip-profiles', [\App\Http\Controllers\API\MobileController::class, 'generateSipProfilePairingToken'])
             ->middleware([RequireLocalPbx::class, 'throttle:6,1'])->name('devices.pair.sip-profiles');
        Route::post('/devices/pair/provisioning', [\App\Http\Controllers\API\MobileController::class, 'generateProvisioningPairingToken'])
             ->middleware([RequireLocalPbx::class, 'throttle:6,1'])->name('devices.pair.provisioning');
        Route::post('/devices/pair/calls', [\App\Http\Controllers\API\MobileController::class, 'generateCallManagementPairingToken'])
             ->middleware([RequireLocalPbx::class, 'throttle:6,1'])->name('devices.pair.calls');
        Route::post('/devices/pair/recordings', [\App\Http\Controllers\API\MobileController::class, 'generateRecordingPairingToken'])
             ->middleware([RequireLocalPbx::class, 'throttle:6,1'])->name('devices.pair.recordings');
        Route::post('/devices/pair/fax', [\App\Http\Controllers\API\MobileController::class, 'generateFaxPairingToken'])
             ->middleware([RequireLocalPbx::class, 'throttle:6,1'])->name('devices.pair.fax');
        Route::post('/devices/pair/queues', [\App\Http\Controllers\API\MobileController::class, 'generateQueuesPairingToken'])
             ->middleware([RequireLocalPbx::class, 'throttle:6,1'])->name('devices.pair.queues');
        Route::post('/devices/pair/voicemail', [\App\Http\Controllers\API\MobileController::class, 'generateVoicemailPairingToken'])
             ->middleware([RequireLocalPbx::class, 'throttle:6,1'])->name('devices.pair.voicemail');
        Route::post('/devices/pair/call-flows', [\App\Http\Controllers\API\MobileController::class, 'generateCallFlowPairingToken'])
             ->middleware([RequireLocalPbx::class, 'throttle:6,1'])->name('devices.pair.call-flows');
        Route::post('/devices/pair/sms', [\App\Http\Controllers\API\MobileController::class, 'generateSmsPairingToken'])
             ->middleware('throttle:6,1')->name('devices.pair.sms');
        Route::post('/devices/pair/billing', [\App\Http\Controllers\API\MobileController::class, 'generateBillingPairingToken'])
             ->middleware('throttle:6,1')->name('devices.pair.billing');
        Route::post('/devices/{tokenId}/renew', [\App\Http\Controllers\API\MobileController::class, 'renewDevice'])
            ->whereNumber('tokenId')->middleware('throttle:5,1,device-renew:')->name('devices.renew');
        Route::get('/devices/inventory', [\App\Http\Controllers\API\MobileController::class, 'listDevices'])
             ->name('devices.inventory');
        Route::delete('/devices/{tokenId}', [\App\Http\Controllers\API\MobileController::class, 'revokeDevice'])
             ->middleware('throttle:20,1')->whereNumber('tokenId')->name('devices.revoke');

    });

    Route::prefix('settings/super-administrators')->controller(\App\Http\Controllers\Settings\PlatformAdministratorController::class)->group(function () {
        Route::get('/', 'index')->name('settings.super-administrators');
        Route::middleware('throttle:12,1,platform-administrators:')->group(function () {
            Route::post('/', 'store')->name('settings.super-administrators.store');
            Route::patch('/{administrator}', 'update')->whereUuid('administrator')->name('settings.super-administrators.update');
            Route::post('/{administrator}/reset', 'reset')->whereUuid('administrator')->name('settings.super-administrators.reset');
            Route::post('/{administrator}/sessions/revoke', 'revoke')->whereUuid('administrator')->name('settings.super-administrators.revoke');
        });
    });

    // ── MFA Self-Service (any authenticated user, not admin-only) ─────────
    Route::prefix('settings/mfa')->name('settings.mfa.')->group(function () {
        Route::get('/enroll',               [MfaSetupController::class, 'showEnroll'])->name('enroll');
        Route::post('/enroll',              [MfaSetupController::class, 'enable'])->name('enable');
        Route::get('/recovery',             [MfaSetupController::class, 'showRecoveryCodes'])->name('recovery');
        Route::post('/recovery/regenerate', [MfaSetupController::class, 'regenerateCodes'])->name('regenerate');
        Route::post('/forget-devices', [MfaController::class, 'forgetDevices'])->middleware('throttle:6,1')->name('forget-devices');
        Route::post('/disable',             [MfaSetupController::class, 'disable'])->name('disable');
    });

    // ── Info Pages ────────────────────────────────────────────────────────

    Route::prefix('info')->name('info.')->group(function () {
        Route::get('/about',     fn() => inertia('Info/About'))->name('about');
        Route::get('/help',      fn() => inertia('Info/Help'))->name('help');
        Route::get('/developer', fn() => inertia('Info/Developer'))->name('developer');
        Route::get('/contact-developer', function () {
            $email = config('nexvary.developer_contact_email');

            return inertia('Info/ContactDeveloper', [
                'email' => is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : 'cx@nexvary.com',
            ]);
        })->name('contact-developer');
    });

});

// ── Device Provisioning (no auth, rate-limited) ─────────────────────────────
Route::get('/provision/{token}', [ProvisionController::class, 'serve'])
    ->middleware('throttle:20,1')
    ->name('provision.serve');

// ── Webhooks (no auth, signature-verified) ────────────────────────────────
Route::prefix('webhooks')->name('webhooks.')->group(function () {
    Route::post('/telnyx', [SmsController::class, 'webhook'])->name('telnyx');
    Route::post('/freeswitch/cdr', [\App\Http\Controllers\Webhooks\FreeSwitchCdrController::class, 'store'])
        ->name('freeswitch.cdr');
    Route::post('/freeswitch/recording-reservation', \App\Http\Controllers\Webhooks\RecordingReservationController::class)
        ->name('freeswitch.recording_reservation');
    Route::post('/freeswitch/outbound-admission', \App\Http\Controllers\Webhooks\OutboundAdmissionController::class)
        ->name('freeswitch.outbound_admission');
});
