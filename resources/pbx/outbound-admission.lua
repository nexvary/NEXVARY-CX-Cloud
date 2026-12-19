-- Loaded from the private tenant configuration directory, before each protected bridge.
local tenant = "__TENANT__"
local token = "__CREDENTIAL__"
local url = "__ENDPOINT__"

local function reject(policy_denial)
    session:execute("respond", policy_denial and "403 Outbound policy denied" or "503 Outbound policy unavailable")
    session:hangup(policy_denial and "CALL_REJECTED" or "NORMAL_TEMPORARY_FAILURE")
end

local function encode(value)
    return (value:gsub("[^%w%.%-_]", function(character)
        return string.format("%%%02X", string.byte(character))
    end))
end

local destination = session:getVariable("nexvary_outbound_destination") or ""
local target = session:getVariable("nexvary_outbound_target") or ""
local realm = session:getVariable("sip_auth_realm") or ""
local extension = session:getVariable("sip_auth_username") or ""
local gateway = target:match("^sofia/gateway/nexvary%-([a-f0-9%-]+)/")
if not gateway or not destination:match("^%+?%d+$") or #destination > 30 or #realm > 253 or #extension > 20 then
    reject(false)
    return
end

if session:getVariable("nexvary_admitted_destination") ~= destination then
    session:setVariable("nexvary_managed_outbound", "true")
    session:setVariable("nexvary_admission_attempted", "true")
    session:setVariable("nexvary_tenant_id", tenant)
    local payload = "tenant=" .. tenant .. "&token=" .. token .. "&call=" .. session:get_uuid()
        .. "&realm=" .. encode(realm) .. "&extension=" .. encode(extension) .. "&destination=" .. encode(destination)
    -- mod_curl decodes the command argument before sending its form body.
    local body = freeswitch.API():execute("curl", url .. " secure connect-timeout 2 timeout 3 post " .. encode(payload)) or ""
    local seconds = tonumber(body:match("^NX%-ADMIT:(%d+)$"))
    if not seconds or seconds < 1 or seconds > 86400 then
        reject(body:match("^NX%-DENY:[a-z]+$") ~= nil)
        return
    end
    session:execute("sched_hangup", "+" .. seconds .. " ALLOTTED_TIMEOUT")
    session:setVariable("nexvary_admitted_destination", destination)
end

session:setVariable("nexvary_gateway_id", gateway)

-- Keep the bridge inside the guarded script so a missing or failed script cannot dial.
if session:ready() then
    session:execute("bridge", target)
end
