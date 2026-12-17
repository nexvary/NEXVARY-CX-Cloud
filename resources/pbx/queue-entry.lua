-- Take an admission snapshot. Never use caller-supplied fields as API arguments.
session:setAutoHangup(false)
local queue, cap, prompt, orbit, domain = argv[1], tonumber(argv[2]), argv[3], argv[4], argv[5]
local result = freeswitch.API():execute("callcenter_config", "queue list members " .. queue)
if not result or not result:match("%+OK%s*$") then return end
local waiting, columns, width = 0, {}, 0
for line in result:gmatch("[^\r\n]+") do
    if line ~= "+OK" then
        local cells = {}
        for value in (line .. "|"):gmatch("(.-)|") do cells[#cells+1] = value end
        if width == 0 then
            width = #cells
            for index, field in ipairs(cells) do columns[field] = index end
            if not columns.queue or not columns.state then return end
        else
            if #cells ~= width or cells[columns.queue] ~= queue then return end
            local state = cells[columns.state]
            if state == "Waiting" or state == "Trying" then waiting = waiting + 1
            elseif state ~= "Answered" and state ~= "Abandoned" then return end
        end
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
elseif prompt ~= "-" then
    session:answer()
    session:streamFile(prompt)
    local position = tostring(waiting + 1)
    if argv[6] or freeswitch.API():execute("module_exists", "mod_say_en") ~= "true" then
        for digit in position:gmatch("%d") do
            if not session:ready() then return end
            session:streamFile(argv[6 + tonumber(digit)] or ("digits/" .. digit .. ".wav"))
        end
    elseif session:ready() then
        session:execute("say", "en NUMBER pronounced " .. position)
    end
end
