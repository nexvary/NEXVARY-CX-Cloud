<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\PbxFaxInbox;
use App\Models\PbxFaxReceipt;
use App\Models\Tenant;
use App\Services\PBX\FaxUsage;
use App\Services\PBX\FaxEmailNotice;
use App\Services\PBX\FaxInbox;
use App\Services\PBX\FaxPdf;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class FaxController extends Controller
{
    public function __construct(private readonly FaxInbox $fax) {}

    public function mobile(Request $request): Response
    {
        $boxes = $this->boxes($request)->where('enabled', true)
            ->orderBy('name')->orderBy('id')->paginate(20, ['id', 'name']);

        return response()->json($boxes)->header('Cache-Control', 'private, no-store');
    }

    public function mobileInbox(Request $request, string $inbox): Response
    {
        $tenant = $this->tenant($request);
        $this->boxes($request)->where('enabled', true)->findOrFail($inbox);
        $receipts = PbxFaxReceipt::forTenant($tenant->id)->where('inbox_id', $inbox)
            ->orderByDesc('finished_at')->orderByDesc('id')->paginate(30, ['id', 'received', 'pages', 'finished_at']);

        return response()->json($receipts)->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request): Response
    {
        $inboxes = $this->boxes($request)->where('enabled', true)
            ->orderBy('name')->orderBy('id')->paginate(20, ['id', 'name']);

        return Inertia::render('PBX/Fax/Index', ['inboxes' => $inboxes, 'available' => $this->fax->available()])
            ->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            't38_enabled' => ['sometimes', 'boolean'],
        ]);
        $this->fax->create($this->tenant($request), $data['name'], (bool) ($data['t38_enabled'] ?? false));

        return to_route('pbx.fax.index');
    }

    public function show(Request $request, string $inbox, FaxPdf $pdf, FaxEmailNotice $email): Response
    {
        $tenant = $this->tenant($request);
        $selected = $this->boxes($request)->findOrFail($inbox, ['id', 'name', 't38_enabled', 'tenant_id', 'enabled']);
        $filters = $request->validate([
            'reference' => ['nullable', 'uuid'],
            'result' => ['nullable', 'in:received,failed'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);
        $receipts = PbxFaxReceipt::forTenant($tenant->id)->where('inbox_id', $selected->id)
            ->when($filters['reference'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->when($filters['result'] ?? null, fn ($q, $result) => $q->where('received', $result === 'received'))
            ->when($filters['from'] ?? null, fn ($q, $day) => $q->where('finished_at', '>=', \Illuminate\Support\Carbon::parse($day, 'UTC')))
            ->when($filters['to'] ?? null, fn ($q, $day) => $q->where('finished_at', '<', \Illuminate\Support\Carbon::parse($day, 'UTC')->addDay()))
            ->orderByDesc('finished_at')->orderByDesc('id')->paginate(30, ['id', 'received', 'pages', 'finished_at'])->appends($filters);

        $eligible = $email->eligible($tenant, $selected, $request->user());
        $enabled = $eligible && $email->enabled($selected, $request->user());

        return Inertia::render('PBX/Fax/Inbox', [
            'filters' => $filters,
            'inbox' => $selected->only(['id', 'name', 't38_enabled']), 'receipts' => $receipts, 'pdfAvailable' => $pdf->available(),
            'emailNotices' => $eligible && ($enabled || $email->available()) ? [
                'enabled' => $enabled, 'attached' => $enabled && $email->attaches($selected, $request->user()),
                'canAttach' => $email->securePdf(),
            ] : null,
        ])
            ->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, string $inbox): RedirectResponse
    {
        $data = $request->validate(['t38_enabled' => ['required', 'boolean']]);
        $this->boxes($request)->findOrFail($inbox)->update($data);

        return to_route('pbx.fax.show', $inbox);
    }

    public function email(Request $request, string $inbox, FaxEmailNotice $notices): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean'], 'pdf' => ['sometimes', 'boolean']]);
        $tenant = $this->tenant($request);
        $box = $this->boxes($request)->findOrFail($inbox);
        $notices->setEnabled($tenant, $box, $request->user(), (bool) $data['enabled'], $request->boolean('pdf'));

        return to_route('pbx.fax.show', $inbox);
    }

    public function download(Request $request, string $inbox, string $receipt): BinaryFileResponse
    {
        $entry = $this->receipt($request, $inbox, $receipt);
        return response()->download($this->fax->download($entry, $request->user()), 'fax-'.$entry->id.'.tiff', [
            'Content-Type' => 'image/tiff',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate();
    }

    public function downloadPdf(Request $request, string $inbox, string $receipt, FaxPdf $pdf): BinaryFileResponse
    {
        $entry = $this->receipt($request, $inbox, $receipt);
        if ($request->is('api/mobile/*')) {
            $this->boxes($request)->where('enabled', true)->findOrFail($inbox);
        }
        $path = $this->fax->download($entry, $request->user());
        $converted = $pdf->convert($path);

        return response()->download($converted, 'fax-'.$entry->id.'.pdf', [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend()->setPrivate();
    }

    private function receipt(Request $request, string $inbox, string $receipt): PbxFaxReceipt
    {
        $this->boxes($request)->findOrFail($inbox);

        return PbxFaxReceipt::forTenant($this->tenant($request)->id)->where('inbox_id', $inbox)->findOrFail($receipt);
    }

    private function boxes(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        $tenant = $this->tenant($request);
        $ids = FaxUsage::inboxes($tenant, $request->user()->id);

        return PbxFaxInbox::forTenant($tenant->id)->when($ids !== null, fn ($q) => $q->whereIn('id', $ids));
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = Tenant::where('status', 'active')->findOrFail(TenantContext::id($request, __('fax.tenant')));
        $ability = match ($request->route()->getActionMethod()) {
            'index', 'show', 'mobile', 'mobileInbox' => 'read',
            'store' => 'create',
            'update' => 'manage',
            'email' => 'receive',
            'download', 'downloadPdf' => 'download',
            default => abort(403),
        };
        abort_unless(FaxUsage::allows($tenant, $request->user()->id, $ability), 403);

        return $tenant;
    }
}
