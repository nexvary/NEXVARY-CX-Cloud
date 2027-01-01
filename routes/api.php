<?php

use App\Http\Controllers\API\MobileController;
use App\Http\Controllers\CRM\ContactController;
use App\Http\Controllers\PBX\ActiveCallController;
use App\Http\Controllers\PBX\BrowserRegistrationController;
use App\Http\Controllers\PBX\CallRecordController;
use App\Http\Controllers\PBX\ConsultationController;
use App\Http\Controllers\PBX\DeviceProvisionController;
use App\Http\Controllers\PBX\ExtensionController;
use App\Http\Controllers\PBX\IvrController;
use App\Http\Controllers\PBX\RingGroupController;
use App\Http\Controllers\PBX\SipProfileController;
use App\Http\Controllers\API\StatusController;
use App\Http\Controllers\Settings\OrganizationController;
use App\Http\Middleware\RequireLocalPbx;
use App\Services\Mobile\ManagementScope;
use Illuminate\Support\Facades\Route;

// ── Public health / status ────────────────────────────────────────────────
Route::get('/health', [StatusController::class, 'health'])->name('api.health');
Route::get('/rtc/grant', [BrowserRegistrationController::class, 'active'])
    ->middleware(['installed', RequireLocalPbx::class, 'throttle:9000,1'])->name('api.rtc.grant');
Route::get('/pbx/status', [StatusController::class, 'pbxStatus'])->middleware([RequireLocalPbx::class, 'auth:sanctum'])->name('api.pbx_status');

// ── Authenticated API (Sanctum) ───────────────────────────────────────────
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/user', fn(\Illuminate\Http\Request $r) => $r->user())->name('api.user');

    // Real-time dashboard metrics
    Route::get('/metrics/live', [StatusController::class, 'liveMetrics'])->middleware(RequireLocalPbx::class)->name('api.metrics.live');

    // Active calls JSON
    Route::get('/calls/active', [StatusController::class, 'activeCalls'])->middleware(RequireLocalPbx::class)->name('api.calls.active');

    // CX03 active-call control
    Route::prefix('v1/calls')->name('calls.')->middleware(RequireLocalPbx::class)->group(function () {
        Route::get('/', [ActiveCallController::class, 'index'])->name('index');
        Route::middleware('nexvary.admin')->group(function () {
            Route::post('/{uuid}/hold', [ActiveCallController::class, 'hold'])->whereUuid('uuid')->name('hold');
            Route::delete('/{uuid}/hold', [ActiveCallController::class, 'resume'])->whereUuid('uuid')->name('resume');
            Route::post('/{uuid}/transfer', [ActiveCallController::class, 'transfer'])->whereUuid('uuid')->name('transfer');
            Route::post('/{uuid}/park', [ActiveCallController::class, 'park'])->whereUuid('uuid')->name('park');
            Route::get('/parking', [ActiveCallController::class, 'listParked'])->name('parking');
            Route::post('/parking/{slot}/pickup', [ActiveCallController::class, 'pickup'])->where('slot', '[0-9]{1,16}')->name('pickup');
        });
        Route::middleware(['nexvary.admin', 'throttle:45,1'])->group(function () {
            Route::post('/{uuid}/consultations', [ConsultationController::class, 'start'])->whereUuid('uuid')->name('consultation.start');
            Route::get('/consultations/{consultation}', [ConsultationController::class, 'status'])->whereUuid('consultation')->name('consultation.status');
            Route::post('/consultations/{consultation}/cancel', [ConsultationController::class, 'cancel'])->whereUuid('consultation')->name('consultation.cancel');
            Route::post('/consultations/{consultation}/complete', [ConsultationController::class, 'complete'])->whereUuid('consultation')->name('consultation.complete');
        });
    });
});

// ── Mobile API v1 (NEXVARY CX Manager Android) ───────────────────────────
// All routes require a valid Sanctum bearer token with the 'mobile' ability.
// Privileged routes check explicit grants and the current account role.
Route::prefix('mobile/v1')->name('mobile.')->middleware(['auth:sanctum', 'mobile.token:mobile'])->group(function () {
    foreach ([ManagementScope::Billing, ManagementScope::Voicemail, ManagementScope::Fax] as $scope) {
        $notification = Route::post('/notifications/'.$scope->value, \App\Http\Controllers\API\DeviceNotificationController::class)
            ->defaults('topic', $scope->value)
            ->middleware(['mobile.token:'.$scope->ability(), 'nexvary.admin', 'throttle:45,1,mobile-notices:'])
            ->name('notifications.'.$scope->value);
        if ($scope !== ManagementScope::Billing) {
            $notification->middleware(RequireLocalPbx::class);
        }
    }
    // Server and service health
    Route::get('/status',       [MobileController::class, 'serverStatus'])->name('status');
    Route::get('/alerts',       [MobileController::class, 'alerts'])->middleware(RequireLocalPbx::class)->name('alerts');

    // Never expose the managed runner or accept a shell command here.
    Route::prefix('owner')->name('owner.')->middleware([
        'mobile.token:'.ManagementScope::Console->ability(), 'nexvary.admin', 'throttle:12,1,mobile-owner:',
    ])->controller(\App\Http\Controllers\Server\OperationsController::class)->group(function () {
        Route::get('/overview', 'mobileOverview')->name('overview');
        Route::post('/quick-check', 'mobileQuickCheck')->name('quick');
        Route::post('/end-session', 'mobileEndSession')->name('end-session');
        Route::post('/forget-browsers', 'mobileForgetBrowsers')->name('forget');
    });

    // PBX
    Route::get('/extensions',   [MobileController::class, 'extensions'])->middleware(RequireLocalPbx::class)->name('extensions');
    Route::post('/extensions/{extension}/enabled', [ExtensionController::class, 'setEnabled'])
         ->middleware([RequireLocalPbx::class, 'mobile.token:mobile.extensions.manage,mobile.admin', 'nexvary.admin', 'throttle:30,1'])->name('extensions.enabled');
    Route::post('/extensions/{extension}/forward', [ExtensionController::class, 'setForward'])
         ->middleware([RequireLocalPbx::class, 'mobile.token:mobile.extensions.manage,mobile.admin', 'nexvary.admin', 'throttle:30,1'])->name('extensions.forward');
    Route::prefix('trunks')->name('trunks.')->middleware([
        RequireLocalPbx::class, 'mobile.token:mobile.trunks.manage,mobile.admin', 'nexvary.admin', 'throttle:30,1',
    ])->group(function () {
        $controller = \App\Http\Controllers\PBX\TrunkController::class;
        Route::get('/', [$controller, 'mobileIndex'])->name('index');
        Route::post('/', [$controller, 'store'])->name('store');
        Route::patch('/{trunk}', [$controller, 'update'])->name('update');
        Route::delete('/{trunk}', [$controller, 'destroy'])->name('destroy');
        Route::get('/{trunk}/health', [$controller, 'health'])->name('health');
        Route::post('/{trunk}/activate', [$controller, 'activate'])->name('activate');
        Route::post('/{trunk}/deactivate', [$controller, 'deactivate'])->name('deactivate');
    });
    Route::prefix('organizations')->name('organizations.')
        ->middleware(['mobile.token:mobile.organizations.manage', 'throttle:20,1'])->group(function () {
            Route::get('/', [OrganizationController::class, 'mobileIndex'])->name('index');
            Route::post('/', [OrganizationController::class, 'store'])->name('store');
            Route::patch('/{tenant}', [OrganizationController::class, 'rename'])->whereUuid('tenant')->name('rename');
            Route::post('/{tenant}/lifecycle', [OrganizationController::class, 'lifecycle'])->whereUuid('tenant')->name('lifecycle');
        });
    Route::get('/calls/active', [MobileController::class, 'activeCalls'])->middleware(RequireLocalPbx::class)->name('calls.active');
    Route::get('/calls',        [MobileController::class, 'callHistory'])->name('calls');

    Route::prefix('ring-groups')->name('ring-groups.')->middleware([
        RequireLocalPbx::class, 'mobile.token:'.ManagementScope::RingGroups->ability(), 'nexvary.admin', 'throttle:30,1',
    ])->group(function () {
        Route::get('/', [RingGroupController::class, 'mobileIndex'])->name('index');
        Route::post('/', [RingGroupController::class, 'store'])->name('store');
        Route::patch('/{ringGroup}', [RingGroupController::class, 'update'])->whereUuid('ringGroup')->name('update');
        Route::delete('/{ringGroup}', [RingGroupController::class, 'destroy'])->whereUuid('ringGroup')->name('destroy');
    });

    Route::prefix('ivr')->name('ivr.')->middleware([
        RequireLocalPbx::class, 'mobile.token:'.ManagementScope::Ivr->ability(), 'nexvary.admin', 'throttle:30,1',
    ])->group(function () {
        Route::get('/', [IvrController::class, 'mobileIndex'])->name('index');
        Route::post('/', [IvrController::class, 'store'])->name('store');
        Route::patch('/{ivr}', [IvrController::class, 'update'])->whereUuid('ivr')->name('update');
        Route::delete('/{ivr}', [IvrController::class, 'destroy'])->whereUuid('ivr')->name('destroy');
    });

    Route::prefix('sip-profiles')->name('sip-profiles.')->middleware([
        RequireLocalPbx::class, 'mobile.token:'.ManagementScope::SipProfiles->ability(), 'nexvary.admin', 'throttle:30,1',
    ])->group(function () {
        Route::get('/', [SipProfileController::class, 'mobileIndex'])->name('index');
        Route::post('/', [SipProfileController::class, 'store'])->name('store');
        Route::patch('/{sipProfile}', [SipProfileController::class, 'update'])->whereUuid('sipProfile')->name('update');
        Route::delete('/{sipProfile}', [SipProfileController::class, 'destroy'])->whereUuid('sipProfile')->name('destroy');
        Route::get('/{sipProfile}/status', [SipProfileController::class, 'status'])->whereUuid('sipProfile')->name('status');
        Route::post('/{sipProfile}/activate', [SipProfileController::class, 'activate'])->whereUuid('sipProfile')->name('activate');
        Route::post('/{sipProfile}/deactivate', [SipProfileController::class, 'deactivate'])->whereUuid('sipProfile')->name('deactivate');
    });

    Route::prefix('device-provisions')->name('device-provisions.')->middleware([
        RequireLocalPbx::class, 'mobile.token:'.ManagementScope::Provisioning->ability(), 'nexvary.admin', 'throttle:30,1',
    ])->group(function () {
        Route::get('/', [DeviceProvisionController::class, 'mobileIndex'])->name('index');
        Route::post('/', [DeviceProvisionController::class, 'store'])->name('store');
        Route::patch('/{deviceProvision}', [DeviceProvisionController::class, 'update'])->whereUuid('deviceProvision')->name('update');
        Route::delete('/{deviceProvision}', [DeviceProvisionController::class, 'destroy'])->whereUuid('deviceProvision')->name('destroy');
        Route::post('/{deviceProvision}/regenerate-token', [DeviceProvisionController::class, 'regenerateToken'])->whereUuid('deviceProvision')->name('regenerate');
    });

    Route::prefix('operator')->name('operator.')->middleware([
        RequireLocalPbx::class, 'mobile.token:'.ManagementScope::Calls->ability(), 'nexvary.admin', 'throttle:45,1',
    ])->group(function () {
        Route::get('/calls', [ConsultationController::class, 'mobileCalls'])->name('calls');
        Route::post('/calls/{uuid}/consultations', [ConsultationController::class, 'start'])->whereUuid('uuid')->name('consultation.start');
        Route::get('/consultations/{consultation}', [ConsultationController::class, 'status'])->whereUuid('consultation')->name('consultation.status');
        Route::post('/consultations/{consultation}/cancel', [ConsultationController::class, 'cancel'])->whereUuid('consultation')->name('consultation.cancel');
        Route::post('/consultations/{consultation}/complete', [ConsultationController::class, 'complete'])->whereUuid('consultation')->name('consultation.complete');
    });

    Route::prefix('recordings')->name('recordings.')->middleware([
        RequireLocalPbx::class, 'mobile.token:'.ManagementScope::Recordings->ability(), 'nexvary.admin', 'throttle:45,1',
    ])->group(function () {
        Route::post('/search', [CallRecordController::class, 'mobileRecordings'])->name('search');
        Route::get('/', [CallRecordController::class, 'mobileRecordings'])->name('index');
        Route::get('/{record}/media', [CallRecordController::class, 'recordingMedia'])->whereUuid('record')->name('media');
    });

    Route::prefix('fax')->name('fax.')->middleware([
        RequireLocalPbx::class, 'mobile.token:'.ManagementScope::Fax->ability(), 'nexvary.admin', 'throttle:35,1,mobile-fax:',
    ])->group(function () {
        $fax = \App\Http\Controllers\PBX\FaxController::class;
        $outbox = \App\Http\Controllers\PBX\FaxOutboxController::class;
        Route::get('/', [$fax, 'mobile'])->name('index');
        Route::get('/inboxes/{inbox}', [$fax, 'mobileInbox'])->whereUuid('inbox')->name('inbox');
        Route::get('/inboxes/{inbox}/{receipt}/pdf', [$fax, 'downloadPdf'])
            ->whereUuid(['inbox', 'receipt'])->middleware('throttle:12,1,mobile-fax-pdf:')->name('pdf');
        Route::get('/jobs', [$outbox, 'mobile'])->name('jobs');
        Route::post('/jobs', [$outbox, 'mobileStore'])->middleware('throttle:6,1,mobile-fax-send:')->name('send');
        Route::post('/jobs/{job}/retry', [$outbox, 'mobileRetry'])
            ->whereUuid('job')->middleware('throttle:6,1,mobile-fax-send:')->name('retry');
    });

    Route::prefix('queues')->name('queues.')->middleware([
        RequireLocalPbx::class, 'mobile.token:'.ManagementScope::Queues->ability(), 'nexvary.admin', 'throttle:40,1,mobile-queues:',
    ])->group(function () {
        $queues = \App\Http\Controllers\PBX\CallQueueController::class;
        Route::get('/', [$queues, 'mobile'])->name('index');
        Route::get('/{queue}/snapshot', [$queues, 'snapshot'])->whereUuid('queue')->name('snapshot');
        Route::patch('/{queue}/agents/{agent}', [$queues, 'setAgentAvailability'])
            ->whereUuid(['queue', 'agent'])->middleware('throttle:12,1,mobile-agent:')->name('availability');
        Route::put('/{queue}/members/{agent}', [$queues, 'membership'])
            ->whereUuid(['queue', 'agent'])->middleware('throttle:12,1,mobile-member:')->name('membership');
    });

    Route::prefix('voicemail')->name('voicemail.')->middleware([
        RequireLocalPbx::class, 'mobile.token:'.ManagementScope::Voicemail->ability(), 'nexvary.admin', 'throttle:45,1,mobile-voicemail:',
    ])->group(function () {
        $mailboxes = \App\Http\Controllers\PBX\VoicemailController::class;
        Route::get('/', [$mailboxes, 'index'])->name('index');
        Route::get('/{box}', [$mailboxes, 'show'])->whereUuid('box')->name('show');
        Route::get('/{box}/{msg}/audio', [$mailboxes, 'audio'])->whereUuid(['box', 'msg'])->name('audio');
        Route::patch('/{box}/{msg}/folder', [$mailboxes, 'folder'])->whereUuid(['box', 'msg'])->name('folder');
        Route::patch('/{box}/{msg}/read', [$mailboxes, 'read'])->whereUuid(['box', 'msg'])->name('read');
        Route::delete('/{box}/{msg}', [$mailboxes, 'destroy'])->whereUuid(['box', 'msg'])
            ->middleware('throttle:12,1,mobile-voicemail-delete:')->name('destroy');
    });

    Route::prefix('call-flows')->name('call-flows.')->middleware([
        RequireLocalPbx::class, 'mobile.token:'.ManagementScope::CallFlows->ability(), 'nexvary.admin', 'throttle:60,1,mobile-call-flow:',
    ])->group(function () {
        $flows = \App\Http\Controllers\PBX\FlowController::class;
        Route::get('/', [$flows, 'index'])->name('index');
        Route::post('/', [$flows, 'store'])->name('store');
        Route::get('/resources', [$flows, 'resources'])->name('resources');
        Route::get('/{flow}', [$flows, 'show'])->whereUuid('flow')->name('show');
        Route::patch('/{flow}', [$flows, 'update'])->whereUuid('flow')->name('update');
        Route::post('/{flow}/preview', [$flows, 'preview'])->whereUuid('flow')->name('preview');
        Route::get('/{flow}/revisions', [$flows, 'revisions'])->whereUuid('flow')->name('revisions');
        Route::post('/{flow}/revisions', [$flows, 'checkpoint'])->whereUuid('flow')->name('checkpoint');
        Route::get('/{flow}/revisions/{version}', [$flows, 'revision'])->whereUuid('flow')->where('version', '[1-9][0-9]{0,9}')->name('revision');
        Route::post('/{flow}/publication', [$flows, 'publish'])->whereUuid('flow')
            ->middleware('throttle:6,1,mobile-call-flow-publication:')->name('publish');
    });

    Route::prefix('billing')->name('billing.')->middleware([
        'mobile.token:'.ManagementScope::Billing->ability(), 'nexvary.admin', 'throttle:30,1',
    ])->group(function () {
        $accounts = \App\Http\Controllers\Billing\BillingAccountController::class;
        $invoices = \App\Http\Controllers\Billing\InvoiceController::class;
        Route::get('/accounts', [$accounts, 'index'])->name('accounts.index');
        $delivery = \App\Http\Controllers\Billing\LowBalanceDeliveryController::class;
        Route::post('/accounts/{account}/low-balance/claim', [$delivery, 'claim'])->whereUuid('account')->name('low.claim');
        Route::post('/accounts/{account}/low-balance/{lease}/receive', [$delivery, 'receive'])
            ->whereUuid(['account', 'lease'])->name('low.receive');
        Route::post('/accounts/{account}/low-balance/{lease}/result', [$delivery, 'result'])
            ->whereUuid(['account', 'lease'])->name('low.result');
        Route::get('/accounts/{account}', [$accounts, 'show'])->whereUuid('account')->name('accounts.show');
        Route::patch('/accounts/{account}/limits', [$accounts, 'updateLimits'])->whereUuid('account')->name('accounts.limits');
        Route::post('/accounts/{account}/adjustments', [$accounts, 'adjust'])->whereUuid('account')->name('accounts.adjust');
        Route::patch('/accounts/{account}/extensions', [$accounts, 'assignExtension'])->whereUuid('account')->name('accounts.extensions');
        Route::get('/invoices', [$invoices, 'index'])->name('invoices.index');
        Route::post('/invoices', [$invoices, 'draft'])->name('invoices.draft');
        Route::get('/invoices/{invoice}', [$invoices, 'show'])->whereUuid('invoice')->name('invoices.show');
    });

    // SMS — tenant isolation enforced via BelongsToTenant global scope
    Route::middleware(['mobile.token:'.ManagementScope::Sms->ability(), 'nexvary.admin', 'throttle:30,1,mobile-sms:'])->group(function () {
        Route::post('/sms/preview', [\App\Http\Controllers\API\MobileSmsController::class, 'preview'])->name('sms.preview');
        Route::post('/sms/send', [\App\Http\Controllers\API\MobileSmsController::class, 'send'])->name('sms.send');
    });
    Route::get('/sms',                [MobileController::class, 'smsInbox'])->name('sms');
    Route::get('/sms/{conversation}', [MobileController::class, 'smsMessages'])->whereUuid('conversation')->name('sms.messages');
    Route::get('/crm/contacts', [ContactController::class, 'mobileIndex'])->name('contacts.index');
    Route::post('/crm/contacts', [ContactController::class, 'mobileStore'])->name('contacts.create');
    Route::get('/crm/contacts/{contact}', [ContactController::class, 'mobileShow'])->whereUuid('contact')->name('contacts.show');
    Route::patch('/crm/contacts/{contact}', [ContactController::class, 'mobileUpdate'])->whereUuid('contact')->name('contacts.update');

    // Dedicated device management grants and existing administrator tokens.
    Route::get('/devices',           [MobileController::class, 'listDevices'])
         ->middleware(['mobile.token:mobile.devices.manage,mobile.admin', 'nexvary.admin'])->name('devices');
    Route::delete('/devices/{tokenId}', [MobileController::class, 'revokeDevice'])
         ->middleware(['mobile.token:mobile.devices.manage,mobile.admin', 'nexvary.admin'])->whereNumber('tokenId')->name('devices.revoke');
});

// ── Device pairing exchange ───────────────────────────────────────────────
// Step 2 of pairing: Android app presents the short-lived pairing token
// (obtained by scanning QR generated by the web UI) and exchanges it for a
// durable device token. Requires 'mobile.pair' ability on the bearer token.
Route::prefix('mobile/v1')->name('mobile.')->middleware(['auth:sanctum', 'mobile.token:mobile.pair'])->group(function () {
    Route::post('/pair/exchange', [MobileController::class, 'exchangePairingToken'])->middleware('throttle:30,1')->name('pair.exchange');
});

// Server-to-server address proof. These routes never create an administrative session.
Route::prefix('v1/verify/email/{tenant}')->whereUuid('tenant')->middleware(['installed', 'throttle:90,1,verify-email:'])
    ->group(function () {
        Route::post('/challenges', [\App\Http\Controllers\API\VerifyEmailController::class, 'issue'])->name('verify.email.issue');
        Route::post('/confirm', [\App\Http\Controllers\API\VerifyEmailController::class, 'confirm'])->name('verify.email.confirm');
    });

// A phone session only identifies an extension. It is never a Sanctum or admin token.
Route::prefix('mobile/v1/phone')->middleware(['installed', RequireLocalPbx::class])
    ->controller(\App\Http\Controllers\API\PhoneController::class)->group(function () {
        Route::post('login', 'login')->middleware('throttle:10,1,phone-login:');
        Route::post('logout', 'logout')->middleware('throttle:30,1,phone-exit:');
        Route::get('calls', 'calls')->middleware('throttle:60,1,phone-calls:');
        Route::get('directory', 'phoneDirectory')->middleware('throttle:60,1,phone-list:');
        Route::post('preview', 'preview')->middleware(['throttle:60,1,phone-preview:', \App\Http\Middleware\PhonePreviewDiagnostics::class]);
        Route::get('chat/{peer}', 'history')->whereUuid('peer')->middleware('throttle:120,1,phone-read:');
        Route::post('chat/{peer}', 'send')->whereUuid('peer')->middleware('throttle:30,1,phone-send:');
        Route::get('photo/{message}', 'photo')->whereNumber('message')->middleware('throttle:100,1,phone-image:');
    });
