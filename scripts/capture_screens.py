#!/usr/bin/env python3
"""Capture every screen of the AI Detective game with headless Firefox (selenium).

- Plays ONE full game on PROD (http://127.0.0.1) under the fake alias
  "ScreenShot" at phone size (Firefox headless clamps width to 500px, which is
  still the full mobile layout — both mobile media queries max-width 640/520
  apply) and screenshots every screen:
  language -> welcome -> briefing -> registration -> codename -> training ->
  practice pair/single -> CASE FILE 001 -> 12x round-1 pair trials (with the
  50% milestone + CHECKED stamp feedback shot) -> investigation-01 complete ->
  CASE FILE 002 -> 24x round-2 single trials (with the AI/REAL stamp shot) ->
  CASE CLOSED -> consent -> survey -> final report.
- Adds leaderboard.html + live.html at mobile and desktop sizes, plus one
  Thai-language welcome shot (the game is EN/TH bilingual).
- Full-page variants are kept only when the card is taller than the viewport.
- Transient loading screens (HQ connect / face preloading) are caught
  best-effort and numbered last so the main sequence has no gaps.
- CLEANUP: deletes its own trials + sessions rows from the research DB
  afterwards (same pattern as e2e_session7.py), so prod data stays clean.

Run:  /home/lab/face-detection/venv/bin/python -u scripts/capture_screens.py
Out:  /home/lab/face-detection/presentation/game-screenshots/
"""
import json
import os
import subprocess
import time
import traceback

from PIL import Image
from selenium import webdriver
from selenium.common.exceptions import StaleElementReferenceException, TimeoutException
from selenium.webdriver.common.by import By
from selenium.webdriver.firefox.options import Options
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import Select, WebDriverWait

BASE = os.environ.get("SHOT_BASE", "http://127.0.0.1")
OUT = "/home/lab/face-detection/presentation/game-screenshots"
FIREFOX = "/snap/firefox/current/usr/lib/firefox/firefox"
PROFILE_M = "/home/lab/ff-sel-profile"       # mobile driver
PROFILE_D = "/home/lab/ff-sel-profile-d"     # desktop driver
ALIAS = "ScreenShot"
YOB, GENDER = "2001", "Female"
SEC = json.load(open("/home/lab/face-detection/secrets/db_credentials.json"))["research_db"]

os.makedirs(OUT, exist_ok=True)
for p in (PROFILE_M, PROFILE_D):
    os.makedirs(p, exist_ok=True)


def psql(sql):
    env = dict(os.environ, PGPASSWORD=SEC["password"])
    q = subprocess.run(["psql", "-h", SEC["host"], "-p", str(SEC["port"]), "-U", SEC["user"],
                        "-d", "facedetect", "-t", "-c", sql], capture_output=True, text=True, env=env)
    assert q.returncode == 0, q.stderr
    return q.stdout


def cleanup_alias_rows():
    """Remove leftover test sessions from any earlier aborted run of this script."""
    rows = [r.strip() for r in psql(f"SELECT session_id FROM sessions WHERE alias='{ALIAS}'").splitlines() if r.strip()]
    for s in rows:
        psql(f"DELETE FROM trials WHERE session_id='{s}'")
        psql(f"DELETE FROM sessions WHERE session_id='{s}'")
    return rows


def clear_out():
    for f in os.listdir(OUT):
        if f.endswith(".png"):
            os.remove(os.path.join(OUT, f))


# ── driver helpers ──────────────────────────────────────────────────────────
def new_driver(w, h, profile):
    opts = Options()
    opts.binary_location = FIREFOX
    opts.add_argument("-headless")
    opts.add_argument("-profile")
    opts.add_argument(profile)
    d = webdriver.Firefox(options=opts)
    d.set_window_size(w, h)
    iw, ih = d.execute_script("return [window.innerWidth, window.innerHeight]")
    if iw < w or ih < h:                   # grow if the browser reserved chrome px
        d.set_window_size(w + (w - iw), h + (h - ih))
    return d


def shot(d, name, full=False):
    path = os.path.join(OUT, name)
    if full:
        d.get_full_page_screenshot_as_file(path)
    else:
        d.get_screenshot_as_file(path)
    print(f"    + {name}  ({os.path.getsize(path):,} bytes)")
    return path


def shot_view_and_full(d, name):
    """Viewport shot, plus a full-page variant kept only if the page is taller."""
    view = shot(d, name)
    num, _, rest = name[:-4].partition("-")      # 03-briefing -> 03 | briefing
    full = f"{num}b-{rest}-full.png"             # 03b-briefing-full.png
    tmp = os.path.join(OUT, full)
    d.get_full_page_screenshot_as_file(tmp)
    with Image.open(view) as iv, Image.open(tmp) as ifull:
        if ifull.height <= iv.height + 2:      # card fits the viewport — no extra value
            os.remove(tmp)
        else:
            print(f"    + {full}  ({os.path.getsize(tmp):,} bytes) [full page]")


def settle(d, extra=0.4, timeout=6):
    """Wait for fonts + images, then a fixed paint delay."""
    end = time.time() + timeout
    while time.time() < end:
        ok = d.execute_script(
            "return (document.fonts ? document.fonts.status === 'loaded' : true) "
            "&& Array.from(document.images).every(i => i.complete)")
        if ok:
            break
        time.sleep(0.1)
    time.sleep(extra)


def wait_css(d, css, timeout=30):
    return WebDriverWait(d, timeout, poll_frequency=0.1).until(
        EC.presence_of_element_located((By.CSS_SELECTOR, css)))


def wait_text(d, css, text, timeout=30, exact=True):
    """Wait for an element whose (stripped) text equals/contains `text`. Staleness-safe."""
    def cond(d):
        try:
            for el in d.find_elements(By.CSS_SELECTOR, css):
                t = el.text.strip()
                if (t == text) if exact else (text in t):
                    return el
        except StaleElementReferenceException:
            pass
        return False
    return WebDriverWait(d, timeout, poll_frequency=0.1).until(cond)


def click_css(d, css, index=0, timeout=30):
    """Re-find + click (survives jsPsych re-renders)."""
    def cond(d):
        els = d.find_elements(By.CSS_SELECTOR, css)
        if len(els) > index:
            try:
                els[index].click()
                return True
            except StaleElementReferenceException:
                pass
        return False
    WebDriverWait(d, timeout, poll_frequency=0.1).until(cond)


def wait_ev(d, i, total, timeout=30):
    """Each trial is uniquely identified by its EVIDENCE n / total counter."""
    wait_text(d, ".ev-count", f"EVIDENCE {i} / {total}", timeout=timeout)


def try_shot_transient(d, name, needle="GATHERING", window=4.0):
    """Best-effort capture of the transient loading screens (kept only if the
    screen was still showing when the screenshot finished)."""
    path = os.path.join(OUT, name)
    end = time.time() + window
    while time.time() < end:
        try:
            txt = " ".join(e.text for e in d.find_elements(By.CSS_SELECTOR, "#jspsych-content h2, #jspsych-content p"))
            if needle in txt:
                d.get_screenshot_as_file(path)
                txt2 = " ".join(e.text for e in d.find_elements(By.CSS_SELECTOR, "#jspsych-content h2, #jspsych-content p"))
                if needle in txt2:
                    print(f"    + {name}  ({os.path.getsize(path):,} bytes) [transient]")
                    return True
                os.remove(path)                 # caught the transition mid-shot — discard
                return False
        except StaleElementReferenceException:
            pass
        time.sleep(0.03)
    return False


def get_sid(d):
    try:
        ctx = json.loads(d.execute_script("return localStorage.getItem('aidtect_ctx')") or "null")
        return ctx and ctx.get("sid")
    except Exception:
        return None


def fresh_state(d):
    d.get(BASE)
    d.execute_script("try{localStorage.clear()}catch(e){}")
    d.delete_all_cookies()
    d.get(BASE)


# ── phase 1: full game at phone size ────────────────────────────────────────
def play_and_shoot(d):
    fresh_state(d)

    # 01 language select (bilingual by design)
    WebDriverWait(d, 20).until(
        lambda d: [b for b in d.find_elements(By.CSS_SELECTOR, ".jspsych-btn") if b.text.strip() == "English"])
    settle(d)
    shot(d, "01-language.png")
    click_css(d, ".jspsych-btn", 0)                                   # English

    # 02 welcome / ACCEPT MISSION
    wait_text(d, "h1.welcome-title", "AI DETECTIVE")
    settle(d)
    shot(d, "02-welcome.png")
    click_css(d, ".jspsych-btn", 0)                                   # START MISSION

    # 03 mission briefing (tall card — full-page variant if taller)
    wait_text(d, ".briefing-card h2", "MISSION BRIEFING")
    settle(d)
    shot_view_and_full(d, "03-briefing.png")
    click_css(d, ".jspsych-btn", 0)                                   # UNDERSTOOD

    # 04 agent registration (empty form)
    wait_css(d, "select[name='yob']")
    settle(d)
    shot(d, "04-registration.png")

    # 05 fill the form; alias availability check state
    Select(d.find_element(By.CSS_SELECTOR, "select[name='yob']")).select_by_value(YOB)
    Select(d.find_element(By.CSS_SELECTOR, "select[name='gender']")).select_by_value(GENDER)
    d.find_element(By.CSS_SELECTOR, "input[name='alias']").send_keys(ALIAS)
    WebDriverWait(d, 15, 0.1).until(
        lambda d: "ok" in (d.find_element(By.CSS_SELECTOR, "#alias-status").get_attribute("class") or ""))
    settle(d, 0.3)
    shot(d, "05-codename-available.png")

    click_css(d, "#jspsych-survey-html-form button[type=submit], #jspsych-survey-html-form .jspsych-btn", 0)
    try_shot_transient(d, "26-loading-hq.png", window=3.0)            # connecting to HQ (brief)

    sid = None
    end = time.time() + 20
    while time.time() < end:
        sid = get_sid(d)
        if sid:
            break
        time.sleep(0.1)
    assert sid, "session id never appeared in localStorage (signup failed?)"
    print(f"  session created: {sid}")

    # 06 training brief
    wait_text(d, ".classified-stamp", "TRAINING")
    settle(d)
    shot(d, "06-training-brief.png")
    click_css(d, ".jspsych-btn", 0)                                   # BEGIN TRAINING

    # 07 practice pair trial
    WebDriverWait(d, 20).until(
        lambda d: len([b for b in d.find_elements(By.CSS_SELECTOR, ".pair-btn") if b.is_displayed()]) == 2)
    settle(d)
    shot(d, "07-practice-pair-trial.png")
    click_css(d, ".pair-btn", 0)

    # 08 practice single trial
    wait_css(d, ".stim-single")
    settle(d)
    shot(d, "08-practice-single-trial.png")
    click_css(d, ".jspsych-btn", 0)                                   # AI-GENERATED

    # 09 CASE FILE 001 intro
    wait_text(d, ".case-intro h2", "CASE FILE 001")
    settle(d)
    shot_view_and_full(d, "09-case-file-001.png")
    click_css(d, ".jspsych-btn", 0)                                   # BEGIN INVESTIGATION
    try_shot_transient(d, "27-loading-case-files.png", window=4.0)    # collecting faces

    # 10-11 investigation 01 — 12 pair trials
    for i in range(1, 13):
        wait_ev(d, i, 12)
        WebDriverWait(d, 15).until(
            lambda d: len([b for b in d.find_elements(By.CSS_SELECTOR, ".pair-btn") if b.is_displayed()]) == 2)
        settle(d)
        if i == 1:
            shot(d, "10-round1-pair-trial.png")
        click_css(d, ".pair-btn", 0)
        if i == 6:  # 50% milestone toast + CHECKED stamp (post-trial gap 2.1 s)
            try:
                WebDriverWait(d, 2.5, 0.05).until(lambda d: d.find_elements(By.CSS_SELECTOR, "#milestone-toast"))
                time.sleep(0.15)
                shot(d, "11-round1-feedback.png")
            except TimeoutException:
                print("  (milestone toast missed — no round-1 feedback shot)")

    # 12 investigation 01 completed
    wait_text(d, ".done-banner h2", "INVESTIGATION 01 COMPLETED")
    WebDriverWait(d, 10).until(
        lambda d: d.find_element(By.CSS_SELECTOR, "#ms1-dp .dp-value").text.strip() not in ("", "…"))
    time.sleep(1.8)                                                   # let confetti finish
    settle(d, 0.3)
    shot_view_and_full(d, "12-investigation01-complete.png")
    click_css(d, ".jspsych-btn", 0)                                   # CONTINUE TO NEXT CASE

    # 13 CASE FILE 002 intro
    wait_text(d, ".case-intro h2", "CASE FILE 002")
    settle(d)
    shot_view_and_full(d, "13-case-file-002.png")
    click_css(d, ".jspsych-btn", 0)                                   # BEGIN INVESTIGATION

    # 14-15 investigation 02 — 24 single-face trials (+ AI/REAL stamp shot)
    stamp_done = False
    for i in range(1, 25):
        wait_ev(d, i, 24)
        wait_css(d, ".stim-single")
        settle(d)
        if i == 1:
            shot(d, "14-round2-single-trial.png")
        click_css(d, ".jspsych-btn", 0)                               # AI-GENERATED
        if not stamp_done:
            try:
                WebDriverWait(d, 1.2, 0.03).until(lambda d: d.find_elements(By.CSS_SELECTOR, "#stamp-overlay"))
                shot(d, "15-round2-feedback.png")
                stamp_done = True
            except TimeoutException:
                pass
    if not stamp_done:
        print("  (AI/REAL stamp never caught — no round-2 feedback shot)")

    # 16 CASE CLOSED
    wait_css(d, ".stamp-close")
    WebDriverWait(d, 10).until(
        lambda d: d.find_element(By.CSS_SELECTOR, "#ms2-dp .dp-value").text.strip() not in ("", "…"))
    settle(d, 0.4)
    shot_view_and_full(d, "16-case-closed.png")
    click_css(d, ".jspsych-btn", 0)                                   # CONTINUE

    # 17 consent (final clearance)
    wait_text(d, "h2", "FINAL CLEARANCE")
    settle(d)
    shot(d, "17-consent.png")
    click_css(d, ".jspsych-btn", 0)                                   # YES — CLEARED FOR RESEARCH

    # 18-19 survey — wait for each question, then answer it
    survey = [
        ("ever encountered",              "Yes"),                    # q1
        ("How often do you encounter",    "Weekly"),                 # q2 (follow-up)
        ("ever used generative AI tools to create images?",     "Yes"),   # q3
        ("How often do you use generative AI tools to create images", "Monthly"),  # q4
        ("work or study related",         "Yes"),                    # q5
        ("ever used generative AI tools to create images for work", "Yes"),  # q6
        ("How often do you use generative AI tools for work",   "Rarely"),  # q7
        ("How familiar are you",          "3 – Moderately familiar"),  # q8 (last)
    ]
    for n, (needle, answer) in enumerate(survey):
        wait_text(d, ".sv-q", needle, exact=False)
        settle(d)
        if n == 0:
            shot(d, "18-survey-q1.png")
        if n == 1:
            shot(d, "19-survey-followup.png")
        wait_text(d, ".sv-btn", answer, timeout=15).click()

    # 20 final investigation report (count-up + confetti settle first)
    wait_css(d, ".report-card")
    WebDriverWait(d, 15, 0.2).until(lambda d: d.find_element(By.CSS_SELECTOR, "#score").text.strip().endswith("%"))
    WebDriverWait(d, 10).until(lambda d: d.find_elements(By.CSS_SELECTOR, "#ach-row .ach"))
    WebDriverWait(d, 10).until(lambda d: d.find_elements(By.CSS_SELECTOR, "#dp-rank .dp-value"))
    WebDriverWait(d, 15).until(lambda d: not d.find_elements(By.CSS_SELECTOR, "#confetti-canvas"))
    settle(d, 0.3)
    shot_view_and_full(d, "20-final-report.png")

    # sid sanity (should be unchanged)
    assert get_sid(d) == sid
    return sid


# ── phase 2: public pages + Thai bonus (same mobile driver) ─────────────────
def public_pages_mobile(d):
    d.get(BASE + "/leaderboard.html?lang=en")
    WebDriverWait(d, 15).until(lambda d: d.find_elements(By.CSS_SELECTOR, "#board-body tr"))
    WebDriverWait(d, 15).until(
        lambda d: (d.find_element(By.CSS_SELECTOR, "#updated").text or "").strip() not in ("", "…"))
    settle(d, 0.6)
    shot(d, "21-leaderboard-mobile.png", full=True)

    d.get(BASE + "/live.html")
    WebDriverWait(d, 15).until(lambda d: "updated" in (d.find_element(By.CSS_SELECTOR, "#updated").text or ""))
    settle(d, 1.2)
    shot(d, "22-live-mobile.png")


def thai_bonus(d):
    fresh_state(d)
    WebDriverWait(d, 20).until(
        lambda d: [b for b in d.find_elements(By.CSS_SELECTOR, ".jspsych-btn") if b.text.strip() == "ไทย"])
    click_css(d, ".jspsych-btn", 1)                                   # ไทย
    wait_text(d, "h1.welcome-title", "นักสืบ AI")
    settle(d)
    shot(d, "23-welcome-thai.png")
    # NOTE: no signup on this run — no session, nothing to clean up.


def public_pages_desktop(d):
    d.get(BASE + "/leaderboard.html?lang=en")
    WebDriverWait(d, 15).until(lambda d: d.find_elements(By.CSS_SELECTOR, "#board-body tr"))
    WebDriverWait(d, 15).until(
        lambda d: (d.find_element(By.CSS_SELECTOR, "#updated").text or "").strip() not in ("", "…"))
    settle(d, 0.6)
    shot(d, "24-leaderboard-desktop.png", full=True)

    d.get(BASE + "/live.html")
    WebDriverWait(d, 15).until(lambda d: "updated" in (d.find_element(By.CSS_SELECTOR, "#updated").text or ""))
    settle(d, 1.2)
    shot(d, "25-live-desktop.png")


# ── main ────────────────────────────────────────────────────────────────────
def summary():
    files = sorted(f for f in os.listdir(OUT) if f.endswith(".png"))
    print(f"\n== {len(files)} screenshots in {OUT} ==")
    for f in files:
        with Image.open(os.path.join(OUT, f)) as im:
            print(f"  {f:40s} {im.width}x{im.height}  {os.path.getsize(os.path.join(OUT, f)):>9,} bytes")


def main():
    t0 = time.time()
    print(f"AI Detective screen capture — {BASE} -> {OUT}")
    leftovers = cleanup_alias_rows()
    if leftovers:
        print(f"  removed leftover test sessions from earlier runs: {leftovers}")
    before = int(psql("SELECT count(*) FROM sessions").strip())
    print(f"  research DB sessions before: {before}")
    clear_out()

    sid = None
    d = d2 = None
    try:
        d = new_driver(390, 844, PROFILE_M)
        for phase in (lambda: play_and_shoot(d), lambda: public_pages_mobile(d), lambda: thai_bonus(d)):
            try:
                sid = phase() or sid
            except Exception:
                print("  !! phase failed:")
                traceback.print_exc()
    finally:
        if d:
            d.quit()
    try:
        d2 = new_driver(1280, 900, PROFILE_D)
        try:
            public_pages_desktop(d2)
        except Exception:
            print("  !! desktop phase failed:")
            traceback.print_exc()
    finally:
        if d2:
            d2.quit()

    # cleanup — always runs
    victims = set()
    if sid:
        victims.add(sid)
    victims.update(r.strip() for r in psql(
        f"SELECT session_id FROM sessions WHERE alias='{ALIAS}'").splitlines() if r.strip())
    for s in victims:
        psql(f"DELETE FROM trials WHERE session_id='{s}'")
        psql(f"DELETE FROM sessions WHERE session_id='{s}'")
    for s in victims:
        assert psql(f"SELECT count(*) FROM sessions WHERE session_id='{s}'").strip() == "0"
    after = int(psql("SELECT count(*) FROM sessions").strip())
    print(f"\n== cleanup: deleted {sorted(victims) or 'nothing'} — sessions {before} -> {after} ==")
    assert after == before, f"DB session count changed! {before} -> {after}"
    summary()
    print(f"\ndone in {time.time() - t0:.0f}s")


if __name__ == "__main__":
    main()
