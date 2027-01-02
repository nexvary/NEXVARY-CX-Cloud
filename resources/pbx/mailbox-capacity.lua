-- Installed only on managed, capacity-limited mailbox fallback routes.
local id = session:get_uuid()
if id and #id == 36 and id:match("^[0-9a-f%-]+$") then
    local form = "tenant%3D__TENANT__%26box%3D__BOX__%26call%3D" .. id .. "%26token%3D__TOKEN__"
    local reply = freeswitch.API():execute("curl", "__URL__ secure connect-timeout 2 timeout 3 post " .. form)
    if reply and reply:match("^NX%-MAILBOX:1%s*$") then
        if session:ready() then session:execute("voicemail", "default __DOMAIN__ __NUMBER__") end
        return
    end
end
session:hangup("CALL_REJECTED")
