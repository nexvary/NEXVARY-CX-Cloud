<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\Extension;
use App\Models\Tenant;
use App\Services\PBX\VoicemailEmail;
use App\Services\PBX\VoicemailMailbox;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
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
        $boxes = Extension::forTenant($tenant->id)->whereNull('deleted_at')->where('voicemail_enabled', true)->orderBy('number')->orderBy('id')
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
                    'read_count' => $messages === null ? null : count(array_filter($messages, fn (array $item) => $item['folder'] === 'inbox' && $item['read'])),
                    'saved_count' => $messages === null ? null : count(array_filter($messages, fn (array $item) => $item['folder'] === 'saved')),
                    'unread_count' => $messages === null ? null : count(array_filter($messages, fn (array $item) => !$item['read']))];
            });

        return $this->mailboxResponse($request, 'PBX/Voicemail/Index', ['mailboxes' => $boxes, 'unavailable' => $failed]);
    }

    public function show(Request $request, string $box): Response
    {
        $tenant = $this->tenant($request);
        $extension = $this->extension($tenant, $box);

        $data = ['mailbox' => $this->box($extension), 'messages' => $this->mailboxes->messages($tenant, $extension)];
        if (!$request->routeIs('mobile.voicemail.*')) {
            $data['policy'] = $extension->only(['vm_fallback', 'vm_retention_days', 'vm_max_messages', 'vm_prompt_id', 'vm_schedule']);
            $data['hours'] = \App\Models\BusinessHours::forTenant($tenant->id)->where('enabled', true)->get(['id', 'name', 'timezone']);
            $data['prompts'] = \App\Models\PbxAnnouncement::forTenant($tenant->id)->where('enabled', true)->get(['id', 'name']);
            $email = app(VoicemailEmail::class);
            $owner = $request->user();
            $data['canRotatePin'] = $this->canRotatePin($request, $extension);
            $enabled = $email->enabled($tenant, $extension, $owner);
            $data['emailNotifications'] = $enabled || ($email->available() && $email->eligible($tenant, $extension, $owner))
                ? ['enabled' => $enabled, 'attached' => $enabled && $email->attaches($tenant, $extension, $owner)] : null;
        }

        return $this->mailboxResponse($request, 'PBX/Voicemail/Messages', $data);
    }

    private function canRotatePin(Request $request, Extension $box): bool
    {
        $user = $request->user();

        return $user->tenant_id === $box->tenant_id && $box->user_id === $user->id
            && $user->mfa_enabled && $box->enabled && !\App\Services\PBX\PbxMode::fusionPbx()
            && config('nexvary.freeswitch.manage_tenant_xml');
    }

    public function rotatePin(Request $request, string $box, \App\Services\PBX\ExtensionService $extensions): JsonResponse
    {
        abort_unless($request->isJson() && $request->expectsJson(), 415);
        $extension = $this->extension($this->tenant($request), $box);
        abort_unless($this->canRotatePin($request, $extension), 403);
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'code' => ['required', 'string', 'regex:/^[0-9]{6}$/D'],
        ]);
        abort_unless(\App\Services\AccountFactor::verify($request->user(), $data['code']), 403);
        $pin = $extensions->rotateMailboxPin($extension, $request->user()->id);

        return response()->json(['pin' => $pin])->header('Cache-Control', 'private, no-store');
    }

    public function policy(Request $request, string $box, \App\Services\PBX\FusionPbxConfigService $config): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $data = $request->validate([
            'vm_fallback' => ['required', 'boolean'],
            'vm_schedule' => ['sometimes', 'nullable', 'array:hours,closed,holiday'],
            'vm_schedule.hours' => ['required_with:vm_schedule', 'uuid'],
            'vm_schedule.closed' => ['required_with:vm_schedule', 'uuid'],
            'vm_schedule.holiday' => ['required_with:vm_schedule', 'uuid'],
            'vm_prompt_id' => ['present', 'required_with:vm_schedule', 'nullable', 'uuid', \Illuminate\Validation\Rule::exists('pbx_announcements', 'id')->where('tenant_id', $tenant->id)->where('enabled', true)],
            'vm_retention_days' => ['present', 'nullable', 'integer', 'between:1,3650'],
            'vm_max_messages' => ['present', 'nullable', 'integer', 'between:1,10000'],
        ]);
        \Illuminate\Support\Facades\DB::transaction(function () use ($tenant, $box, $data, $config) {
            $extension = Extension::forTenant($tenant->id)->where('voicemail_enabled', true)->lockForUpdate()->findOrFail($box);
            $extension->forceFill($data);
            if ($extension->vm_schedule && ! $extension->vm_fallback) {
                abort(422);
            }
            if ($extension->vm_fallback || $extension->isDirty('vm_fallback')) {
                $config->reconcileMailbox($extension, $tenant->sipDomain(),
                    $extension->vm_fallback ? $this->mailboxes->fallback($tenant, $extension) : null,
                    fn () => \App\Services\PBX\FreeSwitchService::make()->reloadDialplan());
            }
            $extension->save();
        });

        return back();
    }

    public function email(Request $request, string $box, VoicemailEmail $email): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean'], 'attach' => ['sometimes', 'boolean']]);
        $tenant = $this->tenant($request);
        $email->setEnabled($tenant, $this->extension($tenant, $box), $request->user(), (bool) $data['enabled'], (bool) ($data['attach'] ?? false));

        return redirect()->route('pbx.voicemail.show', $box);
    }

    public function audio(Request $request, string $box, string $msg): BinaryFileResponse
    {
        $tenant = $this->tenant($request);
        try {
            $response = new BinaryFileResponse($this->mailboxes->delivery($tenant, $this->extension($tenant, $box), $msg), 200, [
                'Content-Type' => 'audio/wav',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (FileNotFoundException) {
            abort(404);
        }
        $response->setPrivate();
        $response->setContentDisposition($request->boolean('download') ? ResponseHeaderBag::DISPOSITION_ATTACHMENT : ResponseHeaderBag::DISPOSITION_INLINE, $msg.'.wav');

        return $response;
    }

    public function folder(Request $request, string $box, string $msg): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['folder' => ['required', 'in:inbox,saved,archive,trash'],
            'revision' => ['required', 'string', 'size:64']]);
        $tenant = $this->tenant($request);
        $this->mailboxes->move($tenant, $this->extension($tenant, $box), $msg, $data['folder'], $data['revision']);

        return $request->routeIs('mobile.voicemail.*')
            ? response()->json(['saved' => true])->header('Cache-Control', 'private, no-store')
            : redirect()->route('pbx.voicemail.show', $box);
    }

    public function read(Request $request, string $box, string $msg): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['read' => ['required', 'boolean'], 'revision' => ['sometimes', 'string', 'size:64']]);
        $tenant = $this->tenant($request);
        $this->mailboxes->setRead($tenant, $this->extension($tenant, $box), $msg, (bool) $data['read'], $data['revision'] ?? null);

        return $request->routeIs('mobile.voicemail.*')
            ? response()->json(['saved' => true])->header('Cache-Control', 'private, no-store')
            : redirect()->route('pbx.voicemail.show', $box);
    }

    public function destroy(Request $request, string $box, string $msg): RedirectResponse|JsonResponse
    {
        $tenant = $this->tenant($request);
        $data = $request->validate(['revision' => ['sometimes', 'string', 'size:64']]);
        $this->mailboxes->delete($tenant, $this->extension($tenant, $box), $msg, $request->user(), $data['revision'] ?? null);

        return $request->routeIs('mobile.voicemail.*') || $request->expectsJson()
            ? response()->json(['saved' => true])->header('Cache-Control', 'private, no-store')
            : redirect()->route('pbx.voicemail.show', $box)->with('success', __('voicemail.deleted'));
    }

    private function mailboxResponse(Request $request, string $component, array $data): Response
    {
        $response = $request->routeIs('mobile.voicemail.*')
            ? response()->json($data)
            : Inertia::render($component, $data)->toResponse($request);

        return $response->header('Cache-Control', 'private, no-store');
    }

    private function tenant(Request $request): Tenant
    {
        return Tenant::where('status', 'active')->findOrFail(TenantContext::id(
            $request, __('voicemail.tenant'), allowPlatform: !$request->routeIs('mobile.voicemail.*'),
        ));
    }

    private function extension(Tenant $tenant, string $id): Extension
    {
        return Extension::forTenant($tenant->id)->whereNull('deleted_at')->where('voicemail_enabled', true)
            ->findOrFail($id, ['id', 'tenant_id', 'number', 'description', 'enabled', 'voicemail_enabled', 'user_id', 'deleted_at', 'vm_fallback', 'vm_retention_days', 'vm_max_messages', 'vm_prompt_id', 'vm_schedule']);
    }

    private function box(Extension $extension): array
    {
        return ['id' => $extension->id, 'extension' => $extension->number, 'description' => $extension->description, 'enabled' => $extension->enabled];
    }
}
