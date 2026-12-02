<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\CallRecord;
use App\Models\Extension;
use App\Services\PBX\ActiveCallService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CallRecordController extends Controller
{
    public function __construct(private readonly ActiveCallService $calls) {}

    public function live(Request $request): Response
    {
        $user = $request->user();
        $canManage = $user->tenant_id !== null && $user->hasAnyRole(['admin', 'superadmin']);

        return Inertia::render('CallCenter/Live', [
            'active_calls' => $this->calls->getCallsForTenant($user->tenant_id),
            'can_hangup' => $canManage,
            'consultation_extensions' => fn () => $canManage
                ? Extension::forTenant($user->tenant_id)->where('enabled', true)->orderBy('number')->get(['id', 'number', 'description'])
                : [],
        ]);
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
        $query = CallRecord::latest('started_at')->orderBy('id');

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
        $records = CallRecord::whereNotNull('recording_path')
            ->latest('started_at')
            ->paginate(50);

        return Inertia::render('CallCenter/Recordings', [
            'records' => $records,
            'can_access_media' => $request->user()->tenant_id !== null && $request->user()->hasAnyRole(['admin', 'superadmin']),
        ]);
    }

    public function recordingMedia(Request $request, string $record): BinaryFileResponse
    {
        $tenantId = $request->user()->tenant_id;
        abort_unless($tenantId !== null && Str::isUuid($tenantId), 404);
        $call = CallRecord::forTenant($tenantId)->findOrFail($record);
        abort_unless(Str::isUuid($call->uuid), 404);

        $root = rtrim(config('nexvary.freeswitch.recordings_dir'), '/');
        $file = "{$root}/{$tenantId}/{$call->uuid}.wav";
        abort_unless($root !== '' && $call->recording_path === $file
            && realpath($file) === $file && is_file($file) && is_readable($file), 404);

        $header = file_get_contents($file, length: 12);
        abort_unless(is_string($header) && str_starts_with($header, 'RIFF') && substr($header, 8) === 'WAVE', 404);

        $response = response()->file($file, [
            'Content-Type' => 'audio/wav',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->setContentDisposition(
            $request->boolean('download') ? ResponseHeaderBag::DISPOSITION_ATTACHMENT : ResponseHeaderBag::DISPOSITION_INLINE,
            "{$call->uuid}.wav"
        );

        return $response;
    }
}
