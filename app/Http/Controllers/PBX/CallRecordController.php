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
use App\Services\PBX\RecordingQuota;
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
        private readonly RecordingQuota $quota,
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
            'records' => $this->filteredRecords($request)->paginate(50)->through(function (CallRecord $call) {
                $record = $call->toArray();
                $code = (int) $call->sip_failure;
                if ($call->direction === 'outbound' && $call->ended_at && ! $call->answered_at && $code >= 400 && $code <= 699) {
                    $record['sipFailure'] = $code;
                }

                return $record;
            }),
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

        $filters = $request->validate([
            'number' => ['nullable', 'string', 'regex:/\A\+?[0-9]{1,32}\z/D'],
            'uuid' => ['nullable', 'uuid'],
            'direction' => ['nullable', 'in:inbound,outbound,internal'],
            'min_seconds' => ['nullable', 'integer', 'between:0,2147483647'],
            'max_seconds' => ['nullable', 'integer', 'between:0,2147483647', ...($request->filled('min_seconds') ? ['gte:min_seconds'] : [])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);
        $query = $this->recordings->availableFor($tenant);
        if (isset($filters['direction'])) {
            $query->where('direction', $filters['direction']);
        }
        foreach (['min_seconds' => '>=', 'max_seconds' => '<='] as $key => $op) {
            if (isset($filters[$key])) {
                $query->where('duration_seconds', $op, $filters[$key]);
            }
        }
        if (isset($filters['number'])) {
            $number = $filters['number'];
            $query->where(fn ($q) => $q->where('caller_id_number', $number)->orWhere('destination_number', $number));
        }
        if ($uuid = $filters['uuid'] ?? null) {
            $query->where('uuid', $uuid);
        }
        if ($from = $filters['from'] ?? null) {
            $query->where('started_at', '>=', \Illuminate\Support\Carbon::parse($from)->startOfDay());
        }
        if ($to = $filters['to'] ?? null) {
            $query->where('started_at', '<', \Illuminate\Support\Carbon::parse($to)->startOfDay()->addDay());
        }

        return Inertia::render('CallCenter/Recordings', [
            'filters' => $filters,
            'archiveEnabled' => $canManage && class_exists(\ZipArchive::class),
            'records' => $query->latest('started_at')->orderBy('id')->paginate(50)->appends($filters),
            'can_access_media' => $canManage,
            'recording_retention_days' => $canManage ? $this->recordings->retentionDays($tenant) : null,
            'holds' => $canManage ? \Illuminate\Support\Facades\DB::table('recording_holds')
                ->where('tenant_id', $tenant->id)->orderBy('record_id')->paginate(25, ['record_id', 'held_at'], 'holds_page')->withQueryString() : null,
            'pending_deletions' => $canManage ? RecordingDeletion::where('tenant_id', $tenant->id)->whereNull('completed_at')->count() : 0,
            'recording_quota' => $canSetConsent ? $this->quota->summary($tenant) : null,
            'recording_consent' => $canSetConsent ? [
                'extension_id' => $consent['extension_id'] ?? null,
                'manual' => $consent['manual'] ?? false,
                'active' => $consent['active'] ?? false,
                'extensions' => Extension::forTenant($tenant->id)->where('enabled', true)->orderBy('number')->get(['id', 'number'])
                    ->filter(fn (Extension $extension) => ctype_digit($extension->number))->values(),
            ] : null,
        ]);
    }

    public function recordingArchive(Request $request): BinaryFileResponse
    {
        $tenant = $this->recordingTenant($request);
        $ids = $request->validate([
            'ids' => ['required', 'array', 'list', 'min:1', 'max:10'],
            'ids.*' => ['required', 'uuid', 'distinct:ignore_case'],
        ])['ids'];
        $records = $this->recordings->availableFor($tenant)->whereIn('id', $ids)->orderBy('id')->get();
        abort_unless($records->count() === count($ids), 404);
        abort_unless(class_exists(\ZipArchive::class), 503);
        abort_unless(is_writable('/dev/shm'), 503);
        $path = tempnam('/dev/shm', 'cx-audio-');
        abort_if($path === false || dirname($path) !== '/dev/shm', 503);
        register_shutdown_function(static function () use ($path) {
            if (is_file($path)) {
                @unlink($path);
            }
        });
        try {
            $zip = new \ZipArchive();
            abort_unless($zip->open($path, \ZipArchive::OVERWRITE) === true, 503);
            $remaining = 25 * 1024 * 1024;
            foreach ($records as $record) {
                $source = $this->recordings->pathForPlayback($record);
                $size = filesize($source);
                abort_unless(is_int($size) && $size > 0 && $size <= $remaining, 413);
                $audio = file_get_contents($source, false, null, 0, $size + 1);
                abort_unless(is_string($audio) && strlen($audio) === $size
                    && realpath($source) === $source && (@lstat($source)['nlink'] ?? 0) === 1
                    && ($record->recording_path !== $source || $this->recordings->pathForPlayback($record) === $source), 409);
                abort_unless($zip->addFromString($record->id.'.wav', $audio), 503);
                if ($source !== $record->recording_path) {
                    unlink($source);
                }
                unset($audio);
                $remaining -= $size;
            }
            abort_unless($zip->close() && chmod($path, 0600), 503);
            clearstatcache(true, $path);
            \Illuminate\Support\Facades\DB::transaction(function () use ($records, $request, $tenant, $ids) {
                abort_unless($this->recordings->availableFor($tenant->fresh())->whereIn('id', $ids)->count() === count($ids), 409);
                foreach ($records as $record) {
                    $this->recordings->audit($record, $request->user()->id, 'download');
                }
            });

            return response()->download($path, 'recordings.zip', [
                'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            ])->deleteFileAfterSend()->setPrivate();
        } catch (\Throwable $error) {
            unset($zip);
            @unlink($path);
            throw $error;
        }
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
        $query = $this->recordings->availableFor($this->recordingTenant($request));
        if ($request->isMethod('post')) {
            $input = $request->validate([
                'term' => ['required', 'string', 'regex:/\A(?:\+?[0-9]{1,32}|[0-9]{4}-[0-9]{2}-[0-9]{2})\z/D'],
                'page' => ['required', 'integer', 'min:1', 'max:10000'],
            ]);
            $term = $input['term'];
            if (str_contains($term, '-')) {
                $request->validate(['term' => 'date_format:Y-m-d']);
                $date = \Illuminate\Support\Carbon::parse($term, 'UTC')->startOfDay();
                $query->where('started_at', '>=', $date)->where('started_at', '<', $date->copy()->addDay());
            } else {
                $query->where(fn ($q) => $q->where('caller_id_number', 'like', "%{$term}%")
                    ->orWhere('destination_number', 'like', "%{$term}%"));
            }
        }
        $recordings = $query->latest('started_at')->orderBy('id')->simplePaginate(25, [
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

    public function updateRecordingQuota(Request $request): RedirectResponse
    {
        $limit = $request->validate(['limit_mib' => ['present', 'nullable', 'integer', 'between:1,1048576']])['limit_mib'];
        $this->quota->save($this->recordingTenant($request), $limit === null ? null : (int) $limit);

        return back();
    }

    public function updateRecordingConsent(Request $request): RedirectResponse
    {
        $data = $request->validate(['extension_id' => ['present', 'nullable', 'uuid'], 'notice' => ['nullable', 'file', 'max:512'], 'manual' => ['sometimes', 'boolean']]);
        $this->consent->configure($this->recordingTenant($request), $data['extension_id'], $request->file('notice')?->get(), $request->boolean('manual'));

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
