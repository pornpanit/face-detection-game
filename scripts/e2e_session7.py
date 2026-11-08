"""Local E2E for the CURRENT api (server-side plan design, post-prize-removal):
bootstrap + alias rules, client-safe plan shape, trial saving via pos/response
(server computes correctness), idempotent re-post, resume state, survey v2
validation, consent/finish lifecycle, one-play lock, leaderboard meta.

Runs against PROD (http://127.0.0.1). Creates and deletes its own test data.
(Original session-7-era script rewritten 2026-11-07: the old one predated the
client-safe plan (no image ids in the bootstrap response) and the prize-contact
removal, so it crashed at step 5 and its prize cleanup could never run.)
"""
import json
import subprocess
import os
import urllib.error
import urllib.request

BASE = os.environ.get("E2E_BASE", "http://127.0.0.1")   # :8090 = dev site (facedetect_dev)
DB = os.environ.get("E2E_DB", "facedetect")

_SEC = json.load(open("/home/lab/face-detection/secrets/db_credentials.json"))["research_db"]


def psql(sql):
    """Run SQL on the research DB server (DB selectable via E2E_DB) and return stdout."""
    env = dict(os.environ, PGPASSWORD=_SEC["password"])
    q = subprocess.run(["psql", "-h", _SEC["host"], "-p", str(_SEC["port"]), "-U", _SEC["user"],
                        "-d", DB, "-t", "-c", sql], capture_output=True, text=True, env=env)
    assert q.returncode == 0, q.stderr
    return q.stdout


def post(path, body):
    req = urllib.request.Request(BASE + path, data=json.dumps(body).encode(),
                                 headers={"Content-Type": "application/json"})
    try:
        return json.load(urllib.request.urlopen(req))
    except urllib.error.HTTPError as e:
        return json.load(e)


def get(path):
    return json.load(urllib.request.urlopen(BASE + path))


# 1) bootstrap with alias — plan is CLIENT-SAFE: counts only, no ids/labels
d = post("/api/session.php", {"lang": "th", "birth_year": 2000, "gender": "Female", "alias": "E2ESleuth",
                              "device": "E2E7", "screen": "0x0", "repeat_tag": "rt_e2e_1"})
assert d["ok"], d
sid = d["session_id"]
plan = d["plan"]
assert len(plan["practice"]) == 2 and plan["practice"][0]["imgs"] == 2 and plan["practice"][1]["imgs"] == 1, plan
assert len(plan["round1"]) == 12 and all(t["imgs"] == 2 for t in plan["round1"]), plan
assert len(plan["round2"]) == 24 and all(t["imgs"] == 1 for t in plan["round2"]), plan
assert not any("id" in t or "file" in t for t in plan["round2"]), "plan must not leak image ids/files"
print("1. bootstrap + client-safe plan OK")

# 2) duplicate alias rejected
d2 = post("/api/session.php", {"lang": "th", "birth_year": 2000, "gender": "Female", "alias": "E2ESleuth",
                               "device": "x", "screen": "0x0", "repeat_tag": "rt_e2e_2"})
assert not d2["ok"] and d2["error"] == "alias_taken", d2
print("2. duplicate alias -> alias_taken OK")

# 3) check-alias endpoint
c1 = get("/api/check-alias.php?alias=E2ESleuth")
c2 = get("/api/check-alias.php?alias=FreeName9")
assert c1["available"] is False and c2["available"] is True
print("3. check-alias OK")

# 4) short alias rejected at signup
d3 = post("/api/session.php", {"lang": "en", "birth_year": 2000, "gender": "Male", "alias": "ab",
                               "device": "x", "screen": "0x0", "repeat_tag": ""})
assert not d3["ok"] and d3["error"] == "alias", d3
print("4. short alias rejected OK")

# 5) practice trials: pair answers via pos (0=left,1=right), single via response
r = post("/api/trial.php", {"session_id": sid, "round": "practice", "trial_index": 1, "pos": 0, "rt_ms": 900})
assert r["ok"] and r["correct"] is None, r          # correctness is never revealed
r = post("/api/trial.php", {"session_id": sid, "round": "practice", "trial_index": 2, "response": 1, "rt_ms": 700})
assert r["ok"] and r["correct"] is None, r
print("5. practice pair/single saved, correctness hidden OK")

# 6) scored rounds: round 1 pair via pos, round 2 single via response
r = post("/api/trial.php", {"session_id": sid, "round": "1", "trial_index": 1, "pos": 1, "rt_ms": 800})
assert r["ok"], r
for idx, resp in [(1, 1), (2, 0)]:
    r = post("/api/trial.php", {"session_id": sid, "round": "2", "trial_index": idx, "response": resp, "rt_ms": 650})
    assert r["ok"], r
print("6. round 1 (pos) + round 2 (response) saved OK")

# 6b) schema v4 position columns: ai_side persisted + tapped side derived server-side
q = psql(f"SELECT concat_ws(',', ai_position, selected_position, correct) FROM trials "
         f"WHERE session_id='{sid}' AND round='1' AND trial_index=1")
ai_pos, sel_pos, cor = q.strip().split(",")
assert ai_pos in ("left", "right") and sel_pos == "right", q          # tapped pos=1 -> right side
assert cor == ("1" if ai_pos == "right" else "0"), q                  # tapped the AI iff AI was right
q = psql(f"SELECT concat_ws(',', ai_position, selected_position) FROM trials "
         f"WHERE session_id='{sid}' AND round='practice' AND trial_index=1")
p_ai, p_sel = q.strip().split(",")
assert p_ai in ("left", "right") and p_sel == "left", q               # practice pair via pos=0
q = psql(f"SELECT ai_position IS NULL AND selected_position IS NULL FROM trials "
         f"WHERE session_id='{sid}' AND round='2' AND trial_index=1")
assert q.strip() == "t", q                                            # singles stay NULL
print("6b. position columns (ai_position/selected_position) persisted OK")

# 7) idempotent re-post: same (sid, round, index) updates in place, no duplicate rows
r = post("/api/trial.php", {"session_id": sid, "round": "2", "trial_index": 1, "response": 0, "rt_ms": 500})
assert r["ok"], r
print("7. idempotent trial re-post OK")

# 8) resume state reflects saved trials
st = get(f"/api/state.php?session_id={sid}")
assert st["ok"] and st["exists"] and st["completed"] is False, st
assert sorted(st["saved"]["practice"]) == [1, 2] and st["saved"]["r1"] == [1] and sorted(st["saved"]["r2"]) == [1, 2], st
print("8. resume state OK")

# 9) survey v2: valid + consistent
r = post("/api/finalize.php", {"session_id": sid, "action": "survey",
                               "f1": 1, "f2": 2, "f3": 0, "f4": None, "f5": 1, "f6": 1, "f7": 0, "f8": 4})
assert r["ok"], r
print("9. survey v2 valid OK")

# 10) inconsistent survey rejected (f2 answered while f1 = No)
r = post("/api/finalize.php", {"session_id": sid, "action": "survey",
                               "f1": 0, "f2": 3, "f3": 0, "f4": None, "f5": 0, "f6": 0, "f7": None, "f8": 1})
assert not r["ok"] and "inconsistent" in str(r.get("error", "")), r
print("10. survey inconsistency rejected OK")

# 11) consent + finish lifecycle; consent is first-wins
r = post("/api/finalize.php", {"session_id": sid, "action": "consent", "consent": 1})
assert r["ok"], r
r = post("/api/finalize.php", {"session_id": sid, "action": "consent", "consent": 0})
assert not r["ok"] and r["error"] == "consent_already_set", r
r = post("/api/finalize.php", {"session_id": sid, "action": "finish", "viewport_end": "412x915@2"})
assert r["ok"], r
st = get(f"/api/state.php?session_id={sid}")
assert st["completed"] is True, st
print("11. consent -> finish -> completed OK")

# 12) replays ALLOWED: same repeat_tag (shared device) can start a new game after finishing
d4 = post("/api/session.php", {"lang": "th", "birth_year": 1975, "gender": "Male", "alias": "E2ESleuth2",
                               "device": "E2E7", "screen": "0x0", "repeat_tag": "rt_e2e_1"})
assert d4["ok"], d4
sid2 = d4["session_id"]
assert len(d4["plan"]["round1"]) == 12 and len(d4["plan"]["round2"]) == 24, d4
print("12. replay with same repeat_tag (shared device) allowed OK")

# 13) the later play is flagged by the export's is_replay logic (earlier play is not)
q = psql("SELECT session_id FROM sessions WHERE repeat_tag='rt_e2e_1' "
         "AND EXISTS (SELECT 1 FROM sessions s2 WHERE s2.repeat_tag = sessions.repeat_tag "
         "AND s2.created_at < sessions.created_at)")
flagged = {row.strip() for row in q.splitlines() if row.strip()}
assert flagged == {sid2}, (flagged, sid, sid2)
print("13. is_replay export flag marks only the later play OK")

# 14) leaderboard meta
lb = get("/api/leaderboard.php")
assert lb["ok"] and "meta" in lb and lb["meta"]["total"] >= 1, lb
print("14. leaderboard meta OK:", lb["meta"])

# cleanup test rows (both sessions) — research DB only (prize system removed 2026-11-06)
for s in [sid, sid2]:
    for sql in [f"DELETE FROM trials WHERE session_id='{s}'",
                f"DELETE FROM sessions WHERE session_id='{s}'"]:
        psql(sql)
q = psql(f"SELECT count(*) FROM sessions WHERE session_id IN ('{sid}','{sid2}')")
assert q.strip() == "0", q
print("cleanup OK — ALL 14 E2E CHECKS PASSED")
