/* ═══════════════════════════════════════════════════════════════════════
   AI DETECTIVE — experiment client (jsPsych 7.3.4)
   Dark classified-terminal edition: stamps, sounds, confetti, score card.
   RT SAFETY: all audio + stamp animations fire POST-response or between rounds.
   ═══════════════════════════════════════════════════════════════════════ */
(function () {
  "use strict";
  const API = "api";
  const ASSETS = "assets";
  const initFnBase = (typeof initJsPsych === "function") ? initJsPsych : jsPsychModule.initJsPsych;

  /* ─── Game root ─── */
  const gameRoot = (() => {
    let el = document.getElementById("game-root");
    if (!el) { el = document.createElement("div"); el.id = "game-root"; document.body.appendChild(el); }
    return el;
  })();
  const initFn = (opts = {}) => initFnBase({
    display_element: gameRoot,
    on_trial_start: (trial) => {
      const c = gameRoot.querySelector("#jspsych-content");
      if (c) c.innerHTML = "";
      scrollTop();
      removeStamp();
      // full-viewport trial layout ONLY on stimulus trials — switched once per
      // screen type so the header/progress chrome never shifts between trials
      trialMode(!!(trial && trial.stim));
      // music: restart if it should be playing but isn't (blocked/suspended),
      // then duck down during trials / restore on transition screens
      MusicFX.ensure();
      MusicFX.duck(!!(trial && trial.stim));
      // tall instruction cards (briefing, case intros, completions, report):
      // pin the single continue button to the bottom of the viewport so it's
      // always visible without scrolling. Multi-choice screens stay inline.
      const pin = !!(trial && !trial.stim && Array.isArray(trial.choices) && trial.choices.length === 1);
      document.body.classList.toggle("pin-continue", pin);
      console.log("[pin] continue pinned:", pin);
    },
  });

  const ctxKey = "aidtect_ctx";
  const outboxKey = "aidtect_outbox";
  const lastKey = "aidtect_last";   // survives session cleanup — powers "view report" + leaderboard highlight
  const S = { lang: null, session: null, plan: null, quitRequest: false, consentVal: 0,
              birth_year: 0, gender: "", alias: "", jp: null, bgLoad: null, bgDone: false, prizeJoin: false,
              dpDisplay: 0, retryTrial: false };

  /* DP-at-milestones kill switch: mid-game score reveals are OFF (research-strict).
     The final report always shows the full breakdown. */
  const SHOW_DP_MILESTONES = false;

  const setLang = (l) => { S.lang = l; window.GAME_LANG = l; document.body.classList.toggle("lang-th", l === "th"); };

  const saveLast = () => { try { localStorage.setItem(lastKey, JSON.stringify({ sid: S.session, alias: S.alias, lang: S.lang })); } catch {} };
  const loadLast = () => { try { return JSON.parse(localStorage.getItem(lastKey) || "null"); } catch { return null; } };

  /* ── progress milestone (correctness-free): ONE toast at 50% of each investigation,
     fired AFTER the response (never inside the RT window); 100% lives on the
     completion screens. Computed dynamically from the actual trial count. ── */
  const ACH_STEPS = [[0.5, "ach50"]];
  const milestoneAt = (n, total) => {
    for (const [frac, key] of ACH_STEPS) {
      const at = Math.max(1, Math.round(total * frac));
      if (n === at) return { key, pct: Math.round(frac * 100) };
    }
    return null;
  };
  function milestoneToast(ms) {
    removeStamp();
    const el = document.createElement("div");
    el.id = "milestone-toast";
    el.innerHTML = `<div class="ms-badge">${gfx("detectivebadge.png", "gfx-head")}</div>
      <div class="ms-text"><b>${T(ms.key)}</b><span>${ms.pct}%</span></div>`;
    document.body.appendChild(el);
    SoundFX.play("stamp");
    setTimeout(() => el.remove(), 1600);
  }

  /* Streak-milestone celebration (owner-approved): the SERVER says when a run
     just reached 3 or 5 — the client still never computes correctness itself.
     Fires post-response during the trial gap; never overlaps a stimulus. */
  function streakToast(n) {
    removeStamp();
    document.getElementById("milestone-toast")?.remove();
    const el = document.createElement("div");
    el.id = "milestone-toast";
    el.innerHTML = `<div class="ms-badge">🔥</div>
      <div class="ms-text"><b>${fmt(T("streak_toast"), { n })}</b><span>+50 DP</span></div>`;
    document.body.appendChild(el);
    SoundFX.play("stamp");
    setTimeout(() => el.remove(), 1600);
  }

  /* ═══════════════════ SOUND ENGINE (WebAudio, zero files) ═══════════════════ */
  const SoundFX = {
    ctx: null,
    muted: (() => { try { return localStorage.getItem("aidtect_muted") === "1"; } catch { return false; } })(),
    init() {
      if (!this.ctx) {
        try { this.ctx = new (window.AudioContext || window.webkitAudioContext)(); }
        catch (e) { this.ctx = null; }
      }
      if (this.ctx && this.ctx.state === "suspended") this.ctx.resume();
    },
    toggle() {
      this.muted = !this.muted;
      try { localStorage.setItem("aidtect_muted", this.muted ? "1" : "0"); } catch {}
      const btn = document.getElementById("mute-btn");
      if (btn) { btn.textContent = this.muted ? T("mute_off") : T("mute_on"); btn.classList.toggle("muted", this.muted); }
      return this.muted;
    },
    play(type) {
      if (this.muted) return;
      this.init();
      if (!this.ctx) return;
      if (this.ctx.state === "suspended") {
        // phone browsers suspend contexts opportunistically — resume first, THEN
        // schedule the sound (scheduling before resume is what made sounds drop)
        this.ctx.resume()
          .then(() => { try { this[type] && this[type](this.ctx.currentTime); } catch (e) { console.warn("[sfx]", e); } })
          .catch(() => {});
        return;
      }
      try { this[type] && this[type](this.ctx.currentTime); } catch (e) { console.warn("[sfx]", e); }
    },
    /* Camera shutter: filtered noise burst + click + reverb tail */
    shutter(t) {
      const c = this.ctx, dur = 0.15;
      const buf = c.createBuffer(1, c.sampleRate * dur, c.sampleRate);
      const d = buf.getChannelData(0);
      for (let i = 0; i < d.length; i++) d[i] = (Math.random() * 2 - 1) * Math.exp(-i / (d.length * 0.12));
      const src = c.createBufferSource(); src.buffer = buf;
      const filt = c.createBiquadFilter(); filt.type = "highpass"; filt.frequency.value = 1800;
      const gain = c.createGain(); gain.gain.setValueAtTime(0.2, t); gain.gain.exponentialRampToValueAtTime(0.001, t + dur);
      src.connect(filt); filt.connect(gain); gain.connect(c.destination);
      src.start(t); src.stop(t + dur);
      // low click
      const osc = c.createOscillator(); osc.frequency.setValueAtTime(900, t); osc.frequency.exponentialRampToValueAtTime(150, t + 0.05);
      const g2 = c.createGain(); g2.gain.setValueAtTime(0.12, t); g2.gain.exponentialRampToValueAtTime(0.001, t + 0.05);
      osc.connect(g2); g2.connect(c.destination); osc.start(t); osc.stop(t + 0.06);
      // reverb tail
      const osc2 = c.createOscillator(); osc2.type = "sine"; osc2.frequency.value = 400;
      const g3 = c.createGain(); g3.gain.setValueAtTime(0, t + 0.04);
      g3.gain.linearRampToValueAtTime(0.05, t + 0.06);
      g3.gain.exponentialRampToValueAtTime(0.001, t + 0.15);
      osc2.connect(g3); g3.connect(c.destination); osc2.start(t + 0.04); osc2.stop(t + 0.16);
    },
    /* Typewriter: 10 rapid clicks over 0.8s */
    typewriter(t) {
      const c = this.ctx;
      for (let i = 0; i < 10; i++) {
        const osc = c.createOscillator(); osc.type = "square";
        osc.frequency.setValueAtTime(1100 + Math.random() * 800, t + i * 0.08);
        const g = c.createGain();
        g.gain.setValueAtTime(0.07, t + i * 0.08);
        g.gain.exponentialRampToValueAtTime(0.001, t + i * 0.08 + 0.04);
        osc.connect(g); g.connect(c.destination);
        osc.start(t + i * 0.08); osc.stop(t + i * 0.08 + 0.05);
      }
    },
    /* Whoosh: 0.8s filtered noise sweep */
    whoosh(t) {
      const c = this.ctx, dur = 0.8;
      const buf = c.createBuffer(1, c.sampleRate * dur, c.sampleRate);
      const d = buf.getChannelData(0);
      for (let i = 0; i < d.length; i++) d[i] = Math.random() * 2 - 1;
      const src = c.createBufferSource(); src.buffer = buf;
      const filt = c.createBiquadFilter(); filt.type = "bandpass"; filt.Q.value = 1.5;
      filt.frequency.setValueAtTime(150, t); filt.frequency.exponentialRampToValueAtTime(2400, t + dur * 0.6);
      filt.frequency.exponentialRampToValueAtTime(300, t + dur);
      const gain = c.createGain();
      gain.gain.setValueAtTime(0.001, t);
      gain.gain.exponentialRampToValueAtTime(0.1, t + dur * 0.3);
      gain.gain.exponentialRampToValueAtTime(0.001, t + dur);
      src.connect(filt); filt.connect(gain); gain.connect(c.destination);
      src.start(t); src.stop(t + dur);
    },
    /* Stamp thunk: low-frequency impact + echo */
    stamp(t) {
      const c = this.ctx;
      const osc = c.createOscillator(); osc.type = "sine";
      osc.frequency.setValueAtTime(140, t); osc.frequency.exponentialRampToValueAtTime(35, t + 0.12);
      const g = c.createGain(); g.gain.setValueAtTime(0.22, t); g.gain.exponentialRampToValueAtTime(0.001, t + 0.15);
      osc.connect(g); g.connect(c.destination); osc.start(t); osc.stop(t + 0.18);
      // echo
      const osc2 = c.createOscillator(); osc2.type = "sine"; osc2.frequency.value = 80;
      const g2 = c.createGain(); g2.gain.setValueAtTime(0, t + 0.08);
      g2.gain.linearRampToValueAtTime(0.08, t + 0.1);
      g2.gain.exponentialRampToValueAtTime(0.001, t + 0.3);
      osc2.connect(g2); g2.connect(c.destination); osc2.start(t + 0.08); osc2.stop(t + 0.35);
    },
    /* Fanfare: extended 6-note phrase */
    fanfare(t) {
      const c = this.ctx, notes = [523, 587, 659, 784, 880, 1047];
      notes.forEach((freq, i) => {
        const osc = c.createOscillator(); osc.type = "triangle"; osc.frequency.value = freq;
        const g = c.createGain();
        const start = t + i * 0.14, dur = 0.45;
        g.gain.setValueAtTime(0, start);
        g.gain.linearRampToValueAtTime(0.13, start + 0.03);
        g.gain.exponentialRampToValueAtTime(0.001, start + dur);
        osc.connect(g); g.connect(c.destination); osc.start(start); osc.stop(start + dur);
      });
    },
    /* Confetti pop: short high blip */
    pop(t) {
      const c = this.ctx;
      const osc = c.createOscillator(); osc.type = "sine";
      osc.frequency.setValueAtTime(600 + Math.random() * 1200, t);
      osc.frequency.exponentialRampToValueAtTime(200, t + 0.06);
      const g = c.createGain(); g.gain.setValueAtTime(0.08, t); g.gain.exponentialRampToValueAtTime(0.001, t + 0.08);
      osc.connect(g); g.connect(c.destination); osc.start(t); osc.stop(t + 0.1);
    },
  };

  /* ═══════════════════ MUSIC ENGINE — WebAudio (gapless buffer loops) ═══════════════════
     Tracks decode once into AudioBuffers; looping via BufferSource is sample-accurate
     (no MP3 re-seam delay). Fades + ducking run on a gain node. Ducking lowers volume
     while a stimulus trial is on screen; music never blocks trials (RT protection).
     Files: assets/music/background.mp3 (welcome/briefing) + complete.mp3 (report). */
  const MusicFX = {
    on: (() => { try { return localStorage.getItem("aidtect_music") !== "0"; } catch { return true; } })(),
    files: { bg: "assets/music/background.mp3", complete: "assets/music/complete.mp3" },
    vol: 0.35,
    buffers: {}, loading: {},
    want: null, wantLoop: true, src: null, gain: null,
    async load(name) {
      if (this.buffers[name] !== undefined) return this.buffers[name];
      if (!this.loading[name]) {
        this.loading[name] = (async () => {
          try {
            const r = await fetch(this.files[name]);
            if (!r.ok) throw new Error("http " + r.status);
            const raw = await r.arrayBuffer();
            SoundFX.init();
            const ctx = SoundFX.ctx;
            if (!ctx) throw new Error("no audio context");
            this.buffers[name] = await new Promise((res) => ctx.decodeAudioData(raw, res, () => res(null)));
          } catch (e) { console.warn("[music] load failed:", name, e && e.message); this.buffers[name] = null; }
          return this.buffers[name];
        })();
      }
      return this.loading[name];
    },
    unlock() { SoundFX.init(); this.ensure(); },   // called inside the first user gesture
    async play(name, opts = {}) {
      const { loop = true } = opts;
      this.want = name; this.wantLoop = loop;
      if (!this.on) return;
      const buf = await this.load(name);
      if (!buf || this.want !== name) return;      // failed to load / switched track meanwhile
      SoundFX.init();
      const ctx = SoundFX.ctx;
      if (!ctx) return;
      if (ctx.state === "suspended") ctx.resume().catch(() => {});
      this._stopNode(0.5);
      try {
        const src = ctx.createBufferSource();
        src.buffer = buf; src.loop = loop;        // ← gapless looping
        const gain = ctx.createGain();
        const t = ctx.currentTime;
        gain.gain.setValueAtTime(0.0001, t);
        gain.gain.exponentialRampToValueAtTime(this.vol, t + 0.9);
        src.connect(gain).connect(ctx.destination);
        src.start(0);
        src.onended = () => { if (this.src === src) { this.src = null; this.gain = null; } };
        this.src = src; this.gain = gain;
      } catch (e) { console.warn("[music] start failed:", e && e.message); }
    },
    _stopNode(fadeSec) {
      const src = this.src, gain = this.gain;
      if (!src || !gain) return;
      this.src = null; this.gain = null;
      const ctx = SoundFX.ctx;
      try {
        const t = ctx.currentTime;
        gain.gain.cancelScheduledValues(t);
        gain.gain.setValueAtTime(Math.max(gain.gain.value, 0.0001), t);
        gain.gain.exponentialRampToValueAtTime(0.0001, t + fadeSec);
        src.onended = null;
        src.stop(t + fadeSec + 0.05);
      } catch { try { src.stop(); } catch {} }
    },
    stop(fadeSec = 1.2) { this.want = null; this._stopNode(fadeSec); },
    /* heartbeat at every screen change: restart if it should be playing but isn't */
    ensure() {
      if (!this.on || !this.want || this.src) return;
      this.play(this.want, { loop: this.wantLoop });
    },
    /* duck = lower volume while a stimulus trial is on screen */
    duck(on) {
      if (!this.gain || !SoundFX.ctx) return;
      const target = Math.max(0.0001, this.vol * (on ? 0.6 : 1));
      const t = SoundFX.ctx.currentTime;
      try {
        this.gain.gain.cancelScheduledValues(t);
        this.gain.gain.setValueAtTime(Math.max(this.gain.gain.value, 0.0001), t);
        this.gain.gain.exponentialRampToValueAtTime(target, t + 0.7);
      } catch {}
    },
    setOn(v) {
      this.on = v;
      try { localStorage.setItem("aidtect_music", v ? "1" : "0"); } catch {}
      if (!v) this.stop(0.4);
      else if (this.want) this.play(this.want, { loop: this.wantLoop });
    },
  };

  function setupAudioToggles() {
    if (document.getElementById("mute-btn")) return;
    const mb = document.createElement("button");
    mb.id = "music-btn";
    mb.textContent = "🎵";
    mb.title = "Music";
    mb.classList.toggle("muted", !MusicFX.on);
    mb.onclick = () => { const on = !MusicFX.on; MusicFX.setOn(on); mb.classList.toggle("muted", !on); };
    const sb = document.createElement("button");
    sb.id = "mute-btn";
    sb.textContent = SoundFX.muted ? T("mute_off") : T("mute_on");
    sb.classList.toggle("muted", SoundFX.muted);
    sb.onclick = () => SoundFX.toggle();
    document.body.appendChild(mb);
    document.body.appendChild(sb);
  }

  /* ═══════════════════ VISUAL STAMP ( Investigation 1: glow effect, Investigation 2: text stamp ) ═══════════════════ */
  /* Investigation 1 + practice pair: ✓ CHECKED stamp slams onto the tapped face, then
     both cards slide away like paper. Pure CSS keyframes — completes inside the
     post-trial gap, ends detached, so nothing leaks or ghosts on phones. */
  function checkedSlide(btnIdx) {
    const btns = document.querySelectorAll("button.pair-btn");
    const tapped = btns[btnIdx];
    if (tapped && !tapped.querySelector(".check-stamp")) {
      const stamp = document.createElement("span");
      stamp.className = "check-stamp";
      stamp.textContent = "✓ " + T("stamp_checked");
      tapped.appendChild(stamp);
    }
    btns.forEach((b, i) => b.classList.add(i === 0 ? "paper-out-left" : "paper-out-right"));
  }

  /* Investigation 2: text stamp (player's explicit choice — safe) */
  function stampOverlay(choice) {
    removeStamp();
    const el = document.createElement("div");
    el.id = "stamp-overlay";
    el.className = choice === "ai" ? "stamp-ai" : "stamp-real";
    el.textContent = choice === "ai" ? T("stamp_ai") : T("stamp_real");
    document.body.appendChild(el);
    SoundFX.play("stamp");
  }
  function removeStamp() { document.getElementById("stamp-overlay")?.remove(); }

  /* ═══════════════════ CONFETTI (canvas particles) ═══════════════════ */
  function confettiBurst(duration = 2500) {
    const canvas = document.createElement("canvas");
    canvas.id = "confetti-canvas";
    canvas.width = window.innerWidth; canvas.height = window.innerHeight;
    document.body.appendChild(canvas);
    const ctx2d = canvas.getContext("2d");
    const colors = ["#f5a623", "#f5c542", "#e8534a", "#4e8d5b", "#3f7cac", "#c8d6e5"];
    const particles = [];
    for (let i = 0; i < 80; i++) {
      particles.push({
        x: canvas.width / 2 + (Math.random() - 0.5) * 100,
        y: canvas.height / 3,
        vx: (Math.random() - 0.5) * 12,
        vy: -(Math.random() * 10 + 4),
        size: Math.random() * 6 + 3,
        color: colors[i % colors.length],
        rot: Math.random() * Math.PI * 2,
        vr: (Math.random() - 0.5) * 0.3,
        life: 1,
      });
    }
    const start = performance.now();
    let popCount = 0;
    (function animate(now) {
      const elapsed = now - start;
      ctx2d.clearRect(0, 0, canvas.width, canvas.height);
      let alive = false;
      for (const p of particles) {
        if (p.life <= 0) continue;
        alive = true;
        p.x += p.vx; p.y += p.vy;
        p.vy += 0.3; p.rot += p.vr; p.life -= 0.012;
        if (p.life > 0) {
          ctx2d.save();
          ctx2d.translate(p.x, p.y); ctx2d.rotate(p.rot);
          ctx2d.globalAlpha = Math.max(p.life, 0);
          ctx2d.fillStyle = p.color;
          ctx2d.fillRect(-p.size / 2, -p.size / 2, p.size, p.size * 0.6);
          ctx2d.restore();
        }
        if (popCount < 3 && Math.random() < 0.05) { SoundFX.play("pop"); popCount++; }
      }
      if (alive && elapsed < duration) requestAnimationFrame(animate);
      else canvas.remove();
    })(start);
  }

  /* ═══════════════════ COUNT-UP ANIMATION ═══════════════════ */
  function countUp(el, target, duration = 1200) {
    const start = performance.now();
    (function tick(now) {
      const p = Math.min((now - start) / duration, 1);
      const eased = 1 - Math.pow(1 - p, 3);
      el.textContent = Math.round(target * eased) + "%";
      if (p < 1) requestAnimationFrame(tick);
    })(start);
  }

  /* ═══════════════════ SCORE CARD (canvas, 1080×1080) ═══════════════════ */
  function getRank(pct) {
    if (pct >= 90) return { key: "rank_5", num: 5 };
    if (pct >= 75) return { key: "rank_4", num: 4 };
    if (pct >= 60) return { key: "rank_3", num: 3 };
    if (pct >= 40) return { key: "rank_2", num: 2 };
    return { key: "rank_1", num: 1 };
  }

  /* ═══════════════════ SAVE / SHARE — IG-STORY PNG (1080×1920) ═══════════════════ */
  /* An off-screen story card is composed from the live report numbers and rendered
     by html2canvas at exact Instagram-Story dimensions. The on-screen report stays
     untouched — only the saved/shared image uses this format. */
  function storyHTML(d) {
    const display = S.lang === "th" ? "'Kanit','Noto Sans Thai',sans-serif"
                  : "'Detective Manero','Kanit',sans-serif";
    const body = "'Kanit','Segoe UI','Noto Sans Thai',sans-serif";
    const term = "'Cascadia Code',Consolas,monospace";
    const gold = "#E5B95C", accent = "#4DA3FF", muted = "#AAB7C8", ink = "#F4F7FB";
    const achRow = d.ach.map(([icon, key, on]) => `
      <div style="display:flex;flex-direction:column;align-items:center;gap:8px;width:150px">
        <div style="width:96px;height:96px;border-radius:50%;border:4px solid ${on ? gold : "#2B3C52"};
                    display:flex;align-items:center;justify-content:center;font-size:48px;
                    background:#17263A;${on ? "" : "filter:grayscale(1);opacity:.45"}">${on ? icon : "🔒"}</div>
        <div style="font:600 24px ${body};color:${ink};text-align:center">${T(key)}</div>
      </div>`).join("");
    return `<div style="position:relative;width:1080px;height:1920px;box-sizing:border-box;
        padding:100px 80px 90px;color:${ink};font-family:${body};overflow:hidden;
        background:radial-gradient(120% 80% at 50% 0%, #17263A 0%, #111C2E 55%, #0B1220 100%)">
      <div class="sc-inner" style="display:flex;flex-direction:column;align-items:center;gap:28px;width:100%;height:100%">
        <div style="font:700 32px ${term};letter-spacing:13px;color:${accent}">${T("welcome_sub")}</div>
        ${svgEmblem(130)}
        <div style="font:800 96px 'Kanit','Noto Sans Thai',sans-serif;letter-spacing:8px;line-height:1.08;
          text-align:center;margin-top:-6px;text-shadow:0 2px 24px rgba(77,163,255,.35)">${T("title")}</div>
        <div style="transform:rotate(-5deg);font:800 34px ${term};letter-spacing:7px;color:#E8534A;
          border:4px dashed #E8534A;border-radius:10px;padding:5px 20px;white-space:nowrap;margin-top:-10px">${T("report_status")}</div>
        <div style="display:flex;flex-direction:column;align-items:center;gap:4px">
          <div style="font:400 32px ${body};color:${muted}">${T("alias_h")}</div>
          <div style="font:700 62px 'Kanit','Noto Sans Thai',sans-serif;letter-spacing:3px;
            text-shadow:0 2px 18px rgba(0,0,0,.5)">${d.alias}</div>
        </div>
        <div style="display:flex;flex-direction:column;align-items:center;margin-top:4px">
          <div style="font:800 250px 'Determination',Consolas,monospace;line-height:1;
            color:${gold};text-shadow:0 0 60px rgba(229,185,92,.35)">${d.pct}%</div>
          <div style="font:600 36px ${body};color:${muted};letter-spacing:6px">${T("story_acc")}</div>
        </div>
        <div style="display:flex;gap:24px;width:100%;margin-top:4px">
          <div style="flex:1;background:#17263A;border:2px solid #2B3C52;border-radius:22px;padding:22px;
            display:flex;flex-direction:column;align-items:center;gap:4px">
            <div style="font:800 66px 'Determination',Consolas,monospace;color:${gold}">${d.dp.toLocaleString()}</div>
            <div style="font:600 24px ${body};color:${muted}">${T("lbl_dp")}</div>
          </div>
          <div style="flex:1;background:#17263A;border:2px solid rgba(77,163,255,.4);border-radius:22px;padding:22px;
            display:flex;flex-direction:column;align-items:center;gap:4px">
            <div style="font:700 40px ${body};color:${accent}">${"★".repeat(d.rankNum)}${"☆".repeat(5 - d.rankNum)}</div>
            <div style="font:700 38px ${display};color:${accent};text-align:center;line-height:1.25">${d.rankName}</div>
            <div style="font:600 22px ${body};color:${muted}">${T("lbl_rank")}</div>
          </div>
        </div>
        <div style="display:flex;gap:36px;font:600 30px ${body};color:${muted}">
          <span>🔥 ${fmt(T("streak_value"), { n: d.highest })}</span>
          <span style="color:${gold}">+${d.streakBonus} DP</span>
        </div>
        <div style="display:flex;gap:20px;margin-top:6px">${achRow}</div>
        <div style="margin-top:auto;display:flex;flex-direction:column;align-items:center;gap:14px;padding-top:20px">
          <div style="background:#fff;border-radius:24px;padding:16px">
            <img src="${ASSETS}/qr.png?v=1" width="270" height="270" style="display:block">
          </div>
          <div style="font:700 28px ${term};letter-spacing:9px;color:${muted}">${T("scan_to_play")}</div>
          <div style="font:400 24px ${body};color:#5D6C80">${new Date().toLocaleDateString(S.lang === "th" ? "th-TH" : "en-US", { year: "numeric", month: "short", day: "numeric" })}</div>
        </div>
      </div>
    </div>`;
  }

  async function storyCanvas() {
    if (!window.html2canvas || !S.report) return null;
    const el = document.createElement("div");
    el.id = "story-card";
    el.innerHTML = storyHTML(S.report);
    document.body.appendChild(el);
    try {
      // auto-fit: measure the REAL rendered height — if content exceeds the frame
      // (long Thai names, any locale, any future edit), scale it down uniformly.
      const inner = el.querySelector(".sc-inner");
      if (inner) {
        const avail = inner.clientHeight;   // while height:100%
        const need = inner.scrollHeight;
        if (need > avail) {
          const k = avail / need;
          inner.style.height = "auto";
          inner.style.width = (100 / k) + "%";
          inner.style.transform = `scale(${k})`;
          inner.style.transformOrigin = "top left";
        }
      }
      return await html2canvas(el, {
        backgroundColor: "#0B1220", scale: 1, useCORS: true, logging: false,
        width: 1080, height: 1920, windowWidth: 1200, windowHeight: 2100,
      });
    } catch (e) { console.warn("[story] render failed:", e); return null; }
    finally { el.remove(); }
  }
  async function saveReportImage() {
    const c = await storyCanvas();
    if (!c) return;
    const a = document.createElement("a");
    a.href = c.toDataURL("image/png");
    a.download = "ai-detective-story.png";
    a.click();
  }
  async function shareReportImage() {
    const c = await storyCanvas();
    if (!c) return;
    c.toBlob((blob) => {
      if (!blob) return;
      const file = new File([blob], "ai-detective-story.png", { type: "image/png" });
      if (navigator.canShare && navigator.canShare({ files: [file] })) {
        navigator.share({ files: [file], title: T("title") }).catch(() => {});
      } else {
        const a = document.createElement("a");
        a.href = URL.createObjectURL(blob);
        a.download = file.name;
        a.click();
        URL.revokeObjectURL(a.href);
      }
    }, "image/png");
  }

  /* ═══════════════════ FINAL REPORT (reusable: live timeline + reload view) ═══════════════════ */
  function reportHTML() {
    return `<div class="card report-card">
      <div class="case-tag">${T("welcome_sub")}</div>
      <div class="report-head">
        <div class="diu-emblem diu-emblem--sm">${svgEmblem(56)}</div>
        <div>
          <div class="report-unit">${T("report_unit")}</div>
          <h2>${T("report_h")}</h2>
        </div>
      </div>
      <div class="report-status">${T("report_status")}</div>

      <div class="big-score" id="score">…</div>
      <div class="dp-rank" id="dp-rank"></div>
      <div class="streak-row" id="streak-row"></div>

      <h3 class="report-sec">${T("ach_h")}</h3>
      <div class="ach-row" id="ach-row"></div>

      <div id="prize-earned" style="display:none;margin:16px 0;padding:16px;background:rgba(229,185,92,.12);border:2px solid var(--gold);border-radius:14px;text-align:center">
        <div style="font-size:1.15rem;font-weight:800;color:var(--gold)">🎁 คุณได้รางวัล!</div>
        <div style="font-size:.9rem;color:var(--muted);margin-top:6px">คะแนนของคุณ ${''}ผ่านเกณฑ์รับรางวัล (3,700+ DP)</div>
        <div style="font-size:.85rem;color:var(--gold);margin-top:8px;font-weight:700">📍 ไปรับรางวัลได้ที่ booths ของเรา!</div>
        <div style="font-size:.78rem;color:var(--muted);margin-top:4px">Show this screen to claim your prize · แสดงหน้านี้เพื่อรับรางวัล</div>
      </div>

      <div class="report-qr">
        <div class="qr-pad"><img src="${ASSETS}/qr.png" alt="QR"></div>
        <span>${T("scan_to_play")}</span>
      </div>

      <div class="card-actions">
        <button class="jspsych-btn" id="card-save">${T("card_save")}</button>
        <button class="jspsych-btn jspsych-btn--secondary" id="card-share">${T("card_share")}</button>
      </div>
      <p class="report-links" style="margin-top:18px;font-size:1.15rem">
        <a class="plain" href="leaderboard.html?lang=${S.lang}">${T("see_board")}</a>
      </p></div>`;
  }

  async function fillReport(finalize) {
    const el = (id) => document.getElementById(id);
    if (finalize) {
      // mark session as finished (live run only — the reload view must NOT re-fire
      // this: it would overwrite finished_at and corrupt the play-time stat).
      // AWAITED so the score fetch below can never race the finished_at write.
      try { await postJSON(`${API}/finalize.php`, { session_id: S.session, action: "finish", viewport_end: viewportNow() }); } catch {}
    }
    let pct = 0;
    try {
      const sc = await (await fetch(`${API}/score.php?session_id=${S.session}`)).json();
      const total = sc && sc.total ? sc.total : 0;
      const correct = sc && sc.correct ? sc.correct : 0;
      pct = total ? Math.round((100 * correct) / total) : 0;
      const streakBonus = (sc && sc.streak_bonus) || 0;
      const highest = (sc && sc.highest_streak) || 0;
      const totalDP = correct * 100 + 530 + streakBonus;   // base + investigation (400) + mission (130)
      const rank = getRank(pct);
      const fmtDur = (ms) => {
        if (!ms || ms <= 0) return "—";
        const s = Math.round(ms / 1000);
        return Math.floor(s / 60) + ":" + String(s % 60).padStart(2, "0");
      };

      countUp(el("score"), pct, 1400);
      setTimeout(() => confettiBurst(), 1400);

      el("dp-rank").innerHTML = `
        <div class="dp-block">
          <span class="dp-value">${totalDP.toLocaleString()}</span>
          <span class="dp-label">${T("lbl_dp")}</span>
          <span class="dp-note">${fmt(T("dp_breakdown"), { c: correct, b: streakBonus })}</span>
        </div>
        <div class="dp-block time-block">
          <span class="dp-value">${fmtDur(sc.gameplay_ms ?? sc.duration_ms)}</span>
          <span class="dp-label">${T("lbl_total_time")}</span>
        </div>
        <div class="rank-block">
          ${gfx("detectivebadge.png", "gfx-file")}
          <span class="rank-stars">${"★".repeat(rank.num)}${"☆".repeat(5 - rank.num)}</span>
          <span class="rank-name">${T(rank.key)}</span>
          <span class="dp-label">${T("lbl_rank")}</span>
        </div>`;

      el("streak-row").innerHTML = `
        <div class="dp-block streak-block">
          <span class="dp-value streak">${highest}</span>
          <span class="dp-label">${T("streak_highest")}</span>
        </div>
        <div class="dp-block streak-block">
          <span class="dp-value streak">+${streakBonus.toLocaleString()}</span>
          <span class="dp-label">${T("streak_bonus_lbl")}</span>
        </div>`;

      const ach = (icon, key, on) => `<div class="ach ${on ? "" : "locked"}" title="${T(key + "_d")}">
          <div class="ach-icon">${on ? icon : "🔒"}</div>
          <div class="ach-name">${T(key)}</div>
        </div>`;
      const achData = [
        ["🗂️", "ach_first", !!(sc.r1 && sc.r1.total >= 12)],
        ["📁", "ach_second", !!(sc.r2 && sc.r2.total >= 24)],
        ["✅", "ach_closed", total >= 36],
        ["👁️", "ach_sharp", pct >= 85],
        ["🏆", "ach_perfect", total > 0 && correct === total],
      ];
      el("ach-row").innerHTML = achData.map(([i, k, on]) => ach(i, k, on)).join("");

      // prize callout: show if score ≥ 3,700 DP
      const prizeEl = el("prize-earned");
      if (prizeEl && totalDP >= 3700) prizeEl.style.display = "";
      S.report = {
        alias: S.alias, pct, dp: totalDP,
        rankNum: rank.num, rankName: T(rank.key),
        highest, streakBonus,
        ach: achData,
      };
    } catch (e) {
      el("dp-rank").innerHTML = `<p class="form-error" style="text-align:center">${T("prep_err")}</p>`;
    }
    el("card-save").onclick = () => saveReportImage();
    el("card-share").onclick = () => shareReportImage();
  }

  /* ═══════════════════ DIU VISUAL KIT (inline SVG — no external assets) ═══════════════════ */
  const ACCENT = "#4DA3FF", GOLD = "#E5B95C", LINE = "#2B3C52", SURF2 = "#17263A";

  function svgEmblem(s = 64) {
    return `<svg width="${s}" height="${s}" viewBox="0 0 64 64" fill="none" aria-hidden="true">
      <path d="M32 4 L56 12 V30 C56 46 46 56 32 60 C18 56 8 46 8 30 V12 Z" fill="rgba(77,163,255,.10)" stroke="${ACCENT}" stroke-width="2.5"/>
      <circle cx="27" cy="28" r="9" stroke="${ACCENT}" stroke-width="2.5"/>
      <path d="M34 35 L43 44" stroke="${ACCENT}" stroke-width="3.5" stroke-linecap="round"/>
      <path d="M23 15 h9 M23 19 h5" stroke="${GOLD}" stroke-width="2" stroke-linecap="round"/>
    </svg>`;
  }
  function svgFolder(s = 22, dim = false) {
    const c = dim ? "#5A6B80" : ACCENT, g = dim ? "#44546A" : GOLD;
    return `<svg width="${s}" height="${s}" viewBox="0 0 24 24" fill="none" aria-hidden="true">
      <path d="M3 6a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"
            fill="${dim ? "rgba(90,107,128,.12)" : "rgba(77,163,255,.16)"}" stroke="${c}" stroke-width="1.6"/>
      <path d="M7 12h10M7 15h7" stroke="${g}" stroke-width="1.5" stroke-linecap="round"/>
    </svg>`;
  }
  /* neutral silhouette face card — illustrative only, never a real stimulus, no detection cues */
  function svgFaceCard(hl = false) {
    const ring = hl ? ACCENT : LINE;
    return `<svg viewBox="0 0 100 100" class="face-fig" aria-hidden="true">
      <rect x="4" y="4" width="92" height="92" rx="12" fill="${SURF2}" stroke="${ring}" stroke-width="${hl ? 3 : 2}"/>
      <circle cx="50" cy="42" r="16" fill="${hl ? "rgba(77,163,255,.35)" : "#3A4C64"}"/>
      <path d="M22 88 C22 68 38 62 50 62 C62 62 78 68 78 88 Z" fill="${hl ? "rgba(77,163,255,.35)" : "#3A4C64"}"/>
      ${hl ? `<text x="50" y="47" text-anchor="middle" font-size="14" fill="#F4F7FB" font-weight="700">?</text>` : ""}
    </svg>`;
  }
  function howToPairHTML() {
    return `<div class="howto-fig">
      ${svgFaceCard(true)}${svgFaceCard(false)}
      <div class="howto-tap">👆</div>
    </div>`;
  }
  function howToSingleHTML() {
    return `<div class="howto-fig howto-fig--single">
      ${svgFaceCard(false)}
      <div class="howto-btns"><span class="mini-btn">${T("yes")}</span><span class="mini-btn mini-btn--real">${T("no")}</span></div>
    </div>`;
  }
  /* decorative PNG art (assets/gfx) — preloaded with the stimulus set */
  const gfx = (f, cls = "") => `<img class="gfx ${cls}" src="${ASSETS}/gfx/${f}" alt="">`;
  const GFX_FILES = ["detective.png", "detective2.png", "topsecretdocument.png", "file.png", "fingerprint.png", "detectivebadge.png"];

  /* step indicator: ● CASE 001 ──── ○ CASE 002 (or ✓ for done) — static, no animation */
  function stepIndicator(currentCase) {
    const done1 = currentCase === "case2_tag";
    const c1 = done1 ? "✓" : "●";
    const c1cls = done1 ? "si-done" : "si-active";
    const c2cls = done1 ? "si-active" : "si-idle";
    return `<div class="step-ind" aria-hidden="true">
      <span class="si ${c1cls}">${c1} CASE 001</span>
      <span class="si-line"></span>
      <span class="si ${c2cls}">● CASE 002</span>
    </div>`;
  }

  /* static trial header: step indicator + case tag + evidence counter + instant progress bar
     (no animation inside the RT window — width is set inline at trial start, CSS adds no
     transition; the DP value only changes at transition screens, never during trials) */
  function trialHeader(caseTag, n, total) {
    const pct = Math.max(0, Math.min(100, Math.round(100 * (n - 1) / total)));
    return `${stepIndicator(caseTag)}
      <div class="trial-top">
        <span class="case-mini">${caseTag}</span>
        ${SHOW_DP_MILESTONES ? `<span class="dp-chip">${T("dp_chip")} ${S.dpDisplay.toLocaleString()}</span>` : ``}
        <span class="ev-count">${fmt(T("evidence_n"), { n, total })}</span>
      </div>
      <div class="ev-bar" aria-hidden="true"><span style="width:${pct}%"></span></div>`;
  }
  function evidenceChips(count, label) {
    let chips = "";
    for (let i = 1; i <= count; i++) {
      chips += `<div class="ev-chip">${gfx("fingerprint.png", "gfx-chip")}<span>0${i}</span></div>`;
    }
    return `<div class="ev-chips-wrap"><div class="ev-chips-label">${svgFolder(16)} ${label}</div><div class="ev-chips">${chips}</div></div>`;
  }

  /* ═══════════════════ PERSISTENCE LAYER ═══════════════════ */
  async function postJSON(url, body, attempts = 3) {
    for (let i = 1; i <= attempts; i++) {
      try {
        const r = await fetch(url, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(body) });
        if (!r.ok) throw new Error("http " + r.status);
        return await r.json();
      } catch (e) { if (i === attempts) throw e; await new Promise(r => setTimeout(r, 700 * i)); }
    }
  }
  const outbox = () => { try { return JSON.parse(localStorage.getItem(outboxKey) || "[]"); } catch { return []; } };
  const outboxSave = (q) => localStorage.setItem(outboxKey, JSON.stringify(q.slice(-200)));
  async function flushOutbox() {
    const rest = [];
    for (const item of outbox()) { try { await postJSON(`${API}/trial.php`, item.body); } catch { rest.push(item); } }
    outboxSave(rest);
  }
  async function saveTrial(payload) {
    try { return await postJSON(`${API}/trial.php`, payload); }
    catch { outboxSave([...outbox(), { body: payload }]); return null; }
  }

  /* ═══════════════════ SESSION CONTEXT ═══════════════════ */
  const saveCtx = () => localStorage.setItem(ctxKey, JSON.stringify({ sid: S.session, lang: S.lang, birth_year: S.birth_year, gender: S.gender, alias: S.alias }));
  const loadCtx = () => { try { return JSON.parse(localStorage.getItem(ctxKey) || "null"); } catch { return null; } };
  const clearCtx = () => localStorage.removeItem(ctxKey);

  /* ═══════════════════ BACKGROUND PRELOADER ═══════════════════ */
  function startBgPreload(plan) {
    const files = [
      ...plan.practice.flatMap(p => p.pair ? [p.pair.ai.file, p.pair.real.file] : [p.single.file]),
      ...plan.round1.flatMap(t => [t.ai.file, t.real.file]),
      ...plan.round2.map(t => t.file),
      ...GFX_FILES.map(f => `${ASSETS}/gfx/${f}`),
    ].map(f => f.startsWith(ASSETS) ? f : img(f));
    S.bgLoad = Promise.all(files.map(src => new Promise(res => {
      const im = new Image(); im.onload = im.onerror = () => res(); im.src = src;
    })));
  }

  /* ═══════════════════ HELPERS ═══════════════════ */
  const img = (f) => `${ASSETS}/${f}`;
  const rtTag = {
    get() { return (document.cookie.match(/aidtect_rt=(\w+)/) || [])[1] || ""; },
    ensure() { if (!this.get()) { const v = Math.random().toString(36).slice(2, 10); document.cookie = `aidtect_rt=${v};max-age=7776000;path=/;SameSite=Lax`; } return this.get(); },
  };
  const scrollTop = () => window.scrollTo({ top: 0 });
  const trialMode = (on) => document.body.classList.toggle("trial-mode", on);
  const removeQuitBtn = () => { document.getElementById("quit-btn")?.remove(); };
  const showQuit = () => {
    trialMode(true); scrollTop();
    if (document.getElementById("quit-btn")) return;
    const b = document.createElement("button");
    b.id = "quit-btn"; b.textContent = T("quit_btn");
    b.onclick = () => { S.quitRequest = true; SoundFX.play("stamp"); S.jp?.finishTrial({ quit_interrupt: true }); };
    document.body.appendChild(b);
  };
  const hideQuit = () => { document.getElementById("quit-btn")?.remove(); trialMode(false); };

  async function quitFlow() {
    hideQuit(); await flushOutbox(); clearCtx();

    // Step 1: consent question
    gameRoot.innerHTML = `<div class="jspsych-content"><div class="card"><div class="case-tag">${T("title")}</div>
      <h2>${T("quit_debrief")}</h2><p>${T("consent_q")}</p><p class="hint">${T("consent_what")}</p>
      <div><button class="jspsych-btn" id="c-yes">${T("consent_yes")}</button>
      <button class="jspsych-btn jspsych-btn--secondary" id="c-no">${T("consent_no")}</button></div></div></div>`;

    // thanks card → auto-redirect to the leaderboard
    // (the background survey is NOT shown on the quit path — completers only)
    const thanksAndGo = () => {
      gameRoot.innerHTML = `<div class="jspsych-content"><div class="card" style="text-align:center">
        <h2>🕵️ ${T("quit_thanks")}</h2>
        <p class="hint">${T("going_board")}</p>
        </div></div>`;
      scrollTop();
      setTimeout(() => { location.href = `leaderboard.html?lang=${S.lang}`; }, 1600);
    };

    const finalize = async (consentVal) => {
      try {
        await postJSON(`${API}/finalize.php`, { session_id: S.session, action: "consent", consent: consentVal });
        await postJSON(`${API}/finalize.php`, { session_id: S.session, action: "quit", viewport_end: viewportNow() });
      } catch {}
      thanksAndGo();
    };

    // consent → (saved server-side) → leaderboard
    document.getElementById("c-yes").onclick = () => finalize(1);
    document.getElementById("c-no").onclick = () => finalize(0);
  }

  /* LINE in-app browser hint: the game works in webviews, but external browsers
     are smoother (share/download). Dismissible; offers link copy. */
  function lineHint() {
    if (!/Line\//i.test(navigator.userAgent) || document.getElementById("line-hint")) return;
    const el = document.createElement("div");
    el.id = "line-hint";
    const txt = document.createElement("span");
    txt.textContent = "⚠️ " + T("line_hint");
    const copy = document.createElement("button");
    copy.textContent = T("line_copy");
    copy.onclick = async () => {
      try { await navigator.clipboard.writeText(location.href); copy.textContent = T("line_copied"); } catch {}
    };
    const x = document.createElement("button");
    x.textContent = "✕"; x.className = "line-x";
    x.onclick = () => el.remove();
    el.append(txt, copy, x);
    document.body.appendChild(el);
  }


  /* ═══════════════════ STARTUP ═══════════════════ */
  async function startup() {
    await flushOutbox();
    setupAudioToggles();
    // audio unlock on the FIRST user tap (mobile autoplay rules) — one-time
    const unlockAudio = () => { SoundFX.init(); MusicFX.unlock(); document.removeEventListener("click", unlockAudio); };
    document.addEventListener("click", unlockAudio);
    const ctx = loadCtx();
    const last = loadLast();
    if (!ctx || !ctx.sid) {
      // finished the mission on an earlier visit → offer the saved report
      if (last && last.sid) {
        let stl = null;
        try { stl = await (await fetch(`${API}/state.php?session_id=${last.sid}`)).json(); } catch { stl = null; }
        if (stl && stl.ok && stl.completed) {
          setLang(last.lang || "en");
          S.session = last.sid; S.alias = last.alias || "";
          return playedScreen();
        }
      }
      return stage1();
    }
    let st = null;
    try { st = await (await fetch(`${API}/state.php?session_id=${ctx.sid}`)).json(); } catch { st = null; }
    if (!st || !st.ok) { clearCtx(); return stage1(); }
    setLang(ctx.lang || "en");
    S.session = ctx.sid; S.birth_year = ctx.birth_year; S.gender = ctx.gender || ""; S.alias = ctx.alias || "";
    if (st.completed) return playedScreen();
    S.plan = st.plan;
    startBgPreload(S.plan);
    resumeScreen(st.saved);
  }

  function fullScreenCard(inner) {
    gameRoot.innerHTML = `<div class="jspsych-content">${inner}</div>`;
    scrollTop();
    return gameRoot;
  }

  function playedScreen() {
    const root = fullScreenCard(`<div class="card"><div class="case-tag">${T("title")}</div>
      <h2>${T("played_h")}</h2><p>${T("played_sub")}</p>
      <div class="card-actions" style="justify-content:center">
        <button class="jspsych-btn" id="view-report">${T("view_report")}</button>
      </div>
      <p style="margin-top:10px"><a class="plain" href="leaderboard.html?lang=${S.lang}">${T("see_board")}</a></p></div>`);
    root.querySelector("#view-report").onclick = () => {
      // read-only re-render of the saved report (never re-fires finalize — that
      // would overwrite finished_at and corrupt the play-time stat)
      fullScreenCard(reportHTML());
      scrollTop();
      SoundFX.play("fanfare");
      MusicFX.play("complete", { loop: true });
      fillReport(false);
    };
  }

  function resumeScreen(saved) {
    const root = fullScreenCard(`<div class="card"><div class="case-tag">${T("title")}</div>
      <h2>${T("resume_h")}</h2><p>${T("resume_sub")}</p>
      <button class="jspsych-btn" id="cont">${T("resume_continue")}</button>
      <button class="jspsych-btn jspsych-btn--secondary" id="fresh">${T("resume_fresh")}</button></div>`);
    root.querySelector("#cont").onclick = () => stage2(saved);
    root.querySelector("#fresh").onclick = () => { clearCtx(); location.reload(); };
  }

  /* ═══════════════════ STAGE 1 (signup) ═══════════════════ */
  function stage1() {
    const jsPsych = initFn();
    S.jp = jsPsych;
    const langTrial = {
      type: jsPsychHtmlButtonResponse,
      stimulus: () => `<img class="welcome-hero" src="${ASSETS}/gfx/detective.png" alt="">
        <h2>${STRINGS.en.lang_pick}</h2><h2>${STRINGS.th.lang_pick}</h2>`,
      choices: ["English", "ไทย"],
      on_finish: (d) => { setLang(d.response === 0 ? "en" : "th"); },
    };
    const welcome = {
      type: jsPsychHtmlButtonResponse,
      stimulus: () => `<div class="welcome">
        <img class="welcome-hero" src="${ASSETS}/gfx/detective2.png" alt="">
        <h1 class="welcome-title">${T("title")}</h1>
        <div class="diu-sub">${T("welcome_sub")}</div>
        <div class="welcome-rule"></div>
        <p class="welcome-p">${T("welcome_p1")}</p>
        <p class="welcome-p">${T("welcome_p2")}</p>
        <p class="welcome-p">${T("welcome_p3")}</p>
        <p class="welcome-ready">${T("welcome_ready")}</p>
      </div>`,
      choices: [() => T("start_mission")],
      on_load: () => { scrollTop(); SoundFX.play("whoosh"); MusicFX.play("bg"); lineHint(); },
    };
    const briefing = {
      type: jsPsychHtmlButtonResponse,
      stimulus: () => `<div class="card briefing-card">
        <div class="case-tag">${T("welcome_sub")}</div>
        ${gfx("topsecretdocument.png", "gfx-doc")}
        <h2>${T("briefing_h")}</h2>
        <p>${T("briefing_welcome")}</p>
        <div class="howto">
          <div class="howto-block">
            <div class="howto-head"><span class="howto-num">01</span>${T("briefing_inv1_h")}</div>
            ${howToPairHTML()}
            <div class="howto-cap">${T("how_pair")}</div>
            <p class="howto-p">${T("briefing_inv1_p")}</p>
          </div>
          <div class="howto-block">
            <div class="howto-head"><span class="howto-num">02</span>${T("briefing_inv2_h")}</div>
            ${howToSingleHTML()}
            <div class="howto-cap">${T("how_single")}</div>
            <p class="howto-p">${T("briefing_inv2_p")}</p>
          </div>
        </div>
        <div class="dp-rules">
          <div class="dp-rules-h">${T("dp_rules_h")}</div>
          <ul>
            <li><b>+100</b><span>${T("dp_rules_1")}</span></li>
            <li><b>+50</b><span>${T("dp_rules_2")}</span></li>
            <li><b>+100</b><span>${T("dp_rules_5")}</span></li>
            <li><b>+200</b><span>${T("dp_rules_3")}</span></li>
            <li><b>+300</b><span>${T("dp_rules_4")}</span></li>
          </ul>
        </div>
        <p class="hint">${T("briefing_note")}</p>
      </div>`,
      choices: [() => T("understood")],
      on_load: () => { scrollTop(); SoundFX.play("typewriter"); },
    };
    const years = [];
    // cohorts under study: Gen X (1965) → Gen Z (2012) — no "other" range
    for (let y = 2012; y >= 1965; y--) years.push(`<option value="${y}">${S.lang === "th" ? (y + 543) + " (ค.ศ. " + y + ")" : y}</option>`);
    const demographics = {
      type: jsPsychSurveyHtmlForm,
      button_label: () => T("continue"),
      html: () => `<div class="card"><div class="case-tag">${T("title")}</div><h2>${T("demo_h")}</h2>
        <p><label>${T("yob")}<br><select name="yob" required><option value="">${T("select")}</option>${years.join("")}</select></label></p>
        <p><label>${T("gender_q")}<br><select name="gender" required><option value="">${T("select")}</option>
          <option value="Female">${T("gender_f")}</option>
          <option value="Male">${T("gender_m")}</option>
          <option value="Non-binary">${T("gender_nb")}</option></select></label></p>
        <p><label>${T("alias_label")}<br>
          <input type="text" name="alias" required maxlength="16" autocomplete="off" spellcheck="false"
                 pattern="[\\w\\u0E00-\\u0E7F ]{3,16}" title="${T("alias_err")}"></label></p>
        <p class="form-status busy" id="alias-status"></p></div>`,
      on_load: () => {
        const input = document.querySelector('input[name="alias"]');
        const status = document.getElementById("alias-status");
        const submitBtn = document.querySelector("#jspsych-survey-html-form button[type=submit], #jspsych-survey-html-form .jspsych-btn, .jspsych-content button.jspsych-btn");
        const lock = (on) => { if (submitBtn) { submitBtn.disabled = on; submitBtn.style.opacity = on ? .4 : ""; } };
        const setStatus = (cls, key, force) => {
          status.className = "form-status " + cls;
          status.textContent = (force || input.value.trim()) ? T(key) : "";
        };
        lock(true);   // start locked — no valid alias yet
        let aliasOk = false;   // safety net for Enter key / form submit
        const form = document.getElementById("jspsych-survey-html-form");
        if (form) form.addEventListener("submit", (ev) => { if (!aliasOk) { ev.preventDefault(); return false; } });
        let timer = null;
        input?.addEventListener("input", () => {
          clearTimeout(timer);
          const v = input.value.trim();
          aliasOk = false;
          if (!/^[\w\u0E00-\u0E7F ]{3,16}$/.test(v)) { setStatus("err", "alias_err", !!v); lock(true); return; }
          setStatus("busy", "alias_checking", true); lock(true);
          timer = setTimeout(async () => {
            try {
              const r = await (await fetch(`${API}/check-alias.php?alias=${encodeURIComponent(v)}`, { cache: "no-store" })).json();
              if (r && r.available) { setStatus("ok", "alias_ok", true); lock(false); aliasOk = true; }
              else { setStatus("err", "alias_taken", true); lock(true); }
            } catch { status.textContent = ""; lock(false); aliasOk = true; }  // offline: don't block
          }, 400);
        });
      },
      on_finish: (d) => {
        S.birth_year = Number(d.response.yob);
        S.gender = d.response.gender || "";
        S.alias = (d.response.alias || "").trim();
      },
    };
    jsPsych.run([langTrial, welcome, briefing, demographics]).then(() => { if (!S.quitRequest) prepareScreen(); });
  }

  // ── player context: device class + dynamic viewport (schema v2) ──
  const deviceType = () => {
    const ua = navigator.userAgent, touch = navigator.maxTouchPoints > 1;
    const smallSide = Math.min(screen.width, screen.height);
    if (/iPad|Tablet/.test(ua)) return "tablet";
    if (/Macintosh/.test(ua)) return touch ? "tablet" : "computer"; // iPadOS 13+ masquerades as Mac
    if (/Mobi|iPhone|iPod/.test(ua)) return smallSide >= 768 ? "tablet" : "phone";
    return "computer";
  };
  const viewportNow = () => `${window.innerWidth}x${window.innerHeight}@${window.devicePixelRatio || 1}`;

  async function prepareScreen() {
    const render = (html) => { gameRoot.innerHTML = `<div class="jspsych-content">${html}</div>`; scrollTop(); };
    render(`<div class="card"><h2>${T("loading")}</h2><p class="hint">${T("prep_sub")}</p></div>`);
    try {
      const res = await postJSON(`${API}/session.php`, {
        lang: S.lang, birth_year: S.birth_year, gender: S.gender, alias: S.alias,
        device: navigator.userAgent.slice(0, 250), screen: `${screen.width}x${screen.height}`,
        device_type: deviceType(), viewport_start: viewportNow(),
        repeat_tag: rtTag.ensure(),
      });
      if (res && res.ok) {
        S.session = res.session_id; S.plan = res.plan;
        startBgPreload(S.plan); saveCtx(); saveLast();
        stage2({ practice: [], r1: [], r2: [] });
        return;
      }
      if (res && res.error === "alias_taken") return renameScreen(render);
      if (res && res.error === "already_played") return playedScreen();
      throw new Error("bootstrap failed");
    } catch (e) {
      render(`<div class="card"><h2>${T("prep_err")}</h2><p class="hint">${T("prep_retry")}</p>
        <button class="jspsych-btn" id="prep-retry">${T("retry")}</button></div>`);
      document.getElementById("prep-retry").onclick = prepareScreen;
    }
  }

  function renameScreen(render) {
    render(`<div class="card"><h2>${T("alias_h")}</h2><p>${T("alias_taken")}</p>
      <p><label>${T("alias_label")}<br><input type="text" id="rename" maxlength="16" value="${S.alias}"></label></p>
      <p class="form-status busy" id="rename-status"></p>
      <button class="jspsych-btn" id="rename-go">${T("continue")}</button></div>`);
    const input = document.getElementById("rename");
    input.focus();
    const status = document.getElementById("rename-status");
    const goBtn = document.getElementById("rename-go");
    const lock = (on) => { goBtn.disabled = on; goBtn.style.opacity = on ? .4 : ""; };
    const setStatus = (cls, key) => { status.className = "form-status " + cls; status.textContent = T(key); };
    lock(true);   // start locked
    input.addEventListener("input", () => {
      const v = input.value.trim();
      if (!/^[\w\u0E00-\u0E7F ]{3,16}$/.test(v)) { setStatus("err", "alias_err"); lock(true); return; }
      setStatus("busy", "alias_checking"); lock(true);
      clearTimeout(input._t);
      input._t = setTimeout(async () => {
        try {
          const r = await (await fetch(`${API}/check-alias.php?alias=${encodeURIComponent(v)}`, { cache: "no-store" })).json();
          if (r.available) { setStatus("ok", "alias_ok"); lock(false); }
          else { setStatus("err", "alias_taken"); lock(true); }
        } catch { lock(false); }
      }, 400);
    });
    // check the pre-filled value immediately
    input.dispatchEvent(new Event("input"));
    goBtn.onclick = async () => { S.alias = input.value.trim(); prepareScreen(); };
  }

  /* ═══════════════════ STAGE 2 (game) ═══════════════════ */
  function stage2(saved) {
    const done = { practice: new Set(saved.practice || []), r1: new Set(saved.r1 || []), r2: new Set(saved.r2 || []) };
    const jsPsych = initFn();
    S.jp = jsPsych;
    const timeline = [];
    const plan = S.plan;
    const GAP = 500; // post-trial gap for stamp display
    // resume-safe progress tracking for investigation completion screens
    const r1Done0 = done.r1.size, r2Done0 = done.r2.size;
    let r1Played = 0, r2Played = 0;

    const quitConfirmNode = () => ({
      timeline: [{
        type: jsPsychHtmlButtonResponse,
        stimulus: () => `<div class="card"><h2>${T("quit_h")}</h2><p>${T("quit_p")}</p></div>`,
        choices: [() => T("quit_no"), () => T("quit_yes")],
        on_finish: (d) => {
          if (d.response === 1) {
            jsPsych.endExperiment();   // end timeline (no message — quitFlow renders the exit UI)
            quitFlow();
          }
          else { S.quitRequest = false; S.retryTrial = true; }
        },
      }],
      conditional_function: () => S.quitRequest === true,
    });

    // [trial + quit-confirm] loop node — if the player tapped QUIT on a trial but chose
    // CONTINUE, the SAME trial is re-presented (fresh RT, nothing skipped, nothing
    // double-saved: the interrupted attempt was never recorded).
    const withQuitGuard = (trialNode) => ({
      timeline: [trialNode, quitConfirmNode()],
      loop_function: () => {
        if (S.retryTrial) { S.retryTrial = false; return true; }
        return false;
      },
    });

    // ── training ──
    if (done.practice.size < 2) {
      timeline.push({
        type: jsPsychHtmlButtonResponse,
        stimulus: () => `<div class="card">
          <div class="case-tag">${T("welcome_sub")}</div>
          <div class="classified-stamp">TRAINING</div>
          <h2>${T("brief_h")}</h2><p>${T("brief_p")}</p>
          <div class="howto howto--compact">
            <div class="howto-block">${howToPairHTML()}<div class="howto-cap">${T("how_pair")}</div></div>
            <div class="howto-block">${howToSingleHTML()}<div class="howto-cap">${T("how_single")}</div></div>
          </div>
        </div>`,
        choices: [() => T("practice_go")],
        on_load: () => { scrollTop(); SoundFX.play("typewriter"); },  // music continues (auto-ducks on trials)
      });
      const pPair = plan.practice.find(x => x.pair).pair;
      const pSingle = plan.practice.find(x => x.single).single;
      if (!done.practice.has(1)) timeline.push({
        type: jsPsychHtmlButtonResponse,
        stim: true,
        stimulus: () => `<div class="trial-top"><span class="case-mini">${T("brief_h")}</span></div>
          <div class="q-line">${T("q_which")}</div>`,
        choices: pPair.ai_side === "left" ? [img(pPair.ai.file), img(pPair.real.file)] : [img(pPair.real.file), img(pPair.ai.file)],
        button_html: (src) => `<button class="pair-btn"><img src="${src}" alt="face"></button>`,
        on_load: () => { scrollTop(); },
        on_finish: (d) => {
          SoundFX.play("shutter");
          checkedSlide(d.response);
          const chosen = pPair.ai_side === "left" ? (d.response === 0 ? pPair.ai.id : pPair.real.id) : (d.response === 0 ? pPair.real.id : pPair.ai.id);
          saveTrial({ session_id: S.session, round: "practice", trial_index: 1, image_id: chosen, rt_ms: Math.round(d.rt) });
        },
        post_trial_gap: GAP,
      });
      if (!done.practice.has(2)) timeline.push({
        type: jsPsychHtmlButtonResponse,
        stim: true,
        stimulus: () => `<div class="trial-top"><span class="case-mini">${T("brief_h")}</span></div>
          <div class="q-line">${T("q_is_ai")}</div><img class="stim-single" src="${img(pSingle.file)}">`,
        choices: [() => T("yes"), () => T("no")],
        on_load: () => { scrollTop(); },
        on_finish: (d) => {
          SoundFX.play("shutter");
          stampOverlay(d.response === 0 ? "ai" : "real");
          saveTrial({ session_id: S.session, round: "practice", trial_index: 2, image_id: pSingle.id,
                      response: d.response === 0 ? 1 : 0, rt_ms: Math.round(d.rt) });
        },
        post_trial_gap: GAP,
      });
    }

    // ── Investigation 01 intro — CASE FILE 001 ──
    const caseIntro = (tagKey, subKey, pKey, fresh) => ({
      type: jsPsychHtmlButtonResponse,
      stimulus: () => `<div class="card case-intro">
        <div class="case-tag">${T("welcome_sub")}</div>
        <div class="case-file-head">
          <span class="case-folder">${gfx("file.png", "gfx-file")}</span>
          <div>
            <h2>${T(tagKey)}</h2>
            <div class="case-sub">${T(subKey)}</div>
          </div>
        </div>
        <div class="classified-stamp">EVIDENCE</div>
        <p>${T(pKey)}</p>
        <div class="howto-mini">${tagKey === "case1_tag" ? howToPairHTML() : howToSingleHTML()}</div>
        <p class="hint">${T("practice_done_p")}</p>
      </div>`,
      choices: [() => T("begin_inv")],
      on_load: () => { scrollTop(); if (fresh) { SoundFX.play("whoosh"); setTimeout(() => SoundFX.play("typewriter"), 300); } },
    });
    if (done.r1.size === 0) timeline.push(caseIntro("case1_tag", "case1_sub", "case1_p", true));
    if (done.r1.size > 0 && done.r1.size < 12 && done.practice.size === 2) timeline.push(caseIntro("case1_tag", "case1_sub", "case1_p", false));

    // ── preload gate ──
    const files = [
      ...plan.practice.flatMap(p => p.pair ? [p.pair.ai.file, p.pair.real.file] : [p.single.file]),
      ...plan.round1.flatMap(t => [t.ai.file, t.real.file]),
      ...plan.round2.map(t => t.file),
      ...GFX_FILES.map(f => `${ASSETS}/gfx/${f}`),
    ].map(f => f.startsWith(ASSETS) ? f : img(f));
    if (S.bgLoad) S.bgLoad.then(() => { S.bgDone = true; });
    timeline.push({
      timeline: [{
        type: jsPsychPreload, images: files, show_progress_bar: true,
        message: () => `<div class="card"><h2>${T("loading")}</h2><p class="hint">${fmt(T("loading_sub"), { n: files.length })}</p></div>`,
        error_message: () => `<p>${T("save_retry")}</p>`,
      }],
      conditional_function: () => !S.bgDone,
    });

    // ── Investigation 01: 12 × 2AFC ──
    plan.round1.forEach((t, i) => {
      if (done.r1.has(i + 1)) return;
      const ms = milestoneAt(i + 1, 12);
      timeline.push(withQuitGuard({
        type: jsPsychHtmlButtonResponse,
        stim: true,
        stimulus: () => `${trialHeader(T("case1_tag"), i + 1, 12)}
                         <div class="q-line">${T("q_which")}</div>`,
        choices: t.ai_side === "left" ? [img(t.ai.file), img(t.real.file)] : [img(t.real.file), img(t.ai.file)],
        button_html: (src) => `<button class="pair-btn"><img src="${src}" alt="face"></button>`,
        on_load: showQuit,
        on_finish: (d) => {
          removeQuitBtn();
          if (S.quitRequest) return;
          r1Played++;
          SoundFX.play("shutter");
          checkedSlide(d.response);   // ✓ CHECKED + paper slide — post-response, no correctness info
          const chosen = t.ai_side === "left"
            ? (d.response === 0 ? t.ai.id : t.real.id) : (d.response === 0 ? t.real.id : t.ai.id);
          saveTrial({ session_id: S.session, round: "1", trial_index: i + 1, image_id: chosen, rt_ms: Math.round(d.rt) })
            .then((r) => { if (r && r.streak_ms) streakToast(r.streak_ms); });
          if (ms) milestoneToast(ms);   // progress toast — post-response only
        },
        post_trial_gap: ms ? 2100 : GAP,   // room for the toast before the next stimulus
      }));
    });

    // ── Investigation 01 completed (resume-safe: shows once, before any R2 trial) ──
    timeline.push({
      timeline: [{
        type: jsPsychHtmlButtonResponse,
        stimulus: () => `<div class="card case-intro">
          <div class="case-tag">${T("welcome_sub")}</div>
          <div class="done-banner">
            <div class="done-check">✓</div>
            <h2>${T("inv1_done_h")}</h2>
          </div>
          <p>${T("inv1_done_p1")}</p>
          ${evidenceChips(4, T("evidence_collected"))}
          <div class="dp-block ms-dp" id="ms1-dp"><span class="dp-value">…</span><span class="dp-label">${T("lbl_round_dp")}</span></div>
          <div class="next-case-callout">
            <b>🚨 ${T("case2_tag")}</b>
            <span>${T("inv1_done_p2")}</span>
          </div>
          <p class="enc-line">${T("enc_half")}</p>
        </div>`,
        choices: [() => T("next_case")],
        on_load: () => {
          scrollTop(); SoundFX.play("stamp"); confettiBurst(1400);
          (async () => {
            try {
              const sc = await (await fetch(`${API}/score.php?session_id=${S.session}`)).json();
              const r1 = (sc && sc.r1) || { correct: 0, streak_bonus: 0 };
              S.dpDisplay = r1.correct * 100 + r1.streak_bonus + 200;  // subtotal after Inv 01              const v = document.querySelector("#ms1-dp .dp-value");
              if (v) v.textContent = S.dpDisplay.toLocaleString();
            } catch {}
          })();
        },
      }],
      conditional_function: () => (r1Done0 + r1Played) >= 12 && done.r2.size === 0,
    });

    // ── Investigation 02 intro — CASE FILE 002 ──
    if (done.r2.size === 0) timeline.push(caseIntro("case2_tag", "case2_sub", "case2_p", true));

    // ── Investigation 02: 24 × AI/Real ──
    plan.round2.forEach((t, i) => {
      if (done.r2.has(i + 1)) return;
      const ms = milestoneAt(i + 1, 24);
      timeline.push(withQuitGuard({
        type: jsPsychHtmlButtonResponse,
        stim: true,
        stimulus: () => `${trialHeader(T("case2_tag"), i + 1, 24)}
                         <div class="q-line">${T("q_is_ai")}</div>
                         <img class="stim-single" src="${img(t.file)}">`,
        choices: [() => T("yes"), () => T("no")],
        on_load: showQuit,
        on_finish: (d) => {
          removeQuitBtn();
          if (S.quitRequest) return;
          r2Played++;
          SoundFX.play("shutter");
          stampOverlay(d.response === 0 ? "ai" : "real");
          saveTrial({ session_id: S.session, round: "2", trial_index: i + 1, image_id: t.id,
                      response: d.response === 0 ? 1 : 0, rt_ms: Math.round(d.rt) })
            .then((r) => { if (r && r.streak_ms) streakToast(r.streak_ms); });
          if (ms) milestoneToast(ms);
        },
        post_trial_gap: ms ? 2100 : GAP,
      }));
    });

    // ── CASE CLOSED (both investigations done; report follows consent/survey/prize) ──
    timeline.push({
      timeline: [{
        type: jsPsychHtmlButtonResponse,
        stimulus: () => `<div class="card case-intro">
          <div class="case-tag">${T("welcome_sub")}</div>
          <div class="done-head">
            <span class="case-folder stamp-wrap">${gfx("file.png", "gfx-badge")}<span class="stamp-close">CLOSED</span></span>
            <div><h2>${T("case_closed_h")}</h2></div>
          </div>
          <div class="ms100-banner">
            <b>${T("ach100")}</b>
            <span>${T("ach100_m")}</span>
          </div>
          <p>${T("case_closed_p")}</p>
          ${evidenceChips(8, T("evidence_collected"))}
          <div class="dp-block ms-dp" id="ms2-dp"><span class="dp-value">…</span><span class="dp-label">${T("lbl_round_dp")}</span></div>
        </div>`,
        choices: [() => T("case_closed_btn")],
        on_load: () => {
          scrollTop(); SoundFX.play("whoosh");
          (async () => {
            try {
              const sc = await (await fetch(`${API}/score.php?session_id=${S.session}`)).json();
              const r2 = (sc && sc.r2) || { correct: 0, streak_bonus: 0 };
              S.dpDisplay = r2.correct * 100 + r2.streak_bonus + 200;   // THIS ROUND only              const v = document.querySelector("#ms2-dp .dp-value");
              if (v) v.textContent = S.dpDisplay.toLocaleString();
            } catch {}
          })();
        },
      }],
      conditional_function: () => (r2Done0 + r2Played) >= 24,
    });

    // ── consent ── (FIRST: ask before showing results)
    timeline.push({
      type: jsPsychHtmlButtonResponse,
      stimulus: () => `<div class="card"><h2>${T("consent_h")}</h2><p>${T("consent_q")}</p>
        <p class="hint">${T("consent_what")}</p></div>`,
      choices: [() => T("consent_yes"), () => T("consent_no")],
      on_load: scrollTop,
      on_finish: (d) => {
        S.consentVal = d.response === 0 ? 1 : 0;
        postJSON(`${API}/finalize.php`, { session_id: S.session, action: "consent", consent: S.consentVal }).catch(() => {});
      },
    });

    // ── survey v3 (consented only): tappable option buttons — no dropdowns.
    //    Follow-up frequency questions appear only when the parent = Yes.
    //    Data mapping identical to v2 (f1..f8 on the session row). ──
    const surveyAns = {};
    const svNode = (id, qNum, optsKey, valFn, parent = null, isLast = false) => ({
      timeline: [{
        type: jsPsychHtmlButtonResponse,
        stimulus: () => `<div class="card survey-card">
          <div class="case-tag">${T("welcome_sub")}</div>
          <h2>${T("survey_h")}</h2>
          ${qNum ? `<div class="sv-progress">${fmt(T("survey_q_n"), { n: qNum })}</div>` : ""}
          <p class="sv-q">${T(id)}</p>
        </div>`,
        choices: () => T(optsKey).map((label) => label),
        button_html: (label) => `<button class="jspsych-btn sv-btn">${label}</button>`,
        on_load: scrollTop,
        on_finish: (d) => {
          surveyAns[id] = valFn(d.response);
          if (isLast) {
            postJSON(`${API}/finalize.php`, { session_id: S.session, action: "survey",
              f1: surveyAns.q1 ?? null, f2: surveyAns.q2 ?? null, f3: surveyAns.q3 ?? null,
              f4: surveyAns.q4 ?? null, f5: surveyAns.q5 ?? null, f6: surveyAns.q6 ?? null,
              f7: surveyAns.q7 ?? null, f8: surveyAns.q8 ?? null }).catch(() => {});
          }
        },
      }],
      conditional_function: () => S.consentVal === 1 && (!parent || surveyAns[parent] === 1),
    });
    timeline.push(svNode("q1", 1, "opt_ever", (i) => (i === 0 ? 1 : 0)));
    timeline.push(svNode("q2", null, "opt_freq5", (i) => i, "q1"));
    timeline.push(svNode("q3", 2, "opt_ever", (i) => (i === 0 ? 1 : 0)));
    timeline.push(svNode("q4", null, "opt_freq5", (i) => i, "q3"));
    timeline.push(svNode("q5", 3, "opt_is", (i) => (i === 0 ? 1 : 0)));
    timeline.push(svNode("q6", 4, "opt_ever", (i) => (i === 0 ? 1 : 0)));
    timeline.push(svNode("q7", null, "opt_freq5", (i) => i, "q6"));
    timeline.push(svNode("q8", 5, "opt_fam5", (i) => i + 1, null, true));

    // ── prize ── (before score card — score card is the final reward)
    // SHOW_PRIZE = false: prize screens are hidden (set true to re-enable)
    const SHOW_PRIZE = false;
    timeline.push({
      timeline: [{
        type: jsPsychHtmlButtonResponse,
        stimulus: () => `<div class="card"><div class="case-tag">${T("title")}</div>
          <h2>${T("prize_h")}</h2><p>${T("prize_sub")}</p>
          <p class="hint">${fmt(T("prize_alias_note"), { a: S.alias })}</p></div>`,
        choices: [() => T("prize_join"), () => T("prize_skip")],
        on_load: scrollTop,
        on_finish: (d) => { S.prizeJoin = d.response === 0; },
      }],
      conditional_function: () => SHOW_PRIZE === true,
    });
    timeline.push({
      timeline: [{
        type: jsPsychSurveyHtmlForm,
        button_label: () => T("prize_join"),
        html: () => `<div class="card"><h2>${T("prize_h")}</h2>
          <p class="hint">${fmt(T("prize_alias_note"), { a: S.alias })}</p>
          <p><label>${T("prize_contact")}<br><input type="text" name="contact" required maxlength="250"></label></p>
          <div style="text-align:center;margin-top:10px">
            <button class="jspsych-btn jspsych-btn--secondary" id="prize-back" type="button">← ${T("prize_skip")}</button>
          </div></div>`,
        on_load: () => {
          document.getElementById("prize-back").onclick = () => {
            S.prizeJoin = false;
            S.jp?.finishTrial();
          };
        },
        on_finish: async (d) => {
          if (!S.prizeJoin) return;
          try { await postJSON(`${API}/contact.php`, { alias: S.alias, contact: (d.response.contact || "").trim() }); } catch {}
        },
      }],
      conditional_function: () => S.prizeJoin === true,
    });

    // ── FINAL INVESTIGATION REPORT — the reward moment (every number comes from the server) ──
    timeline.push({
      type: jsPsychHtmlButtonResponse,
      stimulus: reportHTML,
      choices: [() => T("continue")],
      on_load: async () => {
        scrollTop();
        SoundFX.play("fanfare");
        MusicFX.play("complete", { loop: true });   // loops until the player continues
        await fillReport(true);
      },
      on_finish: async () => {
        await flushOutbox();
        clearCtx();
        location.href = `leaderboard.html?lang=${S.lang}`;   // straight to the board
      },
    });

    jsPsych.run(timeline).then(() => hideQuit());
  }

  startup();
})();
