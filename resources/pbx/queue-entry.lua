-- Reserve before playing any prompts. mod_callcenter lists only callers already in the app.
session:setAutoHangup(false)
local queue, cap, prompt, orbit, domain = argv[1], tonumber(argv[2]), argv[3], argv[4], argv[5]
local api, uuid = freeswitch.API(), session:get_uuid()
local function reserve(db)
    assert(queue:match("^nexvary%-q%-%x[%x%-]+@[%w%.%-]+$") and uuid:match("^[%x%-]+$"))
    assert(db:query("BEGIN IMMEDIATE"))
    assert(db:query("CREATE TABLE IF NOT EXISTS slots (q TEXT, leg TEXT, PRIMARY KEY(q,leg))"))
    local filter = " WHERE q='" .. queue .. "'"
    local pending, seen, columns = {}, {}, {}
    assert(db:query("SELECT leg FROM slots" .. filter, function(row)
        pending[#pending+1] = row.leg
    end))
    local result = api:execute("callcenter_config", "queue list members " .. queue)
    assert(result and result:match("%+OK%s*$"))
    for line in result:gmatch("[^\r\n]+") do
        if line ~= "+OK" then
            local cells = {}
            for value in (line .. "|"):gmatch("(.-)|") do cells[#cells+1] = value end
            if not columns.queue then
                for index, field in ipairs(cells) do columns[field] = index end
                assert(columns.queue and columns.state and columns.session_uuid)
            else
                assert(cells[columns.queue] == queue)
                local state = cells[columns.state]
                if state == "Waiting" or state == "Trying" then
                    seen[assert(cells[columns.session_uuid])] = true
                else
                    assert(state == "Answered" or state == "Abandoned")
                end
            end
        end
    end
    for _, leg in ipairs(pending) do
        assert(leg:match("^[%x%-]+$"))
        if not seen[leg] then
            local live = api:execute("uuid_exists", leg)
            assert(live == "true" or live == "false")
            if live == "true" and api:execute("uuid_getvar", leg .. " nexvary_slot") == queue
                and api:execute("uuid_getvar", leg .. " cc_agent_bridged") ~= "true" then
                seen[leg] = true
            else
                assert(db:query("DELETE FROM slots" .. filter .. " AND leg='" .. leg .. "'"))
            end
        end
    end
    seen[uuid] = nil
    local waiting = 0
    for _ in pairs(seen) do waiting = waiting + 1 end
    if cap == 0 or waiting < cap then
        session:setVariable("nexvary_slot", queue)
        assert(db:query("INSERT OR IGNORE INTO slots VALUES('" .. queue .. "','" .. uuid .. "')"))
    end
    assert(db:query("COMMIT"))
    return waiting
end
local db = freeswitch.Dbh("sqlite://nexvary_queue_slots")
local ok, waiting = pcall(reserve, db)
if not ok then
    db:query("ROLLBACK")
    freeswitch.consoleLog("ERR", "Queue admission unavailable: " .. tostring(waiting) .. "\n")
end
db:release()
if not ok then
    session:hangup("NORMAL_TEMPORARY_FAILURE")
    return
end
local function announce(file, value)
    session:answer()
    session:streamFile(file)
    if argv[6] or api:execute("module_exists", "mod_say_en") ~= "true" then
        for digit in tostring(value):gmatch("%d") do
            if not session:ready() then return end
            session:streamFile(argv[6 + tonumber(digit)] or ("digits/" .. digit .. ".wav"))
        end
    elseif session:ready() then
        session:execute("say", "en NUMBER pronounced " .. value)
    end
end
if cap > 0 and waiting >= cap then
    session:setVariable("cc_cancel_reason", "FULL")
    session:setVariable("nexvary_queue_full", queue)
    if orbit ~= "_continue_" then
        session:execute("transfer", orbit .. " XML " .. domain)
    else
        session:hangup("USER_BUSY")
    end
else
    if prompt ~= "-" then announce(prompt, waiting + 1) end
    local estimate = session:getVariable("nexvary_estimate_prompt")
    if estimate and session:ready() then
        announce(estimate, (waiting + 1) * tonumber(session:getVariable("nexvary_estimate_seconds")))
    end
    session:setVariable("nexvary_admitted", "true")
end
