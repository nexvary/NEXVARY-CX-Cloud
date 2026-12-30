-- Exercise the exact bridge script with a synthetic admission and no network.
local function call(private, reply, denied, rejected, headers)
    local v = {sip_auth_realm="synthetic.test", sip_auth_username="109",
        nexvary_route_id="123", nexvary_outbound_destination="201000000000",
        nexvary_outbound_target="sofia/gateway/nexvary-abc/201000000000",
        ["sip_h_X-Nexvary-Review"]="internal", sip_h_Privacy=private and "id" or nil}
    for k,value in pairs(headers or {}) do v[k]=value end
    local bridges, stops, holds = 0, 0, 0
    session = {
        getVariable=function(_,key) return v[key] end,
        answered=function() return false end,
        setVariable=function(_,key,value)
            if key=="execute_on_answer_nexvary" then
                assert(value=="sched_hangup +60 ALLOTTED_TIMEOUT")
                holds=holds+1
            end
            v[key]=value
        end,
        get_uuid=function() return "fixture" end,
        ready=function() return true end,
        hangup=function() stops=stops+1 end,
        execute=function(_,op,arg)
            if op == "unset" then v[arg]=nil end
            assert(op ~= "sched_hangup")
            if op == "bridge" then
                bridges=bridges+1
                assert(not v["sip_h_P-Preferred-Identity"] and not v["sip_h_P-Asserted-Identity"])
                assert(not v["sip_h_Remote-Party-ID"] and not v.sip_h_Privacy)
                assert(not v["sip_h_X-Nexvary-Review"])
                assert(not arg:find("spoof",1,true))
                assert(arg:find("sip_h_P-Asserted-Identity=<sip:+12025550100@synthetic.test>", 1, true))
                assert((arg:find("sip_h_Privacy=id", 1, true) ~= nil) == private)
                if rejected then v.last_bridge_hangup_cause="CALL_REJECTED" end
            end
        end}
    freeswitch={API=function() return {execute=function(_,_,data)
        assert(data:find("privacy%%3D"..(private and "1" or "0")))
        return reply
    end} end}
    dofile("resources/pbx/outbound-admission.lua")
    assert(bridges == (denied and 0 or 1) and holds == bridges)
    if private then assert(stops==1 and v.continue_on_fail=="false") end
end
local ok="NX-ADMIT:60:+12025550100"
call(false,ok)
call(true,ok,false,false,{["sip_h_P-Preferred-Identity"]="spoof",
    ["sip_h_P-Asserted-Identity"]="spoof",["sip_h_Remote-Party-ID"]="spoof"})
call(true,ok,true,false,{sip_privacy="none"})
call(true,ok,true,false,{sip_h_Privacy="none;id"})
call(true,ok,true,false,{sip_h_Privacy="",["sip_h_X-Nexvary-Route"]="123"})
call(true,ok,true,false,{sip_h_Privacy="",nexvary_private_attempt="true"})
call(true,ok,true,false,{["sip_h_X-Nexvary-Route"]="456"})
call(true,ok,false,true)
call(true,"NX-ADMIT:60",true)
call(true,"NX-DENY:identity",true)
call(true,"NX-ADMIT:60:invalid",true)
call(false,ok,true,false,{nexvary_outbound_target="sofia/gateway/nexvary-abc/201000000001"})
call(false,ok,true,false,{nexvary_outbound_target="sofia/gateway/nexvary-abc/201000000000|other"})
call(false,ok)
print("PASS synthetic private bridge, denials, no fallback and return to public calling")
