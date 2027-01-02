"""Run from repo root with lupa 2.9. Real SQLite and Lua, scripted switch observations."""
import sqlite3
import tempfile
import uuid
from pathlib import Path
from concurrent.futures import ThreadPoolExecutor
from lupa import LuaRuntime

source = Path("resources/pbx/queue-entry.lua").read_text()
queue = "nexvary-q-abcd@lab.invalid"


def run(path, leg, member="", lost=False, live=True):
    lua = LuaRuntime()
    with sqlite3.connect(path, isolation_level=None, timeout=3) as db:
        def query(_, sql, callback=None):
            nonlocal lost
            rows = db.execute(sql)
            if callback:
                for row in rows.fetchall():
                    callback(lua.table_from(dict(zip((v[0] for v in rows.description), row))))
            if lost and sql == "COMMIT":
                lost = False
                raise OSError("ack lost")
            return True

        def api(_, command, arg):
            return {"callcenter_config": "queue|state|session_uuid\n"+member+"+OK",
                    "uuid_exists": str(live).lower(), "create_uuid": str(uuid.uuid4()),
                    "uuid_getvar": queue if arg.endswith(" nexvary_slot") else "false"}[command]

        lua.globals().query = query
        lua.globals().api = api
        lua.globals().leg = leg
        lua.globals().argv = lua.table_from([queue,"1","-","_continue_","lab.invalid"])
        lua.execute("""
        vars={}
        session={get_uuid=function() return leg end, setAutoHangup=function() end,
            ready=function() return true end, getVariable=function(_,k) return vars[k] end,
            setVariable=function(_,k,v) vars[k]=v end, hangup=function(_,v) vars.cause=v end}
        freeswitch={API=function() return {execute=api} end, msleep=function() end,
            Dbh=function() return {query=query, release=function() end} end,
            consoleLog=function() error("admission error") end}
        """)
        lua.execute(source)
        return lua.globals().vars.nexvary_admitted == "true"


with tempfile.TemporaryDirectory() as tmp:
    path = Path(tmp)/"state"
    assert run(path,"aa",lost=True)
    assert not run(path,"aa")
    for state in ["Waiting","Trying","Trying","Answered"]:
        assert not run(path,"aa",f"{queue}|{state}|aa\n")
    assert not run(path,"aa",live=False)
    with ThreadPoolExecutor(4) as workers:
        assert sum(workers.map(lambda leg: run(path,leg),["aa","bb","bb","cc"])) == 1
    with sqlite3.connect(path) as db:
        assert db.execute("select count(*) from slots").fetchone()==(1,)
        assert db.execute("select count(*) from attempts").fetchone()==(2,)
        phases=db.execute("select phase from offer_history where leg='aa'").fetchall()
        assert sorted(p[0] for p in phases)==sorted(["RESERVED","QUEUED","OFFERED","ANSWERED","RECOVERY_PENDING"]),phases
    print("PASS SQLite: lost ACK, fresh runtimes, dedup, 5 phases, stale replay, four contenders / one slot")
