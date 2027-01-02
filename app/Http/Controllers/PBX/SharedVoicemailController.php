<?php

namespace App\Http\Controllers\PBX;

use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\VoicemailMailbox;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class SharedVoicemailController
{
    private const SHARES = 'voicemail_shares';

    public function share(Request $request, string $box): Response
    {
        $data = $request->validate(['email' => 'required|email|max:254', 'access' => 'required|in:listen,manage,revoke']);
        $id = TenantContext::id($request, __('voicemail.tenant'));
        DB::transaction(function () use ($request, $data, $id, $box) {
            $tenant = Tenant::where('status', 'active')->lockForUpdate()->findOrFail($id);
            $extension = Extension::forTenant($id)->whereNull('deleted_at')->where('voicemail_enabled', true)
                ->lockForUpdate()->findOrFail($box);
            $member = User::where('tenant_id', $id)->where('email', $data['email'])->first();
            if (!$member || (!$member->active && $data['access'] !== 'revoke')) {
                throw ValidationException::withMessages(['email' => __('validation.exists', ['attribute' => 'email'])]);
            }
            $settings = $tenant->settings ?? [];
            if ($data['access'] === 'revoke') {
                unset($settings[self::SHARES][$member->id][$box]);
            } else {
                $settings[self::SHARES][$member->id][$box] = [
                    'scope' => $extension->phoneScope(), 'access' => $data['access'],
                ];
            }
            $tenant->update(['settings' => $settings]);
            DB::table('audit_logs')->insert([
                'id' => (string) Str::uuid(), 'tenant_id' => $id, 'user_id' => $request->user()->id,
                'action' => 'voicemail.share.'.$data['access'],
                'new_values' => json_encode(['box' => $box, 'member' => $member->id], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return back();
    }

    /** A revocable inbox reference. The audio stays under the source mailbox retention policy. */
    public function forward(Request $request, string $box, string $msg, VoicemailMailbox $service): Response
    {
        $data = $request->validate(['email' => 'required|email|max:254', 'revision' => 'required|string|size:64']);
        $id = TenantContext::id($request, __('voicemail.tenant'));
        DB::transaction(function () use ($id, $request, $box, $msg, $data, $service) {
            $tenant = Tenant::where('status', 'active')->lockForUpdate()->findOrFail($id);
            $line = Extension::forTenant($id)->whereNull('deleted_at')->where('voicemail_enabled', true)
                ->where('enabled', true)->lockForUpdate()->findOrFail($box);
            $member = User::where('tenant_id', $id)->where('email', $data['email'])->where('active', true)
                ->lockForUpdate()->first();
            $settings = $tenant->settings ?? [];
            $grant = $member ? ($settings[self::SHARES][$member->id][$box] ?? []) : [];
            if (! in_array($grant['access'] ?? null, ['listen', 'manage'], true)
                || ! hash_equals($line->phoneScope(), $grant['scope'] ?? '')) {
                throw ValidationException::withMessages(['email' => __('validation.exists', ['attribute' => 'email'])]);
            }
            $message = collect($service->messages($tenant, $line))->firstWhere('id', $msg);
            abort_unless($message && $message['folder'] !== 'trash'
                && hash_equals($message['revision'], $data['revision']), 409);
            if (isset($grant['forwarded'][$msg])) {
                return;
            }
            abort_if(count($grant['forwarded'] ?? []) >= 100, 409);
            $settings[self::SHARES][$member->id][$box]['forwarded'][$msg] = now()->toIso8601String();
            $tenant->update(['settings' => $settings]);
            DB::table('audit_logs')->insert([
                'id' => (string) Str::uuid(), 'tenant_id' => $id, 'user_id' => $request->user()->id,
                'action' => 'voicemail.forward',
                'new_values' => json_encode(['box' => $box, 'member' => $member->id, 'message' => $msg], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return back();
    }

    private function access(Request $request, ?string $box = null): array
    {
        $actor = $request->user();
        abort_unless($actor->active && $actor->tenant_id, 403);
        $tenant = Tenant::where('status', 'active')->findOrFail($actor->tenant_id);
        $grants = $tenant->settings[self::SHARES][$actor->id] ?? [];
        $available = Extension::forTenant($tenant->id)->whereNull('deleted_at')->where('enabled', true)
            ->where('voicemail_enabled', true)->whereIn('id', array_keys($grants))
            ->when($box, fn ($query) => $query->whereKey($box))->orderBy('number')->get()
            ->filter(fn ($item) => in_array($grants[$item->id]['access'], ['listen', 'manage'], true)
                && hash_equals($item->phoneScope(), $grants[$item->id]['scope']))->values();
        abort_if($box !== null && $available->isEmpty(), 404);

        return [$tenant, $available, $box && $grants[$box]['access'] === 'manage'];
    }

    public function index(Request $request, VoicemailMailbox $service, ?string $box = null): Response
    {
        [$tenant, $boxes, $manage] = $this->access($request, $box);
        $messages = $box ? $service->messages($tenant, $boxes->sole()) : [];
        $forwarded = $tenant->settings[self::SHARES][$request->user()->id][$box]['forwarded'] ?? [];
        $visible = collect($messages)->reject(fn ($item) => $item['folder'] === 'trash')->pluck('id')->all();

        return Inertia::render('PBX/Voicemail/Shared', [
            'boxes' => $boxes->map(fn ($entry) => $entry->only(['id', 'number'])),
            'selected' => $box, 'manage' => $manage,
            'messages' => $messages,
            'forwarded' => array_values(array_intersect(array_keys($forwarded), $visible)),
        ])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function audio(Request $request, string $box, string $msg, VoicemailController $controller): Response
    {
        $this->access($request, $box);

        return $controller->audio($request, $box, $msg);
    }

    public function folder(Request $request, string $box, string $msg, VoicemailMailbox $service): Response
    {
        [$tenant, $boxes, $manage] = $this->access($request, $box);
        abort_unless($manage, 403);
        $data = $request->validate(['folder' => 'required|in:inbox,saved,archive,trash', 'revision' => 'required|string|size:64']);
        $service->move($tenant, $boxes->sole(), $msg, $data['folder'], $data['revision']);

        return redirect()->route('shared.voicemail', $box);
    }
}
