import 'dart:async';

import 'package:flutter/material.dart';

import '../api.dart';
import '../format.dart';
import '../theme.dart';
import '../widgets.dart';

/// Friendly words for the bot's status.
String botStatusText(String s) => switch (s) {
      'waiting_for_opportunity' => 'Watching the market',
      'analysing_market' => 'Analysing the market',
      'order_pending' => 'Opening a trade',
      'position_open' => 'Trade open',
      'closing_position' => 'Closing the trade',
      'stopped' => 'Stopped',
      'engine_offline' => 'Offline',
      'error' => 'Problem, check below',
      _ => label(s),
    };

double? _d(dynamic v) => v == null ? null : double.tryParse('$v');

/// The automatic bot, live from the server: status, Start / Stop, what it is looking at, open trade, its trades,
/// and the safety rules that protect the account. The bot decides and trades by itself; the owner only starts or
/// stops it.
class AutoBotScreen extends StatefulWidget {
  const AutoBotScreen({super.key, required this.api, required this.owner, required this.active, required this.onOpenSettings});

  final ApiClient api;
  final bool owner;
  final bool active;
  final VoidCallback onOpenSettings;

  @override
  State<AutoBotScreen> createState() => _AutoBotScreenState();
}

class _AutoBotScreenState extends State<AutoBotScreen> {
  Map<String, dynamic>? _dash;
  Map<String, dynamic>? _bot;
  Map<String, dynamic>? _perf;
  Map<String, dynamic>? _position;
  Map<String, dynamic>? _settings;
  List<Map<String, dynamic>> _trades = const [];
  List<Map<String, dynamic>> _alerts = const []; // open problems found by the server's monitor
  List<double> _prices = const [];
  String? _err;
  String? _busy; // command being sent
  Timer? _timer;
  int _n = 0;

  ApiClient get api => widget.api;

  @override
  void initState() {
    super.initState();
    if (widget.active) _start();
  }

  @override
  void didUpdateWidget(AutoBotScreen old) {
    super.didUpdateWidget(old);
    if (widget.active && !old.active) _start();
    if (!widget.active && old.active) _timer?.cancel();
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  void _start() {
    _timer?.cancel();
    _load(full: true);
    _timer = Timer.periodic(const Duration(seconds: 3), (_) => _load(full: ++_n % 5 == 0));
  }

  Future<void> _load({bool full = false}) async {
    if (full) _loadAlerts();
    try {
      final results = await Future.wait([
        api.get('/dashboard'),
        api.get('/bot'),
        api.get('/positions/active'),
        api.get('/market/history?seconds=180'),
        if (full) api.get('/performance'),
        if (full) api.get('/trades?per_page=15'),
        if (full) api.get('/settings'),
      ]);
      if (!mounted) return;
      setState(() {
        _dash = results[0];
        _bot = results[1];
        _position = results[2]['position'] as Map<String, dynamic>?;
        _prices = ((results[3]['samples'] as List?) ?? const []).map((e) => (e['price'] as num).toDouble()).toList();
        if (full) {
          _perf = results[4];
          _trades = ((results[5]['data'] as List?) ?? const []).cast<Map<String, dynamic>>();
          _settings = (results[6]['settings'] as Map?)?.cast<String, dynamic>();
        }
        _err = null;
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _err = e.message);
    }
  }

  /// Separate from [_load] so a server without the alerts endpoint still shows everything else.
  Future<void> _loadAlerts() async {
    try {
      final r = await api.get('/alerts');
      if (mounted) setState(() => _alerts = ((r['open'] as List?) ?? const []).cast<Map<String, dynamic>>());
    } on ApiException {
      // Older server: no alerts to show.
    }
  }

  bool get _replay => _dash?['replay'] == true;

  /// What the bot trades, as the bot itself reports it (falls back to the saved setting).
  String? get _tradesText {
    final engine = (_bot?['settings'] as Map?) ?? const {};
    final instrument = engine['instrument'] ?? _settings?['instrument'];
    final order = engine['order_type'] ?? _settings?['order_type'];
    final what = switch (instrument) {
      'btc_perp' => 'Bitcoin futures (BTC Perp) on Coinbase',
      'btc_options' => 'BTC options',
      _ => null,
    };
    if (what == null) return null;
    return order == 'limit' ? 'Trades $what · limit orders (lower fees)' : 'Trades $what · market orders';
  }
  bool get _running => _bot?['running'] == true;

  Future<void> _command(String cmd) async {
    if (cmd == 'emergency-stop') {
      final ok = await showDialog<bool>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: const Text('Emergency stop?'),
          content: const Text('Stops the bot immediately and closes any open trade at the best available price.'),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
            FilledButton(
              style: FilledButton.styleFrom(backgroundColor: AppColors.red),
              onPressed: () => Navigator.pop(ctx, true),
              child: const Text('Emergency stop'),
            ),
          ],
        ),
      );
      if (ok != true) return;
    }
    setState(() => _busy = cmd);
    String message;
    try {
      final r = await api.post('/bot/$cmd');
      final id = r['command_id'];
      message = 'Sent. Waiting for the bot…';
      for (var i = 0; i < 20; i++) {
        await Future<void>.delayed(const Duration(milliseconds: 400));
        final c = await api.get('/bot/commands/$id');
        if (c['processed_at_ms'] != null) {
          message = '${c['result'] ?? 'Done'}';
          break;
        }
      }
    } on ApiException catch (e) {
      message = e.message;
    }
    if (!mounted) return;
    setState(() => _busy = null);
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
    _load(full: true);
  }

  @override
  Widget build(BuildContext context) {
    final d = _dash;
    if (d == null) {
      return Center(
        child: _err == null
            ? const CircularProgressIndicator()
            : Padding(
                padding: const EdgeInsets.all(24),
                child: Column(mainAxisSize: MainAxisSize.min, children: [
                  Text(_err!, textAlign: TextAlign.center, style: const TextStyle(color: AppColors.muted)),
                  const SizedBox(height: 12),
                  OutlinedButton(onPressed: () => _load(full: true), child: const Text('Try again')),
                ]),
              ),
      );
    }
    return RefreshIndicator(
      onRefresh: () => _load(full: true),
      child: ListView(padding: const EdgeInsets.fromLTRB(16, 8, 16, 28), children: [
        if (_replay) ...[
          PaperBanner(
            text: 'Demo: this shows a recording of the bot from ${_recorded(d['recorded_at'])}. The bot will trade '
                'by itself, live, once the cloud server is set up. Not real money.',
          ),
          const SizedBox(height: 12),
        ],
        for (final a in _alerts) ...[_alertCard(a), const SizedBox(height: 12)],
        _statusCard(d),
        const SizedBox(height: 12),
        if (_position != null) ...[_positionCard(_position!), const SizedBox(height: 12)],
        _brainCard(d),
        SectionTitle('Results so far'),
        _resultsCard(d),
        SectionTitle('Your money is protected'),
        _safetyCard(),
        SectionTitle('Bot trades', trailing: Text('${_trades.length} latest', style: const TextStyle(color: AppColors.muted, fontSize: 12))),
        _tradesCard(),
      ]),
    );
  }

  Widget _alertCard(Map<String, dynamic> a) {
    final color = a['level'] == 'critical' ? AppColors.red : AppColors.amber;
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.10),
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: color.withValues(alpha: 0.45)),
      ),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Icon(Icons.warning_amber_rounded, color: color, size: 22),
        const SizedBox(width: 10),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('${a['title']}', style: TextStyle(color: color, fontWeight: FontWeight.w700)),
            const SizedBox(height: 4),
            Text('${a['message']}', style: const TextStyle(color: AppColors.text, fontSize: 12.5, height: 1.35)),
          ]),
        ),
      ]),
    );
  }

  String _recorded(dynamic iso) {
    final t = DateTime.tryParse('${iso ?? ''}');
    return t == null ? 'an earlier session' : dateTime(t.millisecondsSinceEpoch).substring(0, 11);
  }

  Widget _statusCard(Map<String, dynamic> d) {
    final status = '${d['bot_status'] ?? 'engine_offline'}';
    final c = statusColor(status);
    final canControl = widget.owner && !_replay && d['engine_online'] == true;
    return Container(
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(20),
        gradient: const LinearGradient(colors: [Color(0xFF1B2B55), Color(0xFF131824)], begin: Alignment.topLeft, end: Alignment.bottomRight),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          const Icon(Icons.smart_toy, color: AppColors.accent),
          const SizedBox(width: 8),
          const Expanded(child: Text('Automatic bot', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800))),
          const Tag('PAPER'),
        ]),
        const SizedBox(height: 12),
        Row(children: [
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
            decoration: BoxDecoration(color: c.withValues(alpha: 0.16), borderRadius: BorderRadius.circular(99)),
            child: Row(mainAxisSize: MainAxisSize.min, children: [
              Icon(Icons.circle, size: 9, color: c),
              const SizedBox(width: 8),
              Text(botStatusText(status), style: TextStyle(color: c, fontWeight: FontWeight.w800)),
            ]),
          ),
        ]),
        const SizedBox(height: 14),
        const Text('Balance (practice money)', style: TextStyle(color: Color(0xFFAAB6CF), fontSize: 12.5)),
        Text(usd(_d(d['available_balance_usd'])), style: const TextStyle(fontSize: 32, fontWeight: FontWeight.w800, letterSpacing: -0.5)),
        Text('Next trade size: ${usd(_d(d['next_allocation_usd']))} · BTC ${usd(_d(d['btc_index_usd']))}',
            style: const TextStyle(color: Color(0xFFAAB6CF), fontSize: 12.5)),
        if (_tradesText != null) ...[
          const SizedBox(height: 4),
          Row(children: [
            const Icon(Icons.show_chart, size: 15, color: Color(0xFFAAB6CF)),
            const SizedBox(width: 6),
            Expanded(child: Text(_tradesText!, style: const TextStyle(color: Color(0xFFAAB6CF), fontSize: 12.5))),
          ]),
        ],
        if (_prices.length > 2) ...[
          const SizedBox(height: 10),
          Sparkline(values: _prices, height: 60),
        ],
        const SizedBox(height: 14),
        if (canControl)
          Row(children: [
            Expanded(
              child: SizedBox(
                height: 50,
                child: _running
                    ? OutlinedButton.icon(
                        onPressed: _busy == null ? () => _command('stop') : null,
                        icon: const Icon(Icons.pause_circle_outline),
                        label: Text(_busy == 'stop' ? 'Stopping…' : 'Stop bot'),
                      )
                    : FilledButton.icon(
                        style: FilledButton.styleFrom(backgroundColor: AppColors.green),
                        onPressed: _busy == null ? () => _command('start') : null,
                        icon: const Icon(Icons.play_arrow_rounded),
                        label: Text(_busy == 'start' ? 'Starting…' : 'Start bot', style: const TextStyle(fontWeight: FontWeight.w800)),
                      ),
              ),
            ),
            const SizedBox(width: 10),
            SizedBox(
              height: 50,
              child: FilledButton(
                style: FilledButton.styleFrom(backgroundColor: AppColors.red),
                onPressed: _busy == null ? () => _command('emergency-stop') : null,
                child: const Text('Emergency\nstop', textAlign: TextAlign.center, style: TextStyle(fontSize: 12, fontWeight: FontWeight.w800)),
              ),
            ),
          ])
        else
          Text(
            _replay
                ? 'Start / Stop works once the live bot runs on the cloud server.'
                : !widget.owner
                    ? 'Only the account owner can start or stop the bot.'
                    : 'The bot engine is offline. It restarts automatically on the server.',
            style: const TextStyle(color: Color(0xFFAAB6CF), fontSize: 12.5),
          ),
        if ((_bot?['settings'] as Map?)?['daily_loss_limit_hit'] == true) ...[
          const SizedBox(height: 10),
          const Text("Today's loss limit was reached, so the bot stopped itself to protect the balance. "
              'It can be started again after 00:00 UTC.',
              style: TextStyle(color: AppColors.amber, fontSize: 12.5, height: 1.35)),
        ],
        if ((_bot?['settings'] as Map?)?['entry_block_text'] != null) ...[
          const SizedBox(height: 10),
          Row(children: [
            const Icon(Icons.pause_circle_outline, size: 16, color: AppColors.amber),
            const SizedBox(width: 6),
            Expanded(
              child: Text('${(_bot!['settings'] as Map)['entry_block_text']}. Safety check: no new trades for now.',
                  style: const TextStyle(color: AppColors.amber, fontSize: 12.5, height: 1.35)),
            ),
          ]),
        ],
        if (d['error'] != null) ...[
          const SizedBox(height: 10),
          Text('${d['error']}', style: const TextStyle(color: AppColors.red)),
        ],
      ]),
    );
  }

  Widget _positionCard(Map<String, dynamic> p) {
    final pnl = _d(p['unrealised_pnl_usd_at_bid']);
    final side = '${p['side']}';
    return AppCard(
      highlight: (side == 'CALL' ? AppColors.green : AppColors.red).withValues(alpha: 0.5),
      child: Column(children: [
        Row(children: [
          const Expanded(child: Text('Trade open now', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800))),
          SidePill(side),
        ]),
        const SizedBox(height: 6),
        KV('Amount', usd(_d(p['entry_cost_usd']))),
        KV('Result if closed now', usd(pnl, signed: true), color: pnl == null ? null : (pnl >= 0 ? AppColors.green : AppColors.red), bold: true),
        KV('Stop loss', p['stop_triggered'] == true ? 'Triggered, closing' : usd(_d(p['stop_loss_usd']))),
        KV('Closes in', p['remaining_ms'] == null ? '–' : duration(_d(p['remaining_ms']))),
      ]),
    );
  }

  Widget _brainCard(Map<String, dynamic> d) {
    final mc = (d['model_confidence'] as Map?) ?? const {};
    final threshold = _d(mc['threshold']) ?? 0.97;
    return AppCard(
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        const Text('What the bot sees right now', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
        const SizedBox(height: 4),
        Text('It only trades when it is at least ${pct(threshold, digits: 0)} confident (white line). Otherwise it waits.',
            style: const TextStyle(color: AppColors.muted, fontSize: 12.5, height: 1.35)),
        const SizedBox(height: 14),
        ConfidenceMeter(label: 'CALL (BTC up)', value: _d(mc['call']), threshold: threshold, color: AppColors.green),
        const SizedBox(height: 12),
        ConfidenceMeter(label: 'PUT (BTC down)', value: _d(mc['put']), threshold: threshold, color: AppColors.red),
      ]),
    );
  }

  Widget _resultsCard(Map<String, dynamic> d) {
    final p = _perf ?? const {};
    final checked = (p['signals_evaluated'] as num?)?.toInt();
    final accepted = (p['signals_accepted'] as num?)?.toInt();
    final net = _d(d['total_realised_pnl_usd']);
    return AppCard(
      child: Column(children: [
        KV('Opportunities checked', checked == null ? '–' : '$checked'),
        KV('Passed the confidence filter', accepted == null ? '–' : '$accepted'),
        KV('Trades', '${d['total_trades'] ?? 0} (won ${d['winning_trades'] ?? 0}, lost ${d['losing_trades'] ?? 0})'),
        KV('Win rate', pct(_d(d['actual_win_rate']), digits: 0)),
        KV('Total result', usd(net, signed: true), color: net == null || net == 0 ? null : (net > 0 ? AppColors.green : AppColors.red), bold: true),
        KV('Fees paid', usd(_d(p['total_fees_usd']))),
        const SizedBox(height: 4),
        const Text(
          'Waiting is normal: the bot skips every chance that does not pass the filter, which protects the balance.',
          style: TextStyle(color: AppColors.muted, fontSize: 12, height: 1.4),
        ),
      ]),
    );
  }

  Widget _safetyCard() {
    final s = _settings ?? const {};
    Widget item(IconData icon, String title, String sub, {Color color = AppColors.green}) => Padding(
          padding: const EdgeInsets.symmetric(vertical: 8),
          child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Icon(icon, size: 20, color: color),
            const SizedBox(width: 12),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(title, style: const TextStyle(fontWeight: FontWeight.w700)),
                Text(sub, style: const TextStyle(color: AppColors.muted, fontSize: 12.5, height: 1.35)),
              ]),
            ),
          ]),
        );
    return AppCard(
      child: Column(children: [
        item(Icons.lock, 'Real money: OFF',
            'The bot trades with practice money only. Real trading stays locked until you approve it after the paper results.'),
        item(Icons.visibility, 'Coinbase key is View only',
            'The app can see your balance but cannot place orders, withdraw or move money.'),
        item(Icons.shield, 'Stop loss ${pct(_d(s['stop_loss_pct']) ?? 0.03, digits: 1)} per trade',
            'A losing trade is closed before it can lose more than this.'),
        item(Icons.pie_chart, '${pct(_d(s['allocation_pct']) ?? 0.10, digits: 0)} of the balance per trade',
            'Never the whole balance. One trade at a time, no leverage (no borrowed money).'),
        item(Icons.today, 'Daily loss limit ${pct(_d(s['daily_loss_limit_pct']) ?? 0.05, digits: 0)}',
            'The bot stops for the day after losing this much.'),
        item(Icons.front_hand, 'Emergency stop', 'One tap stops the bot and closes any open trade.', color: AppColors.red),
        const SizedBox(height: 6),
        Align(
          alignment: Alignment.centerLeft,
          child: TextButton.icon(
            onPressed: widget.onOpenSettings,
            icon: const Icon(Icons.tune, size: 18),
            label: const Text('See or change the settings'),
          ),
        ),
      ]),
    );
  }

  Widget _tradesCard() {
    if (_trades.isEmpty) {
      return const AppCard(
        child: Text('No trades yet. The bot trades only when an opportunity passes the confidence filter.',
            style: TextStyle(color: AppColors.muted)),
      );
    }
    return AppCard(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
      child: Column(children: [
        for (final (i, t) in _trades.indexed) ...[
          if (i > 0) const Divider(height: 1, color: AppColors.border),
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 10),
            child: Row(children: [
              SidePill('${t['side']}'),
              const SizedBox(width: 10),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Row(children: [
                    Flexible(
                      child: Text(usd(_d(t['entry_cost_usd'])), style: const TextStyle(fontWeight: FontWeight.w600)),
                    ),
                    if (t['is_test'] == true || t['is_test'] == 1) ...[
                      const SizedBox(width: 6),
                      const Tag('TEST', color: AppColors.muted),
                    ],
                  ]),
                  Text(
                    '${dateTime((t['entry_fill_ms'] as num?)?.toInt())} · ${label('${t['exit_reason'] ?? t['status'] ?? ''}')}',
                    style: const TextStyle(color: AppColors.muted, fontSize: 12),
                  ),
                ]),
              ),
              Builder(builder: (_) {
                final pnl = _d(t['net_pnl_usd']);
                return Text(usd(pnl, signed: true),
                    style: TextStyle(
                        fontWeight: FontWeight.w800,
                        color: pnl == null || pnl == 0 ? null : (pnl > 0 ? AppColors.green : AppColors.red)));
              }),
            ]),
          ),
        ],
      ]),
    );
  }
}
