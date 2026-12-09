-- Runs only from the managed tenant dialplan. The app authorizes the call and
-- supplies an ordered list of scoped Sofia gateways for the same destination.
local function deny()
    session:execute("respond", "503 Outbound route unavailable")
    session:hangup("NORMAL_TEMPORARY_FAILURE")
end

local function encode(value)
    return (value:gsub("[^%w%.%-_]", function(ch) return string.format("%%%02X", string.byte(ch)) end))
end

local tenant = session:getVariable("nexvary_dispatch_tenant") or ""
local context = session:getVariable("nexvary_dispatch_context") or ""
local realm = session:getVariable("sip_auth_realm") or ""
local extension = session:getVariable("sip_auth_username") or ""
local number = session:getVariable("destination_number") or ""
local authorized = session:getVariable("sip_authorized") == "true"
if not tenant:match("^[a-f0-9%-]+$") or #tenant ~= 36 or not authorized or context ~= realm
    or not extension:match("^%d+$") or #extension > 20 or not number:match("^%+?%d+$") or #number > 30 then
    deny()
    return
end

local call = session:get_uuid()
if #call ~= 36 or not call:match("^[a-f0-9%-]+$") then deny(); return end
local payload = "managed=1&tenant=" .. tenant .. "&call=" .. call
    .. "&realm=" .. encode(realm) .. "&extension=" .. extension .. "&destination=" .. encode(number)
-- The protected curl configuration contains the URL and Authorization secret.
-- Only validated, encoded fields go into the process arguments.
local curl = io.popen("/usr/bin/curl --disable --config /etc/nexvary/fusionpbx-outbound.conf"
    .. " --noproxy '*' --proto '=https' --connect-timeout 2 --max-time 4 --max-filesize 4096"
    .. " --fail --silent --data '" .. payload .. "'", "r")
if not curl then deny(); return end
local body = curl:read(4097) or ""
curl:close()
local api = freeswitch.API()
if body == "NX-PASS" then return end
local seconds = tonumber(body:match("^NX%-PLAN:(%d+)\n"))
if not seconds or seconds > 86400 or #body > 4096 then deny(); return end

session:setVariable("nexvary_tenant_id", tenant)
session:setVariable("nexvary_fusionpbx_outbound_context", context)
session:setVariable("nexvary_managed_outbound", "true")
session:setVariable("nexvary_outbound_destination", number)
if seconds > 0 then
    session:setVariable("nexvary_admission_attempted", "true")
    session:execute("sched_hangup", "+" .. seconds .. " ALLOTTED_TIMEOUT")
end

local failover = {
    INVALID_GATEWAY = true, GATEWAY_DOWN = true, NORMAL_TEMPORARY_FAILURE = true,
    NETWORK_OUT_OF_ORDER = true, DESTINATION_OUT_OF_ORDER = true, RECOVERY_ON_TIMER_EXPIRE = true
}
session:setVariable("hangup_after_bridge", "true")
session:setVariable("continue_on_fail", "INVALID_GATEWAY,GATEWAY_DOWN,NORMAL_TEMPORARY_FAILURE,NETWORK_OUT_OF_ORDER,DESTINATION_OUT_OF_ORDER,RECOVERY_ON_TIMER_EXPIRE")
local attempts = 0
for line in body:match("^NX%-PLAN:%d+\n(.*)$"):gmatch("[^\n]+") do
    local gateway, target, caller, name = line:match("^([a-f0-9%-]+) (%+?%d+) (%+?%d+) ([a-zA-Z0-9%%._%-]+)$")
    if not gateway then deny(); return end
    if not session:ready() then return end
    attempts = attempts + 1
    if attempts > 8 or #gateway ~= 36 or #target > 30 or #caller > 30 then deny(); return end
    session:setVariable("effective_caller_id_number", caller)
    session:setVariable("effective_caller_id_name", name == "-" and caller or api:execute("url_decode", name))
    session:setVariable("nexvary_gateway_id", gateway)
    session:execute("bridge", "sofia/gateway/" .. gateway .. "/" .. target)
    if not failover[session:getVariable("originate_disposition") or ""] then
        if session:ready() then session:hangup() end
        return
    end
end
if session:ready() then deny() end
