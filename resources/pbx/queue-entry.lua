-- A hangup may arrive after a later admission. Close only the original
-- reservation, identified by its queue, channel and server-created nonce.
if argv[1] == "finalize" then
    local queue, leg, nonce = argv[2], argv[3], argv[4]
    assert(queue:match("^nexvary%-q%-%x[%x%-]+@[%w%.%-]+$"))
    assert(leg:match("^[%x%-]+$") and nonce:match("^[%x%-]+$") and #nonce == 36)
    local db = freeswitch.Dbh("sqlite://nexvary_queue_slots")
    local ok = pcall(function()
        assert(db:query("BEGIN IMMEDIATE"))
        local key = " WHERE q='" .. queue .. "' AND leg='" .. leg .. "'"
        local owned = key .. " AND state='admitted:" .. nonce .. "'"
        assert(db:query("INSERT OR IGNORE INTO offer_history SELECT q,leg,state,'COMPLETED'," ..
            os.time() .. " FROM attempts" .. owned))
        assert(db:query("DELETE FROM slots" .. key .. " AND EXISTS(SELECT 1 FROM attempts" .. owned .. ")"))
        assert(db:query("UPDATE attempts SET state='completed'" .. owned))
        assert(db:query("COMMIT"))
    end)
    if not ok then
        pcall(function() db:query("ROLLBACK") end)
        freeswitch.consoleLog("ERR", "Queue finalization requires reconciliation\n")
    end
    db:release()
    return
end
-- Reserve before playing any prompts. mod_callcenter lists only callers already in the app.
session:setAutoHangup(false)
local queue, cap, prompt, orbit, domain = argv[1], tonumber(argv[2]), argv[3], argv[4], argv[5]
local api, uuid = freeswitch.API(), session:get_uuid()
-- Only this invocation can resume a lost COMMIT acknowledgement. A new
-- invocation must still obey the replay fence even if it has the same UUID.
local committing, position, token = false, nil, nil
local function reserve(db)
    assert(queue:match("^nexvary%-q%-%x[%x%-]+@[%w%.%-]+$") and uuid:match("^[%x%-]+$"))
    assert(db:query("BEGIN IMMEDIATE"))
    assert(db:query("CREATE TABLE IF NOT EXISTS slots (q TEXT, leg TEXT, PRIMARY KEY(q,leg))"))
    -- Keep a short-lived replay fence across restarts. A vanished UUID is
    -- inconclusive until correlated with a CDR, never an instruction to redial.
    assert(db:query("CREATE TABLE IF NOT EXISTS attempts (q TEXT, leg TEXT, started INTEGER, state TEXT, PRIMARY KEY(q,leg))"))
    assert(db:query("CREATE INDEX IF NOT EXISTS attempts_age ON attempts(q,started)"))
    local filter = " WHERE q='" .. queue .. "'"
    assert(db:query("DELETE FROM attempts" .. filter .. " AND started < " .. (os.time() - 7*86400)))
    local replay, own = false, false
    assert(db:query("SELECT leg,state FROM attempts" .. filter .. " AND leg='" .. uuid .. "'", function(row)
        replay = true
        own = token and row.state == "admitted:" .. token
    end))
    -- The reservation nonce also fences late switch observations. Reconcile
    -- local state only. A missing channel never authorizes a second originate.
    assert(db:query("CREATE TABLE IF NOT EXISTS offer_history (q TEXT, leg TEXT, offer TEXT, phase TEXT, observed INTEGER, PRIMARY KEY(q,leg,offer,phase))"))
    local function observe(leg, phase)
        assert(leg:match("^[%x%-]+$"))
        assert(db:query("INSERT OR IGNORE INTO offer_history SELECT q,leg,state,'" .. phase .. "'," .. os.time() ..
            " FROM attempts" .. filter .. " AND leg='" .. leg .. "' AND state LIKE 'admitted:%'"))
    end
    assert(db:query("DELETE FROM offer_history" .. filter .. " AND observed < " .. (os.time() - 7*86400)))
    local pending, seen, columns, current = {}, {}, {}, false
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
                if state == "Waiting" or state == "Trying" or state == "Answered" then
                    local id = assert(cells[columns.session_uuid]):lower()
                    observe(id, ({Waiting="QUEUED", Trying="OFFERED", Answered="ANSWERED"})[state])
                    if id == uuid:lower() then current = true end
                end
                -- An answered member may outlive the channel variable on a replay.
                if state == "Answered" and cells[columns.session_uuid] == uuid then replay = true end
                if state == "Waiting" or state == "Trying" then
                    seen[assert(cells[columns.session_uuid])] = true
                else
                    assert(state == "Answered" or state == "Abandoned")
                end
            end
        end
    end
    -- A bare +OK is not evidence of an empty membership list. Never free
    -- a slot or route to overflow on an inconclusive switch response.
    if not columns.queue then
        -- Stock 1.10.11 omits column names for zero rows. Count alone
        -- also returns zero for an unknown queue, so require both probes.
        assert(result:match("^%+OK%s*$"))
        local catalog = api:execute("callcenter_config", "queue list")
        assert(catalog and catalog:match("^name|") and catalog:match("%+OK%s*$"))
        local found = false
        for name in catalog:gmatch("[\r\n]([^|\r\n]+)|") do
            if name == queue then found = true end
        end
        assert(found)
        local count = api:execute("callcenter_config", "queue count members " .. queue)
        assert(count and count:match("^0%s*$"))
    end
    local alreadyWaiting = seen[uuid]
    for _, leg in ipairs(pending) do
        assert(leg:match("^[%x%-]+$"))
        if not seen[leg] then
            local live = api:execute("uuid_exists", leg)
            assert(live == "true" or live == "false")
            if live == "true" and api:execute("uuid_getvar", leg .. " nexvary_slot") == queue
                and api:execute("uuid_getvar", leg .. " cc_agent_bridged") ~= "true" then
                seen[leg] = true
            else
                observe(leg, live == "false" and "RECOVERY_PENDING" or "RELEASED")
                local state = live == "false" and "unconfirmed" or "released"
                assert(db:query("UPDATE attempts SET state='" .. state .. "'" .. filter .. " AND leg='" .. leg .. "'"))
                assert(db:query("DELETE FROM slots" .. filter .. " AND leg='" .. leg .. "'"))
            end
        end
    end
    if committing and own and session:getVariable("nexvary_offer_id") == token and not current and not alreadyWaiting and session:getVariable("nexvary_slot") == queue
        and session:getVariable("cc_agent_bridged") ~= "true" then
        assert(db:query("COMMIT"))
        return position
    end
    -- Never re-enter callcenter for an already queued or reserved channel.
    if current or replay or seen[uuid] or session:getVariable("cc_agent_bridged") == "true" then
        assert(db:query("COMMIT"))
        return -1
    end
    local waiting = 0
    for _ in pairs(seen) do waiting = waiting + 1 end
    if cap == 0 or waiting < cap then
        token = token or api:execute("create_uuid", "")
        assert(token and token:match("^[%x%-]+$") and #token == 36)
        assert(db:query("INSERT INTO attempts VALUES('" .. queue .. "','" .. uuid .. "'," .. os.time() .. ",'admitted:" .. token .. "')"))
        observe(uuid, "RESERVED")
        session:setVariable("nexvary_offer_id", token)
        session:setVariable("nexvary_slot", queue)
        assert(db:query("INSERT OR IGNORE INTO slots VALUES('" .. queue .. "','" .. uuid .. "')"))
        committing, position = true, waiting
    end
    assert(db:query("COMMIT"))
    return waiting
end
-- Retry only admission. Never replay a bridge, prompt or transfer.
local ok, waiting
for attempt = 1, 3 do
    if not session:ready() then return end
    local opened, db = pcall(function() return freeswitch.Dbh("sqlite://nexvary_queue_slots") end)
    if opened and db then
        ok, waiting = pcall(reserve, db)
        if not ok then pcall(function() db:query("ROLLBACK") end) end
        pcall(function() db:release() end)
        if ok then break end
    end
    if attempt < 3 then freeswitch.msleep(50 * attempt) end
end
if not session:ready() then return end
if not ok then
    if committing then
        session:setVariable("cc_cancel_reason", "ADMISSION_UNCONFIRMED")
        session:hangup("NORMAL_TEMPORARY_FAILURE")
        return
    end
    freeswitch.consoleLog("ERR", "Queue admission unavailable after three attempts\n")
    -- A failure here precedes dispatch. Only the configured, single-use
    -- overflow route may receive a fresh, unbridged channel.
    if orbit ~= "_continue_" and not session:getVariable("nexvary_admission_forwarded")
        and not session:getVariable("nexvary_slot")
        and not session:getVariable("nexvary_overflow_used")
        and session:getVariable("cc_agent_bridged") ~= "true" then
        session:setVariable("nexvary_admission_forwarded", "true")
        session:setVariable("cc_cancel_reason", "ADMISSION_FAILED")
        session:execute("transfer", orbit .. " XML " .. domain)
    else
        session:hangup("NORMAL_TEMPORARY_FAILURE")
    end
    return
end
if waiting == -1 then
    session:hangup("CALL_REJECTED")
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
    if orbit ~= "_continue_" and not session:getVariable("nexvary_admission_forwarded") then
        session:setVariable("nexvary_admission_forwarded", "true")
        session:execute("transfer", orbit .. " XML " .. domain)
    else
        session:hangup("USER_BUSY")
    end
else
    -- Preserve any existing application hook. Never construct an API command
    -- from a SIP header or from the prompt arguments.
    local file = debug and debug.getinfo(1, "S").source:match("^@(/[%w%._%-%/]+%.lua)$")
    if file and not session:getVariable("api_hangup_hook") then
        session:setVariable("api_hangup_hook", "lua " .. file .. " finalize " .. queue .. " " .. uuid .. " " .. token)
    end
    if prompt ~= "-" then announce(prompt, waiting + 1) end
    local estimate = session:getVariable("nexvary_estimate_prompt")
    if estimate and session:ready() then
        announce(estimate, (waiting + 1) * tonumber(session:getVariable("nexvary_estimate_seconds")))
    end
    session:setVariable("nexvary_admitted", "true")
end
