import 'dart:async';

import 'package:flutter/material.dart';
import 'package:intl/intl.dart' show DateFormat, NumberFormat;

import '../demo_controller.dart';
import '../format.dart';
import '../models.dart';
import '../perp_market.dart';
import '../theme.dart';
import '../widgets.dart';

/// Milestone 2 futures track: live BTC Perp prices from Coinbase plus the recorded study.
class PerpScreen extends StatefulWidget {
  const PerpScreen({super.key, required this.c});

  final DemoController c;

  @override
  State<PerpScreen> createState() => _PerpScreenState();
}

class _PerpScreenState extends State<PerpScreen> {
  PerpSnapshot? _live;
  String? _error;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _refresh();
    _timer = Timer.periodic(const Duration(seconds: 3), (_) => _refresh());
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _refresh() async {
    try {
      final s = await PerpMarket.fetch();
      if (mounted) setState(() { _live = s; _error = null; });
    } catch (_) {
      if (mounted) setState(() => _error = 'Live prices unavailable (no internet?). Showing the recorded study.');
    }
  }

  @override
  Widget build(BuildContext context) {
    final study = widget.c.perpStudy;
    final options = widget.c.study;
    final live = _live;
    final perpCost = live?.roundTripCost ?? study?.roundTripCost;
    final optionsCost = options == null ? null : options.avgResult.abs();
    final ratio = perpCost != null && optionsCost != null && perpCost > 0 ? (optionsCost / perpCost).round() : null;

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
      children: [
        Container(
          padding: const EdgeInsets.all(18),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(18),
            gradient: const LinearGradient(colors: [Color(0xFF14244A), Color(0xFF111A2E)], begin: Alignment.topLeft, end: Alignment.bottomRight),
            border: Border.all(color: const Color(0xFF22325A)),
          ),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            const Text('Milestone 2 · futures track · Coinbase', style: TextStyle(color: Color(0xFFAAB6CF), fontSize: 12)),
            const SizedBox(height: 8),
            Text(
              perpCost == null
                  ? 'BTC Perp on Coinbase'
                  : 'BTC Perp costs ${pct(perpCost, digits: 2)} per round trip${ratio != null ? ', about $ratio× less than BTC options' : ''}.',
              style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w800, height: 1.25),
            ),
            const SizedBox(height: 8),
            const Text('Round trip = buy at the ask, sell at the bid, plus the fee both ways. Research only: no orders are placed.',
                style: TextStyle(color: Color(0xFFAAB6CF), fontSize: 12.5, height: 1.4)),
          ]),
        ),
        const SizedBox(height: 12),
        if (_error != null && live == null) ...[
          PaperBanner(text: _error!),
          const SizedBox(height: 12),
        ],
        if (live != null) ...[
          AppCard(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                const Text('Live market', style: TextStyle(fontWeight: FontWeight.w700)),
                const Spacer(),
                StatusPill(_error == null ? 'live' : 'stale'),
              ]),
              const SizedBox(height: 10),
              Text(usd(live.mid), style: const TextStyle(fontSize: 30, fontWeight: FontWeight.w800)),
              const SizedBox(height: 6),
              KV('Bid / ask', '${usd(live.bid)} / ${usd(live.ask)}'),
              KV('Spread', pct(live.spread, digits: 3)),
              KV('Fee per side', '${pct(PerpSnapshot.feePerSide, digits: 3)} (to confirm)'),
              KV('Round-trip cost', pct(live.roundTripCost, digits: 3), bold: true),
              KV('Funding rate', live.fundingRate == null ? '–' : '${pct(live.fundingRate, digits: 4)} per hour'),
              KV('Open interest', live.openInterest == null ? '–' : '${NumberFormat('#,###').format(live.openInterest)} contracts'),
              KV('Updated', '${DateFormat('HH:mm:ss').format(live.fetchedAt)} (every 3 s)'),
            ]),
          ),
          const SizedBox(height: 12),
          AppCard(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Row(children: [
                Text('Position size', style: TextStyle(fontWeight: FontWeight.w700)),
                Spacer(),
                Tag('NO LEVERAGE', color: AppColors.accent),
              ]),
              const SizedBox(height: 6),
              KV('1 contract', '${live.contractSize} BTC ≈ ${usd(live.contractValue)}'),
              const KV('Smallest order', '1 contract'),
              KV('Balance for 10% per trade', usd(live.balanceFor10Pct), bold: true),
            ]),
          ),
        ],
        if (optionsCost != null && perpCost != null) ...[
          const SectionTitle('Cost per round trip'),
          AppCard(
            child: Column(children: [
              _CostBar(label: 'BTC options', value: optionsCost, max: optionsCost, color: AppColors.red),
              const SizedBox(height: 12),
              _CostBar(label: 'BTC Perp', value: perpCost, max: optionsCost, color: AppColors.green),
            ]),
          ),
        ],
        if (study != null) ...[
          const SectionTitle('BTC Perp holding-time study'),
          AppCard(
            padding: const EdgeInsets.fromLTRB(12, 8, 12, 8),
            child: Column(children: [
              const _PRow(cells: ['Holding', 'Win rate', 'Before fees', 'Average'], header: true),
              for (final r in study.rows)
                _PRow(cells: [r.label, pct(r.winRate), pct(r.winRateBeforeFees), pct(r.avgResult, digits: 3)]),
            ]),
          ),
          const SizedBox(height: 8),
          Text(
            '${NumberFormat('#,###').format(study.totalTrades)} simulated trades on live prices, '
            '${DateFormat('d MMM, HH:mm').format(study.startedAt.toUtc())} UTC: a long and a short every 30 s at the real bid and ask, '
            'no leverage, fee ${pct(study.feePerSide, digits: 2)} per side. BTC moved less than the 0.11% cost within 15 minutes.',
            style: const TextStyle(color: AppColors.muted, fontSize: 12, height: 1.45),
          ),
        ],
      ],
    );
  }
}

class _CostBar extends StatelessWidget {
  const _CostBar({required this.label, required this.value, required this.max, required this.color});

  final String label;
  final double value;
  final double max;
  final Color color;

  @override
  Widget build(BuildContext context) {
    final f = max <= 0 ? 0.0 : (value / max).clamp(0.01, 1.0);
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Row(children: [
        Text(label, style: const TextStyle(fontSize: 13)),
        const Spacer(),
        Text(pct(value, digits: 2), style: const TextStyle(fontWeight: FontWeight.w800)),
      ]),
      const SizedBox(height: 6),
      ClipRRect(
        borderRadius: BorderRadius.circular(99),
        child: LinearProgressIndicator(value: f, minHeight: 10, color: color, backgroundColor: AppColors.surface2),
      ),
    ]);
  }
}

class _PRow extends StatelessWidget {
  const _PRow({required this.cells, this.header = false});

  final List<String> cells;
  final bool header;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(vertical: 10),
      decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: AppColors.border))),
      child: Row(children: [
        for (var i = 0; i < cells.length; i++)
          Expanded(
            flex: i == 0 ? 4 : 4,
            child: Text(
              cells[i],
              textAlign: i == 0 ? TextAlign.left : TextAlign.right,
              style: TextStyle(
                fontSize: header ? 11.5 : 13.5,
                fontWeight: header || i == 0 ? FontWeight.w700 : FontWeight.w500,
                color: header ? AppColors.muted : (i == 3 ? AppColors.red : AppColors.text),
              ),
            ),
          ),
      ]),
    );
  }
}
