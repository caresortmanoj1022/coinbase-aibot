<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>BTC Options Bot</title>
<style>
  :root { --bg:#0f1115; --card:#181b22; --line:#262b35; --text:#e7e9ee; --muted:#8a92a3; --green:#2fbf71; --red:#e5484d; --amber:#f5a524; --accent:#4f8cff; }
  * { box-sizing:border-box; }
  body { margin:0; background:var(--bg); color:var(--text); font:15px/1.45 system-ui,-apple-system,Segoe UI,Roboto,sans-serif; }
  .wrap { max-width:480px; margin:0 auto; padding:0 16px 88px; }
  .banner { background:#3a2a05; color:var(--amber); text-align:center; font-size:13px; padding:6px 16px; font-weight:600; }
  header { display:flex; justify-content:space-between; align-items:center; padding:14px 0; }
  h1 { font-size:18px; margin:0; } h2 { font-size:15px; margin:18px 0 8px; color:var(--muted); font-weight:600; }
  .card { background:var(--card); border:1px solid var(--line); border-radius:12px; padding:14px; margin-bottom:10px; }
  .grid { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
  .k { color:var(--muted); font-size:12px; } .v { font-size:18px; font-weight:600; margin-top:2px; overflow-wrap:anywhere; }
  .row { display:flex; justify-content:space-between; gap:12px; padding:4px 0; } .row span:first-child { color:var(--muted); }
  .pos { color:var(--green); } .neg { color:var(--red); }
  .pill { display:inline-block; padding:2px 10px; border-radius:99px; font-size:12px; font-weight:600; background:#262b35; }
  .CALL { background:rgba(47,191,113,.15); color:var(--green); } .PUT { background:rgba(229,72,77,.15); color:var(--red); }
  button { font:inherit; border:0; border-radius:10px; padding:12px; font-weight:600; cursor:pointer; width:100%; }
  .btn-start { background:var(--green); color:#04140b; } .btn-stop { background:#2b3140; color:var(--text); }
  .btn-emerg { background:var(--red); color:#fff; } .btn-test { background:transparent; border:1px solid var(--line); color:var(--text); }
  .btn-link { background:none; color:var(--muted); width:auto; padding:4px; }
  input { width:100%; padding:12px; border-radius:10px; border:1px solid var(--line); background:#0f1115; color:var(--text); font:inherit; margin-bottom:10px; }
  nav { position:fixed; bottom:0; left:0; right:0; background:var(--card); border-top:1px solid var(--line); display:flex; justify-content:center; }
  nav button { background:none; color:var(--muted); width:auto; flex:1; max-width:96px; padding:12px 4px; font-size:12px; border-radius:0; }
  nav button.active { color:var(--accent); }
  .hidden { display:none; } .muted { color:var(--muted); font-size:13px; } .err { color:var(--red); font-size:13px; min-height:18px; }
  .bar { height:6px; background:#262b35; border-radius:99px; overflow:hidden; margin-top:8px; } .bar > div { height:100%; background:var(--accent); }
  .trade { cursor:pointer; }
</style>
</head>
<body>
@if ($recordedAt)
<div class="banner">DEMO — replaying a paper-trading session recorded {{ $recordedAt }} on real market prices. Not real money.</div>
@else
<div class="banner">PAPER TRADING — simulated fills on live Deribit prices. Not real money.</div>
@endif
<div class="wrap">
  <header><h1>BTC Options Bot</h1><button class="btn-link hidden" id="logout">Log out</button></header>

  <section id="login" class="card">
    <h2 style="margin-top:0">Sign in</h2>
    <form id="loginForm">
      <input id="email" type="email" placeholder="Email" autocomplete="username" required>
      <input id="password" type="password" placeholder="Password" autocomplete="current-password" required>
      <div class="err" id="loginErr"></div>
      <button class="btn-start" type="submit">Sign in</button>
    </form>
  </section>

  <section id="tab-dashboard" class="tab hidden">
    <div class="card"><div class="row"><span>Bot status</span><span class="pill" id="d-status">–</span></div>
      <div class="row"><span>Market data</span><span id="d-feed">–</span></div>
      <div class="row"><span>Coinbase account</span><span id="d-acct">Not connected (paper mode)</span></div>
      <div class="row"><span>BTC index</span><span id="d-index">–</span></div></div>
    <div class="grid">
      <div class="card"><div class="k">Available balance</div><div class="v" id="d-bal">–</div></div>
      <div class="card"><div class="k">Next trade (10%)</div><div class="v" id="d-alloc">–</div></div>
      <div class="card"><div class="k">Realised P&amp;L</div><div class="v" id="d-pnl">–</div></div>
      <div class="card"><div class="k">Actual win rate</div><div class="v" id="d-wr">–</div></div>
      <div class="card"><div class="k">Trades (W / L)</div><div class="v" id="d-trades">–</div></div>
      <div class="card"><div class="k">Model confidence</div><div class="v" id="d-conf">–</div></div>
    </div>
    <p class="muted">Model confidence is the model's estimate for the best candidate right now. It is not a win rate. Trades require ≥ <span id="d-thr">97%</span>. Strategy statistics exclude test trades.</p>
  </section>

  <section id="tab-controls" class="tab hidden">
    <div class="card"><div class="row"><span>Status</span><span class="pill" id="c-status">–</span></div></div>
    <div class="grid" style="margin-bottom:10px">
      <button class="btn-start" data-cmd="start">Start bot</button>
      <button class="btn-stop" data-cmd="stop">Stop bot</button>
    </div>
    <button class="btn-emerg" data-cmd="emergency-stop" style="margin-bottom:10px">Emergency stop (close position now)</button>
    <button class="btn-test" data-cmd="test-trade">Run one test trade (ignores 97% rule, labelled TEST)</button>
    <div class="err" id="c-msg"></div>
    <h2>Risk settings (read-only in prototype)</h2>
    <div class="card" id="c-settings"></div>
    <h2>Best candidates now</h2>
    <div class="card" id="c-cands"></div>
  </section>

  <section id="tab-active" class="tab hidden">
    <div id="a-none" class="card muted">No open position.</div>
    <div id="a-pos" class="card hidden">
      <div class="row"><span>Instrument</span><span id="a-inst"></span></div>
      <div class="row"><span>Direction</span><span class="pill" id="a-side"></span></div>
      <div class="row"><span>Contracts</span><span id="a-qty"></span></div>
      <div class="row"><span>Entry price</span><span id="a-entry"></span></div>
      <div class="row"><span>Position amount</span><span id="a-cost"></span></div>
      <div class="row"><span>Entry time</span><span id="a-time"></span></div>
      <div class="row"><span>Remaining hold</span><span id="a-rem"></span></div>
      <div class="bar"><div id="a-bar" style="width:0"></div></div>
      <div class="row" style="margin-top:8px"><span>Unrealised P&amp;L (at bid)</span><span id="a-pnl"></span></div>
      <div class="row"><span>Stop loss</span><span id="a-stop"></span></div>
      <div class="row"><span>Exit status</span><span id="a-exit"></span></div>
    </div>
  </section>

  <section id="tab-history" class="tab hidden"><div id="h-list"></div></section>

  <section id="tab-detail" class="tab hidden"><button class="btn-link" id="back">← Back</button><div class="card" id="t-detail"></div></section>

  <section id="tab-performance" class="tab hidden"><div class="card" id="p-body"></div>
    <p class="muted">Paper trading results on live market prices. Not live trading results. Test trades are excluded.</p></section>
</div>

<nav id="nav" class="hidden">
  <button data-tab="dashboard" class="active">Dashboard</button><button data-tab="controls">Controls</button>
  <button data-tab="active">Active</button><button data-tab="history">History</button><button data-tab="performance">Stats</button>
</nav>

<script>
const API = @json(url('/api/v1'));
let token = null, tab = 'dashboard', timer = null;
try { token = sessionStorage.getItem('token'); } catch (e) {}

const $ = id => document.getElementById(id);
const usd = v => v == null ? '–' : (v < 0 ? '-$' : '$') + Math.abs(v).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
const pct = (v, d = 1) => v == null ? '–' : (v * 100).toFixed(d) + '%';
const time = ms => ms ? new Date(ms).toLocaleString() : '–';
const signed = (el, v) => { el.textContent = usd(v); el.className = v > 0 ? 'pos' : v < 0 ? 'neg' : ''; };
const label = s => (s || '–').replaceAll('_', ' ');

async function api(path, opts = {}) {
  const res = await fetch(API + path, { ...opts, headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', ...(token ? { Authorization: 'Bearer ' + token } : {}) } });
  if (res.status === 401) { signOut(); throw new Error('Session expired'); }
  const body = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error(body.message || ('HTTP ' + res.status));
  return body;
}

function signOut() {
  token = null; try { sessionStorage.removeItem('token'); } catch (e) {}
  clearInterval(timer); show(false);
}

function show(loggedIn) {
  $('login').classList.toggle('hidden', loggedIn); $('nav').classList.toggle('hidden', !loggedIn);
  $('logout').classList.toggle('hidden', !loggedIn);
  if (loggedIn) { switchTab(tab); timer = setInterval(refresh, 1000); } else document.querySelectorAll('.tab').forEach(t => t.classList.add('hidden'));
}

function switchTab(name) {
  tab = name;
  document.querySelectorAll('.tab').forEach(t => t.classList.toggle('hidden', t.id !== 'tab-' + name));
  document.querySelectorAll('nav button').forEach(b => b.classList.toggle('active', b.dataset.tab === name));
  refresh();
}

function kv(container, rows) {
  container.replaceChildren(...rows.map(([k, v, cls]) => {
    const r = document.createElement('div'); r.className = 'row';
    const a = document.createElement('span'); a.textContent = k;
    const b = document.createElement('span'); b.textContent = v; if (cls) b.className = cls;
    r.append(a, b); return r;
  }));
}

async function refresh() {
  try {
    if (tab === 'dashboard') {
      const d = await api('/dashboard');
      $('d-status').textContent = label(d.bot_status);
      $('d-feed').textContent = d.market_data_connected ? 'Connected (Deribit public)' : 'Disconnected';
      $('d-index').textContent = usd(d.btc_index_usd);
      $('d-bal').textContent = usd(d.available_balance_usd); $('d-alloc').textContent = usd(d.next_allocation_usd);
      signed($('d-pnl'), d.total_realised_pnl_usd);
      $('d-wr').textContent = d.total_trades ? pct(d.actual_win_rate) : 'No trades';
      $('d-trades').textContent = `${d.total_trades} (${d.winning_trades} / ${d.losing_trades})`;
      const c = d.model_confidence; $('d-conf').textContent = `C ${pct(c.call, 2)} · P ${pct(c.put, 2)}`;
      $('d-thr').textContent = pct(c.threshold, 0);
    } else if (tab === 'controls') {
      const b = await api('/bot'); $('c-status').textContent = label(b.bot_status);
      const s = b.settings || {};
      kv($('c-settings'), [['Mode', s.mode], ['Confidence threshold', pct(s.confidence_threshold, 0)], ['Capital allocation', pct(s.allocation_pct, 0)],
        ['Stop loss (per trade)', pct(s.stop_loss_pct, 0) + ' vs ' + (s.stop_reference || '')], ['Max holding', (s.max_hold_seconds ?? '–') + ' s after fill'],
        ['Simulated latency', (s.simulated_latency_ms ?? '–') + ' ms'], ['Model', s.model_version]]);
      const rows = [];
      for (const [side, c] of [['CALL', b.best_call], ['PUT', b.best_put]]) {
        rows.push([side, c ? `${c.instrument}  ·  p=${pct(c.probability, 2)}  ·  spread ${pct(c.spread_pct)}` : 'none eligible']);
      }
      kv($('c-cands'), rows);
    } else if (tab === 'active') {
      const { position: p } = await api('/positions/active');
      $('a-none').classList.toggle('hidden', !!p); $('a-pos').classList.toggle('hidden', !p);
      if (p) {
        $('a-inst').textContent = p.instrument + (p.is_test ? ' (TEST)' : ''); $('a-side').textContent = p.side; $('a-side').className = 'pill ' + p.side;
        $('a-qty').textContent = p.contracts; $('a-entry').textContent = p.entry_price_btc + ' BTC'; $('a-cost').textContent = usd(p.entry_cost_usd);
        $('a-time').textContent = time(p.entry_fill_ms); $('a-rem').textContent = (p.remaining_ms / 1000).toFixed(1) + ' s';
        $('a-bar').style.width = Math.min(100, p.held_ms / 150) + '%';
        signed($('a-pnl'), p.unrealised_pnl_usd_at_bid);
        $('a-stop').textContent = `${usd(p.stop_loss_usd)} vs ${p.stop_reference}` + (p.stop_triggered ? ' — TRIGGERED' : '');
        $('a-exit').textContent = label(p.exit_status);
      }
    } else if (tab === 'history') {
      const page = await api('/trades?per_page=50');
      const list = $('h-list');
      if (!page.data.length) { list.innerHTML = '<div class="card muted">No trades yet.</div>'; return; }
      list.replaceChildren(...page.data.map(t => {
        const card = document.createElement('div'); card.className = 'card trade';
        card.onclick = () => openTrade(t.id);
        const head = document.createElement('div'); head.className = 'row';
        const left = document.createElement('span'); left.style.color = 'var(--text)'; left.textContent = t.instrument;
        const pill = document.createElement('span'); pill.className = 'pill ' + t.side; pill.textContent = t.side + (t.is_test ? ' · TEST' : '');
        head.append(left, pill); card.append(head);
        const body = document.createElement('div');
        kv(body, [['Amount', usd(t.entry_cost_usd)], ['Entry → exit', `${t.entry_price_btc ?? '–'} → ${t.exit_price_btc ?? '–'} BTC`],
          ['Opened', time(t.entry_fill_ms)], ['Closed', time(t.exit_fill_ms)], ['Held', t.holding_ms != null ? (t.holding_ms / 1000).toFixed(2) + ' s' : '–'],
          ['Fees', usd((t.entry_fee_usd || 0) + (t.exit_fee_usd || 0))], ['Net P&L', usd(t.net_pnl_usd), t.net_pnl_usd > 0 ? 'pos' : 'neg'],
          ['Status', `${label(t.status)} · ${label(t.exit_reason)}`]]);
        card.append(body); return card;
      }));
    } else if (tab === 'performance') {
      const p = await api('/performance');
      kv($('p-body'), [['Total trades', p.total_trades], ['Winning / losing', `${p.winning_trades} / ${p.losing_trades}`], ['Actual win rate', p.total_trades ? pct(p.actual_win_rate) : '–'],
        ['Total invested', usd(p.total_invested_usd)], ['Realised profit', usd(p.total_realised_profit_usd), 'pos'], ['Realised losses', usd(p.total_realised_losses_usd), 'neg'],
        ['Net P&L', usd(p.net_pnl_usd), p.net_pnl_usd >= 0 ? 'pos' : 'neg'], ['Fees paid', usd(p.total_fees_usd)], ['CALL / PUT trades', `${p.call_trades} / ${p.put_trades}`],
        ['Avg holding', p.average_holding_ms != null ? (p.average_holding_ms / 1000).toFixed(2) + ' s' : '–'], ['Max drawdown', pct(p.max_drawdown_pct, 2)],
        ['Compounding growth', pct(p.compounding_growth_pct, 2)], ['Signals evaluated / accepted', `${p.signals_evaluated} / ${p.signals_accepted}`]]);
    }
  } catch (e) { /* transient errors are shown on the next successful refresh */ }
}

async function openTrade(id) {
  const t = await api('/trades/' + id); switchTab('detail');
  kv($('t-detail'), Object.entries(t).map(([k, v]) => [label(k), v == null ? '–' : String(v)]));
}

$('loginForm').onsubmit = async e => {
  e.preventDefault(); $('loginErr').textContent = '';
  try {
    const r = await api('/auth/login', { method: 'POST', body: JSON.stringify({ email: $('email').value, password: $('password').value, device_name: 'web' }) });
    token = r.token; try { sessionStorage.setItem('token', token); } catch (e) {}
    $('password').value = ''; show(true);
  } catch (err) { $('loginErr').textContent = err.message; }
};
$('logout').onclick = async () => { try { await api('/auth/logout', { method: 'POST' }); } catch (e) {} signOut(); };
$('back').onclick = () => switchTab('history');
document.querySelectorAll('nav button').forEach(b => b.onclick = () => switchTab(b.dataset.tab));
document.querySelectorAll('[data-cmd]').forEach(b => b.onclick = async () => {
  const cmd = b.dataset.cmd;
  if (cmd === 'emergency-stop' && !confirm('Emergency stop: stop the bot and close any open position immediately?')) return;
  $('c-msg').textContent = '';
  try {
    const r = await api('/bot/' + cmd, { method: 'POST' });
    for (let i = 0; i < 20; i++) {
      await new Promise(res => setTimeout(res, 300));
      const c = await api('/bot/commands/' + r.command_id);
      if (c.processed_at_ms) { $('c-msg').textContent = `${label(cmd)}: ${c.result}`; break; }
    }
    if (cmd === 'test-trade') switchTab('active');
  } catch (err) { $('c-msg').textContent = err.message; }
});
show(!!token);
</script>
</body>
</html>
