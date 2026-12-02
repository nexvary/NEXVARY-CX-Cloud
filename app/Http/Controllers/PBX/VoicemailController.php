<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\Extension;
use App\Models\Tenant;
use App\Services\PBX\VoicemailMailbox;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\Exception\FileNotFoundException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\HttpException;

class VoicemailController extends Controller
{
    public function __construct(private readonly VoicemailMailbox $mailboxes) {}

    public function index(Request $request): Response
    {
        $tenant = $this->tenant($request);
        $failed = false;
        $boxes = Extension::forTenant($tenant->id)->where('voicemail_enabled', true)->orderBy('number')->orderBy('id')
            ->paginate(15, ['id', 'tenant_id', 'number', 'description', 'enabled', 'voicemail_enabled'])
            ->through(function (Extension $box) use ($tenant, &$failed): array {
                $messages = null;
                if (!$failed) {
                    try {
                        $messages = $this->mailboxes->messages($tenant, $box);
                    } catch (HttpException $error) {
                        if ($error->getStatusCode() !== 503) {
                            throw $error;
                        }
                        $failed = true;
                    }
                }

                return $this->box($box) + ['message_count' => $messages === null ? null : count($messages),
                    'unread_count' => $messages === null ? null : count(array_filter($messages, fn (array $item) => !$item['read']))];
            });

        return Inertia::render('PBX/Voicemail/Index', ['mailboxes' => $boxes, 'unavailable' => $failed])
            ->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, string $box): Response
    {
        $tenant = $this->tenant($request);
        $extension = $this->extension($tenant, $box);

        return Inertia::render('PBX/Voicemail/Messages', [
            'mailbox' => $this->box($extension),
            'messages' => $this->mailboxes->messages($tenant, $extension),
        ])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function audio(Request $request, string $box, string $msg): BinaryFileResponse
    {
        $tenant = $this->tenant($request);
        try {
            $response = response()->file($this->mailboxes->audioPath($tenant, $this->extension($tenant, $box), $msg), [
                'Content-Type' => 'audio/wav',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (FileNotFoundException) {
            abort(404);
        }
        $response->setPrivate();
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $msg.'.wav');

        return $response;
    }

    public function read(Request $request, string $box, string $msg): RedirectResponse
    {
        $data = $request->validate(['read' => ['required', 'boolean']]);
        $tenant = $this->tenant($request);
        $this->mailboxes->setRead($tenant, $this->extension($tenant, $box), $msg, (bool) $data['read']);

        return redirect()->route('pbx.voicemail.show', $box);
    }

    public function destroy(Request $request, string $box, string $msg): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->mailboxes->delete($tenant, $this->extension($tenant, $box), $msg, $request->user());

        return redirect()->route('pbx.voicemail.show', $box)->with('success', __('voicemail.deleted'));
    }

    private function tenant(Request $request): Tenant
    {
        return Tenant::where('status', 'active')->findOrFail(TenantContext::id($request, __('voicemail.tenant')));
    }

    private function extension(Tenant $tenant, string $id): Extension
    {
        return Extension::forTenant($tenant->id)->where('voicemail_enabled', true)
            ->findOrFail($id, ['id', 'tenant_id', 'number', 'description', 'enabled', 'voicemail_enabled']);
    }

    private function box(Extension $extension): array
    {
        return ['id' => $extension->id, 'extension' => $extension->number, 'description' => $extension->description, 'enabled' => $extension->enabled];
    }
}
