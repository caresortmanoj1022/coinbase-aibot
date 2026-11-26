import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../api.dart';
import '../format.dart';
import '../practice.dart';
import '../theme.dart';
import '../widgets.dart';

/// Manual practice trading: pick an amount and a time, tap CALL (BTC up) or PUT (BTC down), wait, see the result.
/// The server prices every trade with live Coinbase BTC Perp bid / ask and the account's fee. Practice money only.
class TradeScreen extends StatefulWidget {
  const TradeScreen({super.key, required this.api, required this.active});

  final ApiClient api;

  /// True while this tab is on screen; prices are only polled then.
  final bool active;

  @override
  State<TradeScreen> createState() => _TradeScreenState();
}

class _TradeScreenState extends State<TradeScreen> {
  PracticeState? _p;
  String? _loadErr;
  MarketQuote? _m;
  String? _mErr;
  PracticeTrade? _result;
  int _clockOffset = 0; // server time minus phone time, so the countdown matches the server
  int _hold = 15;
  final _amount = TextEditingController();
  bool _busy = false;
  String? _err;
  Timer? _tick;
  Timer? _settle;
  int _n = 0;

  ApiClient get api => widget.api;
  int get _now => DateTime.now().millisecondsSinceEpoch + _clockOffset;

  @override
  void initState() {
    super.initState();
    _load();
    if (widget.active) _startTicking();
  }

  @override
  void didUpdateWidget(TradeScreen old) {
    super.didUpdateWidget(old);
    if (widget.active && !old.active) {
      _load();
      _startTicking();
    } else if (!widget.active && old.active) {
      _tick?.cancel();
    }
  }

  @override
  void dispose() {
    _tick?.cancel();
    _settle?.cancel();
    _amount.dispose();
    super.dispose();
  }

  void _startTicking() {
    _tick?.cancel();
    _quote();
    _tick = Timer.periodic(const Duration(seconds: 1), (_) {
      _n++;
      if (_n % 3 == 0) _quote();
      if (mounted && _p?.open != null) setState(() {});
    });
  }

  Future<void> _load() async {
    try {
      final r = await api.get('/practice');
      final p = PracticeState.fromJson(r);
      if (!mounted) return;
      setState(() {
        _p = p;
        _loadErr = null;
        _clockOffset = p.serverTimeMs - DateTime.now().millisecondsSinceEpoch;
        if (_amount.text.isEmpty) _amount.text = (p.balanceUsd * 0.10).floor().toString();
      });
      if (p.open != null) _scheduleSettle(p.open!);
    } on ApiException catch (e) {
      if (mounted) setState(() => _loadErr = e.message);
    }
  }

  Future<void> _quote() async {
    try {
      final q = MarketQuote.fromJson(await api.get('/market/perp'));
      if (mounted) setState(() {
        _m = q;
        _mErr = null;
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _mErr = e.message);
    }
  }

  /// Asks the server for the result just after the trade's time is up; the server closes it at that moment's price.
  void _scheduleSettle(PracticeTrade t) {
    _settle?.cancel();
    final wait = t.exitDueMs - _now + 200;
    _settle = Timer(Duration(milliseconds: wait < 0 ? 0 : wait), () => _checkSettled(t.id));
  }

  Future<void> _checkSettled(int id) async {
    try {
      final r = await api.get('/practice/trades/$id');
      final t = PracticeTrade.fromJson(r['trade'] as Map<String, dynamic>);
      if (t.open) {
        _settle = Timer(const Duration(milliseconds: 500), () => _checkSettled(id));
        return;
      }
      _result = t;
      HapticFeedback.mediumImpact();
      await _load();
    } on ApiException catch (e) {
      if (e.unauthorised) return;
      _settle = Timer(const Duration(milliseconds: 1500), () => _checkSettled(id));
    }
  }

  Future<void> _place(String side) async {
    FocusScope.of(context).unfocus();
    final amount = double.tryParse(_amount.text.replaceAll(',', '').trim());
    if (amount == null) {
      setState(() => _err = 'Enter an amount in USD.');
      return;
    }
    setState(() {
      _busy = true;
      _err = null;
    });
    try {
      final r = await api.post('/practice/trades', {'side': side, 'amount_usd': amount, 'hold_seconds': _hold});
      final t = PracticeTrade.fromJson(r['trade'] as Map<String, dynamic>);
      HapticFeedback.selectionClick();
      setState(() {
        _clockOffset = (r['server_time_ms'] as num).toInt() - DateTime.now().millisecondsSinceEpoch;
        _result = null;
        _p = _p == null
            ? null
            : PracticeState(
                balanceUsd: _p!.balanceUsd, holds: _p!.holds, stats: _p!.stats, recent: _p!.recent,
                serverTimeMs: _p!.serverTimeMs, open: t);
      });
      _scheduleSettle(t);
    } on ApiException catch (e) {
      setState(() => _err = e.message);
      if (e.status == 409) _load();
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _reset() async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Reset practice?'),
        content: const Text('Your practice trades are deleted and the balance goes back to \$10,000.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Reset')),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await api.post('/practice/reset');
      _result = null;
      _amount.clear();
      await _load();
    } on ApiException catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
    }
  }

  @override
  Widget build(BuildContext context) {
    final p = _p;
    if (p == null) {
      return Center(
        child: _loadErr == null
            ? const CircularProgressIndicator()
            : Padding(
                padding: const EdgeInsets.all(24),
                child: Column(mainAxisSize: MainAxisSize.min, children: [
                  Text(_loadErr!, textAlign: TextAlign.center, style: const TextStyle(color: AppColors.muted)),
                  const SizedBox(height: 14),
                  OutlinedButton(onPressed: _load, child: const Text('Try again')),
                ]),
              ),
      );
    }
    final t = p.open;
    return RefreshIndicator(
      onRefresh: () async {
        await _load();
        await _quote();
      },
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 28),
        children: [
          _hero(p),
          const SizedBox(height: 14),
          if (t != null) _running(t) else _newTrade(p),
          SectionTitle('Last result'),
          _lastResult(),
          SectionTitle('Your practice trades',
              trailing: p.stats.trades > 0 && t == null
                  ? TextButton(onPressed: _reset, child: const Text('Reset practice'))
                  : null),
          _history(p),
          const SizedBox(height: 12),
          Text(
            'Every trade starts by paying the gap between the buy and sell price plus the fee on both sides '
            '(about ${_m?.roundTripCostPct == null ? '0.2%' : pct(_m!.roundTripCostPct, digits: 2)} in total). '
            'In 15 seconds BTC usually moves less than that, so most short trades end slightly negative even when '
            'the direction is right.',
            style: const TextStyle(color: AppColors.muted, fontSize: 12.5, height: 1.4),
          ),
        ],
      ),
    );
  }

  Widget _hero(PracticeState p) {
    final s = p.stats;
    final m = _m;
    Widget stat(String k, String v, [Color? c]) => Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(k, style: const TextStyle(color: Color(0xFFAAB6CF), fontSize: 11.5)),
            const SizedBox(height: 3),
            FittedBox(
              fit: BoxFit.scaleDown,
              child: Text(v, style: TextStyle(fontWeight: FontWeight.w800, fontSize: 15, color: c ?? AppColors.text)),
            ),
          ]),
        );
    return Container(
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(20),
        gradient: const LinearGradient(
          colors: [Color(0xFF1B2B55), Color(0xFF131824)],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          const Expanded(child: Text('Practice balance', style: TextStyle(color: Color(0xFFAAB6CF), fontSize: 13))),
          const Tag('PRACTICE', color: AppColors.accent),
        ]),
        const SizedBox(height: 4),
        Text(usd(p.balanceUsd), style: const TextStyle(fontSize: 34, fontWeight: FontWeight.w800, letterSpacing: -0.5)),
        const SizedBox(height: 10),
        Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
          const Icon(Icons.currency_bitcoin, size: 18, color: AppColors.amber),
          const SizedBox(width: 4),
          Text(m == null ? '–' : usd(m.price), style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              m == null ? (_mErr ?? 'Loading price…') : 'Buy ${usd(m.ask)} · Sell ${usd(m.bid)}',
              style: const TextStyle(color: Color(0xFFAAB6CF), fontSize: 12),
              overflow: TextOverflow.ellipsis,
            ),
          ),
        ]),
        const Divider(height: 26, color: AppColors.border),
        Row(children: [
          stat('Trades', '${s.trades}'),
          stat('Won / lost', '${s.wins} / ${s.losses}'),
          stat('Win rate', s.winRate == null ? '–' : pct(s.winRate, digits: 0)),
          stat('Total', usd(s.netPnlUsd, signed: true), _pnlColor(s.netPnlUsd)),
        ]),
        const SizedBox(height: 10),
        const Text(
          'Here you trade by hand to get a feel for the costs. The automatic bot is on the Bot tab. '
          'Practice money on real Coinbase BTC Perp prices and fees; nothing is sent to Coinbase.',
          style: TextStyle(color: Color(0xFFAAB6CF), fontSize: 11.5, height: 1.35),
        ),
      ]),
    );
  }

  Widget _newTrade(PracticeState p) {
    Widget chip(String text, bool on, VoidCallback onTap) => ChoiceChip(
          label: Text(text),
          selected: on,
          showCheckmark: false,
          onSelected: _busy ? null : (_) => onTap(),
          selectedColor: AppColors.accent.withValues(alpha: 0.25),
          side: BorderSide(color: on ? AppColors.accent : AppColors.border),
        );
    return AppCard(
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        const Text('New trade', style: TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
        const SizedBox(height: 14),
        TextField(
          controller: _amount,
          enabled: !_busy,
          keyboardType: const TextInputType.numberWithOptions(decimal: true),
          inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9.]'))],
          decoration: const InputDecoration(labelText: 'Amount (USD)', prefixText: '\$ '),
        ),
        const SizedBox(height: 8),
        Wrap(spacing: 8, runSpacing: 4, children: [
          for (final f in [0.10, 0.25, 0.50])
            ActionChip(
              label: Text('${(f * 100).round()}%'),
              onPressed: _busy ? null : () => setState(() => _amount.text = (p.balanceUsd * f).floor().toString()),
              side: const BorderSide(color: AppColors.border),
            ),
        ]),
        const SizedBox(height: 14),
        const Text('Time', style: TextStyle(color: AppColors.muted, fontSize: 13)),
        const SizedBox(height: 6),
        Wrap(spacing: 8, runSpacing: 4, children: [
          for (final h in p.holds) chip(holdText(h), h == _hold, () => setState(() => _hold = h)),
        ]),
        const SizedBox(height: 18),
        Row(children: [
          Expanded(child: _sideButton('CALL', 'BTC goes up', Icons.north_east, AppColors.green)),
          const SizedBox(width: 12),
          Expanded(child: _sideButton('PUT', 'BTC goes down', Icons.south_east, AppColors.red)),
        ]),
        if (_err != null) ...[
          const SizedBox(height: 10),
          Text(_err!, style: const TextStyle(color: AppColors.red, fontSize: 13)),
        ],
        const SizedBox(height: 12),
        const Text(
          'CALL wins if BTC is higher when the time is up, PUT wins if it is lower. Like real trading, you buy at '
          'the higher price, sell at the lower one, and pay the Coinbase fee both ways.',
          style: TextStyle(color: AppColors.muted, fontSize: 12, height: 1.4),
        ),
      ]),
    );
  }

  Widget _sideButton(String side, String sub, IconData icon, Color c) {
    return SizedBox(
      height: 76,
      child: FilledButton(
        style: FilledButton.styleFrom(
          backgroundColor: c,
          disabledBackgroundColor: c.withValues(alpha: 0.35),
          foregroundColor: Colors.white,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
        ),
        onPressed: _busy ? null : () => _place(side),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Row(mainAxisSize: MainAxisSize.min, children: [
            Icon(icon, size: 22),
            const SizedBox(width: 6),
            Text(side, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w900)),
          ]),
          Text(sub, style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w500)),
        ]),
      ),
    );
  }

  Widget _running(PracticeTrade t) {
    final leftMs = t.exitDueMs - _now;
    final left = leftMs <= 0 ? 0 : (leftMs / 1000).ceil();
    final c = t.side == 'CALL' ? AppColors.green : AppColors.red;
    final e = t.estimate(_m?.bid, _m?.ask);
    return AppCard(
      highlight: c.withValues(alpha: 0.5),
      child: Column(children: [
        Row(children: [
          const Expanded(child: Text('Trade running', style: TextStyle(fontSize: 17, fontWeight: FontWeight.w800))),
          SidePill(t.side),
        ]),
        const SizedBox(height: 14),
        HoldRing(
          fraction: left / t.holdSeconds,
          color: c,
          size: 180,
          center: Column(mainAxisSize: MainAxisSize.min, children: [
            Text(left > 0 ? '$left' : '…', style: const TextStyle(fontSize: 42, fontWeight: FontWeight.w800)),
            Text(left > 0 ? 'seconds left' : 'closing at\nmarket price',
                textAlign: TextAlign.center, style: const TextStyle(color: AppColors.muted, fontSize: 12)),
          ]),
        ),
        const SizedBox(height: 10),
        KV('Amount', usd(t.amountUsd)),
        KV('Entry price', usd(t.entryPrice)),
        KV('If it closed now', e == null ? '–' : usd(e, signed: true), color: _pnlColor(e), bold: true),
      ]),
    );
  }

  Widget _lastResult() {
    final r = _result;
    if (r == null) {
      return const AppCard(
        child: Padding(
          padding: EdgeInsets.symmetric(vertical: 8),
          child: Text('Your result appears here. Pick an amount and a time, then tap CALL or PUT.',
              style: TextStyle(color: AppColors.muted)),
        ),
      );
    }
    final net = r.netPnlUsd ?? 0;
    return AppCard(
      highlight: _pnlColor(net)?.withValues(alpha: 0.5),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Expanded(
            child: Text(usd(net, signed: true),
                style: TextStyle(fontSize: 30, fontWeight: FontWeight.w800, color: _pnlColor(net))),
          ),
          SidePill(r.side),
        ]),
        Text('${net > 0 ? 'You won this one' : 'You lost this one'} · ${holdText(r.holdSeconds)}',
            style: const TextStyle(color: AppColors.muted)),
        const SizedBox(height: 8),
        KV('Entry → exit', '${usd(r.entryPrice)} → ${usd(r.exitPrice)}'),
        KV('Price result', usd(r.grossPnlUsd, signed: true), color: _pnlColor(r.grossPnlUsd)),
        KV('Coinbase fees', '-${usd(r.feesUsd)}'),
        KV('Balance now', usd(r.balanceAfterUsd), bold: true),
        if ((r.settledLateSeconds ?? 0) >= 3)
          Text('Closed ${r.settledLateSeconds} s late because the app was closed; the price at that moment was used.',
              style: const TextStyle(color: AppColors.muted, fontSize: 12)),
      ]),
    );
  }

  Widget _history(PracticeState p) {
    if (p.recent.isEmpty) {
      return const AppCard(child: Text('No practice trades yet.', style: TextStyle(color: AppColors.muted)));
    }
    return AppCard(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
      child: Column(children: [
        for (final (i, x) in p.recent.indexed) ...[
          if (i > 0) const Divider(height: 1, color: AppColors.border),
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 10),
            child: Row(children: [
              SidePill(x.side),
              const SizedBox(width: 10),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text('${usd(x.amountUsd)} · ${holdText(x.holdSeconds)}', style: const TextStyle(fontWeight: FontWeight.w600)),
                  Text('${timeMs(x.entryAtMs).substring(0, 8)} · fees ${usd(x.feesUsd)}',
                      style: const TextStyle(color: AppColors.muted, fontSize: 12)),
                ]),
              ),
              Text(usd(x.netPnlUsd, signed: true),
                  style: TextStyle(fontWeight: FontWeight.w800, color: _pnlColor(x.netPnlUsd))),
            ]),
          ),
        ],
      ]),
    );
  }
}

Color? _pnlColor(double? v) => v == null || v == 0 ? null : (v > 0 ? AppColors.green : AppColors.red);
