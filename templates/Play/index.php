<?php
/**
 * Aim trainer (/play), 3D since 2026-12-26: first person on cl_aim (a small range of its own) with the
 * map viewer's game kit (webroot/map3d: walk.js, game.js, aim3d.js hit tests,
 * trainer.js targets). Full window, no site layout, as /run. The crosshair
 * stays in the middle and the mouse turns the view with AssaultCube's own
 * sensitivity (the player types their AC sensitivity and mouse DPI). Rules,
 * numbers and checks: App\Service\AimTrainer - the page reports every shot
 * and grenade, the server replays and scores the round.
 *
 * @var \App\View\AppView $this
 * @var array $week
 * @var array $allTime
 * @var array $trackWeek the tracking game's boards
 * @var array $trackAll
 * @var string|null $linkCode
 * @var \App\Model\Entity\Player|null $authPlayer
 */
use App\Service\AimTrainer;

$csrf = (string)$this->request->getAttribute('csrfToken');
$ogSite = rtrim((string)\Cake\Core\Configure::read('Ladder.discord.site') ?: 'https://cubeladder.ovh', '/');
$ogText = sprintf('%d seconds in 3D on %s with the pistol or the sniper rifle and %d grenades, or tracking a moving player with the submachine gun - with your AssaultCube sensitivity. Weekly and all-time boards.',
    AimTrainer::ROUND_SECONDS, AimTrainer::MAP, AimTrainer::GRENADES);
$rules = [
    'roundMs' => AimTrainer::ROUND_MS, 'countdownMs' => AimTrainer::COUNTDOWN_MS, 'map' => AimTrainer::MAP,
    'weapons' => AimTrainer::WEAPONS, 'health' => AimTrainer::HEALTH,
    'spawnFirstMs' => AimTrainer::SPAWN_FIRST_MS, 'spawnStepMs' => AimTrainer::SPAWN_STEP_MS, 'spawnMinMs' => AimTrainer::SPAWN_MIN_MS,
    'lifeMs' => AimTrainer::LIFE_MS, 'trackPhaseMs' => AimTrainer::TRACK_PHASE_MS, 'grenades' => AimTrainer::GRENADES, 'fuseMs' => AimTrainer::NADE_FUSE_MS,
    'points' => ['pistolBody' => AimTrainer::POINTS_PISTOL_BODY, 'pistolHead' => AimTrainer::POINTS_PISTOL_HEAD, 'sniperBody' => AimTrainer::POINTS_SNIPER_BODY, 'sniperHead' => AimTrainer::POINTS_SNIPER_HEAD,
        'kill' => AimTrainer::POINTS_KILL, 'streak' => AimTrainer::POINTS_STREAK, 'every' => AimTrainer::STREAK,
        'gib' => AimTrainer::POINTS_GIB, 'multiGib' => AimTrainer::POINTS_MULTI_GIB],
];
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrfToken" content="<?= h($csrf) ?>">
<title>Aim trainer · cubeLadder</title>
<meta name="description" content="<?= h($ogText) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="cubeLadder">
<meta property="og:title" content="Aim trainer · cubeLadder">
<meta property="og:description" content="<?= h($ogText) ?>">
<meta property="og:url" content="<?= h($ogSite . '/play') ?>">
<meta property="og:image" content="<?= h($ogSite . '/previews/play?v=' . substr(md5((string)json_encode((new AimTrainer())->card())), 0, 8)) ?>">
<meta property="og:image:width" content="<?= \App\Service\HallOfFameImage::WIDTH ?>">
<meta property="og:image:height" content="<?= \App\Service\HallOfFameImage::HEIGHT ?>">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="/favicon.ico">
<style>
  :root { --gold: #f5c242; --ink: #e9ecf2; --dim: #8a93a6; --line: #2a3142; --panel: rgba(16,19,27,.88); --red: #ff5a4d; --blue: #5aa2ff; }
  html, body { margin: 0; height: 100%; overflow: hidden; background: #0b0d12; color: var(--ink); font: 15px/1.45 system-ui, -apple-system, "Segoe UI", sans-serif; }
  canvas#view { display: block; width: 100vw; height: 100vh; }
  [hidden] { display: none !important; }
  .ov { position: fixed; inset: 0; display: flex; align-items: center; justify-content: center; background: radial-gradient(ellipse at center, rgba(8,10,14,.35), rgba(8,10,14,.78)); }
  .card { background: var(--panel); border: 1px solid var(--line); border-radius: 16px; padding: 24px 28px; box-sizing: border-box; backdrop-filter: blur(10px);
    box-shadow: 0 24px 80px rgba(0,0,0,.55); width: min(1060px, calc(100vw - 28px)); max-height: calc(100vh - 28px); overflow: auto; }
  .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; }
  h1 { margin: 0; font-size: 34px; font-weight: 900; letter-spacing: .01em; line-height: 1.1; }
  h1 em { font-style: normal; color: var(--gold); }
  .kicker { font: 700 11px/1 ui-monospace, monospace; letter-spacing: .28em; color: var(--gold); text-transform: uppercase; margin-bottom: 8px; }
  .muted { color: var(--dim); font-size: 13px; }
  a.home { flex: none; padding: 7px 12px; border-radius: 8px; border: 1px solid var(--line); background: #171b25; color: var(--gold); text-decoration: none; font-weight: 700; font-size: 14px; white-space: nowrap; }
  a.home:hover { border-color: var(--gold); }
  .cols { display: grid; grid-template-columns: 1.15fr 1fr; gap: 22px; margin-top: 18px; }
  @media (max-width: 860px) { .cols { grid-template-columns: 1fr; } }
  h3 { margin: 0 0 8px; font-size: 12px; letter-spacing: .14em; text-transform: uppercase; color: var(--dim); font-weight: 700; display: flex; justify-content: space-between; gap: 8px; }
  h3 small { text-transform: none; letter-spacing: 0; font-weight: 400; }
  .weapons { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; }
  .weapons button { text-align: left; padding: 12px 14px; border-radius: 12px; border: 1px solid var(--line); background: #151923; color: inherit; cursor: pointer; font: inherit; transition: border-color .12s, background .12s, transform .12s; }
  .weapons button:hover { transform: translateY(-1px); border-color: #46506a; }
  .weapons button.on { border-color: var(--gold); background: linear-gradient(180deg, #2b2513, #1a1810); }
  .weapons b { display: block; font-size: 16px; }
  .weapons i { display: block; font: 700 9px ui-monospace, monospace; letter-spacing: .18em; color: var(--gold); font-style: normal; text-transform: uppercase; margin-bottom: 3px; }
  @media (max-width: 620px) { .weapons { grid-template-columns: 1fr; } }
  .weapons small { display: block; color: var(--dim); font-size: 12px; margin-top: 2px; }
  .box { border: 1px solid var(--line); border-radius: 12px; padding: 14px; margin-top: 14px; background: rgba(21,25,35,.7); }
  .fields { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; }
  label { display: block; font-size: 12px; color: var(--dim); }
  label span.v { float: right; color: var(--ink); font-variant-numeric: tabular-nums; }
  input[type=number], select { width: 100%; box-sizing: border-box; margin-top: 4px; padding: 8px 9px; border-radius: 8px; border: 1px solid var(--line); background: #0f1219; color: var(--ink); font: 600 15px ui-monospace, monospace; }
  input[type=number]:focus, select:focus { outline: 2px solid var(--gold); outline-offset: 1px; }
  input[type=range] { width: 100%; margin: 6px 0 0; accent-color: var(--gold); }
  input[type=color] { width: 100%; height: 34px; margin-top: 4px; padding: 2px; border-radius: 8px; border: 1px solid var(--line); background: #0f1219; }
  .cm { margin-top: 10px; font-size: 13px; color: var(--dim); } .cm b { color: var(--gold); font: 800 16px ui-monospace, monospace; }
  .xh { display: grid; grid-template-columns: 96px 1fr; gap: 14px; align-items: start; }
  .xh canvas { width: 96px; height: 96px; border-radius: 10px; border: 1px solid var(--line); background: linear-gradient(135deg, #7fa7d6 0 34%, #e2b81f 34% 62%, #2f5a22 62% 100%); }
  .xh .fields { grid-template-columns: repeat(3, 1fr); }
  .go { display: block; width: 100%; margin-top: 16px; padding: 17px; font-size: 21px; font-weight: 900; letter-spacing: .08em; border: 0; border-radius: 12px; background: linear-gradient(180deg, #ffd45e, #f0b422); color: #14161c; cursor: pointer; box-shadow: 0 8px 24px rgba(245,194,66,.25); }
  .go:hover { filter: brightness(1.06); } .go:disabled { opacity: .55; cursor: wait; }
  .go:focus-visible { outline: 3px solid #fff; outline-offset: 2px; }
  .sec { background: #232a3a; color: var(--ink); font-size: 14px; padding: 10px 14px; border: 0; border-radius: 8px; cursor: pointer; font-weight: 600; }
  table { width: 100%; border-collapse: collapse; font-size: 14px; font-variant-numeric: tabular-nums; }
  th { font-size: 10px; letter-spacing: .08em; text-transform: uppercase; color: #6b7385; font-weight: 600; text-align: right; padding: 0 4px 4px; }
  th.l { text-align: left; }
  td { padding: 5px 4px; border-top: 1px solid #222838; }
  td.n { color: #6b7385; width: 1.6em; } td.s { text-align: right; font-weight: 800; color: var(--gold); } td.c { text-align: right; color: #c9cfdb; }
  td.w { color: var(--dim); font: 700 10px ui-monospace, monospace; letter-spacing: .06em; }
  tr.me td { background: rgba(245,194,66,.1); }
  td a { color: inherit; text-decoration: none; } td a:hover { color: #7fb0ff; }
  .empty { color: var(--dim); font-size: 13px; margin: 4px 0; }
  .keys { margin: 12px 0 0; font-size: 13px; color: #c9cfdb; line-height: 1.9; }
  kbd { display: inline-block; min-width: 1.4em; padding: 1px 6px; border: 1px solid #3a4152; border-bottom-width: 2px; border-radius: 5px; font: 600 12px ui-monospace, monospace; text-align: center; background: #171b25; }
  .code { font: 800 26px ui-monospace, monospace; color: var(--gold); letter-spacing: .08em; user-select: all; }
  .err { color: #ff8a7a; font-weight: 600; }
  .row { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 16px; align-items: center; } .row .go { margin-top: 0; flex: 1; }

  /* ---- in the game ---- */
  #hud { position: fixed; inset: 0; pointer-events: none; font-variant-numeric: tabular-nums; }
  #top { position: absolute; top: 14px; left: 50%; transform: translateX(-50%); display: flex; gap: 10px; align-items: stretch; }
  .pill { background: rgba(10,12,18,.62); border: 1px solid rgba(255,255,255,.12); border-radius: 12px; padding: 6px 16px; text-align: center; backdrop-filter: blur(4px); min-width: 86px; }
  .pill small { display: block; font: 700 9px/1.2 ui-monospace, monospace; letter-spacing: .2em; color: var(--dim); text-transform: uppercase; }
  .pill b { font: 800 28px/1.15 ui-monospace, monospace; color: #fff; }
  #score b { color: var(--gold); } #timer.low b { color: var(--red); }
  #bar { position: absolute; top: 0; left: 0; height: 3px; background: var(--gold); width: 100%; transform-origin: left; }
  #ammo { position: absolute; bottom: 20px; right: 26px; text-align: right; text-shadow: 0 2px 6px #000; }
  #ammo b { font: 800 40px/1 ui-monospace, monospace; color: #fff; } 
  #ammo small { display: block; font: 700 11px ui-monospace, monospace; letter-spacing: .16em; color: var(--dim); text-transform: uppercase; margin-top: 2px; }
  #nades { position: absolute; bottom: 22px; left: 26px; display: flex; gap: 6px; align-items: center; font: 700 11px ui-monospace, monospace; letter-spacing: .16em; color: var(--dim); text-transform: uppercase; text-shadow: 0 2px 6px #000; }
  #nades i { width: 14px; height: 18px; border-radius: 5px 5px 7px 7px; background: #7d9a4a; border: 1px solid #1c2410; box-shadow: inset 0 -5px 0 rgba(0,0,0,.25); }
  #nades i.used { background: transparent; border-color: rgba(255,255,255,.25); box-shadow: none; }
  #xhair { position: absolute; left: 50%; top: 50%; width: 96px; height: 96px; margin: -48px 0 0 -48px; }
  #hit { position: absolute; left: 50%; top: 50%; width: 44px; height: 44px; margin: -22px 0 0 -22px; opacity: 0; }
  #hit.on { animation: hit .22s ease-out; } #hit.kill path { stroke: var(--red); stroke-width: 3; }
  @keyframes hit { from { opacity: 1; transform: scale(.75); } to { opacity: 0; transform: scale(1.25); } }
  #feed { position: absolute; left: 50%; top: calc(50% + 62px); transform: translateX(-50%); text-align: center; }
  #feed div { font: 800 17px ui-monospace, monospace; color: var(--gold); text-shadow: 0 2px 6px #000; animation: pop .9s ease-out forwards; white-space: nowrap; }
  #feed div.head { color: var(--red); } #feed div.gib { color: #ffb347; } #feed div.bad { color: #9aa3b5; font-size: 13px; }
  @keyframes pop { 0% { opacity: 0; transform: translateY(8px) scale(.9); } 15% { opacity: 1; transform: none; } 70% { opacity: 1; } 100% { opacity: 0; transform: translateY(-14px); } }
  #streak { position: absolute; top: 84px; left: 50%; transform: translateX(-50%); font: 800 13px ui-monospace, monospace; letter-spacing: .2em; color: var(--gold); text-shadow: 0 2px 6px #000; text-transform: uppercase; }
  #count { position: absolute; top: 36%; left: 50%; transform: translate(-50%, -50%); font: 900 150px system-ui, sans-serif; color: #fff; text-shadow: 0 6px 30px rgba(0,0,0,.7); }
  #scope { position: fixed; inset: 0; pointer-events: none;
    background: radial-gradient(circle at center, transparent 0, transparent 34vh, rgba(0,0,0,.92) 34.4vh, #000 36vh); }
  #scope::before, #scope::after { content: ""; position: absolute; background: rgba(0,0,0,.8); }
  #scope::before { left: 50%; top: calc(50% - 34vh); width: 1px; height: 68vh; } #scope::after { top: 50%; left: calc(50% - 34vh); height: 1px; width: 68vh; }
  #rawnote { position: absolute; bottom: 8px; left: 50%; transform: translateX(-50%); font: 600 10px ui-monospace, monospace; color: rgba(255,255,255,.45); letter-spacing: .08em; }
  .big { font: 900 76px/1 ui-monospace, monospace; color: var(--gold); margin: 6px 0 2px; }
  .stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-top: 14px; }
  .stats div { border: 1px solid var(--line); border-radius: 10px; padding: 9px 10px; background: rgba(21,25,35,.7); }
  .stats small { display: block; font: 700 9px ui-monospace, monospace; letter-spacing: .16em; color: var(--dim); text-transform: uppercase; }
  .stats b { font: 800 22px ui-monospace, monospace; }
  @media (max-width: 620px) { .stats { grid-template-columns: repeat(2, 1fr); } .fields, .xh .fields { grid-template-columns: repeat(2, 1fr); } h1 { font-size: 26px; } }
  @media (prefers-reduced-motion: reduce) { #feed div, #hit.on { animation-duration: .01s; } }
</style>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pako/2.1.0/pako.min.js"></script>
<script type="importmap">
{ "imports": {
  "three": "https://unpkg.com/three@0.170.0/build/three.module.js",
  "three/addons/": "https://unpkg.com/three@0.170.0/examples/jsm/"
} }
</script>
</head>
<body>
<canvas id="view"></canvas>

<div id="scope" hidden></div>
<div id="hud" hidden>
  <div id="bar"></div>
  <div id="top">
    <div class="pill" id="timer"><small>Time</small><b>0:45</b></div>
    <div class="pill" id="score"><small>Points</small><b>0</b></div>
    <div class="pill" id="acc"><small>Accuracy</small><b>&ndash;</b></div>
  </div>
  <div id="streak"></div>
  <canvas id="xhair" width="192" height="192"></canvas>
  <svg id="hit" viewBox="0 0 44 44" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round"><path d="M6 6l9 9M38 6l-9 9M6 38l9-9M38 38l-9-9"/></svg>
  <div id="feed"></div>
  <div id="count" hidden></div>
  <div id="nades"></div>
  <div id="ammo"><b>&infin;</b><small></small></div>
  <div id="rawnote"></div>
</div>

<!-- menu -->
<div class="ov" id="menu"><div class="card">
  <div class="head">
    <div><div class="kicker">cubeLadder &middot; <?= h(AimTrainer::MAP) ?></div><h1>Aim <em>trainer</em></h1></div>
    <a class="home" href="/">&#8592; Home</a>
  </div>
  <div class="muted" style="margin-top:6px"><?= AimTrainer::ROUND_SECONDS ?> seconds in first person, as in AssaultCube: the crosshair stays in the middle and your mouse turns the view &ndash;
    with your own AC sensitivity. Two games: <b>aim</b> (pistol or sniper rifle, players come up near and far, some stand, some strafe) and <b>tracking</b> (submachine gun, one player who keeps moving). Desktop with a mouse. Just for fun &ndash; not part of the ladder.</div>

  <div class="cols">
    <div>
      <h3>Game and weapon</h3>
      <div class="weapons" id="weapons">
        <button type="button" data-weapon="pistol"><i>Aim</i><b>Pistol</b><small>semi-automatic: one shot a click &middot; a headshot kills, the body takes <?= (int)ceil(AimTrainer::HEALTH / AimTrainer::WEAPONS['pistol']['damage']) ?></small></button>
        <button type="button" data-weapon="sniper"><i>Aim</i><b>Sniper rifle</b><small>AD-81 &middot; hold the right mouse button for the scope &middot; a headshot kills, the body takes two</small></button>
        <button type="button" data-weapon="track"><i>Tracking</i><b>Submachine gun</b><small>automatic &middot; one player who never dies and never stands still: stay on them. Faster every <?= AimTrainer::TRACK_PHASE_MS / 1000 ?> seconds</small></button>
      </div>

      <div class="box">
        <h3>Your mouse <small>as in AssaultCube</small></h3>
        <div class="fields">
          <label>AC sensitivity<input type="number" id="sens" min="0.1" max="100" step="0.01"></label>
          <label>Mouse DPI<input type="number" id="dpi" min="100" max="32000" step="50"></label>
          <label>Field of view <span class="v" id="fovv"></span><input type="range" id="fov" min="75" max="120" step="1"></label>
        </div>
        <div class="cm">That is <b id="cm">&ndash;</b> cm of mouse way for a full turn. <span id="rawstate"></span></div>
        <div class="muted" style="margin-top:6px">Type <kbd>/sensitivity</kbd> in AssaultCube to see your value (default 3). The trainer turns exactly as far per mouse step as the game does;
          the scope halves it, as AC's default.</div>
      </div>

      <div class="box">
        <h3>Crosshair</h3>
        <div class="xh">
          <canvas id="xprev" width="192" height="192"></canvas>
          <div class="fields">
            <label>Style<select id="xstyle"><option value="cross">Cross</option><option value="ac">AssaultCube</option><option value="dot">Dot</option><option value="t">T shape</option></select></label>
            <label>Colour<input type="color" id="xcolor"></label>
            <label>Outline<select id="xoutline"><option value="1">on</option><option value="0">off</option></select></label>
            <label>Size <span class="v" id="xsizev"></span><input type="range" id="xsize" min="2" max="30" step="1"></label>
            <label>Gap <span class="v" id="xgapv"></span><input type="range" id="xgap" min="0" max="16" step="1"></label>
            <label>Thickness <span class="v" id="xthickv"></span><input type="range" id="xthick" min="1" max="8" step="1"></label>
          </div>
        </div>
      </div>

      <div class="keys"><kbd>Left mouse</kbd> fire &nbsp; <kbd>Right mouse</kbd> hold: scope (sniper), grenade (pistol) &nbsp; <kbd>G</kbd> or <kbd>middle mouse</kbd> grenade &nbsp; <kbd>Esc</kbd> pause</div>
      <button class="go" id="play" type="button" disabled>LOADING&hellip;</button>
      <div class="muted" style="margin-top:8px" id="who">
        <?= $authPlayer
            ? 'You play as <b style="color:#e9ecf2">' . h($authPlayer->name) . '</b>: your best round goes on the boards.'
            : 'You play as a guest: your score counts only for you.' ?>
      </div>
    </div>

    <div>
      <?php if (!$authPlayer && $linkCode): ?>
      <!-- not recognised: prove who you are with a code in the game chat (PlayerLink); the page waits for it -->
      <div class="box" style="margin-top:0;margin-bottom:14px">
        <h3>Get on the board <small>playing as guest</small></h3>
        <div class="muted">Say this in the chat of any game on a cubeLadder server:</div>
        <div class="code"><?= h($linkCode) ?></div>
        <div class="muted">The servers' logs are read every 10 minutes; this page recognises you by itself. The code is valid for <?= \App\Service\PlayerLink::VALID_HOURS ?> hours.</div>
      </div>
      <?php endif; ?>
      <h3><span>This week &middot; <span class="modename"></span></span> <small>resets Monday 00:00 UTC</small></h3>
      <div id="week"></div>
      <h3 style="margin-top:18px"><span>All time &middot; <span class="modename"></span></span> <small id="hofnote">the top 10 are in the <a href="/players/hall_of_fame/aim-trainer" style="color:#7fb0ff">Hall of Fame</a></small></h3>
      <div id="all"></div>
      <div class="box">
        <h3>Points</h3>
        <div class="muted" style="color:#c9cfdb">
          pistol body <b><?= AimTrainer::POINTS_PISTOL_BODY ?></b> &middot; pistol headshot <b><?= AimTrainer::POINTS_PISTOL_HEAD ?></b><br>
          sniper body <b><?= AimTrainer::POINTS_SNIPER_BODY ?></b> &middot; sniper headshot <b><?= AimTrainer::POINTS_SNIPER_HEAD ?></b><br>
          every kill <b>+<?= AimTrainer::POINTS_KILL ?></b> &middot; grenade gib <b><?= AimTrainer::POINTS_GIB ?></b>, each more with the same grenade <b>+<?= AimTrainer::POINTS_MULTI_GIB ?></b><br>
          tracking: every hit scores the speed level, <b>1</b> to <b><?= (int)ceil(AimTrainer::ROUND_MS / AimTrainer::TRACK_PHASE_MS) ?></b><br>
          <?= AimTrainer::STREAK ?> in a row without one getting away <b>+<?= AimTrainer::POINTS_STREAK ?></b> &middot; <?= AimTrainer::GRENADES ?> grenades a round &middot; no reloading
        </div>
        <div class="muted" style="margin-top:6px">A target stays <?= number_format(AimTrainer::LIFE_MS / 1000, 1) ?> seconds. The server replays every round from its shots; the score is its own.</div>
      </div>
    </div>
  </div>
</div></div>

<!-- pause -->
<div class="ov" id="pause" hidden><div class="card" style="width:min(460px,calc(100vw - 28px));text-align:center">
  <h1>Paused</h1>
  <div class="muted" style="margin-top:6px">The clock keeps running.</div>
  <button class="go" id="resume" type="button">&#9654; Continue</button>
  <div class="muted" style="margin-top:6px">or click anywhere &middot; Enter</div>
  <div class="row" style="justify-content:center"><button class="sec" id="giveup" type="button">Give up</button></div>
  <div class="muted err" id="pausemsg"></div>
</div></div>

<!-- result -->
<div class="ov" id="result" hidden><div class="card" style="width:min(720px,calc(100vw - 28px))">
  <div id="resbody"></div>
  <div class="row"><button class="go" id="again" type="button">PLAY AGAIN</button><button class="sec" id="tomenu" type="button">Settings &amp; boards</button><a class="home" href="/">&#8592; Home</a></div>
</div></div>

<script type="module">
import * as THREE from "three";
import { loadMap } from "/map3d/cgz.js";
import { Viewer } from "/map3d/viewer.js";
import { Walker } from "/map3d/walk.js";
import { GameKit, crosshairImage } from "/map3d/game.js";
import { raycube, hitTarget } from "/map3d/aim3d.js";
import { Crowd, layout, trackTarget, placeAt, STAND, LOOK } from "/map3d/trainer.js";

const RULES = <?= json_encode($rules) ?>;
const ME = <?= json_encode($authPlayer?->id) ?>;
const CSRF = document.querySelector('meta[name="csrfToken"]').content;
const $ = (id) => document.getElementById(id);
const esc = (s) => String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
const flagEmoji = (iso) => iso && iso.length === 2 ? String.fromCodePoint(...[...iso.toUpperCase()].map((c) => c.charCodeAt(0) + 0x1F1E6 - 65)) : "";
const post = async (path, data) => (await fetch(path, { method: "POST", headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-Token": CSRF }, body: JSON.stringify(data) })).json();
const P = RULES.points;
// AC's numbers the server does not need (server.h guns[], weapon.cpp): spread, and how the view kicks up
const GUN = {
  pistol: { model: "pistol", sound: "weapon/usp", recoilincrease: 6, recoilbase: 35, maxrecoil: 58, backfade: 125, spread: () => 53 },
  // the scope settles for SCOPESETTLETIME 180 ms, then the rifle is exact (weapon.cpp sniperrifle::dynspread)
  // the tracking game's submachine gun: automatic, wider with every shot of a burst (weapon.cpp subgun::dynspread)
  track: { model: "subgun", sound: "weapon/sub", auto: true, recoilincrease: 5, recoilbase: 25, maxrecoil: 50, backfade: 188,
    spread: (scopedFor, shots) => (shots > 2 ? 70 : 45 + (shots > 0 ? (shots === 1 ? 5 : 10) : 0)) },
  sniper: { model: "sniper", sound: "weapon/sniper", recoilincrease: 10, recoilbase: 85, maxrecoil: 85, backfade: 100,
    spread: (scopedFor) => (scopedFor === null ? 50 : scopedFor > 180 ? 1 : Math.max(Math.floor(50 * (180 - scopedFor) / 180), 1)) },
};
const SCOPE_FOV = 50, SCOPE_SENS = 0.5;   // AC's defaults: scopefov 50, scopesensscale 0.5
const NADE_RADIUS = 7.5, NADE_SPEED = 46; // cubes: who stands this close to the bang is gibbed; the throw's speed

// ---- settings (kept in this browser) --------------------------------------------
// the default crosshair is a cyan cross with an outline: it reads on the stone floor, the walls and the sky alike
const DEFAULTS = { weapon: "pistol", sens: 3, dpi: 800, fov: 90, xstyle: "cross", xcolor: "#00e5ff", xoutline: 1, xsize: 10, xgap: 4, xthick: 2 };
let S = { ...DEFAULTS };
try { S = { ...DEFAULTS, ...JSON.parse(localStorage.getItem("aim.settings") || "{}") }; } catch {}
if (!GUN[S.weapon]) S.weapon = DEFAULTS.weapon; // the submachine gun of the first days is gone
const save = () => { try { localStorage.setItem("aim.settings", JSON.stringify(S)); } catch {} };
const num = (v, min, max, d) => { const n = Number(v); return Number.isFinite(n) ? Math.max(min, Math.min(max, n)) : d; };
/** cm of mouse way for a full turn: 360 / (sensitivity / 33) counts, at DPI counts an inch */
const cm360 = () => 30175.2 / (S.sens * S.dpi);

let acCross = null;
crosshairImage().then((src) => { const i = new Image(); i.onload = () => { acCross = i; drawCrosshairs(); }; i.src = src; });
function drawCrosshair(canvas) {
  const g = canvas.getContext("2d"), W = canvas.width, c = W / 2, k = W / 96; // drawn at 2x for sharp lines
  g.clearRect(0, 0, W, W);
  if (S.xstyle === "ac") { if (acCross) g.drawImage(acCross, c - 16 * k, c - 16 * k, 32 * k, 32 * k); return; }
  const size = S.xsize * k, gap = S.xgap * k, th = S.xthick * k;
  const bars = [];
  if (S.xstyle === "dot") bars.push([c - th, c - th, th * 2, th * 2]);
  else {
    bars.push([c - gap - size, c - th / 2, size, th], [c + gap, c - th / 2, size, th], [c - th / 2, c + gap, th, size]);
    if (S.xstyle === "cross") bars.push([c - th / 2, c - gap - size, th, size]);
  }
  if (Number(S.xoutline)) { g.fillStyle = "rgba(0,0,0,.85)"; for (const [x, y, w, h] of bars) g.fillRect(x - k, y - k, w + 2 * k, h + 2 * k); }
  g.fillStyle = S.xcolor;
  for (const [x, y, w, h] of bars) g.fillRect(x, y, w, h);
}
function drawCrosshairs() { drawCrosshair($("xprev")); drawCrosshair($("xhair")); }

function showSettings() {
  for (const k of ["sens", "dpi", "fov", "xstyle", "xcolor", "xoutline", "xsize", "xgap", "xthick"]) $(k).value = S[k];
  $("fovv").textContent = `${S.fov}°`; $("xsizev").textContent = S.xsize; $("xgapv").textContent = S.xgap; $("xthickv").textContent = S.xthick;
  $("cm").textContent = cm360().toFixed(1);
  document.querySelectorAll("#weapons button").forEach((b) => b.classList.toggle("on", b.dataset.weapon === S.weapon));
  for (const k of ["xsize", "xgap", "xthick", "xcolor", "xoutline"]) $(k).closest("label").style.opacity = S.xstyle === "ac" ? 0.4 : 1;
  drawCrosshairs();
  showBoards();
}
function readSettings() {
  S.sens = num($("sens").value, 0.1, 100, DEFAULTS.sens); S.dpi = num($("dpi").value, 100, 32000, DEFAULTS.dpi); S.fov = Math.round(num($("fov").value, 75, 120, 90));
  S.xstyle = $("xstyle").value; S.xcolor = $("xcolor").value; S.xoutline = Number($("xoutline").value);
  S.xsize = Number($("xsize").value); S.xgap = Number($("xgap").value); S.xthick = Number($("xthick").value);
  save(); showSettings();
}
for (const k of ["sens", "dpi", "fov", "xstyle", "xcolor", "xoutline", "xsize", "xgap", "xthick"]) $(k).addEventListener(k === "sens" || k === "dpi" ? "change" : "input", readSettings);
document.querySelectorAll("#weapons button").forEach((b) => b.addEventListener("click", () => { S.weapon = b.dataset.weapon; save(); showSettings(); kit.showGun(false); }));

// ---- boards ----------------------------------------------------------------------
const BOARDS = { aim: { week: <?= json_encode($week) ?>, all: <?= json_encode($allTime) ?> }, track: { week: <?= json_encode($trackWeek) ?>, all: <?= json_encode($trackAll) ?> } };
const modeOf = (weapon) => (weapon === "track" ? "track" : "aim");
/** The boards of the game the chosen weapon belongs to */
function showBoards() {
  const mode = modeOf(S.weapon);
  document.querySelectorAll(".modename").forEach((e) => { e.textContent = mode === "track" ? "tracking" : "aim"; });
  $("hofnote").hidden = mode === "track";
  board($("week"), BOARDS[mode].week); board($("all"), BOARDS[mode].all);
}
function board(el, rows) {
  el.innerHTML = rows.length ? `<table><thead><tr><th class="l">#</th><th class="l">Player</th><th></th><th>Accuracy</th><th>Points</th></tr></thead><tbody>${rows.map((r, i) =>
    `<tr class="${r.player_id === ME ? "me" : ""}"${r.avg_reaction_ms ? ` title="reaction ${r.avg_reaction_ms} ms · ${r.headshots} headshots · ${r.gibs} gibs"` : ""}>
      <td class="n">${i + 1}</td><td><a href="/players/view/${esc(r.player_id)}">${esc(r.name)}</a> ${flagEmoji(r.country)}</td>
      <td class="w">${r.weapon === "track" ? "" : esc(String(r.weapon || "").toUpperCase())}</td><td class="c">${r.accuracy}%</td><td class="s">${r.score}</td></tr>`).join("")}</tbody></table>`
    : `<p class="empty">Nobody yet. Be the first.</p>`;
}

// ---- the world -------------------------------------------------------------------
const viewer = new Viewer($("view"));
viewer.setGameView(true);
viewer.controls.enabled = false;
const walker = new Walker(viewer);
walker.rawMouse = true;
const kit = new GameKit(viewer);
const crowd = new Crowd(viewer.scene);
let map = null, run = null, touched = false, feet = 0;
window.addEventListener("touchstart", () => { touched = true; }, { passive: true });

(async () => {
  try {
    map = await loadMap(`/map3d/maps/${RULES.map}.cgz`);
    viewer.setMap(map);
    // behind the menu: the view the round starts with
    viewer.setWalkView(true);
    // the range is flat: the floor's height under the standing point is every target's (a heightfield cube: floor - vdelta / 4)
    const cell = (Math.floor(STAND.y) << map.sfactor) + Math.floor(STAND.x);
    feet = map.cubes.floor[cell] - (map.cubes.type[cell] === 2 ? map.cubes.vdelta[cell] / 4 : 0);
    crowd.floor = feet;
    viewer.camera.position.set(STAND.x, feet + 4.5, STAND.y);
    viewer.camera.lookAt(LOOK.x, feet + 6, LOOK.y);
    await Promise.all([viewer.texturesReady, crowd.ready]);
    $("play").disabled = false; $("play").textContent = "START";
  } catch (e) { $("play").textContent = "The map did not load. Reload the page."; console.error(e); }
})();

// ---- a round ---------------------------------------------------------------------
async function startRound() {
  if (!map || run) return;
  readSettings();
  $("play").disabled = true;
  let r;
  try { r = await post("/play/start", { weapon: S.weapon }); } catch { r = { error: "No connection." }; }
  $("play").disabled = false;
  if (!r.token) { $("play").textContent = r.error || "Could not start. Try again."; return; }
  const w = RULES.weapons[r.weapon];
  run = { token: r.token, weapon: r.weapon, w, gun: GUN[r.weapon], targets: r.weapon === "track" ? [trackTarget(r.seed, RULES, feet)] : layout(r.seed, RULES, feet, r.weapon), next: 0, hp: new Map(), ms: 0, phase: "count",
    countEnd: performance.now() + RULES.countdownMs, shots: [], nades: [], flying: [], nadesLeft: r.weapon === "track" ? 0 : RULES.grenades, lastNade: -1e9, track: r.weapon === "track", burst: 0,
    score: 0, streak: 0, fired: 0, hits: 0, heads: 0, kills: 0, gibs: 0, escaped: 0,
    lastShot: -1e9, scoped: false, scopedAt: 0 };
  crowd.clear();
  $("menu").hidden = true; $("result").hidden = true; $("hud").hidden = false; $("feed").innerHTML = ""; $("streak").textContent = "";
  walker.fov = S.fov;
  walker.setSensitivity(S.sens);
  walker.start(map, { at: STAND, lookAt: LOOK, allowFly: false });
  walker.player.pitchvel = 0;
  walker.frozen = true; // you stand: this is about aim
  await kit.showGun(true, run.gun.model);
  setScope(false);
  hud();
}

function setScope(on) {
  if (!run) on = false;
  if (run) { run.scoped = on; run.scopedAt = run.ms; }
  $("scope").hidden = !on; $("xhair").hidden = on;
  if (kit.gun) kit.gun.visible = !on && !!run;
  walker.fov = on ? SCOPE_FOV : S.fov;
  walker.setSensitivity(S.sens * (on ? SCOPE_SENS : 1));
  if (walker.active) walker.applyFov();
}

let trigger = false, click = false;
document.addEventListener("mousedown", (e) => {
  if (!run || !walker.locked()) return;
  if (e.button === 0) { trigger = true; click = true; }
  // the right button as AC binds it: hold for the scope with the rifle (released: scope off), a quick grenade with any other weapon
  if (e.button === 2 && run.phase === "play") { if (run.weapon === "sniper") setScope(true); else throwNade(); } // tracking has no grenades: throwNade() does nothing there
  if (e.button === 1) { e.preventDefault(); throwNade(); }
});
document.addEventListener("mouseup", (e) => {
  if (e.button === 0) trigger = false;
  if (e.button === 2 && run?.scoped) setScope(false);
});
document.addEventListener("contextmenu", (e) => { if (run) e.preventDefault(); });
window.addEventListener("keydown", (e) => {
  if (!run || run.phase !== "play" || !walker.playing()) return;
  if (e.code === "KeyG") throwNade();
});

function feed(text, cls = "") {
  const d = document.createElement("div");
  d.className = cls; d.textContent = text;
  $("feed").replaceChildren(d);
}
function hitMarker(kill) {
  const h = $("hit");
  h.classList.remove("on", "kill"); void h.getBoundingClientRect();
  h.classList.add("on"); if (kill) h.classList.add("kill");
}
function killed(points, label, cls) {
  run.score += points;
  if (++run.streak % P.every === 0) { run.score += P.streak; label += `  ·  ${run.streak} in a row +${P.streak}`; }
  feed(label, cls);
}

const _dir = new THREE.Vector3(), _euler = new THREE.Euler(0, 0, 0, "YXZ");
function shoot(p) {
  const g = run.gun;
  run.lastShot = run.ms; run.fired++;
  run.burst++; // shots of this burst, from 1 (weapon.cpp gun::attack)
  walker.sounds.play(g.sound); kit.kick();
  walker.camera.getWorldDirection(_dir);
  // AC's spread (weapon.cpp attackphysics): a random offset per axis, +-spread/2 per 1000 of distance
  const sp = g.spread(run.scoped ? run.ms - run.scopedAt : null, run.burst), rnd = () => (sp > 1 ? (Math.floor(Math.random() * sp) - sp / 2) / 1000 : 0);
  const ray0 = { x: _dir.x + rnd(), y: _dir.z + rnd(), z: _dir.y + rnd() }, len = Math.hypot(ray0.x, ray0.y, ray0.z);
  const ray = { x: ray0.x / len, y: ray0.y / len, z: ray0.z / len }, o = { ...p.o };
  // recoil (weapon.cpp attackphysics): the view gets an upward push, growing with an automatic burst (one shot a click: always the first)
  p.pitchvel = Math.min(((g.auto ? run.burst : 1) / g.recoilincrease) ** 2 + g.recoilbase / 10, g.maxrecoil / 10);
  let best = null;
  for (const [k, hp] of run.hp) {
    if (hp <= 0) continue;
    const h = hitTarget(o, ray, placeAt(run.targets[k], run.ms));
    if (h && (!best || h.dist < best.dist)) best = { ...h, k };
  }
  const wall = raycube(map, o, ray), reach = Math.min(best ? best.dist : Infinity, Number.isFinite(wall) ? wall : 400);
  const end = new THREE.Vector3(o.x + ray.x * reach, o.z + ray.z * reach, o.y + ray.y * reach);
  crowd.tracer(new THREE.Vector3(o.x + ray.x * 2, o.z - 0.35 + ray.z * 2, o.y + ray.y * 2), end);
  const t = Math.round(run.ms);
  if (!best) { run.shots.push([t, -1, 0]); crowd.burst(end, 0x8a8f99, 5, 3); if (run.weapon === "sniper") feed("miss", "bad"); return; }
  if (run.track) { // tracking: the player never dies, a hit scores the speed level
    run.shots.push([t, 0, 0]); run.hits++;
    run.score += trackLevel();
    crowd.burst(end, 0xb3261e, 3, 3); crowd.hurt(best.k, run.ms); hitMarker(false);
    return;
  }
  run.shots.push([t, best.k, best.head ? 1 : 0]);
  run.hits++; run.heads += best.head ? 1 : 0;
  // a headshot kills with both weapons; a body hit takes the weapon's damage
  const points = run.weapon === "sniper" ? (best.head ? P.sniperHead : P.sniperBody) : (best.head ? P.pistolHead : P.pistolBody);
  const hp = best.head ? 0 : Math.max(0, run.hp.get(best.k) - run.w.damage);
  run.score += points;
  run.hp.set(best.k, hp);
  crowd.burst(end, 0xb3261e, 6, 4);
  if (hp <= 0) {
    run.kills++;
    crowd.kill(best.k, run.ms);
    walker.sounds.play(best.head ? "misc/headshot" : "player/die1");
    killed(P.kill, best.head ? `HEADSHOT +${points + P.kill}` : `+${points + P.kill}`, best.head ? "head" : "");
    hitMarker(true);
  } else { crowd.hurt(best.k, run.ms); hitMarker(false); walker.sounds.play("player/pain1"); }
}

function throwNade() {
  if (!run || run.phase !== "play" || run.nadesLeft <= 0 || run.ms - run.lastNade < 600 || run.ms > RULES.roundMs) return;
  run.nadesLeft--; run.lastNade = run.ms;
  walker.sounds.play("weapon/grenade_throw");
  walker.camera.getWorldDirection(_dir);
  const from = walker.camera.position.clone().addScaledVector(_dir, 1.5);
  const vel = _dir.clone().multiplyScalar(NADE_SPEED); vel.y += 7;
  const rec = [Math.round(run.ms), []];
  run.nades.push(rec);
  run.flying.push({ rec, at: run.ms, bang: Math.round(run.ms) + RULES.fuseMs, obj: crowd.grenade(from, vel, run.ms) });
  hud();
}

function bang(n) {
  const at = n.obj.at(n.bang);
  n.obj.remove();
  crowd.explosion(at, NADE_RADIUS);
  walker.sounds.play("weapon/grenade_exp");
  let multi = 0;
  for (const [k, hp] of run.hp) {
    if (hp <= 0) continue;
    const p = placeAt(run.targets[k], n.bang);
    if (Math.hypot(p.x - at.x, p.y - at.z, p.feet + 2.5 - at.y) > NADE_RADIUS) continue;
    run.hp.set(k, 0); n.rec[1].push(k); run.gibs++;
    crowd.kill(k, run.ms, true);
    walker.sounds.play("player/gib");
    const pts = P.gib + (multi++ > 0 ? P.multiGib : 0);
    killed(pts, multi > 1 ? `${multi} GIBS +${pts}` : `GIB +${pts}`, "gib");
  }
}

/** Tracking: the speed level now, from 1 - what a hit scores */
const trackLevel = () => 1 + Math.floor(Math.min(run.ms, RULES.roundMs - 1) / RULES.trackPhaseMs);

/** One physics step of the weapon: fire, the view rising and settling (physics.cpp smooth pitch, the weapon's own fade). */
function weaponStep(p, ms) {
  // one shot a click, as AC's pistol and rifle: a click while the weapon is not ready fires when it is, if the button is still held
  if (run.gun.auto) { // automatic: fires while the button is held
    click = false;
    if (!trigger) run.burst = 0;
    else if (run.ms - run.lastShot >= run.w.delay && run.ms <= RULES.roundMs) shoot(p);
  } else if (click) {
    if (run.ms - run.lastShot >= run.w.delay && run.ms <= RULES.roundMs) { click = false; run.burst = 0; shoot(p); }
    else if (!trigger) click = false;
  }
  if (p.pitchvel) {
    const fric = 6 / ms * 20, d = p.pitchvel * (ms / 1000) * p.maxspeed;
    p.pitchvel *= (fric - 3) / fric;
    if (p.pitchvel < 0.05 && p.pitchvel > 0.001) p.pitchvel -= run.gun.backfade / 100;
    if (Math.abs(p.pitchvel) < 0.0005) p.pitchvel = 0;
    _euler.setFromQuaternion(walker.camera.quaternion);
    _euler.x = Math.max(-1.55, Math.min(1.55, _euler.x + d * Math.PI / 180));
    walker.camera.quaternion.setFromEuler(_euler);
  }
}

walker.onStep = (p, ms) => {
  if (!run || run.phase !== "play") return;
  run.ms += ms;
  // targets come up on their moment
  while (run.next < run.targets.length && run.targets[run.next].at <= run.ms && run.targets[run.next].at < RULES.roundMs) {
    const t = run.targets[run.next++];
    run.hp.set(t.k, RULES.health);
    crowd.show(t);
  }
  weaponStep(p, ms);
  for (const n of run.flying) if (!n.done && run.ms >= n.bang) { n.done = true; bang(n); }
  // a target's time is up: it got away
  for (const [k, hp] of run.hp) {
    const t = run.targets[k];
    if (!t.forever && run.ms >= t.at + RULES.lifeMs) {
      if (hp > 0 && t.at + RULES.lifeMs <= RULES.roundMs) { run.escaped++; run.streak = 0; }
      run.hp.delete(k);
      if (hp > 0) crowd.remove(k);
    }
  }
  const lastBang = run.flying.reduce((m, n) => Math.max(m, n.done ? 0 : n.bang), 0);
  if (run.ms >= Math.max(RULES.roundMs, lastBang) + 5) finishRound();
};

viewer.onFrame = (dt) => {
  kit.update(dt, walker.active ? walker.player : null);
  if (!run) return;
  if (run.phase === "count") {
    const left = run.countEnd - performance.now();
    $("count").hidden = false;
    $("count").textContent = left > 0 ? Math.ceil(left / 1000) : "GO!";
    if (left <= 0) { run.phase = "play"; setTimeout(() => { $("count").hidden = true; }, 600); }
  }
  crowd.update(run.ms, walker.player.o);
  for (const n of run.flying) if (!n.done) n.obj.update(run.ms);
  hud();
};

function hud() {
  if (!run) return;
  const left = Math.max(0, RULES.roundMs - run.ms), s = Math.ceil(left / 1000);
  $("timer").firstElementChild.nextElementSibling.textContent = `0:${String(s).padStart(2, "0")}`;
  $("timer").classList.toggle("low", s <= 5);
  $("bar").style.transform = `scaleX(${left / RULES.roundMs})`;
  $("score").lastElementChild.textContent = run.score;
  $("acc").lastElementChild.textContent = run.fired ? `${Math.round(100 * run.hits / run.fired)}%` : "–";
  $("streak").textContent = run.track ? `speed ${trackLevel()} · ${trackLevel()} a hit` : run.streak >= 3 ? `${run.streak} in a row` : "";
  $("ammo").lastElementChild.textContent = run.w.title;
  $("nades").hidden = run.track;
  $("nades").innerHTML = Array.from({ length: RULES.grenades }, (_, i) => `<i class="${i < run.nadesLeft ? "" : "used"}"></i>`).join("") + "<span>&nbsp;G</span>";
  $("rawnote").textContent = walker.locked() ? (walker.rawActive ? "raw mouse input" : "raw mouse input not available in this browser: your system's pointer speed applies") : "";
}

async function finishRound() {
  const done = run; run = null; trigger = false;
  setScope(false);
  walker.stop(); kit.showGun(false); crowd.clear();
  $("hud").hidden = true; $("pause").hidden = true; $("count").hidden = true; $("result").hidden = false;
  $("resbody").innerHTML = `<div class="kicker">Round over</div><div class="big">${done.score}</div><p class="muted">Checking with the server&hellip;</p>`;
  let r;
  try {
    r = await post("/play/finish", { token: done.token, shots: done.shots, nades: done.nades,
      setup: { input: touched ? "touch" : "mouse", width: innerWidth, height: innerHeight, dpr: devicePixelRatio || 1,
        zoom: outerWidth && innerWidth ? outerWidth / innerWidth : null, cm360: cm360(), fov: S.fov, raw: walker.rawActive } });
  } catch { r = { error: "No connection: the round could not be saved." }; }
  if (r.error || r.score === undefined) {
    $("resbody").innerHTML = `<div class="kicker">Round over</div><div class="big">${done.score}</div><p class="err">${esc(r.error || "The round could not be saved.")}</p>`;
    return;
  }
  const acc = r.shots ? Math.round(100 * r.hits / r.shots) : 0;
  const place = r.player
    ? `This week you are <b>#${r.rank}</b> &middot; all time <b>#${r.allTimeRank}</b> &middot; your best: <b>${r.best}</b>${r.best === r.score ? " &ndash; a new personal best!" : ""}`
    : "Guest round: not on the board. Say your code in a game on a cubeLadder server to get on it (see Settings &amp; boards).";
  $("resbody").innerHTML = `<div class="kicker">Round over &middot; ${esc(RULES.weapons[r.weapon].title)}</div><div class="big">${r.score}</div><div class="muted">points</div>
    <div class="stats">${r.mode === "track" ? `
      <div><small>On target</small><b>${acc}%</b></div><div><small>Hits</small><b>${r.hits}</b></div>
      <div><small>Shots</small><b>${r.shots}</b></div><div><small>cm / 360</small><b>${cm360().toFixed(1)}</b></div>` : `
      <div><small>Accuracy</small><b>${acc}%</b></div><div><small>Kills</small><b>${r.kills}</b></div>
      <div><small>Headshots</small><b>${r.headshots}</b></div><div><small>Gibs</small><b>${r.gibs}</b></div>
      <div><small>Got away</small><b>${r.escaped}</b></div><div><small>Shots</small><b>${r.shots}</b></div>
      <div><small>Reaction</small><b>${r.avg_reaction_ms ? `${r.avg_reaction_ms} ms` : "–"}</b></div><div><small>cm / 360</small><b>${cm360().toFixed(1)}</b></div>`}
    </div><p style="margin:14px 0 0">${place}</p>`;
  if (r.week) BOARDS[r.mode].week = r.week;
  if (r.allTime) BOARDS[r.mode].all = r.allTime;
  showBoards();
}

function giveUp() {
  run = null; trigger = false;
  setScope(false);
  walker.stop(); kit.showGun(false); crowd.clear();
  $("hud").hidden = true; $("pause").hidden = true; $("result").hidden = true; $("menu").hidden = false;
}

walker.onChange = ({ active, locked, error, waiting }) => {
  $("pause").hidden = !(active && !locked);
  $("pausemsg").textContent = error || (waiting ? "Capturing the mouse…" : "");
  if (active && !locked) $("resume").focus();
};
$("pause").addEventListener("click", (e) => { if (e.target.id !== "giveup") walker.resume(); });
$("giveup").addEventListener("click", (e) => { e.stopPropagation(); giveUp(); });
$("play").addEventListener("click", startRound);
$("again").addEventListener("click", () => { $("result").hidden = true; startRound(); });
$("tomenu").addEventListener("click", () => { $("result").hidden = true; $("menu").hidden = false; });

<?php if (!$authPlayer && $linkCode): ?>
// guest: wait for the chat code (PlayerLink)
(function poll() {
  setTimeout(async () => {
    try {
      const r = await (await fetch("/play/link", { headers: { Accept: "application/json" }, cache: "no-store" })).json();
      if (r.linked) { const reload = () => (run ? setTimeout(reload, 2000) : location.reload()); reload(); return; }
    } catch {}
    poll();
  }, 20000);
})();
<?php endif; ?>

showSettings();
// for tests and the curious
window.trainer = { viewer, walker, kit, crowd, RULES, get run() { return run; }, get settings() { return S; }, trigger(on) { trigger = on; click = on; }, scope(on) { setScope(on); }, placeAt };
</script>
</body>
</html>
