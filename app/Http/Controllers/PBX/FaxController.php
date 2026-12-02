<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\PbxFaxInbox;
use App\Models\PbxFaxReceipt;
use App\Models\Tenant;
use App\Services\PBX\FaxInbox;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class FaxController extends Controller
{
    public function __construct(private readonly FaxInbox $fax) {}

    public function index(Request $request): Response
    {
        $inboxes = PbxFaxInbox::forTenant($this->tenant($request)->id)->where('enabled', true)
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

    public function show(Request $request, string $inbox): Response
    {
        $tenant = $this->tenant($request);
        $selected = PbxFaxInbox::forTenant($tenant->id)->findOrFail($inbox, ['id', 'name', 't38_enabled']);
        $receipts = PbxFaxReceipt::forTenant($tenant->id)->where('inbox_id', $selected->id)
            ->orderByDesc('finished_at')->orderByDesc('id')->paginate(30, ['id', 'received', 'pages', 'finished_at']);

        return Inertia::render('PBX/Fax/Inbox', ['inbox' => $selected, 'receipts' => $receipts])
            ->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, string $inbox): RedirectResponse
    {
        $data = $request->validate(['t38_enabled' => ['required', 'boolean']]);
        PbxFaxInbox::forTenant($this->tenant($request)->id)->findOrFail($inbox)->update($data);

        return to_route('pbx.fax.show', $inbox);
    }

    public function download(Request $request, string $inbox, string $receipt): BinaryFileResponse
    {
        $entry = PbxFaxReceipt::forTenant($this->tenant($request)->id)->where('inbox_id', $inbox)->findOrFail($receipt);
        return response()->download($this->fax->download($entry, $request->user()), 'fax-'.$entry->id.'.tiff', [
            'Content-Type' => 'image/tiff',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate();
    }

    private function tenant(Request $request): Tenant
    {
        return Tenant::where('status', 'active')->findOrFail(TenantContext::id($request, __('fax.tenant')));
    }
}
