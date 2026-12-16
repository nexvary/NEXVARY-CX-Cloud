<?php

namespace App\Http\Controllers\PBX;

use App\Models\Extension;
use App\Models\OutboundRoute;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Services\AccountFactor;
use App\Services\Identity\Registry;
use App\Services\Identity\Review;
use App\Services\Identity\Selector;
use App\Services\PBX\OutboundAdmission;
use App\Services\PBX\OutboundRouteProvisioningService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

final class IdentityController
{
    private function organization(Request $request): Tenant
    {
        return Tenant::where('status', 'active')->findOrFail(TenantContext::id($request, 'Select an organization.'));
    }

    public function mobile(Request $request)
    {
        $org = $this->organization($request);
        $state = Registry::read($org->id);
        $items = [];
        foreach ($state['pool'] as $item) {
            $items[] = ['id'=>$item['id'],'label'=>$item['label'],'number'=>$item['number'],
                'state'=>Selector::state($item,time())];
        }

        return response()->json(['organization'=>$org->id,'revision'=>$state['revision'],'items'=>$items])
            ->header('Cache-Control','no-store');
    }

    public function suspend(Request $request, OutboundRouteProvisioningService $routes)
    {
        abort_unless($request->input('action') === 'suspended', 403);

        return $this->change($request,$routes);
    }

    public function index(Request $request)
    {
        $org = $this->organization($request);
        $id = $org->id;
        $filter = $request->validate(['page'=>'sometimes|integer|min:1|max:10000',
            'day'=>'nullable|date_format:Y-m-d','call_id'=>'nullable|uuid','gateway'=>'nullable|uuid',
            'identity'=>'nullable|uuid','line'=>'nullable|uuid','privacy'=>'nullable|boolean',
            'provider'=>'nullable|string|max:64','result'=>'nullable|in:pending,answered,failed',
            'sip'=>'nullable|integer|min:100|max:699']);
        unset($filter['page']);
        $state = Registry::read($id);
        unset($state['operationDigest'],$state['revoked']);
        $state['pool'] = array_values(array_map(static function ($item) {
            $item['state'] = Selector::state($item, time());
            $item['gateways'] = array_keys($item['bindings']);

            return array_intersect_key($item, array_flip(['id','label','number','kind','expires','state','private','lines','routes','gateways','groups','imported']));
        }, $state['pool']));
        $state['linePrivacy'] = array_map(fn ($row) => $row['mode'], $state['linePrivacy'] ?? []);
        $state['rules'] = array_values($state['rules']);
        $data = $state + ['organization'=>$id, 'name'=>$org->name, 'owner'=>$request->user()->isSystemOwner(),
            'lines'=>Extension::forTenant($id)->whereNull('deleted_at')->where('enabled', true)->get(['id','number']),
            'gateways'=>Trunk::forTenant($id)->whereNull('deleted_at')->get(['id','name','provider','preset_key','enabled']),
            'groups'=>\App\Models\TenantUserGroup::where('tenant_id',$id)->get(['id','name']),
            'paths'=>OutboundRoute::forTenant($id)->get(['id','name','trunk_id','enabled']),
            'audit'=>Registry::revisions($id)->orderByDesc('revision')->simplePaginate(25,['revision','action','created_at','actor']),
            'profiles'=>\App\Services\Identity\Carrier::PROFILES,
            'denials'=>DB::table('audit_logs')->where('tenant_id',$id)->where('action','caller.identity.denied')
                ->orderByDesc('created_at')->limit(25)->get(['model_id','created_at']),
            'decisions'=>\App\Services\Identity\Inspector::decisions($id,$filter)];
        if ($request->expectsJson()) {
            return response()->json($data)->header('Cache-Control', 'private, no-store');
        }

        return Inertia::render('PBX/IdentityCenter', $data);
    }

    public function history(Request $request)
    {
        $tenant = $this->organization($request)->id;
        abort_unless($request->isJson() && $request->input('organization') === $tenant,409);
        $data = $request->validate(['day'=>'nullable|required_without:call_id|date_format:Y-m-d',
            'call_id'=>'nullable|required_without:day|uuid','refresh'=>'sometimes|boolean',
            'page'=>'sometimes|integer|min:1|max:10000']);
        if ($request->boolean('refresh')) {
            abort_unless(isset($data['call_id']) && (int)($data['page'] ?? 1) === 1,422);
        }
        return response()->json(\App\Services\Identity\Inspector::history($tenant,$data))
            ->header('Cache-Control','private, no-store');
    }

    public function change(Request $request, OutboundRouteProvisioningService $routes)
    {
        $org = $this->organization($request);
        $actor = $request->user();
        abort_unless($request->isJson() && $request->input('organization') === $org->id, 409);
        $data = $request->validate([
            'operation'=>'required|uuid', 'revision'=>'required|integer|min:0', 'confirmed'=>'accepted',
            'action'=>'required|in:add,verify,active,disabled,suspended,revoke,rejected,policy,rule,toggle,restore',
            'id'=>'required_unless:action,add,policy,restore|uuid', 'number'=>['required_if:action,add','regex:/^\+[1-9][0-9]{6,14}$/D'],
            'label'=>['required_if:action,add','string','max:60','regex:/^[\pL\pM\pN ._-]+$/uD'],
            'inventory'=>['nullable','string','regex:/^[0-9]{1,24}$/D'],
            'kind'=>'required_if:action,add|in:company,default,extension,alternate',
            'until'=>'required_if:action,add,verify|date_format:Y-m-d|after:today|before:+2 years',
            'gateways'=>'required_if:action,add|array|list|min:1|max:20', 'gateways.*'=>'uuid|distinct:strict',
            'lines'=>'required_if:action,add|array|list|min:1|max:250', 'lines.*'=>'uuid|distinct:strict',
            'routes'=>'required_if:action,add|array|list|min:1|max:100', 'routes.*'=>'uuid|distinct:strict',
            'groups'=>'sometimes|array|list|max:100','groups.*'=>'uuid|distinct:strict',
            'line_privacy'=>'sometimes|array|max:250', 'line_privacy.*'=>'in:required,disabled',
            'private'=>'required_if:action,add|boolean', 'reference'=>['required_if:action,verify','string','min:6','max:80','regex:/^[a-zA-Z0-9_.-]+$/D'],
            'conditions'=>'required_if:action,rule|array:'.implode(',',Selector::SCOPES),
            'conditions.*'=>['required','string','max:64','regex:/^[a-zA-Z0-9_.-]+$/D'],
            'priority'=>'required_if:action,rule|integer|between:1,9999', 'version'=>'required_if:action,restore|integer|min:1',
            'privacy'=>'required_if:action,policy|in:disabled,required,optional', 'required'=>'required_if:action,policy|boolean',
            'code'=>'required|digits:6', 'current_password'=>'required|string|current_password',
        ]);
        foreach (array_keys($data['line_privacy'] ?? []) as $id) {
            abort_unless(is_string($id) && \Illuminate\Support\Str::isUuid($id),422);
        }
        abort_unless($actor->mfa_enabled && AccountFactor::verify($actor, $data['code']), 403);
        $factor = hash_hmac('sha256', $actor->id.':'.$data['code'], app('encrypter')->getKey());
        $key = 'cid:mfa:'.$factor;
        unset($data['code'], $data['current_password']);
        $data['auditChannel'] = $request->is('api/mobile/*') ? 'mobile' : 'web';
        $proof = hash('sha256',serialize([$request->route()->getName(),$data]));
        abort_unless(Cache::add($key, $proof, 150) || Cache::get($key) === $proof, 409);
        if ($data['action'] === 'add' && isset($data['inventory'])) {
            abort_unless($actor->isSystemOwner(),403);
            abort_unless(\App\Services\Telnyx\TelnyxService::configured(),409);
            $number = \App\Services\Telnyx\TelnyxService::make()->inventoryNumber($data['inventory']);
            abort_unless($number !== null && $number === $data['number'],422);
            $data['number'] = $number;
        }
        $revision = DB::transaction(function () use ($org, $actor, $data, $routes) {
            $tenant = Tenant::whereKey($org->id)->lockForUpdate()->firstOrFail();
            if ($data['action']==='policy' && ($data['required'] || $data['privacy']==='required' || !empty($data['line_privacy']))) {
                abort_unless(isset($tenant->settings[OutboundAdmission::POLICY]),409);
            }
            $revision = Registry::change($org->id, $actor->id, $actor->isSystemOwner(), $data);
            if ($data['action'] === 'active') {
                abort_unless(isset($tenant->settings[OutboundAdmission::POLICY]), 409);
                $routes->lock($tenant->sipDomain());
                $routes->reconcile($tenant->id, $tenant->sipDomain(), [], true);
            }

            return $revision;
        });

        return response()->json(compact('revision'))->header('Cache-Control','no-store');
    }

    public function simulate(Request $request)
    {
        $org = $this->organization($request);
        $data = $request->validate(['line'=>'required|uuid','route'=>'required|uuid','identity'=>'required|string|max:36',
            'destination'=>['required','regex:/^\+[1-9][0-9]{6,14}$/D'], 'private'=>'required|boolean']);
        $line = Extension::forTenant($org->id)->whereNull('deleted_at')->findOrFail($data['line']);
        $route = OutboundRoute::forTenant($org->id)->findOrFail($data['route']);
        $trunk = Trunk::forTenant($org->id)->whereNull('deleted_at')->findOrFail($route->trunk_id);
        $result = Review::resolve($org,$line,$trunk,$route,$data['destination'],$data['identity'],(bool) $data['private']);

        return response()->json(array_intersect_key($result,array_flip(['id','rule','revision'])))->header('Cache-Control','no-store');
    }
}
