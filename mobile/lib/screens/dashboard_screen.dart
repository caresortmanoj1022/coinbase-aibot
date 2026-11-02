import 'package:flutter/material.dart';

import '../demo_controller.dart';
import '../format.dart';
import '../theme.dart';
import '../widgets.dart';

class DashboardScreen extends StatelessWidget {
  const DashboardScreen({super.key, required this.c});

  final DemoController c;

  @override
  Widget build(BuildContext context) {
    final s = c.session!;
    final now = c.current;
    final stats = c.stats(includeTest: false);
    final history = c.recent(120).map((e) => e.indexUsd).toList();
    final first = history.first;
    final change = first > 0 ? (now.indexUsd - first) / first : 0.0;

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
      children: [
        AppCard(
          padding: const EdgeInsets.all(18),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              const Text('Bot status', style: TextStyle(color: AppColors.muted, fontSize: 13)),
              const Spacer(),
              StatusPill(c.status),
            ]),
            if (c.status == 'error') ...[
              const SizedBox(height: 10),
              const Text('Market data briefly stale. New entries paused by the safety check.',
                  style: TextStyle(color: AppColors.red, fontSize: 12.5)),
            ],
            const SizedBox(height: 18),
            const Text('Available balance', style: TextStyle(color: AppColors.muted, fontSize: 13)),
            const SizedBox(height: 4),
            Text(usd(c.balanceUsd), style: const TextStyle(fontSize: 34, fontWeight: FontWeight.w800, letterSpacing: -0.5)),
            const SizedBox(height: 6),
            Row(children: [
              const Icon(Icons.pie_chart_outline, size: 15, color: AppColors.accent),
              const SizedBox(width: 6),
              Text('Next trade: ${usd(c.nextAllocationUsd)}  (${pct(s.allocationPct, digits: 0)} of balance)',
                  style: const TextStyle(color: AppColors.muted, fontSize: 13)),
            ]),
          ]),
        ),
        const SizedBox(height: 12),
        AppCard(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              const Text('BTC index', style: TextStyle(color: AppColors.muted, fontSize: 13)),
              const Spacer(),
              Text(usd(now.indexUsd), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
              const SizedBox(width: 8),
              Text(pct(change, digits: 3),
                  style: TextStyle(color: change >= 0 ? AppColors.green : AppColors.red, fontWeight: FontWeight.w600)),
            ]),
            const SizedBox(height: 12),
            Sparkline(values: history, color: change >= 0 ? AppColors.green : AppColors.red),
          ]),
        ),
        SectionTitle('AI opportunity filter', trailing: Tag('MIN ${pct(s.threshold, digits: 0)}', color: AppColors.accent)),
        AppCard(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            ConfidenceMeter(label: 'CALL', value: now.confidenceCall, threshold: s.threshold, color: AppColors.green),
            const SizedBox(height: 16),
            ConfidenceMeter(label: 'PUT', value: now.confidencePut, threshold: s.threshold, color: AppColors.red),
            const SizedBox(height: 14),
            Text(
              'Estimated probability that the best CALL / PUT would be profitable after spread and fees within '
              '${s.maxHoldSeconds.toStringAsFixed(0)} s. White line = ${pct(s.threshold, digits: 0)} threshold. '
              'This is model confidence, not a win rate.',
              style: const TextStyle(color: AppColors.muted, fontSize: 12, height: 1.4),
            ),
          ]),
        ),
        const SectionTitle('Trading results'),
        GridView.count(
          crossAxisCount: 2,
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          mainAxisSpacing: 12,
          crossAxisSpacing: 12,
          childAspectRatio: 1.55,
          children: [
            StatTile(
              label: 'Realised P&L',
              icon: Icons.account_balance_wallet_outlined,
              value: usd(stats.net, signed: true),
              valueColor: stats.net > 0 ? AppColors.green : stats.net < 0 ? AppColors.red : null,
            ),
            StatTile(
              label: 'Actual win rate',
              icon: Icons.emoji_events_outlined,
              value: stats.trades == 0 ? 'No trades' : pct(stats.winRate),
            ),
            StatTile(label: 'Completed trades', icon: Icons.receipt_long_outlined, value: '${stats.trades}'),
            StatTile(
              label: 'Won / lost',
              icon: Icons.swap_vert,
              value: '${stats.wins} / ${stats.losses}',
            ),
          ],
        ),
        const SizedBox(height: 12),
        AppCard(
          child: Column(children: [
            KV('Signals evaluated', '${s.signalsEvaluated}'),
            KV('Signals ≥ ${pct(s.threshold, digits: 0)}', '${s.signalsAccepted}'),
            KV('Exchange account', 'Not connected (paper mode)'),
            const KV('Market data', 'Deribit live prices (recorded)'),
          ]),
        ),
        const SizedBox(height: 14),
        PaperBanner(
          text: 'Paper trading on real market prices. No real money. Strategy results exclude labelled test trades. '
              'Replaying session recorded ${s.recordedAt.replaceFirst('T', ' ')}.',
        ),
      ],
    );
  }
}
