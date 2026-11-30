(() => {
  "use strict";

  /* ============================================================
     CONSTANTS
     ============================================================ */
  const W = 420, H = 640;
  const GROUND_H = 90;
  const GROUND_Y = H - GROUND_H;

  const BIRD_X = 110;
  const BIRD_SIZE = 56;
  const HIT_R = BIRD_SIZE / 2 * 0.78;      // slightly smaller than the image (fair hitbox)

  const GRAVITY = 0.5;
  const FLAP_VELOCITY = -8.2;
  const MAX_FALL = 11;

  const PIPE_W = 70;
  const PIPE_SPACING = 230;                // distance between pipe pairs
  const COIN_R = 11;
  const COIN_CHANCE = 0.45;

  const POINTS_PER_STAGE = 10;
  const MEDALS = [
    { score: 50, name: "\u{1F947} GOLD MEDAL!" },
    { score: 25, name: "\u{1F948} SILVER MEDAL!" },
    { score: 10, name: "\u{1F949} BRONZE MEDAL!" },
  ];

  const MAX_FILE_BYTES = 8 * 1024 * 1024;  // 8 MB

  /* ============================================================
     DOM
     ============================================================ */
  const $ = id => document.getElementById(id);
  const canvas = $("game");
  const ctx = canvas.getContext("2d");
  const menuOverlay = $("menuOverlay");
  const pauseOverlay = $("pauseOverlay");
  const overOverlay = $("overOverlay");
  const changeBtn = $("changeBtn");
  const fileInput = $("fileInput");
  const previewEl = $("preview");
  const uploadMsg = $("uploadMsg");

  /* ============================================================
     HIGH-DPI CANVAS
     ============================================================ */
  function sizeCanvas() {
    const dpr = Math.min(window.devicePixelRatio || 1, 3);
    canvas.width = W * dpr;
    canvas.height = H * dpr;
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  }
  sizeCanvas();
  window.addEventListener("resize", sizeCanvas);

  /* ============================================================
     SAVED BEST SCORE (localStorage, wrapped in try/catch)
     ============================================================ */
  let best = 0;
  try { best = parseInt(localStorage.getItem("faceflap_best"), 10) || 0; } catch (e) {}
  function saveBest() {
    try { localStorage.setItem("faceflap_best", String(best)); } catch (e) {}
  }
  function refreshBestLabels() {
    $("menuBest").textContent = best;
    $("overBest").textContent = best;
  }
  refreshBestLabels();

  /* ============================================================
     SOUND (tiny WebAudio beeps, no files needed)
     ============================================================ */
  let audioCtx = null;
  function beep(freq, dur, type, vol, slideTo) {
    try {
      audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
      const o = audioCtx.createOscillator();
      const g = audioCtx.createGain();
      o.type = type || "square";
      o.frequency.setValueAtTime(freq, audioCtx.currentTime);
      if (slideTo) o.frequency.exponentialRampToValueAtTime(slideTo, audioCtx.currentTime + dur);
      g.gain.setValueAtTime(vol || 0.05, audioCtx.currentTime);
      g.gain.exponentialRampToValueAtTime(0.0001, audioCtx.currentTime + dur);
      o.connect(g); g.connect(audioCtx.destination);
      o.start(); o.stop(audioCtx.currentTime + dur);
    } catch (e) {}
  }
  const sfx = {
    flap:  () => beep(420, 0.09, "square", 0.04, 640),
    point: () => beep(880, 0.10, "sine", 0.06),
    coin:  () => { beep(990, 0.08, "triangle", 0.07); setTimeout(() => beep(1320, 0.12, "triangle", 0.07), 70); },
    hit:   () => beep(200, 0.3, "sawtooth", 0.07, 60),
    stage: () => { beep(520, 0.1, "sine", 0.06); setTimeout(() => beep(780, 0.15, "sine", 0.06), 100); },
  };

  /* ============================================================
     CHARACTER IMAGE
     Default bird is drawn as an SVG, converted to an image.
     An uploaded image is cropped into a circle.
     ============================================================ */
  const DEFAULT_BIRD_SVG = `
    <svg xmlns="http://www.w3.org/2000/svg" width="128" height="128" viewBox="0 0 128 128">
      <circle cx="64" cy="64" r="60" fill="#ffd23f" stroke="#e0a800" stroke-width="4"/>
      <ellipse cx="46" cy="78" rx="24" ry="15" fill="#ffb703" stroke="#e0a800" stroke-width="3" transform="rotate(-18 46 78)"/>
      <circle cx="84" cy="48" r="17" fill="#fff"/>
      <circle cx="89" cy="48" r="8" fill="#1f3864"/>
      <circle cx="92" cy="45" r="3" fill="#fff"/>
      <path d="M100 66 L126 74 L100 86 Z" fill="#ff7b00" stroke="#d96500" stroke-width="3" stroke-linejoin="round"/>
    </svg>`;

  let sprite = null;          // offscreen canvas holding the circular character
  let usingDefault = true;

  function buildSprite(img) {
    const S = 128;
    const off = document.createElement("canvas");
    off.width = off.height = S;
    const c = off.getContext("2d");
    c.save();
    c.beginPath();
    c.arc(S / 2, S / 2, S / 2, 0, Math.PI * 2);
    c.closePath();
    c.clip();
    // "cover" crop: fill the circle without stretching the picture
    const iw = img.naturalWidth || img.width;
    const ih = img.naturalHeight || img.height;
    const scale = Math.max(S / iw, S / ih);
    const dw = iw * scale, dh = ih * scale;
    c.drawImage(img, (S - dw) / 2, (S - dh) / 2, dw, dh);
    c.restore();
    return off;
  }

  function useDefaultBird() {
    const img = new Image();
    img.onload = () => {
      sprite = buildSprite(img);
      usingDefault = true;
      previewEl.src = sprite.toDataURL();
      uploadMsg.className = "msg";
      uploadMsg.textContent = "Default hero loaded.";
    };
    img.src = "data:image/svg+xml;charset=utf-8," + encodeURIComponent(DEFAULT_BIRD_SVG);
  }

  function handleFile(file) {
    if (!file) return;
    if (!file.type || !file.type.startsWith("image/")) {
      uploadMsg.className = "msg error";
      uploadMsg.textContent = "That is not an image. Please choose a JPG, PNG, or GIF.";
      return;
    }
    if (file.size > MAX_FILE_BYTES) {
      uploadMsg.className = "msg error";
      uploadMsg.textContent = "Image is too big (max 8 MB). Try a smaller one.";
      return;
    }
    // The image is read locally in the browser and never uploaded anywhere.
    const reader = new FileReader();
    reader.onerror = () => {
      uploadMsg.className = "msg error";
      uploadMsg.textContent = "Could not read that file.";
    };
    reader.onload = () => {
      const img = new Image();
      img.onload = () => {
        sprite = buildSprite(img);
        usingDefault = false;
        previewEl.src = sprite.toDataURL();
        uploadMsg.className = "msg";
        uploadMsg.textContent = "KAPOW! Your pic is the hero now!";
      };
      img.onerror = () => {
        uploadMsg.className = "msg error";
        uploadMsg.textContent = "Could not open that image. Try another one.";
      };
      img.src = reader.result;
    };
    reader.readAsDataURL(file);
  }

  /* ============================================================
     GAME STATE
     ============================================================ */
  let state = "menu";          // menu | ready | play | paused | over
  let score, stage, pipes, coinsTaken;
  let bird;                    // {y, vy, rot, squash}
  let scrollX, clouds, particles, pops;
  let stageBanner = 0;         // frames remaining for the "Stage N" banner
  let shake = 0;
  let time = 0;
  let newBestFlag = false;
  let overTimer = null;

  function resetGame() {
    score = 0;
    stage = 1;
    pipes = [];
    coinsTaken = 0;
    bird = { y: H * 0.42, vy: 0, rot: 0, squash: 0 };
    scrollX = 0;
    particles = [];
    pops = [];
    stageBanner = 0;
    shake = 0;
    newBestFlag = false;
    if (!clouds) {
      clouds = [];
      for (let i = 0; i < 6; i++) {
        clouds.push({ x: Math.random() * W, y: 40 + Math.random() * 260, s: 0.6 + Math.random() * 0.9, v: 0.15 + Math.random() * 0.25 });
      }
    }
  }
  resetGame();

  function pipeSpeed() { return 2.5 + (stage - 1) * 0.35; }
  function gapSize()   { return Math.max(120, 172 - (stage - 1) * 9); }

  function spawnPipe() {
    const gap = gapSize();
    const margin = 70;
    const minC = margin + gap / 2;
    const maxC = GROUND_Y - margin - gap / 2;
    const gapY = minC + Math.random() * (maxC - minC);
    pipes.push({
      x: W + 10,
      gapY,
      gap,
      passed: false,
      coin: Math.random() < COIN_CHANCE ? { taken: false } : null,
    });
  }

  /* ============================================================
     CONTROLS
     ============================================================ */
  function flap() {
    if (state === "ready") {
      state = "play";
      spawnPipe();
    }
    if (state !== "play") return;
    bird.vy = FLAP_VELOCITY;
    bird.squash = 1;
    sfx.flap();
    for (let i = 0; i < 4; i++) {
      particles.push({
        x: BIRD_X - 14, y: bird.y + 10,
        vx: -1 - Math.random() * 1.5, vy: 0.5 + Math.random() * 1.2,
        life: 18, max: 18, r: 3 + Math.random() * 2, color: "255,255,255",
      });
    }
  }

  canvas.addEventListener("pointerdown", e => {
    e.preventDefault();
    if (state === "ready" || state === "play") flap();
  });

  window.addEventListener("keydown", e => {
    if (e.code === "Space" || e.code === "ArrowUp") {
      if (state === "ready" || state === "play") {
        e.preventDefault();
        if (!e.repeat) flap();
      }
    } else if (e.code === "KeyP") {
      togglePause();
    }
  });

  function togglePause() {
    if (state === "play" || state === "ready") {
      pausedFrom = state;
      state = "paused";
      pauseOverlay.classList.add("show");
    } else if (state === "paused") {
      resumeGame();
    }
  }
  let pausedFrom = "play";
  function resumeGame() {
    if (state !== "paused") return;
    pauseOverlay.classList.remove("show");
    state = pausedFrom;
    lastTs = performance.now();
  }

  // Pause automatically when the player leaves the tab/window
  document.addEventListener("visibilitychange", () => { if (document.hidden && state === "play") togglePause(); });
  window.addEventListener("blur", () => { if (state === "play") togglePause(); });

  /* ---------- Buttons ---------- */
  $("uploadBtn").addEventListener("click", () => fileInput.click());
  fileInput.addEventListener("change", () => {
    handleFile(fileInput.files[0]);
    fileInput.value = "";      // allow choosing the same file again
  });
  $("resetImgBtn").addEventListener("click", useDefaultBird);

  function startRound() {
    clearTimeout(overTimer);
    resetGame();
    menuOverlay.classList.remove("show");
    overOverlay.classList.remove("show");
    pauseOverlay.classList.remove("show");
    changeBtn.classList.add("show");
    state = "ready";
    lastTs = performance.now();
  }
  function goToMenu() {
    clearTimeout(overTimer);
    resetGame();
    overOverlay.classList.remove("show");
    pauseOverlay.classList.remove("show");
    changeBtn.classList.remove("show");
    refreshBestLabels();
    menuOverlay.classList.add("show");
    state = "menu";
  }

  $("startBtn").addEventListener("click", startRound);
  $("againBtn").addEventListener("click", startRound);
  $("menuBtn").addEventListener("click", goToMenu);
  $("resumeBtn").addEventListener("click", resumeGame);
  changeBtn.addEventListener("click", goToMenu);

  // Drag-and-drop an image straight onto the game
  window.addEventListener("dragover", e => e.preventDefault());
  window.addEventListener("drop", e => {
    e.preventDefault();
    if (state === "menu" && e.dataTransfer && e.dataTransfer.files.length) {
      handleFile(e.dataTransfer.files[0]);
    }
  });

  /* ============================================================
     GAME OVER
     ============================================================ */
  function gameOver() {
    state = "over";
    shake = 14;
    pop(Math.random() < 0.5 ? "BAM!" : "POW!", Math.min(W - 90, Math.max(90, BIRD_X + 40)), Math.max(110, bird.y - 70), 54, "#fff", "#ff4d6d");
    pops[pops.length - 1].life = pops[pops.length - 1].max = 90;
    sfx.hit();
    for (let i = 0; i < 18; i++) {
      const a = Math.random() * Math.PI * 2, sp = 1 + Math.random() * 4;
      particles.push({
        x: BIRD_X, y: bird.y,
        vx: Math.cos(a) * sp, vy: Math.sin(a) * sp - 1,
        life: 34, max: 34, r: 3 + Math.random() * 3, color: "255,212,0",
      });
    }
    newBestFlag = score > best;
    if (newBestFlag) { best = score; saveBest(); }

    $("finalScore").textContent = score;
    const medal = MEDALS.find(m => score >= m.score);
    $("medalText").textContent = medal ? medal.name : "NO MEDAL YET. TRY AGAIN!";
    $("newBest").classList.toggle("show", newBestFlag);
    refreshBestLabels();

    // short delay so a fast flap-tap doesn't instantly hit a button
    overTimer = setTimeout(() => overOverlay.classList.add("show"), 600);
  }

  /* ============================================================
     UPDATE
     ============================================================ */
  function circleRectHit(cx, cy, r, rx, ry, rw, rh) {
    const nx = Math.max(rx, Math.min(cx, rx + rw));
    const ny = Math.max(ry, Math.min(cy, ry + rh));
    const dx = cx - nx, dy = cy - ny;
    return dx * dx + dy * dy < r * r;
  }

  function update(dt) {
    time += dt;

    // clouds drift in every state
    clouds.forEach(c => { c.x -= c.v * dt; if (c.x < -90) { c.x = W + 60; c.y = 40 + Math.random() * 260; } });

    if (state === "ready") {
      bird.y = H * 0.42 + Math.sin(time * 0.08) * 9;
      bird.rot = 0;
      scrollX += 1.2 * dt;
    }

    if (state === "play") {
      const speed = pipeSpeed();
      scrollX += speed * dt;

      // physics
      bird.vy = Math.min(bird.vy + GRAVITY * dt, MAX_FALL);
      bird.y += bird.vy * dt;
      bird.rot = Math.max(-0.45, Math.min(1.25, bird.vy * 0.075));
      bird.squash = Math.max(0, bird.squash - 0.12 * dt);

      // pipes
      pipes.forEach(p => { p.x -= speed * dt; });
      if (pipes.length === 0 || pipes[pipes.length - 1].x <= W - PIPE_SPACING) spawnPipe();
      if (pipes.length && pipes[0].x < -PIPE_W - 10) pipes.shift();

      for (const p of pipes) {
        // collisions with pipe (top & bottom)
        const topH = p.gapY - p.gap / 2;
        const botY = p.gapY + p.gap / 2;
        if (circleRectHit(BIRD_X, bird.y, HIT_R, p.x, 0, PIPE_W, topH) ||
            circleRectHit(BIRD_X, bird.y, HIT_R, p.x, botY, PIPE_W, GROUND_Y - botY)) {
          return gameOver();
        }

        // coin
        if (p.coin && !p.coin.taken) {
          const cx = p.x + PIPE_W / 2, cy = p.gapY;
          const dx = BIRD_X - cx, dy = bird.y - cy;
          if (dx * dx + dy * dy < (HIT_R + COIN_R) * (HIT_R + COIN_R)) {
            p.coin.taken = true;
            addScore(5);
            coinsTaken++;
            pop("+5 ZING!", cx, cy - 30, 30, "#fff", "#ff4d6d");
            sfx.coin();
            for (let i = 0; i < 8; i++) {
              const a = Math.random() * Math.PI * 2;
              particles.push({ x: cx, y: cy, vx: Math.cos(a) * 2.5, vy: Math.sin(a) * 2.5, life: 22, max: 22, r: 3, color: "255,200,30" });
            }
          }
        }

        // passed pipe
        if (!p.passed && p.x + PIPE_W < BIRD_X - HIT_R) {
          p.passed = true;
          addScore(1);
          sfx.point();
          pop("+1", BIRD_X + 52, bird.y - 36, 30, "#ffd400");
        }
      }

      // ground and ceiling
      if (bird.y + HIT_R >= GROUND_Y || bird.y - HIT_R <= 0) {
        bird.y = Math.max(HIT_R, Math.min(bird.y, GROUND_Y - HIT_R));
        return gameOver();
      }
    }

    if (state === "over") {
      // let the character drop to the ground
      if (bird.y + HIT_R < GROUND_Y) {
        bird.vy = Math.min(bird.vy + GRAVITY * dt, MAX_FALL);
        bird.y = Math.min(bird.y + bird.vy * dt, GROUND_Y - HIT_R);
        bird.rot = Math.min(bird.rot + 0.08 * dt, 1.5);
      }
    }

    // particles
    for (let i = particles.length - 1; i >= 0; i--) {
      const p = particles[i];
      p.x += p.vx * dt; p.y += p.vy * dt; p.life -= dt;
      if (p.life <= 0) particles.splice(i, 1);
    }
    for (let i = pops.length - 1; i >= 0; i--) { pops[i].life -= dt; pops[i].y -= 0.25 * dt; if (pops[i].life <= 0) pops.splice(i, 1); }
    if (stageBanner > 0) stageBanner -= dt;
    if (shake > 0) shake = Math.max(0, shake - 0.8 * dt);
  }

  function pop(text, x, y, size, color, burstColor) {
    pops.push({ text, x, y, size, color, burst: burstColor || null, rot: (Math.random() - 0.5) * 0.35, life: 46, max: 46 });
  }

  function addScore(n) {
    score += n;
    const newStage = Math.floor(score / POINTS_PER_STAGE) + 1;
    if (newStage > stage) {
      stage = newStage;
      stageBanner = 80;
      sfx.stage();
    }
  }

  /* ============================================================
     DRAWING (comic-book style: ink outlines, halftone dots,
     speech bubbles and sound-effect bursts)
     ============================================================ */
  const FONT = '"Bangers","Comic Sans MS","Chalkboard SE","Comic Neue",Impact,sans-serif';
  const INK = "#111";
  const OUT = 4;

  // Halftone dots, rendered once and reused every frame
  const halftone = (() => {
    const c = document.createElement("canvas");
    c.width = W; c.height = GROUND_Y;
    const g = c.getContext("2d");
    g.fillStyle = "#fff";
    const step = 12;
    for (let y = 0, row = 0; y < GROUND_Y + step; y += step, row++) {
      const r = 0.6 + (y / GROUND_Y) * 4.4;      // dots grow toward the horizon
      for (let x = (row % 2) * step / 2; x < W + step; x += step) {
        g.beginPath(); g.arc(x, y, r, 0, Math.PI * 2); g.fill();
      }
    }
    return c;
  })();

  // Sky colours change with the stage: day -> sunset (stage 3+) -> night (stage 5+)
  function skyColors() {
    if (stage >= 5) return ["#150f3a", "#3b2a8c"];
    if (stage >= 3) return ["#ff5d73", "#ffc65c"];
    return ["#2fb4f4", "#a6e7ff"];
  }

  function roundRectPath(x, y, w, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
  }

  function burst(x, y, rOut, rIn, spikes, fill, rot) {
    ctx.beginPath();
    for (let i = 0; i < spikes * 2; i++) {
      const r = i % 2 ? rIn : rOut;
      const a = rot + (i * Math.PI) / spikes;
      const px = x + Math.cos(a) * r, py = y + Math.sin(a) * r;
      if (i === 0) ctx.moveTo(px, py); else ctx.lineTo(px, py);
    }
    ctx.closePath();
    ctx.fillStyle = fill;
    ctx.fill();
    ctx.lineWidth = OUT;
    ctx.strokeStyle = INK;
    ctx.lineJoin = "round";
    ctx.stroke();
  }

  function bubble(cx, cy, w, h, tailX, tailY) {
    // tail first, so the bubble body covers its base
    ctx.lineWidth = OUT; ctx.strokeStyle = INK; ctx.lineJoin = "round";
    ctx.fillStyle = "#fff";
    ctx.beginPath();
    ctx.moveTo(cx - 26, cy + h / 2 - 6);
    ctx.lineTo(tailX, tailY);
    ctx.lineTo(cx - 2, cy + h / 2 - 6);
    ctx.closePath();
    ctx.fill(); ctx.stroke();
    // hard drop shadow, then the bubble
    ctx.fillStyle = INK;
    roundRectPath(cx - w / 2 + 4, cy - h / 2 + 4, w, h, 18);
    ctx.fill();
    ctx.fillStyle = "#fff";
    roundRectPath(cx - w / 2, cy - h / 2, w, h, 18);
    ctx.fill(); ctx.stroke();
    // cover the tail seam
    ctx.fillStyle = "#fff";
    ctx.fillRect(cx - 24, cy + h / 2 - 8, 20, 6);
  }

  function caption(txt, x, y, size) {
    ctx.font = `${size}px ${FONT}`;
    const w = ctx.measureText(txt).width + 18, h = size + 10;
    ctx.fillStyle = INK;
    ctx.fillRect(x + 3, y + 3, w, h);
    ctx.fillStyle = "#ffd400";
    ctx.fillRect(x, y, w, h);
    ctx.lineWidth = 3; ctx.strokeStyle = INK;
    ctx.strokeRect(x, y, w, h);
    ctx.fillStyle = INK;
    ctx.textAlign = "left"; ctx.textBaseline = "middle";
    ctx.fillText(txt, x + 9, y + h / 2 + 1);
  }

  function textOutline(txt, x, y, size, fill, shadow) {
    ctx.font = `${size}px ${FONT}`;
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.lineJoin = "round";
    ctx.lineWidth = Math.max(4, size / 6);
    ctx.strokeStyle = INK;
    if (shadow !== false) {
      const d = Math.max(2, size / 14);
      ctx.strokeText(txt, x + d, y + d);
      ctx.fillStyle = INK;
      ctx.fillText(txt, x + d, y + d);
    }
    ctx.strokeText(txt, x, y);
    ctx.fillStyle = fill || "#fff";
    ctx.fillText(txt, x, y);
  }

  function drawSky() {
    const [top, bottom] = skyColors();
    const g = ctx.createLinearGradient(0, 0, 0, GROUND_Y);
    g.addColorStop(0, top);
    g.addColorStop(1, bottom);
    ctx.fillStyle = g;
    ctx.fillRect(0, 0, W, H);

    // manga-style speed rays, slowly turning
    ctx.save();
    ctx.translate(W / 2, GROUND_Y * 0.45);
    ctx.rotate(scrollX * 0.0006);
    ctx.fillStyle = "rgba(255,255,255,0.13)";
    for (let i = 0; i < 18; i++) {
      const a = (i * Math.PI * 2) / 18;
      ctx.beginPath();
      ctx.moveTo(0, 0);
      ctx.lineTo(Math.cos(a) * 900, Math.sin(a) * 900);
      ctx.lineTo(Math.cos(a + 0.1) * 900, Math.sin(a + 0.1) * 900);
      ctx.fill();
    }
    ctx.restore();

    // halftone dots
    ctx.globalAlpha = stage >= 5 ? 0.12 : 0.34;
    ctx.drawImage(halftone, 0, 0, W, GROUND_Y);
    ctx.globalAlpha = 1;

    if (stage >= 5) {            // night: sparkly stars and a moon
      ctx.fillStyle = "#fff";
      for (let i = 0; i < 22; i++) {
        const sx = (i * 97 + 31) % W;
        const sy = (i * 53 + 17) % (GROUND_Y - 140);
        const s = 2 + ((Math.sin(time * 0.05 + i) + 1) * 1.6);
        ctx.beginPath();
        ctx.moveTo(sx, sy - s * 2); ctx.lineTo(sx + s * 0.6, sy - s * 0.6);
        ctx.lineTo(sx + s * 2, sy); ctx.lineTo(sx + s * 0.6, sy + s * 0.6);
        ctx.lineTo(sx, sy + s * 2); ctx.lineTo(sx - s * 0.6, sy + s * 0.6);
        ctx.lineTo(sx - s * 2, sy); ctx.lineTo(sx - s * 0.6, sy - s * 0.6);
        ctx.closePath(); ctx.fill();
      }
      ctx.lineWidth = OUT; ctx.strokeStyle = INK;
      ctx.fillStyle = "#fdf6c3";
      ctx.beginPath(); ctx.arc(335, 95, 30, 0, Math.PI * 2); ctx.fill(); ctx.stroke();
      ctx.fillStyle = "#e6dc96";
      ctx.beginPath(); ctx.arc(325, 88, 6, 0, Math.PI * 2); ctx.fill();
      ctx.beginPath(); ctx.arc(345, 104, 4, 0, Math.PI * 2); ctx.fill();
    } else if (stage >= 3) {     // sunset sun
      ctx.lineWidth = OUT; ctx.strokeStyle = INK;
      ctx.fillStyle = "#fff3b0";
      ctx.beginPath(); ctx.arc(320, GROUND_Y - 75, 46, 0, Math.PI * 2); ctx.fill(); ctx.stroke();
    }

    // clouds with thick ink outline
    const cloudFill = stage >= 5 ? "#8e86d9" : "#fff";
    const parts = [[0, 0, 22], [26, -8, 28], [54, 2, 22]];
    clouds.forEach(c => {
      ctx.save();
      ctx.translate(c.x, c.y);
      ctx.scale(c.s, c.s);
      ctx.fillStyle = INK;
      parts.forEach(p => { ctx.beginPath(); ctx.arc(p[0], p[1], p[2] + 4, 0, Math.PI * 2); ctx.fill(); });
      ctx.fillRect(-4, -2, 62, 28);
      ctx.fillStyle = cloudFill;
      parts.forEach(p => { ctx.beginPath(); ctx.arc(p[0], p[1], p[2], 0, Math.PI * 2); ctx.fill(); });
      ctx.fillRect(0, 0, 54, 22);
      ctx.restore();
    });

    // hills
    ctx.fillStyle = stage >= 5 ? "#2a1f6b" : stage >= 3 ? "#c9475a" : "#5fd38a";
    ctx.strokeStyle = INK; ctx.lineWidth = OUT; ctx.lineJoin = "round";
    ctx.beginPath();
    ctx.moveTo(-5, GROUND_Y);
    for (let x = -5; x <= W + 5; x += 15) {
      ctx.lineTo(x, GROUND_Y - 40 - Math.sin((x + scrollX * 0.2) * 0.02) * 22 - Math.sin((x + scrollX * 0.2) * 0.05) * 8);
    }
    ctx.lineTo(W + 5, GROUND_Y);
    ctx.closePath();
    ctx.fill(); ctx.stroke();
  }

  function pipeRect(x, y, w, h) {
    ctx.fillStyle = "#3fcf5a";
    ctx.fillRect(x, y, w, h);
    ctx.fillStyle = "#2a9d41";                    // shaded side
    ctx.fillRect(x + w * 0.68, y, w * 0.32, h);
    ctx.fillStyle = "rgba(255,255,255,0.6)";      // shiny highlight
    ctx.fillRect(x + w * 0.12, y, w * 0.1, h);
    ctx.strokeRect(x, y, w, h);
  }

  function drawPipe(p) {
    const topH = p.gapY - p.gap / 2;
    const botY = p.gapY + p.gap / 2;
    const capH = 28, capX = p.x - 6, capW = PIPE_W + 12;

    ctx.lineWidth = OUT; ctx.strokeStyle = INK; ctx.lineJoin = "miter";
    pipeRect(p.x, -OUT, PIPE_W, topH - capH + OUT);
    pipeRect(capX, topH - capH, capW, capH);
    pipeRect(p.x, botY + capH, PIPE_W, GROUND_Y - botY - capH);
    pipeRect(capX, botY, capW, capH);

    // coin
    if (p.coin && !p.coin.taken) {
      const cx = p.x + PIPE_W / 2, cy = p.gapY;
      const wob = Math.abs(Math.cos(time * 0.08));
      ctx.lineWidth = 3; ctx.strokeStyle = INK;
      ctx.fillStyle = "#ffd400";
      ctx.beginPath();
      ctx.ellipse(cx, cy, COIN_R * (0.35 + 0.65 * wob), COIN_R, 0, 0, Math.PI * 2);
      ctx.fill(); ctx.stroke();
      if (wob > 0.5) {
        ctx.fillStyle = INK;
        ctx.font = `15px ${FONT}`;
        ctx.textAlign = "center"; ctx.textBaseline = "middle";
        ctx.fillText("$", cx, cy + 1);
      }
      // shine marks
      ctx.lineWidth = 2.5; ctx.lineCap = "round";
      ctx.beginPath();
      ctx.moveTo(cx + 16, cy - 14); ctx.lineTo(cx + 22, cy - 20);
      ctx.moveTo(cx + 19, cy - 8);  ctx.lineTo(cx + 26, cy - 9);
      ctx.moveTo(cx + 12, cy - 18); ctx.lineTo(cx + 13, cy - 26);
      ctx.stroke();
    }
  }

  function drawGround() {
    ctx.fillStyle = stage >= 5 ? "#3b2a8c" : "#ffd98a";
    ctx.fillRect(0, GROUND_Y, W, GROUND_H);

    // moving ink hatching
    ctx.save();
    ctx.beginPath(); ctx.rect(0, GROUND_Y + 16, W, GROUND_H - 16); ctx.clip();
    ctx.strokeStyle = "rgba(17,17,17,0.35)"; ctx.lineWidth = 3;
    const off = scrollX % 24;
    ctx.beginPath();
    for (let x = -60; x < W + 60; x += 24) {
      ctx.moveTo(x - off, GROUND_Y + GROUND_H);
      ctx.lineTo(x - off + 40, GROUND_Y + 16);
    }
    ctx.stroke();
    ctx.restore();

    ctx.fillStyle = "#3fcf5a";
    ctx.fillRect(0, GROUND_Y, W, 16);
    ctx.strokeStyle = INK; ctx.lineWidth = OUT;
    ctx.beginPath();
    ctx.moveTo(0, GROUND_Y); ctx.lineTo(W, GROUND_Y);
    ctx.moveTo(0, GROUND_Y + 16); ctx.lineTo(W, GROUND_Y + 16);
    ctx.stroke();
  }

  function drawBird() {
    if (!sprite) return;

    // speed lines behind the character
    if (state === "play") {
      ctx.strokeStyle = INK; ctx.lineWidth = 3; ctx.lineCap = "round";
      ctx.beginPath();
      for (let i = 0; i < 3; i++) {
        const len = 12 + ((time * 2 + i * 7) % 14);
        const y = bird.y - 14 + i * 14;
        const x1 = BIRD_X - BIRD_SIZE / 2 - 12;
        ctx.moveTo(x1, y); ctx.lineTo(x1 - len, y);
      }
      ctx.stroke();
    }

    const sq = bird.squash;
    const sx = 1 - 0.12 * sq, sy = 1 + 0.18 * sq;
    const R = BIRD_SIZE / 2;
    ctx.save();
    ctx.translate(BIRD_X, bird.y);
    ctx.rotate(bird.rot);
    ctx.scale(sx, sy);

    // wings first (behind the picture)
    const flapAngle = state === "play" ? Math.sin(time * 0.6) * 0.5 : Math.sin(time * 0.25) * 0.25;
    ctx.fillStyle = "#fff"; ctx.strokeStyle = INK; ctx.lineWidth = 3;
    [-1, 1].forEach(side => {
      ctx.save();
      ctx.translate(side * (R + 1), 4);
      ctx.rotate(side * (0.5 + flapAngle));
      ctx.beginPath();
      ctx.ellipse(side * 8, 0, 12, 7, 0, 0, Math.PI * 2);
      ctx.fill(); ctx.stroke();
      ctx.restore();
    });

    // ink ring, white ring, then the picture
    ctx.beginPath(); ctx.arc(2, 3, R + 6, 0, Math.PI * 2); ctx.fillStyle = "rgba(17,17,17,0.35)"; ctx.fill();
    ctx.beginPath(); ctx.arc(0, 0, R + 6, 0, Math.PI * 2); ctx.fillStyle = INK; ctx.fill();
    ctx.beginPath(); ctx.arc(0, 0, R + 2.5, 0, Math.PI * 2); ctx.fillStyle = "#fff"; ctx.fill();
    ctx.drawImage(sprite, -R, -R, BIRD_SIZE, BIRD_SIZE);
    ctx.restore();
  }

  function drawParticles() {
    particles.forEach(p => {
      const a = Math.max(0, p.life / p.max);
      ctx.fillStyle = `rgba(${p.color},${a})`;
      ctx.strokeStyle = `rgba(17,17,17,${a})`;
      ctx.lineWidth = 2;
      ctx.beginPath();
      ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
      ctx.fill(); ctx.stroke();
    });
  }

  // sound-effect words: POW!, BAM!, +1
  function drawPops() {
    pops.forEach(p => {
      const t = 1 - p.life / p.max;
      const scale = t < 0.18 ? 0.3 + (t / 0.18) * 0.9 : 1.2 - Math.min(0.2, (t - 0.18) * 0.4);
      ctx.save();
      ctx.globalAlpha = p.life < 14 ? Math.max(0, p.life / 14) : 1;
      ctx.translate(p.x, p.y);
      ctx.rotate(p.rot);
      ctx.scale(scale, scale);
      if (p.burst) burst(0, 0, p.size * 1.7, p.size * 1.05, 11, p.burst, 0.2);
      textOutline(p.text, 0, 0, p.size, p.color);
      ctx.restore();
    });
  }

  function drawHUD() {
    if (state === "menu") return;

    textOutline(String(score), W / 2, 78, 64, "#ffd400");
    caption("STAGE " + stage, 10, 10, 18);
    caption("BEST " + best, 10, 42, 18);

    if (state === "ready") {
      const by = Math.max(110, bird.y - 95);
      bubble(W / 2 + 70, by, 220, 74, BIRD_X + 22, bird.y - 34);
      textOutline("TAP TO FLAP!", W / 2 + 70, by - 11, 30, "#ff4d6d", false);
      ctx.font = `15px ${FONT}`;
      ctx.fillStyle = INK; ctx.textAlign = "center"; ctx.textBaseline = "middle";
      ctx.fillText("CLICK  •  TAP  •  SPACE", W / 2 + 70, by + 18);
    }

    if (stageBanner > 0) {
      ctx.save();
      ctx.globalAlpha = Math.min(1, stageBanner / 25);
      const s = 1 + Math.max(0, (stageBanner - 60) / 40) * 0.4;
      ctx.translate(W / 2, H * 0.3);
      ctx.scale(s, s);
      burst(0, 0, 140, 92, 14, "#ffd400", time * 0.01);
      textOutline("STAGE " + stage + "!", 0, 0, 46, "#ff4d6d");
      ctx.restore();
    }
  }

  function draw() {
    ctx.save();
    if (shake > 0) ctx.translate((Math.random() - 0.5) * shake, (Math.random() - 0.5) * shake);
    drawSky();
    pipes.forEach(drawPipe);
    drawGround();
    drawParticles();
    drawBird();
    drawPops();
    ctx.restore();
    drawHUD();
  }

  /* ============================================================
     MAIN LOOP (delta-time so speed is the same on any screen)
     ============================================================ */
  let lastTs = performance.now();
  function loop(ts) {
    const dt = Math.min((ts - lastTs) / 16.667, 2.5);
    lastTs = ts;
    if (state !== "paused") update(dt);
    draw();
    requestAnimationFrame(loop);
  }

  useDefaultBird();
  requestAnimationFrame(loop);
})();