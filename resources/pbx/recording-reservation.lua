-- Invoked only after both votes. Callback failure must not hang up the conversation.
local call = session:getVariable("nexvary_recording_origin") or ""
local path = session:getVariable("nexvary_recording_path") or ""
if #call ~= 36 or not call:match("^[0-9a-f%-]+$") or path ~= "__STORAGE__/__TENANT__/" .. call .. ".wav" then return end
local form = "tenant%3D__TENANT__%26call%3D" .. call .. "%26token%3D__TOKEN__"
local reply = freeswitch.API():execute("curl", "__URL__ secure connect-timeout 2 timeout 3 post " .. form) or ""
local seconds = tonumber(reply:match("^NX%-RECORD:(%d+)%s*$"))
if not seconds or seconds < 1 or seconds > 3600 or not session:ready() then return end
-- The record_session duration alone can be ignored on a bridged channel.
-- Arm a second stop on the recording leg before opening the file.
local api = freeswitch.API()
local leg = session:get_uuid()
local stop = api:execute("sched_api", "+" .. seconds .. " " .. leg .. " uuid_record " .. leg .. " stop " .. path) or ""
if not stop:match("^%+OK") or not session:ready() then return end
session:setVariable("record_sample_rate", "8000")
session:execute("record_session", path .. " " .. seconds)
api:execute("uuid_setvar", call .. " nexvary_recording_started true")
api:execute("uuid_setvar", call .. " record_path " .. path)
