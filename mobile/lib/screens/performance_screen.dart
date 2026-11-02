import 'package:flutter/material.dart';

import '../demo_controller.dart';
import '../format.dart';
import '../theme.dart';
import '../widgets.dart';

class PerformanceScreen extends StatefulWidget {
  const PerformanceScreen({super.key, required this.c});

  final DemoController c;

  @override
  State<PerformanceScreen> createState() => _PerformanceScreenState();
}

class _PerformanceScreenState extends State<PerformanceScreen> {
  bool _includeTest = false;

  @override
  Widget build(BuildContext context) {
    final c = widget.c;
    final st = c.stats(includeTest: _includeTest);
    final testCount = c.session!.trades.where((t) => t.isTest).length;
    final netColor = st.net > 0 ? AppColors.green : st.net < 0 ? AppColors.red : AppColors.text;

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
      children: [
        SegmentedButton<bool>(
          segments: [
            ButtonSegment(value: false, label: Text('Strategy (${c.stats(includeTest: false).trades})')),
            ButtonSegment(value: true, label: Text('Incl. test ($testCount)')),
          ],
          selected: {_includeTest},
          showSelectedIcon: false,
          onSelectionChanged: (v) => setState(() => _includeTest = v.first),
        ),
        const SizedBox(height: 14),
        AppCard(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            const Text('Net P&L', style: TextStyle(color: AppColors.muted, fontSize: 13)),
            const SizedBox(height: 4),
            Text(usd(st.net, signed: true), style: TextStyle(fontSize: 32, fontWeight: FontWeight.w800, color: netColor)),
            const SizedBox(height: 4),
            Text('Compounding growth ${pct(st.growth, digits: 2)} · max drawdown ${pct(st.maxDrawdown, digits: 2)}',
                style: const TextStyle(color: AppColors.muted, fontSize: 12.5)),
            const SizedBox(height: 14),
            if (st.trades == 0)
              Container(
                height: 90,
                alignment: Alignment.center,
                child: Text(
                  'No strategy trades yet: no opportunity reached ${pct(c.session!.threshold, digits: 0)} '
                  '(${c.session!.signalsEvaluated} signals evaluated).',
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: AppColors.muted, fontSize: 13),
                ),
              )
            else
              Sparkline(values: st.equityCurve, color: st.net >= 0 ? AppColors.green : AppColors.red, height: 110),
          ]),
        ),
        const SizedBox(height: 12),
        GridView.count(
          crossAxisCount: 2,
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          mainAxisSpacing: 12,
          crossAxisSpacing: 12,
          childAspectRatio: 1.55,
          children: [
            StatTile(label: 'Actual win rate', value: st.trades == 0 ? '–' : pct(st.winRate), sub: '${st.wins} won · ${st.losses} lost'),
            StatTile(label: 'Avg holding', value: duration(st.avgHoldingMs), sub: 'limit 15 s'),
            StatTile(label: 'CALL trades', value: '${st.calls}', valueColor: AppColors.green),
            StatTile(label: 'PUT trades', value: '${st.puts}', valueColor: AppColors.red),
          ],
        ),
        const SizedBox(height: 12),
        AppCard(
          child: Column(children: [
            KV('Total invested', usd(st.invested)),
            KV('Realised profit', usd(st.profit), color: AppColors.green),
            KV('Realised losses', usd(st.lossTotal), color: AppColors.red),
            KV('Fees paid', usd(st.fees)),
            KV('Net P&L', usd(st.net, signed: true), color: netColor, bold: true),
            KV('Max drawdown', pct(st.maxDrawdown, digits: 2)),
          ]),
        ),
        const SizedBox(height: 14),
        const PaperBanner(
          text: 'Paper-trading results on live market prices, not live trading results. '
              'Backtest and live results will be shown separately once available.',
        ),
      ],
    );
  }
}
