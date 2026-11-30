/* ============================================================
   SHADOW STRIKE
   A 1v1 shadow-silhouette fighting game.
   Defeat 3 rivals: punch, kick, block, and fire Shadow Blades.
   ============================================================ */

const canvas = document.getElementById("game");
const ctx = canvas.getContext("2d");
const overlay = document.getElementById("overlay");
const titleEl = document.getElementById("title");
const messageEl = document.getElementById("message");
const finalScoreEl = document.getElementById("finalScore");
const startBtn = document.getElementById("startBtn");

const W = 800;
const H = 500;
const GROUND = 430;

const rand = (a, b) => a + Math.random() * (b - a);
const clamp = (v, a, b) => Math.max(a, Math.min(b, v));

/* ---------- Tuning ---------- */
const PSPEED = 230;   // player walk speed
const JUMP = -720;    // jump velocity
const GRAV = 2200;    // gravity

/* Attack data: range is how far the hit reaches in front of the fighter */
const ATK = {
  punch:   { dur: 0.30, start: 0.09, end: 0.19, range: 62, dmg: 6,  stun: 0.26, push: 150, gain: 8,  score: 10 },
  kick:    { dur: 0.48, start: 0.16, end: 0.30, range: 68, dmg: 11, stun: 0.36, push: 260, gain: 12, score: 20 },
  special: { dur: 0.75, start: 0.32, end: 0.32, range: 0,  dmg: 0,  stun: 0,    push: 0,   gain: 0,  score: 0 },
};
const PROJ = { dmg: 18, stun: 0.45, push: 340, gain: 0, score: 50 };

/* ---------- Stages / enemies ---------- */
const STAGES = [
  { name: "Rooftop Dojo", enemy: "Shade", hp: 100, speed: 150, atkRate: 0.9, blockChance: 0.25, react: 0.35, dmgMult: 0.85,
    sky: ["#2b1055", "#c9486b", "#ffb36b"], sun: "#ffe3a3", mount: "#3a1a4d", ground: "#120a1c", accent: "#ff4d4d", scene: "pagoda" },
  { name: "Bamboo Forest", enemy: "Ronin", hp: 120, speed: 185, atkRate: 1.3, blockChance: 0.45, react: 0.25, dmgMult: 1.0,
    sky: ["#0b2a33", "#2f7f6a", "#d7ea8f"], sun: "#f4ffc2", mount: "#12403f", ground: "#07201e", accent: "#ffb02e", scene: "bamboo" },
  { name: "Dragon Gate", enemy: "Shadow Lord", hp: 150, speed: 215, atkRate: 1.8, blockChance: 0.6, react: 0.15, dmgMult: 1.15,
    sky: ["#1a0508", "#8a1c24", "#ff9a4d"], sun: "#ffd27a", mount: "#4a0f16", ground: "#14050a", accent: "#c14dff", scene: "gate" },
];

/* ---------- Game state ---------- */
let phase = "menu"; // menu | intro | fight | roundover | paused | over | win
let prevPhase = "";
let phaseT = 0;
let stageIdx = 0;
let stage = STAGES[0];
let player, enemy;
let projectiles = [], particles = [], floaters = [];
let score = 0, highScore = 0;
let timeLeft = 60;
let hitStop = 0, shake = 0;
let combo = 0, comboT = 0;
let tookDamage = false;
let fightBannerT = 0;
let bannerText = "", bonusLines = [], playerWon = false;
let lastTime = 0, clock = 0;

try { highScore = Number(localStorage.getItem("shadowStrikeHigh")) || 0; } catch (e) {}

/* ---------- Sound (tiny synth beeps) ---------- */
let actx = null;
function beep(freq, dur, type = "square", vol = 0.05, slide = 0) {
  try {
    actx = actx || new (window.AudioContext || window.webkitAudioContext)();
    const o = actx.createOscillator();
    const g = actx.createGain();
    const t = actx.currentTime;
    o.type = type;
    o.frequency.setValueAtTime(freq, t);
    if (slide) o.frequency.exponentialRampToValueAtTime(Math.max(30, freq + slide), t + dur);
    g.gain.setValueAtTime(vol, t);
    g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
    o.connect(g);
    g.connect(actx.destination);
    o.start();
    o.stop(t + dur);
  } catch (e) {}
}

/* ---------- Input ---------- */
const keys = {};
window.addEventListener("keydown", (e) => {
  const k = e.key.toLowerCase();
  if ([" ", "arrowup", "arrowdown", "arrowleft", "arrowright"].includes(k)) e.preventDefault();
  if (!e.repeat) {
    if (phase === "fight" && player) {
      if (k === "j" || k === "z") player.buf = { t: "punch", T: 0.2 };
      else if (k === "k" || k === "x") player.buf = { t: "kick", T: 0.2 };
      else if (k === "u" || k === "c") player.buf = { t: "special", T: 0.2 };
    }
    if (k === "p") togglePause();
    if (k === "enter") {
      if (phase === "menu" || phase === "over" || phase === "win") startGame();
      else if (phase === "paused") resume();
    }
  }
  keys[k] = true;
});
window.addEventListener("keyup", (e) => { keys[e.key.toLowerCase()] = false; });
window.addEventListener("blur", () => { for (const k in keys) keys[k] = false; });

startBtn.addEventListener("click", () => {
  if (phase === "paused") resume();
  else startGame();
});

function togglePause() {
  if (phase === "intro" || phase === "fight") {
    prevPhase = phase;
    phase = "paused";
    showOverlay("Paused", "Catch your breath, fighter.", "Resume", "");
  } else if (phase === "paused") {
    resume();
  }
}
function resume() {
  phase = prevPhase || "fight";
  overlay.classList.add("hidden");
  lastTime = performance.now();
}
function showOverlay(title, msg, btn, scoreText) {
  titleEl.textContent = title;
  messageEl.textContent = msg;
  startBtn.textContent = btn;
  finalScoreEl.textContent = scoreText;
  overlay.classList.remove("hidden");
}

/* ---------- Fighters ---------- */
function makeFighter(x, facing, isPlayer, maxHp) {
  return {
    x, y: GROUND, vx: 0, vy: 0, facing, isPlayer,
    hp: maxHp, maxHp, trail: maxHp, energy: 0, onGround: true,
    act: null, actT: 0, hit: false, spawned: false,
    stun: 0, block: false, ko: false, koT: 0, flash: 0,
    walkT: 0, moving: false, chain: 0, chainT: 0, buf: null,
    // AI memory
    mode: "idle", thinkT: 0.6, reactT: 0, willBlock: false, willJump: false, prevThreat: false, guardT: 0,
    ph: rand(0, 6),
  };
}

function startGame() {
  score = 0;
  player = null;
  startStage(0);
}

function startStage(i) {
  stageIdx = i;
  stage = STAGES[i];
  const keepHp = player ? player.hp : 100;
  const keepEn = player ? player.energy : 0;
  player = makeFighter(210, 1, true, 100);
  player.hp = keepHp;
  player.trail = keepHp;
  player.energy = keepEn;
  enemy = makeFighter(590, -1, false, stage.hp);
  projectiles = [];
  particles = [];
  floaters = [];
  timeLeft = 60;
  combo = 0;
  comboT = 0;
  tookDamage = false;
  hitStop = 0;
  shake = 0;
  phase = "intro";
  phaseT = 2.2;
  overlay.classList.add("hidden");
  lastTime = performance.now();
}

/* ---------- Combat ---------- */
function startAttack(f, type) {
  if (f.act || f.stun > 0 || f.ko) return false;
  if (type === "special") {
    if (f.energy < 100) {
      if (f.isPlayer) popText("NEED FULL ENERGY", f.x, f.y - 150, "#9ec9ff", 14);
      return false;
    }
    f.energy = 0;
  }
  f.act = type;
  f.actT = 0;
  f.hit = false;
  f.spawned = false;
  f.block = false;
  if (f.onGround && type !== "special") f.vx = f.facing * (type === "kick" ? 200 : 150);
  if (type === "punch") beep(220, 0.05, "square", 0.03);
  if (type === "kick") beep(170, 0.08, "square", 0.03);
  return true;
}

function checkMelee(att, def) {
  if (!att.act || att.act === "special" || att.hit || att.ko || def.ko) return;
  const a = ATK[att.act];
  if (att.actT < a.start || att.actT > a.end) return;
  const dx = (def.x - att.x) * att.facing;
  if (dx > -12 && dx < a.range + 22 && Math.abs(att.y - def.y) < 90) {
    applyHit(att, def, a, att.facing, false);
  }
}

function applyHit(att, def, a, dir, isProj) {
  if (!isProj) att.hit = true;
  const blocked = def.block && def.onGround && def.facing === -dir;
  let dmg = a.dmg * (att.isPlayer ? 1 : stage.dmgMult);
  const hx = def.x - dir * 14, hy = def.y - 80;

  if (blocked) {
    dmg *= 0.15;
    def.vx = dir * a.push * 0.5;
    def.energy = Math.min(100, def.energy + 4);
    popText("BLOCK", def.x, def.y - 140, "#9ec9ff", 14);
    spark(hx, hy, "#9ec9ff", 6);
    beep(320, 0.06, "triangle", 0.05);
    hitStop = 0.03;
  } else {
    def.chain++;
    def.chainT = 1.0;
    def.stun = a.stun * Math.max(0.35, 1 - 0.2 * (def.chain - 1));
    def.act = null;
    def.actT = 0;
    def.block = false;
    def.vx = dir * a.push;
    def.flash = 0.14;
    def.energy = Math.min(100, def.energy + 5);
    att.energy = Math.min(100, att.energy + a.gain);

    if (att.isPlayer) {
      combo = comboT > 0 ? combo + 1 : 1;
      comboT = 1.4;
      score += a.score + (combo >= 3 ? combo * 5 : 0);
    } else {
      combo = 0;
      comboT = 0;
      tookDamage = true;
    }
    hitStop = isProj ? 0.06 : (a === ATK.kick ? 0.08 : 0.05);
    shake = Math.max(shake, a === ATK.kick || isProj ? 0.18 : 0.1);
    spark(hx, hy, "#ffd27a", 10);
    beep(a === ATK.kick || isProj ? 110 : 150, 0.1, "sawtooth", 0.06, -60);
    popText(String(Math.round(dmg)), def.x + rand(-12, 12), def.y - 150, "#ffffff", 18);
  }

  def.hp -= dmg;
  if (def.hp <= 0) {
    def.hp = 0;
    def.ko = true;
    def.koT = 0;
    def.stun = 0;
    def.act = null;
    def.block = false;
    def.vx = dir * 320;
    def.vy = -380;
    def.onGround = false;
    hitStop = 0.18;
    shake = 0.35;
    beep(80, 0.5, "sawtooth", 0.08, -40);
  }
}

function updateProjectiles(dt) {
  for (const p of projectiles) {
    p.x += p.vx * dt;
    p.life -= dt;
    const t = p.owner === player ? enemy : player;
    if (!t.ko && Math.abs(p.x - t.x) < 30 && Math.abs(p.y - (t.y - 65)) < 70) {
      applyHit(p.owner, t, PROJ, Math.sign(p.vx), true);
      p.life = 0;
    }
    if (p.x < -40 || p.x > W + 40) p.life = 0;
  }
  projectiles = projectiles.filter((p) => p.life > 0);
}

/* ---------- Controls ---------- */
function controlPlayer(f, dt) {
  if (f.buf) { f.buf.T -= dt; if (f.buf.T <= 0) f.buf = null; }
  if (f.ko || f.stun > 0) { f.block = false; return; }

  const left = keys.a || keys.arrowleft;
  const right = keys.d || keys.arrowright;
  const dir = (right ? 1 : 0) - (left ? 1 : 0);

  f.block = !!(keys.l || keys.s || keys.arrowdown) && f.onGround && !f.act;

  if (f.buf && !f.act) {
    startAttack(f, f.buf.t);
    f.buf = null;
  }
  if (f.act) return;
  if (f.block) { f.vx = 0; return; }

  f.vx = dir * PSPEED;
  if ((keys[" "] || keys.w || keys.arrowup) && f.onGround) {
    f.vy = JUMP;
    f.onGround = false;
  }
}

function controlAI(f, p, dt) {
  if (f.ko) return;
  if (f.stun > 0) { f.block = false; return; }

  const S = stage;
  const dx = p.x - f.x;
  const dist = Math.abs(dx);
  const dir = Math.sign(dx) || 1;

  /* Threat detection: is the player attacking or firing a blade at me? */
  const projThreat = projectiles.some((pr) => pr.owner === p && Math.sign(pr.vx) === dir && Math.abs(pr.x - f.x) < 260);
  const meleeThreat = p.act && p.act !== "special" && dist < ATK[p.act].range + 70;
  const threat = !!(meleeThreat || projThreat);
  if (threat && !f.prevThreat) {
    f.reactT = S.react;
    f.willBlock = Math.random() < S.blockChance;
    f.willJump = projThreat && Math.random() < 0.4;
  }
  f.prevThreat = threat;
  if (threat) f.reactT -= dt;
  if (f.guardT > 0) f.guardT -= dt;

  if (f.act) { f.block = false; return; }

  if (f.willJump && threat && f.reactT <= 0 && f.onGround) {
    f.vy = JUMP;
    f.onGround = false;
    f.willJump = false;
  }
  f.block = f.onGround && ((threat && f.willBlock && f.reactT <= 0 && !f.willJump) || f.guardT > 0);
  if (f.block) { f.vx = 0; return; }

  /* Decide what to do next */
  f.thinkT -= dt;
  if (f.thinkT <= 0) {
    f.thinkT = rand(0.18, 0.5);
    const r = Math.random();
    const pa = Math.min(0.8, 0.12 + 0.28 * S.atkRate);
    if (f.energy >= 100 && dist > 170 && r < 0.6) f.mode = "special";
    else if (dist > 105) f.mode = r < 0.78 ? "approach" : (r < 0.9 ? "idle" : "jump");
    else if (r < pa) f.mode = "attack";
    else if (r < pa + 0.25) f.mode = "retreat";
    else if (r < pa + 0.4 && S.blockChance > 0.4) { f.mode = "guard"; f.guardT = rand(0.4, 0.9); }
    else f.mode = "idle";
  }

  switch (f.mode) {
    case "approach": f.vx = dir * S.speed; break;
    case "retreat":  f.vx = -dir * S.speed * 0.8; break;
    case "idle":
    case "guard":    f.vx = 0; break;
    case "jump":
      if (f.onGround) { f.vy = JUMP; f.onGround = false; f.vx = dir * S.speed; }
      f.mode = "approach";
      break;
    case "special":
      if (f.energy >= 100) startAttack(f, "special");
      f.mode = "idle";
      break;
    case "attack":
      if (dist < ATK.punch.range + 14) {
        startAttack(f, Math.random() < 0.55 ? "punch" : "kick");
        f.mode = "idle";
      } else if (dist < ATK.kick.range + 14) {
        startAttack(f, "kick");
        f.mode = "idle";
      } else {
        f.vx = dir * S.speed;
      }
      break;
  }
}

/* ---------- Per-frame fighter update ---------- */
function tick(f, dt) {
  const o = f === player ? enemy : player;

  if (f.flash > 0) f.flash -= dt;
  if (f.stun > 0) f.stun -= dt;
  if (f.chainT > 0) { f.chainT -= dt; if (f.chainT <= 0) f.chain = 0; }
  if (f.ko) f.koT += dt;

  if (f.act) {
    const a = ATK[f.act];
    f.actT += dt;
    if (f.act === "special" && !f.spawned && f.actT >= a.start) {
      f.spawned = true;
      projectiles.push({ x: f.x + f.facing * 40, y: f.y - 80, vx: f.facing * 520, owner: f, life: 1.8 });
      beep(520, 0.25, "sawtooth", 0.05, -300);
    }
    if (f.actT >= a.dur) { f.act = null; f.actT = 0; }
  }

  if (!f.act && f.stun <= 0 && !f.ko && f.onGround) f.facing = o.x >= f.x ? 1 : -1;

  /* Physics */
  f.vy += GRAV * dt;
  f.y += f.vy * dt;
  if (f.y >= GROUND) { f.y = GROUND; f.vy = 0; f.onGround = true; }
  else f.onGround = false;

  if (f.stun > 0 || f.ko) f.vx *= Math.max(0, 1 - 5 * dt);
  else if (f.act && f.onGround) f.vx *= Math.max(0, 1 - 12 * dt);
  if (phase !== "fight" && !f.ko && f.stun <= 0) f.vx = 0;
  f.x = clamp(f.x + f.vx * dt, 36, W - 36);

  f.moving = f.onGround && Math.abs(f.vx) > 20 && !f.act && f.stun <= 0 && !f.ko && !f.block;
  if (f.moving) f.walkT += dt * 10;

  if (f.trail > f.hp) f.trail = Math.max(f.hp, f.trail - 40 * dt);
  else f.trail = f.hp;
}

function separate() {
  const dx = enemy.x - player.x;
  if (Math.abs(enemy.y - player.y) < 60 && Math.abs(dx) < 46) {
    const push = (46 - Math.abs(dx)) / 2;
    const s = dx >= 0 ? 1 : -1;
    player.x = clamp(player.x - s * push, 36, W - 36);
    enemy.x = clamp(enemy.x + s * push, 36, W - 36);
  }
}

/* ---------- Effects ---------- */
function spark(x, y, color, n) {
  for (let i = 0; i < n; i++) {
    particles.push({ x, y, vx: rand(-220, 220), vy: rand(-240, 60), life: rand(0.25, 0.55), max: 0.55, color });
  }
}
function popText(text, x, y, color = "#fff", size = 16) {
  floaters.push({ text, x, y, life: 0.9, color, size });
}
function updateFx(dt) {
  for (const p of particles) { p.x += p.vx * dt; p.y += p.vy * dt; p.vy += 600 * dt; p.life -= dt; }
  particles = particles.filter((p) => p.life > 0);
  for (const f of floaters) { f.y -= 40 * dt; f.life -= dt; }
  floaters = floaters.filter((f) => f.life > 0);
  if (shake > 0) shake -= dt;
}

/* ---------- Round flow ---------- */
function endRound() {
  phase = "roundover";
  phaseT = 3;
  projectiles = [];
  const timeUp = player.hp > 0 && enemy.hp > 0;
  bonusLines = [];

  if (timeUp) {
    bannerText = "TIME!";
    playerWon = player.hp / player.maxHp > enemy.hp / enemy.maxHp;
  } else {
    bannerText = "K.O.!";
    playerWon = enemy.hp <= 0 && player.hp > 0;
  }

  if (playerWon) {
    const koB = timeUp ? 100 : 200;
    const hpB = Math.round(player.hp) * 2;
    const tmB = Math.ceil(Math.max(0, timeLeft)) * 5;
    const pfB = tookDamage ? 0 : 300;
    score += koB + hpB + tmB + pfB;
    bonusLines.push(`${timeUp ? "Time Win" : "K.O."} +${koB}`);
    bonusLines.push(`Health Bonus +${hpB}`);
    bonusLines.push(`Time Bonus +${tmB}`);
    if (pfB) bonusLines.push(`PERFECT! +${pfB}`);
  }
}

function afterRound() {
  if (playerWon) {
    if (stageIdx >= STAGES.length - 1) endGame(true);
    else {
      player.hp = Math.min(100, player.hp + 35); // recover between fights
      startStage(stageIdx + 1);
    }
  } else {
    endGame(false);
  }
}

function endGame(won) {
  phase = won ? "win" : "over";
  if (score > highScore) {
    highScore = score;
    try { localStorage.setItem("shadowStrikeHigh", String(highScore)); } catch (e) {}
  }
  showOverlay(
    won ? "Shadow Master!" : "Defeated",
    won ? "All three rivals have fallen. The shadows bow to you." : "The shadows beat you this time...",
    won ? "Play Again" : "Try Again",
    `Score: ${score}   |   High Score: ${highScore}`
  );
}

/* ---------- Main update ---------- */
function update(dt) {
  updateFx(dt);

  if (phase === "intro") {
    phaseT -= dt;
    tick(player, dt);
    tick(enemy, dt);
    if (phaseT <= 0) { phase = "fight"; fightBannerT = 0.7; }
    return;
  }
  if (phase === "roundover") {
    phaseT -= dt;
    tick(player, dt);
    tick(enemy, dt);
    if (phaseT <= 0) afterRound();
    return;
  }
  if (phase !== "fight") return;

  if (hitStop > 0) { hitStop -= dt; return; }

  fightBannerT -= dt;
  timeLeft -= dt;

  controlPlayer(player, dt);
  controlAI(enemy, player, dt);
  tick(player, dt);
  tick(enemy, dt);
  checkMelee(player, enemy);
  checkMelee(enemy, player);
  updateProjectiles(dt);
  separate();

  if (comboT > 0) { comboT -= dt; if (comboT <= 0) combo = 0; }
  if (player.hp <= 0 || enemy.hp <= 0 || timeLeft <= 0) {
    timeLeft = Math.max(0, timeLeft);
    endRound();
  }
}

/* ============================================================
   DRAWING
   ============================================================ */
const bamboo = Array.from({ length: 16 }, (_, i) => ({ x: i * 54 + rand(-14, 14), w: rand(7, 11) }));

function drawPagoda(cx, base) {
  ctx.fillStyle = "#08050d";
  for (let i = 0; i < 4; i++) {
    const w = 130 - i * 24;
    const y = base - i * 50;
    ctx.fillRect(cx - w * 0.3, y - 42, w * 0.6, 42);
    ctx.beginPath();
    ctx.moveTo(cx - w / 2 - 14, y - 38);
    ctx.quadraticCurveTo(cx - w * 0.3, y - 42, cx, y - 64);
    ctx.quadraticCurveTo(cx + w * 0.3, y - 42, cx + w / 2 + 14, y - 38);
    ctx.closePath();
    ctx.fill();
  }
  ctx.fillRect(cx - 2, base - 3 * 50 - 100, 4, 40);
}

function drawBackground() {
  const S = stage;
  const g = ctx.createLinearGradient(0, 0, 0, GROUND);
  g.addColorStop(0, S.sky[0]);
  g.addColorStop(0.55, S.sky[1]);
  g.addColorStop(1, S.sky[2]);
  ctx.fillStyle = g;
  ctx.fillRect(0, 0, W, H);

  // Sun
  const sg = ctx.createRadialGradient(560, 230, 10, 560, 230, 150);
  sg.addColorStop(0, S.sun);
  sg.addColorStop(0.35, S.sun);
  sg.addColorStop(1, "rgba(255,255,255,0)");
  ctx.fillStyle = sg;
  ctx.beginPath();
  ctx.arc(560, 230, 150, 0, 6.283);
  ctx.fill();

  // Mountains
  ctx.fillStyle = S.mount;
  ctx.beginPath();
  ctx.moveTo(0, GROUND);
  for (const [x, y] of [[0, 300], [90, 250], [180, 300], [300, 220], [420, 300], [520, 260], [650, 320], [760, 240], [800, 280]]) ctx.lineTo(x, y);
  ctx.lineTo(W, GROUND);
  ctx.closePath();
  ctx.fill();

  // Scenery silhouettes
  if (S.scene === "pagoda") {
    drawPagoda(140, GROUND);
  } else if (S.scene === "bamboo") {
    ctx.fillStyle = "#061a16";
    for (const b of bamboo) {
      ctx.fillRect(b.x, 0, b.w, GROUND);
      for (let y = 40; y < GROUND; y += 62) ctx.fillRect(b.x - 2, y, b.w + 4, 3);
    }
  } else {
    ctx.fillStyle = "#12040a";
    ctx.fillRect(225, 140, 26, GROUND - 140);
    ctx.fillRect(549, 140, 26, GROUND - 140);
    ctx.beginPath();
    ctx.moveTo(180, 118);
    ctx.quadraticCurveTo(400, 150, 620, 118);
    ctx.lineTo(620, 142);
    ctx.quadraticCurveTo(400, 172, 180, 142);
    ctx.closePath();
    ctx.fill();
    ctx.fillRect(210, 175, 380, 14);
  }

  // Floor
  ctx.fillStyle = S.ground;
  ctx.fillRect(0, GROUND, W, H - GROUND);
  ctx.fillStyle = "rgba(255,255,255,0.12)";
  ctx.fillRect(0, GROUND, W, 2);
  ctx.strokeStyle = "rgba(0,0,0,0.35)";
  ctx.lineWidth = 2;
  for (let i = 0; i <= 16; i++) {
    ctx.beginPath();
    ctx.moveTo(i * 50, GROUND);
    ctx.lineTo((i * 50 - 400) * 1.6 + 400, H);
    ctx.stroke();
  }
}

/* Two-bone inverse kinematics for knees and elbows */
function limb(ox, oy, tx, ty, l1, l2, dir) {
  let dx = tx - ox, dy = ty - oy;
  let d = Math.hypot(dx, dy);
  const maxD = l1 + l2 - 0.5;
  if (d > maxD) { dx *= maxD / d; dy *= maxD / d; d = maxD; tx = ox + dx; ty = oy + dy; }
  if (d < 1) d = 1;
  const a = (l1 * l1 - l2 * l2 + d * d) / (2 * d);
  const h = Math.sqrt(Math.max(0, l1 * l1 - a * a));
  const jx = ox + (dx * a) / d + (-dy / d) * h * dir;
  const jy = oy + (dy * a) / d + (dx / d) * h * dir;
  ctx.beginPath();
  ctx.moveTo(ox, oy);
  ctx.lineTo(jx, jy);
  ctx.lineTo(tx, ty);
  ctx.stroke();
}

function drawFighter(f) {
  const a = f.act ? ATK[f.act] : null;
  const t = a ? Math.min(1, f.actT / a.dur) : 0;
  const ext = Math.sin(t * Math.PI);
  const hurt = f.stun > 0 || f.ko;
  const accent = f.isPlayer ? "#4df3ff" : stage.accent;

  let lean = 0, hipY = -58, shY = -105;
  let ff = { x: 18, y: 0 }, bf = { x: -18, y: 0 };
  let hf = [26, 2], hb = [12, 12];
  const bob = (!f.act && !hurt && f.onGround && !f.moving && !f.block) ? Math.sin(clock * 5 + f.ph) * 2 : 0;

  if (hurt) {
    lean = -10; hf = [-6, 26]; hb = [-16, 20];
    ff = { x: 14, y: 0 }; bf = { x: -22, y: 0 };
  } else if (a) {
    if (f.act === "punch") {
      lean = 6 * ext; hf = [20 + ext * 52, 4]; hb = [10, 12];
    } else if (f.act === "kick") {
      lean = -8 * ext;
      ff = { x: 16 + ext * 52, y: hipY + 22 - ext * 30 };
      bf = { x: -14, y: 0 };
      hf = [14, 10]; hb = [-10, 16];
    } else {
      const wind = t < 0.43;
      lean = wind ? -5 : 8;
      hf = wind ? [-8, 12] : [52, -2];
      hb = wind ? [2, 16] : [46, 8];
      hipY = -52; shY = -98;
      ff = { x: 24, y: 0 }; bf = { x: -24, y: 0 };
    }
  } else if (f.block) {
    hipY = -50; shY = -98; lean = -2;
    ff = { x: 22, y: 0 }; bf = { x: -20, y: 0 };
    hf = [24, -14]; hb = [14, -6];
  } else if (!f.onGround) {
    ff = { x: 16, y: -32 }; bf = { x: -12, y: -20 };
    hf = [20, 6]; hb = [6, 14];
  } else if (f.moving) {
    const s = Math.sin(f.walkT), c = Math.cos(f.walkT);
    ff = { x: 18 + s * 24, y: -Math.max(0, c) * 12 };
    bf = { x: -18 - s * 24, y: -Math.max(0, -c) * 12 };
  }

  const sx = lean, sy = shY + bob, hy0 = hipY + bob * 0.5;

  // Ground shadow
  ctx.fillStyle = "rgba(0,0,0,0.35)";
  ctx.beginPath();
  ctx.ellipse(f.x, GROUND + 4, Math.max(14, 34 - (GROUND - f.y) * 0.1), 7, 0, 0, 6.283);
  ctx.fill();

  ctx.save();
  ctx.translate(f.x, f.y);
  if (f.ko) ctx.rotate(-f.facing * Math.min(1, f.koT / 0.5) * 1.45);
  ctx.scale(f.facing, 1);

  const col = f.flash > 0 && Math.floor(clock * 40) % 2 === 0 ? "#ffffff" : "#05040a";
  ctx.lineCap = "round";
  ctx.lineJoin = "round";
  ctx.strokeStyle = col;
  ctx.fillStyle = col;
  const charged = f.energy >= 100 && !f.ko;
  ctx.shadowColor = charged ? "#ffd54a" : accent;
  ctx.shadowBlur = charged ? 22 : 9;

  // Legs, arms, torso, head
  ctx.lineWidth = 11;
  limb(0, hy0, ff.x, ff.y, 30, 30, -1);
  limb(0, hy0, bf.x, bf.y, 30, 30, -1);
  limb(sx, sy, sx + hf[0], sy + hf[1], 28, 28, 1);
  limb(sx, sy, sx + hb[0], sy + hb[1], 28, 28, 1);
  ctx.lineWidth = 16;
  ctx.beginPath();
  ctx.moveTo(0, hy0);
  ctx.lineTo(sx, sy);
  ctx.stroke();
  const hx = sx * 1.3 + 3, hy = sy - 19;
  ctx.beginPath();
  ctx.arc(hx, hy, 14, 0, 6.283);
  ctx.fill();

  // Scarf and glowing eye
  ctx.shadowBlur = 0;
  ctx.strokeStyle = accent;
  ctx.lineWidth = 4;
  const fl = Math.sin(clock * 9 + f.ph) * 5 + (f.moving ? 8 : 0);
  ctx.beginPath();
  ctx.moveTo(hx - 10, hy - 2);
  ctx.quadraticCurveTo(hx - 26 - fl, hy + 2, hx - 38 - fl, hy + 10 + fl * 0.4);
  ctx.stroke();
  ctx.fillStyle = accent;
  ctx.fillRect(hx + 3, hy - 3, 8, 3);

  ctx.restore();
}

function drawProjectiles() {
  for (const p of projectiles) {
    const color = p.owner.isPlayer ? "#4df3ff" : stage.accent;
    ctx.save();
    ctx.translate(p.x, p.y);
    ctx.scale(Math.sign(p.vx), 1);
    ctx.lineCap = "round";
    ctx.shadowColor = color;
    ctx.shadowBlur = 18;
    ctx.strokeStyle = color;
    ctx.lineWidth = 9;
    ctx.beginPath();
    ctx.arc(-14, 0, 36, -1.0, 1.0);
    ctx.stroke();
    ctx.strokeStyle = "#ffffff";
    ctx.lineWidth = 3;
    ctx.beginPath();
    ctx.arc(-14, 0, 36, -1.0, 1.0);
    ctx.stroke();
    ctx.restore();
  }
}

function drawFx() {
  for (const p of particles) {
    ctx.globalAlpha = Math.max(0, p.life / p.max);
    ctx.fillStyle = p.color;
    ctx.fillRect(p.x, p.y, 3, 3);
  }
  ctx.globalAlpha = 1;
  ctx.textAlign = "center";
  for (const f of floaters) {
    ctx.globalAlpha = Math.min(1, f.life / 0.4);
    ctx.font = `bold ${f.size}px 'Trebuchet MS', sans-serif`;
    ctx.lineWidth = 4;
    ctx.strokeStyle = "#000";
    ctx.strokeText(f.text, f.x, f.y);
    ctx.fillStyle = f.color;
    ctx.fillText(f.text, f.x, f.y);
  }
  ctx.globalAlpha = 1;
}

function bigText(txt, y, size, color) {
  ctx.textAlign = "center";
  ctx.font = `${size}px Impact, 'Arial Black', sans-serif`;
  ctx.lineWidth = 8;
  ctx.strokeStyle = "#000";
  ctx.strokeText(txt, W / 2, y);
  ctx.fillStyle = color;
  ctx.fillText(txt, W / 2, y);
}
function smallText(txt, x, y, size, color, align = "center") {
  ctx.textAlign = align;
  ctx.font = `bold ${size}px 'Trebuchet MS', sans-serif`;
  ctx.lineWidth = 4;
  ctx.strokeStyle = "#000";
  ctx.strokeText(txt, x, y);
  ctx.fillStyle = color;
  ctx.fillText(txt, x, y);
}

function drawBar(x, y, w, h, pct, trail, color, rtl) {
  ctx.fillStyle = "rgba(0,0,0,0.6)";
  ctx.fillRect(x, y, w, h);
  const tw = w * clamp(trail, 0, 1), pw = w * clamp(pct, 0, 1);
  ctx.fillStyle = "#ffffff";
  ctx.fillRect(rtl ? x + w - tw : x, y, tw, h);
  ctx.fillStyle = color;
  ctx.fillRect(rtl ? x + w - pw : x, y, pw, h);
  ctx.strokeStyle = "#ffe9cc";
  ctx.lineWidth = 2;
  ctx.strokeRect(x, y, w, h);
}

function drawHUD() {
  const bw = 330;
  drawBar(20, 24, bw, 20, player.hp / player.maxHp, player.trail / player.maxHp, "#33e07a", false);
  drawBar(W - 20 - bw, 24, bw, 20, enemy.hp / enemy.maxHp, enemy.trail / enemy.maxHp, "#ff4d4d", true);
  smallText("YOU", 20, 18, 14, "#4df3ff", "left");
  smallText(stage.enemy.toUpperCase(), W - 20, 18, 14, stage.accent, "right");

  // Energy bars
  const ew = 190;
  const pFull = player.energy >= 100, eFull = enemy.energy >= 100;
  drawBar(20, 50, ew, 8, player.energy / 100, player.energy / 100, pFull && Math.floor(clock * 6) % 2 ? "#ffd54a" : "#4dc3ff", false);
  drawBar(W - 20 - ew, 50, ew, 8, enemy.energy / 100, enemy.energy / 100, eFull ? "#ffd54a" : "#4dc3ff", true);
  if (pFull) smallText("SPECIAL READY (U)", 20 + ew + 8, 58, 12, "#ffd54a", "left");

  // Timer
  ctx.fillStyle = "rgba(0,0,0,0.55)";
  ctx.beginPath();
  ctx.arc(W / 2, 36, 28, 0, 6.283);
  ctx.fill();
  ctx.strokeStyle = "#ffe9cc";
  ctx.lineWidth = 2;
  ctx.stroke();
  smallText(String(Math.max(0, Math.ceil(timeLeft))), W / 2, 47, 28, timeLeft < 10 ? "#ff6b6b" : "#ffffff");

  // Score and info
  smallText(`Score: ${score}`, 20, 84, 15, "#ffe9cc", "left");
  smallText(`Best: ${highScore}`, W - 20, 84, 15, "#ffe9cc", "right");
  if (combo >= 2 && comboT > 0) smallText(`${combo} HIT COMBO!`, W / 2, 90, 20, "#ffd54a");
  smallText(`Stage ${stageIdx + 1}/${STAGES.length}  -  ${stage.name}`, W / 2, H - 14, 13, "#ffe9cc");
}

function drawBanner() {
  if (phase === "intro") {
    if (phaseT > 0.9) {
      bigText(`STAGE ${stageIdx + 1}`, H / 2 - 30, 58, "#ffd27a");
      smallText(`${stage.name}  -  vs ${stage.enemy}`, W / 2, H / 2 + 14, 20, "#ffffff");
    } else {
      bigText("FIGHT!", H / 2 - 10, 76, "#ff5a3c");
    }
  } else if (phase === "fight" && fightBannerT > 0) {
    ctx.globalAlpha = clamp(fightBannerT / 0.4, 0, 1);
    bigText("FIGHT!", H / 2 - 10, 76, "#ff5a3c");
    ctx.globalAlpha = 1;
  } else if (phase === "roundover") {
    bigText(bannerText, H / 2 - 50, 80, playerWon ? "#ffd27a" : "#ff6b6b");
    if (playerWon) {
      bonusLines.forEach((line, i) => smallText(line, W / 2, H / 2 - 4 + i * 24, 18, line.startsWith("PERFECT") ? "#ffd54a" : "#ffffff"));
    } else {
      smallText("You were defeated...", W / 2, H / 2 - 4, 20, "#ffffff");
    }
  }
}

function render() {
  ctx.save();
  if (shake > 0) ctx.translate(rand(-1, 1) * shake * 18, rand(-1, 1) * shake * 18);
  drawBackground();
  if (player && enemy) {
    drawFighter(enemy);
    drawFighter(player);
  }
  drawProjectiles();
  drawFx();
  ctx.restore();
  if (phase !== "menu" && player && enemy) {
    drawHUD();
    drawBanner();
  }
}

/* ---------- Main loop ---------- */
function loop(now) {
  const dt = Math.min(0.033, (now - lastTime) / 1000 || 0);
  lastTime = now;
  clock += dt;
  if (phase !== "paused") update(dt);
  render();
  requestAnimationFrame(loop);
}

// Menu preview: two idle fighters behind the title screen
stage = STAGES[0];
player = makeFighter(210, 1, true, 100);
enemy = makeFighter(590, -1, false, 100);
requestAnimationFrame(loop);