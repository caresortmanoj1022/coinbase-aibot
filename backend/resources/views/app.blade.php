<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>BTC Options Bot</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root {
  --bg:#080b11; --bg2:#0b0f17; --panel:#111620; --panel2:#161c28; --line:#1f2634; --line2:#2a3242;
  --text:#e8ecf4; --muted:#8b94a7; --dim:#5d6678;
  --accent:#4f8cff; --accent2:#7aa7ff; --green:#22c55e; --red:#f04452; --amber:#f5a524; --violet:#a78bfa;
  --radius:18px; --shadow:0 10px 30px rgba(0,0,0,.35);
}
* { box-sizing:border-box; }
html, body { margin:0; height:100%; }
body { background:radial-gradient(1200px 600px at 80% -10%, rgba(79,140,255,.10), transparent 60%), var(--bg);
  color:var(--text); font:14px/1.5 Inter, system-ui, -apple-system, Segoe UI, Roboto, sans-serif; font-feature-settings:"tnum" 1, "cv11" 1; }
button { font:inherit; color:inherit; }
.hidden { display:none !important; }
.num { font-variant-numeric:tabular-nums; }
.pos { color:var(--green); } .neg { color:var(--red); } .muted { color:var(--muted); }

/* ---------- login ---------- */
.login { min-height:100vh; display:grid; grid-template-columns:1.1fr 1fr; }
.login-hero { position:relative; overflow:hidden; padding:56px; display:flex; flex-direction:column; justify-content:space-between;
  background:linear-gradient(145deg, #0d1424 0%, #102049 55%, #1a3a8a 100%); border-right:1px solid var(--line); }
.login-hero::after { content:""; position:absolute; inset:auto -120px -160px auto; width:520px; height:520px; border-radius:50%;
  background:radial-gradient(circle, rgba(79,140,255,.35), transparent 65%); }
.brand { display:flex; align-items:center; gap:12px; font-weight:800; font-size:18px; }
.logo { width:40px; height:40px; border-radius:12px; display:grid; place-items:center;
  background:linear-gradient(135deg,#2b5ce6,#4f8cff); box-shadow:0 8px 24px rgba(79,140,255,.45); }
.hero-title { font-size:44px; line-height:1.1; font-weight:800; letter-spacing:-1px; margin:0 0 16px; max-width:520px; }
.hero-sub { color:#b7c3dc; font-size:16px; max-width:460px; margin:0 0 32px; }
.features { display:grid; gap:14px; position:relative; z-index:1; }
.feature { display:flex; gap:14px; align-items:center; background:rgba(255,255,255,.05); border:1px solid rgba(255,255,255,.08);
  border-radius:14px; padding:14px 16px; backdrop-filter:blur(6px); max-width:440px; }
.feature b { display:block; } .feature span { color:#aab6cf; font-size:13px; }
.feature .ic { width:38px; height:38px; border-radius:10px; display:grid; place-items:center; background:rgba(79,140,255,.18); color:var(--accent2); flex:none; }
.login-side { display:grid; place-items:center; padding:32px 20px; }
.login-card { width:100%; max-width:400px; }
.login-card h2 { font-size:28px; margin:0 0 6px; letter-spacing:-.5px; }
.field { margin-top:16px; } .field label { display:block; color:var(--muted); font-size:13px; margin-bottom:6px; }
.field input { width:100%; padding:13px 14px; border-radius:12px; border:1px solid var(--line2); background:var(--panel); color:var(--text); font:inherit; outline:none; transition:border .15s, box-shadow .15s; }
.field input:focus, .field textarea:focus { border-color:var(--accent); box-shadow:0 0 0 4px rgba(79,140,255,.15); }
.field textarea { width:100%; padding:13px 14px; border-radius:12px; border:1px solid var(--line2); background:var(--panel); color:var(--text); font:12.5px/1.5 ui-monospace, SFMono-Regular, Consolas, monospace; outline:none; resize:vertical; }
.btn { border:0; border-radius:12px; padding:12px 18px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; gap:8px; transition:transform .08s, filter .15s, opacity .15s; }
.btn:active { transform:translateY(1px); } .btn:hover { filter:brightness(1.08); }
.btn[disabled] { opacity:.45; cursor:not-allowed; filter:none; }
.btn-primary { background:linear-gradient(135deg,#3b74f5,#4f8cff); color:#fff; box-shadow:0 8px 20px rgba(79,140,255,.35); }
.btn-green { background:rgba(34,197,94,.14); color:var(--green); border:1px solid rgba(34,197,94,.3); }
.btn-ghost { background:var(--panel2); color:var(--text); border:1px solid var(--line2); }
.btn-red { background:linear-gradient(135deg,#d93645,#f04452); color:#fff; box-shadow:0 8px 20px rgba(240,68,82,.28); }
.btn-block { width:100%; padding:14px; margin-top:22px; font-size:15px; }
.err { color:var(--red); font-size:13px; min-height:20px; margin-top:10px; }
.note { margin-top:22px; font-size:12.5px; color:var(--amber); background:rgba(245,165,36,.08); border:1px solid rgba(245,165,36,.25); padding:12px 14px; border-radius:12px; }

/* ---------- shell ---------- */
.app { display:grid; grid-template-columns:248px 1fr; min-height:100vh; }
.side { position:sticky; top:0; height:100vh; padding:22px 16px; border-right:1px solid var(--line); background:rgba(11,15,23,.85); display:flex; flex-direction:column; gap:22px; }
.nav { display:grid; gap:4px; }
.nav button { display:flex; align-items:center; gap:12px; border:0; background:none; color:var(--muted); padding:11px 12px; border-radius:12px; cursor:pointer; text-align:left; font-weight:600; }
.nav button:hover { background:var(--panel); color:var(--text); }
.nav button.active { background:linear-gradient(90deg, rgba(79,140,255,.18), rgba(79,140,255,.04)); color:var(--text); box-shadow:inset 3px 0 0 var(--accent); }
.nav svg { width:19px; height:19px; flex:none; }
.side-foot { margin-top:auto; display:grid; gap:10px; }
.user { display:flex; align-items:center; gap:10px; padding:10px; border-radius:12px; background:var(--panel); border:1px solid var(--line); }
.avatar { width:34px; height:34px; border-radius:50%; display:grid; place-items:center; background:linear-gradient(135deg,#2b5ce6,#a78bfa); font-weight:800; flex:none; }
.user .who { min-width:0; } .user .who b { display:block; font-size:13px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.user .who span { font-size:11.5px; color:var(--muted); text-transform:capitalize; }
.icon-btn { margin-left:auto; border:0; background:none; color:var(--muted); cursor:pointer; padding:6px; border-radius:8px; } .icon-btn:hover { color:var(--text); background:var(--panel2); }
.main { min-width:0; }
.top { position:sticky; top:0; z-index:5; display:flex; align-items:center; gap:14px; padding:18px 28px; background:rgba(8,11,17,.8); backdrop-filter:blur(10px); border-bottom:1px solid var(--line); }
.top h1 { margin:0; font-size:22px; letter-spacing:-.4px; }
.top .spacer { flex:1; }
.ticker { display:flex; align-items:center; gap:10px; padding:8px 14px; border-radius:12px; background:var(--panel); border:1px solid var(--line); font-weight:700; }
.ticker .sym { color:var(--muted); font-weight:600; font-size:12.5px; }
.tag { font-size:11px; font-weight:800; letter-spacing:.6px; color:var(--amber); border:1px solid rgba(245,165,36,.45); padding:4px 8px; border-radius:7px; white-space:nowrap; }
.pill { display:inline-flex; align-items:center; gap:8px; padding:6px 12px; border-radius:999px; font-weight:700; font-size:12.5px; white-space:nowrap; }
.dot { width:8px; height:8px; border-radius:50%; background:currentColor; position:relative; }
.dot.live::after { content:""; position:absolute; inset:-4px; border-radius:50%; border:2px solid currentColor; opacity:.6; animation:ping 1.5s ease-out infinite; }
@keyframes ping { from { transform:scale(.6); opacity:.7; } to { transform:scale(1.8); opacity:0; } }
.content { padding:24px 28px 48px; max-width:1440px; }
.banner { display:flex; gap:12px; align-items:center; padding:12px 16px; border-radius:14px; background:rgba(245,165,36,.07); border:1px solid rgba(245,165,36,.25); color:#f7c56b; font-size:13px; margin-bottom:20px; }
.banner svg { flex:none; }

/* ---------- cards & grid ---------- */
.grid { display:grid; grid-template-columns:repeat(12, 1fr); gap:18px; }
.c3 { grid-column:span 3; } .c4 { grid-column:span 4; } .c5 { grid-column:span 5; } .c6 { grid-column:span 6; } .c7 { grid-column:span 7; } .c8 { grid-column:span 8; } .c12 { grid-column:span 12; }
.card { background:linear-gradient(180deg, var(--panel), #0f141d); border:1px solid var(--line); border-radius:var(--radius); padding:20px; min-width:0; box-shadow:var(--shadow); }
.card-h { display:flex; align-items:center; gap:10px; margin-bottom:16px; }
.card-h h3 { margin:0; font-size:14px; font-weight:700; color:#c9d1e0; }
.card-h .r { margin-left:auto; }
.k { color:var(--muted); font-size:12.5px; }
.big { font-size:38px; font-weight:800; letter-spacing:-1px; line-height:1.1; }
.kpi .v { font-size:24px; font-weight:800; margin-top:6px; letter-spacing:-.4px; }
.kpi .s { font-size:12px; color:var(--muted); margin-top:4px; }
.kpi .ic { width:34px; height:34px; border-radius:10px; display:grid; place-items:center; margin-bottom:12px; }
.hero { position:relative; overflow:hidden; background:linear-gradient(135deg, #14244a 0%, #111a2e 60%, #10151f 100%); border-color:#22325a; }
.hero::after { content:""; position:absolute; right:-80px; top:-80px; width:260px; height:260px; border-radius:50%; background:radial-gradient(circle, rgba(79,140,255,.28), transparent 70%); }
.hero-row { display:flex; gap:28px; margin-top:20px; flex-wrap:wrap; position:relative; z-index:1; }
.hero-row div b { display:block; font-size:16px; margin-top:2px; }
.chip { display:inline-flex; align-items:center; gap:6px; padding:4px 10px; border-radius:999px; font-size:12px; font-weight:800; }
.CALL { background:rgba(34,197,94,.14); color:var(--green); } .PUT { background:rgba(240,68,82,.14); color:var(--red); }
.TEST { color:var(--amber); border:1px solid rgba(245,165,36,.5); background:transparent; font-size:10.5px; padding:2px 7px; letter-spacing:.5px; }
.gauges { display:grid; grid-template-columns:1fr 1fr; gap:10px; text-align:center; }
.gauge-l { font-size:12px; font-weight:800; letter-spacing:.6px; margin-top:4px; }
.explain { font-size:12px; color:var(--muted); margin-top:14px; line-height:1.5; }
table { width:100%; border-collapse:collapse; }
th { text-align:left; font-size:11.5px; font-weight:700; color:var(--muted); text-transform:uppercase; letter-spacing:.6px; padding:10px 12px; border-bottom:1px solid var(--line); white-space:nowrap; }
td { padding:13px 12px; border-bottom:1px solid var(--line); white-space:nowrap; }
tbody tr { transition:background .12s; } tbody tr.click { cursor:pointer; } tbody tr.click:hover { background:rgba(79,140,255,.06); }
.tr { text-align:right; }
.table-wrap { overflow-x:auto; margin:0 -8px; padding:0 8px; }
.kv { display:flex; justify-content:space-between; gap:16px; padding:10px 0; border-bottom:1px dashed var(--line); }
.kv:last-child { border-bottom:0; } .kv span:first-child { color:var(--muted); }
.kv span:last-child { font-weight:600; text-align:right; }
.settings { display:grid; grid-template-columns:repeat(2, 1fr); gap:12px; }
.setting { display:flex; gap:12px; align-items:center; padding:14px; border-radius:14px; background:var(--panel2); border:1px solid var(--line); }
.setting .ic { width:36px; height:36px; border-radius:10px; display:grid; place-items:center; background:rgba(79,140,255,.14); color:var(--accent2); flex:none; }
.setting b { display:block; font-size:15px; } .setting span { font-size:12px; color:var(--muted); }
.ctl { display:grid; gap:12px; }
.ctl .row2 { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
.ctl .btn { padding:16px; font-size:15px; }
.seg { display:inline-flex; padding:4px; background:var(--panel); border:1px solid var(--line); border-radius:12px; gap:4px; }
.seg button { border:0; background:none; color:var(--muted); padding:8px 14px; border-radius:9px; cursor:pointer; font-weight:700; font-size:13px; }
.seg button.on { background:var(--panel2); color:var(--text); box-shadow:0 1px 0 rgba(255,255,255,.04) inset, 0 2px 8px rgba(0,0,0,.3); }
.timeline { display:grid; gap:0; }
.step { display:grid; grid-template-columns:22px 1fr auto; gap:12px; position:relative; padding-bottom:18px; }
.step:last-child { padding-bottom:0; }
.step .b { width:14px; height:14px; border-radius:50%; border:2px solid var(--line2); margin-top:3px; transition:all .25s; }
.step.done .b { background:var(--green); border-color:var(--green); box-shadow:0 0 0 4px rgba(34,197,94,.15); }
.step.done.danger .b { background:var(--red); border-color:var(--red); box-shadow:0 0 0 4px rgba(240,68,82,.15); }
.step:not(:last-child)::before { content:""; position:absolute; left:6px; top:20px; bottom:2px; width:2px; background:var(--line); }
.step b { display:block; } .step .t { color:var(--muted); font-size:12px; }
.step.pending b { color:var(--muted); }
.ring-wrap { display:grid; place-items:center; position:relative; padding:10px 0; }
.ring-center { position:absolute; text-align:center; }
.ring-center .n { font-size:46px; font-weight:800; letter-spacing:-1.5px; }
.chips { display:flex; gap:8px; flex-wrap:wrap; }
.chips button { border:1px solid var(--line2); background:var(--panel2); color:var(--muted); border-radius:999px; padding:7px 13px; cursor:pointer; font-weight:700; font-size:12.5px; }
.chips button.on { border-color:var(--accent); color:var(--text); background:rgba(79,140,255,.14); }
.bars { display:grid; gap:12px; }
.bar-row { display:grid; grid-template-columns:130px 1fr 40px; gap:10px; align-items:center; font-size:13px; }
.bar { height:8px; border-radius:99px; background:var(--panel2); overflow:hidden; } .bar i { display:block; height:100%; border-radius:99px; background:linear-gradient(90deg,#3b74f5,#7aa7ff); }
.empty { padding:36px 10px; text-align:center; color:var(--muted); }
.empty b { display:block; color:var(--text); font-size:15px; margin-bottom:6px; }

/* assets */
.btn.sm { padding:7px 12px; font-size:12.5px; border-radius:10px; }
a.btn { text-decoration:none; }
.coin { width:36px; height:36px; border-radius:50%; display:grid; place-items:center; font-size:10.5px; font-weight:800; background:linear-gradient(135deg,#2b5ce6,#a78bfa); flex:none; }
.select { width:100%; padding:12px 14px; border-radius:12px; border:1px solid var(--line2); background:var(--panel); color:var(--text); font:inherit; }
.addr { padding:18px; border-radius:16px; background:var(--panel); border:1px solid var(--line); margin-bottom:14px; }
.qr { width:220px; height:220px; margin:0 auto; padding:10px; background:#fff; border-radius:16px; }
.qr img { display:block; width:200px; height:200px; }
.addr-row { display:flex; gap:10px; align-items:center; margin-top:6px; }
.addr-row code { flex:1; min-width:0; overflow-wrap:anywhere; font:600 13px/1.5 ui-monospace, SFMono-Regular, Consolas, monospace; background:var(--bg2); border:1px solid var(--line); padding:10px 12px; border-radius:10px; }
.warn { display:flex; gap:10px; margin-top:14px; font-size:12.5px; color:#f7c56b; background:rgba(245,165,36,.07); border:1px solid rgba(245,165,36,.25); padding:10px 12px; border-radius:12px; }
.warn svg { flex:none; margin-top:2px; }

/* drawer, modal, toast */
.scrim { position:fixed; inset:0; background:rgba(3,5,9,.6); backdrop-filter:blur(2px); z-index:20; animation:fade .15s; }
.drawer { position:fixed; top:0; right:0; bottom:0; width:min(440px, 100%); background:var(--bg2); border-left:1px solid var(--line); z-index:21; overflow-y:auto; padding:24px; animation:slide .2s ease-out; }
.modal { position:fixed; left:50%; top:50%; transform:translate(-50%,-50%); width:min(420px, calc(100% - 32px)); background:var(--panel); border:1px solid var(--line2); border-radius:18px; padding:24px; z-index:21; box-shadow:var(--shadow); }
.toast { position:fixed; bottom:24px; left:50%; transform:translateX(-50%); background:var(--panel2); border:1px solid var(--line2); padding:12px 18px; border-radius:12px; z-index:30; box-shadow:var(--shadow); max-width:calc(100% - 32px); animation:rise .2s ease-out; }
@keyframes fade { from { opacity:0; } } @keyframes slide { from { transform:translateX(40px); opacity:0; } } @keyframes rise { from { transform:translate(-50%, 12px); opacity:0; } }
.fade-in { animation:fade .25s ease-out; }

/* bottom nav for phones */
.bnav { display:none; }
.navsec { font-size:11px; letter-spacing:.8px; text-transform:uppercase; color:var(--dim); padding:14px 12px 4px; font-weight:800; }
.tbtns { display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-top:18px; }
.tbtn { border:0; border-radius:16px; padding:20px 12px; cursor:pointer; color:#fff; font:800 19px/1.2 Inter, system-ui, sans-serif; transition:transform .08s, filter .15s; }
.tbtn small { display:block; font-weight:600; font-size:12px; opacity:.85; margin-top:4px; }
.tbtn:hover { filter:brightness(1.08); } .tbtn:active { transform:translateY(1px); } .tbtn[disabled] { opacity:.45; cursor:not-allowed; }
.tbtn.up { background:linear-gradient(135deg,#15803d,#22c55e); box-shadow:0 10px 24px rgba(34,197,94,.28); }
.tbtn.down { background:linear-gradient(135deg,#c42c3b,#f04452); box-shadow:0 10px 24px rgba(240,68,82,.28); }
@media (max-width: 1100px) {
  .c3 { grid-column:span 6; } .c4, .c5, .c7, .c8 { grid-column:span 12; }
}
@media (max-width: 900px) {
  .login { grid-template-columns:1fr; } .login-hero { padding:32px 24px; } .hero-title { font-size:32px; } .features { display:none; }
  .app { grid-template-columns:1fr; } .side { display:none; }
  .top { padding:12px 16px; gap:10px; } .top h1, #topChange, .ticker .sym, .top .tag { display:none; }
  .ticker { padding:7px 10px; } .hide-sm { display:none; }
  .content { padding:16px 16px 96px; }
  .grid { gap:12px; } .c3, .c6 { grid-column:span 12; }
  .kpis .c3 { grid-column:span 6; }
  .settings { grid-template-columns:1fr; }
  .big { font-size:32px; }
  .bnav { display:flex; position:fixed; left:0; right:0; bottom:0; z-index:10; background:rgba(11,15,23,.95); backdrop-filter:blur(10px); border-top:1px solid var(--line); }
  .bnav button { flex:1; border:0; background:none; color:var(--dim); padding:10px 2px 12px; font-size:11px; font-weight:700; display:grid; justify-items:center; gap:4px; cursor:pointer; }
  .bnav button.active { color:var(--accent2); } .bnav svg { width:20px; height:20px; }
  .hist-table { display:none; }
}
@media (min-width: 901px) { .hist-cards { display:none; } }
.hcard { padding:16px; border-radius:16px; background:var(--panel); border:1px solid var(--line); margin-bottom:12px; cursor:pointer; }
.hgrid { display:grid; grid-template-columns:repeat(3,1fr); gap:10px; margin-top:12px; font-size:12.5px; }
.hgrid span { display:block; color:var(--muted); font-size:11px; }
</style>
</head>
<body>

<!-- ============ LOGIN ============ -->
<section id="login" class="login hidden">
  <div class="login-hero">
    <div class="brand"><div class="logo" data-icon="logo"></div>BTC Options Bot</div>
    <div style="position:relative;z-index:1">
      <h1 class="hero-title">AI-filtered BTC options trading, on autopilot.</h1>
      <p class="hero-sub">Automated CALL / PUT trading that only acts when the model is at least 97% confident, with strict per-trade risk controls.</p>
      <div class="features">
        <div class="feature"><div class="ic" data-icon="brain"></div><div><b>97% confidence filter</b><span>No forced trades. The bot waits for qualifying opportunities.</span></div></div>
        <div class="feature"><div class="ic" data-icon="pie"></div><div><b>10% allocation with compounding</b><span>Each trade is sized from the latest balance.</span></div></div>
        <div class="feature"><div class="ic" data-icon="shield"></div><div><b>3% stop loss and 15-second exit</b><span>Every position is monitored and closed automatically.</span></div></div>
      </div>
    </div>
    <div class="muted" style="position:relative;z-index:1;font-size:12.5px">Paper-trading prototype · no real funds</div>
  </div>
  <div class="login-side">
    <form class="login-card" id="loginForm" autocomplete="on">
      <h2>Welcome back</h2>
      <div class="muted">Sign in to your trading dashboard</div>
      <div class="field"><label for="email">Email</label><input id="email" type="email" autocomplete="username" required></div>
      <div class="field"><label for="password">Password</label><input id="password" type="password" autocomplete="current-password" required></div>
      <div class="field hidden" id="codeField"><label for="code">6-digit code from your authenticator app</label><input id="code" inputmode="numeric" autocomplete="one-time-code" placeholder="123 456" maxlength="16"><div class="k" style="margin-top:4px">Lost your phone? Enter one of your recovery codes instead.</div></div>
      <button class="btn btn-primary btn-block" type="submit" id="loginBtn">Sign in</button>
      <div class="err" id="loginErr"></div>
      @if ($recordedAt)
      <div class="note">Test server: shows a paper-trading session recorded {{ $recordedAt }} on real market prices. Not real money.</div>
      @else
      <div class="note">Paper trading: simulated fills on live market prices. Not real money.</div>
      @endif
    </form>
  </div>
</section>

<!-- ============ APP ============ -->
<div id="app" class="app hidden">
  <aside class="side">
    <div class="brand"><div class="logo" data-icon="logo"></div>BTC Options Bot</div>
    <nav class="nav" id="nav"></nav>
    <div class="side-foot">
      <div class="user"><div class="avatar" id="avatar">A</div><div class="who"><b id="userEmail"></b><span id="userRole"></span></div>
        <button class="icon-btn" id="logout" title="Log out" data-icon="logout"></button></div>
    </div>
  </aside>
  <main class="main">
    <header class="top">
      <h1 id="pageTitle">Dashboard</h1>
      <span id="topStatus"></span>
      <div class="spacer"></div>
      <span class="tag">PAPER · {{ $recordedAt ? 'DEMO' : 'LIVE PRICES' }}</span>
      <div class="ticker"><span class="sym">BTC / USD</span><span id="topPrice" class="num">–</span><span id="topChange" class="num" style="font-size:12.5px"></span></div>
    </header>
    <div class="content">
      <div class="banner"><span data-icon="flask"></span>
        @if ($recordedAt)
        <span>Test server: replaying a paper-trading session recorded {{ $recordedAt }} on real market prices. Bot controls are available when the live engine is connected. Not real money.</span>
        @else
        <span>Paper trading: simulated fills on live market prices (Coinbase BTC Perp, or Deribit for options). Not real money.</span>
        @endif
      </div>
      <div id="page" class="fade-in"></div>
    </div>
  </main>
  <nav class="bnav" id="bnav"></nav>
</div>

<div id="overlay"></div>

<script>
const API = @json(url('/api/v1'));
// [id, title, icon, short title, role (optional), group (optional)]. Phones show 'phone' pages + a More menu.
const PAGES = [
  ['trade', 'Trade', 'bolt', 'Trade', null, 'phone'],
  ['dashboard', 'Bot dashboard', 'grid', 'Bot', null, 'phone'], ['controls', 'Bot controls', 'sliders', 'Controls', null, 'phone'],
  ['active', 'Active trade', 'timer', 'Active'], ['history', 'Trade history', 'list', 'History', null, 'phone'],
  ['performance', 'Performance', 'chart', 'Stats'],
  ['assets', 'Assets', 'wallet', 'Assets', 'owner', 'phone'],
  ['study', 'Holding-time study', 'flask', 'Study', null, 'research'],
  ['perp', 'BTC Perp (futures)', 'trend', 'Perp', null, 'research'],
  ['ai', 'AI model', 'brain', 'AI', null, 'research'],
  ['calc', 'Strategy calculator', 'pie', 'Calc', null, 'research'],
];
const ICONS = {
  logo: '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round"><path d="M7 4v3M7 15v5M17 3v4M17 13v4"/><rect x="5" y="7" width="4" height="8" rx="1" fill="#fff"/><rect x="15" y="7" width="4" height="6" rx="1" fill="#fff"/></svg>',
  grid: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="9" rx="2"/><rect x="14" y="3" width="7" height="5" rx="2"/><rect x="14" y="12" width="7" height="9" rx="2"/><rect x="3" y="16" width="7" height="5" rx="2"/></svg>',
  sliders: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/></svg>',
  timer: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2 2M9 2h6"/></svg>',
  list: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg>',
  chart: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 5-6"/></svg>',
  logout: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>',
  brain: '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 3a3 3 0 0 0-3 3 3 3 0 0 0-2 5 3 3 0 0 0 2 5 3 3 0 0 0 3 3V3zM15 3a3 3 0 0 1 3 3 3 3 0 0 1 2 5 3 3 0 0 1-2 5 3 3 0 0 1-3 3V3z"/></svg>',
  pie: '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12A9 9 0 1 1 12 3v9z"/><path d="M15 3.5A9 9 0 0 1 20.5 9H15z"/></svg>',
  shield: '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
  clock: '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
  trend: '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m3 17 6-6 4 4 8-8M15 7h6v6"/></svg>',
  layers: '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="m12 2 10 5-10 5L2 7z"/><path d="m2 17 10 5 10-5M2 12l10 5 10-5"/></svg>',
  bolt: '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M13 2 3 14h9l-1 8 10-12h-9z"/></svg>',
  cpu: '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="5" width="14" height="14" rx="2"/><path d="M9 1v4M15 1v4M9 19v4M15 19v4M1 9h4M1 15h4M19 9h4M19 15h4"/></svg>',
  wallet: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 12V8H6a2 2 0 0 1 0-4h12v4"/><path d="M4 6v12a2 2 0 0 0 2 2h14v-4"/><path d="M18 12a2 2 0 0 0 0 4h4v-4z"/></svg>',
  trophy: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0z"/><path d="M17 5h3v2a3 3 0 0 1-3 3M7 5H4v2a3 3 0 0 0 3 3"/></svg>',
  receipt: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 2v20l3-2 3 2 3-2 3 2 3-2 1 .7V2l-1 .7-3-2-3 2-3-2-3 2-3-2z"/><path d="M8 8h8M8 12h8M8 16h5"/></svg>',
  swap: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M7 4v16M3 8l4-4 4 4M17 20V4M21 16l-4 4-4-4"/></svg>',
  flask: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 3h6M10 3v6L4 20a1 1 0 0 0 1 1.5h14A1 1 0 0 0 20 20l-6-11V3"/><path d="M7 15h10"/></svg>',
  play: '<svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M7 4v16l13-8z"/></svg>',
  pause: '<svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><rect x="6" y="4" width="4" height="16" rx="1"/><rect x="14" y="4" width="4" height="16" rx="1"/></svg>',
  alert: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 3 2 20h20z"/><path d="M12 10v4M12 17h.01"/></svg>',
  replay: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>',
  download: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg>',
  upload: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 21V9M7 14l5-5 5 5M5 3h14"/></svg>',
  x: '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>',
};

let token = null, user = null, page = 'trade', tick = null, tickN = 0;
let dash = null, bot = null, prices = [], tradesCache = [], perfIncludeTest = false, histFilter = 'all';
let replay = { trade: null, start: 0, raf: 0 };
try { token = sessionStorage.getItem('token'); user = JSON.parse(sessionStorage.getItem('user') || 'null'); } catch (e) {}

const $ = id => document.getElementById(id);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const usd = (v, signed) => v == null ? '–' : (v < 0 ? '-' : (signed && v > 0 ? '+' : '')) + '$' + Math.abs(v).toLocaleString('en-US', {minimumFractionDigits:2, maximumFractionDigits:2});
const pct = (v, d = 1) => v == null ? '–' : (v * 100).toFixed(d) + '%';
const btc = v => v == null ? '–' : Number(v).toFixed(4) + ' BTC';
// Option prices are quoted in BTC; BTC Perp prices in USD.
const px = (t, which) => t[which + '_price_usd'] != null ? usd(t[which + '_price_usd']) : btc(t[which + '_price_btc']);
const tm = ms => ms ? new Date(ms).toLocaleTimeString('en-GB', {hour12:false}) + '.' + String(ms % 1000).padStart(3, '0') : '–';
const dt = ms => ms ? new Date(ms).toLocaleString('en-GB', {day:'2-digit', month:'short', hour:'2-digit', minute:'2-digit', second:'2-digit'}) : '–';
const dur = ms => ms == null ? '–' : ms < 1000 ? Math.round(ms) + ' ms' : (ms / 1000).toFixed(2) + ' s';
const label = s => s ? (s.charAt(0).toUpperCase() + s.slice(1)).replaceAll('_', ' ') : '–';
const cls = v => v > 0 ? 'pos' : v < 0 ? 'neg' : '';
const icon = n => ICONS[n] || '';
function fillIcons(root = document) { root.querySelectorAll('[data-icon]').forEach(el => { if (!el.dataset.filled) { el.insertAdjacentHTML('afterbegin', icon(el.dataset.icon)); el.dataset.filled = 1; } }); }

const STATUS_COLORS = { waiting_for_opportunity:'var(--accent2)', analysing_market:'var(--accent2)', order_pending:'var(--green)', position_open:'var(--green)', closing_position:'var(--amber)', error:'var(--red)', engine_offline:'var(--red)', stopped:'var(--muted)' };
function statusPill(s) {
  const c = STATUS_COLORS[s] || 'var(--muted)';
  return `<span class="pill" style="color:${c};background:color-mix(in srgb, ${c} 14%, transparent)"><span class="dot ${s !== 'stopped' ? 'live' : ''}"></span>${esc(label(s))}</span>`;
}
const sideChip = s => `<span class="chip ${s === 'CALL' ? 'CALL' : 'PUT'}">${s === 'CALL' ? '▲' : '▼'} ${esc(s)}</span>`;
const testChip = t => t.is_test ? '<span class="chip TEST">TEST</span>' : '';

/* ---------- charts (inline SVG, numbers only) ---------- */
let gradId = 0;
function areaChart(values, w, h, color, opts = {}) {
  if (values.length < 2) return `<svg viewBox="0 0 ${w} ${h}" width="100%" height="${h}"></svg>`;
  const lo = Math.min(...values), hi = Math.max(...values), r = (hi - lo) || 1, padL = opts.axis ? 64 : 0;
  const X = i => padL + (w - padL - 6) * i / (values.length - 1), Y = v => 10 + (h - 30) * (1 - (v - lo) / r);
  let d = `M${X(0)},${Y(values[0])}`;
  for (let i = 1; i < values.length; i++) { const mx = (X(i - 1) + X(i)) / 2; d += ` C${mx},${Y(values[i - 1])} ${mx},${Y(values[i])} ${X(i)},${Y(values[i])}`; }
  const id = 'g' + (++gradId), lx = X(values.length - 1), ly = Y(values[values.length - 1]);
  let axis = '';
  if (opts.axis) {
    for (let k = 0; k <= 3; k++) { const v = lo + r * k / 3, y = Y(v);
      axis += `<line x1="${padL}" x2="${w}" y1="${y}" y2="${y}" stroke="#1f2634" stroke-dasharray="3 5"/><text x="${padL - 10}" y="${y + 4}" text-anchor="end" fill="#5d6678" font-size="11">${opts.fmt ? opts.fmt(v) : v.toFixed(0)}</text>`; }
  }
  return `<svg viewBox="0 0 ${w} ${h}" width="100%" style="display:block;overflow:visible">
    <defs><linearGradient id="${id}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${color}" stop-opacity=".32"/><stop offset="1" stop-color="${color}" stop-opacity="0"/></linearGradient></defs>
    ${axis}<path d="${d} L${lx},${h - 20} L${padL},${h - 20} Z" fill="url(#${id})"/>
    <path d="${d}" fill="none" stroke="${color}" stroke-width="2.4" stroke-linecap="round"/>
    <circle cx="${lx}" cy="${ly}" r="7" fill="${color}" opacity=".25"/><circle cx="${lx}" cy="${ly}" r="3.5" fill="${color}"/></svg>`;
}
// Charts are drawn at their container's real width so text and dots are never stretched.
function chartWidth(name, share) {
  const el = document.querySelector(`[data-chart="${name}"]`);
  return Math.max(280, Math.round(el?.clientWidth || $('page').clientWidth * share - 40));
}
function gauge(value, threshold, color) {
  const W = 180, R = 70, cx = 90, cy = 86, v = Math.max(0, Math.min(1, value || 0));
  const pt = f => [cx - R * Math.cos(Math.PI * f), cy - R * Math.sin(Math.PI * f)];
  const arc = (f0, f1) => { const [x0, y0] = pt(f0), [x1, y1] = pt(f1); return `M${x0},${y0} A${R},${R} 0 0 1 ${x1},${y1}`; };
  const [tx0, ty0] = [cx - (R - 14) * Math.cos(Math.PI * threshold), cy - (R - 14) * Math.sin(Math.PI * threshold)];
  const [tx1, ty1] = [cx - (R + 14) * Math.cos(Math.PI * threshold), cy - (R + 14) * Math.sin(Math.PI * threshold)];
  return `<svg viewBox="0 0 ${W} 100" width="100%" style="max-width:220px">
    <path d="${arc(0, 1)}" stroke="#1d2433" stroke-width="14" fill="none" stroke-linecap="round"/>
    <path d="${arc(0, Math.max(v, 0.004))}" stroke="${color}" stroke-width="14" fill="none" stroke-linecap="round"/>
    <line x1="${tx0}" y1="${ty0}" x2="${tx1}" y2="${ty1}" stroke="#e8ecf4" stroke-width="3" stroke-linecap="round"/>
    <text x="${cx}" y="${cy - 14}" text-anchor="middle" fill="#e8ecf4" font-size="24" font-weight="800" font-family="Inter, system-ui, sans-serif">${pct(value, 2)}</text></svg>`;
}
function ring(fraction, color, size = 230) {
  const r = size / 2 - 14, c = 2 * Math.PI * r, f = Math.max(0, Math.min(1, fraction));
  return `<svg width="${size}" height="${size}" viewBox="0 0 ${size} ${size}" style="transform:rotate(-90deg)">
    <circle cx="${size / 2}" cy="${size / 2}" r="${r}" stroke="#1a2130" stroke-width="14" fill="none"/>
    <circle cx="${size / 2}" cy="${size / 2}" r="${r}" stroke="${color}" stroke-width="14" fill="none" stroke-linecap="round"
      stroke-dasharray="${c}" stroke-dashoffset="${c * (1 - f)}" style="filter:drop-shadow(0 0 6px ${color})"/></svg>`;
}

/* ---------- api ---------- */
async function api(path, opts = {}) {
  const res = await fetch(API + path, { ...opts, headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(token ? { Authorization: 'Bearer ' + token } : {}) } });
  if (res.status === 401 && token) { signOut(); throw new Error('Your session expired. Please sign in again.'); }
  const body = await res.json().catch(() => ({}));
  if (!res.ok) { const err = new Error(body.message || ('Request failed (' + res.status + ')')); err.status = res.status; err.body = body; throw err; }
  return body;
}
function toast(msg) {
  const el = document.createElement('div'); el.className = 'toast'; el.textContent = msg; document.body.append(el);
  setTimeout(() => el.remove(), 3800);
}

/* ---------- auth & shell ---------- */
function signOut() {
  token = null; user = null; clearInterval(tick); cancelAnimationFrame(replay.raf);
  clearTimeout(pTimer); practice = null; pResult = null; pInp.amount = null; page = 'trade';
  try { sessionStorage.removeItem('token'); sessionStorage.removeItem('user'); } catch (e) {}
  showLogin();
}
function showLogin() { $('app').classList.add('hidden'); $('login').classList.remove('hidden'); setTimeout(() => $('email').focus(), 50); }
async function showApp() {
  $('login').classList.add('hidden'); $('app').classList.remove('hidden');
  $('userEmail').textContent = user?.email || ''; $('userRole').textContent = user?.role || '';
  $('avatar').textContent = (user?.email || '?').charAt(0).toUpperCase();
  const visible = PAGES.filter(p => !p[4] || p[4] === user?.role);
  if (!visible.some(p => p[0] === page)) page = 'trade';
  const btn = ([id, title, ic, shortTitle], short) => `<button data-page="${id}" class="${id === page ? 'active' : ''}">${icon(ic)}<span>${short ? shortTitle : title}</span></button>`;
  $('nav').innerHTML = visible.filter(p => p[5] !== 'research').map(p => btn(p)).join('')
    + '<div class="navsec">Research</div>' + visible.filter(p => p[5] === 'research').map(p => btn(p)).join('');
  $('bnav').innerHTML = visible.filter(p => p[5] === 'phone').map(p => btn(p, true)).join('')
    + `<button id="bnavMore">${icon('list')}<span>More</span></button>`;
  $('bnavMore').onclick = () => {
    const rest = visible.filter(p => p[5] !== 'phone');
    $('overlay').innerHTML = `<div class="scrim" data-close></div><aside class="drawer"><div style="display:flex;align-items:center;gap:10px"><b style="font-size:16px">More</b><button class="icon-btn" data-close>${icon('x')}</button></div>
      <nav class="nav" style="margin-top:14px">${rest.filter(p => p[5] !== 'research').map(p => btn(p)).join('')}<div class="navsec">Research</div>${rest.filter(p => p[5] === 'research').map(p => btn(p)).join('')}</nav></aside>`;
    $('overlay').querySelectorAll('[data-close]').forEach(el => el.onclick = () => $('overlay').innerHTML = '');
    $('overlay').querySelectorAll('[data-page]').forEach(b => b.onclick = () => { $('overlay').innerHTML = ''; go(b.dataset.page); });
  };
  document.querySelectorAll('[data-page]').forEach(b => b.onclick = () => go(b.dataset.page));
  try { prices = (await api('/market/history?seconds=180')).samples.map(s => s.price); } catch (e) { prices = []; }
  go(page); clearInterval(tick); tick = setInterval(poll, 1000);
}
function go(p) {
  page = p; cancelAnimationFrame(replay.raf); replay.trade = null;
  document.querySelectorAll('[data-page]').forEach(b => b.classList.toggle('active', b.dataset.page === p));
  $('pageTitle').textContent = PAGES.find(x => x[0] === p)[1];
  const el = $('page'); el.classList.remove('fade-in'); void el.offsetWidth; el.classList.add('fade-in');
  el.innerHTML = '<div class="empty">Loading…</div>';
  poll(true);
}

async function poll(force) {
  tickN++;
  try {
    dash = await api('/dashboard');
    if (dash.btc_index_usd) { prices.push(dash.btc_index_usd); if (prices.length > 180) prices.shift(); }
    $('topStatus').innerHTML = statusPill(dash.bot_status);
    $('topPrice').textContent = usd(dash.btc_index_usd);
    const ch = prices.length > 1 ? (prices[prices.length - 1] - prices[0]) / prices[0] : 0;
    $('topChange').textContent = (ch >= 0 ? '+' : '') + (ch * 100).toFixed(3) + '%'; $('topChange').className = 'num ' + cls(ch);
    if (page === 'dashboard') { if (force || tickN % 2 === 0 || !bot) bot = await api('/bot'); if (force || tickN % 5 === 0 || !tradesCache.length) tradesCache = (await api('/trades?per_page=50')).data; renderDashboard(); }
    else if (page === 'controls') { bot = await api('/bot'); if (force || !saved || tickN % 10 === 0) await loadSettings().catch(() => {}); renderControls(); }
    else if (page === 'calc') { if (force) await renderCalc(); }
    else if (page === 'trade') { await renderTrade(force); }
    else if (page === 'active') { await renderActive(force); }
    else if (page === 'history') { if (force || tickN % 5 === 0) { tradesCache = (await api('/trades?per_page=100')).data; renderHistory(); } }
    else if (page === 'performance') { if (force || tickN % 5 === 0) renderPerformance(await api('/performance' + (perfIncludeTest ? '?include_test=1' : ''))); }
    else if (page === 'assets') { if (force || tickN % 20 === 0) await renderAssets(force); }
    else if (page === 'study') { if (force) renderStudy(studyCache ??= await api('/studies/holding-time')); }
    else if (page === 'perp') { if (force || tickN % 3 === 0) await renderPerp(); }
    else if (page === 'ai') { if (force) renderAi(aiCache ??= await api('/studies/ai-model')); }
  } catch (e) { if (force) $('page').innerHTML = `<div class="empty"><b>Could not load data</b>${esc(e.message)}</div>`; }
}

/* ---------- pages ---------- */
function kpi(iconName, color, k, v, s, vcls = '') {
  return `<div class="card kpi c3"><div class="ic" style="color:${color};background:color-mix(in srgb, ${color} 15%, transparent)">${icon(iconName)}</div>
    <div class="k">${k}</div><div class="v num ${vcls}">${v}</div>${s ? `<div class="s">${s}</div>` : ''}</div>`;
}
function candidatesTable(threshold, stop, compact) {
  const ba = compact ? '' : 'hide-sm';
  const rows = [['CALL', bot?.best_call], ['PUT', bot?.best_put]].map(([side, c]) => c ? `<tr>
    <td>${sideChip(side)}</td><td>${esc(c.instrument)}</td>${compact ? '' : `<td class="tr num ${ba}">${c.bid} / ${c.ask}</td>`}
    <td class="tr num ${c.spread_pct > stop ? 'neg' : ''}">${pct(c.spread_pct, c.spread_pct < 0.01 ? 3 : 1)}</td><td class="tr num"><b>${pct(c.probability, 2)}</b></td></tr>`
    : `<tr><td>${sideChip(side)}</td><td colspan="4" class="muted">No eligible contract</td></tr>`).join('');
  return `<div class="table-wrap"><table><thead><tr><th>Side</th><th>Contract</th>${compact ? '' : `<th class="tr ${ba}">Bid / Ask</th>`}<th class="tr">Spread</th><th class="tr">${compact ? 'Conf.' : 'Confidence'}</th></tr></thead><tbody>${rows}</tbody></table></div>
    <div class="explain">Red spread = wider than the ${pct(stop, 0)} stop loss. A trade needs ≥ ${pct(threshold, 0)} confidence after spread and fees.</div>`;
}
function renderDashboard() {
  const d = dash, s = bot?.settings || {}, thr = s.confidence_threshold ?? 0.97, stop = s.stop_loss_pct ?? 0.03;
  const recent = tradesCache.slice(0, 5).map(t => `<tr class="click" data-trade="${t.id}"><td>${sideChip(t.side)} ${testChip(t)}</td>
    <td class="num">${usd(t.entry_cost_usd)}</td><td class="num hide-sm">${dur(t.holding_ms)}</td><td class="hide-sm">${esc(label(t.exit_reason))}</td><td class="tr num ${cls(t.net_pnl_usd)}"><b>${usd(t.net_pnl_usd, true)}</b></td></tr>`).join('');
  const ch = prices.length > 1 ? prices[prices.length - 1] - prices[0] : 0;
  $('page').innerHTML = `<div class="grid">
    <div class="card hero c5">
      <div class="k" style="color:#aab6cf">Available balance</div>
      <div class="big num" style="margin-top:6px">${usd(d.available_balance_usd)}</div>
      <div class="hero-row">
        <div><span class="k" style="color:#aab6cf">Next trade (${pct(s.allocation_pct ?? .1, 0)})</span><b class="num">${usd(d.next_allocation_usd)}</b></div>
        <div><span class="k" style="color:#aab6cf">Exchange</span><b>${d.exchange_account_connected ? 'Connected' : 'Paper mode'}</b></div>
        <div><span class="k" style="color:#aab6cf">Market data</span><b>${d.market_data_connected ? (d.replay ? 'Recorded' : 'Live') : 'Offline'}</b></div>
      </div>
    </div>
    <div class="c7"><div class="grid kpis">
      ${kpi('wallet', 'var(--accent2)', 'Realised P&L', usd(d.total_realised_pnl_usd, true), 'strategy trades', cls(d.total_realised_pnl_usd))}
      ${kpi('trophy', 'var(--amber)', 'Actual win rate', d.total_trades ? pct(d.actual_win_rate) : '–', d.total_trades ? '' : 'no strategy trades yet')}
      ${kpi('receipt', 'var(--violet)', 'Completed trades', d.total_trades, 'excl. test trades')}
      ${kpi('swap', 'var(--green)', 'Won / lost', `${d.winning_trades} / ${d.losing_trades}`, '')}
    </div></div>
    <div class="card c8">
      <div class="card-h"><h3>BTC / USD index</h3><span class="r num ${cls(ch)}" style="font-weight:700">${usd(d.btc_index_usd)} <span style="font-size:12px">${ch >= 0 ? '▲' : '▼'} ${usd(Math.abs(ch))}</span></span></div>
      <div data-chart="btc">${areaChart(prices, chartWidth('btc', window.innerWidth > 1100 ? 0.66 : 1), 230, ch >= 0 ? '#22c55e' : '#f04452', { axis: true, fmt: v => '$' + Math.round(v).toLocaleString('en-US') })}</div>
      <div class="explain" style="margin-top:6px">Last ${prices.length} seconds · ${d.replay ? 'recorded session' : 'live BTC price'}</div>
    </div>
    <div class="card c4">
      <div class="card-h"><h3>AI opportunity filter</h3><span class="r chip" style="background:rgba(79,140,255,.14);color:var(--accent2)">MIN ${pct(thr, 0)}</span></div>
      <div class="gauges">
        <div>${gauge(d.model_confidence.call, thr, '#22c55e')}<div class="gauge-l pos">CALL</div></div>
        <div>${gauge(d.model_confidence.put, thr, '#f04452')}<div class="gauge-l neg">PUT</div></div>
      </div>
      <div class="explain">Estimated probability that the best CALL / PUT is profitable after spread and fees within ${s.max_hold_seconds ?? 15} s. White mark = ${pct(thr, 0)} threshold. This is model confidence, not a win rate.</div>
    </div>
    <div class="card c6"><div class="card-h"><h3>Best contracts right now</h3></div>${candidatesTable(thr, stop, true)}</div>
    <div class="card c6"><div class="card-h"><h3>Recent trades</h3><button class="r btn btn-ghost" style="padding:6px 12px;font-size:12.5px" data-goto="history">View all</button></div>
      ${recent ? `<div class="table-wrap"><table><thead><tr><th>Side</th><th>Amount</th><th class="hide-sm">Held</th><th class="hide-sm">Exit</th><th class="tr">Net P&L</th></tr></thead><tbody>${recent}</tbody></table></div>` : '<div class="empty">No trades yet</div>'}</div>
  </div>`;
  wireCommon();
}

function renderControls() {
  const s = bot.settings || {}, d = dash, disabled = d.replay ? 'disabled' : '';
  const set = (ic, title, value, sub) => `<div class="setting"><div class="ic">${icon(ic)}</div><div><b>${value}</b><span>${title}${sub ? ' · ' + sub : ''}</span></div></div>`;
  $('page').innerHTML = `<div class="grid">
    <div class="card c5">
      <div class="card-h"><h3>Bot status</h3><span class="r">${statusPill(bot.bot_status)}</span></div>
      <div class="ctl">
        <div class="row2">
          <button class="btn btn-green" data-cmd="start" ${disabled || (bot.running ? 'disabled' : '')}>${icon('play')} Start bot</button>
          <button class="btn btn-ghost" data-cmd="stop" ${disabled || (!bot.running ? 'disabled' : '')}>${icon('pause')} Stop bot</button>
        </div>
        <button class="btn btn-red" data-cmd="emergency-stop" ${disabled}>${icon('alert')} Emergency stop</button>
        <button class="btn btn-ghost" data-cmd="test-trade" ${disabled}>${icon('flask')} Run one test trade <span class="muted" style="font-weight:500">(labelled TEST)</span></button>
        <button class="btn btn-ghost" data-goto="active">${icon('replay')} Replay a recorded trade</button>
      </div>
      <div class="explain">${d.replay ? 'Controls are disabled on this test server because it shows a recorded session. They control the engine when it is connected.' : 'Stop prevents new entries; an open position still exits on schedule. Emergency stop closes it immediately.'} Only the account owner can control the bot.</div>
      ${s.entry_block_text ? `<div class="note">${icon('pause')} ${esc(s.entry_block_text)}. Safety check: no new trades for now.</div>` : ''}
    </div>
    <div class="card c7">
      <div class="card-h"><h3>Risk settings</h3>${user?.role === 'owner' && saved ? `<button class="r btn btn-primary sm" id="editSettings" style="white-space:nowrap">${icon('sliders')} Edit settings</button>` : '<span class="r muted" style="font-size:12px">Owner only</span>'}</div>
      ${saved ? `<div class="settings">
        ${set('brain', 'AI confidence threshold', '≥ ' + pct(saved.settings.confidence_threshold, 0), 'no forced trades')}
        ${set('pie', 'Capital per trade', pct(saved.settings.allocation_pct, 0) + ' of balance', 'compounding')}
        ${set('shield', 'Stop loss per trade', pct(saved.settings.stop_loss_pct, 1), esc(s.stop_reference || 'mark') + ' price')}
        ${set('clock', 'Max holding period', holdLabel(saved.settings.max_hold_seconds), 'after fill')}
        ${set('alert', 'Daily loss limit', pct(saved.settings.daily_loss_limit_pct, 0) + ' of balance', 'then the bot stops')}
        ${set('trend', 'Instrument · order type', esc(INSTRUMENT_LABEL[saved.settings.instrument]) + ' · ' + esc(label(saved.settings.order_type)), '')}
        ${set('layers', 'Open positions · leverage', 'Max 1 · 1×', 'fixed rule')}
        ${set('cpu', 'Live trading', 'Locked', 'paper only until Milestone 3')}
      </div>
      <div class="explain">Last changed ${esc(new Date(saved.updated_at).toLocaleString('en-GB', {day:'numeric', month:'short', hour:'2-digit', minute:'2-digit'}))}. Every change needs the owner's password and is recorded in the audit log.
        ${saved.engine_connected ? 'Changes are sent to the running engine straight away.' : 'This test server shows a recorded session, so changes are saved here and applied when the live engine is connected.'}
        <a href="#" data-goto="calc" style="color:var(--accent2)">Check these settings in the strategy calculator →</a></div>` : '<div class="empty">Loading settings…</div>'}
    </div>
    <div class="card c12"><div class="card-h"><h3>Password</h3><button class="r btn btn-ghost sm" id="pwChange">Change password</button></div>
      <div class="explain" style="margin-top:-6px">Use at least 10 characters with letters and numbers. Changing it signs out your other devices.</div>
    </div>
    <div class="card c12"><div class="card-h"><h3>Two-step login</h3><span class="r chip" style="${user?.two_factor_enabled ? 'background:rgba(34,197,94,.15);color:var(--green)' : 'background:rgba(139,148,167,.15);color:var(--muted)'}">${user?.two_factor_enabled ? 'ON' : 'OFF'}</span></div>
      <div class="explain" style="margin-top:-6px">${user?.two_factor_enabled
        ? 'Signing in, changing settings and connecting Coinbase need a 6-digit code from your authenticator app as well as your password.'
        : 'Adds a 6-digit code from an authenticator app (Google Authenticator, Microsoft Authenticator, Authy) to signing in and to sensitive changes. Required before live trading can ever be switched on.'}</div>
      <div style="display:flex;gap:10px;flex-wrap:wrap">${user?.two_factor_enabled
        ? `<button class="btn btn-ghost sm" id="tfaCodes">New recovery codes</button><button class="btn btn-ghost sm" id="tfaOff">Turn off</button>`
        : `<button class="btn btn-primary sm" id="tfaOn">${icon('shield')} Turn on two-step login</button>`}</div>
    </div>
    <div class="card c12"><div class="card-h"><h3>Best contracts right now</h3></div>${candidatesTable(s.confidence_threshold ?? .97, s.stop_loss_pct ?? .03)}</div>
  </div>`;
  wireCommon();
  document.querySelectorAll('[data-cmd]').forEach(b => b.onclick = () => command(b.dataset.cmd));
  if ($('editSettings')) $('editSettings').onclick = openSettings;
  if ($('pwChange')) $('pwChange').onclick = openPasswordChange;
  if ($('tfaOn')) $('tfaOn').onclick = openTwoFactorSetup;
  if ($('tfaOff')) $('tfaOff').onclick = () => openTwoFactorConfirm('Turn off two-step login', 'Turn off', '/auth/two-factor/disable', () => { setUser({ two_factor_enabled: false }); toast('Two-step login turned off'); });
  if ($('tfaCodes')) $('tfaCodes').onclick = () => openTwoFactorConfirm('New recovery codes', 'Make new codes', '/auth/two-factor/recovery-codes', r => showRecoveryCodes(r.recovery_codes));
}

/* ---------- two-step login set-up ---------- */
function setUser(changes) {
  user = { ...user, ...changes };
  try { sessionStorage.setItem('user', JSON.stringify(user)); } catch (e) {}
  if (page === 'controls') renderControls();
}
function drawer(title, body) {
  $('overlay').innerHTML = `<div class="scrim" data-close></div><aside class="drawer" style="width:min(480px,100%)">
    <div style="display:flex;align-items:center;gap:10px"><b style="font-size:16px">${esc(title)}</b><button class="icon-btn" data-close>${icon('x')}</button></div>${body}</aside>`;
  $('overlay').querySelectorAll('[data-close]').forEach(el => el.onclick = () => $('overlay').innerHTML = '');
}
function openPasswordChange() {
  drawer('Change password', `<form id="pwForm" autocomplete="off">
    <div class="field"><label for="pwOld">Current password</label><input id="pwOld" type="password" autocomplete="current-password" required></div>
    <div class="field"><label for="pwNew">New password</label><input id="pwNew" type="password" autocomplete="new-password" minlength="10" required>
      <div class="k" style="margin-top:4px">At least 10 characters, with letters and numbers.</div></div>
    <div class="field"><label for="pwNew2">New password again</label><input id="pwNew2" type="password" autocomplete="new-password" minlength="10" required></div>
    ${codeInput('pwCode')}
    <button class="btn btn-primary btn-block" type="submit" id="pwBtn">Change password</button><div class="err" id="pwErr"></div></form>`);
  $('pwForm').onsubmit = async e => {
    e.preventDefault(); $('pwErr').textContent = '';
    if ($('pwNew').value !== $('pwNew2').value) { $('pwErr').textContent = 'The two new passwords are not the same.'; return; }
    $('pwBtn').disabled = true;
    try {
      const r = await api('/auth/password', { method: 'POST', body: JSON.stringify({ current_password: $('pwOld').value,
        password: $('pwNew').value, password_confirmation: $('pwNew2').value, code: codeValue('pwCode') }) });
      $('overlay').innerHTML = '';
      toast(r.other_devices_signed_out ? `Password changed. ${r.other_devices_signed_out} other device(s) signed out.` : 'Password changed');
    } catch (err) {
      const errs = err.body?.errors || {};
      $('pwErr').textContent = (errs.current_password || errs.password || errs.code || [err.message])[0];
    } finally { if ($('pwBtn')) $('pwBtn').disabled = false; }
  };
}
function openTwoFactorSetup() {
  drawer('Turn on two-step login', `<form id="tfaPwForm" autocomplete="off">
    <div class="explain">1. Install an authenticator app on your phone (Google Authenticator, Microsoft Authenticator or Authy).</div>
    <div class="field"><label for="tfaPw">Your password, to start</label><input id="tfaPw" type="password" autocomplete="current-password" required></div>
    <button class="btn btn-primary btn-block" type="submit" id="tfaBtn">Continue</button><div class="err" id="tfaErr"></div></form>`);
  $('tfaPwForm').onsubmit = async e => {
    e.preventDefault(); $('tfaErr').textContent = ''; $('tfaBtn').disabled = true;
    try {
      const r = await api('/auth/two-factor/setup', { method: 'POST', body: JSON.stringify({ password: $('tfaPw').value }) });
      drawer('Turn on two-step login', `<form id="tfaCodeForm" autocomplete="off">
        <div class="explain">2. In the app, add an account and scan this code. If you can't scan, choose "enter a setup key" and type the key below.</div>
        <div style="background:#fff;border-radius:12px;padding:10px;width:max-content;margin:0 auto">${r.qr_svg}</div>
        <div class="field"><label>Setup key</label><div class="num" style="font-size:15px;letter-spacing:.06em;word-break:break-all;user-select:all">${esc(r.secret)}</div></div>
        <div class="field"><label for="tfaCode">3. Enter the 6-digit code the app shows</label><input id="tfaCode" inputmode="numeric" autocomplete="one-time-code" maxlength="8" required></div>
        <button class="btn btn-primary btn-block" type="submit" id="tfaBtn2">Turn on</button><div class="err" id="tfaErr2"></div></form>`);
      $('tfaCode').focus();
      $('tfaCodeForm').onsubmit = async e2 => {
        e2.preventDefault(); $('tfaErr2').textContent = ''; $('tfaBtn2').disabled = true;
        try {
          const c = await api('/auth/two-factor/confirm', { method: 'POST', body: JSON.stringify({ code: $('tfaCode').value }) });
          setUser({ two_factor_enabled: true }); showRecoveryCodes(c.recovery_codes);
        } catch (err) { $('tfaErr2').textContent = err.message; }
        finally { if ($('tfaBtn2')) $('tfaBtn2').disabled = false; }
      };
    } catch (err) { $('tfaErr').textContent = err.message; $('tfaPw').value = ''; }
    finally { if ($('tfaBtn')) $('tfaBtn').disabled = false; }
  };
}
function showRecoveryCodes(codes) {
  drawer('Your recovery codes', `<div class="explain">Two-step login is on. Write these codes down or save them somewhere safe. Each one signs you in <b>once</b> if you lose your phone. They will not be shown again.</div>
    <div class="num" style="display:grid;grid-template-columns:1fr 1fr;gap:8px;font-size:15px;background:var(--panel2);border:1px solid var(--line);border-radius:12px;padding:14px;user-select:all">${codes.map(c => `<span>${esc(c)}</span>`).join('')}</div>
    <button class="btn btn-primary btn-block" data-close style="margin-top:14px">I have saved them</button>`);
}
function openTwoFactorConfirm(title, okLabel, path, done) {
  drawer(title, `<form id="tfaForm" autocomplete="off">
    <div class="field"><label for="tfaPw3">Your password</label><input id="tfaPw3" type="password" autocomplete="current-password" required></div>
    <div class="field"><label for="tfaCode3">6-digit code from your authenticator app</label><input id="tfaCode3" inputmode="numeric" autocomplete="one-time-code" maxlength="16" required></div>
    <button class="btn btn-primary btn-block" type="submit" id="tfaBtn3">${esc(okLabel)}</button><div class="err" id="tfaErr3"></div></form>`);
  $('tfaForm').onsubmit = async e => {
    e.preventDefault(); $('tfaErr3').textContent = ''; $('tfaBtn3').disabled = true;
    try {
      const r = await api(path, { method: 'POST', body: JSON.stringify({ password: $('tfaPw3').value, code: $('tfaCode3').value }) });
      $('overlay').innerHTML = ''; done(r);
    } catch (err) { $('tfaErr3').textContent = err.message; }
    finally { if ($('tfaBtn3')) $('tfaBtn3').disabled = false; }
  };
}

/* ---------- Trade: manual CALL / PUT practice on real Coinbase prices ---------- */
let practice = null, pMarket = null, pMarketErr = null, pResult = null, pKey = '', pTimer = 0, pClock = 0;
const pInp = { amount: null, hold: 15 };
const holdTxt = s => s < 60 ? s + ' sec' : (s / 60) + ' min';
function pEstimate(t, m) {
  if (!t || !m?.bid || !m?.ask) return null;
  const exit = t.side === 'CALL' ? m.bid : m.ask, btcAmt = t.amount_usd / t.entry_price;
  const gross = t.side === 'CALL' ? btcAmt * (exit - t.entry_price) : btcAmt * (t.entry_price - exit);
  return gross - t.fee_per_side * (t.amount_usd + btcAmt * exit);
}
async function pLoad() { practice = await api('/practice'); pClock = practice.server_time_ms - Date.now(); if (practice.open) pSchedule(practice.open); }
function pSchedule(t) {
  clearTimeout(pTimer);
  pTimer = setTimeout(async function check() {
    try {
      const r = await api('/practice/trades/' + t.id);
      if (r.trade.status === 'open') { pTimer = setTimeout(check, 500); return; }
      pResult = r.trade; await pLoad(); if (page === 'trade') renderTrade(false, true);
    } catch (e) { pTimer = setTimeout(check, 1500); }
  }, Math.max(0, t.exit_due_ms - (Date.now() + pClock)) + 200);
}
async function renderTrade(force, rebuild) {
  if (force || !practice) await pLoad();
  if (force || tickN % 2 === 0 || !pMarket) { try { pMarket = await api('/market/perp'); pMarketErr = null; } catch (e) { pMarketErr = e.message; } }
  const p = practice, t = p.open, m = pMarket;
  const key = (t?.id ?? '-') + '|' + (pResult?.id ?? '-') + '|' + p.stats.trades;
  if (force || rebuild || key !== pKey || !$('tradeRoot')) { pKey = key; pBuild(); }
  if (m) {
    $('pPrice').textContent = usd(m.price);
    $('pBook').textContent = `Buy ${usd(m.ask)} · Sell ${usd(m.bid)} · cost ${pct(m.round_trip_cost_pct, 3)} per trade`;
  } else $('pBook').textContent = pMarketErr || '';
  if (t) {
    const left = Math.max(0, Math.ceil((t.exit_due_ms - (Date.now() + pClock)) / 1000));
    $('pLeft').textContent = left;
    $('pLeftK').textContent = left ? 'seconds left' : 'closing at market price…';
    $('pRing').innerHTML = ring(left / t.hold_seconds, t.side === 'CALL' ? '#22c55e' : '#f04452', 200);
    const e = pEstimate(t, m);
    $('pLive').innerHTML = e == null ? '–' : `<span class="${cls(e)}">${usd(e, true)}</span>`;
  }
}
const m0cost = () => pMarket?.round_trip_cost_pct ? pct(pMarket.round_trip_cost_pct, 2) : '0.11%';
function pBuild() {
  const p = practice, t = p.open, s = p.stats, r = pResult;
  pInp.amount ??= Math.floor(p.balance_usd * 0.10);
  const kv = (k, v, c = '') => `<div class="kv"><span>${k}</span><span class="num ${c}">${v}</span></div>`;
  const recent = p.recent.map(x => `<tr><td class="num hide-sm">${esc(new Date(x.entry_at_ms).toLocaleTimeString('en-GB'))}</td><td>${sideChip(x.side)}</td>
    <td class="tr num">${usd(x.amount_usd)}</td><td class="hide-sm">${holdTxt(x.hold_seconds)}</td>
    <td class="tr num hide-sm">${usd(x.entry_price)} → ${usd(x.exit_price)}</td><td class="tr num hide-sm">${usd(x.fees_usd)}</td>
    <td class="tr num ${cls(x.net_pnl_usd)}"><b>${usd(x.net_pnl_usd, true)}</b></td></tr>`).join('');
  const newTrade = `<div class="card-h"><h3>New trade</h3><span class="r chip" style="background:rgba(79,140,255,.14);color:var(--accent2)">PRACTICE</span></div>
      <div class="field" style="margin-top:0"><label for="pAmt">Amount (USD)</label><input id="pAmt" type="number" min="10" step="10" value="${pInp.amount}"></div>
      <div class="chips" style="margin-top:8px">${[0.1, 0.25, 0.5].map(f => `<button type="button" data-frac="${f}">${f * 100}% of balance</button>`).join('')}</div>
      <div class="field"><label>Time</label><div class="chips" id="pHolds">${p.holds.map(h => `<button type="button" data-hold="${h}" class="${h === pInp.hold ? 'on' : ''}">${holdTxt(h)}</button>`).join('')}</div></div>
      <div class="tbtns"><button class="tbtn up" data-side="CALL">▲ CALL<small>BTC goes up</small></button><button class="tbtn down" data-side="PUT">▼ PUT<small>BTC goes down</small></button></div>
      <div class="err" id="pErr"></div>
      <div class="explain" style="margin-top:4px">CALL wins if BTC is higher when the time is up, PUT wins if it is lower. Like real trading, you buy at the higher price, sell at the lower one, and pay the Coinbase fee both ways.</div>`;
  const openCard = t ? `<div class="card-h"><h3>Trade running</h3><span class="r">${sideChip(t.side)}</span></div>
      <div class="ring-wrap"><div id="pRing"></div><div class="ring-center"><div class="n num" id="pLeft">–</div><div class="k" id="pLeftK">seconds left</div></div></div>
      ${kv('Amount', usd(t.amount_usd))}${kv('Entry price', usd(t.entry_price))}${kv('If it closed now', '<b id="pLive">–</b>')}` : '';
  const result = r ? `<div class="card-h"><h3>Last result</h3><span class="r">${sideChip(r.side)}</span></div>
      <div class="big num ${cls(r.net_pnl_usd)}">${usd(r.net_pnl_usd, true)}</div>
      <div class="k" style="margin-bottom:10px">${r.net_pnl_usd > 0 ? 'You won this one' : 'You lost this one'} · ${holdTxt(r.hold_seconds)}</div>
      ${kv('Entry → exit', `${usd(r.entry_price)} → ${usd(r.exit_price)}`)}
      ${kv('Price result', usd(r.gross_pnl_usd, true), cls(r.gross_pnl_usd))}${kv('Coinbase fees', '-' + usd(r.fees_usd))}${kv('Balance now', usd(r.balance_after_usd))}
      ${r.settled_late_seconds >= 3 ? `<div class="explain">Closed ${r.settled_late_seconds} s late because the page was closed; the price at that moment was used.</div>` : ''}`
    : `<div class="card-h"><h3>Last result</h3></div><div class="empty"><b>Your result appears here</b>Pick an amount and a time, then tap CALL or PUT.</div>`;
  const hk = 'class="k" style="color:#aab6cf"';
  $('page').innerHTML = `<div id="tradeRoot" class="grid">
    <div class="card hero c12"><div style="display:flex;gap:24px;flex-wrap:wrap;align-items:flex-end;position:relative;z-index:1">
      <div style="flex:1;min-width:220px"><div ${hk}>Practice balance</div><div class="big num" style="margin-top:6px">${usd(p.balance_usd)}</div>
        <div class="k" style="color:#aab6cf;margin-top:4px">Practice money on real Coinbase BTC Perp prices and fees. Nothing is sent to Coinbase.</div></div>
      <div style="min-width:200px"><div ${hk}>BTC price now</div><div class="num" style="font-size:26px;font-weight:800" id="pPrice">–</div><div class="k num" style="color:#aab6cf" id="pBook"></div></div>
    </div>
    <div class="hero-row">
      <div><span ${hk}>Trades</span><b class="num">${s.trades}</b></div>
      <div><span ${hk}>Won / lost</span><b class="num">${s.wins} / ${s.losses}</b></div>
      <div><span ${hk}>Win rate</span><b class="num">${s.win_rate == null ? '–' : pct(s.win_rate, 0)}</b></div>
      <div><span ${hk}>Total result</span><b class="num ${cls(s.net_pnl_usd)}">${usd(s.net_pnl_usd, true)}</b></div>
      <div><span ${hk}>Fees paid</span><b class="num">${usd(s.fees_usd)}</b></div>
      ${s.trades && !t ? '<div style="margin-left:auto"><button class="btn btn-ghost sm" id="pReset">Reset practice</button></div>' : ''}
    </div></div>
    <div class="card c7">${t ? openCard : newTrade}</div>
    <div class="card c5">${result}</div>
    <div class="card c12"><div class="card-h"><h3>Your practice trades</h3><a href="#" class="r" data-goto="calc" style="color:var(--accent2);font-size:12.5px">Why short trades lose →</a></div>
      ${recent ? `<div class="table-wrap"><table><thead><tr><th class="hide-sm">Time</th><th>Side</th><th class="tr">Amount</th><th class="hide-sm">Held</th><th class="tr hide-sm">Entry → exit</th><th class="tr hide-sm">Fees</th><th class="tr">Result</th></tr></thead><tbody>${recent}</tbody></table></div>`
        : '<div class="empty">No practice trades yet.</div>'}
      <div class="explain">Every trade starts by paying the gap between the buy and sell price plus the fee on both sides (about ${m0cost()} in total). In 15 seconds BTC usually moves less than that, so most short trades end slightly negative even when the direction is right.</div></div>
  </div>`;
  wireCommon();
  if (!t) {
    $('pAmt').oninput = e => pInp.amount = +e.target.value;
    document.querySelectorAll('[data-frac]').forEach(b => b.onclick = () => { pInp.amount = Math.floor(practice.balance_usd * b.dataset.frac); $('pAmt').value = pInp.amount; });
    document.querySelectorAll('[data-hold]').forEach(b => b.onclick = () => { pInp.hold = +b.dataset.hold; document.querySelectorAll('[data-hold]').forEach(x => x.classList.toggle('on', x === b)); });
    document.querySelectorAll('[data-side]').forEach(b => b.onclick = () => pPlace(b.dataset.side));
  }
  if ($('pReset')) $('pReset').onclick = async () => {
    if (!(await confirmModal('Reset practice?', 'Your practice trades are deleted and the balance goes back to $10,000.', 'Reset'))) return;
    try { await api('/practice/reset', { method: 'POST' }); pResult = null; pInp.amount = null; await pLoad(); renderTrade(false, true); } catch (e) { toast(e.message); }
  };
}
async function pPlace(side) {
  document.querySelectorAll('[data-side]').forEach(b => b.disabled = true); $('pErr').textContent = '';
  try {
    const r = await api('/practice/trades', { method: 'POST', body: JSON.stringify({ side, amount_usd: +$('pAmt').value, hold_seconds: pInp.hold }) });
    pClock = r.server_time_ms - Date.now(); practice.open = r.trade; pResult = null; pSchedule(r.trade); renderTrade(false, true);
  } catch (e) { if ($('pErr')) { $('pErr').textContent = e.message; document.querySelectorAll('[data-side]').forEach(b => b.disabled = false); } }
}

/* ---------- "confirm it's you": password, plus the authenticator code when two-step login is on ---------- */
const codeInput = id => user?.two_factor_enabled ? `<div class="field"><label for="${id}">6-digit code from your authenticator app</label><input id="${id}" inputmode="numeric" autocomplete="one-time-code" maxlength="16" required></div>` : '';
const codeValue = id => $(id) ? $(id).value : null;

/* ---------- editable risk settings (owner, password + audit) ---------- */
let saved = null;
const INSTRUMENT_LABEL = { btc_options: 'BTC options', btc_perp: 'BTC Perp' };
const HOLDS = [[15, '15 sec'], [30, '30 sec'], [60, '1 min'], [120, '2 min'], [300, '5 min'], [900, '15 min'], [3600, '1 hour'], [14400, '4 hours'], [86400, '1 day']];
const holdLabel = s => (HOLDS.find(h => h[0] === s) || [0, s + ' s'])[1];
async function loadSettings() { saved = await api('/settings'); return saved; }
function openSettings() {
  const v = saved.settings;
  const num = (id, lab, val, min, max, step, unit, hint) => `<div class="field"><label for="${id}">${lab}</label>
    <div style="display:flex;gap:8px;align-items:center"><input id="${id}" type="number" min="${min}" max="${max}" step="${step}" value="${val}" required><span class="muted" style="width:20px">${unit}</span></div>
    <div class="k" style="margin-top:4px">${hint}</div></div>`;
  const sel = (id, lab, opts, cur) => `<div class="field"><label for="${id}">${lab}</label><select id="${id}" class="select">${opts.map(([k, t]) => `<option value="${k}" ${k == cur ? 'selected' : ''}>${esc(t)}</option>`).join('')}</select></div>`;
  $('overlay').innerHTML = `<div class="scrim" data-close></div><aside class="drawer" style="width:min(480px,100%)">
    <div style="display:flex;align-items:center;gap:10px"><b style="font-size:16px">Edit risk settings</b><button class="icon-btn" data-close>${icon('x')}</button></div>
    <form id="setForm" autocomplete="off">
      ${num('sConf', 'AI confidence threshold', +(v.confidence_threshold * 100).toFixed(1), 50, 99, 0.5, '%', 'The bot only trades when the model is at least this confident. 50 to 99%.')}
      ${num('sAlloc', 'Capital per trade', +(v.allocation_pct * 100).toFixed(1), 1, 25, 0.5, '%', 'Share of the latest balance used for each trade. 1 to 25%.')}
      ${num('sStop', 'Stop loss per trade', +(v.stop_loss_pct * 100).toFixed(2), 0.5, 20, 0.1, '%', 'The position is closed if it loses this much. 0.5 to 20%.')}
      ${sel('sHold', 'Max holding period', HOLDS, v.max_hold_seconds)}
      ${num('sDaily', 'Daily loss limit', +(v.daily_loss_limit_pct * 100).toFixed(1), 1, 50, 0.5, '%', 'The bot stops itself for the rest of the day (UTC) after losing this much. 1 to 50%.')}
      ${sel('sInstr', 'Instrument', [['btc_options', 'BTC options'], ['btc_perp', 'BTC Perp (futures)']], v.instrument)}
      ${sel('sOrder', 'Order type', [['market', 'Market (pays the spread)'], ['limit', 'Limit (cheaper, may not fill)']], v.order_type)}
      <div class="note" style="color:var(--muted);border-color:var(--line);background:var(--panel2)">Fixed rules, not editable: no leverage, one open position at a time, live trading locked until Milestone 3.</div>
      <div class="field"><label for="sPw">Your password, to confirm</label><input id="sPw" type="password" autocomplete="current-password" required></div>
      ${codeInput('sCode')}
      <button class="btn btn-primary btn-block" type="submit" id="sBtn">Save settings</button>
      <div class="err" id="sErr"></div>
    </form></aside>`;
  $('overlay').querySelectorAll('[data-close]').forEach(el => el.onclick = () => $('overlay').innerHTML = '');
  $('setForm').onsubmit = async e => {
    e.preventDefault(); $('sErr').textContent = ''; $('sBtn').disabled = true;
    const p = id => Math.round(parseFloat($(id).value) * 100) / 10000;
    try {
      const r = await api('/settings', { method: 'PUT', body: JSON.stringify({
        confidence_threshold: p('sConf'), allocation_pct: p('sAlloc'), stop_loss_pct: p('sStop'), max_hold_seconds: +$('sHold').value,
        daily_loss_limit_pct: p('sDaily'), instrument: $('sInstr').value, order_type: $('sOrder').value, password: $('sPw').value, code: codeValue('sCode') }) });
      saved = r; $('overlay').innerHTML = '';
      toast(!r.changed?.length ? 'No changes' : r.sent_to_engine ? 'Settings saved and sent to the engine' : 'Settings saved (applied when the live engine is connected)');
      poll(true);
    } catch (err) { $('sErr').textContent = err.message; $('sPw').value = ''; }
    finally { if ($('sBtn')) $('sBtn').disabled = false; }
  };
}

/* ---------- strategy calculator ---------- */
let calc = { moves: null, perp: null, perpErr: null, inp: null };
async function renderCalc() {
  if (!calc.moves) calc.moves = await api('/studies/btc-moves');
  if (!saved) { try { await loadSettings(); } catch (e) {} }
  try { calc.perp = await api('/market/perp'); calc.perpErr = null; } catch (e) { calc.perpErr = e.message; }
  if (studyCache == null) { try { studyCache = await api('/studies/holding-time'); } catch (e) {} }
  const v = saved?.settings || {};
  calc.inp ??= { balance: 10000, alloc: +((v.allocation_pct ?? 0.1) * 100).toFixed(1), order: v.order_type || 'market', maker: 0, hold: v.max_hold_seconds ?? 15 };
  const m = calc.perp, i = calc.inp;
  $('page').innerHTML = `
    <div class="card hero" style="margin-bottom:18px"><div class="k" style="color:#aab6cf">Strategy calculator · live Coinbase BTC Perp prices · ${(calc.moves.minutes).toLocaleString('en-US')} minutes of BTC history</div>
      <div style="font-size:24px;font-weight:800;letter-spacing:-.4px;margin-top:6px;position:relative;z-index:1;max-width:980px">How often must the bot be right just to break even?</div>
      <div class="explain" style="color:#aab6cf;position:relative;z-index:1">Every trade pays a cost (spread + fees). It wins or loses roughly the average BTC move for the holding time. If the move is small compared with the cost, the bot needs an unrealistic win rate. Change the inputs to see the effect.</div></div>
    <div class="grid">
      <div class="card c4"><div class="card-h"><h3>Your inputs</h3></div>
        <div class="field" style="margin-top:0"><label for="cBal">Account balance (USD)</label><input id="cBal" type="number" min="100" step="100" value="${i.balance}"></div>
        <div class="field"><label for="cAlloc">Capital per trade (%)</label><input id="cAlloc" type="number" min="1" max="100" step="1" value="${i.alloc}"></div>
        <div class="field"><label for="cHold">Holding time</label><select id="cHold" class="select">${calc.moves.holds.map(h => `<option value="${h.minutes * 60}" ${h.minutes * 60 == i.hold ? 'selected' : ''}>${esc(h.label)}</option>`).join('')}</select></div>
        <div class="field"><label>Order type</label><div class="seg" id="cOrder"><button type="button" data-o="market" class="${i.order === 'market' ? 'on' : ''}">Market</button><button type="button" data-o="limit" class="${i.order === 'limit' ? 'on' : ''}">Limit (maker)</button></div></div>
        <div class="field ${i.order === 'limit' ? '' : 'hidden'}" id="cMakerF"><label for="cMaker">Maker fee per side</label><select id="cMaker" class="select">
          ${[[0, '0% (some Coinbase fee tiers)'], [0.0002, '0.02%'], [0.0004, '0.04%']].map(([k, t]) => `<option value="${k}" ${k == i.maker ? 'selected' : ''}>${t}</option>`).join('')}</select>
          <div class="k" style="margin-top:4px">Your connected Coinbase key shows your real fee.</div></div>
        ${m ? '' : `<div class="warn">${icon('alert')}<span>Live Coinbase prices unavailable (${esc(calc.perpErr)}). Using assumed values.</span></div>`}
      </div>
      <div class="c8" id="cOut"></div>
    </div>`;
  const upd = () => { i.balance = +$('cBal').value || 0; i.alloc = +$('cAlloc').value || 0; i.hold = +$('cHold').value; i.maker = +$('cMaker').value; drawCalc(); };
  ['cBal', 'cAlloc', 'cHold', 'cMaker'].forEach(id => $(id).oninput = upd);
  $('cOrder').querySelectorAll('[data-o]').forEach(b => b.onclick = () => { i.order = b.dataset.o; $('cOrder').querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b)); $('cMakerF').classList.toggle('hidden', i.order !== 'limit'); upd(); });
  drawCalc();
}
function drawCalc() {
  const i = calc.inp, m = calc.perp || { price: dash?.btc_index_usd || 100000, spread_pct: 0.0001, fee_per_side: 0.0005, contract_size_btc: 0.01, min_contracts: 1, fee_source: 'assumed' };
  m.contract_notional_usd ??= m.price * m.contract_size_btc;
  const cost = i.order === 'limit' ? 2 * i.maker : m.spread_pct + 2 * m.fee_per_side;
  const position = i.balance * i.alloc / 100, contracts = Math.floor(position / m.contract_notional_usd);
  const breakEven = mv => (mv + cost) / (2 * mv);
  const verdict = be => be >= 1 ? ['neg', 'Impossible'] : be >= 0.6 ? ['neg', 'Not realistic'] : be >= 0.53 ? ['', 'Hard'] : ['pos', 'Needs a real edge'];
  const sel = calc.moves.holds.find(h => h.minutes * 60 == i.hold) || calc.moves.holds[0];
  const be = breakEven(sel.mean_abs_move), [vc, vt] = verdict(be);
  const optRows = studyCache?.results || [];
  const optCost = optRows.length ? Math.abs(optRows.reduce((t, r) => t + r.avg_result_pct * r.trades, 0) / optRows.reduce((t, r) => t + r.trades, 0)) : null;
  const rows = calc.moves.holds.map(h => { const b = breakEven(h.mean_abs_move), [c, t] = verdict(b);
    return `<tr class="${h === sel ? 'sel' : ''}" style="${h === sel ? 'background:rgba(79,140,255,.08)' : ''}"><td><b>${esc(h.label)}</b>${h.estimated ? ' <span class="k">est.</span>' : ''}</td>
      <td class="tr num">${pct(h.mean_abs_move, 3)}</td><td class="tr num hide-sm">${usd(position * h.mean_abs_move)}</td><td class="tr num hide-sm">${pct(cost, 3)}</td>
      <td class="tr num ${c}"><b>${b >= 1 ? 'Impossible' : pct(b, 1)}</b></td><td class="${c} hide-sm">${t}</td></tr>`; }).join('');
  $('cOut').innerHTML = `<div class="grid">
    <div class="c12"><div class="grid kpis">
      ${kpi('pie', 'var(--accent2)', 'Position per trade', usd(position), `${i.alloc}% of ${usd(i.balance)}`)}
      ${kpi('layers', contracts >= m.min_contracts ? 'var(--green)' : 'var(--red)', 'BTC Perp contracts', contracts, contracts >= m.min_contracts ? `1 contract ≈ ${usd(m.contract_notional_usd)}` : `Too small: 1 contract needs ${usd(m.contract_notional_usd)}`, contracts >= m.min_contracts ? '' : 'neg')}
      ${kpi('receipt', 'var(--violet)', 'Cost per trade', usd(position * cost), pct(cost, 3) + (i.order === 'limit' ? ' · maker fees, no spread' : ' · spread + fees both sides'))}
      ${kpi('trophy', vc === 'neg' ? 'var(--red)' : vc === 'pos' ? 'var(--green)' : 'var(--amber)', 'Break-even win rate', be >= 1 ? 'Impossible' : pct(be, 1), `${esc(sel.label)} holds · ${be >= 1 ? "cost is bigger than the average move" : vt}`, vc)}
    </div></div>
    <div class="card c12"><div class="card-h"><h3>Every holding time</h3><span class="r muted" style="font-size:12px">${esc(calc.moves.from)} to ${esc(calc.moves.to)}</span></div>
      <div class="table-wrap"><table><thead><tr><th>Hold</th><th class="tr">Avg move</th><th class="tr hide-sm">≈ per trade</th><th class="tr hide-sm">Cost</th><th class="tr">Must win</th><th class="hide-sm">Verdict</th></tr></thead><tbody>${rows}</tbody></table></div>
      <div class="explain">"Must win" = share of trades the bot must get right = (move + cost) ÷ (2 × move). A coin flip is 50%. Our AI models reached about 50–55% on unseen data, so only rows near 50% are realistic targets. Not counted: slippage on large orders, funding, and the stop loss.${i.order === 'limit' ? ' Limit orders fill only when the price comes to you, often just before it moves against you, and some never fill, so real results are worse than this table.' : ''}${optCost ? ` For comparison, BTC options cost about <b>${pct(optCost, 1)}</b> per trade in our study, far more than any move above.` : ''}</div></div>
  </div>`;
}

async function command(cmd) {
  if (cmd === 'emergency-stop' && !(await confirmModal('Emergency stop?', 'Stops the bot immediately and closes any open position at the best available price.', 'Emergency stop'))) return;
  try {
    const r = await api('/bot/' + cmd, { method: 'POST' });
    for (let i = 0; i < 20; i++) {
      await new Promise(res => setTimeout(res, 300));
      const c = await api('/bot/commands/' + r.command_id);
      if (c.processed_at_ms) { toast(`${label(cmd.replaceAll('-', '_'))}: ${c.result}`); break; }
    }
    if (cmd === 'test-trade') go('active'); else poll(true);
  } catch (e) { toast(e.message); }
}

async function renderActive(force) {
  if (replay.trade) return;  // replay animation owns the page
  const { position: p } = await api('/positions/active');
  if (p) {
    const s = bot?.settings || {}, hold = (s.max_hold_seconds ?? 15) * 1000;
    $('page').innerHTML = activeLayout({
      side: p.side, instrument: p.instrument, is_test: p.is_test, held: p.held_ms, limit: hold, remaining: p.remaining_ms,
      color: p.stop_triggered ? '#f04452' : '#4f8cff', title: 'Open position',
      rows: [['Entry price', px(p, "entry")], ['Position amount', `${usd(p.entry_cost_usd)} · ${p.contracts} contracts`],
        ['Entry time', tm(p.entry_fill_ms)], ['Unrealised P&L (at bid)', usd(p.unrealised_pnl_usd_at_bid, true), cls(p.unrealised_pnl_usd_at_bid)],
        ['Stop loss', `${usd(p.stop_loss_usd)} vs ${esc(p.stop_reference)}${p.stop_triggered ? ' · TRIGGERED' : ''}`, p.stop_triggered ? 'neg' : 'pos'],
        ['Exit status', label(p.exit_status)]],
      steps: null,
    });
    return;
  }
  if (force || !tradesCache.length) tradesCache = (await api('/trades?per_page=50')).data;
  if (!tradesCache.length) { $('page').innerHTML = '<div class="card"><div class="empty"><b>No open position</b>The bot is waiting for a qualifying opportunity.</div></div>'; return; }
  if (force) drawReplayFrame(tradesCache[0], 1, false);
}

function activeLayout(o) {
  return `<div class="grid">
    <div class="card c5" style="text-align:center">
      <div class="card-h"><h3>${o.title}</h3><span class="r">${o.badge || ''}</span></div>
      <div class="ring-wrap">${ring(o.held / o.limit, o.color)}
        <div class="ring-center"><div class="n num">${(o.remaining / 1000).toFixed(2)}</div><div class="k">seconds remaining</div>
        <div class="k" style="margin-top:6px">held ${dur(o.held)} of ${o.limit / 1000} s</div></div></div>
      ${o.footer || ''}
    </div>
    <div class="card c7">
      <div class="card-h">${sideChip(o.side)} <h3 style="font-size:15px">${esc(o.instrument)}</h3> ${o.is_test ? '<span class="chip TEST">TEST</span>' : ''}</div>
      ${o.rows.map(([k, v, c]) => `<div class="kv"><span>${k}</span><span class="num ${c || ''}">${v}</span></div>`).join('')}
    </div>
    ${o.steps ? `<div class="card c12"><div class="card-h"><h3>Trade timeline</h3></div><div class="timeline">${o.steps}</div></div>` : ''}
    ${o.chips ? `<div class="card c12"><div class="card-h"><h3>Replay a recorded trade</h3></div><div class="chips">${o.chips}</div></div>` : ''}
  </div>`;
}

function drawReplayFrame(t, f, playing) {
  const start = t.signal_ms, end = t.exit_fill_ms || start, span = Math.max(1, end - start), now = start + span * f;
  const fill = t.entry_fill_ms || start, filled = now >= fill, exitStarted = t.exit_start_ms && now >= t.exit_start_ms, closed = f >= 1;
  const held = filled ? Math.max(0, Math.min(now, end) - fill) : 0, limit = 15000, stopHit = exitStarted && t.exit_reason === 'stop_loss';
  const step = (done, title, sub, time, danger) => `<div class="step ${done ? 'done' : 'pending'} ${danger ? 'danger' : ''}"><div class="b"></div><div><b>${title}</b><span class="t">${sub}</span></div><span class="t num">${time}</span></div>`;
  const steps = step(true, 'Signal', t.is_test ? `Test trade, forced for demonstration (model ${pct(t.model_probability, 2)})` : `Model confidence ${pct(t.model_probability, 2)}`, tm(t.signal_ms))
    + step(filled, 'Entry filled', `${t.contracts} contracts @ ${px(t, "entry")}${t.contracts < t.requested_contracts ? ` · partial fill (${t.requested_contracts} requested)` : ''}`, tm(t.entry_fill_ms))
    + step(exitStarted, t.exit_reason === 'stop_loss' ? 'Stop loss triggered' : 'Exit started · ' + esc(label(t.exit_reason)), `after ${dur((t.exit_start_ms || fill) - fill)}`, tm(t.exit_start_ms), t.exit_reason === 'stop_loss')
    + step(closed, 'Position closed', `@ ${px(t, "exit")} · fees ${usd((t.entry_fee_usd || 0) + (t.exit_fee_usd || 0))}`, tm(t.exit_fill_ms));
  const chips = tradesCache.map(x => `<button class="${x.id === t.id ? 'on' : ''}" data-replay="${x.id}">#${x.id} ${esc(x.side)}${x.is_test ? ' · test' : ''}</button>`).join('');
  $('page').innerHTML = activeLayout({
    side: t.side, instrument: t.instrument, is_test: t.is_test, held, limit, remaining: Math.max(0, limit - held),
    color: stopHit ? '#f04452' : '#4f8cff', title: playing ? 'Slow-motion replay' : 'Last trade',
    badge: playing ? `<span class="chip" style="background:rgba(245,165,36,.14);color:var(--amber)">×${Math.round(6000 / span)} slower</span>` : '',
    footer: `<button class="btn btn-primary" style="margin-top:8px" data-replay="${t.id}">${icon('replay')} ${playing ? 'Restart replay' : 'Replay this trade'}</button>
      <div class="explain">${playing ? 'Real timestamps and prices, slowed down so each step is visible.' : 'No open position: the bot is waiting for a qualifying opportunity.'}</div>`,
    rows: [['Entry price', px(t, "entry")], ['Position amount', `${usd(t.entry_cost_usd)} · ${t.contracts} contracts`], ['Entry time', dt(t.entry_fill_ms)],
      ['Stop loss', stopHit ? 'Triggered' : 'Armed (3%)', stopHit ? 'neg' : 'pos'],
      ['Exit status', closed ? 'Closed · ' + esc(label(t.exit_reason)) : exitStarted ? 'Closing' : filled ? 'Holding' : 'Order pending'],
      [closed ? 'Realised P&L (after fees)' : 'P&L', closed ? `<b>${usd(t.net_pnl_usd, true)}</b>` : '—', closed ? cls(t.net_pnl_usd) : '']],
    steps, chips,
  });
  document.querySelectorAll('[data-replay]').forEach(b => b.onclick = () => startReplay(tradesCache.find(x => x.id == b.dataset.replay)));
}
function startReplay(t) {
  cancelAnimationFrame(replay.raf); replay.trade = t; replay.start = performance.now();
  const frame = now => {
    const f = Math.min(1, (now - replay.start) / 6000); drawReplayFrame(t, f, f < 1);
    if (f < 1) replay.raf = requestAnimationFrame(frame); else replay.trade = null;
  };
  replay.raf = requestAnimationFrame(frame);
}

function renderHistory() {
  const list = tradesCache.filter(t => histFilter === 'all' || (histFilter === 'test' ? t.is_test : !t.is_test));
  const rows = list.map(t => `<tr class="click" data-trade="${t.id}">
    <td><b>BTC/USD</b><div class="k">${esc(t.instrument)}</div></td><td>${sideChip(t.side)} ${testChip(t)}</td>
    <td class="tr num">${usd(t.entry_cost_usd)}</td><td class="tr num">${px(t, "entry")}</td><td class="tr num">${px(t, "exit")}</td>
    <td class="num">${dt(t.entry_fill_ms)}</td><td class="num">${dur(t.holding_ms)}</td><td class="tr num">${usd((t.entry_fee_usd || 0) + (t.exit_fee_usd || 0))}</td>
    <td>${esc(label(t.exit_reason))}</td><td class="tr num ${cls(t.net_pnl_usd)}"><b>${usd(t.net_pnl_usd, true)}</b></td></tr>`).join('');
  const cards = list.map(t => `<div class="hcard" data-trade="${t.id}"><div style="display:flex;gap:8px;align-items:center"><b>BTC/USD</b>${sideChip(t.side)}${testChip(t)}
    <span style="margin-left:auto" class="num ${cls(t.net_pnl_usd)}"><b>${usd(t.net_pnl_usd, true)}</b></span></div><div class="k">${esc(t.instrument)}</div>
    <div class="hgrid"><div><span>Amount</span>${usd(t.entry_cost_usd)}</div><div><span>Entry</span>${px(t, "entry")}</div><div><span>Exit</span>${px(t, "exit")}</div>
    <div><span>Opened</span>${tm(t.entry_fill_ms)}</div><div><span>Held</span>${dur(t.holding_ms)}</div><div><span>Exit</span>${esc(label(t.exit_reason))}</div></div></div>`).join('');
  const seg = ['all', 'strategy', 'test'].map(f => `<button class="${histFilter === f ? 'on' : ''}" data-filter="${f}">${label(f)}</button>`).join('');
  $('page').innerHTML = `<div class="card">
    <div class="card-h"><h3>${list.length} trades</h3><div class="r seg">${seg}</div></div>
    ${list.length ? `<div class="hist-table table-wrap"><table><thead><tr><th>Pair</th><th>Side</th><th class="tr">Amount</th><th class="tr">Entry</th><th class="tr">Exit</th><th>Opened</th><th>Held</th><th class="tr">Fees</th><th>Exit reason</th><th class="tr">Net P&L</th></tr></thead><tbody>${rows}</tbody></table></div><div class="hist-cards">${cards}</div>`
      : `<div class="empty"><b>No ${histFilter === 'strategy' ? 'strategy ' : ''}trades</b>${histFilter === 'strategy' ? 'No opportunity has reached the 97% confidence threshold yet.' : ''}</div>`}
  </div>`;
  document.querySelectorAll('[data-filter]').forEach(b => b.onclick = () => { histFilter = b.dataset.filter; renderHistory(); });
  wireCommon();
}

function renderPerformance(p) {
  const seg = `<div class="seg"><button class="${!perfIncludeTest ? 'on' : ''}" data-perf="0">Strategy</button><button class="${perfIncludeTest ? 'on' : ''}" data-perf="1">Incl. test trades</button></div>`;
  const curve = [p.starting_balance_usd]; let eq = p.starting_balance_usd;
  [...tradesCache].filter(t => perfIncludeTest || !t.is_test).sort((a, b) => a.exit_fill_ms - b.exit_fill_ms).forEach(t => { eq += t.net_pnl_usd; curve.push(eq); });
  const reasons = Object.entries(p.exit_reasons || {}), maxR = Math.max(1, ...reasons.map(r => r[1]));
  $('page').innerHTML = `<div style="margin-bottom:18px">${seg}</div><div class="grid">
    <div class="c12"><div class="grid kpis">
      ${kpi('wallet', 'var(--accent2)', 'Net P&L', usd(p.net_pnl_usd, true), `fees ${usd(p.total_fees_usd)}`, cls(p.net_pnl_usd))}
      ${kpi('trophy', 'var(--amber)', 'Actual win rate', p.total_trades ? pct(p.actual_win_rate) : '–', `${p.winning_trades} won · ${p.losing_trades} lost`)}
      ${kpi('trend', 'var(--violet)', 'Compounding growth', pct(p.compounding_growth_pct, 2), `max drawdown ${pct(p.max_drawdown_pct, 2)}`, cls(p.compounding_growth_pct))}
      ${kpi('clock', 'var(--green)', 'Avg holding', dur(p.average_holding_ms), 'limit 15 s')}
    </div></div>
    <div class="card c8"><div class="card-h"><h3>Equity curve</h3><span class="r muted num">${usd(p.starting_balance_usd)} → ${usd(p.strategy_equity_usd)}</span></div>
      ${p.total_trades ? `<div data-chart="equity">${areaChart(curve, chartWidth('equity', window.innerWidth > 1100 ? 0.66 : 1), 240, p.net_pnl_usd >= 0 ? '#22c55e' : '#f04452', { axis: true, fmt: v => '$' + Math.round(v).toLocaleString('en-US') })}</div>`
        : `<div class="empty"><b>No strategy trades yet</b>No opportunity reached the 97% threshold (${p.signals_evaluated.toLocaleString()} signals evaluated).</div>`}</div>
    <div class="card c4"><div class="card-h"><h3>Breakdown</h3></div>
      <div class="kv"><span>Total invested</span><span class="num">${usd(p.total_invested_usd)}</span></div>
      <div class="kv"><span>Realised profit</span><span class="num pos">${usd(p.total_realised_profit_usd)}</span></div>
      <div class="kv"><span>Realised losses</span><span class="num neg">${usd(p.total_realised_losses_usd)}</span></div>
      <div class="kv"><span>CALL / PUT trades</span><span class="num">${p.call_trades} / ${p.put_trades}</span></div>
      <div class="kv"><span>Signals evaluated</span><span class="num">${p.signals_evaluated.toLocaleString()}</span></div>
      <div class="kv"><span>Signals ≥ 97%</span><span class="num">${p.signals_accepted}</span></div>
      ${reasons.length ? `<div class="card-h" style="margin:18px 0 10px"><h3>Exit reasons</h3></div><div class="bars">${reasons.map(([k, n]) => `<div class="bar-row"><span>${esc(label(k))}</span><div class="bar"><i style="width:${100 * n / maxR}%"></i></div><span class="num tr">${n}</span></div>`).join('')}</div>` : ''}
    </div>
  </div>
  <div class="explain" style="margin-top:16px">Paper-trading results on real market prices, not live trading results. Test trades are excluded unless selected above.</div>`;
  document.querySelectorAll('[data-perf]').forEach(b => b.onclick = async () => { perfIncludeTest = b.dataset.perf === '1'; if (!tradesCache.length) tradesCache = (await api('/trades?per_page=100')).data; poll(true); });
}

/* ---------- holding-time study (recorded research results) ---------- */
let studyCache = null;
const STUDY_ORDER = ['15 s', '30 s', '60 s', '120 s', '5 min', '15 min'];
function renderStudy(s) {
  const rows = STUDY_ORDER.map(h => s.results.find(r => r.holding_time === h)).filter(Boolean);
  const sum = k => rows.reduce((t, r) => t + Number(r[k]), 0);
  const n = sum('trades'), avg = rows.reduce((t, r) => t + r.avg_result_pct * r.trades, 0) / n;
  const when = `${new Date(s.started_at).toLocaleString('en-GB', {day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: 'UTC'})} to ${new Date(s.finished_at).toLocaleTimeString('en-GB', {hour: '2-digit', minute: '2-digit', timeZone: 'UTC'})} UTC`;
  const table = rows.map(r => `<tr><td><b>${esc(r.holding_time)}</b></td><td class="tr num">${r.trades}</td><td class="tr num neg">${pct(r.win_rate)}</td>
    <td class="tr num neg"><b>${pct(r.avg_result_pct)}</b></td><td class="tr num hide-sm">${pct(r.best_result_pct)}</td><td class="tr num hide-sm">${pct(r.worst_result_pct)}</td>
    <td class="tr num neg hide-sm">${pct(r.win_rate_stop7)}</td><td class="tr num hide-sm">${pct(r.stop7_triggered_share, 0)}</td><td class="tr num">${pct(r.ai_share_ge_93)}</td></tr>`).join('');
  $('page').innerHTML = `
    <div class="card hero" style="margin-bottom:18px"><div class="k" style="color:#aab6cf">Paper-trading research · ${esc(when)}</div>
      <div style="font-size:24px;font-weight:800;letter-spacing:-.4px;margin-top:6px;position:relative;z-index:1;max-width:900px">None of the ${n.toLocaleString('en-US')} simulated trades made money, at any holding time from 15 seconds to 15 minutes.</div>
      <div class="explain" style="color:#aab6cf;position:relative;z-index:1">The cost of buying and selling an option was larger than what BTC moved. ${esc(s.source)}. No real orders, no real money.</div></div>
    <div class="grid">
      <div class="c12"><div class="grid kpis">
        ${kpi('receipt', 'var(--accent2)', 'Simulated trades', n.toLocaleString('en-US'), 'A CALL and a PUT every 30 s, at 6 holding times')}
        ${kpi('trophy', 'var(--red)', 'Winning trades', sum('wins'), 'Target asked for: 93% to 97% winners', 'neg')}
        ${kpi('wallet', 'var(--red)', 'Average result per trade', pct(avg), 'Of the option price, after spread and fees', 'neg')}
        ${kpi('brain', 'var(--violet)', 'Trades the AI rated 93%+', sum('ai_ge_93_trades'), `Of these, won: ${sum('ai_ge_93_wins')}`)}
      </div></div>
      <div class="card c12"><div class="card-h"><h3>Every trade finished below break-even</h3></div>
        <div class="explain" style="margin:-8px 0 10px">Each dot is one simulated trade: its net result as a share of the option price paid. The dashed line is break-even.</div>
        <div data-chart="strip">${studyStrip(s.trades, chartWidth('strip', 1))}</div></div>
      <div class="card c12"><div class="card-h"><h3>High AI confidence did not mean winning trades</h3></div>
        <div class="explain" style="margin:-8px 0 10px">Share of the hour when the AI's best option scored 93% or more. Under each bar: trades the AI rated 93%+ and how many won.</div>
        <div data-chart="confbars">${studyConf(rows, chartWidth('confbars', 1))}</div></div>
      <div class="card c12"><div class="card-h"><h3>Results by holding time</h3><span class="r muted" style="font-size:12px">176 trades each</span></div>
        <div class="table-wrap"><table><thead><tr><th>Holding time</th><th class="tr">Trades</th><th class="tr">Win rate</th><th class="tr">Average result</th><th class="tr hide-sm">Best trade</th><th class="tr hide-sm">Worst trade</th><th class="tr hide-sm">Win rate, 7% stop</th><th class="tr hide-sm">7% stop triggered</th><th class="tr">AI at 93%+</th></tr></thead><tbody>${table}</tbody></table></div></div>
      <div class="card c12"><div class="card-h"><h3>How the test worked</h3></div>
        <div style="max-width:900px;line-height:1.6">
          <p style="margin:0 0 10px">Every 30 seconds for 45 minutes, the engine bought the most at-the-money BTC CALL and PUT (1 contract each, about $990 per option) at the live ask price, then sold at the live bid price after each holding time. Exchange fees were charged on both sides.</p>
          <ul style="margin:0 0 12px;padding-left:18px;color:var(--muted)">
            <li>Fills were assumed instant and at the displayed price, slightly better than real trading.</li>
            <li>The stop loss was checked against the option's mark price, after fees. Buying and selling costs about 11% at once, so a 3% or 7% stop is reached almost immediately.</li>
            <li>The AI score comes from the prototype's baseline model. At 5 and 15 minutes it became overconfident, scoring 93%+ on trades that all lost. A trained, calibrated model is part of Milestone 2.</li>
            <li>This is one hour in one market, not a full backtest. Milestone 2 tests 2 to 3 years of history.</li>
          </ul>
          <div class="note" style="color:var(--text);border-color:rgba(79,140,255,.35);background:rgba(79,140,255,.08)"><b>What this means:</b> holding times up to 15 minutes do not cover the cost of entering and leaving an options position. Longer holding times, a different instrument, or limit orders are the options to test next, before any real money is used.</div>
        </div></div>
    </div>`;
}
function studyStrip(trades, W) {
  const H = 300, L = 54, R = 10, T = 12, B = 34, lo = -0.24, hi = 0.02, y = v => T + (hi - v) / (hi - lo) * (H - T - B);
  const bw = (W - L - R) / STUDY_ORDER.length, jit = id => ((Math.sin(id * 12.9898) * 43758.5453) % 1 + 1) % 1;
  let g = '';
  for (const t of [0, -0.05, -0.10, -0.15, -0.20]) g += `<line x1="${L}" x2="${W - R}" y1="${y(t)}" y2="${y(t)}" stroke="${t === 0 ? '#8b94a7' : '#1f2634'}" ${t === 0 ? 'stroke-dasharray="4 5"' : ''}/><text x="${L - 10}" y="${y(t) + 4}" text-anchor="end" fill="#5d6678" font-size="11">${pct(t, 0)}</text>`;
  g += `<text x="${W - R}" y="${y(0) - 6}" text-anchor="end" fill="#8b94a7" font-size="11">break-even</text>`;
  for (const [id, h, , v] of trades) { const i = STUDY_ORDER.indexOf(h); if (i < 0) continue; g += `<circle cx="${(L + bw * i + bw * (0.15 + 0.7 * jit(id))).toFixed(1)}" cy="${y(Math.max(lo, v)).toFixed(1)}" r="2.6" fill="#4f8cff" fill-opacity=".45"/>`; }
  STUDY_ORDER.forEach((h, i) => g += `<text x="${L + bw * (i + .5)}" y="${H - 10}" text-anchor="middle" fill="#c9d1e0" font-size="12" font-weight="700">${h}</text>`);
  return `<svg viewBox="0 0 ${W} ${H}" width="100%" role="img" aria-label="Net result of every simulated trade by holding time">${g}</svg>`;
}
function studyConf(rows, W) {
  const H = 260, L = 54, R = 10, T = 22, B = 52, top = 0.2, y = v => T + (top - v) / top * (H - T - B), bw = (W - L - R) / rows.length;
  let g = '';
  for (const t of [0, 0.05, 0.10, 0.15, 0.20]) g += `<line x1="${L}" x2="${W - R}" y1="${y(t)}" y2="${y(t)}" stroke="${t === 0 ? '#2a3242' : '#1f2634'}"/><text x="${L - 10}" y="${y(t) + 4}" text-anchor="end" fill="#5d6678" font-size="11">${pct(t, 0)}</text>`;
  rows.forEach((r, i) => {
    const cx = L + bw * (i + .5), v = r.ai_share_ge_93, k = r.ai_ge_93_trades;
    if (v > 0) g += `<rect x="${cx - 16}" y="${y(v)}" width="32" height="${y(0) - y(v)}" rx="4" fill="#4f8cff"/>`;
    g += `<text x="${cx}" y="${y(v) - 7}" text-anchor="middle" fill="#e8ecf4" font-size="12" font-weight="700">${pct(v)}</text>`;
    g += `<text x="${cx}" y="${H - 30}" text-anchor="middle" fill="#c9d1e0" font-size="12" font-weight="700">${esc(r.holding_time)}</text>`;
    g += `<text x="${cx}" y="${H - 12}" text-anchor="middle" fill="${k ? '#f04452' : '#5d6678'}" font-size="11.5" font-weight="${k ? 700 : 400}">${k ? `${r.ai_ge_93_wins} of ${k} won` : 'none'}</text>`;
  });
  return `<svg viewBox="0 0 ${W} ${H}" width="100%" role="img" aria-label="Share of time the AI scored 93% or more, by holding time">${g}</svg>`;
}

/* ---------- BTC Perp (Milestone 2 futures track) ---------- */
let perpStudy;  // undefined = not fetched, null = not published yet
async function renderPerp() {
  let m;
  try { m = await api('/market/perp'); }
  catch (e) { $('page').innerHTML = `<div class="card"><div class="empty"><b>Live Coinbase data unavailable</b>${esc(e.message)}</div></div>`; return; }
  if (studyCache === null || studyCache === undefined) { try { studyCache = await api('/studies/holding-time'); } catch (e) {} }
  if (perpStudy === undefined) { try { perpStudy = await api('/studies/perp'); } catch (e) { perpStudy = null; } }
  const optRows = studyCache?.results || [];
  const optCost = optRows.length ? Math.abs(optRows.reduce((t, r) => t + r.avg_result_pct * r.trades, 0) / optRows.reduce((t, r) => t + r.trades, 0)) : null;
  const rt = m.round_trip_cost_pct, ratio = optCost && rt ? Math.round(optCost / rt) : null;
  const needed = m.contract_notional_usd * m.min_contracts / 0.10;
  const bar = (label, v, max, color, note) => `<div class="bar-row" style="grid-template-columns:150px 1fr 90px"><span>${label}</span>
    <div class="bar" style="height:12px"><i style="width:${Math.max(0.6, 100 * v / max)}%;background:${color}"></i></div><span class="num tr"><b>${pct(v, 2)}</b></span></div>
    ${note ? `<div class="k" style="margin:-6px 0 6px 160px">${note}</div>` : ''}`;
  const ps = perpStudy?.results || [];
  const studyHtml = ps.length ? `<div class="table-wrap"><table><thead><tr><th>Holding time</th><th class="tr">Trades</th><th class="tr">Win rate</th><th class="tr hide-sm">Win rate before fees</th><th class="tr">Average result</th><th class="tr hide-sm">Average BTC move</th></tr></thead><tbody>
      ${ps.map(r => `<tr><td><b>${r.horizon_s < 60 ? r.horizon_s + ' s' : (r.horizon_s / 60) + ' min'}</b></td><td class="tr num">${r.trades}</td>
        <td class="tr num ${r.win_rate >= 0.5 ? 'pos' : 'neg'}">${pct(r.win_rate)}</td><td class="tr num hide-sm">${pct(r.win_rate_before_fees)}</td>
        <td class="tr num ${cls(r.avg_result_pct)}"><b>${pct(r.avg_result_pct, 3)}</b></td><td class="tr num hide-sm">${pct(r.avg_abs_move_pct, 3)}</td></tr>`).join('')}
      </tbody></table></div><div class="explain">Live study ${esc(new Date(perpStudy.started_at).toLocaleString('en-GB', {day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: 'UTC'}))} UTC: a simulated long and short every 30 s at the real bid and ask, no leverage, fee ${pct(perpStudy.fee_per_side, 2)} per side.</div>`
    : `<div class="empty"><b>Live study in progress</b>Simulated long and short trades every 30 seconds on live BTC Perp prices, at 15 s to 15 min holding times. Results will appear here.</div>`;
  $('page').innerHTML = `
    <div class="card hero" style="margin-bottom:18px"><div class="k" style="color:#aab6cf">Milestone 2 · futures track · live Coinbase data</div>
      <div style="font-size:24px;font-weight:800;letter-spacing:-.4px;margin-top:6px;position:relative;z-index:1;max-width:900px">Trading BTC Perp costs ${pct(rt, 2)} per round trip right now${ratio ? `, about ${ratio}× less than the BTC options we tested` : ''}.</div>
      <div class="explain" style="color:#aab6cf;position:relative;z-index:1">Round trip = buy at the ask, sell at the bid, plus the fee on both sides. ${esc(m.name)} on ${esc(m.venue)} (Coinbase Derivatives Exchange, US-regulated). Research only: no orders are placed.</div></div>
    <div class="grid">
      <div class="card c7"><div class="card-h"><h3>Live market</h3><span class="r pill" style="color:var(--green);background:rgba(34,197,94,.14)"><span class="dot live"></span>Live</span></div>
        <div class="grid" style="gap:12px;grid-template-columns:repeat(auto-fit,minmax(150px,1fr))">
          <div><div class="k">Price</div><div class="num" style="font-size:22px;font-weight:800">${usd(m.price)}</div></div>
          <div><div class="k">Bid / ask</div><div class="num" style="font-size:16px;font-weight:700;margin-top:4px">${usd(m.bid)} / ${usd(m.ask)}</div><div class="k num">${m.bid_size} / ${m.ask_size} contracts</div></div>
          <div><div class="k">Spread</div><div class="num" style="font-size:22px;font-weight:800">${pct(m.spread_pct, 3)}</div></div>
        </div>
        <div style="margin-top:16px">
          <div class="kv"><span>Fee per side</span><span class="num">${pct(m.fee_per_side, 3)} <span class="k">(${esc(m.fee_source)})</span></span></div>
          <div class="kv"><span>Round-trip cost</span><span class="num"><b>${pct(rt, 3)}</b></span></div>
          <div class="kv"><span>Funding rate</span><span class="num">${m.funding_rate == null ? '–' : pct(m.funding_rate, 4)} per ${esc((m.funding_interval || '').replace('3600s', 'hour'))}</span></div>
          <div class="kv"><span>Open interest · 24h volume</span><span class="num">${(m.open_interest ?? 0).toLocaleString('en-US')} · ${(m.volume_24h ?? 0).toLocaleString('en-US')} contracts</span></div>
          <div class="kv"><span>Updated</span><span class="num">${esc(new Date(m.as_of).toLocaleTimeString('en-GB'))} (every 3 s)</span></div>
        </div></div>
      <div class="card c5"><div class="card-h"><h3>Position size</h3><span class="r chip" style="background:rgba(79,140,255,.14);color:var(--accent2)">NO LEVERAGE</span></div>
        <div class="kv"><span>1 contract</span><span class="num">${m.contract_size_btc} BTC ≈ <b>${usd(m.contract_notional_usd)}</b></span></div>
        <div class="kv"><span>Smallest order</span><span class="num">${m.min_contracts} contract</span></div>
        <div class="kv"><span>Balance needed for 10% per trade</span><span class="num"><b>${usd(needed)}</b></span></div>
        <div class="explain">At no leverage, each trade must hold at least one contract, so 10% sizing needs about ten contracts' worth of balance. Coinbase offers leverage, but the bot will not use it.</div></div>
      <div class="card c12"><div class="card-h"><h3>Cost per round trip: options vs BTC Perp</h3></div>
        <div class="bars">
          ${optCost ? bar('BTC options', optCost, optCost, 'var(--red)', 'Average loss per simulated options trade in our 3 Nov study') : ''}
          ${bar('BTC Perp (now)', rt, optCost || rt, 'var(--green)', 'Live spread plus fee on both sides')}
        </div></div>
      <div class="card c12"><div class="card-h"><h3>BTC Perp holding-time study</h3></div>${studyHtml}</div>
    </div>`;
}

/* ---------- AI model results (v1 and v2) ---------- */
let aiCache = null;
const hLabel = m => m < 60 ? `${m} min` : m < 1440 ? `${m / 60} h` : `${m / 1440} day`;
const AI_COLORS = ['#4f8cff', '#a78bfa', '#f5a524'];
function renderAi(s) {
  const v2 = s.v2.horizons, v1 = s.v1.horizons;
  const big = v2.flatMap(h => h.confidence_vs_reality.filter(r => r.signals >= 1000).map(r => ({ ...r, h: h.horizon_min })));
  const best = big.reduce((a, r) => (r.direction_accuracy > (a?.direction_accuracy ?? 0) ? r : a), null);
  const at97 = v2.map(h => h.confidence_vs_reality.find(r => r.confidence === 0.97)).filter(Boolean).map(r => r.direction_accuracy);
  const lo97 = Math.min(...at97), hi97 = Math.max(...at97);
  const v2rows = v2.map((h, i) => `<tr><td><span class="dot" style="display:inline-block;color:${AI_COLORS[i]};margin-right:8px"></span><b>${hLabel(h.horizon_min)}</b></td>
    <td class="tr num">${h.direction_auc.toFixed(3)}</td>
    <td class="hide-sm">${h.folds.map(f => `<span class="chip" style="background:var(--panel2);margin:2px" title="${esc(f.from)} to ${esc(f.to)}">${f.auc.toFixed(2)}</span>`).join('')}</td>
    <td class="tr num ${cls(h.best_strategy?.total_return)}">${h.best_strategy ? `<b>${pct(h.best_strategy.total_return, 1)}</b><div class="k">${h.best_strategy.trades} trades · conf ≥ ${pct(h.best_strategy.confidence, 0)}</div>` : '–'}</td>
    <td class="tr num neg hide-sm">${pct(h.always_long.total_return, 1)}<div class="k">${h.always_long.trades} trades</div></td></tr>`).join('');
  const v1rows = v1.map(h => {
    const n97 = h.sides.long.signals_97 + h.sides.short.signals_97;
    return `<tr><td><b>${hLabel(h.horizon_min)}</b></td><td class="tr num">${h.sides.long.auc.toFixed(2)} / ${h.sides.short.auc.toFixed(2)}</td>
      <td class="hide-sm k">${h.sides.long.top_features.map(esc).join(', ')}</td>
      <td class="tr num">${n97}</td><td class="tr num ${cls(h.best_strategy?.total_return)}">${h.best_strategy ? pct(h.best_strategy.total_return, 1) : 'too few trades'}</td></tr>`;
  }).join('');
  $('page').innerHTML = `
    <div class="card hero" style="margin-bottom:18px"><div class="k" style="color:#aab6cf">Milestone 2 · AI model · ${(s.data.minutes).toLocaleString('en-US')} minutes of BTC prices, ${esc(s.data.from)} to ${esc(s.data.to)}</div>
      <div style="font-size:24px;font-weight:800;letter-spacing:-.4px;margin-top:6px;position:relative;z-index:1;max-width:980px">We trained two AI models on two years of BTC data. Neither found a reliable profit after costs, and when they said "97% sure", they were right only ${pct(lo97, 0)} to ${pct(hi97, 0)} of the time.</div>
      <div class="explain" style="color:#aab6cf;position:relative;z-index:1">Every result below is from data the model never saw while learning. Costs: ${pct(s.round_trip_cost, 3)} per round trip (BTC Perp spread plus fees).</div></div>
    <div class="grid">
      <div class="c12"><div class="grid kpis">
        ${kpi('receipt', 'var(--accent2)', 'Minutes of BTC data', s.data.minutes.toLocaleString('en-US'), 'Two years, 1-minute prices from Coinbase')}
        ${kpi('clock', 'var(--violet)', 'Unseen test period', '12 months', '4 quarters, each tested with a model trained only on earlier data')}
        ${kpi('trophy', 'var(--amber)', 'Best real accuracy', best ? pct(best.direction_accuracy, 1) : '–', best ? `${hLabel(best.h)} holds, confidence ≥ ${pct(best.confidence, 0)}. A coin flip is 50%` : '')}
        ${kpi('brain', 'var(--red)', 'When the AI said 97%', `${pct(lo97, 0)}–${pct(hi97, 0)}`, 'Share actually right (model v2)', 'neg')}
      </div></div>
      <div class="card c12"><div class="card-h"><h3>Confidence vs reality</h3><span class="r muted" style="font-size:12px">Model v2 · predicts up or down</span></div>
        <div class="explain" style="margin:-8px 0 10px">How sure the AI said it was (across) against how often it was actually right (up). If it were honest, the lines would follow the dashed diagonal. They stay near the 50% coin-flip line and fall below it at high confidence.</div>
        <div data-chart="aiconf">${aiConfChart(v2, chartWidth('aiconf', 1))}</div></div>
      <div class="card c12"><div class="card-h"><h3>Model v2: direction, longer holds</h3><span class="r muted" style="font-size:12px">${s.v2.features} inputs · 4 quarterly tests</span></div>
        <div class="table-wrap"><table><thead><tr><th>Hold</th><th class="tr">Direction AUC</th><th class="hide-sm">Each quarter</th><th class="tr">Best setting (10% per trade)</th><th class="tr hide-sm">Buy every time</th></tr></thead><tbody>${v2rows}</tbody></table></div>
        <div class="explain">AUC 0.50 means no better than chance. "Best setting" is the most profitable confidence level with at least 20 trades over 12 months, so even this flatters the model.</div></div>
      <div class="card c12"><div class="card-h"><h3>Model v1: profit after costs, short holds</h3><span class="r muted" style="font-size:12px">Tested on ${esc(v1[0].test_from.slice(0, 10))} to ${esc(v1[0].test_to.slice(0, 10))}</span></div>
        <div class="table-wrap"><table><thead><tr><th>Hold</th><th class="tr">AUC long / short</th><th class="hide-sm">What it relied on</th><th class="tr">"97%" signals</th><th class="tr">Best setting</th></tr></thead><tbody>${v1rows}</tbody></table></div>
        <div class="explain">v1 scored well (AUC up to 0.74) because it learned when BTC would move a lot, not which way. Big moves are just as likely to go against you, so this did not turn into profit.</div></div>
      <div class="card c12"><div class="card-h"><h3>What this means and what comes next</h3></div>
        <div style="max-width:900px;line-height:1.6">
          <p style="margin:0 0 10px">Price history alone does not predict BTC well enough to beat trading costs, at any holding time from 5 minutes to 1 day. High confidence scores were not trustworthy on new data, so <b>the bot will not trade on them</b>.</p>
          <ul style="margin:0;padding-left:18px;color:var(--muted)">
            <li><b style="color:var(--text)">Order-book data:</b> we now record the BTC Perp order book every second (depth, buying vs selling pressure, perp vs spot gap, funding). This information is not in price history and is the most promising source of an edge.</li>
            <li><b style="color:var(--text)">Lower costs:</b> limit orders instead of paying the spread; your connected Coinbase key will show your real fee.</li>
            <li><b style="color:var(--text)">Risk control:</b> using the AI to decide when not to trade and how much to size.</li>
          </ul></div></div>
    </div>`;
}
function aiConfChart(v2, W) {
  const H = 320, L = 54, R = 92, T = 16, B = 40, x = c => L + (c - 0.5) / 0.5 * (W - L - R), y = a => T + (1 - (a - 0.2) / 0.8) * (H - T - B);
  let g = '';
  for (const a of [0.2, 0.4, 0.5, 0.6, 0.8, 1.0]) g += `<line x1="${L}" x2="${W - R}" y1="${y(a)}" y2="${y(a)}" stroke="${a === 0.5 ? '#5d6678' : '#1f2634'}" ${a === 0.5 ? 'stroke-dasharray="2 4"' : ''}/><text x="${L - 10}" y="${y(a) + 4}" text-anchor="end" fill="#5d6678" font-size="11">${pct(a, 0)}</text>`;
  for (const c of [0.5, 0.6, 0.7, 0.8, 0.9, 1.0]) g += `<text x="${x(c)}" y="${H - 18}" text-anchor="middle" fill="#5d6678" font-size="11">${pct(c, 0)}</text>`;
  g += `<text x="${(L + W - R) / 2}" y="${H - 2}" text-anchor="middle" fill="#8b94a7" font-size="11">AI confidence</text>`;
  g += `<line x1="${x(0.5)}" y1="${y(0.5)}" x2="${x(1)}" y2="${y(1)}" stroke="#8b94a7" stroke-dasharray="5 5"/><text x="${x(0.93)}" y="${y(0.98) - 6}" text-anchor="end" fill="#8b94a7" font-size="11">if the AI were right</text>`;
  g += `<text x="${W - R + 6}" y="${y(0.5) + 4}" fill="#8b94a7" font-size="11">coin flip</text>`;
  v2.forEach((h, i) => {
    const pts = h.confidence_vs_reality.map(r => [x(r.confidence), y(Math.max(0.2, r.direction_accuracy))]);
    g += `<polyline points="${pts.map(p => p.join(',')).join(' ')}" fill="none" stroke="${AI_COLORS[i]}" stroke-width="2.5" stroke-linejoin="round"/>`;
    g += pts.map(p => `<circle cx="${p[0]}" cy="${p[1]}" r="3.5" fill="${AI_COLORS[i]}"/>`).join('');
    const last = pts[pts.length - 1];
    g += `<text x="${last[0] + 8}" y="${last[1] + 4 + (i - 1) * 12}" fill="${AI_COLORS[i]}" font-size="12" font-weight="700">${hLabel(h.horizon_min)}</text>`;
  });
  return `<svg viewBox="0 0 ${W} ${H}" width="100%" role="img" aria-label="AI confidence against actual accuracy">${g}</svg>`;
}

/* ---------- assets (owner's own Coinbase wallet, read-only) ---------- */
const COINBASE_URL = 'https://www.coinbase.com/';
async function renderAssets(force) {
  // Never redraw over a connect form someone is filling in.
  if (!force && $('cbForm')) return;
  let w, conn = { connected: false };
  try { w = await api('/wallet'); }
  catch (e) {
    $('page').innerHTML = `<div class="card"><div class="empty"><b>Couldn't load your wallet</b>${esc(e.message)}</div>
      <div style="text-align:center"><button class="btn btn-ghost" id="cbDisconnect">Disconnect Coinbase key</button></div></div>`;
    $('cbDisconnect').onclick = disconnectCoinbase;
    return;
  }
  try { conn = await api('/coinbase/connection'); } catch (e) {}
  const paper = `<div class="card c5"><div class="card-h"><h3>Paper trading balance</h3><span class="r chip TEST">SIMULATED</span></div>
    <div class="big num">${usd(w.paper?.balance_usd)}</div>
    <div class="explain">Used by the bot while it runs in paper mode. It is not money in your Coinbase account.</div></div>`;
  if (!w.connected) {
    $('page').innerHTML = `<div class="grid">${paper}
      <div class="card c7"><div class="card-h"><h3>Connect your Coinbase account</h3><span class="r chip" style="background:rgba(139,148,167,.15);color:var(--muted)">NOT CONNECTED</span></div>
        <div class="explain" style="margin-top:-6px">In Coinbase, create an API key with the <b>View</b> permission only and the <b>ECDSA</b> signature type, then paste it here. The app checks the key with Coinbase and refuses any key that can trade or move money.</div>
        <form id="cbForm" autocomplete="off">
          <div class="field"><label for="cbKey">API key name</label><input id="cbKey" placeholder="organizations/…/apiKeys/…" spellcheck="false" required></div>
          <div class="field"><label for="cbPem">Private key</label><textarea id="cbPem" rows="5" placeholder="-----BEGIN EC PRIVATE KEY-----" spellcheck="false" required></textarea></div>
          <div class="field"><label for="cbPw">Your app password</label><input id="cbPw" type="password" autocomplete="current-password" required></div>
          ${codeInput('cbCode')}
          <button class="btn btn-primary btn-block" type="submit" id="cbBtn">Check and connect</button>
          <div class="err" id="cbErr"></div>
        </form>
        <div class="note" style="color:var(--muted);border-color:var(--line);background:var(--panel2);margin-top:6px">The key is stored encrypted and is never shown again. Deposits and withdrawals happen only in your own Coinbase account: this app cannot send or withdraw funds.</div>
      </div></div>`;
    $('cbForm').onsubmit = async e => {
      e.preventDefault(); $('cbErr').textContent = ''; $('cbBtn').disabled = true; $('cbBtn').textContent = 'Checking with Coinbase…';
      try {
        await api('/coinbase/connection', { method: 'POST', body: JSON.stringify({ key_name: $('cbKey').value, private_key: $('cbPem').value, password: $('cbPw').value, code: codeValue('cbCode') }) });
        $('cbForm').reset(); toast('Coinbase connected (View only)'); renderAssets(true);
      } catch (err) { $('cbErr').textContent = err.message; $('cbPw').value = ''; }
      finally { if ($('cbBtn')) { $('cbBtn').disabled = false; $('cbBtn').textContent = 'Check and connect'; } }
    };
    return;
  }
  const rows = w.accounts.map(a => `<tr>
    <td><div style="display:flex;align-items:center;gap:10px"><span class="coin">${esc(a.code.slice(0, 4))}</span><div><b>${esc(a.code)}</b><div class="k">${esc(a.name)}</div></div></div></td>
    <td class="tr num"><b>${esc(a.balance)}</b></td><td class="tr num hide-sm">${a.usd_estimate == null ? '–' : usd(a.usd_estimate)}</td>
    <td class="tr"><button class="btn btn-ghost sm" data-deposit="${esc(a.id)}">Deposit</button> <button class="btn btn-ghost sm hide-sm" data-history="${esc(a.id)}">History</button></td></tr>`).join('');
  $('page').innerHTML = `<div class="grid">
    <div class="card hero c7"><div class="k" style="color:#aab6cf">Estimated total value</div>
      <div class="big num" style="margin-top:6px">${usd(w.usd_estimate_total)}</div>
      <div class="hero-row" style="gap:12px">
        <button class="btn btn-primary" data-deposit="${esc(w.accounts[0]?.id || '')}">${icon('download')} Deposit</button>
        <a class="btn btn-ghost" href="${COINBASE_URL}" target="_blank" rel="noopener">${icon('upload')} Withdraw in Coinbase</a>
      </div>
      <div class="explain" style="position:relative;z-index:1;color:#aab6cf">Read-only view of your Coinbase account. Estimates use the BTC index and 1:1 for USD stablecoins.</div>
      ${conn.connected ? `<div class="explain" style="position:relative;z-index:1;color:#aab6cf;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
        <span class="chip" style="background:rgba(34,197,94,.14);color:var(--green)">CONNECTED · VIEW ONLY</span><span class="num">${esc(conn.key)}</span>
        ${conn.fee_tier?.taker_fee_rate ? `<span>Futures fee: ${pct(Number(conn.fee_tier.taker_fee_rate), 3)} taker</span>` : ''}
        <button class="btn btn-ghost sm" id="cbDisconnect">Disconnect</button></div>` : ''}</div>
    ${paper}
    <div class="card c12"><div class="card-h"><h3>Your assets</h3><span class="r muted" style="font-size:12px">From Coinbase · refreshes every 30 s</span></div>
      ${w.accounts.length ? `<div class="table-wrap"><table><thead><tr><th>Asset</th><th class="tr">Balance</th><th class="tr hide-sm">≈ USD</th><th></th></tr></thead><tbody>${rows}</tbody></table></div>` : '<div class="empty">No assets found in this Coinbase account.</div>'}
    </div></div>`;
  document.querySelectorAll('[data-deposit]').forEach(b => b.onclick = () => b.dataset.deposit && openDeposit(w.accounts, b.dataset.deposit));
  document.querySelectorAll('[data-history]').forEach(b => b.onclick = () => openHistory(w.accounts.find(a => a.id === b.dataset.history)));
  if ($('cbDisconnect')) $('cbDisconnect').onclick = disconnectCoinbase;
}

async function disconnectCoinbase() {
  if (!(await confirmModal('Disconnect Coinbase?', 'The stored key is deleted from this app. Also delete the key in Coinbase if you no longer need it.', 'Disconnect'))) return;
  try { await api('/coinbase/connection', { method: 'DELETE' }); toast('Coinbase disconnected'); renderAssets(true); }
  catch (e) { toast(e.message); }
}

async function openDeposit(accounts, id) {
  const a = accounts.find(x => x.id === id); if (!a) return;
  const options = accounts.map(x => `<option value="${esc(x.id)}" ${x.id === id ? 'selected' : ''}>${esc(x.code)} · ${esc(x.name)}</option>`).join('');
  $('overlay').innerHTML = `<div class="scrim" data-close></div><aside class="drawer">
    <div style="display:flex;align-items:center;gap:10px"><b style="font-size:16px">Deposit</b><button class="icon-btn" data-close>${icon('x')}</button></div>
    <div class="field"><label for="depAsset">Asset</label><select id="depAsset" class="select">${options}</select></div>
    <div id="depBody" style="margin-top:18px"><div class="empty">Loading your deposit address…</div></div></aside>`;
  $('overlay').querySelectorAll('[data-close]').forEach(el => el.onclick = () => $('overlay').innerHTML = '');
  $('depAsset').onchange = e => openDeposit(accounts, e.target.value);
  let list;
  try { list = (await api(`/wallet/${encodeURIComponent(id)}/addresses`)).addresses; }
  catch (e) { $('depBody').innerHTML = `<div class="empty"><b>Couldn't load the address</b>${esc(e.message)}</div>`; return; }
  if (!list.length) {
    $('depBody').innerHTML = `<div class="empty"><b>No ${esc(a.code)} deposit address yet</b>Open Coinbase, choose ${esc(a.code)} → Receive to get your address, then come back and refresh.</div>
      <a class="btn btn-primary btn-block" href="${COINBASE_URL}" target="_blank" rel="noopener">Open Coinbase</a>`;
    return;
  }
  $('depBody').innerHTML = list.map((ad, i) => `<div class="addr">
      <div class="qr"><img src="${ad.qr}" alt="QR code of the ${esc(a.code)} deposit address" width="200" height="200"></div>
      <div class="k" style="margin-top:14px">${esc(a.code)} deposit address${ad.network ? ` · <b style="color:var(--text)">${esc(label(ad.network))} network</b>` : ''}</div>
      <div class="addr-row"><code id="addr${i}">${esc(ad.address)}</code><button class="btn btn-ghost sm" data-copy="${i}">Copy</button></div>
      <div class="warn">${icon('alert')}<span>Send only <b>${esc(a.code)}</b> to this address${ad.network ? ` on the <b>${esc(label(ad.network))}</b> network` : ''}. Sending another coin or using another network can lose the funds. ${ad.network ? '' : 'Check the network in Coinbase before sending.'}</span></div>
    </div>`).join('');
  $('depBody').querySelectorAll('[data-copy]').forEach(b => b.onclick = async () => {
    const el = $('addr' + b.dataset.copy);
    try { await navigator.clipboard.writeText(el.textContent); toast('Address copied'); }
    catch (e) { const r = document.createRange(); r.selectNodeContents(el); const s = getSelection(); s.removeAllRanges(); s.addRange(r); toast('Press Ctrl+C to copy the selected address'); }
  });
}

async function openHistory(a) {
  if (!a) return;
  $('overlay').innerHTML = `<div class="scrim" data-close></div><aside class="drawer" style="width:min(640px,100%)">
    <div style="display:flex;align-items:center;gap:10px"><b style="font-size:16px">${esc(a.code)} history</b><button class="icon-btn" data-close>${icon('x')}</button></div>
    <div id="histBody" style="margin-top:18px"><div class="empty">Loading…</div></div></aside>`;
  $('overlay').querySelectorAll('[data-close]').forEach(el => el.onclick = () => $('overlay').innerHTML = '');
  let txs;
  try { txs = (await api(`/wallet/${encodeURIComponent(a.id)}/transactions`)).transactions; }
  catch (e) { $('histBody').innerHTML = `<div class="empty"><b>Couldn't load the history</b>${esc(e.message)}</div>`; return; }
  $('histBody').innerHTML = txs.length ? `<div class="table-wrap"><table><thead><tr><th>Date</th><th>Type</th><th class="tr">Amount</th><th>Status</th></tr></thead><tbody>${txs.map(t => `<tr>
      <td class="num">${t.created_at ? esc(new Date(t.created_at).toLocaleString('en-GB', {day:'2-digit', month:'short', hour:'2-digit', minute:'2-digit'})) : '–'}</td>
      <td>${esc(label(t.type))}${t.hash ? `<div class="k" title="${esc(t.hash)}">${esc(t.hash.slice(0, 10))}…</div>` : ''}</td>
      <td class="tr num ${cls(parseFloat(t.amount))}"><b>${esc(t.amount ?? '–')} ${esc(t.currency ?? '')}</b>${t.native_amount ? `<div class="k">${esc(t.native_amount)} ${esc(t.native_currency)}</div>` : ''}</td>
      <td>${esc(label(t.status))}</td></tr>`).join('')}</tbody></table></div>` : '<div class="empty">No transactions yet.</div>';
}

/* ---------- shared bits ---------- */
function wireCommon() {
  document.querySelectorAll('[data-trade]').forEach(el => el.onclick = () => openTrade(el.dataset.trade));
  document.querySelectorAll('[data-goto]').forEach(el => el.onclick = () => go(el.dataset.goto));
}
async function openTrade(id) {
  let t; try { t = await api('/trades/' + id); } catch (e) { return toast(e.message); }
  const kv = (k, v, c = '') => `<div class="kv"><span>${k}</span><span class="num ${c}">${v}</span></div>`;
  $('overlay').innerHTML = `<div class="scrim" data-close></div><aside class="drawer">
    <div style="display:flex;align-items:center;gap:10px">${sideChip(t.side)} ${testChip(t)}<b style="font-size:16px">Trade #${t.id}</b><button class="icon-btn" data-close>${icon('x')}</button></div>
    <div class="k" style="margin-top:6px">${esc(t.instrument)}</div>
    <div class="big num ${cls(t.net_pnl_usd)}" style="margin:18px 0 2px">${usd(t.net_pnl_usd, true)}</div><div class="k">Net realised P&L after fees</div>
    <div class="card-h" style="margin:22px 0 6px"><h3>Execution</h3></div>
    ${kv('Status', esc(label(t.status)))}${kv('Exit reason', esc(label(t.exit_reason)))}${kv('Contracts', `${t.contracts} of ${t.requested_contracts} requested`)}
    ${kv('Allocation (10%)', usd(t.allocation_usd))}${kv('Model confidence', pct(t.model_probability, 2))}
    <div class="card-h" style="margin:22px 0 6px"><h3>Prices & timing</h3></div>
    ${kv('Entry price', px(t, "entry"))}${kv('Exit price', px(t, "exit"))}${kv('BTC index at entry', usd(t.entry_index_usd))}
    ${kv('Signal', dt(t.signal_ms))}${kv('Entry fill', tm(t.entry_fill_ms))}${kv('Exit fill', tm(t.exit_fill_ms))}${kv('Holding', dur(t.holding_ms))}
    <div class="card-h" style="margin:22px 0 6px"><h3>Money</h3></div>
    ${kv('Investment', usd(t.entry_cost_usd))}${kv('Exit value', usd(t.exit_value_usd))}${kv('Gross P&L', usd(t.gross_pnl_usd, true), cls(t.gross_pnl_usd))}
    ${kv('Entry fee', usd(t.entry_fee_usd))}${kv('Exit fee', usd(t.exit_fee_usd))}${kv('Net P&L', `<b>${usd(t.net_pnl_usd, true)}</b>`, cls(t.net_pnl_usd))}
    ${kv('Balance before', usd(t.balance_before_usd))}${kv('Balance after', usd(t.balance_after_usd))}
  </aside>`;
  $('overlay').querySelectorAll('[data-close]').forEach(el => el.onclick = () => $('overlay').innerHTML = '');
}
function confirmModal(title, text, okLabel) {
  return new Promise(resolve => {
    $('overlay').innerHTML = `<div class="scrim" data-v="0"></div><div class="modal"><h3 style="margin:0 0 8px">${esc(title)}</h3><div class="muted">${esc(text)}</div>
      <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:22px"><button class="btn btn-ghost" data-v="0">Cancel</button><button class="btn btn-red" data-v="1">${esc(okLabel)}</button></div></div>`;
    $('overlay').querySelectorAll('[data-v]').forEach(el => el.onclick = () => { $('overlay').innerHTML = ''; resolve(el.dataset.v === '1'); });
  });
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') $('overlay').innerHTML = ''; });

$('loginForm').onsubmit = async e => {
  e.preventDefault(); $('loginErr').textContent = ''; $('loginBtn').disabled = true;
  try {
    const r = await api('/auth/login', { method: 'POST', body: JSON.stringify({ email: $('email').value, password: $('password').value, code: $('code').value || null, device_name: 'web' }) });
    token = r.token; user = r.user; $('password').value = ''; $('code').value = ''; $('codeField').classList.add('hidden');
    try { sessionStorage.setItem('token', token); sessionStorage.setItem('user', JSON.stringify(user)); } catch (err) {}
    showApp();
  } catch (err) {
    $('loginErr').textContent = err.message;
    if (err.body?.two_factor_required) { $('codeField').classList.remove('hidden'); $('code').value = ''; $('code').focus(); }
  }
  finally { $('loginBtn').disabled = false; }
};
$('logout').onclick = async () => { try { await api('/auth/logout', { method: 'POST' }); } catch (e) {} signOut(); };
fillIcons();
token ? showApp() : showLogin();
</script>
</body>
</html>
