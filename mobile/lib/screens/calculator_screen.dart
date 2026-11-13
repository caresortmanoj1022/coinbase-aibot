import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../api.dart';
import '../calculator.dart';
import '../format.dart';
import '../theme.dart';
import '../widgets.dart';

/// Strategy calculator on live Coinbase BTC Perp prices and 2 years of BTC moves: position size, contracts,
/// cost per trade, and the win rate needed just to break even for each holding time.
class CalculatorScreen extends StatefulWidget {
  const CalculatorScreen({super.key, required this.api, required this.owner, required this.active});

  final ApiClient api;
  final bool owner;
  final bool active;

  @override
  State<CalculatorScreen> createState() => _CalculatorScreenState();
}

class _CalculatorScreenState extends State<CalculatorScreen> {
  List<HoldMove>? _moves;
  Map<String, dynamic>? _movesInfo;
  Map<String, dynamic>? _perp;
  double? _realMaker;
  String? _err;
  String? _perpErr;

  final _balance = TextEditingController(text: '10000');
  final _alloc = TextEditingController(text: '10');
  double _holdMinutes = 0.25;
  bool _limit = false;
  double _maker = 0;

  @override
  void initState() {
    super.initState();
    if (widget.active) _load();
  }

  @override
  void didUpdateWidget(CalculatorScreen old) {
    super.didUpdateWidget(old);
    if (widget.active && !old.active) _load();
  }

  @override
  void dispose() {
    _balance.dispose();
    _alloc.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    final api = widget.api;
    try {
      if (_moves == null) {
        final m = await api.get('/studies/btc-moves');
        _movesInfo = m;
        _moves = (m['holds'] as List).map((e) => HoldMove.fromJson(e as Map<String, dynamic>)).toList();
        try {
          final s = (await api.get('/settings'))['settings'] as Map;
          _alloc.text = ((double.parse('${s['allocation_pct']}') * 1000).round() / 10).toString().replaceFirst(RegExp(r'\.0$'), '');
          final holdMin = double.parse('${s['max_hold_seconds']}') / 60;
          if (_moves!.any((h) => h.minutes == holdMin)) _holdMinutes = holdMin;
          _limit = s['order_type'] == 'limit';
        } on ApiException {
          // Defaults are fine.
        }
        if (widget.owner) {
          try {
            final c = await api.get('/coinbase/connection');
            final maker = double.tryParse('${(c['fee_tier'] as Map?)?['maker_fee_rate'] ?? ''}');
            if (maker != null) _realMaker = _maker = maker;
          } on ApiException {
            // Not connected: the user picks a maker fee.
          }
        }
      }
      _err = null;
    } on ApiException catch (e) {
      _err = e.message;
    }
    try {
      _perp = await api.get('/market/perp');
      _perpErr = null;
    } on ApiException catch (e) {
      _perpErr = e.message;
    }
    if (mounted) setState(() {});
  }

  double _n(dynamic v, double fallback) => v == null ? fallback : double.tryParse('$v') ?? fallback;

  @override
  Widget build(BuildContext context) {
    final moves = _moves;
    if (moves == null) {
      return Center(
        child: _err == null
            ? const CircularProgressIndicator()
            : Column(mainAxisSize: MainAxisSize.min, children: [
                Text(_err!, style: const TextStyle(color: AppColors.muted)),
                const SizedBox(height: 12),
                OutlinedButton(onPressed: _load, child: const Text('Try again')),
              ]),
      );
    }

    // Live market values, or assumed ones if Coinbase cannot be reached.
    final p = _perp ?? const {};
    final price = _n(p['price'], 100000);
    final contractNotional = _n(p['contract_notional_usd'], price * _n(p['contract_size_btc'], 0.01));
    final minContracts = _n(p['min_contracts'], 1);
    final cost = tradeCost(
      limit: _limit, spread: _n(p['spread_pct'], 0.0001), takerFee: _n(p['fee_per_side'], 0.0005), makerFee: _maker);

    final balance = double.tryParse(_balance.text) ?? 0;
    final alloc = double.tryParse(_alloc.text) ?? 0;
    final position = balance * alloc / 100;
    final contracts = contractNotional > 0 ? (position / contractNotional).floor() : 0;
    final sel = moves.firstWhere((h) => h.minutes == _holdMinutes, orElse: () => moves.first);
    final be = breakEvenWinRate(sel.meanAbsMove, cost);
    final v = verdictFor(be);

    Color vColor(Verdict v) => switch (v) {
          Verdict.impossible || Verdict.notRealistic => AppColors.red,
          Verdict.hard => AppColors.amber,
          Verdict.needsEdge => AppColors.green,
        };
    String beText(double b) => b >= 1 ? 'Impossible' : pct(b, digits: 1);

    final makerOptions = <double, String>{
      0: '0%',
      0.0002: '0.02%',
      0.0004: '0.04%',
      if (_realMaker != null) _realMaker!: '${pct(_realMaker, digits: 3)} (your Coinbase fee)',
    };

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(padding: const EdgeInsets.fromLTRB(16, 12, 16, 28), children: [
        const Text('How often must the bot be right just to break even?',
            style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800, height: 1.25)),
        const SizedBox(height: 6),
        const Text(
          'Every trade pays a cost (spread + fees) and wins or loses roughly the average BTC move for the holding '
          'time. If the move is small compared with the cost, the bot needs an unrealistic win rate.',
          style: TextStyle(color: AppColors.muted, fontSize: 12.5, height: 1.4),
        ),
        const SizedBox(height: 14),
        AppCard(
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Row(children: [
              Expanded(child: _numField(_balance, 'Balance', prefix: '\$ ')),
              const SizedBox(width: 10),
              Expanded(child: _numField(_alloc, 'Per trade', suffix: '%')),
            ]),
            const SizedBox(height: 12),
            DropdownButtonFormField<double>(
              initialValue: sel.minutes,
              decoration: const InputDecoration(labelText: 'Holding time'),
              dropdownColor: AppColors.surface2,
              items: [for (final h in moves) DropdownMenuItem(value: h.minutes, child: Text(h.label))],
              onChanged: (m) {
                if (m != null) setState(() => _holdMinutes = m);
              },
            ),
            const SizedBox(height: 12),
            SegmentedButton<bool>(
              segments: const [
                ButtonSegment(value: false, label: Text('Market')),
                ButtonSegment(value: true, label: Text('Limit (maker)')),
              ],
              selected: {_limit},
              showSelectedIcon: false,
              onSelectionChanged: (s) => setState(() => _limit = s.first),
            ),
            if (_limit) ...[
              const SizedBox(height: 12),
              DropdownButtonFormField<double>(
                initialValue: makerOptions.containsKey(_maker) ? _maker : 0,
                decoration: const InputDecoration(labelText: 'Maker fee per side'),
                dropdownColor: AppColors.surface2,
                items: [for (final e in makerOptions.entries) DropdownMenuItem(value: e.key, child: Text(e.value))],
                onChanged: (m) {
                  if (m != null) setState(() => _maker = m);
                },
              ),
            ],
            if (_perp == null) ...[
              const SizedBox(height: 10),
              Text('Live Coinbase prices unavailable (${_perpErr ?? 'loading'}). Using assumed values.',
                  style: const TextStyle(color: AppColors.amber, fontSize: 12)),
            ],
          ]),
        ),
        const SizedBox(height: 12),
        GridView.count(
          crossAxisCount: 2,
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          crossAxisSpacing: 10,
          mainAxisSpacing: 10,
          childAspectRatio: 1.3,
          children: [
            StatTile(label: 'Position per trade', value: usd(position), sub: '${_alloc.text}% of ${usd(balance)}'),
            StatTile(
              label: 'BTC Perp contracts',
              value: '$contracts',
              valueColor: contracts >= minContracts ? AppColors.green : AppColors.red,
              sub: contracts >= minContracts ? '1 ≈ ${usd(contractNotional)}' : 'Too small: 1 needs ${usd(contractNotional)}',
            ),
            StatTile(label: 'Cost per trade', value: usd(position * cost), sub: '${pct(cost, digits: 3)} round trip'),
            StatTile(label: 'Must win (${sel.label})', value: beText(be), valueColor: vColor(v), sub: v.text),
          ],
        ),
        SectionTitle('Every holding time'),
        AppCard(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
          child: Column(children: [
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 6),
              child: Row(children: [
                Expanded(flex: 3, child: Text('Hold', style: TextStyle(color: AppColors.muted, fontSize: 12))),
                Expanded(flex: 3, child: Text('Avg move', textAlign: TextAlign.right, style: TextStyle(color: AppColors.muted, fontSize: 12))),
                Expanded(flex: 4, child: Text('Must win', textAlign: TextAlign.right, style: TextStyle(color: AppColors.muted, fontSize: 12))),
              ]),
            ),
            for (final h in moves)
              Builder(builder: (_) {
                final b = breakEvenWinRate(h.meanAbsMove, cost);
                final c = vColor(verdictFor(b));
                return Container(
                  color: h == sel ? AppColors.accent.withValues(alpha: 0.08) : null,
                  padding: const EdgeInsets.symmetric(vertical: 9),
                  child: Row(children: [
                    Expanded(
                      flex: 3,
                      child: Text('${h.label}${h.estimated ? ' (est.)' : ''}', style: const TextStyle(fontWeight: FontWeight.w700)),
                    ),
                    Expanded(flex: 3, child: Text(pct(h.meanAbsMove, digits: 3), textAlign: TextAlign.right)),
                    Expanded(
                      flex: 4,
                      child: Text(beText(b), textAlign: TextAlign.right, style: TextStyle(color: c, fontWeight: FontWeight.w800)),
                    ),
                  ]),
                );
              }),
          ]),
        ),
        const SizedBox(height: 10),
        Text(
          '"Must win" = (move + cost) ÷ (2 × move). A coin flip is 50%. Our AI models reached about 50–55% on unseen '
          'data, so only rows near 50% are realistic targets. Not counted: slippage, funding and the stop loss.'
          '${_limit ? ' Limit orders fill only when the price comes to you and some never fill, so real results are worse.' : ''}'
          ' BTC history: ${_movesInfo?['from'] ?? ''} to ${_movesInfo?['to'] ?? ''}.',
          style: const TextStyle(color: AppColors.muted, fontSize: 12, height: 1.4),
        ),
      ]),
    );
  }

  Widget _numField(TextEditingController c, String label, {String? prefix, String? suffix}) => TextField(
        controller: c,
        keyboardType: const TextInputType.numberWithOptions(decimal: true),
        inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9.]'))],
        onChanged: (_) => setState(() {}),
        decoration: InputDecoration(labelText: label, prefixText: prefix, suffixText: suffix),
      );
}
