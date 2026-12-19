<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\PbxAnnouncement;
use App\Models\Tenant;
use App\Services\PBX\AnnouncementMedia;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class AnnouncementController extends Controller
{
    public function __construct(private readonly AnnouncementMedia $media) {}

    public function index(Request $request): Response
    {
        $tenant = $this->tenant($request);
        $announcements = PbxAnnouncement::forTenant($tenant->id)->where('enabled', true)
            ->orderBy('name')->orderBy('id')->paginate(20, ['id', 'name', 'duration_ms']);

        return Inertia::render('PBX/Announcements/Index', [
            'announcements' => $announcements, 'available' => $this->media->available(),
        ])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'audio' => ['required', 'file', 'max:3751'],
        ]);
        $this->media->store($this->tenant($request), $data['name'], $data['audio']);

        return to_route('pbx.announcements.index');
    }

    public function audio(Request $request, string $announcement): BinaryFileResponse
    {
        $entry = PbxAnnouncement::forTenant($this->tenant($request)->id)->where('enabled', true)->findOrFail($announcement);
        $response = response()->file($this->media->playback($entry), [
            'Content-Type' => 'audio/wav',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $entry->id.'.wav');

        return $response;
    }

    private function tenant(Request $request): Tenant
    {
        return Tenant::where('status', 'active')->findOrFail(TenantContext::id($request, __('announcements.tenant')));
    }
}
