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

local route = session:getVariable("nexvary_route_id") or ""
local function header(name)
    return (session:getVariable(name) or ""):lower()
end
local privacy = header("sip_h_X-Nexvary-Privacy") == "id"
    or header("sip_h_Privacy"):match("%f[%a]id%f[%A]") ~= nil
    or header("sip_privacy"):match("%f[%a]id%f[%A]") ~= nil
local selection = header("sip_h_X-Nexvary-Selection")
if selection ~= "" then
    if #selection ~= 32 or not selection:match("^%x+$") or session:getVariable("nexvary_identity_attempt") then
        reject(true)
        return
    end
    session:setVariable("nexvary_identity_attempt", "true")
    session:setVariable("sip_copy_custom_headers", "false")
end
local reviewed = header("sip_h_X-Nexvary-Route")
if privacy then
    session:setVariable("continue_on_fail", "false")
    session:setVariable("hangup_after_bridge", "true")
    if session:getVariable("nexvary_private_attempt") or (reviewed ~= "" and reviewed ~= route) then
        reject(true)
        return
    end
    session:setVariable("nexvary_private_attempt", "true")
end

-- Re-authorize each gateway. Reusing a UUID preserves the existing billing hold.
local cid
do
    session:setVariable("nexvary_managed_outbound", "true")
    session:setVariable("nexvary_admission_attempted", "true")
    session:setVariable("nexvary_tenant_id", tenant)
    local payload = "tenant=" .. tenant .. "&token=" .. token .. "&call=" .. session:get_uuid()
        .. "&realm=" .. encode(realm) .. "&extension=" .. encode(extension) .. "&destination=" .. encode(destination)
        .. "&gateway=" .. encode(gateway) .. "&route=" .. encode(route) .. "&privacy=" .. (privacy and "1" or "0")
    if selection ~= "" then payload = payload .. "&selection=" .. selection end
    -- mod_curl decodes the command argument before sending its form body.
    local body = freeswitch.API():execute("curl", url .. " secure connect-timeout 2 timeout 3 post " .. encode(payload)) or ""
    local seconds = tonumber(body:match("^NX%-ADMIT:(%d+)$"))
    local duration, number = body:match("^NX%-ADMIT:(%d+):(%+[1-9]%d+)$")
    if duration and #number >= 8 and #number <= 16 then
        seconds, cid = tonumber(duration), number
    end
    if ((privacy or selection ~= "") and not cid) or not seconds or seconds < 1 or seconds > 86400 then
        reject(body:match("^NX%-DENY:[a-z]+$") ~= nil)
        return
    end
    if session:getVariable("nexvary_admitted_destination") ~= destination then
        session:execute("sched_hangup", "+" .. seconds .. " ALLOTTED_TIMEOUT")
    end
    session:setVariable("nexvary_admitted_destination", destination)
end

session:setVariable("nexvary_gateway_id", gateway)

-- Keep the bridge inside the guarded script so a missing or failed script cannot dial.
if session:ready() then
    if cid then
        -- Never copy caller-provided identity headers or the private review marker.
        session:setVariable("sip_copy_custom_headers", "false")
        session:setVariable("effective_caller_id_number", cid)
        session:setVariable("effective_caller_id_name", cid)
        local flags = "sip_copy_custom_headers=false,sip_cid_type=none,origination_caller_id_number=" .. cid
            .. ",origination_caller_id_name=" .. cid .. ",sip_h_P-Asserted-Identity=<sip:" .. cid .. "@" .. realm .. ">"
        if not realm:match("^[%w.-]+$") then reject(true) return end
        if privacy then flags = flags .. ",sip_h_Privacy=id" end
        target = "{" .. flags .. "}" .. target
    end
    session:execute("bridge", target)
    if privacy or selection ~= "" then
        local cause = session:getVariable("last_bridge_hangup_cause") or "CALL_REJECTED"
        local code = header("last_bridge_proto_specific_hangup_cause"):match("^sip:(%d%d%d)$")
        local trace = header("sip_h_X-Nexvary-Review")
        if #trace == 32 and trace:match("^%x+$") and cause:match("^[A-Z_]+$") then
            freeswitch.consoleLog("NOTICE", "private_review=" .. trace .. " sip=" .. (code or "unknown") .. " cause=" .. cause .. "\n")
        end
        if session:ready() then session:hangup(cause) end
    end
end
