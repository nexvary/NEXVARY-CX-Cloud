-- Run from the repository root with Lua 5.3+ or texlua.
local queue = "nexvary-q-aaaa@lab.invalid"
local function exercise(failures, duplicate, overflow, bridged, dropped, replay, forwarded, lostAck)
    local marker = "12345678-1234-1234-1234-123456789abc"
    local attempts, transfers, inserts, sleeps = 0, 0, 0, 0
    local vars = {cc_agent_bridged = bridged and "true" or "false"}
    if forwarded then vars.nexvary_admission_forwarded = "true" end
    argv = {queue, "1", "-", overflow and "backup" or "_continue_", "lab.invalid"}
    session = {
        setAutoHangup = function() end, get_uuid = function() return "aa-bb" end,
        ready = function() return not dropped or sleeps == 0 end,
        getVariable = function(_, key) return vars[key] end,
        setVariable = function(_, key, value) vars[key] = value end,
        execute = function(_, cmd, dest)
            assert(cmd == "transfer" and dest == "backup XML lab.invalid")
            transfers = transfers + 1
        end,
        hangup = function(_, cause) vars.cause = cause end,
    }
    freeswitch = {
        consoleLog = function() end,
        msleep = function() sleeps = sleeps + 1 end,
        API = function() return {execute = function(_, cmd)
            if lostAck == "unconfirmed" and attempts > 1 then error("switch unreachable") end
            if cmd == "create_uuid" then return marker end
            return "queue|state|session_uuid\n" .. (duplicate and (queue .. "|" .. (duplicate == "answered" and "Answered" or "Trying") .. "|aa-bb\n") or "") .. "+OK"
        end} end,
        Dbh = function()
            attempts = attempts + 1
            if attempts <= failures then error("database unavailable") end
            return {release = function() end, query = function(_, sql, callback)
                if lostAck and sql == "COMMIT" and attempts == 1 then
                    error("lost acknowledgement after commit")
                end
                if (replay or (lostAck and attempts > 1)) and sql:match("^SELECT leg,state FROM attempts") then
                    callback({leg = "aa-bb", state = lostAck == true and "admitted:" .. marker or "admitted:other"})
                end
                if sql:match("^INSERT OR IGNORE INTO slots") then inserts = inserts + 1 end
                return true
            end}
        end,
    }
    dofile("resources/pbx/queue-entry.lua")
    assert(attempts == (lostAck == "unconfirmed" and 3 or lostAck and 2 or dropped and 1 or math.min(3, failures + 1)))
    if dropped then
        assert(not vars.cause and transfers == 0 and inserts == 0)
    elseif lostAck == "unconfirmed" then
        assert(vars.cause and vars.cc_cancel_reason == "ADMISSION_UNCONFIRMED" and inserts == 1 and transfers == 0)
    elseif lostAck == "foreign" then
        assert(vars.cause and inserts == 1 and transfers == 0 and not vars.nexvary_admitted)
    elseif duplicate or bridged or replay or forwarded then
        assert(vars.cause and transfers == 0 and inserts == 0)
    elseif failures < 3 then
        assert(vars.nexvary_admitted == "true" and inserts == 1 and transfers == 0)
    elseif overflow then
        assert(vars.cc_cancel_reason == "ADMISSION_FAILED" and transfers == 1 and inserts == 0)
    else
        assert(vars.cause == "NORMAL_TEMPORARY_FAILURE" and transfers == 0)
    end
end
exercise(0)
exercise(2)
exercise(3, false, true)
exercise(3)
exercise(0, true, true)
exercise(0, false, true, true)
exercise(3, false, true, true)
exercise(2, false, true, false, true)
exercise(0, false, true, false, false, true)
exercise(0, "answered", true)
exercise(3, false, true, false, false, false, true)
exercise(0, false, true, false, false, false, false, true)
exercise(0, false, true, false, false, false, false, "foreign")
exercise(0, false, true, false, false, false, false, "unconfirmed")
print("14 queue admission scenarios passed")
