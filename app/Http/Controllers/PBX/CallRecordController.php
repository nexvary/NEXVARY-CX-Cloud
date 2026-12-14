<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\CallRecord;
use App\Models\Extension;
use App\Models\RecordingDeletion;
use App\Models\Tenant;
use App\Services\PBX\ActiveCallService;
use App\Services\PBX\PbxMode;
use App\Services\PBX\RecordingConsentService;
use App\Services\PBX\RecordingService;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\File\Exception\FileNotFoundException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CallRecordController extends Controller
{
    public function __construct(
        private readonly ActiveCallService $calls,
        private readonly RecordingService $recordings,
        private readonly RecordingConsentService $consent,
    ) {}

    public function live(Request $request): Response
    {
        $user = $request->user();
        $canManage = $user->tenant_id !== null && $user->hasAnyRole(['admin', 'superadmin']);

        return Inertia::render('CallCenter/Live', [
            'active_calls' => $this->calls->readCallsForTenant($user->tenant_id),
            'can_hangup' => $canManage,
            'consultation_extensions' => fn () => $canManage
                ? Extension::forTenant($user->tenant_id)->where('enabled', true)->orderBy('number')->get(['id', 'number', 'description'])
                : [],
        ]);
    }

    public function liveSnapshot(Request $request): JsonResponse
    {
        $calls = $this->calls->readCallsForTenant($request->user()->tenant_id);

        return response()->json(['active_calls' => $calls], $calls === null ? 503 : 200)
            ->header('Cache-Control', 'private, no-store');
    }

    public function hangup(Request $request, string $uuid): JsonResponse
    {
        abort_unless($this->calls->hangup($uuid, $request->user()->tenant_id), 404);

        return response()->json(['ok' => true]);
    }

    public function index(Request $request): Response
    {
        return Inertia::render('CallCenter/Records', [
            'records' => $this->filteredRecords($request)->paginate(50),
            'filters' => $request->only(['search', 'date_from', 'date_to']),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filteredRecords($request);

        return response()->streamDownload(function () use ($query) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Started (ISO 8601)', 'Caller', 'Destination', 'Direction', 'Duration (seconds)', 'Hangup cause'], escape: '');
            foreach ($query->lazy(500) as $call) {
                $row = [
                    $call->started_at?->toIso8601String(), $call->caller_id_number,
                    $call->destination_number, $call->direction, $call->duration_seconds, $call->hangup_cause,
                ];
                fputcsv($file, array_map(fn ($value) => is_string($value) && preg_match('/^[\x00-\x20]*[=+@-]|^[\t\r\n]/', $value)
                    ? "'".$value : $value, $row), escape: '');
            }
            fclose($file);
        }, 'call-detail-records.csv', ['Content-Type' => 'text/csv', 'Cache-Control' => 'private, no-store']);
    }

    private function filteredRecords(Request $request): Builder
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $query = CallRecord::forTenant(TenantContext::id($request, __('operations.select_organization')))
            ->latest('started_at')->orderBy('id');

        if ($request->filled('search')) {
            $q = $request->input('search');
            $query->where(function ($q2) use ($q) {
                $q2->where('caller_id_number', 'like', "%{$q}%")
                   ->orWhere('destination_number', 'like', "%{$q}%");
            });
        }

        if ($request->filled('date_from')) {
            $query->whereDate('started_at', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('started_at', '<=', $request->input('date_to'));
        }

        return $query;
    }

    public function recordings(Request $request): Response
    {
        $tenant = $this->recordingTenant($request);
        $canManage = $request->user()->hasAnyRole(['admin', 'superadmin']);
        $canSetConsent = $canManage && !PbxMode::fusionPbx() && config('nexvary.freeswitch.manage_tenant_xml');
        $consent = $tenant->settings[RecordingConsentService::SETTING] ?? [];

        return Inertia::render('CallCenter/Recordings', [
            'records' => $this->recordings->availableFor($tenant)->latest('started_at')->paginate(50),
            'can_access_media' => $canManage,
            'recording_retention_days' => $canManage ? $this->recordings->retentionDays($tenant) : null,
            'holds' => $canManage ? \Illuminate\Support\Facades\DB::table('recording_holds')
                ->where('tenant_id', $tenant->id)->orderBy('record_id')->paginate(25, ['record_id', 'held_at'], 'holds_page')->withQueryString() : null,
            'pending_deletions' => $canManage ? RecordingDeletion::where('tenant_id', $tenant->id)->whereNull('completed_at')->count() : 0,
            'recording_consent' => $canSetConsent ? [
                'extension_id' => $consent['extension_id'] ?? null,
                'active' => $consent['active'] ?? false,
                'extensions' => Extension::forTenant($tenant->id)->where('enabled', true)->orderBy('number')->get(['id', 'number'])
                    ->filter(fn (Extension $extension) => ctype_digit($extension->number))->values(),
            ] : null,
        ]);
    }

    public function recordingMedia(Request $request, string $record): BinaryFileResponse
    {
        $call = $this->recordings->availableFor($this->recordingTenant($request))->findOrFail($record);
        try {
            $response = response()->file($this->recordings->pathForPlayback($call), [
                'Content-Type' => 'audio/wav',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (FileNotFoundException) {
            abort(404);
        }
        $this->recordings->audit($call, $request->user()->id, $request->boolean('download') ? 'download' : 'stream');
        $response->setPrivate();
        $response->setContentDisposition(
            $request->boolean('download') ? ResponseHeaderBag::DISPOSITION_ATTACHMENT : ResponseHeaderBag::DISPOSITION_INLINE,
            "{$call->uuid}.wav"
        );

        return $response;
    }

    public function mobileRecordings(Request $request): JsonResponse
    {
        $recordings = $this->recordings->availableFor($this->recordingTenant($request))
            ->latest('started_at')->orderBy('id')->simplePaginate(25, [
                'id', 'caller_id_number', 'destination_number', 'duration_seconds', 'started_at',
            ]);

        return response()->json(['data' => $recordings->items(), 'has_more' => $recordings->hasMorePages()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function updateRecordingRetention(Request $request): RedirectResponse
    {
        $days = $request->validate(['days' => ['present', 'nullable', 'integer', 'between:1,3650']])['days'];
        $this->recordings->saveRetention($this->recordingTenant($request), $days === null ? null : (int) $days);

        return back();
    }

    public function updateRecordingConsent(Request $request): RedirectResponse
    {
        $data = $request->validate(['extension_id' => ['present', 'nullable', 'uuid'], 'notice' => ['nullable', 'file', 'max:512']]);
        $this->consent->configure($this->recordingTenant($request), $data['extension_id'], $request->file('notice')?->get());

        return back();
    }

    public function recordingHold(Request $request, string $record): RedirectResponse
    {
        $request->validate(['enabled' => ['required', 'boolean']]);
        $this->recordings->hold($this->recordingTenant($request), $record, $request->user()->id, $request->boolean('enabled'));

        return back();
    }

    public function deleteRecording(Request $request, string $record): RedirectResponse|JsonResponse
    {
        $deletion = $this->recordings->requestDeletion($this->recordingTenant($request)->id, $record, $request->user()->id);
        if ($request->expectsJson()) {
            $complete = $deletion->completed_at !== null;

            return response()->json(['status' => $complete ? 'deleted' : 'pending'], $complete ? 200 : 202);
        }

        return back();
    }

    private function recordingTenant(Request $request): Tenant
    {
        return Tenant::query()->findOrFail($request->user()->tenant_id);
    }
}
