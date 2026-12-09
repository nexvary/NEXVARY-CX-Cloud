-- FusionPBX 5.6.8 wrapper. The vendor renderer and its cache retain ciphertext.
local upstream = scripts_dir .. "/app/xml_handler/resources/scripts/configuration/sofia.vendor.lua"
local saved_xml_debug = debug["xml_string"]
debug["xml_string"] = false
local rendered = pcall(dofile, upstream)
debug["xml_string"] = saved_xml_debug
if not rendered or type(XML_STRING) ~= "string" then
    XML_STRING = nil
    freeswitch.consoleLog("err", "[nexvary] Sofia configuration unavailable\n")
    return
end

local function resolve_gateway(opening, uuid, body, closing)
    local password_pattern = '(<param name="password" value=")(nxcx%-v1%.[^"]*)("/>)'
    local failed = false
    local updated = body:gsub(password_pattern, function(prefix, envelope, suffix)
        if not uuid:match("^[0-9a-f%-]+$") or #uuid ~= 36
            or #envelope > 1980 or not envelope:match("^[A-Za-z0-9._%-]+$") then
            failed = true
            return ""
        end
        -- Only the gateway UUID and ciphertext enter the command. Clear text
        -- comes back on the anonymous pipe and is handed directly to Sofia.
        local pipe = io.popen("/usr/bin/php8.3 -d display_errors=0 -d log_errors=0 /usr/local/lib/nexvary/fusionpbx/sofia-credential.php " ..
            uuid .. " " .. envelope, "r")
        if not pipe then
            failed = true
            return ""
        end
        local value = pipe:read(8193)
        local success = pipe:close()
        if not success or not value or #value == 0 or #value > 8192 then
            failed = true
            return ""
        end
        return prefix .. value .. suffix
    end)
    if failed then
        freeswitch.consoleLog("err", "[nexvary] A managed Sofia credential could not be resolved\n")
        return ""
    end
    return opening .. updated .. closing
end

XML_STRING = XML_STRING:gsub('(<gateway name="([0-9a-f%-]+)">)(.-)(</gateway>)', resolve_gateway)
