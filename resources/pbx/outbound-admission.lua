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
local gateway, dialed = target:match("^sofia/gateway/nexvary%-([a-f0-9%-]+)/(%+?%d+)$")
if not gateway or dialed ~= destination or not destination:match("^%+?%d+$") or #destination > 30 or #realm > 253 or #extension > 20 then
    reject(false)
    return
end

local route = session:getVariable("nexvary_route_id") or ""
local function header(name)
    return (session:getVariable(name) or ""):lower()
end
local trace = header("sip_h_X-Nexvary-Review")
local marker = header("sip_h_X-Nexvary-Privacy")
local requested = header("sip_h_Privacy")
local parsed = header("sip_privacy")
local reviewed = header("sip_h_X-Nexvary-Route")
-- A reviewed private call cannot become public if a proxy strips one header
-- or a later dialplan action removes all of them after a rejected bridge.
local privacy = marker ~= "" or reviewed ~= "" or session:getVariable("nexvary_private_attempt")
    or (requested ~= "" and requested ~= "none") or (parsed ~= "" and parsed ~= "none")
if privacy then
    session:setVariable("continue_on_fail", "false")
    session:setVariable("hangup_after_bridge", "true")
    if session:getVariable("nexvary_private_attempt") or (reviewed ~= "" and reviewed ~= route)
        or (marker ~= "" and marker ~= "id") or (requested ~= "" and requested ~= "id")
        or (parsed ~= "" and parsed ~= "id")
        or (marker ~= "id" and requested ~= "id" and parsed ~= "id") then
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
    session:setVariable("nexvary_root_call_uuid", session:get_uuid())
    -- The gateway B-leg emits its own XML CDR. Export the trusted tenant and
    -- admission markers so that leg can be resolved by the authenticated CDR
    -- webhook even when the trunk does not inherit the caller's domain_name.
    session:execute("export", "nexvary_managed_outbound=true")
    session:execute("export", "nexvary_admission_attempted=true")
    session:execute("export", "nexvary_tenant_id=" .. tenant)
    session:execute("export", "nexvary_root_call_uuid=" .. session:get_uuid())
    local payload = "tenant=" .. tenant .. "&token=" .. token .. "&call=" .. session:get_uuid()
        .. "&realm=" .. encode(realm) .. "&extension=" .. encode(extension) .. "&destination=" .. encode(destination)
        .. "&gateway=" .. encode(gateway) .. "&route=" .. encode(route) .. "&privacy=" .. (privacy and "1" or "0")
    -- mod_curl decodes the command argument before sending its form body.
    local body = freeswitch.API():execute("curl", url .. " secure connect-timeout 2 timeout 3 post " .. encode(payload)) or ""
    local seconds = tonumber(body:match("^NX%-ADMIT:(%d+)$"))
    local duration, number = body:match("^NX%-ADMIT:(%d+):(%+[1-9]%d+)$")
    if duration and #number >= 8 and #number <= 16 then
        seconds, cid = tonumber(duration), number
    end
    if (privacy and not cid) or not seconds or seconds < 1 or seconds > 86400 then
        reject(body:match("^NX%-DENY:[a-z]+$") ~= nil)
        return
    end
    if session:getVariable("nexvary_admitted_destination") ~= destination then
        -- Ringing and early media do not consume the funded talk time.
        -- The A-leg keeps its original deadline across a same-number transfer.
        if session:answered() then
            session:execute("sched_hangup", "+" .. seconds .. " ALLOTTED_TIMEOUT")
        else
            session:setVariable("execute_on_answer_nexvary", "sched_hangup +" .. seconds .. " ALLOTTED_TIMEOUT")
        end
    end
    session:setVariable("nexvary_admitted_destination", destination)
end

session:setVariable("nexvary_gateway_id", gateway)
session:execute("export", "nexvary_gateway_id=" .. gateway)

-- Keep the bridge inside the guarded script so a missing or failed script cannot dial.
if session:ready() then
    if cid then
        -- Never copy caller-provided identity headers or the private review marker.
        session:setVariable("sip_copy_custom_headers", "false")
        for _, name in ipairs({"P-Asserted-Identity", "P-Preferred-Identity", "Remote-Party-ID",
            "Privacy", "X-Nexvary-Privacy", "X-Nexvary-Route", "X-Nexvary-Review"}) do
            session:execute("unset", "sip_h_" .. name)
        end
        session:setVariable("effective_caller_id_number", cid)
        session:setVariable("effective_caller_id_name", cid)
        local flags = "sip_copy_custom_headers=false,sip_cid_type=none,origination_caller_id_number=" .. cid
            .. ",origination_caller_id_name=" .. cid .. ",sip_h_P-Asserted-Identity=<sip:" .. cid .. "@" .. realm .. ">"
        if not realm:match("^[%w.-]+$") then reject(true) return end
        if privacy then flags = flags .. ",sip_h_Privacy=id" end
        target = "{" .. flags .. "}" .. target
    end
    session:execute("bridge", target)
    if privacy then
        local cause = session:getVariable("last_bridge_hangup_cause") or "CALL_REJECTED"
        local code = header("last_bridge_proto_specific_hangup_cause"):match("^sip:(%d%d%d)$")
        if #trace == 32 and trace:match("^%x+$") and cause:match("^[A-Z_]+$") then
            freeswitch.consoleLog("NOTICE", "private_review=" .. trace .. " sip=" .. (code or "unknown") .. " cause=" .. cause .. "\n")
        end
        if session:ready() then session:hangup(cause) end
    end
end
